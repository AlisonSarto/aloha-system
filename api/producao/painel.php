<?php
include $_SERVER['DOCUMENT_ROOT'].'/server/funcs/access.php'; accessApi('estoque_operacao','visualizar');
include_once $_SERVER['DOCUMENT_ROOT'].'/server/funcs/estoque.php'; include_once $_SERVER['DOCUMENT_ROOT'].'/server/funcs/producao.php';
if ($_SERVER['REQUEST_METHOD']!=='GET') send(['status'=>405,'message'=>'Método não aceitado']);
$f=estoqueFabricaAtual($conn); $fid=(int)$f['id']; $uid=(int)$_SESSION['id'];
$stmt=$conn->prepare('SELECT id,nome,inicio,fim,almoco_inicio,almoco_fim FROM producao_turnos WHERE fabrica_id=? AND gerente_id=? AND ativo=1 ORDER BY nome');
$stmt->bind_param('ii',$fid,$uid);$stmt->execute();$turnos=$stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$run=producaoExecucaoAtiva($conn,$uid,$fid); $people=[];
if($run) producaoSincronizarFotosValidade($conn,$run);
if($run){$s=$conn->prepare('SELECT p.id,p.nome,ep.presente FROM producao_execucao_pessoas ep JOIN producao_pessoas p ON p.id=ep.pessoa_id WHERE ep.execucao_id=? ORDER BY p.nome');$s->bind_param('i',$run['id']);$s->execute();$people=$s->get_result()->fetch_all(MYSQLI_ASSOC);}
$totais=[];$eventos=[];$alertas=[];$metaEquipe=null;$quantidadeEquipe=0;$ritmoAtual=0;
if($run){
 $s=$conn->prepare("SELECT produto_id,produto_nome,SUM(quantidade) quantidade FROM estoque_movimentos WHERE execucao_id=? AND operacao='entrada_carrinho' GROUP BY produto_id,produto_nome ORDER BY produto_nome");$s->bind_param('i',$run['id']);$s->execute();$totais=$s->get_result()->fetch_all(MYSQLI_ASSOC);
 $s=$conn->prepare('SELECT COUNT(*) quantidade FROM producao_execucao_pessoas WHERE execucao_id=? AND presente=1');$s->bind_param('i',$run['id']);$s->execute();$quantidadeEquipe=(int)($s->get_result()->fetch_assoc()['quantidade']??0);
 $s=$conn->prepare('SELECT pacotes_por_hora FROM producao_metas WHERE fabrica_id=? AND colaboradores=? LIMIT 1');$s->bind_param('ii',$fid,$quantidadeEquipe);$s->execute();$meta=$s->get_result()->fetch_assoc();if($meta)$metaEquipe=(float)$meta['pacotes_por_hora'];
 $s=$conn->prepare("SELECT tipo,ocorrido_em FROM producao_eventos WHERE execucao_id=? AND tipo IN ('pausa','retorno','fim') ORDER BY ocorrido_em,id");$s->bind_param('i',$run['id']);$s->execute();$eventosTempo=$s->get_result()->fetch_all(MYSQLI_ASSOC);
 $cursor=strtotime($run['inicio']);$tempoAtivo=0;$emProducao=true;
 foreach($eventosTempo as $ev){$momento=strtotime($ev['ocorrido_em']);if($ev['tipo']==='pausa'&&$emProducao){$tempoAtivo+=max(0,$momento-$cursor);$emProducao=false;}elseif($ev['tipo']==='retorno'&&!$emProducao){$cursor=$momento;$emProducao=true;}elseif($ev['tipo']==='fim'&&$emProducao){$tempoAtivo+=max(0,$momento-$cursor);$emProducao=false;}}
 if($emProducao)$tempoAtivo+=max(0,time()-$cursor);$totalProduzido=array_sum(array_map(static fn($item)=>(float)$item['quantidade'],$totais));if($tempoAtivo>0)$ritmoAtual=round($totalProduzido*3600/$tempoAtivo,2);
 $s=$conn->prepare("SELECT e.id,e.tipo,e.titulo,e.detalhes,e.ocorrido_em,e.automatico,m.quantidade,m.produto_nome,COALESCE(IF(m.foto_carrinho IS NULL,NULL,CONCAT('/api/estoque/foto?id=',m.id)),IF(pv.caminho_foto IS NULL,NULL,CONCAT('/api/producao/foto-validade.php?id=',pv.id))) foto_url FROM producao_eventos e LEFT JOIN estoque_movimentos m ON m.id=e.movimento_id LEFT JOIN producao_fotos_validade pv ON pv.evento_id=e.id WHERE e.execucao_id=? ORDER BY e.ocorrido_em DESC,e.id DESC");$s->bind_param('i',$run['id']);$s->execute();$eventos=$s->get_result()->fetch_all(MYSQLI_ASSOC);
 $s=$conn->prepare("SELECT o.id,a.codigo,a.titulo,a.mensagem,a.tipo,o.vence_em FROM producao_alerta_ocorrencias o JOIN producao_alertas a ON a.id=o.alerta_id WHERE o.execucao_id=? AND o.estado='pendente' AND o.notificar_em<=NOW() ORDER BY o.criado_em");$s->bind_param('i',$run['id']);$s->execute();$alertas=$s->get_result()->fetch_all(MYSQLI_ASSOC);
}
$roster=[]; if(!$run && $turnos){$s=$conn->prepare('SELECT p.id,p.nome,tp.turno_id FROM producao_turno_pessoas tp JOIN producao_pessoas p ON p.id=tp.pessoa_id WHERE p.ativo=1 AND tp.turno_id IN ('.implode(',',array_map(fn($x)=>(int)$x['id'],$turnos)).') ORDER BY p.nome');$s->execute();$roster=$s->get_result()->fetch_all(MYSQLI_ASSOC);}
$latest=null;if($run){$s=$conn->prepare("SELECT m.produto_nome,m.cor_produto,m.marca_id,ma.nome marca_nome FROM estoque_movimentos m JOIN marcas ma ON ma.id=m.marca_id WHERE m.execucao_id=? AND m.operacao='entrada_carrinho' ORDER BY m.registrado_em DESC,m.id DESC LIMIT 1");$s->bind_param('i',$run['id']);$s->execute();$latest=$s->get_result()->fetch_assoc()?:null;}
send(['status'=>200,'fabrica_nome'=>$f['nome'],'turnos'=>$turnos,'execucao'=>$run,'pessoas'=>$people,'equipe_disponivel'=>$roster,'totais'=>$totais,'eventos'=>$eventos,'alertas'=>$alertas,'ultimo_produto'=>$latest,'meta_equipe'=>$metaEquipe,'quantidade_equipe'=>$quantidadeEquipe,'ritmo_atual'=>$ritmoAtual]);
?>
