<?php

  include $_SERVER['DOCUMENT_ROOT'].'/server/funcs/access.php';
  access('estoque_operacao', 'visualizar');

?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Entrada de carrinho - Aloha System</title>
  <link rel="stylesheet" href="/libs/bootstrap/bootstrap.css">
  <link rel="stylesheet" href="/assets/css/design-system.css?v=20261219-3">
</head>
<body>
  <main class="container-fluid px-4 pb-5">
    <div class="py-4">
      <h1 class="h3 mb-1"><i class="fas fa-cart-plus me-2" aria-hidden="true"></i>Entrada de carrinho</h1>
      <p class="text-body-secondary mb-0">Registre cada carrinho colocado na câmara fria.</p>
    </div>

    <section class="card" aria-labelledby="titulo-entrada-carrinho">
      <div class="card-header"><h2 class="h5 mb-0" id="titulo-entrada-carrinho">Registrar carrinho</h2></div>
      <div class="card-body">
        <div id="mensagem-estoque" class="alert d-none" role="status" aria-live="polite"></div>
        <form id="form-movimento-estoque" data-operacao="entrada_carrinho">
          <div class="d-flex align-items-center gap-3 mb-4">
            <span class="fw-semibold text-nowrap" id="etapa-titulo">Etapa 1 de 3 · Escolha a marca</span>
            <div class="progress flex-grow-1" role="progressbar" aria-label="Progresso do lançamento" aria-valuemin="1" aria-valuemax="3" aria-valuenow="1">
              <div class="progress-bar" id="etapa-progresso" style="width: 33.33%"></div>
            </div>
          </div>

          <section class="etapa-movimento" data-etapa="1" aria-labelledby="etapa-marca-titulo">
            <h3 class="h4 mb-3" id="etapa-marca-titulo">Qual é a marca?</h3>
            <div class="row g-3" id="opcoes-marcas" aria-live="polite"><div class="col-12 text-body-secondary">Carregando marcas...</div></div>
            <div class="d-flex justify-content-end mt-4"><button class="btn btn-primary btn-lg px-4" id="proximo-etapa-marca" type="button" disabled>Próximo <i class="fas fa-arrow-right ms-1" aria-hidden="true"></i></button></div>
          </section>

          <section class="etapa-movimento d-none" data-etapa="2" aria-labelledby="etapa-produto-titulo">
            <div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2 mb-3">
              <div><div class="small text-body-secondary">Marca escolhida</div><div class="fw-semibold" id="marca-escolhida-produto"></div></div>
              <button class="btn btn-outline-secondary" type="button" data-voltar-etapa="1"><i class="fas fa-arrow-left me-1" aria-hidden="true"></i>Trocar marca</button>
            </div>
            <h3 class="h4 mb-3" id="etapa-produto-titulo">Qual produto está no carrinho?</h3>
            <div class="row g-3" id="opcoes-produtos" aria-live="polite"><div class="col-12 text-body-secondary">Escolha uma marca para carregar os produtos.</div></div>
            <div class="d-flex justify-content-between mt-4"><button class="btn btn-outline-secondary btn-lg px-4" type="button" data-voltar-etapa="1"><i class="fas fa-arrow-left me-1" aria-hidden="true"></i>Voltar</button><button class="btn btn-primary btn-lg px-4" id="proximo-etapa-produto" type="button" disabled>Próximo <i class="fas fa-arrow-right ms-1" aria-hidden="true"></i></button></div>
          </section>

          <section class="etapa-movimento d-none" data-etapa="3" aria-labelledby="etapa-quantidade-titulo">
            <div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2 mb-3">
              <div><div class="small text-body-secondary">Marca e produto</div><div class="fw-semibold" id="produto-escolhido-resumo"></div><div class="small text-body-secondary" id="saldo-produto"></div></div>
              <button class="btn btn-outline-secondary" type="button" data-voltar-etapa="2"><i class="fas fa-arrow-left me-1" aria-hidden="true"></i>Trocar produto</button>
            </div>
            <h3 class="h4 mb-3" id="etapa-quantidade-titulo">Quantos pacotes há neste carrinho?</h3>
            <div class="row g-3 align-items-end">
              <div class="col-12 col-md-6"><label class="form-label" for="quantidade-estoque">Pacotes neste carrinho</label><input class="form-control form-control-lg" id="quantidade-estoque" type="number" min="1" step="1" inputmode="numeric" required></div>
              <div class="col-12">
                <div class="form-label">Foto do carrinho <span class="text-danger">*</span></div>
                <div class="d-flex flex-wrap gap-2">
                  <button class="btn btn-outline-primary" id="abrir-camera-carrinho" type="button"><i class="fas fa-camera me-1" aria-hidden="true"></i>Abrir câmera</button>
                  <button class="btn btn-outline-secondary d-none" id="refazer-foto-carrinho" type="button">Tirar outra</button>
                </div>
                <div class="form-text">A foto deve ser tirada agora pela câmera. Não é possível enviar uma imagem da galeria.</div>
                <canvas id="captura-carrinho" class="d-none"></canvas>
                <img id="previa-foto-carrinho" class="img-fluid rounded mt-2 d-none" alt="Foto capturada do carrinho" style="max-height: 240px">
                <div id="erro-camera-carrinho" class="small text-danger mt-2" role="alert"></div>
              </div>
              <div class="col-12 col-md-6 d-grid d-md-flex justify-content-md-end"><button class="btn btn-success btn-lg px-4" id="salvar-movimento-estoque" type="submit"><i class="fas fa-check me-1" aria-hidden="true"></i>Registrar entrada</button></div>
            </div>
          </section>
        </form>
      </div>
    </section>

    <section class="card mt-4" id="historico-operacoes-estoque" aria-labelledby="titulo-historico-estoque">
      <div class="card-header"><h2 class="h5 mb-0" id="titulo-historico-estoque">Últimos carrinhos registrados</h2></div>
      <div class="card-body border-bottom">
        <div class="card border-primary bg-primary-subtle">
          <div class="card-body py-3 d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2">
            <div><div class="small text-body-secondary">Total lançado por você hoje</div><div class="h3 mb-0"><span id="total-pacotes-hoje">0</span> <span class="fs-6 fw-normal">pacotes</span></div><div class="small text-body-secondary mt-1" id="total-produtos-hoje"></div></div>
            <span class="badge text-bg-primary align-self-start align-self-sm-center">Hoje</span>
          </div>
        </div>
      </div>
      <div class="table-responsive">
        <table class="table table-striped align-middle mb-0">
          <caption class="visually-hidden">Entradas de carrinho lançadas por você hoje</caption>
          <thead><tr><th scope="col">Produto</th><th scope="col">Pacotes nesta entrada</th><th scope="col">Foto</th><th scope="col">Total do produto hoje</th><th scope="col">Lançado por</th><th scope="col">Horário</th></tr></thead>
          <tbody id="historico-estoque"><tr><td colspan="6" class="text-center text-body-secondary py-4">Carregando...</td></tr></tbody>
        </table>
      </div>
    </section>
  </main>
