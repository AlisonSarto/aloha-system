<?php
include $_SERVER['DOCUMENT_ROOT'].'/server/funcs/access.php';
include_once $_SERVER['DOCUMENT_ROOT'].'/server/funcs/estoque.php';

$admin = fabricaAdmin();
if ($admin) {
  accessApi('fabricas','visualizar');
  $fabricaId = (int)($_SESSION['fabrica_id'] ?? 0);
} else {
  accessApi('estoque_operacao','visualizar');
  $fabrica = estoqueFabricaAtual($conn);
  $fabricaId = (int)$fabrica['id'];
}
if ($fabricaId < 1) send(['status'=>400,'message'=>'Selecione uma fábrica']);
$uid = (int)($_SESSION['id'] ?? 0);

function objetivoSaldo(mysqli $conn, int $id): float {
  $q=$conn->prepare("SELECT COALESCE((SELECT SUM(quantidade) FROM estoque_movimentos m WHERE m.fabrica_id=o.fabrica_id AND m.marca_id=o.marca_id AND m.produto_id=o.produto_id AND m.operacao='entrada_carrinho' AND m.id>o.movimento_inicial_id AND (o.movimento_final_id IS NULL OR m.id<=o.movimento_final_id)),0)+COALESCE((SELECT SUM(quantidade) FROM producao_objetivo_ajustes a WHERE a.objetivo_id=o.id),0) saldo FROM producao_objetivos o WHERE o.id=?");
  $q->bind_param('i',$id);$q->execute();return (float)($q->get_result()->fetch_assoc()['saldo']??0);
}
function objetivoUltimoMovimento(mysqli $conn,int $fabricaId,int $marcaId,string $produtoId): int {
  $q=$conn->prepare("SELECT COALESCE(MAX(id),0) limite FROM estoque_movimentos WHERE fabrica_id=? AND marca_id=? AND produto_id=? AND operacao='entrada_carrinho'");$q->bind_param('iis',$fabricaId,$marcaId,$produtoId);$q->execute();return (int)$q->get_result()->fetch_assoc()['limite'];
}
function objetivoProximaPrioridade(mysqli $conn,int $fabricaId): int {
  $q=$conn->prepare("SELECT COALESCE(MAX(prioridade),0)+1 proxima FROM producao_objetivos WHERE fabrica_id=? AND status='ativo'");$q->bind_param('i',$fabricaId);$q->execute();return (int)$q->get_result()->fetch_assoc()['proxima'];
}
function objetivoReferenciaTinas($meta): ?float {
  if($meta===null)return null;
  return ceil((float)$meta/125)/2;
}
function objetivoValidarProduto(mysqli $conn,int $fid,int $mid,string $pid): ?array {
  $q=$conn->prepare('SELECT * FROM marcas WHERE id=? AND fabrica_id=?');$q->bind_param('ii',$mid,$fid);$q->execute();$brand=$q->get_result()->fetch_assoc();if(!$brand)return null;
  $f=fabricaCarregar($conn,$fid);$items=estoqueProdutosDaMarca($brand,$f,'pacotes');if(!$items['ok'])send(['status'=>$items['code']??502,'message'=>$items['message']??'Não foi possível consultar os produtos']);
  foreach($items['data'] as $item)if((string)($item['id']??'')===$pid)return ['marca'=>$brand,'produto'=>$item];return null;
}
if($_SERVER['REQUEST_METHOD']==='GET'){
  $q=$conn->prepare("SELECT o.*,m.nome marca_nome,COALESCE((SELECT SUM(x.quantidade) FROM estoque_movimentos x WHERE x.fabrica_id=o.fabrica_id AND x.marca_id=o.marca_id AND x.produto_id=o.produto_id AND x.operacao='entrada_carrinho' AND x.id>o.movimento_inicial_id AND (o.movimento_final_id IS NULL OR x.id<=o.movimento_final_id)),0) carrinhos,COALESCE((SELECT SUM(a.quantidade) FROM producao_objetivo_ajustes a WHERE a.objetivo_id=o.id),0) ajustes_total,COALESCE((SELECT SUM(x.quantidade) FROM estoque_movimentos x WHERE x.fabrica_id=o.fabrica_id AND x.marca_id=o.marca_id AND x.produto_id=o.produto_id AND x.operacao='entrada_carrinho' AND x.id>o.movimento_inicial_id AND (o.movimento_final_id IS NULL OR x.id<=o.movimento_final_id)),0)+COALESCE((SELECT SUM(a.quantidade) FROM producao_objetivo_ajustes a WHERE a.objetivo_id=o.id),0) produzido FROM producao_objetivos o JOIN marcas m ON m.id=o.marca_id WHERE o.fabrica_id=? AND o.arquivado_em IS NULL ORDER BY (o.status='ativo') DESC,CASE WHEN o.status='ativo' THEN o.prioridade ELSE 0 END ASC,o.criado_em DESC,o.id DESC");
  $q->bind_param('i',$fabricaId);$q->execute();$rows=$q->get_result()->fetch_all(MYSQLI_ASSOC);
  foreach($rows as &$row){$saldo=(float)$row['produzido'];if($row['status']==='ativo'&&$row['meta_pacotes']!==null&&$saldo>=(float)$row['meta_pacotes']){$id=(int)$row['id'];$limit=objetivoUltimoMovimento($conn,$fabricaId,(int)$row['marca_id'],(string)$row['produto_id']);$u=$conn->prepare("UPDATE producao_objetivos SET status='concluido',encerrado_em=NOW(),movimento_final_id=? WHERE id=? AND status='ativo'");$u->bind_param('ii',$limit,$id);$u->execute();$row['status']='concluido';$row['movimento_final_id']=$limit;}$row['referencia_tinas']=$row['referencia_tinas_manual']!==null?(float)$row['referencia_tinas_manual']:objetivoReferenciaTinas($row['meta_pacotes']);$id=(int)$row['id'];$a=$conn->prepare('SELECT a.quantidade,a.motivo,a.criado_em,u.nome autor FROM producao_objetivo_ajustes a JOIN usuarios u ON u.id=a.usuario_id WHERE a.objetivo_id=? ORDER BY a.criado_em DESC,a.id DESC');$a->bind_param('i',$id);$a->execute();$row['ajustes']=$a->get_result()->fetch_all(MYSQLI_ASSOC);}unset($row);
  send(['status'=>200,'objetivos'=>$rows]);
}
if($_SERVER['REQUEST_METHOD']!=='POST')send(['status'=>405,'message'=>'Método não aceitado']);
$tipo=$_POST['tipo']??'';$id=(int)($_POST['id']??0);
if($tipo==='marcar_lida'){
  if(!$admin)send(['status'=>403,'message'=>'Apenas administradores podem marcar objetivos como lidos']);
  $q=$conn->prepare("UPDATE producao_objetivos SET arquivado_em=NOW(),arquivado_por=? WHERE id=? AND fabrica_id=? AND status IN ('concluido','cancelado') AND arquivado_em IS NULL");
  $q->bind_param('iii',$uid,$id,$fabricaId);$q->execute();
  if($q->affected_rows!==1)send(['status'=>409,'message'=>'Este objetivo não está mais aguardando leitura']);
  send(['status'=>200,'message'=>'Objetivo marcado como lido e arquivado']);
}
if(!$admin && $tipo!=='concluir') send(['status'=>403,'message'=>'Apenas administradores podem alterar objetivos']);
if($tipo==='reordenar'){
  $ids=$_POST['objetivos']??[];if(!is_array($ids))send(['status'=>400,'message'=>'Ordem inválida']);
  $ids=array_values(array_map('intval',$ids));if(count($ids)!==count(array_unique($ids))||in_array(0,$ids,true))send(['status'=>400,'message'=>'Ordem inválida']);
  $q=$conn->prepare("SELECT id FROM producao_objetivos WHERE fabrica_id=? AND status='ativo' ORDER BY prioridade,id");$q->bind_param('i',$fabricaId);$q->execute();$current=array_map('intval',array_column($q->get_result()->fetch_all(MYSQLI_ASSOC),'id'));
  if(count($ids)!==count($current)||array_diff($ids,$current)||array_diff($current,$ids))send(['status'=>409,'message'=>'A lista de objetivos mudou. Atualize a tela e tente novamente']);
  $conn->begin_transaction();try{$u=$conn->prepare("UPDATE producao_objetivos SET prioridade=? WHERE id=? AND fabrica_id=? AND status='ativo'");foreach($ids as $position=>$goalId){$priority=$position+1;$u->bind_param('iii',$priority,$goalId,$fabricaId);$u->execute();}$conn->commit();}catch(Throwable $e){$conn->rollback();send(['status'=>500,'message'=>'Não foi possível salvar a prioridade']);}
  send(['status'=>200,'message'=>'Prioridade dos objetivos atualizada']);
}
if(!$admin && $tipo==='concluir'){
  $q=$conn->prepare('SELECT meta_pacotes FROM producao_objetivos WHERE id=? AND fabrica_id=? AND status=\'ativo\'');$q->bind_param('ii',$id,$fabricaId);$q->execute();$goal=$q->get_result()->fetch_assoc();
  if(!$goal||$goal['meta_pacotes']===null)send(['status'=>403,'message'=>'Objetivos sem meta permanecem ativos até uma ação administrativa']);
}
if($tipo==='criar'||$tipo==='editar'){
  $mid=(int)($_POST['marca_id']??0);$pid=trim((string)($_POST['produto_id']??''));$metaTxt=trim(str_replace(',','.',(string)($_POST['meta_pacotes']??'')));$initialTxt=trim(str_replace(',','.',(string)($_POST['inicial']??'0')));$referenceTxt=trim(str_replace(',','.',(string)($_POST['referencia_tinas']??'')));$reference=null;
  if($referenceTxt!==''&&(!is_numeric($referenceTxt)||(float)$referenceTxt<0.5||(float)$referenceTxt>9999999.9||abs((float)$referenceTxt*2-round((float)$referenceTxt*2))>0.000001))send(['status'=>400,'message'=>'A referência manual deve ser uma quantidade positiva em meias tinas']);
  if($referenceTxt!=='')$reference=(float)$referenceTxt;
  if($mid<1||$pid===''||($metaTxt!==''&&(!is_numeric($metaTxt)||(float)$metaTxt<=0))||!is_numeric($initialTxt)||(float)$initialTxt<0||round((float)$initialTxt,3)!=(float)$initialTxt)send(['status'=>400,'message'=>'Informe produto, meta maior que zero ou deixe a meta vazia, e progresso inicial válido']);
  $valid=objetivoValidarProduto($conn,$fabricaId,$mid,$pid);if(!$valid)send(['status'=>400,'message'=>'O produto não pertence à marca selecionada']);
  $cutoffQuery=$conn->prepare("SELECT COALESCE(MAX(id),0) limite FROM estoque_movimentos WHERE fabrica_id=? AND marca_id=? AND produto_id=? AND operacao='entrada_carrinho'");$cutoffQuery->bind_param('iis',$fabricaId,$mid,$pid);$cutoffQuery->execute();$movementCutoff=(int)$cutoffQuery->get_result()->fetch_assoc()['limite'];
  if($tipo==='editar'){
    $q=$conn->prepare('SELECT * FROM producao_objetivos WHERE id=? AND fabrica_id=?');$q->bind_param('ii',$id,$fabricaId);$q->execute();$old=$q->get_result()->fetch_assoc();if(!$old)send(['status'=>404,'message'=>'Objetivo não encontrado']);
    $meta=$metaTxt===''?null:(float)$metaTxt;
    if((int)$old['marca_id']!==$mid||(string)$old['produto_id']!==$pid){$exists=$conn->prepare("SELECT 1 FROM producao_objetivos WHERE fabrica_id=? AND marca_id=? AND produto_id=? AND status='ativo' LIMIT 1");$exists->bind_param('iis',$fabricaId,$mid,$pid);$exists->execute();if($exists->get_result()->num_rows)send(['status'=>409,'message'=>'Já existe um objetivo ativo para este produto']);$oldLimit=objetivoUltimoMovimento($conn,$fabricaId,(int)$old['marca_id'],(string)$old['produto_id']);$u=$conn->prepare("UPDATE producao_objetivos SET status='substituido',encerrado_por=?,encerrado_em=NOW(),movimento_final_id=? WHERE id=? AND status='ativo'");$u->bind_param('iii',$uid,$oldLimit,$id);$u->execute();$priority=objetivoProximaPrioridade($conn,$fabricaId);$ins=$conn->prepare('INSERT INTO producao_objetivos (fabrica_id,marca_id,produto_id,produto_nome,movimento_inicial_id,meta_pacotes,referencia_tinas_manual,prioridade,criado_por) VALUES (?,?,?,?,?,?,?,?,?)');$name=(string)$valid['produto']['nome'];$ins->bind_param('iissiddii',$fabricaId,$mid,$pid,$name,$movementCutoff,$meta,$reference,$priority,$uid);$ins->execute();$newId=(int)$conn->insert_id;if((float)$initialTxt>0){$reason='Progresso inicial informado na criação após troca de produto';$a=$conn->prepare('INSERT INTO producao_objetivo_ajustes (objetivo_id,quantidade,motivo,usuario_id) VALUES (?,?,?,?)');$a->bind_param('idsi',$newId,$initialTxt,$reason,$uid);$a->execute();}send(['status'=>200,'message'=>'Produto atualizado; o objetivo anterior foi arquivado']);}
    $name=(string)$valid['produto']['nome'];$saldo=objetivoSaldo($conn,$id);$status=$meta!==null&&$saldo>=$meta?'concluido':'ativo';$final=$status==='concluido'?objetivoUltimoMovimento($conn,$fabricaId,$mid,$pid):null;$u=$conn->prepare('UPDATE producao_objetivos SET produto_nome=?,meta_pacotes=?,referencia_tinas_manual=?,status=?,encerrado_por=IF(?=\'concluido\',?,NULL),encerrado_em=IF(?=\'concluido\',COALESCE(encerrado_em,NOW()),NULL),movimento_final_id=? WHERE id=?');$u->bind_param('sddssisii',$name,$meta,$reference,$status,$status,$uid,$status,$final,$id);$u->execute();send(['status'=>200,'message'=>'Objetivo atualizado; produção existente preservada']);
  }
  $exists=$conn->prepare("SELECT 1 FROM producao_objetivos WHERE fabrica_id=? AND marca_id=? AND produto_id=? AND status='ativo' LIMIT 1");$exists->bind_param('iis',$fabricaId,$mid,$pid);$exists->execute();if($exists->get_result()->num_rows)send(['status'=>409,'message'=>'Já existe um objetivo ativo para este produto']);
  $meta=$metaTxt===''?null:(float)$metaTxt;$priority=objetivoProximaPrioridade($conn,$fabricaId);$name=(string)$valid['produto']['nome'];$ins=$conn->prepare('INSERT INTO producao_objetivos (fabrica_id,marca_id,produto_id,produto_nome,movimento_inicial_id,meta_pacotes,referencia_tinas_manual,prioridade,criado_por) VALUES (?,?,?,?,?,?,?,?,?)');$ins->bind_param('iissiddii',$fabricaId,$mid,$pid,$name,$movementCutoff,$meta,$reference,$priority,$uid);if(!$ins->execute())send(['status'=>500,'message'=>'Não foi possível criar o objetivo']);$newId=(int)$conn->insert_id;
  if((float)$initialTxt>0){$reason='Progresso inicial informado na criação';$a=$conn->prepare('INSERT INTO producao_objetivo_ajustes (objetivo_id,quantidade,motivo,usuario_id) VALUES (?,?,?,?)');$a->bind_param('idsi',$newId,$initialTxt,$reason,$uid);$a->execute();}
  send(['status'=>200,'message'=>'Objetivo criado']);
}
if(in_array($tipo,['ajuste','cancelar','concluir','encerrar'],true)){
  $q=$conn->prepare('SELECT * FROM producao_objetivos WHERE id=? AND fabrica_id=?');$q->bind_param('ii',$id,$fabricaId);$q->execute();$obj=$q->get_result()->fetch_assoc();if(!$obj)send(['status'=>404,'message'=>'Objetivo não encontrado']);
  if(in_array($tipo,['ajuste','concluir'],true)&&$obj['status']!=='ativo')send(['status'=>409,'message'=>'Somente objetivos ativos podem receber ajustes ou ser encerrados']);
  if($tipo==='ajuste'){$amountTxt=trim(str_replace(',','.',(string)($_POST['quantidade']??'')));$reason=trim((string)($_POST['motivo']??''));$saldo=objetivoSaldo($conn,$id);if(!is_numeric($amountTxt)||(float)$amountTxt==0||round((float)$amountTxt,3)!=(float)$amountTxt||$reason===''||strlen($reason)>500||(float)$saldo+(float)$amountTxt<0)send(['status'=>400,'message'=>'Ajuste precisa ser diferente de zero, ter motivo e não pode deixar saldo negativo']);$amount=(float)$amountTxt;$a=$conn->prepare('INSERT INTO producao_objetivo_ajustes (objetivo_id,quantidade,motivo,usuario_id) VALUES (?,?,?,?)');$a->bind_param('idsi',$id,$amount,$reason,$uid);$a->execute();if($obj['meta_pacotes']!==null&&objetivoSaldo($conn,$id)>=(float)$obj['meta_pacotes']){$limit=objetivoUltimoMovimento($conn,$fabricaId,(int)$obj['marca_id'],(string)$obj['produto_id']);$u=$conn->prepare("UPDATE producao_objetivos SET status='concluido',encerrado_por=?,encerrado_em=NOW(),movimento_final_id=? WHERE id=?");$u->bind_param('iii',$uid,$limit,$id);$u->execute();}send(['status'=>200,'message'=>'Ajuste auditável registrado']);}
  if($tipo==='concluir'&&!$admin&&$obj['meta_pacotes']!==null&&objetivoSaldo($conn,$id)>=(float)$obj['meta_pacotes'])send(['status'=>409,'message'=>'A meta já foi atingida; o objetivo será concluído automaticamente']);
  $status=$tipo==='cancelar'?'cancelado':'incompleto';$limit=objetivoUltimoMovimento($conn,$fabricaId,(int)$obj['marca_id'],(string)$obj['produto_id']);$u=$conn->prepare('UPDATE producao_objetivos SET status=?,encerrado_por=?,encerrado_em=NOW(),movimento_final_id=? WHERE id=?');$u->bind_param('siii',$status,$uid,$limit,$id);$u->execute();send(['status'=>200,'message'=>$tipo==='cancelar'?'Objetivo cancelado':'Objetivo encerrado como incompleto']);
}
send(['status'=>400,'message'=>'Ação inválida']);
?>
