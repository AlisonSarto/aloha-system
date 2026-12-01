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
?>