<div id="camera-carrinho-dialog" class="camera-capture d-none" role="dialog" aria-modal="true" aria-labelledby="camera-carrinho-title">
  <video id="camera-carrinho" autoplay playsinline muted aria-label="Prévia da câmera"></video>
  <div class="camera-capture-toolbar"><h2 id="camera-carrinho-title" class="h5 mb-0">Foto do carrinho</h2><button id="fechar-camera-carrinho" class="btn btn-outline-light" type="button">Cancelar</button></div>
  <div id="erro-camera-carrinho-fullscreen" class="camera-capture-error d-none" role="alert"></div>
  <button class="camera-capture-shutter" id="capturar-foto-carrinho" type="button" aria-label="Tirar foto"><i class="fas fa-camera" aria-hidden="true"></i><span class="visually-hidden">Tirar foto</span></button>
</div>
<style>
.camera-capture{position:fixed;inset:0;z-index:2200;display:grid;grid-template-rows:auto 1fr auto;gap:1rem;padding:max(1rem,env(safe-area-inset-top)) max(1rem,env(safe-area-inset-right)) max(1rem,env(safe-area-inset-bottom)) max(1rem,env(safe-area-inset-left));background:#101214;color:#fff}.camera-capture video{position:absolute;inset:0;width:100%;height:100%;object-fit:contain;background:#101214}.camera-capture-toolbar,.camera-capture-error,.camera-capture-shutter{position:relative;z-index:1}.camera-capture-toolbar{display:flex;align-items:center;justify-content:space-between;gap:1rem}.camera-capture-toolbar h2{color:#fff}.camera-capture-error{align-self:center;justify-self:center;max-width:32rem;padding:1rem;border-radius:.5rem;background:#842029;color:#fff}.camera-capture-shutter{align-self:end;justify-self:center;width:4.5rem;height:4.5rem;border:4px solid #fff;border-radius:50%;background:#fff;color:#212529;box-shadow:0 0 0 3px #0008;font-size:1.5rem}
</style>
<script src="/libs/bootstrap/bootstrap.js"></script>
  <script src="/libs/jquery/jquery.js"></script>
  <script src="/libs/font-aweresome/font-aweresome.js"></script>
  <script src="./assets/js/movimento.js?v=20261228-2"></script>
</body>
</html>
