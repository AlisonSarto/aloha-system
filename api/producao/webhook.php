<?php
include $_SERVER['DOCUMENT_ROOT'].'/server/funcs/access.php';
accessApi('fabricas', 'visualizar');
fabricaExigirAdmin();
include_once $_SERVER['DOCUMENT_ROOT'].'/server/funcs/producao.php';

$fabricaId = (int) ($_SESSION['fabrica_id'] ?? 0);
if ($fabricaId < 1) send(['status' => 400, 'message' => 'Selecione uma fábrica.']);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
  $stmt = $conn->prepare('SELECT webhook_producao_url FROM fabricas WHERE id=?');
  $stmt->bind_param('i', $fabricaId);
  $stmt->execute();
  $fabrica = $stmt->get_result()->fetch_assoc();
  if (!$fabrica) send(['status' => 404, 'message' => 'Fábrica não encontrada.']);
  send(['status' => 200, 'url' => $fabrica['webhook_producao_url']]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') send(['status' => 405, 'message' => 'Método não aceitado.']);
$tipo = $_POST['tipo'] ?? '';
if (!is_string($_POST['url'] ?? null)) send(['status' => 400, 'message' => 'Informe uma URL de webhook válida.']);
$url = trim($_POST['url']);
if (!producaoWebhookUrlValida($url)) send(['status' => 400, 'message' => 'Informe uma URL HTTP ou HTTPS válida, com até 2048 caracteres.']);

if ($tipo === 'salvar') {
  $stmt = $conn->prepare('UPDATE fabricas SET webhook_producao_url=? WHERE id=?');
  $stmt->bind_param('si', $url, $fabricaId);
  if (!$stmt->execute()) send(['status' => 500, 'message' => 'Não foi possível salvar a URL do webhook.']);
  send(['status' => 200, 'message' => 'URL do webhook salva.']);
}

if ($tipo === 'testar') {
  $resultado = producaoEnviarWebhook($url, '✅ Teste de conexão do webhook do Aloha System.');
  if (!$resultado['ok']) {
    error_log('[producao-webhook-teste] fabrica='.$fabricaId.' http='.$resultado['status'].' erro='.($resultado['erro'] ?: 'resposta HTTP inválida'));
    send(['status' => 502, 'message' => 'Não foi possível confirmar a conexão com esse webhook. Verifique a URL e tente novamente.']);
  }
  send(['status' => 200, 'message' => 'Sinal de teste enviado com sucesso.']);
}

send(['status' => 400, 'message' => 'Ação de webhook inválida.']);
?>
