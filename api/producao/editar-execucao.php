<?php
include $_SERVER['DOCUMENT_ROOT'].'/server/funcs/access.php';
accessApi('estoque_relatorio', 'visualizar');
include_once $_SERVER['DOCUMENT_ROOT'].'/server/funcs/producao.php';
include_once $_SERVER['DOCUMENT_ROOT'].'/server/funcs/estoque.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') send(['status'=>405,'message'=>'Método não aceitado']);
$factoryId=(int)($_SESSION['fabrica_id']??0); $runId=(int)($_POST['execucao_id']??0); $action=(string)($_POST['acao']??'');
if($factoryId<1||$runId<1)send(['status'=>400,'message'=>'Execução inválida.']);
$run=$conn->prepare('SELECT id,inicio,fim,status FROM producao_execucoes WHERE id=? AND fabrica_id=?');$run->bind_param('ii',$runId,$factoryId);$run->execute();$runData=$run->get_result()->fetch_assoc();
if(!$runData)send(['status'=>404,'message'=>'Execução não encontrada.']);
$validDate=static function($value){$d=DateTimeImmutable::createFromFormat('!Y-m-d H:i',$value,new DateTimeZone('Etc/GMT+3'));$e=DateTimeImmutable::getLastErrors();return $d&&(!$e||(!$e['warning_count']&&!$e['error_count']))&&$d->format('Y-m-d H:i')===$value?$d->format('Y-m-d H:i:s'):null;};
if($action==='horarios'){
 $start=$validDate(trim($_POST['inicio']??''));$lunchStart=trim($_POST['almoco_inicio']??'');$lunchEnd=trim($_POST['almoco_fim']??'');
 if(!$start||(($lunchStart==='')!==($lunchEnd==='')))send(['status'=>400,'message'=>'Informe início válido e os dois horários de almoço.']);
 $ls=$lunchStart===''?null:$validDate($lunchStart);$le=$lunchEnd===''?null:$validDate($lunchEnd);
 if($lunchStart!==''&&(!$ls||!$le||$ls>=$le||$ls<$start||($runData['fim']&&$le>$runData['fim'])))send(['status'=>400,'message'=>'O almoço deve terminar depois do início e dentro do turno.']);
 $s=$conn->prepare('UPDATE producao_execucoes SET inicio=? WHERE id=? AND fabrica_id=?');$s->bind_param('sii',$start,$runId,$factoryId);$s->execute();
 $s=$conn->prepare("UPDATE producao_eventos SET ocorrido_em=? WHERE execucao_id=? AND tipo='inicio' ORDER BY id LIMIT 1");$s->bind_param('si',$start,$runId);$s->execute();
 if($ls){$s=$conn->prepare("DELETE FROM producao_eventos WHERE execucao_id=? AND tipo IN ('pausa','retorno')");$s->bind_param('i',$runId);$s->execute();$s=$conn->prepare("INSERT INTO producao_eventos(execucao_id,tipo,titulo,detalhes,ocorrido_em,automatico) VALUES(?,'pausa','Pausa para almoço','Ajustado por administrador',?,0),(?,'retorno','Retorno do almoço','Ajustado por administrador',?,0)");$s->bind_param('isis',$runId,$ls,$runId,$le);$s->execute();}
 send(['status'=>200,'message'=>'Horários salvos.']);
}
if($action==='evento'){
 $id=(int)($_POST['id']??0);$title=trim($_POST['titulo']??'');$details=trim($_POST['detalhes']??'');$type=trim($_POST['tipo']??'aviso');$when=$validDate(trim($_POST['ocorrido_em']??''));
 if(!$title||strlen($title)>180||strlen($details)>4000||!$when||!in_array($type,['inicio','producao','materia_prima','validade','pausa','retorno','equipe','fim','aviso'],true))send(['status'=>400,'message'=>'Confira título, tipo, detalhes e horário do evento.']);
 if($id){$s=$conn->prepare('UPDATE producao_eventos SET tipo=?,titulo=?,detalhes=?,ocorrido_em=? WHERE id=? AND execucao_id=? AND automatico=0 AND movimento_id IS NULL');$s->bind_param('ssssii',$type,$title,$details,$when,$id,$runId);$s->execute();if(!$s->affected_rows)send(['status'=>409,'message'=>'Este evento não pode ser alterado.']);}
 else{$s=$conn->prepare('INSERT INTO producao_eventos(execucao_id,tipo,titulo,detalhes,ocorrido_em,automatico) VALUES(?,?,?,?,?,0)');$s->bind_param('issss',$runId,$type,$title,$details,$when);$s->execute();}
 send(['status'=>200,'message'=>'Evento salvo.']);
}
if($action==='excluir_evento'){$id=(int)($_POST['id']??0);$s=$conn->prepare('DELETE FROM producao_eventos WHERE id=? AND execucao_id=? AND automatico=0 AND movimento_id IS NULL');$s->bind_param('ii',$id,$runId);$s->execute();if(!$s->affected_rows)send(['status'=>409,'message'=>'Este evento não pode ser excluído.']);send(['status'=>200,'message'=>'Evento excluído.']);}
if($action==='equipe'){
 $ids=$_POST['pessoa_ids']??[];if(!is_array($ids))send(['status'=>400,'message'=>'Lista de trabalhadores inválida.']);$ids=array_values(array_unique(array_filter(array_map('intval',$ids),static fn($id)=>$id>0)));
 $conn->begin_transaction();try{$s=$conn->prepare('SELECT id FROM producao_pessoas WHERE fabrica_id=? AND ativo=1 AND id=?');$valid=[];foreach($ids as $personId){$s->bind_param('ii',$factoryId,$personId);$s->execute();if($s->get_result()->num_rows)$valid[]=$personId;}if(count($valid)!==count($ids))throw new RuntimeException('A lista contém um trabalhador indisponível.');$s=$conn->prepare('DELETE FROM producao_execucao_pessoas WHERE execucao_id=?');$s->bind_param('i',$runId);$s->execute();$s=$conn->prepare('INSERT INTO producao_execucao_pessoas(execucao_id,pessoa_id,presente) VALUES(?,?,1)');foreach($valid as $personId){$s->bind_param('ii',$runId,$personId);$s->execute();}$conn->commit();}catch(Throwable $e){$conn->rollback();send(['status'=>400,'message'=>$e->getMessage()]);}send(['status'=>200,'message'=>'Trabalhadores salvos.']);
}
if($action==='carrinho_quantidade'){
 $movementId=(int)($_POST['movimento_id']??0);$raw=str_replace(',','.',trim((string)($_POST['quantidade']??'')));
 if(!is_numeric($raw)||(float)$raw<1||(float)$raw>1000000||floor((float)$raw)!=(float)$raw)send(['status'=>400,'message'=>'A quantidade de pacotes deve ser um inteiro maior que zero.']);
 $conn->begin_transaction();try{$s=$conn->prepare("SELECT fabrica_id,marca_id,produto_id,produto_nome,quantidade,registrado_em FROM estoque_movimentos WHERE id=? AND execucao_id=? AND operacao='entrada_carrinho' FOR UPDATE");$s->bind_param('ii',$movementId,$runId);$s->execute();$movement=$s->get_result()->fetch_assoc();if(!$movement)throw new RuntimeException('Carrinho não encontrado.');$quantity=(float)$raw;$delta=$quantity-(float)$movement['quantidade'];$s=$conn->prepare('UPDATE estoque_movimentos SET quantidade=? WHERE id=?');$s->bind_param('di',$quantity,$movementId);$s->execute();if($delta!=0.0){$s=$conn->prepare('UPDATE estoque_ciclos_consumo SET media_g_por_pacote=IF(pacotes_produzidos+?>0,materia_prima_usada_g/(pacotes_produzidos+?),NULL),pacotes_produzidos=pacotes_produzidos+? WHERE fabrica_id=? AND inicio_em<=? AND (fim_em IS NULL OR fim_em>=?)');$s->bind_param('dddiss',$delta,$delta,$delta,$movement['fabrica_id'],$movement['registrado_em'],$movement['registrado_em']);$s->execute();$s=$conn->prepare('UPDATE estoque_ciclo_pacotes cp JOIN estoque_ciclos_consumo c ON c.id=cp.ciclo_id SET cp.quantidade=cp.quantidade+? WHERE c.fabrica_id=? AND c.inicio_em<=? AND (c.fim_em IS NULL OR c.fim_em>=?) AND cp.marca_id=? AND cp.produto_id=?');$s->bind_param('dissis',$delta,$movement['fabrica_id'],$movement['registrado_em'],$movement['registrado_em'],$movement['marca_id'],$movement['produto_id']);$s->execute();}
 $details=$movement['produto_nome'].' · '.$quantity;$s=$conn->prepare('UPDATE producao_eventos SET detalhes=? WHERE movimento_id=? AND execucao_id=?');$s->bind_param('sii',$details,$movementId,$runId);$s->execute();$conn->commit();}catch(Throwable $e){$conn->rollback();send(['status'=>400,'message'=>$e->getMessage()]);}send(['status'=>200,'message'=>'Quantidade salva.']);
}
if($action==='carrinho_manual'){
 $sourceId=(int)($_POST['movimento_id']??0);$raw=str_replace(',','.',trim((string)($_POST['quantidade']??'')));
 if(!is_numeric($raw)||(float)$raw<1||(float)$raw>1000000||floor((float)$raw)!=(float)$raw)send(['status'=>400,'message'=>'A quantidade de pacotes deve ser um inteiro maior que zero.']);
 $s=$conn->prepare("SELECT m.marca_id,ma.nome marca_nome,m.operacao,m.produto_id,m.produto_nome,m.estoque_anterior,m.estoque_atual,m.cor_produto FROM estoque_movimentos m JOIN marcas ma ON ma.id=m.marca_id WHERE m.id=? AND m.fabrica_id=? AND m.operacao='entrada_carrinho' AND m.execucao_id=?");$s->bind_param('iii',$sourceId,$factoryId,$runId);$s->execute();$source=$s->get_result()->fetch_assoc();if(!$source)send(['status'=>404,'message'=>'Selecione um produto de carrinho já registrado nesta execução.']);
 $quantity=(float)$raw;$userId=(int)($_SESSION['id']??0);$now=producaoAgora($conn);$conn->begin_transaction();
 $s=$conn->prepare('INSERT INTO estoque_movimentos(fabrica_id,marca_id,operacao,produto_id,produto_nome,quantidade,foto_carrinho,estoque_anterior,estoque_atual,usuario_id,registrado_em,execucao_id,cor_produto) VALUES(?,? ,\'entrada_carrinho\',?,?,?,NULL,?,?,?,?,?,?)');
 $s->bind_param('iissdddisis',$factoryId,$source['marca_id'],$source['produto_id'],$source['produto_nome'],$quantity,$source['estoque_anterior'],$source['estoque_atual'],$userId,$now,$runId,$source['cor_produto']);
 try{if(!$s->execute())throw new RuntimeException('Não foi possível salvar o carrinho.');$movementId=(int)$s->insert_id;estoqueCicloRegistrarPacotes($conn,$factoryId,(int)$source['marca_id'],$source['marca_nome'],(string)$source['produto_id'],$source['produto_nome'],$quantity);$title='Carrinho registrado manualmente';$details=$source['produto_nome'].' · '.$quantity;$s=$conn->prepare("INSERT INTO producao_eventos(execucao_id,movimento_id,tipo,titulo,detalhes,ocorrido_em,automatico) VALUES(?,?,'producao',?,?,?,0)");$s->bind_param('iisss',$runId,$movementId,$title,$details,$now);$s->execute();$conn->commit();}catch(Throwable $e){$conn->rollback();send(['status'=>500,'message'=>'Não foi possível salvar o carrinho manual.']);}send(['status'=>200,'message'=>'Carrinho manual salvo.']);
}
send(['status'=>400,'message'=>'Ação inválida.']);
?>
