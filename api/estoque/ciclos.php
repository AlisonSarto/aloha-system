<?php

  include $_SERVER['DOCUMENT_ROOT'].'/server/funcs/access.php';
  accessApi('estoque_relatorio', 'visualizar');
  include_once $_SERVER['DOCUMENT_ROOT'].'/server/funcs/estoque.php';

  if ($_SERVER['REQUEST_METHOD'] !== 'GET') send(['status' => 405, 'message' => 'Método não aceitado']);
  $fabrica = estoqueFabricaAtual($conn);
  $fabricaId = (int) $fabrica['id'];
  $limite = 250;
  $stmt = $conn->prepare('SELECT id,fabrica_id,materia_prima_tipo,materia_prima_id,materia_prima_nome,marca_id,marca_nome,inicio_movimento_id,fim_movimento_id,inicio_em,fim_em,materia_prima_usada_g,pacotes_produzidos,media_g_por_pacote FROM estoque_ciclos_consumo WHERE fabrica_id=? ORDER BY inicio_em DESC,id DESC LIMIT ?');
  if (!$stmt) send(['status' => 500, 'message' => 'Não foi possível preparar a consulta de ciclos']);
  $stmt->bind_param('ii', $fabricaId, $limite);
  if (!$stmt->execute()) send(['status' => 500, 'message' => 'Não foi possível carregar os ciclos de consumo']);

  $ciclos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
  $ids = array_map(static fn($ciclo) => (int) $ciclo['id'], $ciclos);
  $pacotesPorCiclo = [];
  if ($ids) {
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $tipos = str_repeat('i', count($ids));
    $pacotes = $conn->prepare("SELECT ciclo_id,marca_id,marca_nome,produto_id,produto_nome,quantidade FROM estoque_ciclo_pacotes WHERE ciclo_id IN ($placeholders) ORDER BY marca_nome,produto_nome");
    if (!$pacotes) send(['status' => 500, 'message' => 'Não foi possível preparar os pacotes associados aos ciclos']);
    $argumentos = [$tipos];
    foreach ($ids as $indice => $_) $argumentos[] = &$ids[$indice];
    call_user_func_array([$pacotes, 'bind_param'], $argumentos);
    if (!$pacotes->execute()) send(['status' => 500, 'message' => 'Não foi possível carregar os pacotes associados aos ciclos']);
    foreach ($pacotes->get_result()->fetch_all(MYSQLI_ASSOC) as $pacote) {
      $cicloId = (int) $pacote['ciclo_id'];
      $pacote['marca_id'] = (int) $pacote['marca_id'];
      $pacote['quantidade'] = (float) $pacote['quantidade'];
      $pacotesPorCiclo[$cicloId][] = $pacote;
    }
  }

  foreach ($ciclos as &$ciclo) {
    $cicloId = (int) $ciclo['id'];
    $ciclo['id'] = $cicloId;
    $ciclo['marca_id'] = (int) $ciclo['marca_id'];
    $ciclo['materia_prima_usada_g'] = (float) $ciclo['materia_prima_usada_g'];
    $ciclo['pacotes_produzidos'] = (float) $ciclo['pacotes_produzidos'];
    $ciclo['media_g_por_pacote'] = $ciclo['media_g_por_pacote'] === null ? null : (float) $ciclo['media_g_por_pacote'];
    $ciclo['aberto'] = $ciclo['fim_em'] === null;
    $ciclo['pacotes_associados'] = $pacotesPorCiclo[$cicloId] ?? [];
  }
  unset($ciclo);

  send(['status' => 200, 'ciclos' => $ciclos, 'limite' => $limite]);

?>
