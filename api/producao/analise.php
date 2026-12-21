<?php
include $_SERVER['DOCUMENT_ROOT'].'/server/funcs/access.php';
accessApi('estoque_relatorio', 'visualizar');
include_once $_SERVER['DOCUMENT_ROOT'].'/server/funcs/estoque.php';
include_once $_SERVER['DOCUMENT_ROOT'].'/server/funcs/producao.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') send(['status' => 405, 'message' => 'Método não aceitado']);
$fabrica = estoqueFabricaAtual($conn);
$fabricaId = (int) $fabrica['id'];
$acao = $_GET['acao'] ?? 'lista';
$timezone = new DateTimeZone('Etc/GMT+3');

function analiseDataLocal(?string $texto, DateTimeZone $timezone): ?DateTimeImmutable {
  if (!$texto) return null;
  $data = DateTimeImmutable::createFromFormat('!Y-m-d', $texto, $timezone);
  $erros = DateTimeImmutable::getLastErrors();
  return $data && (!$erros || (!$erros['warning_count'] && !$erros['error_count'])) && $data->format('Y-m-d') === $texto ? $data : null;
}
function analiseDataHora(?string $texto, DateTimeZone $timezone): ?DateTimeImmutable {
  return $texto ? DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $texto, $timezone) ?: null : null;
}
function analiseFormatoData(?string $texto, DateTimeZone $timezone): ?string {
  $data = analiseDataHora($texto, $timezone);
  return $data ? $data->format('d/m/Y H:i') : null;
}

if ($acao === 'lista') {
  $hoje = new DateTimeImmutable('today', $timezone);
  $dataTexto = trim($_GET['data'] ?? $hoje->format('Y-m-d'));
  $data = analiseDataLocal($dataTexto, $timezone);
  if (!$data) send(['status' => 400, 'message' => 'Informe uma data válida']);
  $inicio = $data->format('Y-m-d 00:00:00');
  $fim = $data->modify('+1 day')->format('Y-m-d 00:00:00');
  $stmt = $conn->prepare("SELECT e.id,e.status,e.inicio,e.fim,t.nome turno_nome,COALESCE(u.nome,'Gerente removido') gerente_nome,
    (SELECT COALESCE(SUM(m.quantidade),0) FROM estoque_movimentos m WHERE m.execucao_id=e.id AND m.operacao='entrada_carrinho') pacotes
    FROM producao_execucoes e JOIN producao_turnos t ON t.id=e.turno_id LEFT JOIN usuarios u ON u.id=e.gerente_id
    WHERE e.fabrica_id=? AND e.inicio>=? AND e.inicio<? ORDER BY e.inicio DESC,e.id DESC");
  if (!$stmt) send(['status' => 500, 'message' => 'Não foi possível preparar a lista de execuções']);
  $stmt->bind_param('iss', $fabricaId, $inicio, $fim);
  if (!$stmt->execute()) send(['status' => 500, 'message' => 'Não foi possível carregar as execuções']);
  $execucoes = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
  foreach ($execucoes as &$execucao) {
    $execucao['id'] = (int) $execucao['id'];
    $execucao['pacotes'] = (float) $execucao['pacotes'];
    $execucao['inicio'] = analiseFormatoData($execucao['inicio'], $timezone);
    $execucao['fim'] = analiseFormatoData($execucao['fim'], $timezone);
  }
  unset($execucao);
  send(['status' => 200, 'fabrica_nome' => $fabrica['nome'], 'data' => $dataTexto, 'execucoes' => $execucoes]);
}

if ($acao !== 'detalhe') send(['status' => 400, 'message' => 'Consulta inválida']);
$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$id) send(['status' => 404, 'message' => 'Execução não encontrada']);
$stmt = $conn->prepare("SELECT e.id,e.fabrica_id,e.status,e.inicio,e.fim,e.gerente_id,t.nome turno_nome,t.almoco_inicio,
  COALESCE(u.nome,'Gerente removido') gerente_nome FROM producao_execucoes e JOIN producao_turnos t ON t.id=e.turno_id
  LEFT JOIN usuarios u ON u.id=e.gerente_id WHERE e.id=? AND e.fabrica_id=? LIMIT 1");
$stmt->bind_param('ii', $id, $fabricaId);
if (!$stmt->execute()) send(['status' => 500, 'message' => 'Não foi possível carregar a execução']);
$execucao = $stmt->get_result()->fetch_assoc();
if (!$execucao) send(['status' => 404, 'message' => 'Execução não encontrada']);
$execucao['id'] = (int) $execucao['id'];
$execucao['inicio_formatado'] = analiseFormatoData($execucao['inicio'], $timezone);
$execucao['fim_formatado'] = analiseFormatoData($execucao['fim'], $timezone);

$stmt = $conn->prepare('SELECT p.id,p.nome FROM producao_execucao_pessoas ep JOIN producao_pessoas p ON p.id=ep.pessoa_id WHERE ep.execucao_id=? AND ep.presente=1 ORDER BY p.nome');
$stmt->bind_param('i', $id); $stmt->execute();
$equipe = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt = $conn->prepare('SELECT pr.id,pr.pessoa_id,p.nome,pr.inicio,pr.fim,pr.caminho_foto FROM producao_execucao_presencas pr JOIN producao_pessoas p ON p.id=pr.pessoa_id WHERE pr.execucao_id=? ORDER BY pr.inicio,pr.id');
$stmt->bind_param('i', $id); $stmt->execute();
$presencas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
foreach ($presencas as &$presenca) { $presenca['foto_url'] = $presenca['caminho_foto'] ? '/api/producao/foto-presenca.php?id='.(int)$presenca['id'] : null; unset($presenca['caminho_foto']); }
unset($presenca);
$stmt = $conn->prepare('SELECT id,nome FROM producao_pessoas WHERE fabrica_id=? AND ativo=1 ORDER BY nome');
$stmt->bind_param('i', $fabricaId); $stmt->execute();
$pessoasDisponiveis = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$stmt = $conn->prepare("SELECT produto_id,produto_nome,SUM(quantidade) quantidade FROM estoque_movimentos WHERE execucao_id=? AND operacao='entrada_carrinho' GROUP BY produto_id,produto_nome ORDER BY produto_nome");
$stmt->bind_param('i', $id); $stmt->execute();
$produtos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$totalPacotes = 0;
foreach ($produtos as &$produto) { $produto['quantidade'] = (float) $produto['quantidade']; $totalPacotes += $produto['quantidade']; }
unset($produto);
$stmt = $conn->prepare("SELECT id,marca_id,produto_id,produto_nome,quantidade,cor_produto,registrado_em FROM estoque_movimentos WHERE execucao_id=? AND operacao='entrada_carrinho' ORDER BY registrado_em,id");
$stmt->bind_param('i', $id); $stmt->execute(); $carrinhos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
foreach ($carrinhos as &$carrinho) { $carrinho['id']=(int)$carrinho['id']; $carrinho['marca_id']=(int)$carrinho['marca_id']; $carrinho['quantidade']=(float)$carrinho['quantidade']; }
unset($carrinho);
$contagemEquipe = count($equipe);
$stmt = $conn->prepare('SELECT pacotes_por_hora FROM producao_metas WHERE fabrica_id=? AND colaboradores=? LIMIT 1');
$stmt->bind_param('ii', $fabricaId, $contagemEquipe); $stmt->execute();
$meta = $stmt->get_result()->fetch_assoc();
$metaHora = $meta ? (float) $meta['pacotes_por_hora'] : null;

$stmt = $conn->prepare("SELECT tipo,ocorrido_em FROM producao_eventos WHERE execucao_id=? AND tipo IN ('pausa','retorno','fim') ORDER BY ocorrido_em,id");
$stmt->bind_param('i', $id); $stmt->execute();
$eventosTempo = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$agora = new DateTimeImmutable('now', $timezone);
$cursor = analiseDataHora($execucao['inicio'], $timezone); $segundosAtivos = 0; $emProducao = true;
foreach ($eventosTempo as $evento) {
  $momento = analiseDataHora($evento['ocorrido_em'], $timezone);
  if (!$momento || !$cursor) continue;
  if ($evento['tipo'] === 'pausa' && $emProducao) { $segundosAtivos += max(0, $momento->getTimestamp() - $cursor->getTimestamp()); $emProducao = false; }
  elseif ($evento['tipo'] === 'retorno' && !$emProducao) { $cursor = $momento; $emProducao = true; }
  elseif ($evento['tipo'] === 'fim' && $emProducao) { $segundosAtivos += max(0, $momento->getTimestamp() - $cursor->getTimestamp()); $emProducao = false; }
}
if ($emProducao && $cursor) $segundosAtivos += max(0, $agora->getTimestamp() - $cursor->getTimestamp());
$ritmo = $segundosAtivos > 0 ? round($totalPacotes * 3600 / $segundosAtivos, 2) : 0;

$stmt = $conn->prepare("SELECT operacao,COALESCE(SUM(quantidade),0) quantidade FROM estoque_movimentos WHERE execucao_id=? AND operacao IN ('saida_concentrado','saida_bobina') GROUP BY operacao");
$stmt->bind_param('i', $id); $stmt->execute();
$insumos = ['concentrado_g' => 0, 'bobina_g' => 0];
foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $linha) $insumos[$linha['operacao'] === 'saida_concentrado' ? 'concentrado_g' : 'bobina_g'] = (float) $linha['quantidade'];

