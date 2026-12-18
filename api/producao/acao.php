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
function producaoValidarFotoPresenca(string $key): array {
 $f=$_FILES['fotos']??null;
 if(!$f||!isset($f['error'][$key])||$f['error'][$key]!==UPLOAD_ERR_OK||!is_uploaded_file($f['tmp_name'][$key]))producaoJson(['message'=>'Tire uma foto pela câmera para cada pessoa selecionada.'],400);
 $tmp=$f['tmp_name'][$key];$size=(int)$f['size'][$key];$image=@getimagesize($tmp);
 if($size<1||$size>8*1024*1024||!$image||$image[2]!==IMAGETYPE_JPEG||($image['mime']??'')!=='image/jpeg')producaoJson(['message'=>'A confirmação exige uma foto JPEG capturada pela câmera, de até 8 MB.'],400);
 $directory=$_SERVER['DOCUMENT_ROOT'].'/uploads/producao/presencas';
 if(!is_dir($directory)&&!mkdir($directory,0770,true)&&!is_dir($directory))producaoJson(['message'=>'Não foi possível preparar o armazenamento da foto.'],500);
 $name=bin2hex(random_bytes(16)).'.jpg';
 return ['tmp'=>$tmp,'path'=>'/uploads/producao/presencas/'.$name,'target'=>$directory.'/'.$name];
}
function producaoMoverFotosPresenca(array $photos): void {
 foreach($photos as $photo)if(!move_uploaded_file($photo['tmp'],$photo['target']))throw new RuntimeException('Não foi possível salvar a foto de confirmação.');
}
function producaoLimparFotosPresenca(array $photos): void { foreach($photos as $photo)if(is_file($photo['target']))@unlink($photo['target']); }
$f=estoqueFabricaAtual($conn);$fid=(int)$f['id'];$uid=(int)$_SESSION['id'];$acao=$_POST['acao']??'';$run=producaoExecucaoAtiva($conn,$uid,$fid);
if($acao==='iniciar'){
 if($run)producaoJson(['message'=>'Você já tem uma execução ativa.'],409);
 $turno=(int)($_POST['turno_id']??0);$s=$conn->prepare('SELECT id,nome,inicio turno_inicio,fim turno_fim,almoco_inicio,almoco_fim,tolerancia_minutos FROM producao_turnos WHERE id=? AND fabrica_id=? AND gerente_id=? AND ativo=1');$s->bind_param('iii',$turno,$fid,$uid);$s->execute();$t=producaoStmtFetchAssoc($s);if(!$t)producaoJson(['message'=>'Turno inválido ou sem acesso.'],403);
 $ids=$_POST['pessoas']??[];$newNames=$_POST['novas_pessoas']??[];if(!is_array($ids)||!is_array($newNames))producaoJson(['message'=>'A lista de pessoas está inválida.'],400);
 $ids=array_values(array_unique(array_filter(array_map('intval',$ids),static fn($id)=>$id>0)));$newNames=array_values(array_map(static fn($n)=>trim((string)$n),$newNames));
 if(count($ids)+count($newNames)<1)producaoJson(['message'=>'Selecione ou adicione ao menos uma pessoa.'],400);
 foreach($newNames as $name)if($name===''||mb_strlen($name)>120)producaoJson(['message'=>'Informe nomes com até 120 caracteres.'],400);
 $photos=[];foreach($ids as $person)$photos[(string)$person]=producaoValidarFotoPresenca((string)$person);foreach($newNames as $i=>$name)$photos['novo_'.$i]=producaoValidarFotoPresenca('novo_'.$i);
 try{
  $conn->begin_transaction();$lock=$conn->prepare('SELECT id FROM usuarios WHERE id=? FOR UPDATE');$lock->bind_param('i',$uid);$lock->execute();$lockedUser=producaoStmtFetchAssoc($lock);if(!$lockedUser)throw new RuntimeException('Gerente não encontrado para iniciar a produção.');$recheck=producaoExecucaoAtiva($conn,$uid,$fid);if($recheck){$conn->rollback();producaoJson(['message'=>'Você já tem uma execução ativa.'],409);}
  $inicioRegistrado=producaoAgora($conn);$inicioExecucao=producaoHorarioPlanejado($t,'inicio',$inicioRegistrado);$s=$conn->prepare("INSERT INTO producao_execucoes (turno_id,fabrica_id,gerente_id,inicio,status) VALUES (?,?,?,?,'ativa')");$s->bind_param('iiis',$turno,$fid,$uid,$inicioExecucao);$s->execute();$eid=(int)$conn->insert_id;
  $check=$conn->prepare('SELECT id FROM producao_pessoas WHERE id=? AND fabrica_id=? AND ativo=1');$insRun=$conn->prepare('INSERT INTO producao_execucao_pessoas (execucao_id,pessoa_id,presente) VALUES (?,?,1)');$insPresence=$conn->prepare('INSERT INTO producao_execucao_presencas (execucao_id,pessoa_id,inicio,fim,caminho_foto) VALUES (?,?,?,NULL,?)');$addShift=$conn->prepare('INSERT IGNORE INTO producao_turno_pessoas (turno_id,pessoa_id) VALUES (?,?)');
  $all=[];foreach($ids as $person){$check->bind_param('ii',$person,$fid);$check->execute();if(!$check->get_result()->fetch_assoc())producaoJson(['message'=>'Uma das pessoas selecionadas não está disponível nesta fábrica.'],400);$all[]=['id'=>$person,'photo'=>$photos[(string)$person]['path']];}
  foreach($newNames as $i=>$name){$add=$conn->prepare('INSERT INTO producao_pessoas (fabrica_id,nome,ativo,criado_em) VALUES (?,?,1,NOW())');$add->bind_param('is',$fid,$name);$add->execute();$person=(int)$conn->insert_id;$addShift->bind_param('ii',$turno,$person);$addShift->execute();$all[]=['id'=>$person,'photo'=>$photos['novo_'.$i]['path']];}
  foreach($all as $person){$id=$person['id'];$path=$person['photo'];$insRun->bind_param('ii',$eid,$id);$insRun->execute();$insPresence->bind_param('iiss',$eid,$id,$inicioExecucao,$path);$insPresence->execute();$restore=$conn->prepare('DELETE FROM producao_pessoas_recentes_removidas WHERE gerente_id=? AND turno_id=? AND pessoa_id=?');$restore->bind_param('iii',$uid,$turno,$id);$restore->execute();}
  producaoMoverFotosPresenca(array_values($photos));producaoEvento($conn,$eid,'inicio','Início do turno',$t['nome'],false,null,null,$inicioExecucao);$conn->commit();
 }catch(Throwable $e){try{$conn->rollback();}catch(Throwable $ignored){}producaoLimparFotosPresenca(array_values($photos));error_log('[producao-iniciar] usuario='.$uid.' turno='.$turno.' erro='.$e->getMessage());producaoJson(['message'=>'Falha ao registrar o início da produção. Verifique as fotos e tente novamente.'],500);}
 producaoJson(['message'=>'Produção iniciada.','execucao_id'=>$eid]);
}
if($acao==='remover_recente'){$turno=(int)($_POST['turno_id']??0);$person=(int)($_POST['pessoa_id']??0);$s=$conn->prepare('SELECT t.id FROM producao_turnos t JOIN producao_execucao_presencas pr JOIN producao_execucoes e ON e.id=pr.execucao_id AND e.turno_id=t.id AND e.gerente_id=t.gerente_id WHERE t.id=? AND t.fabrica_id=? AND t.gerente_id=? AND t.ativo=1 AND pr.pessoa_id=? LIMIT 1');$s->bind_param('iiii',$turno,$fid,$uid,$person);$s->execute();if(!$s->get_result()->fetch_assoc())producaoJson(['message'=>'Essa pessoa não faz parte dos seus recentes neste turno.'],404);$s=$conn->prepare('INSERT IGNORE INTO producao_pessoas_recentes_removidas (gerente_id,turno_id,pessoa_id,removido_em) VALUES (?,?,?,NOW())');$s->bind_param('iii',$uid,$turno,$person);$s->execute();producaoJson(['message'=>'Pessoa removida do acesso rápido deste turno.']);}
if(!$run)producaoJson(['message'=>'Inicie uma produção antes de continuar.'],409);$eid=(int)$run['id'];
producaoSincronizarFotosValidade($conn,$run);
if($acao!=='equipe'&&producaoFotosValidadePendentes($conn,$eid))producaoJson(['message'=>'Envie a foto da etiqueta de validade pendente antes de continuar.'],423);
if($acao==='equipe'){
 $rawIds=$_POST['pessoas']??[];$newNames=$_POST['novas_pessoas']??[];if(!is_array($rawIds)||!is_array($newNames))producaoJson(['message'=>'A lista de pessoas está inválida.'],400);
 $ids=[];foreach($rawIds as $rawId){$personId=filter_var($rawId,FILTER_VALIDATE_INT);if($personId===false||$personId<1)producaoJson(['message'=>'A lista de pessoas contém um identificador inválido.'],400);$ids[]=(int)$personId;}$ids=array_values(array_unique($ids));$newNames=array_values(array_map(static fn($n)=>trim((string)$n),$newNames));foreach($newNames as $name)if($name===''||mb_strlen($name)>120)producaoJson(['message'=>'Informe nomes com até 120 caracteres.'],400);
 $photos=[];foreach($newNames as $i=>$name)$photos['novo_'.$i]=producaoValidarFotoPresenca('novo_'.$i);
 try{
  $conn->begin_transaction();$lock=$conn->prepare("SELECT turno_id,status FROM producao_execucoes WHERE id=? AND fabrica_id=? AND gerente_id=? AND status IN ('ativa','pausa') FOR UPDATE");$lock->bind_param('iii',$eid,$fid,$uid);$lock->execute();$lockedRun=$lock->get_result()->fetch_assoc();if(!$lockedRun)throw new RuntimeException('Este turno já foi encerrado.');$turnoId=(int)$lockedRun['turno_id'];
  $q=$conn->prepare('SELECT p.id,p.nome,p.ativo,COALESCE(ep.presente,0) presente FROM producao_pessoas p LEFT JOIN producao_execucao_pessoas ep ON ep.pessoa_id=p.id AND ep.execucao_id=? WHERE p.fabrica_id=? AND p.ativo=1');$q->bind_param('ii',$eid,$fid);$q->execute();$roster=$q->get_result()->fetch_all(MYSQLI_ASSOC);$allowed=[];$current=[];foreach($roster as $person){$personId=(int)$person['id'];$allowed[$personId]=$person;if((int)$person['presente']===1)$current[]=$personId;}
  foreach($ids as $personId)if(!isset($allowed[$personId]))throw new InvalidArgumentException('Selecione apenas pessoas ativas desta fábrica.');
  $entered=array_values(array_diff($ids,$current));$left=array_values(array_diff($current,$ids));if(!$entered&&!$newNames&&!$left){$conn->commit();producaoJson(['message'=>'A equipe já estava atualizada.']);}foreach($entered as $personId)$photos[(string)$personId]=producaoValidarFotoPresenca((string)$personId);
  $newIds=[];foreach($newNames as $i=>$name){$add=$conn->prepare('INSERT INTO producao_pessoas (fabrica_id,nome,ativo,criado_em) VALUES (?,?,1,NOW())');$add->bind_param('is',$fid,$name);$add->execute();$personId=(int)$conn->insert_id;$link=$conn->prepare('INSERT IGNORE INTO producao_turno_pessoas (turno_id,pessoa_id) VALUES (?,?)');$link->bind_param('ii',$turnoId,$personId);$link->execute();$newIds[]=$personId;$photos[(string)$personId]=$photos['novo_'.$i];unset($photos['novo_'.$i]);}
  $ids=array_values(array_unique(array_merge($ids,$newIds)));$left=array_values(array_diff($current,$ids));$momento=producaoAgora($conn);$inicioPresenca=$lockedRun['status']==='ativa'?$momento:null;$save=$conn->prepare('INSERT INTO producao_execucao_pessoas (execucao_id,pessoa_id,presente) VALUES (?,?,1) ON DUPLICATE KEY UPDATE presente=1');$insertPresence=$conn->prepare('INSERT INTO producao_execucao_presencas (execucao_id,pessoa_id,inicio,fim,caminho_foto) VALUES (?,?,?,NULL,?)');
  foreach($entered as $personId){$path=$photos[(string)$personId]['path'];$save->bind_param('ii',$eid,$personId);$save->execute();$insertPresence->bind_param('iiss',$eid,$personId,$inicioPresenca,$path);$insertPresence->execute();$restore=$conn->prepare('DELETE FROM producao_pessoas_recentes_removidas WHERE gerente_id=? AND turno_id=? AND pessoa_id=?');$restore->bind_param('iii',$uid,$turnoId,$personId);$restore->execute();}
  foreach($newIds as $index=>$personId){$path=$photos[(string)$personId]['path'];$save->bind_param('ii',$eid,$personId);$save->execute();$insertPresence->bind_param('iiss',$eid,$personId,$inicioPresenca,$path);$insertPresence->execute();}
  foreach($left as $personId){$off=$conn->prepare('UPDATE producao_execucao_pessoas SET presente=0 WHERE execucao_id=? AND pessoa_id=?');$off->bind_param('ii',$eid,$personId);$off->execute();producaoFecharPresencas($conn,$eid,$momento,$personId);}
  producaoMoverFotosPresenca(array_values($photos));
  $details=[];if($entered||$newIds)$details[]='Entraram: '.(count($entered)+count($newIds)).' pessoa(s)';if($left)$details[]='Saíram: '.count($left).' pessoa(s)';producaoEvento($conn,$eid,'equipe','Equipe atualizada',implode(' · ',$details),false,null,null,$momento);$conn->commit();
 }catch(InvalidArgumentException $e){try{$conn->rollback();}catch(Throwable $ignored){}producaoLimparFotosPresenca(array_values($photos));producaoJson(['message'=>$e->getMessage()],400);}catch(Throwable $e){try{$conn->rollback();}catch(Throwable $ignored){}producaoLimparFotosPresenca(array_values($photos));error_log('[producao-equipe] execucao='.$eid.' erro='.$e->getMessage());producaoJson(['message'=>'Não foi possível atualizar a equipe. Verifique as fotos e tente novamente.'],500);}
 producaoJson(['message'=>'Equipe atualizada.']);
}
if($acao==='encerrar'){$conn->begin_transaction();if(!producaoTransicionarExecucao($conn,$eid,$run['status'],'encerrada','fim','Fim do turno','',false,'fim:'.$eid)){$conn->rollback();producaoJson(['message'=>'Este turno já foi encerrado. Atualize o painel.'],409);}$conn->commit();producaoEnviarResumoTurno($conn,$eid);producaoJson(['message'=>'Turno encerrado.']);}
if($acao==='almoco') {if(empty($run['almoco_inicio']))producaoJson(['message'=>'Este turno não tem horário de almoço configurado.'],400);$conn->begin_transaction();if(!producaoTransicionarExecucao($conn,$eid,'ativa','pausa','pausa','Início do almoço','',false,'pausa:'.$eid)){$conn->rollback();producaoJson(['message'=>'O turno já está em pausa.'],409);}$conn->commit();producaoJson(['message'=>'Almoço iniciado.']);}
 if($acao==='retorno'){$conn->begin_transaction();if(!producaoTransicionarExecucao($conn,$eid,'pausa','ativa','retorno','Fim do almoço','',false,'retorno:'.$eid)){$conn->rollback();producaoJson(['message'=>'O turno não está em pausa.'],409);}$conn->commit();producaoJson(['message'=>'Retorno registrado.']);}
