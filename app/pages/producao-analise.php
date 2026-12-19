<?php
include $_SERVER['DOCUMENT_ROOT'].'/server/funcs/access.php';
access('estoque_relatorio', 'visualizar');
$timezone = new DateTimeZone('Etc/GMT+3');
$dataHoje = (new DateTimeImmutable('today', $timezone))->format('Y-m-d');
$execucaoId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Análise de produção - Aloha System</title>
  <link rel="stylesheet" href="/libs/bootstrap/bootstrap.css">
  <style>
    .metric-card { border-top: 3px solid var(--bs-primary); }
    .event-line { border-left: 2px solid var(--bs-border-color); margin-left: .55rem; padding: 0 0 1.5rem 1.25rem; position: relative; }
    .event-line::before { content: ''; position: absolute; left: -.42rem; top: .25rem; width: .7rem; height: .7rem; border-radius: 50%; background: var(--bs-primary); }
    .event-line:last-child { border-left-color: transparent; padding-bottom: 0; }
  </style>
  <link rel="stylesheet" href="/assets/css/design-system.css?v=20261219-1">
</head>
<body>
<main class="container-fluid px-3 px-lg-4 py-4">
<?php if ($execucaoId): ?>
  <a class="btn btn-link px-0 mb-3" href="/app/?producao-analise" target="_top"><i class="fas fa-arrow-left me-2" aria-hidden="true"></i>Voltar para execuções</a>
  <div id="detalhe-titulo" class="mb-4"><h1 class="h2 mb-1">Execução de turno</h1><p class="text-secondary mb-0">Carregando os dados da execução...</p></div>
  <div id="analise-erro" class="alert alert-danger d-none" role="alert"></div>
  <div id="analise-detalhe" class="d-none">
    <section class="card mb-4"><div class="card-body"><div class="d-flex flex-wrap justify-content-between gap-3"><div><h2 class="h4 mb-1" id="turno-nome"></h2><div class="text-secondary" id="turno-gerente"></div></div><span class="badge fs-6 align-self-start" id="turno-status"></span></div><div class="small text-secondary mt-3" id="turno-horarios"></div><div class="mt-3"><strong>Equipe</strong><div id="turno-equipe" class="text-secondary"></div></div></div></section>
    <div class="row g-3 mb-4">
      <div class="col-12 col-md-6 col-xl-3"><article class="card metric-card h-100"><div class="card-body"><div class="small text-secondary">Pacotes totais</div><div class="display-6 fw-semibold" id="total-pacotes">0</div></div></article></div>
      <div class="col-12 col-md-6 col-xl-3"><article class="card metric-card h-100"><div class="card-body"><div class="small text-secondary">Meta por hora</div><div class="h3 mb-0" id="meta-hora">—</div></div></article></div>
      <div class="col-12 col-md-6 col-xl-3"><article class="card metric-card h-100"><div class="card-body"><div class="small text-secondary">Ritmo médio por hora</div><div class="h3 mb-0" id="ritmo-hora">0</div></div></article></div>
      <div class="col-12 col-md-6 col-xl-3"><article class="card metric-card h-100"><div class="card-body"><div class="small text-secondary">Insumos usados</div><div id="total-insumos" class="mt-1"></div></div></article></div>
    </div>
    <section class="card mb-4"><div class="card-header"><h2 class="h5 mb-0">Confirmações de presença</h2></div><div class="card-body" id="lista-presencas"></div></section>
    <section class="card mb-4"><div class="card-header"><h2 class="h5 mb-0">Pacotes por produto</h2></div><div class="card-body" id="lista-produtos"></div></section>
    <section class="card"><div class="card-header"><h2 class="h5 mb-0">Eventos da execução</h2></div><div class="card-body" id="lista-eventos"></div></section>
  </div>
<?php else: ?>
  <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4"><div><h1 class="h2 mb-1">Análise de produção</h1><p class="text-secondary mb-0"><span id="fabrica-nome"></span> · Execuções de turno do dia selecionado.</p></div><form id="filtro-data" class="d-flex gap-2 align-items-end"><div><label class="form-label" for="data-execucao">Data</label><input class="form-control" type="date" id="data-execucao" value="<?= htmlspecialchars($dataHoje, ENT_QUOTES, 'UTF-8') ?>" required></div><button class="btn btn-primary" type="submit">Consultar</button></form></div>
  <div id="analise-erro" class="alert alert-danger d-none" role="alert"></div>
  <section class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead><tr><th>Turno</th><th>Gerente</th><th>Início</th><th>Fim</th><th>Pacotes</th><th>Estado</th><th><span class="visually-hidden">Detalhe</span></th></tr></thead><tbody id="lista-execucoes"><tr><td colspan="7" class="text-center text-secondary py-4">Carregando execuções...</td></tr></tbody></table></div></section>
<?php endif; ?>
</main>
<script src="/libs/jquery/jquery.js"></script>
<script src="/libs/font-aweresome/font-aweresome.js"></script>
<script src="./assets/js/producao-analise.js?v=20261214-1"></script>
</body>
</html>
