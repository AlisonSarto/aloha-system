<?php
set_error_handler(static function(int $severity,string $message,string $file,int $line): bool {
 if(!(error_reporting()&$severity))return false;
 throw new ErrorException($message,0,$severity,$file,$line);
});
set_exception_handler(static function(Throwable $e): void {
 global $conn;
 if(isset($conn)&&$conn instanceof mysqli){try{$conn->rollback();}catch(Throwable $ignored){}}
 error_log('[producao-acao] '.$e->getMessage().' em '.$e->getFile().':'.$e->getLine());
 if(!headers_sent()){http_response_code(500);header('Content-Type: application/json; charset=utf-8');}
 echo json_encode(['status'=>500,'message'=>'Falha ao processar a ação de produção. Tente novamente; se persistir, informe o administrador.'],JSON_UNESCAPED_UNICODE);
});
include $_SERVER['DOCUMENT_ROOT'].'/server/funcs/access.php'; accessApi('estoque_operacao','adicionar');
include_once $_SERVER['DOCUMENT_ROOT'].'/server/funcs/estoque.php'; include_once $_SERVER['DOCUMENT_ROOT'].'/server/funcs/producao.php';
if($_SERVER['REQUEST_METHOD']!=='POST')send(['status'=>405,'message'=>'Método não aceitado']);
$f=estoqueFabricaAtual($conn);$fid=(int)$f['id'];$uid=(int)$_SESSION['id'];$acao=$_POST['acao']??'';$run=producaoExecucaoAtiva($conn,$uid,$fid);
if($acao==='iniciar'){
 if($run)producaoJson(['message'=>'Você já tem uma execução ativa.'],409);
 $turno=(int)($_POST['turno_id']??0);$s=$conn->prepare('SELECT id,nome FROM producao_turnos WHERE id=? AND fabrica_id=? AND gerente_id=? AND ativo=1');$s->bind_param('iii',$turno,$fid,$uid);$s->execute();$t=$s->get_result()->fetch_assoc();if(!$t)producaoJson(['message'=>'Turno inválido ou sem acesso.'],403);
 $ids=$_POST['pessoas']??[];if(!is_array($ids))$ids=[];$ids=array_values(array_unique(array_filter(array_map('intval',$ids),static fn($id)=>$id>0)));
 try{
  $conn->begin_transaction();$lock=$conn->prepare('SELECT id FROM usuarios WHERE id=? FOR UPDATE');$lock->bind_param('i',$uid);$lock->execute();$lockedUser=$lock->get_result()->fetch_assoc();if(!$lockedUser)throw new RuntimeException('Gerente não encontrado para iniciar a produção.');$recheck=producaoExecucaoAtiva($conn,$uid,$fid);if($recheck){$conn->rollback();producaoJson(['message'=>'Você já tem uma execução ativa.'],409);}$s=$conn->prepare("INSERT INTO producao_execucoes (turno_id,fabrica_id,gerente_id,inicio,status) VALUES (?,?,?,NOW(),'ativa')");$s->bind_param('iii',$turno,$fid,$uid);$s->execute();$eid=(int)$conn->insert_id;
  $s=$conn->prepare('SELECT pessoa_id FROM producao_turno_pessoas WHERE turno_id=?');$s->bind_param('i',$turno);$s->execute();$allowed=array_map('intval',array_column($s->get_result()->fetch_all(MYSQLI_ASSOC),'pessoa_id'));$ins=$conn->prepare('INSERT INTO producao_execucao_pessoas (execucao_id,pessoa_id,presente) SELECT ?,id,1 FROM producao_pessoas WHERE id=? AND fabrica_id=? AND ativo=1');foreach($ids as $person){if(in_array($person,$allowed,true)){$ins->bind_param('iii',$eid,$person,$fid);$ins->execute();}}
  producaoEvento($conn,$eid,'inicio','Início do turno',$t['nome']);$conn->commit();
 }catch(Throwable $e){error_log('[producao-iniciar] usuario='.$uid.' turno='.$turno.' erro='.$e->getMessage());try{$conn->rollback();}catch(Throwable $rollbackError){error_log('[producao-iniciar-rollback] usuario='.$uid.' erro='.$rollbackError->getMessage());}producaoJson(['message'=>'Falha ao registrar o início da produção. Tente novamente; se persistir, informe o administrador.'],500);}
 producaoJson(['message'=>'Produção iniciada.','execucao_id'=>$eid]);
}
if(!$run)producaoJson(['message'=>'Inicie uma produção antes de continuar.'],409);$eid=(int)$run['id'];
producaoSincronizarFotosValidade($conn,$run);
if(producaoFotosValidadePendentes($conn,$eid))producaoJson(['message'=>'Envie a foto da etiqueta de validade pendente antes de continuar.'],423);
if($acao==='encerrar'){$s=$conn->prepare("UPDATE producao_execucoes SET status='encerrada',fim=NOW() WHERE id=? AND status IN ('ativa','pausa')");$s->bind_param('i',$eid);$s->execute();if($s->affected_rows)producaoEvento($conn,$eid,'fim','Fim do turno','',false,'fim:'.$eid);producaoJson(['message'=>'Turno encerrado.']);}
if($acao==='almoco') {if(empty($run['almoco_inicio']))producaoJson(['message'=>'Este turno não tem horário de almoço configurado.'],400);$s=$conn->prepare("UPDATE producao_execucoes SET status='pausa' WHERE id=? AND status='ativa'");$s->bind_param('i',$eid);$s->execute();if(!$s->affected_rows)producaoJson(['message'=>'O turno já está em pausa.'],409);producaoEvento($conn,$eid,'pausa','Início do almoço','',false,'pausa:'.$eid);producaoJson(['message'=>'Almoço iniciado.']);}
 if($acao==='retorno'){$s=$conn->prepare("UPDATE producao_execucoes SET status='ativa' WHERE id=? AND status='pausa'");$s->bind_param('i',$eid);$s->execute();if(!$s->affected_rows)producaoJson(['message'=>'O turno não está em pausa.'],409);producaoEvento($conn,$eid,'retorno','Fim do almoço','',false,'retorno:'.$eid);producaoJson(['message'=>'Retorno registrado.']);}
