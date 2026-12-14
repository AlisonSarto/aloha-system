<?php
include $_SERVER['DOCUMENT_ROOT'].'/server/funcs/access.php';
accessApi('estoque_relatorio', 'visualizar');
include_once $_SERVER['DOCUMENT_ROOT'].'/server/funcs/estoque.php';
$id=(int)($_GET['id']??0);if($id<1)send(['status'=>404,'message'=>'Foto não encontrada']);
$fabrica=estoqueFabricaAtual($conn);$fabricaId=(int)$fabrica['id'];
$stmt=$conn->prepare('SELECT p.caminho_foto FROM producao_execucao_presencas p JOIN producao_execucoes e ON e.id=p.execucao_id WHERE p.id=? AND e.fabrica_id=? LIMIT 1');
$stmt->bind_param('ii',$id,$fabricaId);$stmt->execute();$row=$stmt->get_result()->fetch_assoc();
if(!$row||empty($row['caminho_foto'])||!str_starts_with($row['caminho_foto'],'/uploads/producao/presencas/'))send(['status'=>404,'message'=>'Foto não encontrada']);
$directory=realpath($_SERVER['DOCUMENT_ROOT'].'/uploads/producao/presencas');$file=realpath($_SERVER['DOCUMENT_ROOT'].$row['caminho_foto']);
if(!$directory||!$file||!str_starts_with($file,$directory.DIRECTORY_SEPARATOR)||!is_file($file))send(['status'=>404,'message'=>'Foto não encontrada']);
header('Content-Type: image/jpeg');header('Content-Length: '.filesize($file));header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');readfile($file);
?>