if($acao==='alerta'){$id=(int)($_POST['ocorrencia_id']??0);$resposta=$_POST['resposta']??'confirmar';$s=$conn->prepare("SELECT o.id,a.id alerta_id,a.codigo FROM producao_alerta_ocorrencias o JOIN producao_alertas a ON a.id=o.alerta_id WHERE o.id=? AND o.execucao_id=? AND o.estado='pendente'");$s->bind_param('ii',$id,$eid);$s->execute();$oc=$s->get_result()->fetch_assoc();if(!$oc)producaoJson(['message'=>'Este aviso já foi tratado.'],404);
 $permitidas=['almoco'=>['iniciar_almoco','adiar','sem_almoco'],'fim_almoco'=>['retornar'],'fim_turno'=>['encerrar_turno','adiar_fim'],null=>['confirmar']];if(!in_array($resposta,$permitidas[$oc['codigo']]??['confirmar'],true))producaoJson(['message'=>'Resposta inválida para este aviso.'],400);
 if($resposta==='adiar'){$horario=trim($_POST['horario']??'');if(!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/',$horario))producaoJson(['message'=>'Informe o horário para adiar.'],400);$base=(new DateTimeImmutable('today',new DateTimeZone('Etc/GMT+3')))->setTime((int)substr($horario,0,2),(int)substr($horario,3,2));if($base<=new DateTimeImmutable('now',new DateTimeZone('Etc/GMT+3'))) $base=$base->modify('+1 day');$chave='adiado:'.$eid.':'.$base->format('YmdHi');$vence=$base->modify('+10 minutes')->format('Y-m-d H:i:s');$notificar=$base->format('Y-m-d H:i:s');$s=$conn->prepare("INSERT IGNORE INTO producao_alerta_ocorrencias (alerta_id,execucao_id,chave_ocorrencia,estado,criado_em,notificar_em,vence_em) VALUES (?,?,?,'pendente',NOW(),?,?)");$s->bind_param('iisss',$oc['alerta_id'],$eid,$chave,$notificar,$vence);$s->execute();}
 if($resposta==='adiar_fim'){$base=(new DateTimeImmutable('now',new DateTimeZone('Etc/GMT+3')))->modify('+10 minutes');$chave='adiar-fim:'.$eid.':'.$base->format('YmdHi');$notificar=$base->format('Y-m-d H:i:s');$vence=$base->modify('+10 minutes')->format('Y-m-d H:i:s');$s=$conn->prepare("INSERT IGNORE INTO producao_alerta_ocorrencias (alerta_id,execucao_id,chave_ocorrencia,estado,criado_em,notificar_em,vence_em) VALUES (?,?,?,'pendente',NOW(),?,?)");$s->bind_param('iisss',$oc['alerta_id'],$eid,$chave,$notificar,$vence);$s->execute();}
 if($resposta==='iniciar_almoco')producaoTransicionarExecucao($conn,$eid,'ativa','pausa','pausa','Início do almoço','',false,'pausa:'.$eid);
 if($resposta==='retornar')producaoTransicionarExecucao($conn,$eid,'pausa','ativa','retorno','Fim do almoço','',false,'retorno:'.$eid);
 if($resposta==='encerrar_turno'&&producaoTransicionarExecucao($conn,$eid,$run['status'],'encerrada','fim','Fim do turno','',false,'fim:'.$eid))producaoEnviarResumoTurno($conn,$eid);
 if($resposta==='sem_almoco'){$s=$conn->prepare('UPDATE producao_execucoes SET almoco_ignorado=1 WHERE id=?');$s->bind_param('i',$eid);$s->execute();producaoEvento($conn,$eid,'aviso','Almoço não realizado','Confirmado pelo gerente');}
 if($resposta==='confirmar')producaoEvento($conn,$eid,'aviso','Aviso confirmado','Leitura confirmada pelo gerente');
 $s=$conn->prepare("UPDATE producao_alerta_ocorrencias SET estado='respondida',respondido_em=NOW(),resposta=? WHERE id=?");$s->bind_param('si',$resposta,$id);$s->execute();producaoJson(['message'=>'Aviso respondido.']);}
producaoJson(['message'=>'Ação inválida.'],400);
?>
