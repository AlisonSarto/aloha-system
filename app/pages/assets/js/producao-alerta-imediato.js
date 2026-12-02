var execucoesAlertaImediato = [];

$(function() {
  $('#admin-fabrica').on('change', function() {
    $.post('/api/fabricas/context', { fabrica_id: this.value }).done(carregarExecucoesAlerta);
  });
  $('#form-alerta-imediato').on('submit', enviarAlertaImediato);
  $.getJSON('/api/fabricas/context').done(function(data) {
    var fabricas = data.fabricas || [];
    $('#admin-fabrica').html(fabricas.map(function(fabrica) {
      return `<option value="${Number(fabrica.id)}">${escaparAlertaAdmin(fabrica.nome)}</option>`;
    }).join('')).val(data.fabrica_id);
    carregarExecucoesAlerta();
  }).fail(function(xhr) {
    mensagemAlertaAdmin(xhr.responseJSON?.message || 'Não foi possível carregar a fábrica ativa.', false);
  });
  setInterval(carregarExecucoesAlerta, 30000);
});

function escaparAlertaAdmin(valor) {
  return $('<span>').text(valor == null ? '' : String(valor)).html();
}

function mensagemAlertaAdmin(texto, sucesso) {
  $('#alerta-imediato-msg').removeClass('d-none alert-success alert-danger alert-warning')
    .addClass(sucesso ? 'alert-success' : 'alert-danger').text(texto);
}

function carregarExecucoesAlerta() {
  $.getJSON('/api/producao/admin.php').done(function(data) {
    execucoesAlertaImediato = data.execucoes_ativas || [];
    var select = $('#alerta-imediato-destino');
    var destinoAtual = select.val() || 'todos';
    var options = '<option value="todos">Todos os turnos ativos</option>';
    execucoesAlertaImediato.forEach(function(execucao) {
      var status = execucao.status === 'pausa' ? 'em pausa' : 'em produção';
      options += `<option value="${Number(execucao.id)}">${escaparAlertaAdmin(execucao.turno_nome)} · ${escaparAlertaAdmin(execucao.gerente_nome)} · ${status}</option>`;
    });
    select.html(options);
    if (destinoAtual !== 'todos' && execucoesAlertaImediato.some(function(item) { return Number(item.id) === Number(destinoAtual); })) select.val(destinoAtual);
    desenharExecucoesAlerta();
    $('#enviar-alerta-imediato').prop('disabled', !execucoesAlertaImediato.length);
  }).fail(function(xhr) {
    $('#alerta-imediato-execucoes').html(`<div class="text-danger">${escaparAlertaAdmin(xhr.responseJSON?.message || 'Não foi possível carregar os turnos ativos.')}</div>`);
    $('#enviar-alerta-imediato').prop('disabled', true);
  });
}

function desenharExecucoesAlerta() {
  if (!execucoesAlertaImediato.length) {
    $('#alerta-imediato-execucoes').html('<div class="alert alert-secondary mb-0">Não há turnos ativos para receber alertas agora.</div>');
    return;
  }
  var html = execucoesAlertaImediato.map(function(execucao) {
    var inicio = String(execucao.inicio || '').slice(11, 16);
    var pausado = execucao.status === 'pausa';
    return `<article class="border rounded p-3 mb-2"><div class="d-flex justify-content-between align-items-start gap-2"><div><strong>${escaparAlertaAdmin(execucao.turno_nome)}</strong><div>${escaparAlertaAdmin(execucao.gerente_nome)}</div><div class="small text-secondary">Desde ${escaparAlertaAdmin(inicio)} · ${Number(execucao.presentes)} pessoas presentes</div></div><span class="badge ${pausado ? 'text-bg-warning' : 'text-bg-success'}">${pausado ? 'Em pausa' : 'Em produção'}</span></div></article>`;
  }).join('');
  $('#alerta-imediato-execucoes').html(html);
}

function enviarAlertaImediato(event) {
  event.preventDefault();
  if (!execucoesAlertaImediato.length) {
    mensagemAlertaAdmin('Não há turnos ativos para receber o alerta.', false);
    return;
  }
  var destino = $('#alerta-imediato-destino').val();
  var nomeDestino = destino === 'todos' ? 'todos os turnos ativos' : ($('#alerta-imediato-destino option:selected').text());
  if (!window.confirm(`Enviar este alerta agora para ${nomeDestino}?`)) return;
  var botao = $('#enviar-alerta-imediato').prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Enviando…');
  $.post('/api/producao/admin.php', {
    tipo: 'alerta_imediato',
    execucao_id: destino,
    titulo: $('#alerta-imediato-titulo').val().trim(),
    mensagem: $('#alerta-imediato-mensagem').val().trim(),
    minutos_resposta: $('#alerta-imediato-prazo').val()
  }).done(function(result) {
    mensagemAlertaAdmin(result.message || 'Alerta enviado.', true);
    $('#alerta-imediato-titulo, #alerta-imediato-mensagem').val('');
    carregarExecucoesAlerta();
  }).fail(function(xhr) {
    mensagemAlertaAdmin(xhr.responseJSON?.message || 'Não foi possível enviar o alerta.', false);
  }).always(function() {
    botao.prop('disabled', !execucoesAlertaImediato.length).html('<i class="fas fa-bell me-2" aria-hidden="true"></i>Enviar agora');
  });
}
