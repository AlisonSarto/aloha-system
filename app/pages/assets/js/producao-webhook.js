$(function() {
  $('#webhook-fabrica').on('change', function() {
    alterarFabricaWebhook(this.value);
  });
  $('#webhook-form').on('submit', salvarWebhook);
  $('#webhook-testar').on('click', testarWebhook);
  carregarFabricasWebhook();
});

function mensagemWebhook(texto, sucesso) {
  $('#webhook-msg').removeClass('d-none alert-success alert-danger alert-info')
    .addClass(sucesso ? 'alert-success' : 'alert-danger').text(texto);
}

function carregarFabricasWebhook() {
  $.getJSON('/api/fabricas/context').done(function(data) {
    var fabricas = data.fabricas || [];
    $('#webhook-fabrica').html(fabricas.map(function(fabrica) {
      return `<option value="${Number(fabrica.id)}">${$('<span>').text(fabrica.nome).html()}</option>`;
    }).join('')).val(data.fabrica_id);
    carregarUrlWebhook();
  }).fail(function(xhr) {
    mensagemWebhook(xhr.responseJSON?.message || 'Não foi possível carregar as fábricas.', false);
  });
}

function alterarFabricaWebhook(fabricaId) {
  $('#webhook-form button').prop('disabled', true);
  $.post('/api/fabricas/context', { fabrica_id: fabricaId }).done(carregarUrlWebhook).fail(function(xhr) {
    mensagemWebhook(xhr.responseJSON?.message || 'Não foi possível selecionar a fábrica.', false);
    $('#webhook-form button').prop('disabled', false);
  });
}

function carregarUrlWebhook() {
  $.getJSON('/api/producao/webhook.php').done(function(data) {
    $('#webhook-url').val(data.url || '');
    $('#webhook-msg').addClass('d-none').text('');
  }).fail(function(xhr) {
    mensagemWebhook(xhr.responseJSON?.message || 'Não foi possível carregar a configuração do webhook.', false);
  }).always(function() {
    $('#webhook-form button').prop('disabled', false);
  });
}

function urlWebhookValida() {
  var input = $('#webhook-url')[0];
  input.value = input.value.trim();
  if (!input.checkValidity()) {
    input.reportValidity();
    return false;
  }
  return true;
}

function salvarWebhook(event) {
  event.preventDefault();
  if (!urlWebhookValida()) return;
  $('#webhook-form button').prop('disabled', true);
  $.post('/api/producao/webhook.php', { tipo: 'salvar', url: $('#webhook-url').val() }).done(function(data) {
    mensagemWebhook(data.message || 'URL do webhook salva.', true);
  }).fail(function(xhr) {
    mensagemWebhook(xhr.responseJSON?.message || 'Não foi possível salvar a URL.', false);
  }).always(function() {
    $('#webhook-form button').prop('disabled', false);
  });
}

function testarWebhook() {
  if (!urlWebhookValida()) return;
  var botao = $('#webhook-testar').prop('disabled', true)
    .html('<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Enviando sinal…');
  $('#webhook-salvar').prop('disabled', true);
  $.post('/api/producao/webhook.php', { tipo: 'testar', url: $('#webhook-url').val() }).done(function(data) {
    mensagemWebhook(data.message || 'Sinal de teste enviado com sucesso.', true);
  }).fail(function(xhr) {
    mensagemWebhook(xhr.responseJSON?.message || 'Não foi possível testar o webhook.', false);
  }).always(function() {
    botao.prop('disabled', false).html('<i class="fas fa-paper-plane me-2" aria-hidden="true"></i>Enviar sinal de teste');
    $('#webhook-salvar').prop('disabled', false);
  });
}
