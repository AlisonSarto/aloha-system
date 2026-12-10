<?php
include $_SERVER['DOCUMENT_ROOT'].'/server/funcs/access.php'; accessApi('estoque','visualizar');
if (!in_array($_SESSION['cargo']['nome'] ?? '', ['Admin', 'Gerente'], true)) send(['status'=>403,'message'=>'Apenas administradores e gerentes podem configurar a produção.']);
include_once $_SERVER['DOCUMENT_ROOT'].'/server/funcs/producao.php';
$fid=(int)($_SESSION['fabrica_id']??0); if($fid<1)send(['status'=>400,'message'=>'Selecione uma fábrica']);
$manager = !fabricaAdmin(); $uid=(int)($_SESSION['id']??0);
if($_SERVER['REQUEST_METHOD']==='GET'){
 $p=$conn->prepare('SELECT id,nome,ativo FROM producao_pessoas WHERE fabrica_id=? ORDER BY nome');$p->bind_param('i',$fid);$p->execute();$people=$p->get_result()->fetch_all(MYSQLI_ASSOC);
 if($manager){$s=$conn->prepare("SELECT t.*,COALESCE(u.nome,'Gerente removido') gerente_nome FROM producao_turnos t LEFT JOIN usuarios u ON u.id=t.gerente_id WHERE t.fabrica_id=? AND t.gerente_id=? ORDER BY t.nome");$s->bind_param('ii',$fid,$uid);}else{$s=$conn->prepare("SELECT t.*,COALESCE(u.nome,'Gerente removido') gerente_nome FROM producao_turnos t LEFT JOIN usuarios u ON u.id=t.gerente_id WHERE t.fabrica_id=? ORDER BY t.nome");$s->bind_param('i',$fid);}$s->execute();$shifts=$s->get_result()->fetch_all(MYSQLI_ASSOC);
 foreach($shifts as &$turn){$q=$conn->prepare('SELECT p.id,p.nome FROM producao_turno_pessoas tp JOIN producao_pessoas p ON p.id=tp.pessoa_id WHERE tp.turno_id=? ORDER BY p.nome');$q->bind_param('i',$turn['id']);$q->execute();$turn['pessoas']=$q->get_result()->fetch_all(MYSQLI_ASSOC);}unset($turn);
 if($manager)send(['status'=>200,'perfil_gerente'=>true,'pessoas'=>$people,'turnos'=>$shifts]);
 $a=$conn->prepare("SELECT id,codigo,titulo,mensagem,tipo,habilitado,minuto_tolerancia,minutos_resposta,horario,recorrencia,chave_sistema FROM producao_alertas WHERE fabrica_id=? AND (chave_sistema=1 OR (tipo<>'imediato' AND horario IS NOT NULL)) ORDER BY chave_sistema DESC,titulo");$a->bind_param('i',$fid);$a->execute();$alerts=$a->get_result()->fetch_all(MYSQLI_ASSOC);
 $u=$conn->prepare('SELECT u.id,u.nome FROM usuarios u JOIN fabrica_usuarios fu ON fu.usuario_id=u.id WHERE fu.fabrica_id=? ORDER BY u.nome');$u->bind_param('i',$fid);$u->execute();$managers=$u->get_result()->fetch_all(MYSQLI_ASSOC);
 $r=$conn->prepare("SELECT e.id,e.status,e.inicio,t.nome turno_nome,COALESCE(u.nome,'Gerente removido') gerente_nome,(SELECT COUNT(*) FROM producao_execucao_pessoas ep WHERE ep.execucao_id=e.id AND ep.presente=1) presentes FROM producao_execucoes e JOIN producao_turnos t ON t.id=e.turno_id LEFT JOIN usuarios u ON u.id=e.gerente_id WHERE e.fabrica_id=? AND e.status IN ('ativa','pausa') ORDER BY e.inicio DESC,e.id DESC");$r->bind_param('i',$fid);$r->execute();$runs=$r->get_result()->fetch_all(MYSQLI_ASSOC);
 $g=$conn->prepare('SELECT id,colaboradores,pacotes_por_hora FROM producao_metas WHERE fabrica_id=? ORDER BY colaboradores');$g->bind_param('i',$fid);$g->execute();$goals=$g->get_result()->fetch_all(MYSQLI_ASSOC);
 send(['status'=>200,'pessoas'=>$people,'turnos'=>$shifts,'alertas'=>$alerts,'gerentes'=>$managers,'execucoes_ativas'=>$runs,'metas'=>$goals]);
}
if($_SERVER['REQUEST_METHOD']!=='POST')send(['status'=>405,'message'=>'Método não aceitado']);
$type=$_POST['tipo']??'';
if($manager && !in_array($type, ['pessoa', 'equipe_turno'], true)) send(['status'=>403,'message'=>'Gerentes só podem editar pessoas e a equipe padrão dos próprios turnos.']);
if($type==='equipe_turno'){
 $turno=(int)($_POST['turno_id']??0);$pessoas=$_POST['pessoas']??[];
 if($turno<1||!is_array($pessoas))send(['status'=>400,'message'=>'Turno ou equipe inválidos.']);
 $s=$conn->prepare('SELECT id FROM producao_turnos WHERE id=? AND fabrica_id=?'.($manager?' AND gerente_id=?':''));
 if($manager)$s->bind_param('iii',$turno,$fid,$uid);else $s->bind_param('ii',$turno,$fid);
 $s->execute();if(!$s->get_result()->fetch_assoc())send(['status'=>404,'message'=>'Turno não encontrado ou sem acesso.']);
 $ids=array_values(array_unique(array_map('intval',$pessoas)));
 foreach($ids as $personId){$valid=$conn->prepare('SELECT 1 FROM producao_pessoas WHERE id=? AND fabrica_id=? AND ativo=1');$valid->bind_param('ii',$personId,$fid);$valid->execute();if(!$valid->get_result()->fetch_assoc())send(['status'=>400,'message'=>'Selecione apenas pessoas ativas desta fábrica.']);}
 $conn->begin_transaction();try{$d=$conn->prepare('DELETE FROM producao_turno_pessoas WHERE turno_id=?');$d->bind_param('i',$turno);$d->execute();$insert=$conn->prepare('INSERT INTO producao_turno_pessoas (turno_id,pessoa_id) VALUES (?,?)');foreach($ids as $personId){$insert->bind_param('ii',$turno,$personId);$insert->execute();}$conn->commit();}catch(Throwable $e){$conn->rollback();send(['status'=>500,'message'=>'Não foi possível salvar a equipe padrão.']);}
 send(['status'=>200,'message'=>'Equipe padrão salva.']);
}
if($type==='meta'){
 $colaboradores=filter_var($_POST['colaboradores']??null,FILTER_VALIDATE_INT);$pacotes=str_replace(',','.',trim((string)($_POST['pacotes_por_hora']??'')));
 if($colaboradores===false||$colaboradores<1||$colaboradores>500||!is_numeric($pacotes)||(float)$pacotes<=0||(float)$pacotes>1000000)send(['status'=>400,'message'=>'Informe uma quantidade de colaboradores entre 1 e 500 e uma meta maior que zero.']);
 $valor=(float)$pacotes;$s=$conn->prepare('INSERT INTO producao_metas (fabrica_id,colaboradores,pacotes_por_hora) VALUES (?,?,?) ON DUPLICATE KEY UPDATE pacotes_por_hora=VALUES(pacotes_por_hora)');$s->bind_param('iid',$fid,$colaboradores,$valor);if(!$s->execute())send(['status'=>500,'message'=>'Não foi possível salvar a meta.']);send(['status'=>200,'message'=>'Meta salva.']);
}
if($type==='excluir_meta'){$id=(int)($_POST['id']??0);$s=$conn->prepare('DELETE FROM producao_metas WHERE id=? AND fabrica_id=?');$s->bind_param('ii',$id,$fid);$s->execute();if(!$s->affected_rows)send(['status'=>404,'message'=>'Meta não encontrada.']);send(['status'=>200,'message'=>'Meta removida.']);}
if($type==='excluir_turno'){
 $id=(int)($_POST['id']??0);if($id<1)send(['status'=>400,'message'=>'Turno inválido.']);
 try{
  $conn->begin_transaction();
  $shift=$conn->prepare('SELECT id FROM producao_turnos WHERE id=? AND fabrica_id=? FOR UPDATE');$shift->bind_param('ii',$id,$fid);$shift->execute();
  if(!$shift->get_result()->fetch_assoc()){$conn->rollback();send(['status'=>404,'message'=>'Turno não encontrado.']);}
  $related=$conn->prepare('SELECT COUNT(*) total FROM producao_execucoes WHERE turno_id=?');$related->bind_param('i',$id);$related->execute();$count=(int)$related->get_result()->fetch_assoc()['total'];
  if($count){$conn->rollback();send(['status'=>409,'message'=>'Este turno não pode ser excluído porque possui '.$count.' registro(s) de produção relacionado(s). Os dados foram preservados.']);}
  $delete=$conn->prepare('DELETE FROM producao_turnos WHERE id=? AND fabrica_id=?');$delete->bind_param('ii',$id,$fid);$delete->execute();
  if(!$delete->affected_rows){$conn->rollback();send(['status'=>404,'message'=>'Turno não encontrado.']);}
  $conn->commit();send(['status'=>200,'message'=>'Turno excluído.']);
 }catch(Throwable $e){try{$conn->rollback();}catch(Throwable $rollbackError){}if((int)$e->getCode()===1451)send(['status'=>409,'message'=>'Este turno possui registros relacionados e não pode ser excluído. Os dados relacionados foram preservados.']);error_log('[producao-turno-excluir] fabrica='.$fid.' turno='.$id.' erro='.$e->getMessage());send(['status'=>500,'message'=>'Não foi possível excluir o turno.']);}
}
if($type==='excluir_pessoa'){
 $id=(int)($_POST['id']??0);if($id<1)send(['status'=>400,'message'=>'Pessoa inválida.']);
 $conn->begin_transaction();
 try{
  $person=$conn->prepare('SELECT id FROM producao_pessoas WHERE id=? AND fabrica_id=? FOR UPDATE');$person->bind_param('ii',$id,$fid);$person->execute();
  if(!$person->get_result()->fetch_assoc()){$conn->rollback();send(['status'=>404,'message'=>'Pessoa não encontrada.']);}
  $presences=$conn->prepare('DELETE FROM producao_execucao_presencas WHERE pessoa_id=?');$presences->bind_param('i',$id);$presences->execute();
  $attendance=$conn->prepare('DELETE FROM producao_execucao_pessoas WHERE pessoa_id=?');$attendance->bind_param('i',$id);$attendance->execute();
  $delete=$conn->prepare('DELETE FROM producao_pessoas WHERE id=? AND fabrica_id=?');$delete->bind_param('ii',$id,$fid);$delete->execute();
  $conn->commit();send(['status'=>200,'message'=>'Pessoa excluída.']);
 }catch(Throwable $e){$conn->rollback();error_log('[producao-pessoa-excluir] fabrica='.$fid.' pessoa='.$id.' erro='.$e->getMessage());send(['status'=>500,'message'=>'Não foi possível excluir a pessoa.']);}
}
if($type==='alerta_imediato'){
 $titulo=trim($_POST['titulo']??'');$mensagem=trim($_POST['mensagem']??'');$execucao=$_POST['execucao_id']??'todos';$minutos=(int)($_POST['minutos_resposta']??10);
 if($titulo===''||$mensagem===''||strlen($titulo)>480||strlen($mensagem)>2000)send(['status'=>400,'message'=>'Informe um título (até 120 caracteres) e uma mensagem (até 500 caracteres).']);
 if($minutos<1||$minutos>60)send(['status'=>400,'message'=>'O prazo para confirmação deve ficar entre 1 e 60 minutos.']);
 try{
  $conn->begin_transaction();
  if($execucao==='todos'){$r=$conn->prepare("SELECT id FROM producao_execucoes WHERE fabrica_id=? AND status IN ('ativa','pausa') ORDER BY inicio DESC,id DESC FOR UPDATE");$r->bind_param('i',$fid);}
  else{$execucaoId=(int)$execucao;$r=$conn->prepare("SELECT id FROM producao_execucoes WHERE id=? AND fabrica_id=? AND status IN ('ativa','pausa') FOR UPDATE");$r->bind_param('ii',$execucaoId,$fid);}
  $r->execute();$runIds=array_map('intval',array_column($r->get_result()->fetch_all(MYSQLI_ASSOC),'id'));
  if(!$runIds){$conn->rollback();send(['status'=>409,'message'=>'Não há turnos ativos no destino selecionado.']);}
  if($execucao!=='todos'&&count($runIds)!==1){$conn->rollback();send(['status'=>409,'message'=>'Esse turno não está mais ativo. Atualize a lista e tente novamente.']);}
  $a=$conn->prepare("INSERT INTO producao_alertas (fabrica_id,codigo,titulo,mensagem,tipo,habilitado,minuto_tolerancia,minutos_resposta,horario,recorrencia,alvo_automatico,chave_sistema) VALUES (?,NULL,?,?,'imediato',1,0,?,NULL,'diaria',NULL,0)");$a->bind_param('issi',$fid,$titulo,$mensagem,$minutos);$a->execute();$alertaId=(int)$conn->insert_id;
  $o=$conn->prepare("INSERT INTO producao_alerta_ocorrencias (alerta_id,execucao_id,chave_ocorrencia,estado,criado_em,notificar_em,vence_em) VALUES (?,?,?,'pendente',NOW(),NOW(),DATE_ADD(NOW(),INTERVAL ? MINUTE))");
  foreach($runIds as $runId){$chave='imediato:'.$alertaId.':'.$runId;$o->bind_param('iisi',$alertaId,$runId,$chave,$minutos);$o->execute();}
  $conn->commit();
 }catch(Throwable $e){try{$conn->rollback();}catch(Throwable $rollbackError){}error_log('[producao-alerta-imediato] fabrica='.$fid.' erro='.$e->getMessage());send(['status'=>500,'message'=>'Não foi possível enviar o alerta imediato.']);}
 send(['status'=>200,'message'=>'Alerta enviado para '.count($runIds).' turno(s) ativo(s).','enviados'=>count($runIds)]);
}
if($type==='pessoa'){$id=(int)($_POST['id']??0);$nome=trim($_POST['nome']??'');$ativo=(int)($_POST['ativo']??1);if($nome===''||mb_strlen($nome)>120||!in_array($ativo,[0,1],true))send(['status'=>400,'message'=>'Informe um nome com até 120 caracteres e um status válido.']);if($id){$s=$conn->prepare('UPDATE producao_pessoas SET nome=?,ativo=? WHERE id=? AND fabrica_id=?');$s->bind_param('siii',$nome,$ativo,$id,$fid);}else{$s=$conn->prepare('INSERT INTO producao_pessoas (fabrica_id,nome,ativo,criado_em) VALUES (?,?,1,NOW())');$s->bind_param('is',$fid,$nome);}if(!$s->execute())send(['status'=>500,'message'=>'Não foi possível salvar a pessoa.']);send(['status'=>200,'message'=>'Pessoa salva.']);}
if($type==='turno'){$id=(int)($_POST['id']??0);$nome=trim($_POST['nome']??'');$gerente=(int)($_POST['gerente_id']??0);$inicio=$_POST['inicio']??'';$fim=$_POST['fim']??'';$almocoInicio=($_POST['almoco_inicio']??'')?:null;$almocoFim=($_POST['almoco_fim']??'')?:null;$ativo=(int)($_POST['ativo']??1);$pessoas=$_POST['pessoas']??[];
 if($nome===''||!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/',$inicio)||!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/',$fim)||$inicio===$fim||($almocoInicio&&!$almocoFim)||(!$almocoInicio&&$almocoFim))send(['status'=>400,'message'=>'Preencha nome e horários válidos; início e fim do turno devem ser diferentes e almoço exige início e fim.']);
 if($almocoInicio){$toMin=fn($time)=>(int)substr($time,0,2)*60+(int)substr($time,3,2);$s0=$toMin($inicio);$e0=$toMin($fim);if($e0<=$s0)$e0+=1440;$l0=$toMin($almocoInicio);$l1=$toMin($almocoFim);if($l0<=$s0)$l0+=1440;if($l1<=$l0)$l1+=1440;if($l0<$s0||$l1>$e0||$l1<=$l0)send(['status'=>400,'message'=>'O almoço deve iniciar e terminar dentro do horário do turno.']);}
 $v=$conn->prepare('SELECT 1 FROM fabrica_usuarios WHERE fabrica_id=? AND usuario_id=?');$v->bind_param('ii',$fid,$gerente);$v->execute();if(!$v->get_result()->num_rows)send(['status'=>400,'message'=>'O gerente precisa estar associado à fábrica.']);
 if($id){$s=$conn->prepare('UPDATE producao_turnos SET nome=?,gerente_id=?,inicio=?,fim=?,almoco_inicio=?,almoco_fim=?,ativo=? WHERE id=? AND fabrica_id=?');$s->bind_param('sissssiii',$nome,$gerente,$inicio,$fim,$almocoInicio,$almocoFim,$ativo,$id,$fid);}
 else{$s=$conn->prepare('INSERT INTO producao_turnos (fabrica_id,nome,gerente_id,inicio,fim,almoco_inicio,almoco_fim,ativo,criado_em) VALUES (?,?,?,?,?,?,?,?,NOW())');$s->bind_param('isissssi',$fid,$nome,$gerente,$inicio,$fim,$almocoInicio,$almocoFim,$ativo);}
 if(!$s->execute())send(['status'=>500,'message'=>'Não foi possível salvar o turno.']);$tid=$id?:$conn->insert_id;$conn->query('DELETE FROM producao_turno_pessoas WHERE turno_id='.(int)$tid);if(is_array($pessoas)){$q=$conn->prepare('INSERT IGNORE INTO producao_turno_pessoas (turno_id,pessoa_id) SELECT ?,id FROM producao_pessoas WHERE id=? AND fabrica_id=?');foreach($pessoas as $person){$pid=(int)$person;$q->bind_param('iii',$tid,$pid,$fid);$q->execute();}}send(['status'=>200,'message'=>'Turno salvo.']);}
