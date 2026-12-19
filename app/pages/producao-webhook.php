<?php include $_SERVER['DOCUMENT_ROOT'].'/server/funcs/access.php'; access('fabricas', 'visualizar'); fabricaExigirAdmin(); ?>
<!doctype html>
<html lang="pt-BR">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Notificações via webhook - Aloha System</title>
  <link rel="stylesheet" href="/libs/bootstrap/bootstrap.css">
  <link rel="stylesheet" href="/assets/css/design-system.css?v=20261219-3">
</head>
<body>
  <main class="container-fluid px-3 px-lg-4 py-4">
    <header class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
      <div>
        <div class="small text-uppercase text-primary fw-bold">Administração da produção</div>
        <h1 class="h2 mb-1">Notificações via webhook</h1>
        <p class="text-secondary mb-0">Configure onde receber o resumo ao encerrar cada turno.</p>
      </div>
      <label class="d-flex align-items-center gap-2"><span class="small fw-semibold">Fábrica</span><select class="form-select w-auto" id="webhook-fabrica" aria-label="Fábrica ativa"></select></label>
    </header>

    <div id="webhook-msg" class="alert d-none" role="status" aria-live="polite"></div>
    <section class="card shadow-sm" style="max-width: 900px">
      <div class="card-header bg-white"><h2 class="h5 mb-0">Destino das notificações</h2></div>
      <div class="card-body p-4">
        <p class="text-secondary">O resumo do turno e o sinal de teste serão enviados para a URL configurada na fábrica selecionada.</p>
        <form id="webhook-form">
          <label for="webhook-url" class="form-label fw-semibold">URL do webhook</label>
          <input id="webhook-url" name="url" class="form-control" type="url" maxlength="2048" autocomplete="url" placeholder="https://exemplo.com/webhook" required>
          <div class="form-text mb-4">Use uma URL HTTP ou HTTPS que aceite um POST JSON com a chave <code>mensagem</code>.</div>
          <div class="d-flex flex-wrap gap-2">
            <button id="webhook-salvar" class="btn btn-primary" type="submit">Salvar URL</button>
            <button id="webhook-testar" class="btn btn-outline-primary" type="button"><i class="fas fa-paper-plane me-2" aria-hidden="true"></i>Enviar sinal de teste</button>
          </div>
        </form>
        <p class="small text-secondary mt-4 mb-0">O teste usa a URL digitada, mesmo que ainda não tenha sido salva; ele não encerra um turno.</p>
      </div>
    </section>
  </main>
  <script src="/libs/bootstrap/bootstrap.js"></script>
  <script src="/libs/jquery/jquery.js"></script>
  <script src="/libs/font-aweresome/font-aweresome.js"></script>
  <script src="./assets/js/producao-webhook.js?v=20261210-1"></script>
</body>
</html>
