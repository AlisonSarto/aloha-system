<?php
include $_SERVER['DOCUMENT_ROOT'].'/server/funcs/access.php';
fabricaExigirAdmin();
accessApi('fabricas', 'visualizar');
if ($_SERVER['REQUEST_METHOD'] !== 'GET') send(['status' => 405, 'message' => 'Método não aceitado']);

$fabricaId = (int) ($_SESSION['fabrica_id'] ?? 0);
if ($fabricaId < 1 || !fabricaCarregar($conn, $fabricaId)) send(['status' => 400, 'message' => 'Selecione uma fábrica']);

$stmt = $conn->prepare("SELECT o.id,o.produto_nome,o.meta_pacotes,m.nome marca_nome,
  COALESCE((SELECT SUM(x.quantidade) FROM estoque_movimentos x WHERE x.fabrica_id=o.fabrica_id AND x.marca_id=o.marca_id AND x.produto_id=o.produto_id AND x.operacao='entrada_carrinho' AND x.id>o.movimento_inicial_id AND (o.movimento_final_id IS NULL OR x.id<=o.movimento_final_id)),0)+
  COALESCE((SELECT SUM(a.quantidade) FROM producao_objetivo_ajustes a WHERE a.objetivo_id=o.id),0) produzido
  FROM producao_objetivos o JOIN marcas m ON m.id=o.marca_id
  WHERE o.fabrica_id=? AND o.status='ativo' ORDER BY o.prioridade,o.criado_em,o.id");
$stmt->bind_param('i', $fabricaId);
$stmt->execute();
$goals = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
foreach ($goals as &$goal) {
  $goal['id'] = (int) $goal['id'];
  $goal['meta_pacotes'] = $goal['meta_pacotes'] === null ? null : (float) $goal['meta_pacotes'];
  $goal['produzido'] = (float) $goal['produzido'];
}
unset($goal);

$stmt = $conn->prepare("SELECT e.id,e.inicio,e.status,t.nome turno_nome FROM producao_execucoes e
  JOIN producao_turnos t ON t.id=e.turno_id WHERE e.fabrica_id=? AND e.status IN ('ativa','pausa')
  ORDER BY e.inicio DESC,e.id DESC LIMIT 1");
$stmt->bind_param('i', $fabricaId);
$stmt->execute();
$run = $stmt->get_result()->fetch_assoc() ?: null;
$shift = null;
if ($run) {
  $runId = (int) $run['id'];
  $stmt = $conn->prepare('SELECT COUNT(*) quantidade FROM producao_execucao_pessoas WHERE execucao_id=? AND presente=1');
  $stmt->bind_param('i', $runId);
  $stmt->execute();
  $people = (int) ($stmt->get_result()->fetch_assoc()['quantidade'] ?? 0);

  $stmt = $conn->prepare("SELECT COALESCE(SUM(quantidade),0) quantidade FROM estoque_movimentos WHERE execucao_id=? AND operacao='entrada_carrinho'");
  $stmt->bind_param('i', $runId);
  $stmt->execute();
  $total = (float) ($stmt->get_result()->fetch_assoc()['quantidade'] ?? 0);

  $stmt = $conn->prepare("SELECT produto_nome FROM estoque_movimentos WHERE execucao_id=? AND operacao='entrada_carrinho' ORDER BY registrado_em DESC,id DESC LIMIT 1");
  $stmt->bind_param('i', $runId);
  $stmt->execute();
  $product = $stmt->get_result()->fetch_assoc()['produto_nome'] ?? null;

  $stmt = $conn->prepare("SELECT tipo,ocorrido_em FROM producao_eventos WHERE execucao_id=? AND tipo IN ('pausa','retorno','fim') ORDER BY ocorrido_em,id");
  $stmt->bind_param('i', $runId);
  $stmt->execute();
  $events = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
  $cursor = strtotime($run['inicio']);
  $activeSeconds = 0;
  $producing = $run['status'] === 'ativa';
  foreach ($events as $event) {
    $at = strtotime($event['ocorrido_em']);
    if ($event['tipo'] === 'pausa' && $producing) {
      $activeSeconds += max(0, $at - $cursor);
      $producing = false;
    } elseif ($event['tipo'] === 'retorno' && !$producing) {
      $cursor = $at;
      $producing = true;
    } elseif ($event['tipo'] === 'fim' && $producing) {
      $activeSeconds += max(0, $at - $cursor);
      $producing = false;
    }
  }
  if ($producing) $activeSeconds += max(0, time() - $cursor);

  $shift = [
    'id' => $runId,
    'turno' => $run['turno_nome'],
    'status' => $run['status'],
    'pessoas' => $people,
    'total_produzido' => $total,
    'produto_atual' => $product,
    'frequencia' => $activeSeconds > 0 ? round($total * 3600 / $activeSeconds, 2) : null
  ];
}

$stmt = $conn->prepare("SELECT produto_nome,quantidade,registrado_em FROM estoque_movimentos WHERE fabrica_id=? AND operacao='saida_concentrado' ORDER BY registrado_em DESC,id DESC LIMIT 1");
$stmt->bind_param('i', $fabricaId);
$stmt->execute();
$latestConcentrate = $stmt->get_result()->fetch_assoc() ?: null;
if ($latestConcentrate) $latestConcentrate['quantidade'] = (float) $latestConcentrate['quantidade'];

send(['status' => 200, 'objetivos' => $goals, 'turno' => $shift, 'ultima_saida_concentrado' => $latestConcentrate]);
?>