if($type==='alerta'){$id=(int)($_POST['id']??0);$titulo=trim($_POST['titulo']??'');$mensagem=trim($_POST['mensagem']??'');$horario=($_POST['horario']??'')?:null;$tol=max(0,min(240,(int)($_POST['minuto_tolerancia']??0)));$resp=max(1,min(60,(int)($_POST['minutos_resposta']??10)));$enabled=(int)($_POST['habilitado']??1);$rec=$_POST['recorrencia']??'diaria';if(!in_array($rec,['diaria','semanal'],true))$rec='diaria';if(!$titulo||!$mensagem)send(['status'=>400,'message'=>'Título e mensagem são obrigatórios.']);
 $q=$conn->prepare('SELECT chave_sistema,codigo,tipo,alvo_automatico FROM producao_alertas WHERE id=? AND fabrica_id=?');$q->bind_param('ii',$id,$fid);$q->execute();$old=$q->get_result()->fetch_assoc();if(!$old)send(['status'=>404,'message'=>'Alerta não encontrado.']);
 if($old['chave_sistema']){$s=$conn->prepare('UPDATE producao_alertas SET titulo=?,mensagem=?,minuto_tolerancia=?,minutos_resposta=? WHERE id=? AND fabrica_id=?');$s->bind_param('ssiiii',$titulo,$mensagem,$tol,$resp,$id,$fid);}
 else{$s=$conn->prepare('UPDATE producao_alertas SET titulo=?,mensagem=?,horario=?,minuto_tolerancia=?,minutos_resposta=?,habilitado=?,recorrencia=? WHERE id=? AND fabrica_id=?');$s->bind_param('sssiiisii',$titulo,$mensagem,$horario,$tol,$resp,$enabled,$rec,$id,$fid);}
 if(!$s->execute())send(['status'=>500,'message'=>'Não foi possível salvar o alerta.']);send(['status'=>200,'message'=>'Alerta salvo.']);}
if($type==='novo_alerta'){$titulo=trim($_POST['titulo']??'');$msg=trim($_POST['mensagem']??'');$hora=$_POST['horario']??'';if(!$titulo||!$msg||!preg_match('/^\d{2}:\d{2}$/',$hora))send(['status'=>400,'message'=>'Informe título, mensagem e horário.']);$s=$conn->prepare("INSERT INTO producao_alertas (fabrica_id,titulo,mensagem,tipo,horario,recorrencia,minutos_resposta) VALUES (?, ?, ?, 'informativo', ?, ?, 10)");$rec=($_POST['recorrencia']??'diaria')==='semanal'?'semanal':'diaria';$s->bind_param('issss',$fid,$titulo,$msg,$hora,$rec);$s->execute();send(['status'=>200,'message'=>'Alerta criado.']);}
send(['status'=>400,'message'=>'Ação inválida.']);
?>
