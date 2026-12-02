<?php
include $_SERVER['DOCUMENT_ROOT'].'/server/funcs/access.php'; accessApi('estoque_operacao','visualizar');
include_once $_SERVER['DOCUMENT_ROOT'].'/server/funcs/estoque.php'; include_once $_SERVER['DOCUMENT_ROOT'].'/server/funcs/producao.php';
if($_SERVER['REQUEST_METHOD']!=='GET')send(['status'=>405,'message'=>'Método não aceitado']);
$f=estoqueFabricaAtual($conn);$uid=(int)$_SESSION['id'];$run=producaoExecucaoAtiva($conn,$uid,(int)$f['id']);
if(!$run)send(['status'=>200,'alertas'=>[]]);
$s=$conn->prepare("SELECT o.id,a.codigo,a.titulo,a.mensagem,a.tipo,o.vence_em FROM producao_alerta_ocorrencias o JOIN producao_alertas a ON a.id=o.alerta_id WHERE o.execucao_id=? AND o.estado='pendente' AND o.notificar_em<=NOW() ORDER BY o.criado_em");$s->bind_param('i',$run['id']);$s->execute();
send(['status'=>200,'alertas'=>$s->get_result()->fetch_all(MYSQLI_ASSOC)]);
?>
