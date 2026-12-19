<?php include $_SERVER['DOCUMENT_ROOT'].'/server/funcs/access.php'; access('fabricas','visualizar'); fabricaExigirAdmin(); ?>
<!doctype html>
<html lang="pt-BR">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Alerta imediato - Aloha System</title>
  <link rel="stylesheet" href="/libs/bootstrap/bootstrap.css">
  <style>
    body{background:#f4f6f8}.alerta-hero{background:linear-gradient(135deg,#fff4e5,#fff);border-left:6px solid #fd7e14}.destino-lista{max-height:360px;overflow:auto}
  </style>
  <link rel="stylesheet" href="/assets/css/design-system.css?v=20261219-1">
</head>
<body>
  <main class="container-fluid px-3 px-lg-4 py-4">
    <header class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
      <div><div class="small text-uppercase text-warning-emphasis fw-bold">Administração da produção</div><h1 class="h2 mb-1">Enviar alerta imediato</h1><p class="text-secondary mb-0">O alerta aparecerá na tela do gerente e pedirá confirmação de leitura.</p></div>
      <label class="d-flex align-items-center gap-2"><span class="small fw-semibold">Fábrica</span><select class="form-select" id="admin-fabrica" aria-label="Fábrica ativa"></select></label>
    </header>
    <div id="alerta-imediato-msg" class="alert d-none" role="status" aria-live="polite"></div>
    <div class="row g-4">
      <div class="col-12 col-xl-7">
        <section class="card shadow-sm alerta-hero h-100">
          <div class="card-body p-4">
            <h2 class="h4">Compor mensagem</h2>
            <p class="text-secondary">O envio é imediato para os turnos ativos selecionados. O gerente terá um prazo para confirmar que leu.</p>
            <form id="form-alerta-imediato" class="vstack gap-3">
              <div><label for="alerta-imediato-destino" class="form-label fw-semibold">Destino</label><select id="alerta-imediato-destino" class="form-select form-select-lg" required><option value="todos">Todos os turnos ativos</option></select></div>
              <div><label for="alerta-imediato-titulo" class="form-label fw-semibold">Título</label><input id="alerta-imediato-titulo" class="form-control form-control-lg" maxlength="120" required placeholder="Ex.: Atenção na linha 2"></div>
              <div><label for="alerta-imediato-mensagem" class="form-label fw-semibold">Mensagem</label><textarea id="alerta-imediato-mensagem" class="form-control" rows="4" maxlength="500" required placeholder="Escreva o que o gerente precisa saber agora."></textarea></div>
              <div class="row align-items-end g-3"><div class="col-12 col-sm-6"><label for="alerta-imediato-prazo" class="form-label fw-semibold">Prazo para confirmar leitura</label><div class="input-group"><input id="alerta-imediato-prazo" class="form-control" type="number" min="1" max="60" value="10" required><span class="input-group-text">minutos</span></div></div><div class="col-12 col-sm-6 d-grid"><button id="enviar-alerta-imediato" class="btn btn-warning btn-lg fw-semibold" type="submit"><i class="fas fa-bell me-2" aria-hidden="true"></i>Enviar agora</button></div></div>
              <div class="small text-secondary">Se não houver confirmação no prazo, o sistema registrará o alerta como não confirmado.</div>
            </form>
          </div>
        </section>
      </div>
      <div class="col-12 col-xl-5">
        <section class="card shadow-sm h-100"><div class="card-header bg-white"><h2 class="h5 mb-0">Turnos em andamento</h2><div class="small text-secondary">A lista atualiza automaticamente.</div></div><div class="card-body destino-lista" id="alerta-imediato-execucoes"><div class="text-secondary">Carregando turnos...</div></div></section>
      </div>
    </div>
  </main>
  <script src="/libs/bootstrap/bootstrap.js"></script><script src="/libs/jquery/jquery.js"></script><script src="/libs/font-aweresome/font-aweresome.js"></script>
  <script src="./assets/js/producao-alerta-imediato.js?v=20261202-1"></script>
</body>
</html>
