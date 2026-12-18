var adminProducao = null;

$(function() {
  $.getJSON('/api/fabricas/context').done(function(data) {
    var fabricas = data.fabricas || [];
    $('#admin-fabrica').html(fabricas.map(function(f) {
      return `<option value="${f.id}">${escAdmin(f.nome)}</option>`;
    }).join('')).val(data.fabrica_id);
    $('#admin-fabrica').on('change', function() {
      $.post('/api/fabricas/context', { fabrica_id: this.value }).done(function(){carregarAdmin();carregarObjetivosAdmin();});
    });
    carregarAdmin();
    carregarObjetivosAdmin();
  });
  $('#form-objetivo').on('submit', function(event) { event.preventDefault(); salvarObjetivoAdmin(); });
  $('#objetivo-marca').on('change', carregarProdutosObjetivo);
  $('#lista-objetivos-admin').on('click', '.editar-objetivo', function() { editarObjetivoAdmin(Number($(this).data('id'))); });
  $('#lista-objetivos-admin').on('click', '.cancelar-objetivo', function() { acaoObjetivoAdmin('cancelar', Number($(this).data('id'))); });
  $('#lista-objetivos-admin').on('click', '.encerrar-objetivo', function() { acaoObjetivoAdmin('encerrar', Number($(this).data('id'))); });
  $('#lista-objetivos-admin').on('click', '.ajustar-objetivo', function() { ajustarObjetivoAdmin(Number($(this).data('id'))); });
  $('#form-pessoa').on('submit', function(event) {
    event.preventDefault();
    salvarAdmin({ tipo: 'pessoa', nome: $('#pessoa-nome').val() });
  });
  $('#lista-pessoas').on('click', '.toggle-pessoa', function() {
    salvarAdmin({ tipo: 'pessoa', id: $(this).data('id'), nome: $(this).data('nome'), ativo: $(this).data('ativo') });
  });
  $('#lista-pessoas').on('click', '.editar-pessoa', function() {
    var id = Number($(this).data('id'));
    var person = (adminProducao.pessoas || []).find(function(item) { return Number(item.id) === id; });
    if (!person) return;
    $('#lista-pessoas .pessoa-nome').each(function() { $(this).replaceWith(`<span class="pessoa-nome">${escAdmin($(this).text())}</span>`); });
    var row = $(this).closest('[data-pessoa-row]');
    row.find('.pessoa-nome').replaceWith(`<input class="form-control form-control-sm pessoa-nome-edit" aria-label="Nome da pessoa" maxlength="120" value="${escAdmin(person.nome)}">`);
    row.find('.editar-pessoa').addClass('d-none');
    row.find('.salvar-pessoa,.cancelar-pessoa').removeClass('d-none');
    row.find('.pessoa-nome-edit').trigger('focus').trigger('select');
  });
  $('#lista-pessoas').on('click', '.cancelar-pessoa', function() { carregarAdmin(); });
  $('#lista-pessoas').on('click', '.salvar-pessoa', function() {
    var row = $(this).closest('[data-pessoa-row]');
    salvarAdmin({ tipo: 'pessoa', id: row.data('pessoa-row'), nome: row.find('.pessoa-nome-edit').val(), ativo: row.find('.toggle-pessoa').data('ativo') });
  });
  $('#lista-pessoas').on('click', '.excluir-pessoa', function() {
    var id = Number($(this).data('id'));
    var person = (adminProducao.pessoas || []).find(function(item) { return Number(item.id) === id; });
    if (person && confirm(`Excluir ${person.nome}? Esta ação não pode ser desfeita.`)) salvarAdmin({ tipo: 'excluir_pessoa', id: id });
  });
  $('#form-turno').on('submit', function(event) {
    event.preventDefault();
    salvarAdmin({
      tipo: 'turno', id: $('#turno-id').val(), nome: $('#turno-nome').val(), gerente_id: $('#turno-gerente').val(),
      inicio: $('#turno-inicio').val(), fim: $('#turno-fim').val(), almoco_inicio: $('#almoco-inicio').val(),
      almoco_fim: $('#almoco-fim').val(), tolerancia_minutos: $('#turno-tolerancia').val(), pessoas: $('.turno-person:checked').map(function() { return this.value; }).get()
    });
  });
  $('#turno-limpar').on('click', function() { $('#turno-id').val(''); });
  $('#lista-turnos').on('click', '.editar-turno', function() { editarTurno(Number($(this).data('id'))); });
  $('#lista-turnos').on('click', '.excluir-turno', function() {
    var id = Number($(this).data('id'));
    var shift = (adminProducao.turnos || []).find(function(item) { return Number(item.id) === id; });
    if (shift && confirm(`Excluir o turno ${shift.nome}? Esta ação não pode ser desfeita.`)) {
      salvarAdmin({ tipo: 'excluir_turno', id: id });
    }
  });
  $('#form-alerta-novo').on('submit', function(event) {
    event.preventDefault();
    salvarAdmin({ tipo: 'novo_alerta', titulo: $('#novo-alerta-titulo').val(), mensagem: $('#novo-alerta-msg').val(), horario: $('#novo-alerta-hora').val(), recorrencia: $('#novo-alerta-rec').val() });
  });
  $('#form-meta').on('submit', function(event) {
    event.preventDefault();
    salvarAdmin({ tipo: 'meta', colaboradores: $('#meta-colaboradores').val(), pacotes_por_hora: $('#meta-pacotes').val() });
  });
  $('#lista-metas').on('click', '.excluir-meta', function() {
    if (confirm('Remover esta meta?')) salvarAdmin({ tipo: 'excluir_meta', id: $(this).data('id') });
  });
  $('#lista-alertas').on('submit', '.form-alerta', function(event) {
    event.preventDefault();
    var data = {};
    $(this).serializeArray().forEach(function(item) { data[item.name] = item.value; });
    data.habilitado = $(this).find('[name=habilitado]').is(':checked') ? 1 : 0;
    salvarAdmin(data);
  });
});

