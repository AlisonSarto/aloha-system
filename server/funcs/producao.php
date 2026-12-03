<?php
function producaoFabricaId(): int { return (int) ($_SESSION['fabrica_id'] ?? 0); }
function producaoExecucaoAtiva($conn, int $usuarioId, int $fabricaId): ?array {
  $stmt = $conn->prepare("SELECT e.*, t.nome AS turno_nome, t.almoco_inicio, t.almoco_fim FROM producao_execucoes e JOIN producao_turnos t ON t.id=e.turno_id WHERE e.fabrica_id=? AND e.gerente_id=? AND e.status IN ('ativa','pausa') ORDER BY e.inicio DESC LIMIT 1");
  $stmt->bind_param('ii', $fabricaId, $usuarioId); $stmt->execute();
  return $stmt->get_result()->fetch_assoc() ?: null;
}
function producaoEvento($conn, int $execucaoId, string $tipo, string $titulo, string $detalhes = '', bool $automatico = false, ?string $chave = null, ?int $movimentoId = null): void {
  $stmt=$conn->prepare('INSERT IGNORE INTO producao_eventos (execucao_id,movimento_id,tipo,titulo,detalhes,ocorrido_em,automatico,chave_idempotencia) VALUES (?,?,?,?,?,NOW(),?,?)');
  $auto=$automatico?1:0; $stmt->bind_param('iisssis',$execucaoId,$movimentoId,$tipo,$titulo,$detalhes,$auto,$chave); $stmt->execute();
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
