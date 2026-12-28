<?php
function producaoFabricaId(): int { return (int) ($_SESSION['fabrica_id'] ?? 0); }
function producaoStmtFetchAssoc(mysqli_stmt $stmt): ?array {
  $result = null;
  try {
    $result = $stmt->get_result();
    return $result->fetch_assoc() ?: null;
  } finally {
    if ($result instanceof mysqli_result) $result->free();
    $stmt->close();
  }
}
function producaoStmtFetchAll(mysqli_stmt $stmt): array {
  $result = null;
  try {
    $result = $stmt->get_result();
    return $result->fetch_all(MYSQLI_ASSOC);
  } finally {
    if ($result instanceof mysqli_result) $result->free();
    $stmt->close();
  }
}
function producaoExecucaoAtiva($conn, int $usuarioId, int $fabricaId): ?array {
  $stmt = $conn->prepare("SELECT e.*, t.nome AS turno_nome, t.inicio AS turno_inicio, t.fim AS turno_fim, t.almoco_inicio, t.almoco_fim, t.tolerancia_minutos FROM producao_execucoes e JOIN producao_turnos t ON t.id=e.turno_id WHERE e.fabrica_id=? AND e.gerente_id=? AND e.status IN ('ativa','pausa') ORDER BY e.inicio DESC LIMIT 1");
  $stmt->bind_param('ii', $fabricaId, $usuarioId); $stmt->execute();
  return producaoStmtFetchAssoc($stmt);
}
function producaoDuracaoProdutivaMinutos(array $turno): int {
  $minutos = static fn(string $horario): int => (int)substr($horario, 0, 2) * 60 + (int)substr($horario, 3, 2);
  $inicio = $minutos((string)$turno['turno_inicio']);
  $fim = $minutos((string)$turno['turno_fim']);
  if ($fim <= $inicio) $fim += 1440;
  $duracao = $fim - $inicio;
  if (!empty($turno['almoco_inicio']) && !empty($turno['almoco_fim'])) {
    $almocoInicio = $minutos((string)$turno['almoco_inicio']);
    $almocoFim = $minutos((string)$turno['almoco_fim']);
    while ($almocoInicio < $inicio) $almocoInicio += 1440;
    while ($almocoFim <= $almocoInicio) $almocoFim += 1440;
    $duracao -= max(0, min($almocoFim, $fim) - max($almocoInicio, $inicio));
  }
  return $duracao;
}
function producaoAgora($conn): string {
  $result = $conn->query('SELECT NOW() AS momento');
  try {
    $row = $result->fetch_assoc();
    return (string) ($row['momento'] ?? date('Y-m-d H:i:s'));
  } finally {
    $result->free();
  }
}
function producaoHorarioPlanejado(array $execucao, string $etapa, string $registrado): string {
  $campos = ['inicio' => 'turno_inicio', 'pausa' => 'almoco_inicio', 'retorno' => 'almoco_fim', 'fim' => 'turno_fim'];
  $campo = $campos[$etapa] ?? null;
  if (!$campo || empty($execucao[$campo])) return $registrado;
  $timezone = new DateTimeZone('Etc/GMT+3');
  $registro = new DateTimeImmutable($registrado, $timezone);
  $inicioExecucao = new DateTimeImmutable($execucao['inicio'] ?? $registrado, $timezone);
  $base = $inicioExecucao->setTime(0, 0);
  $horarios = ['turno_inicio', 'almoco_inicio', 'almoco_fim', 'turno_fim'];
  $anterior = null;
  foreach ($horarios as $horario) {
    if (empty($execucao[$horario])) continue;
    $planejado = $base->setTime((int)substr($execucao[$horario], 0, 2), (int)substr($execucao[$horario], 3, 2));
    if ($anterior && $planejado <= $anterior) $planejado = $planejado->modify('+1 day');
    if ($horario === $campo) {
      $distancia = abs($registro->getTimestamp() - $planejado->getTimestamp());
      return $distancia <= max(0, (int)($execucao['tolerancia_minutos'] ?? 30)) * 60 ? $planejado->format('Y-m-d H:i:s') : $registrado;
    }
    $anterior = $planejado;
  }
  return $registrado;
}
function producaoAlinharRegistroEtapa(array $execucao, string $registrado): string {
  $melhor = $registrado;
  $menorDistancia = PHP_INT_MAX;
  foreach (['inicio', 'pausa', 'retorno', 'fim'] as $etapa) {
    $ajustado = producaoHorarioPlanejado($execucao, $etapa, $registrado);
    if ($ajustado === $registrado) continue;
    $distancia = abs(strtotime($registrado) - strtotime($ajustado));
    if ($distancia < $menorDistancia) { $melhor = $ajustado; $menorDistancia = $distancia; }
  }
  return $melhor;
}
function producaoAbrirPresencasAtivas($conn, int $execucaoId, string $inicio): void {
  $open=$conn->prepare('SELECT pessoa_id,inicio FROM producao_execucao_presencas WHERE execucao_id=? AND fim IS NULL');
  $open->bind_param('i',$execucaoId); $open->execute();
  $alreadyOpen=[];
  foreach(producaoStmtFetchAll($open) as $row)$alreadyOpen[(int)$row['pessoa_id']]=$row['inicio'];
  $people=$conn->prepare('SELECT pessoa_id FROM producao_execucao_pessoas WHERE execucao_id=? AND presente=1');
  $people->bind_param('i',$execucaoId); $people->execute();
  $peopleRows=producaoStmtFetchAll($people);
  $resume=$conn->prepare('UPDATE producao_execucao_presencas SET inicio=? WHERE execucao_id=? AND pessoa_id=? AND inicio IS NULL AND fim IS NULL');
  $insert=$conn->prepare('INSERT INTO producao_execucao_presencas (execucao_id,pessoa_id,inicio,fim) VALUES (?,?,?,NULL)');
  foreach ($peopleRows as $person) {
    $pessoaId=(int)$person['pessoa_id'];
    if (array_key_exists($pessoaId,$alreadyOpen)) {
      if ($alreadyOpen[$pessoaId]===null) { $resume->bind_param('sii',$inicio,$execucaoId,$pessoaId); $resume->execute(); }
      continue;
    }
    $insert->bind_param('iis',$execucaoId,$pessoaId,$inicio); $insert->execute();
  }
  $resume->close(); $insert->close();
}
function producaoFecharPresencas($conn, int $execucaoId, string $fim, ?int $pessoaId = null): void {
  if ($pessoaId === null) {
    $stmt=$conn->prepare('UPDATE producao_execucao_presencas SET fim=? WHERE execucao_id=? AND fim IS NULL');
    $stmt->bind_param('si',$fim,$execucaoId);
  } else {
    $stmt=$conn->prepare('UPDATE producao_execucao_presencas SET fim=? WHERE execucao_id=? AND pessoa_id=? AND fim IS NULL');
    $stmt->bind_param('sii',$fim,$execucaoId,$pessoaId);
  }
  $stmt->execute();
}
function producaoTransicionarExecucao($conn, int $execucaoId, string $de, string $para, string $tipo, string $titulo, string $detalhes = '', bool $automatico = false, ?string $chave = null): bool {
  $momento=producaoAgora($conn);
  $q=$conn->prepare("SELECT e.inicio,t.inicio turno_inicio,t.fim turno_fim,t.almoco_inicio,t.almoco_fim,t.tolerancia_minutos FROM producao_execucoes e JOIN producao_turnos t ON t.id=e.turno_id WHERE e.id=?");
  $q->bind_param('i',$execucaoId);$q->execute();$dados=$q->get_result()->fetch_assoc();$q->close();
  if($dados)$momento=producaoHorarioPlanejado($dados,$tipo,$momento);
  if ($para === 'encerrada') {
    $stmt=$conn->prepare("UPDATE producao_execucoes SET status='encerrada',fim=? WHERE id=? AND status=?");
    $stmt->bind_param('sis',$momento,$execucaoId,$de);
  } else {
    $stmt=$conn->prepare('UPDATE producao_execucoes SET status=? WHERE id=? AND status=?');
    $stmt->bind_param('sis',$para,$execucaoId,$de);
  }
  $stmt->execute();
  if (!$stmt->affected_rows) return false;
  if ($para === 'ativa') producaoAbrirPresencasAtivas($conn,$execucaoId,$momento);
  else producaoFecharPresencas($conn,$execucaoId,$momento);
  producaoEvento($conn,$execucaoId,$tipo,$titulo,$detalhes,$automatico,$chave,null,$momento);
  return true;
}
function producaoEvento($conn, int $execucaoId, string $tipo, string $titulo, string $detalhes = '', bool $automatico = false, ?string $chave = null, ?int $movimentoId = null, ?string $ocorridoEm = null): void {
  $stmt=$conn->prepare('INSERT IGNORE INTO producao_eventos (execucao_id,movimento_id,tipo,titulo,detalhes,ocorrido_em,automatico,chave_idempotencia) VALUES (?,?,?,?,?,COALESCE(?,NOW()),?,?)');
  $auto=$automatico?1:0; $stmt->bind_param('iissssis',$execucaoId,$movimentoId,$tipo,$titulo,$detalhes,$ocorridoEm,$auto,$chave); $stmt->execute();
  $stmt->close();
}
function producaoFormatarQuantidade(float $quantidade): string {
  return rtrim(rtrim(number_format($quantidade, 3, ',', '.'), '0'), ',');
}
function producaoHorasLiquidasTurno(array $turno): float {
  if (empty($turno['inicio']) || empty($turno['fim'])) return 0.0;
  $timezone = new DateTimeZone('Etc/GMT+3');
  $inicio = new DateTimeImmutable($turno['inicio'], $timezone);
  $fim = new DateTimeImmutable($turno['fim'], $timezone);
  if ($fim <= $inicio) return 0.0;
  $segundos = $fim->getTimestamp() - $inicio->getTimestamp();
  if (!empty($turno['almoco_inicio']) && !empty($turno['almoco_fim'])) {
    $almocoInicio = $inicio->setTime((int)substr($turno['almoco_inicio'], 0, 2), (int)substr($turno['almoco_inicio'], 3, 2));
    $almocoFim = $inicio->setTime((int)substr($turno['almoco_fim'], 0, 2), (int)substr($turno['almoco_fim'], 3, 2));
    if ($almocoInicio < $inicio) $almocoInicio = $almocoInicio->modify('+1 day');
    if ($almocoFim <= $almocoInicio) $almocoFim = $almocoFim->modify('+1 day');
    $inicioAlmocoEfetivo = max($inicio->getTimestamp(), $almocoInicio->getTimestamp());
    $fimAlmocoEfetivo = min($fim->getTimestamp(), $almocoFim->getTimestamp());
    $segundos -= max(0, $fimAlmocoEfetivo - $inicioAlmocoEfetivo);
  }
  return max(0, $segundos / 3600);
}
function producaoWebhookUrlValida(string $url): bool {
  if ($url === '' || strlen($url) > 2048 || filter_var($url, FILTER_VALIDATE_URL) === false) return false;
  $partes = parse_url($url);
  return is_array($partes) && in_array(strtolower($partes['scheme'] ?? ''), ['http', 'https'], true)
    && empty($partes['user']) && empty($partes['pass']) && empty($partes['fragment']);
}
function producaoEnviarWebhook(string $url, string $mensagem): array {
  if (!producaoWebhookUrlValida($url)) return ['ok' => false, 'status' => 0, 'erro' => 'URL de webhook inválida.'];
  $payload = json_encode(['mensagem' => $mensagem], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
  $curl = curl_init($url);
  curl_setopt_array($curl, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => $payload,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 3,
    CURLOPT_TIMEOUT => 5,
    CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
    CURLOPT_FOLLOWLOCATION => false
  ]);
  $response = curl_exec($curl);
  $erro = curl_error($curl);
  $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
  curl_close($curl);
  return ['ok' => $response !== false && $status >= 200 && $status < 300, 'status' => $status, 'erro' => $erro];
}
function producaoEnviarResumoTurno(mysqli $conn, int $execucaoId): void {
  try {
    $turno = $conn->prepare('SELECT t.nome, t.almoco_inicio, t.almoco_fim, e.inicio, e.fim, f.webhook_producao_url FROM producao_execucoes e JOIN producao_turnos t ON t.id=e.turno_id JOIN fabricas f ON f.id=e.fabrica_id WHERE e.id=?');
    $turno->bind_param('i', $execucaoId); $turno->execute();
    $dadosTurno = producaoStmtFetchAssoc($turno);
    if (!$dadosTurno) throw new RuntimeException('Execução não encontrada para montar o resumo.');

    $pessoas = $conn->prepare('SELECT DISTINCT p.nome FROM producao_execucao_presencas ep JOIN producao_pessoas p ON p.id=ep.pessoa_id WHERE ep.execucao_id=? ORDER BY p.nome');
    $pessoas->bind_param('i', $execucaoId); $pessoas->execute();
    $nomes = array_column(producaoStmtFetchAll($pessoas), 'nome');

    $produtos = $conn->prepare("SELECT produto_nome, SUM(quantidade) quantidade FROM estoque_movimentos WHERE execucao_id=? AND operacao='entrada_carrinho' GROUP BY produto_id,produto_nome ORDER BY produto_nome");
    $produtos->bind_param('i', $execucaoId); $produtos->execute();
    $itens = producaoStmtFetchAll($produtos);
    $total = array_sum(array_map(static fn($item) => (float)$item['quantidade'], $itens));
    $pessoasTrabalharam = count($nomes);
    $data = new DateTimeImmutable($dadosTurno['inicio'], new DateTimeZone('Etc/GMT+3'));
    $horasLiquidas = producaoHorasLiquidasTurno($dadosTurno);
    $mediaProducao = $horasLiquidas > 0 ? $total / $horasLiquidas : null;
    $linhas = [
      '📅 '.$data->format('d/m/Y').' — '.(function_exists('mb_strtoupper') ? mb_strtoupper($dadosTurno['nome'], 'UTF-8') : strtoupper($dadosTurno['nome'])),
      '',
      '📦 Produção total: '.producaoFormatarQuantidade((float)$total),
      '⚡ Média de produção: '.($mediaProducao === null ? 'não calculada' : number_format($mediaProducao, 1, ',', '.').' pct/h'),
      '👥 Colaboradores: '.$pessoasTrabalharam.' '.($pessoasTrabalharam === 1 ? 'pessoa' : 'pessoas'),
      '',
      'Produção por produto'
    ];
    foreach ($itens as $item) $linhas[] = '• '.$item['produto_nome'].': '.producaoFormatarQuantidade((float)$item['quantidade']).' un';
    if (!$itens) $linhas[] = '• Nenhum produto registrado';
    $linhas[] = '';
    $linhas[] = 'Equipe do turno';
    $linhas[] = $nomes ? implode(', ', $nomes).'.' : 'Nenhuma pessoa registrada.';
    $linhas[] = '';
    $linhas[] = '💰 Custo de produção';
    $linhas[] = $total > 0
      ? '• Custo por pacote: R$ '.number_format(($pessoasTrabalharam * 100) / $total, 2, ',', '.')
      : '• Custo por pacote: não calculado (sem produção)';

    $resultado = producaoEnviarWebhook((string) $dadosTurno['webhook_producao_url'], implode("\n", $linhas));
    if (!$resultado['ok']) {
      error_log('[producao-resumo] execucao='.$execucaoId.' webhook_status='.$resultado['status'].' erro='.($resultado['erro'] ?: 'resposta HTTP inválida'));
    }
  } catch (Throwable $e) {
    error_log('[producao-resumo] execucao='.$execucaoId.' erro='.$e->getMessage());
  }
}
function producaoJson($data, int $status = 200): never { $data['status']=$status; send($data); }
function producaoAdmin(): void { fabricaExigirAdmin(); }
function producaoValidarCor(string $cor): bool { return (bool) preg_match('/^#[0-9a-fA-F]{6}$/', $cor); }
function producaoSincronizarFotosValidade($conn, array $execucao): void {
  $execucaoId = (int) $execucao['id'];
  $gerenteId = (int) $execucao['gerente_id'];
  $fabricaId = (int) $execucao['fabrica_id'];
  $inicio = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $execucao['inicio'], new DateTimeZone('Etc/GMT+3'));
  if (!$inicio) return;
  $proximo = $inicio->setTime((int) $inicio->format('H'), 0)->modify('+1 hour');
  $agora = new DateTimeImmutable('now', new DateTimeZone('Etc/GMT+3'));
  $fim = !empty($execucao['fim']) ? DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $execucao['fim'], new DateTimeZone('Etc/GMT+3')) : null;
  $limite = $fim && $fim < $agora ? $fim : $agora;
  $ultimaSituacao = $conn->prepare("SELECT tipo FROM producao_eventos WHERE execucao_id=? AND tipo IN ('pausa','retorno','fim') AND ocorrido_em<=? ORDER BY ocorrido_em DESC,id DESC LIMIT 1");
  $existe = $conn->prepare('SELECT id,evento_id FROM producao_fotos_validade WHERE execucao_id=? AND previsto_em=? LIMIT 1');
  $criar = $conn->prepare('INSERT IGNORE INTO producao_fotos_validade (execucao_id,fabrica_id,gerente_id,previsto_em,criado_em) VALUES (?,?,?,?,NOW())');
  $evento = $conn->prepare("INSERT IGNORE INTO producao_eventos (execucao_id,tipo,titulo,detalhes,ocorrido_em,automatico,chave_idempotencia) VALUES (?,'validade','Foto da validade pendente','Aguardando foto da etiqueta de validade',?,1,?)");
  $vincular = $conn->prepare('UPDATE producao_fotos_validade SET evento_id=? WHERE execucao_id=? AND previsto_em=? AND evento_id IS NULL');
  for ($hora = $proximo; $hora <= $limite; $hora = $hora->modify('+1 hour')) {
    $previsto = $hora->format('Y-m-d H:i:s');
    $ultimaSituacao->bind_param('is', $execucaoId, $previsto);
    $ultimaSituacao->execute();
    $situacao = $ultimaSituacao->get_result()->fetch_assoc()['tipo'] ?? 'inicio';
    if ($situacao === 'pausa' || $situacao === 'fim') continue;
    $existe->bind_param('is', $execucaoId, $previsto);
    $existe->execute();
    $registro = $existe->get_result()->fetch_assoc();
    if ($registro && !empty($registro['evento_id'])) continue;
    if (!$registro) {
      $criar->bind_param('iiis', $execucaoId, $fabricaId, $gerenteId, $previsto);
      $criar->execute();
    }
    $chave = 'validade:' . $execucaoId . ':' . str_replace(['-', ' ', ':'], '', $previsto);
    $evento->bind_param('iss', $execucaoId, $previsto, $chave);
    $evento->execute();
    $eventoId = (int) $conn->insert_id;
    if (!$eventoId) {
      $buscarEvento = $conn->prepare('SELECT id FROM producao_eventos WHERE chave_idempotencia=? LIMIT 1');
      $buscarEvento->bind_param('s', $chave);
      $buscarEvento->execute();
      $eventoId = (int) ($buscarEvento->get_result()->fetch_assoc()['id'] ?? 0);
    }
    if ($eventoId) {
      $vincular->bind_param('iis', $eventoId, $execucaoId, $previsto);
      $vincular->execute();
    }
  }
}
function producaoFotosValidadePendentes($conn, int $execucaoId): array {
  $stmt = $conn->prepare('SELECT id,previsto_em FROM producao_fotos_validade WHERE execucao_id=? AND caminho_foto IS NULL ORDER BY previsto_em,id');
  $stmt->bind_param('i', $execucaoId);
  $stmt->execute();
  return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}
?>