function escAdmin(value) { return $('<span>').text(value == null ? '' : String(value)).html(); }
function mensagemAdmin(text, ok) {
  $('#admin-msg').removeClass('d-none alert-success alert-danger').addClass(ok ? 'alert-success' : 'alert-danger').text(text);
}
function carregarObjetivosAdmin() {
  $.getJSON('/api/fabricas/marcas/view.php', {fabrica_id: $('#admin-fabrica').val()}).done(function(d) {
    $('#objetivo-marca').html((d.marcas||[]).map(function(m){return `<option value="${m.id}">${escAdmin(m.nome)}</option>`;}).join(''));
    carregarProdutosObjetivo();
  });
  $.getJSON('/api/producao/objetivos.php').done(function(d) {
    adminObjetivos=d.objetivos||[];
    $('#lista-objetivos-admin').html((d.objetivos||[]).map(function(o){var state={ativo:'Ativo',concluido:'Concluído',incompleto:'Incompleto',cancelado:'Cancelado',substituido:'Substituído'}[o.status]||o.status;var progress=`${Number(o.produzido).toLocaleString('pt-BR')} pacotes${o.meta_pacotes===null?'':` / ${Number(o.meta_pacotes).toLocaleString('pt-BR')}`}`;var sources=`Carrinhos: ${Number(o.carrinhos).toLocaleString('pt-BR')} · Ajustes manuais: ${Number(o.ajustes_total)>0?'+':''}${Number(o.ajustes_total).toLocaleString('pt-BR')}`;var adjustments=(o.ajustes||[]).map(function(a){return `<div class="small text-secondary">Ajuste ${Number(a.quantidade)>0?'+':''}${Number(a.quantidade).toLocaleString('pt-BR')} · ${escAdmin(a.motivo)} · ${escAdmin(a.autor)} · ${escAdmin(a.criado_em)}</div>`;}).join('');return `<article class="border rounded p-3 mb-2"><div class="d-flex justify-content-between gap-2"><div><strong>${escAdmin(o.marca_nome)} · ${escAdmin(o.produto_nome)}</strong> <span class="badge text-bg-${o.status==='ativo'?'success':'secondary'}">${state}</span><div>${progress}</div><div class="small text-secondary">${sources}</div>${adjustments}</div>${o.status==='ativo'?`<div class="d-flex flex-wrap gap-1"><button class="btn btn-sm btn-outline-primary editar-objetivo" data-id="${o.id}">Editar</button><button class="btn btn-sm btn-outline-warning ajustar-objetivo" data-id="${o.id}">Ajustar</button>${o.meta_pacotes===null?`<button class="btn btn-sm btn-outline-secondary encerrar-objetivo" data-id="${o.id}">Encerrar como incompleto</button>`:''}<button class="btn btn-sm btn-outline-danger cancelar-objetivo" data-id="${o.id}">Cancelar</button></div>`:''}</div></article>`;}).join('')||'<span class="text-secondary">Nenhum objetivo cadastrado.</span>');});
}
function carregarProdutosObjetivo(callback) { var marca=$('#objetivo-marca').val(); if(!marca)return; $.getJSON('/api/fabricas/produtos.php',{marca_id:marca,categoria:'pacotes'}).done(function(d){$('#objetivo-produto').html((d.produtos||[]).map(function(p){return `<option value="${escAdmin(p.id)}">${escAdmin(p.nome)}</option>`;}).join(''));if(callback)callback();}); }
function salvarObjetivoAdmin() { var data={tipo:$('#objetivo-id').val()?'editar':'criar',id:$('#objetivo-id').val(),marca_id:$('#objetivo-marca').val(),produto_id:$('#objetivo-produto').val(),meta_pacotes:$('#objetivo-meta').val(),inicial:$('#objetivo-inicial').val()};$.post('/api/producao/objetivos.php',data).done(function(r){$('#objetivo-msg').text(r.message).removeClass('text-danger').addClass('text-success');$('#form-objetivo')[0].reset();$('#objetivo-id').val('');$('#objetivo-salvar').text('Criar objetivo');carregarObjetivosAdmin();}).fail(function(x){$('#objetivo-msg').text(x.responseJSON?.message||'Não foi possível salvar objetivo.').removeClass('text-success').addClass('text-danger');});}
function acaoObjetivoAdmin(tipo,id,extra) { $.post('/api/producao/objetivos.php',Object.assign({tipo:tipo,id:id},extra||{})).done(function(r){$('#objetivo-msg').text(r.message).removeClass('text-danger').addClass('text-success');carregarObjetivosAdmin();}).fail(function(x){$('#objetivo-msg').text(x.responseJSON?.message||'Não foi possível alterar objetivo.').removeClass('text-success').addClass('text-danger');});}
function editarObjetivoAdmin(id) { var o=(adminObjetivos||[]).find(function(x){return Number(x.id)===id;}); if(!o){$.getJSON('/api/producao/objetivos.php').done(function(d){adminObjetivos=d.objetivos||[];editarObjetivoAdmin(id);});return;}$('#objetivo-id').val(o.id);$('#objetivo-marca').val(o.marca_id);carregarProdutosObjetivo(function(){$('#objetivo-produto').val(o.produto_id);});$('#objetivo-meta').val(o.meta_pacotes||'');$('#objetivo-inicial').val('0');$('#objetivo-salvar').text('Salvar alterações');$('#form-objetivo')[0].scrollIntoView({behavior:'smooth'});}
function ajustarObjetivoAdmin(id) { var qtd=prompt('Quantidade do ajuste (positivo ou negativo):');if(qtd===null)return;var motivo=prompt('Motivo obrigatório do ajuste:');if(motivo)acaoObjetivoAdmin('ajuste',id,{quantidade:qtd,motivo:motivo});}
var adminObjetivos=[];
function carregarAdmin() {
  $.getJSON('/api/producao/admin.php').done(function(data) { adminProducao = data; desenharAdmin(); }).fail(function(xhr) {
    mensagemAdmin(xhr.responseJSON && xhr.responseJSON.message || 'Não foi possível carregar configurações.', false);
  });
}
function salvarAdmin(data) {
  $.post('/api/producao/admin.php', data).done(function(result) {
    mensagemAdmin(result.message, true);
    if (data.tipo === 'pessoa') $('#form-pessoa')[0].reset();
    if (data.tipo === 'turno') $('#form-turno')[0].reset();
    if (data.tipo === 'excluir_turno' && Number($('#turno-id').val()) === Number(data.id)) $('#form-turno')[0].reset();
    if (data.tipo === 'novo_alerta') $('#form-alerta-novo')[0].reset();
    if (data.tipo === 'meta') $('#form-meta')[0].reset();
    carregarAdmin();
    carregarObjetivosAdmin();
  }).fail(function(xhr) {
    mensagemAdmin(xhr.responseJSON && xhr.responseJSON.message || 'Não foi possível salvar.', false);
    if (data.tipo === 'excluir_pessoa' && xhr.status !== 409) carregarAdmin();
  });
}
function desenharAdmin() {
  $('#lista-metas').html((adminProducao.metas || []).map(function(meta) {
    return `<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 border-bottom py-2"><span><strong>${escAdmin(meta.colaboradores)} colaboradores</strong> · ${Number(meta.pacotes_por_hora).toLocaleString('pt-BR')} pacotes/hora</span><button type="button" class="btn btn-sm btn-outline-danger excluir-meta" data-id="${meta.id}">Remover</button></div>`;
  }).join('') || '<span class="text-secondary">Nenhuma meta cadastrada.</span>');
  var pessoas = adminProducao.pessoas || [];
  $('#lista-pessoas').html(pessoas.length ? pessoas.map(function(person) {
    return `<div class="d-flex align-items-center justify-content-between gap-2 border-bottom py-2" data-pessoa-row="${person.id}"><span class="d-flex align-items-center gap-2 flex-grow-1"><span class="pessoa-nome">${escAdmin(person.nome)}</span>${Number(person.ativo) ? '' : '<span class="badge text-bg-secondary">inativa</span>'}</span><div class="d-flex gap-1 flex-shrink-0"><button type="button" class="btn btn-sm btn-outline-primary editar-pessoa" data-id="${person.id}">Editar</button><button type="button" class="btn btn-sm btn-primary salvar-pessoa d-none">Salvar</button><button type="button" class="btn btn-sm btn-outline-secondary cancelar-pessoa d-none">Cancelar</button><button type="button" class="btn btn-sm btn-outline-secondary toggle-pessoa" data-id="${person.id}" data-nome="${escAdmin(person.nome)}" data-ativo="${Number(person.ativo) ? 0 : 1}">${Number(person.ativo) ? 'Desativar' : 'Ativar'}</button><button type="button" class="btn btn-sm btn-outline-danger excluir-pessoa" data-id="${person.id}">Excluir</button></div></div>`;
  }).join('') : '<span class="text-secondary">Nenhuma pessoa cadastrada.</span>');
  $('#turno-gerente').html((adminProducao.gerentes || []).map(function(manager) {
    return `<option value="${manager.id}">${escAdmin(manager.nome)}</option>`;
  }).join(''));
  $('#turno-pessoas').html(pessoas.filter(function(person) { return Number(person.ativo); }).map(function(person) {
    return `<label class="form-check form-check-inline"><input class="form-check-input turno-person" type="checkbox" value="${person.id}"><span class="form-check-label">${escAdmin(person.nome)}</span></label>`;
  }).join('') || '<span class="text-secondary">Cadastre pessoas primeiro.</span>');
  $('#lista-turnos').html((adminProducao.turnos || []).map(function(shift) {
    return `<article class="border rounded p-3 mt-2"><div class="d-flex justify-content-between gap-2"><div><strong>${escAdmin(shift.nome)}</strong> · ${escAdmin(shift.gerente_nome)}<div class="small text-secondary">${shift.inicio.slice(0,5)}–${shift.fim.slice(0,5)}${shift.almoco_inicio ? ' · almoço '+shift.almoco_inicio.slice(0,5)+'–'+shift.almoco_fim.slice(0,5) : ''} · tolerância ${Number(shift.tolerancia_minutos)} min${Number(shift.ativo) ? '' : ' · inativo'}</div><div class="small">${(shift.pessoas || []).map(function(p) { return escAdmin(p.nome); }).join(', ')}</div></div><div class="d-flex gap-1 flex-shrink-0"><button type="button" class="btn btn-sm btn-outline-primary editar-turno" data-id="${shift.id}">Editar</button><button type="button" class="btn btn-sm btn-outline-danger excluir-turno" data-id="${shift.id}">Excluir</button></div></div></article>`;
  }).join('') || '<div class="text-secondary">Nenhum turno cadastrado.</div>');
  $('#lista-alertas').html((adminProducao.alertas || []).map(function(alert) {
    var system = Number(alert.chave_sistema) === 1;
    return `<div class="col-12 col-lg-6"><form class="border rounded p-3 form-alerta"><input type="hidden" name="tipo" value="alerta"><input type="hidden" name="id" value="${alert.id}"><div class="d-flex justify-content-between align-items-center mb-2"><strong>${escAdmin(alert.titulo)}</strong><span class="badge ${system ? 'text-bg-primary' : 'text-bg-info'}">${system ? 'Sistema' : 'Personalizado'}</span></div><label class="form-label small">Título</label><input class="form-control mb-2" name="titulo" value="${escAdmin(alert.titulo)}" required><label class="form-label small">Mensagem</label><textarea class="form-control mb-2" name="mensagem" required>${escAdmin(alert.mensagem)}</textarea><div class="row g-2"><div class="col"><label class="form-label small">${system ? 'Horário definido no turno' : 'Horário'}</label><input type="time" class="form-control" name="horario" value="${escAdmin(alert.horario || '')}" ${system ? 'disabled' : ''}></div><div class="col"><label class="form-label small">Tolerância (min)</label><input type="number" min="0" max="240" class="form-control" name="minuto_tolerancia" value="${alert.minuto_tolerancia}"></div><div class="col"><label class="form-label small">Prazo (min)</label><input type="number" min="1" max="60" class="form-control" name="minutos_resposta" value="${alert.minutos_resposta}"></div></div>${system ? '<div class="small text-secondary my-2">Este alerta permanece ativo.</div>' : `<div class="form-check my-2"><input type="checkbox" class="form-check-input" name="habilitado" value="1" ${Number(alert.habilitado) ? 'checked' : ''}><label class="form-check-label">Ativo</label></div>`}<button class="btn btn-sm btn-primary">Salvar alerta</button></form></div>`;
  }).join(''));
}
function editarTurno(id) {
  var shift = (adminProducao.turnos || []).find(function(item) { return Number(item.id) === id; });
  if (!shift) return;
  $('#turno-id').val(shift.id); $('#turno-nome').val(shift.nome); $('#turno-gerente').val(shift.gerente_id);
  $('#turno-inicio').val(shift.inicio.slice(0,5)); $('#turno-fim').val(shift.fim.slice(0,5));
  $('#almoco-inicio').val(shift.almoco_inicio ? shift.almoco_inicio.slice(0,5) : '');
  $('#almoco-fim').val(shift.almoco_fim ? shift.almoco_fim.slice(0,5) : '');
  $('#turno-tolerancia').val(shift.tolerancia_minutos ?? 30);
  var ids = (shift.pessoas || []).map(function(person) { return Number(person.id); });
  $('.turno-person').each(function() { $(this).prop('checked', ids.includes(Number(this.value))); });
  window.scrollTo({ top: 0, behavior: 'smooth' });
}
