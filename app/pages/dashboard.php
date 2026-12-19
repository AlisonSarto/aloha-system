<?php include $_SERVER['DOCUMENT_ROOT'].'/server/funcs/access.php'; access('fabricas','visualizar'); fabricaExigirAdmin(); ?>
<!doctype html>
<html lang="pt-BR">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Visão geral - Aloha System</title>
  <link rel="stylesheet" href="/libs/bootstrap/bootstrap.css">
  <link rel="stylesheet" href="/assets/css/design-system.css?v=20261219-4">
  <link rel="stylesheet" href="/app/pages/assets/css/dashboard.css?v=20261219-2">
</head>
<body>
<main class="container-fluid dashboard-page px-3 px-lg-4 py-4">
  <header class="dashboard-heading">
    <div>
      <p class="dashboard-eyebrow mb-1">PAINEL ADMINISTRATIVO</p>
      <h1 class="h2 mb-1">Visão geral</h1>
      <p class="text-secondary mb-0">Acompanhe os objetivos compartilhados e a operação do turno.</p>
    </div>
    <label class="dashboard-factory-label">Fábrica ativa
      <select class="form-select" id="dashboard-factory" aria-label="Fábrica ativa"></select>
    </label>
  </header>

  <div id="dashboard-message" class="alert d-none" role="status"></div>

  <section class="dashboard-section" aria-labelledby="goals-title">
    <div class="dashboard-section-heading">
      <div>
        <p class="dashboard-eyebrow mb-1">FOCO DA PRODUÇÃO</p>
        <h2 class="h4 mb-0" id="goals-title">Objetivos compartilhados</h2>
      </div>
      <span class="dashboard-count" id="goal-count">—</span>
    </div>
    <div id="dashboard-goals" class="dashboard-goals" aria-live="polite">
      <div class="dashboard-loading">Carregando objetivos…</div>
    </div>
    <div class="dashboard-goal-action">
      <a class="btn btn-outline-success" href="/app/?producao-objetivos" target="_top">
        <i class="fas fa-plus me-2" aria-hidden="true"></i>Adicionar objetivo
      </a>
    </div>
  </section>

  <section class="dashboard-section" aria-labelledby="shift-title">
    <div class="dashboard-section-heading">
      <div>
        <p class="dashboard-eyebrow mb-1">AGORA</p>
        <h2 class="h4 mb-0" id="shift-title">Desempenho do turno</h2>
      </div>
      <a class="dashboard-live dashboard-live-link d-none" id="shift-live" href="#" target="_top"><span aria-hidden="true"></span><span id="shift-live-label">Turno em andamento</span><span class="visually-hidden"> — abrir detalhe da execução</span></a>
    </div>
    <div id="dashboard-shift" aria-live="polite">
      <div class="dashboard-loading">Carregando resumo do turno…</div>
    </div>
  </section>
</main>
<script src="/libs/jquery/jquery.js"></script>
<script src="/libs/font-aweresome/font-aweresome.js"></script>
<script src="/app/pages/assets/js/dashboard.js?v=20261219-2"></script>
</body>
</html>
