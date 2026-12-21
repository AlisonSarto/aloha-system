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
    .eventos-timeline { position: relative; padding-left: 2rem; }
    .eventos-timeline::before { content: ''; position: absolute; left: .65rem; top: .5rem; bottom: .5rem; width: 2px; background: #dee2e6; }
    .event-line { position: relative; margin-bottom: 1rem; overflow-wrap: anywhere; }
    .event-line::before { content: ''; position: absolute; left: -1.72rem; top: .35rem; width: 12px; height: 12px; border-radius: 50%; background: var(--ponto, #0d6efd); border: 2px solid #fff; box-shadow: 0 0 0 1px var(--ponto, #0d6efd); }
    .event-type-dot { display: inline-block; width: .65rem; height: .65rem; border-radius: 50%; background: var(--ponto); margin-right: .4rem; vertical-align: .05rem; }
    .photo-preview { max-width: 100%; max-height: min(75vh, 900px); object-fit: contain; }
    @media (max-width: 575.98px) { .eventos-timeline { padding-left: 1.65rem; } .event-line::before { left: -1.38rem; } }
  </style>
  <link rel="stylesheet" href="/assets/css/design-system.css?v=20261219-3">
</head>
<body>
<main class="container-fluid px-3 px-lg-4 py-4">
<?php if ($execucaoId): ?>
  <a class="btn btn-link px-0 mb-3" href="/app/?producao-analise" target="_top"><i class="fas fa-arrow-left me-2" aria-hidden="true"></i>Voltar para execuções</a>
  <div id="detalhe-titulo" class="mb-4"><h1 class="h2 mb-1">Execução de turno</h1><p class="text-secondary mb-0">Carregando os dados da execução...</p></div>
  <div id="analise-erro" class="alert alert-danger d-none" role="alert"></div>
  <div id="analise-detalhe" class="d-none">
    <section class="card mb-4"><div class="card-body"><div class="d-flex flex-wrap justify-content-between gap-3"><div><h2 class="h4 mb-1" id="turno-nome"></h2><div class="text-secondary" id="turno-gerente"></div></div><span class="badge fs-6 align-self-start" id="turno-status"></span></div><div class="small text-secondary mt-3" id="turno-horarios"></div><div class="mt-3"><strong>Equipe</strong><div id="turno-equipe" class="text-secondary"></div></div></div></section>
    <section class="card mb-4" id="admin-edicao"><div class="card-header"><h2 class="h5 mb-0">Editar execução</h2></div><div class="card-body"><form id="form-horarios" class="row g-2 align-items-end"><div class="col-12"><strong>Horários</strong></div><div class="col-12 col-md-4"><label class="form-label" for="edit-inicio">Shift start</label><input class="form-control" id="edit-inicio" type="datetime-local" required></div><div class="col-6 col-md-3"><label class="form-label" for="edit-almoco-inicio">Lunch start</label><input class="form-control" id="edit-almoco-inicio" type="datetime-local"></div><div class="col-6 col-md-3"><label class="form-label" for="edit-almoco-fim">Lunch end</label><input class="form-control" id="edit-almoco-fim" type="datetime-local"></div><div class="col-12 col-md-2 d-grid"><button class="btn btn-primary">Save times</button></div></form><hr><form id="form-equipe"><label class="form-label fw-semibold" for="edit-equipe">Shift workers</label><select class="form-select" id="edit-equipe" multiple size="5"></select><div class="form-text">Use Ctrl or Command to select multiple workers.</div><button class="btn btn-outline-primary mt-2">Save workers</button></form><div id="admin-edicao-msg" class="small mt-2" role="status"></div></div></section>
    <div class="row g-3 mb-4">
      <div class="col-12 col-md-6 col-xl-3"><article class="card metric-card h-100"><div class="card-body"><div class="small text-secondary">Pacotes totais</div><div class="display-6 fw-semibold" id="total-pacotes">0</div></div></article></div>
      <div class="col-12 col-md-6 col-xl-3"><article class="card metric-card h-100"><div class="card-body"><div class="small text-secondary">Meta por hora</div><div class="h3 mb-0" id="meta-hora">—</div></div></article></div>
      <div class="col-12 col-md-6 col-xl-3"><article class="card metric-card h-100"><div class="card-body"><div class="small text-secondary">Ritmo médio por hora</div><div class="h3 mb-0" id="ritmo-hora">0</div></div></article></div>
      <div class="col-12 col-md-6 col-xl-3"><article class="card metric-card h-100"><div class="card-body"><div class="small text-secondary">Insumos usados</div><div id="total-insumos" class="mt-1"></div></div></article></div>
    </div>
    <section class="card mb-4"><div class="card-header"><h2 class="h5 mb-0">Confirmações de presença</h2></div><div class="card-body" id="lista-presencas"></div></section>
    <section class="card mb-4"><div class="card-header"><h2 class="h5 mb-0">Pacotes por produto</h2></div><div class="card-body" id="lista-produtos"></div></section>
    <section class="card mb-4"><div class="card-header"><h2 class="h5 mb-0">Cart entries</h2></div><div class="card-body"><div id="lista-carrinhos"></div><form id="form-carrinho-manual" class="row g-2 align-items-end mt-2"><div class="col-12 col-md-6"><label class="form-label" for="manual-produto">Product from this shift</label><select class="form-select" id="manual-produto" required></select></div><div class="col-6 col-md-3"><label class="form-label" for="manual-quantidade">Packages</label><input class="form-control" id="manual-quantidade" type="number" min="1" step="1" required></div><div class="col-6 col-md-3 d-grid"><button class="btn btn-outline-primary">Add manual cart (no photo)</button></div></form><div id="carrinho-msg" class="small mt-2" role="status"></div></div></section>
    <section class="card"><div class="card-header"><div class="d-flex flex-wrap align-items-center justify-content-between gap-3"><h2 class="h5 mb-0">Shift events</h2><div><button class="btn btn-sm btn-outline-primary" id="novo-evento" type="button">Add event</button> <button class="btn btn-sm btn-outline-secondary" id="limpar-filtro-eventos" type="button">Clear filters</button></div></div><div id="filtro-tipos-eventos" class="d-flex flex-wrap gap-2 mt-3" aria-label="Filter events by type"></div></div><div class="card-body"><div class="eventos-timeline" id="lista-eventos" aria-live="polite"></div></div></section>
  </div>
<?php else: ?>
  <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4"><div><h1 class="h2 mb-1">Análise de produção</h1><p class="text-secondary mb-0"><span id="fabrica-nome"></span> · Execuções de turno do dia selecionado.</p></div><form id="filtro-data" class="d-flex gap-2 align-items-end"><div><label class="form-label" for="data-execucao">Data</label><input class="form-control" type="date" id="data-execucao" value="<?= htmlspecialchars($dataHoje, ENT_QUOTES, 'UTF-8') ?>" required></div><button class="btn btn-primary" type="submit">Consultar</button></form></div>
  <div id="analise-erro" class="alert alert-danger d-none" role="alert"></div>
  <section class="card"><div class="table-responsive"><table class="table table-hover align-middle mb-0"><thead><tr><th>Turno</th><th>Gerente</th><th>Início</th><th>Fim</th><th>Pacotes</th><th>Estado</th><th><span class="visually-hidden">Detalhe</span></th></tr></thead><tbody id="lista-execucoes"><tr><td colspan="7" class="text-center text-secondary py-4">Carregando execuções...</td></tr></tbody></table></div></section>
<?php endif; ?>
</main>
<div class="modal fade" id="foto-modal" tabindex="-1" aria-labelledby="foto-modal-titulo" aria-hidden="true"><div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content"><div class="modal-header"><h2 class="modal-title fs-5" id="foto-modal-titulo">Foto do evento</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button></div><div class="modal-body text-center"><img class="photo-preview" id="foto-modal-imagem" alt="Foto da execução"></div></div></div></div>
<script src="/libs/bootstrap/bootstrap.js"></script>
<script src="/libs/jquery/jquery.js"></script>
<script src="/libs/font-aweresome/font-aweresome.js"></script>
<script src="./assets/js/producao-analise.js?v=20261219-2"></script>
</body>
</html>