if($acao==='alerta'){$id=(int)($_POST['ocorrencia_id']??0);$resposta=$_POST['resposta']??'confirmar';$s=$conn->prepare("SELECT o.id,a.id alerta_id,a.codigo FROM producao_alerta_ocorrencias o JOIN producao_alertas a ON a.id=o.alerta_id WHERE o.id=? AND o.execucao_id=? AND o.estado='pendente'");$s->bind_param('ii',$id,$eid);$s->execute();$oc=$s->get_result()->fetch_assoc();if(!$oc)producaoJson(['message'=>'Este aviso já foi tratado.'],404);
 $permitidas=['almoco'=>['iniciar_almoco','adiar','sem_almoco'],'fim_almoco'=>['retornar'],'fim_turno'=>['encerrar_turno','adiar_fim'],null=>['confirmar']];if(!in_array($resposta,$permitidas[$oc['codigo']]??['confirmar'],true))producaoJson(['message'=>'Resposta inválida para este aviso.'],400);
 if($resposta==='adiar'){$horario=trim($_POST['horario']??'');if(!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/',$horario))producaoJson(['message'=>'Informe o horário para adiar.'],400);$base=(new DateTimeImmutable('today',new DateTimeZone('Etc/GMT+3')))->setTime((int)substr($horario,0,2),(int)substr($horario,3,2));if($base<=new DateTimeImmutable('now',new DateTimeZone('Etc/GMT+3'))) $base=$base->modify('+1 day');$chave='adiado:'.$eid.':'.$base->format('YmdHi');$vence=$base->modify('+10 minutes')->format('Y-m-d H:i:s');$notificar=$base->format('Y-m-d H:i:s');$s=$conn->prepare("INSERT IGNORE INTO producao_alerta_ocorrencias (alerta_id,execucao_id,chave_ocorrencia,estado,criado_em,notificar_em,vence_em) VALUES (?,?,?,'pendente',NOW(),?,?)");$s->bind_param('iisss',$oc['alerta_id'],$eid,$chave,$notificar,$vence);$s->execute();}
 if($resposta==='adiar_fim'){$base=(new DateTimeImmutable('now',new DateTimeZone('Etc/GMT+3')))->modify('+10 minutes');$chave='adiar-fim:'.$eid.':'.$base->format('YmdHi');$notificar=$base->format('Y-m-d H:i:s');$vence=$base->modify('+10 minutes')->format('Y-m-d H:i:s');$s=$conn->prepare("INSERT IGNORE INTO producao_alerta_ocorrencias (alerta_id,execucao_id,chave_ocorrencia,estado,criado_em,notificar_em,vence_em) VALUES (?,?,?,'pendente',NOW(),?,?)");$s->bind_param('iisss',$oc['alerta_id'],$eid,$chave,$notificar,$vence);$s->execute();}
 if($resposta==='iniciar_almoco'){$s=$conn->prepare("UPDATE producao_execucoes SET status='pausa' WHERE id=? AND status='ativa'");$s->bind_param('i',$eid);$s->execute();if($s->affected_rows)producaoEvento($conn,$eid,'pausa','Início do almoço','',false,'pausa:'.$eid);}
 if($resposta==='retornar'){$s=$conn->prepare("UPDATE producao_execucoes SET status='ativa' WHERE id=? AND status='pausa'");$s->bind_param('i',$eid);$s->execute();if($s->affected_rows)producaoEvento($conn,$eid,'retorno','Fim do almoço','',false,'retorno:'.$eid);}
 if($resposta==='encerrar_turno'){$s=$conn->prepare("UPDATE producao_execucoes SET status='encerrada',fim=NOW() WHERE id=? AND status IN ('ativa','pausa')");$s->bind_param('i',$eid);$s->execute();if($s->affected_rows)producaoEvento($conn,$eid,'fim','Fim do turno','',false,'fim:'.$eid);}
 if($resposta==='sem_almoco'){$s=$conn->prepare('UPDATE producao_execucoes SET almoco_ignorado=1 WHERE id=?');$s->bind_param('i',$eid);$s->execute();producaoEvento($conn,$eid,'aviso','Almoço não realizado','Confirmado pelo gerente');}
 if($resposta==='confirmar')producaoEvento($conn,$eid,'aviso','Aviso confirmado','Leitura confirmada pelo gerente');
 $s=$conn->prepare("UPDATE producao_alerta_ocorrencias SET estado='respondida',respondido_em=NOW(),resposta=? WHERE id=?");$s->bind_param('si',$resposta,$id);$s->execute();producaoJson(['message'=>'Aviso respondido.']);}
producaoJson(['message'=>'Ação inválida.'],400);
?>