$stmt = $conn->prepare("SELECT e.id,e.movimento_id,e.tipo,e.titulo,e.detalhes,e.ocorrido_em,e.automatico,m.operacao,m.quantidade,m.produto_nome,m.marca_id,m.foto_carrinho,
  COALESCE(IF(m.foto_carrinho IS NULL,NULL,CONCAT('/api/estoque/foto?id=',m.id)),IF(pv.caminho_foto IS NULL,NULL,CONCAT('/api/producao/foto-validade.php?id=',pv.id))) foto_url
  FROM producao_eventos e LEFT JOIN estoque_movimentos m ON m.id=e.movimento_id LEFT JOIN producao_fotos_validade pv ON pv.evento_id=e.id
  WHERE e.execucao_id=? ORDER BY e.ocorrido_em DESC,e.id DESC");
$stmt->bind_param('i', $id); $stmt->execute();
$eventos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
foreach ($eventos as &$evento) {
  $evento['id'] = (int) $evento['id']; $evento['automatico'] = (bool) $evento['automatico'];
  $evento['movimento_id'] = $evento['movimento_id'] === null ? null : (int)$evento['movimento_id'];
  $evento['quantidade'] = $evento['quantidade'] === null ? null : (float) $evento['quantidade'];
  $evento['ocorrido_em'] = analiseFormatoData($evento['ocorrido_em'], $timezone);
  unset($evento['foto_carrinho']);
}
unset($evento);

send(['status' => 200, 'fabrica_nome' => $fabrica['nome'], 'execucao' => $execucao, 'equipe' => $equipe, 'presencas' => $presencas, 'pessoas_disponiveis' => $pessoasDisponiveis,
  'equipe_total' => $contagemEquipe, 'pacotes_total' => $totalPacotes, 'produtos' => $produtos, 'carrinhos' => $carrinhos,
  'meta_pacotes_hora' => $metaHora, 'ritmo_pacotes_hora' => $ritmo, 'insumos' => $insumos, 'eventos' => $eventos]);
?>
