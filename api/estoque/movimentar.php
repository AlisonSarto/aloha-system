<?php

  include $_SERVER['DOCUMENT_ROOT'].'/server/funcs/access.php';
  accessApi('estoque_operacao', 'adicionar');
  include_once $_SERVER['DOCUMENT_ROOT'].'/server/funcs/estoque.php';
  include_once $_SERVER['DOCUMENT_ROOT'].'/server/funcs/producao.php';

  if ($_SERVER['REQUEST_METHOD'] !== 'POST') send(['status' => 405, 'message' => 'Método não aceitado']);
  $fabrica = estoqueFabricaAtual($conn);
  $fabricaId = (int) $fabrica['id'];
  $usuarioId = (int) $_SESSION['id'];
  $execucao = producaoExecucaoAtiva($conn, $usuarioId, $fabricaId);
  if (!$execucao || $execucao['status'] !== 'ativa') send(['status' => 409, 'message' => 'Inicie ou retome uma produção antes de registrar operações']);
  $execucaoId = (int) $execucao['id'];
  producaoSincronizarFotosValidade($conn, $execucao);
  if (producaoFotosValidadePendentes($conn, $execucaoId)) send(['status' => 423, 'message' => 'Envie a foto da etiqueta de validade pendente antes de registrar outra operação']);
  $pendente = $conn->prepare("SELECT 1 FROM producao_alerta_ocorrencias WHERE execucao_id=? AND estado='pendente' AND notificar_em<=NOW() LIMIT 1");
  $pendente->bind_param('i', $execucaoId); $pendente->execute();
  if ($pendente->get_result()->num_rows) send(['status' => 423, 'message' => 'Responda ao aviso do turno antes de registrar outra operação']);
  $operacao = $_POST['operacao'] ?? '';
  $categoria = estoqueCategoria($operacao);
  $marcaId = (int) ($_POST['marca_id'] ?? 0);
  $produtoId = trim($_POST['produto_id'] ?? '');
  $fotoTemporaria = null;
  $fotoExtensao = null;
  if ($operacao === 'entrada_carrinho') {
    $foto = $_FILES['foto_carrinho'] ?? null;
    if (!$foto || ($foto['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
      send(['status' => 400, 'message' => 'Tire uma foto do carrinho antes de registrar a entrada']);
    }
    if (($foto['size'] ?? 0) < 1 || $foto['size'] > 8 * 1024 * 1024 || !is_uploaded_file($foto['tmp_name'])) {
      send(['status' => 400, 'message' => 'A foto deve ter até 8 MB']);
    }
    $imagem = @getimagesize($foto['tmp_name']);
    $extensoesImagem = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    if (!$imagem || !isset($extensoesImagem[$imagem[2]])) {
      send(['status' => 400, 'message' => 'Envie uma foto válida em JPEG, PNG ou WebP']);
    }
    $fotoTemporaria = $foto['tmp_name'];
    $fotoExtensao = $extensoesImagem[$imagem[2]];
  }
  $quantidadeTexto = str_replace(',', '.', trim($_POST['quantidade'] ?? ''));
  if (!$categoria || $marcaId < 1 || $produtoId === '' || !is_numeric($quantidadeTexto) || (float) $quantidadeTexto <= 0) {
    send(['status' => 400, 'message' => 'Selecione a marca, o produto e informe uma quantidade maior que zero']);
  }

  $quantidade = (float) $quantidadeTexto;
  if (round($quantidade, 3) !== $quantidade) send(['status' => 400, 'message' => 'Informe até três casas decimais']);
  if (in_array($operacao, ['saida_concentrado', 'saida_bobina'], true) && $quantidade > 20000) {
    send(['status' => 400, 'message' => 'O máximo por saída é 20.000 g (20 kg). Confira a unidade informada.']);
  }
  if ($operacao === 'entrada_carrinho' && floor($quantidade) !== $quantidade) {
    send(['status' => 400, 'message' => 'A quantidade de pacotes por carrinho deve ser um número inteiro']);
  }

  $marca = estoqueMarcaCarregar($conn, $marcaId, $fabricaId);
  if (!$marca) send(['status' => 404, 'message' => 'Marca não encontrada nesta fábrica']);
  $produtos = estoqueProdutosDaMarca($marca, $fabrica, $categoria);
  if (!$produtos['ok']) {
    $status = (int) ($produtos['code'] ?? 502);
    if ($status < 400 || $status > 599) $status = 502;
    send(['status' => $status, 'message' => $produtos['message'] ?? 'Não foi possível validar o produto no Gestão Click']);
  }

  $produto = null;
  foreach ($produtos['data'] as $item) {
    if ((string) ($item['id'] ?? '') === $produtoId) {
      $produto = $item;
      break;
    }
  }
  if (!$produto) send(['status' => 400, 'message' => 'O produto selecionado não pertence ao grupo desta marca']);

  $conn->begin_transaction();
  $lock = $conn->query("SELECT id FROM fabricas WHERE id = $fabricaId FOR UPDATE");
  if (!$lock || !$lock->num_rows) {
    $conn->rollback();
    send(['status' => 404, 'message' => 'Fábrica não encontrada']);
  }
  $execucaoLock = $conn->prepare("SELECT id FROM producao_execucoes WHERE id=? AND status='ativa' FOR UPDATE");
  $execucaoLock->bind_param('i', $execucaoId); $execucaoLock->execute();
  if (!$execucaoLock->get_result()->num_rows) {
    $conn->rollback();
    send(['status' => 409, 'message' => 'Esta produção foi pausada ou encerrada. Atualize a página antes de registrar.']);
  }
  $pendente = $conn->prepare("SELECT 1 FROM producao_alerta_ocorrencias WHERE execucao_id=? AND estado='pendente' AND notificar_em<=NOW() LIMIT 1");
  $pendente->bind_param('i', $execucaoId); $pendente->execute();
  if ($pendente->get_result()->num_rows) {
    $conn->rollback();
    send(['status' => 423, 'message' => 'Responda ao aviso do turno antes de registrar outra operação']);
  }

  $consulta = fabricaChamarGestaoClick($fabrica['access_token'], $fabrica['secret_access_token'], 'produtos/' . rawurlencode($produtoId), [
    'loja_id' => $fabrica['loja_id'],
    'usuario_id' => 713076
  ]);
  if (!$consulta['ok']) {
    $conn->rollback();
    $status = (int) ($consulta['code'] ?? 502);
    if ($status < 400 || $status > 599) $status = 502;
    send(['status' => $status, 'message' => $consulta['message'] ?? 'Não foi possível consultar o saldo no Gestão Click']);
  }
  if (!isset($consulta['data']['estoque']) || !is_numeric($consulta['data']['estoque'])) {
    $conn->rollback();
    send(['status' => 502, 'message' => 'A Gestão Click não retornou o saldo atual do produto']);
  }

  $estoqueAnterior = (float) $consulta['data']['estoque'];
  $variacao = $operacao === 'entrada_carrinho' ? $quantidade : -$quantidade;
  $estoqueAtual = $estoqueAnterior + $variacao;
  $estoqueTexto = rtrim(rtrim(number_format($estoqueAtual, 3, '.', ''), '0'), '.');
  if ($estoqueTexto === '' || $estoqueTexto === '-0') $estoqueTexto = '0';

  $gravacao = fabricaEnviarGestaoClick($fabrica, 'produtos/' . rawurlencode($produtoId), 'PUT', [
    'loja_id' => $fabrica['loja_id'],
    'usuario_id' => 713076
  ], ['estoque' => $estoqueTexto]);
  if (!$gravacao['ok']) {
    $conn->rollback();
    $status = (int) ($gravacao['code'] ?? 502);
    if ($status < 400 || $status > 599) $status = 502;
    send(['status' => $status, 'message' => $gravacao['message'] ?? 'Não foi possível atualizar o estoque no Gestão Click']);
  }

  $fotoCaminho = null;
  if ($fotoTemporaria !== null) {
    $diretorioFotos = $_SERVER['DOCUMENT_ROOT'] . '/uploads/estoque/carrinhos';
    if (!is_dir($diretorioFotos) && !mkdir($diretorioFotos, 0750, true) && !is_dir($diretorioFotos)) {
      $conn->rollback();
      send(['status' => 500, 'message' => 'Não foi possível salvar a foto do carrinho']);
    }
    $nomeFoto = bin2hex(random_bytes(16)) . '.' . $fotoExtensao;
    if (!move_uploaded_file($fotoTemporaria, $diretorioFotos . '/' . $nomeFoto)) {
      $conn->rollback();
      send(['status' => 500, 'message' => 'Não foi possível salvar a foto do carrinho']);
    }
    $fotoCaminho = '/uploads/estoque/carrinhos/' . $nomeFoto;
  }

  $stmtCor = $conn->prepare('SELECT cor FROM producao_produto_cores WHERE marca_id=? AND produto_id=?');
  $stmtCor->bind_param('is', $marcaId, $produtoId); $stmtCor->execute();
  $corProduto = $stmtCor->get_result()->fetch_assoc()['cor'] ?? null;
  $produtoNome = $produto['nome'] ?? '';
  $registradoEm = producaoAlinharRegistroEtapa($execucao, producaoAgora($conn));
  $stmt = $conn->prepare('INSERT INTO estoque_movimentos (fabrica_id, marca_id, operacao, produto_id, produto_nome, quantidade, foto_carrinho, estoque_anterior, estoque_atual, usuario_id, registrado_em, execucao_id, cor_produto) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
  $stmt->bind_param('iisssdsddisis', $fabricaId, $marcaId, $operacao, $produtoId, $produtoNome, $quantidade, $fotoCaminho, $estoqueAnterior, $estoqueAtual, $usuarioId, $registradoEm, $execucaoId, $corProduto);
  if (!$stmt->execute()) {
    $conn->rollback();
    send(['status' => 500, 'message' => 'O saldo foi enviado ao Gestão Click, mas não foi possível salvar o histórico local']);
  }
  try {
    if ($operacao === 'entrada_carrinho') {
      estoqueCicloRegistrarPacotes($conn, $fabricaId, $marcaId, (string) $marca['nome'], $produtoId, $produtoNome, $quantidade);
    } else {
      $tipoMateriaPrima = estoqueCicloTipoMateriaPrima($operacao);
      if ($tipoMateriaPrima !== null) {
        estoqueCicloRegistrarSaida($conn, $fabricaId, $tipoMateriaPrima, $produtoId, $produtoNome, $marcaId, (string) $marca['nome'], (int) $stmt->insert_id, $quantidade);
      }
    }
  } catch (Throwable $e) {
    $conn->rollback();
    send(['status' => 500, 'message' => 'O saldo foi enviado ao Gestão Click, mas não foi possível salvar o histórico do ciclo de consumo']);
  }

  $avisoConcentrado = null;
  $itensExecucao = [];
  if ($operacao === 'entrada_carrinho') {
    $stmtUltimoConcentrado = $conn->prepare("SELECT m.produto_nome, m.marca_id, ma.nome AS marca_nome FROM estoque_movimentos m INNER JOIN marcas ma ON ma.id=m.marca_id WHERE m.execucao_id=? AND m.operacao='saida_concentrado' ORDER BY m.registrado_em DESC, m.id DESC LIMIT 1");
    $stmtUltimoConcentrado->bind_param('i', $execucaoId);
    $stmtUltimoConcentrado->execute();
    $ultimoConcentrado = $stmtUltimoConcentrado->get_result()->fetch_assoc();

    $stmtItens = $conn->prepare('SELECT m.operacao, m.produto_nome, m.quantidade, ma.nome AS marca_nome FROM estoque_movimentos m INNER JOIN marcas ma ON ma.id=m.marca_id WHERE m.execucao_id=? ORDER BY m.registrado_em DESC, m.id DESC');
    $stmtItens->bind_param('i', $execucaoId);
    $stmtItens->execute();
    $itensExecucao = $stmtItens->get_result()->fetch_all(MYSQLI_ASSOC);

    $mesmaMarca = $ultimoConcentrado
      && estoqueTextoNormalizar((string) $ultimoConcentrado['marca_nome']) === estoqueTextoNormalizar((string) $marca['nome']);
    $mesmoSabor = $ultimoConcentrado
      && estoqueSaborNormalizar($produtoNome, (string) $marca['nome']) !== ''
      && estoqueSaborNormalizar($produtoNome, (string) $marca['nome']) === estoqueSaborNormalizar((string) $ultimoConcentrado['produto_nome'], (string) $ultimoConcentrado['marca_nome']);
    if (!$ultimoConcentrado || !$mesmaMarca || !$mesmoSabor) {
      $avisoConcentrado = [
        'titulo' => 'Confira o concentrado deste pacote',
        'mensagem' => !$ultimoConcentrado
          ? 'Não há concentrado lançado nesta produção. O concentrado pode estar ausente; confira os itens lançados e registre o concentrado do pacote.'
          : 'O último concentrado lançado nesta produção pode estar ausente ou divergente do pacote. Confira os itens lançados antes de continuar.',
        'pacote_nome' => $produtoNome,
        'marca_nome' => (string) $marca['nome'],
        'marca_id' => $marcaId
      ];
    }
  }

  $conn->commit();

  producaoEvento($conn, $execucaoId, $operacao === 'entrada_carrinho' ? 'producao' : 'materia_prima', $operacao === 'entrada_carrinho' ? 'Carrinho produzido' : 'Saída de matéria-prima', $produtoNome . ' · ' . $quantidade, false, null, (int)$stmt->insert_id, $registradoEm);
  if ($operacao === 'entrada_carrinho' && $corProduto) {
    $updateCor = $conn->prepare('UPDATE producao_execucoes SET ultima_cor=? WHERE id=?');
    $updateCor->bind_param('si', $corProduto, $execucaoId); $updateCor->execute();
  }

  send([
    'status' => 200,
    'message' => $operacao === 'entrada_carrinho' ? 'Entrada do carrinho registrada no Gestão Click' : 'Saída registrada no Gestão Click',
    'produto_nome' => $produtoNome,
    'quantidade' => $quantidade,
    'estoque_anterior' => $estoqueAnterior,
    'estoque_atual' => $estoqueAtual,
    'aviso_concentrado' => $avisoConcentrado,
    'itens_execucao' => $itensExecucao
  ]);

?>
