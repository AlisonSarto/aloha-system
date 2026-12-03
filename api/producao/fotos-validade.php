<?php
include $_SERVER['DOCUMENT_ROOT'].'/server/funcs/access.php';
accessApi('estoque_operacao', $_SERVER['REQUEST_METHOD'] === 'POST' ? 'adicionar' : 'visualizar');
include_once $_SERVER['DOCUMENT_ROOT'].'/server/funcs/estoque.php';
include_once $_SERVER['DOCUMENT_ROOT'].'/server/funcs/producao.php';

$fabrica = estoqueFabricaAtual($conn);
$fabricaId = (int) $fabrica['id'];
$usuarioId = (int) $_SESSION['id'];
$execucao = producaoExecucaoAtiva($conn, $usuarioId, $fabricaId);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
  if (!$execucao) send(['status' => 200, 'pendentes' => []]);
  producaoSincronizarFotosValidade($conn, $execucao);
  $pendentes = producaoFotosValidadePendentes($conn, (int) $execucao['id']);
  send(['status' => 200, 'pendentes' => array_map(static function(array $item): array {
    $previsto = new DateTimeImmutable($item['previsto_em'], new DateTimeZone('Etc/GMT+3'));
    return [
      'id' => (int) $item['id'],
      'previsto_em' => $item['previsto_em'],
      'previsto_formatado' => $previsto->format('d/m/Y H:i'),
      'atrasada' => $previsto < new DateTimeImmutable('now', new DateTimeZone('Etc/GMT+3'))
    ];
  }, $pendentes)]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') send(['status' => 405, 'message' => 'Método não aceitado']);
if (!$execucao) send(['status' => 409, 'message' => 'Inicie uma produção antes de enviar a foto']);
producaoSincronizarFotosValidade($conn, $execucao);
$pendentes = producaoFotosValidadePendentes($conn, (int) $execucao['id']);
$fotoId = (int) ($_POST['foto_id'] ?? 0);
if (!$pendentes || (int) $pendentes[0]['id'] !== $fotoId) {
  send(['status' => 409, 'message' => 'Esta cobrança não está mais pendente. Atualize o painel.']);
}

$foto = $_FILES['foto'] ?? null;
if (!$foto || ($foto['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
  send(['status' => 400, 'message' => 'Tire ou selecione a foto da etiqueta de validade']);
}
if (($foto['size'] ?? 0) < 1 || $foto['size'] > 8 * 1024 * 1024 || !is_uploaded_file($foto['tmp_name'])) {
  send(['status' => 400, 'message' => 'A foto deve ter até 8 MB']);
}
$imagem = @getimagesize($foto['tmp_name']);
$extensoesImagem = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
if (!$imagem || !isset($extensoesImagem[$imagem[2]])) {
  send(['status' => 400, 'message' => 'Envie uma foto válida em JPEG, PNG ou WebP']);
}

$diretorio = $_SERVER['DOCUMENT_ROOT'] . '/uploads/estoque/validade';
if (!is_dir($diretorio) && !mkdir($diretorio, 0750, true) && !is_dir($diretorio)) {
  send(['status' => 500, 'message' => 'Não foi possível salvar a foto da validade']);
}
$nomeFoto = bin2hex(random_bytes(16)) . '.' . $extensoesImagem[$imagem[2]];
$arquivo = $diretorio . '/' . $nomeFoto;
if (!move_uploaded_file($foto['tmp_name'], $arquivo)) {
  send(['status' => 500, 'message' => 'Não foi possível salvar a foto da validade']);
}
$caminho = '/uploads/estoque/validade/' . $nomeFoto;
$capturado = (new DateTimeImmutable('now', new DateTimeZone('Etc/GMT+3')))->format('Y-m-d H:i:s');
$previsto = $pendentes[0]['previsto_em'];

try {
  $conn->begin_transaction();
  $registro = $conn->prepare('SELECT evento_id FROM producao_fotos_validade WHERE id=? AND execucao_id=? AND fabrica_id=? AND gerente_id=? AND caminho_foto IS NULL FOR UPDATE');
  $execucaoId = (int) $execucao['id'];
  $registro->bind_param('iiii', $fotoId, $execucaoId, $fabricaId, $usuarioId);
  $registro->execute();
  $row = $registro->get_result()->fetch_assoc();
  if (!$row) {
    $conn->rollback();
    unlink($arquivo);
    send(['status' => 409, 'message' => 'Esta cobrança já foi respondida. Atualize o painel.']);
  }
  $salvar = $conn->prepare('UPDATE producao_fotos_validade SET caminho_foto=?,capturado_em=? WHERE id=? AND caminho_foto IS NULL');
  $salvar->bind_param('ssi', $caminho, $capturado, $fotoId);
  $salvar->execute();
  $eventoId = (int) ($row['evento_id'] ?? 0);
  if ($eventoId) {
    $previstoFormatado = (new DateTimeImmutable($previsto, new DateTimeZone('Etc/GMT+3')))->format('H:i');
    $capturadoFormatado = (new DateTimeImmutable($capturado, new DateTimeZone('Etc/GMT+3')))->format('H:i');
    $detalhes = 'Prevista para ' . $previstoFormatado . ' · Foto registrada às ' . $capturadoFormatado;
    $atualizarEvento = $conn->prepare("UPDATE producao_eventos SET titulo='Foto da validade registrada',detalhes=? WHERE id=?");
    $atualizarEvento->bind_param('si', $detalhes, $eventoId);
    $atualizarEvento->execute();
  }
  $conn->commit();
} catch (Throwable $erro) {
  try { $conn->rollback(); } catch (Throwable $ignorado) {}
  if (is_file($arquivo)) unlink($arquivo);
  error_log('[foto-validade] ' . $erro->getMessage());
  send(['status' => 500, 'message' => 'Não foi possível registrar a foto. Tente novamente.']);
}

send(['status' => 200, 'message' => 'Foto da validade registrada.']);
?>
