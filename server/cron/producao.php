<?php
$_SERVER['DOCUMENT_ROOT'] = dirname(__DIR__, 2);
require $_SERVER['DOCUMENT_ROOT'].'/server/db/connect.php';
require_once $_SERVER['DOCUMENT_ROOT'].'/server/funcs/producao.php';
$now = new DateTimeImmutable('now', new DateTimeZone('Etc/GMT+3'));
$runs = $conn->query("SELECT e.*,t.nome turno_nome,t.inicio turno_inicio,t.fim turno_fim,t.almoco_inicio,t.almoco_fim FROM producao_execucoes e JOIN producao_turnos t ON t.id=e.turno_id WHERE e.status IN ('ativa','pausa')");
while ($run = $runs->fetch_assoc()) {
  $id=(int)$run['id']; $start=new DateTimeImmutable($run['inicio'],new DateTimeZone('Etc/GMT+3'));
  foreach (['almoco','fim_almoco','fim_turno'] as $code) {
    if ($code==='almoco' && ((int)$run['almoco_ignorado']===1 || $run['status']!=='ativa')) continue;
    if ($code==='fim_almoco' && (empty($run['almoco_fim']) || $run['status']!=='pausa')) continue;
    if ($code==='almoco' && empty($run['almoco_inicio'])) continue;
    $slot=$code==='almoco'?$run['almoco_inicio']:($code==='fim_almoco'?$run['almoco_fim']:$run['turno_fim']);
    $base=$start->setTime((int)substr($slot,0,2),(int)substr($slot,3,2));
    if($base<$start) $base=$base->modify('+1 day');
    if($now<$base) continue;
    $key=$code.':'.$id.':'.$base->format('YmdHi');
    $q=$conn->prepare('SELECT id,minuto_tolerancia,minutos_resposta,titulo,mensagem,tipo,habilitado FROM producao_alertas WHERE fabrica_id=? AND codigo=? LIMIT 1');$q->bind_param('is',$run['fabrica_id'],$code);$q->execute();$a=$q->get_result()->fetch_assoc();
    if(!$a||!$a['habilitado'])continue;
    $alertAt=$base->modify('+'.(int)$a['minuto_tolerancia'].' minutes');if($now<$alertAt)continue;
    $created=$conn->prepare("INSERT IGNORE INTO producao_alerta_ocorrencias (alerta_id,execucao_id,chave_ocorrencia,estado,criado_em,notificar_em,vence_em) VALUES (?,?,?,'pendente',NOW(),?,DATE_ADD(NOW(),INTERVAL ? MINUTE))");$aid=(int)$a['id'];$response=(int)$a['minutos_resposta'];$alertAtSql=$alertAt->format('Y-m-d H:i:s');$created->bind_param('iissi',$aid,$id,$key,$alertAtSql,$response);$created->execute();
  }
}
$alerts=$conn->query("SELECT o.id,o.execucao_id,o.alerta_id,a.codigo,a.titulo,a.alvo_automatico,a.fabrica_id FROM producao_alerta_ocorrencias o JOIN producao_alertas a ON a.id=o.alerta_id WHERE o.estado='pendente' AND o.notificar_em<=NOW() AND o.vence_em<=NOW() FOR UPDATE");
while($occ=$alerts->fetch_assoc()){
 $conn->begin_transaction();
 $lock=$conn->prepare("SELECT estado FROM producao_alerta_ocorrencias WHERE id=? FOR UPDATE");$lock->bind_param('i',$occ['id']);$lock->execute();if(($lock->get_result()->fetch_assoc()['estado']??'')!=='pendente'){$conn->commit();continue;}
 $exec=(int)($occ['execucao_id']??0);$code=$occ['codigo'];$title=$occ['titulo'];
 $resumoExecucao=null;
 if($exec>0&&$code==='almoco')producaoTransicionarExecucao($conn,$exec,'ativa','pausa','pausa','Início do almoço automático','Aviso sem resposta',true,'auto-almoco:'.$occ['id']);
 if($exec>0&&$code==='fim_almoco')producaoTransicionarExecucao($conn,$exec,'pausa','ativa','retorno','Fim do almoço automático','Aviso sem resposta',true,'auto-retorno:'.$occ['id']);
 if($exec>0&&$code==='fim_turno'){
   $status=$conn->prepare("SELECT status FROM producao_execucoes WHERE id=?");$status->bind_param('i',$exec);$status->execute();$currentStatus=$status->get_result()->fetch_assoc()['status']??null;
   if(in_array($currentStatus,['ativa','pausa'],true)&&producaoTransicionarExecucao($conn,$exec,$currentStatus,'encerrada','fim','Fim automático do turno','Aviso sem resposta',true,'auto-fim:'.$occ['id']))$resumoExecucao=$exec;
 }
 if($exec>0&&$code===null)producaoEvento($conn,$exec,'aviso',$title,'Alerta sem resposta',true,'auto-alerta:'.$occ['id']);
 $s=$conn->prepare("UPDATE producao_alerta_ocorrencias SET estado='automatico',respondido_em=NOW(),resposta='automatico' WHERE id=? AND estado='pendente'");$s->bind_param('i',$occ['id']);$s->execute();$conn->commit();
 if($resumoExecucao!==null)producaoEnviarResumoTurno($conn,$resumoExecucao);
}
// Materializa alertas informativos uma vez por dia e execução ativa.
$custom=$conn->query("SELECT a.*,e.id execucao_id FROM producao_alertas a JOIN producao_execucoes e ON e.fabrica_id=a.fabrica_id AND e.status IN ('ativa','pausa') WHERE a.chave_sistema=0 AND a.habilitado=1 AND a.horario IS NOT NULL");
while($a=$custom->fetch_assoc()){$due=$now->setTime((int)substr($a['horario'],0,2),(int)substr($a['horario'],3,2));if($now<$due)continue;if($a['recorrencia']==='semanal'&&(int)$now->format('N')!==1)continue;$id=(int)$a['id'];$eid=(int)$a['execucao_id'];$key='custom:'.$id.':'.$eid.':'.$now->format('Ymd');$minutes=(int)$a['minutos_resposta'];$dueSql=$due->format('Y-m-d H:i:s');$s=$conn->prepare("INSERT IGNORE INTO producao_alerta_ocorrencias (alerta_id,execucao_id,chave_ocorrencia,estado,criado_em,notificar_em,vence_em) VALUES (?,?,?,'pendente',NOW(),?,DATE_ADD(NOW(),INTERVAL ? MINUTE))");$s->bind_param('iissi',$id,$eid,$key,$dueSql,$minutes);$s->execute();}
?>
