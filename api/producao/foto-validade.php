<?php
include $_SERVER['DOCUMENT_ROOT'].'/server/funcs/access.php';
accessApi('estoque_foto', 'visualizar');
include_once $_SERVER['DOCUMENT_ROOT'].'/server/funcs/estoque.php';
$fotoId = (int) ($_GET['id'] ?? 0);
if ($fotoId < 1) send(['status' => 404, 'message' => 'Foto não encontrada']);
$fabrica = estoqueFabricaAtual($conn);
$fabricaId = (int) $fabrica['id'];
$usuarioId = (int) $_SESSION['id'];
$admin = fabricaAdmin();
$sql = 'SELECT caminho_foto FROM producao_fotos_validade WHERE id=? AND fabrica_id=?';
if (!$admin) $sql .= ' AND gerente_id=?';
$sql .= ' LIMIT 1';
$stmt = $conn->prepare($sql);
if ($admin) $stmt->bind_param('ii', $fotoId, $fabricaId);
else $stmt->bind_param('iii', $fotoId, $fabricaId, $usuarioId);
$stmt->execute();
$registro = $stmt->get_result()->fetch_assoc();
if (!$registro || empty($registro['caminho_foto']) || !str_starts_with($registro['caminho_foto'], '/uploads/estoque/validade/')) {
  send(['status' => 404, 'message' => 'Foto não encontrada']);
}
$pasta = realpath($_SERVER['DOCUMENT_ROOT'] . '/uploads/estoque/validade');
$arquivo = realpath($_SERVER['DOCUMENT_ROOT'] . $registro['caminho_foto']);
if (!$pasta || !$arquivo || !str_starts_with($arquivo, $pasta . DIRECTORY_SEPARATOR) || !is_file($arquivo)) {
  send(['status' => 404, 'message' => 'Foto não encontrada']);
}
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($arquivo);
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) send(['status' => 415, 'message' => 'Formato de foto não permitido']);
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($arquivo));
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
readfile($arquivo);
?>
