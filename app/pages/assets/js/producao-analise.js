(function () {
  function esc(value) { return $('<div>').text(value == null ? '' : String(value)).html(); }
  function quantidade(value) { return Number(value || 0).toLocaleString('pt-BR', { maximumFractionDigits: 2 }); }
  function estado(value) {
    return value === 'ativa' ? ['Em produção', 'text-bg-success'] : value === 'pausa' ? ['Em pausa', 'text-bg-warning'] : ['Encerrada', 'text-bg-secondary'];
  }
  var tipos = {
    inicio: ['Início do turno', '#0d6efd'], producao: ['Produção', '#198754'], materia_prima: ['Matéria-prima', '#fd7e14'],
    validade: ['Validade', '#ffc107'], pausa: ['Pausa', '#6f42c1'], retorno: ['Retorno', '#0dcaf0'],
    equipe: ['Equipe', '#6f42c1'], fim: ['Fim do turno', '#495057'], aviso: ['Aviso', '#dc3545']
  };
  function tipoEvento(type) { return tipos[type] || ['Outro evento', '#0d6efd']; }
  function abrirFoto(url, titulo) {
    $('#foto-modal-titulo').text(titulo || 'Foto da execução');
    $('#foto-modal-imagem').attr('alt', titulo || 'Foto da execução');
    $('#foto-modal-imagem').attr('src', url);
    bootstrap.Modal.getOrCreateInstance(document.getElementById('foto-modal')).show();
  }
  $('#foto-modal').on('hidden.bs.modal', function () { $('#foto-modal-imagem').attr('src', ''); });
  $(document).on('click', '[data-foto-url]', function (event) {
    event.preventDefault(); abrirFoto($(this).attr('data-foto-url'), $(this).attr('data-foto-titulo'));
  });
  function erro(message) { $('#analise-erro').text(message || 'Não foi possível carregar a análise.').removeClass('d-none'); }

  if ($('#lista-execucoes').length) {
    function carregarLista() {
      $('#analise-erro').addClass('d-none');
      $('#lista-execucoes').html('<tr><td colspan="7" class="text-center text-secondary py-4">Carregando execuções…</td></tr>'); $('#lista-execucoes-mobile').html('<p class="text-center text-secondary py-3 mb-0">Carregando execuções…</p>');
      $.getJSON('/api/producao/analise', { acao: 'lista', data: $('#data-execucao').val() }).done(function (data) {
        $('#fabrica-nome').text(data.fabrica_nome || '');
        if (!data.execucoes.length) {
          $('#lista-execucoes').html('<tr><td colspan="7" class="text-center text-secondary py-5">Nenhuma execução encontrada nesta data.</td></tr>'); $('#lista-execucoes-mobile').html('<p class="text-center text-secondary py-4 mb-0">Nenhuma execução encontrada nesta data.</p>');
          return;
        }
        var rows = data.execucoes.map(function (run) {
          var status = estado(run.status);
          var href = '/app/?producao-analise?id=' + encodeURIComponent(run.id);
          return `<tr><td class="fw-semibold">${esc(run.turno_nome)}</td><td>${esc(run.gerente_nome)}</td><td>${esc(run.inicio)}</td><td>${esc(run.fim || 'Em andamento')}</td><td>${quantidade(run.pacotes)}</td><td><span class="badge ${status[1]}">${status[0]}</span></td><td class="text-end"><a class="btn btn-sm btn-outline-primary" href="${href}" target="_top" aria-label="Ver detalhes do turno ${esc(run.turno_nome)}">Ver detalhes</a></td></tr>`;
        }); $('#lista-execucoes').html(rows.join('')); $('#lista-execucoes-mobile').html(data.execucoes.map(function (run) { var status = estado(run.status), href = '/app/?producao-analise?id=' + encodeURIComponent(run.id); return `<article class="run-card"><div class="run-card-header"><h2 class="h5 run-card-title mb-0">${esc(run.turno_nome)}</h2><span class="badge ${status[1]}">${status[0]}</span></div><div class="run-card-details"><div class="run-card-detail"><small>Gerente</small>${esc(run.gerente_nome)}</div><div class="run-card-detail"><small>Pacotes</small>${quantidade(run.pacotes)}</div><div class="run-card-detail"><small>Início</small>${esc(run.inicio)}</div><div class="run-card-detail"><small>Fim</small>${esc(run.fim || 'Em andamento')}</div></div><a class="btn btn-outline-primary w-100" href="${href}" target="_top">Ver detalhes<span class="visually-hidden"> do turno ${esc(run.turno_nome)}</span></a></article>`; }).join(''));
      }).fail(function (xhr) { erro(xhr.responseJSON && xhr.responseJSON.message); $('#lista-execucoes').empty(); $('#lista-execucoes-mobile').empty(); });
    }
    $('#filtro-data').on('submit', function (event) { event.preventDefault(); carregarLista(); });
    carregarLista();
    return;
  }

  $.getJSON('/api/producao/analise', { acao: 'detalhe', id: new URLSearchParams(location.search).get('id') }).done(function (data) {
    var run = data.execucao; var status = estado(run.status);
    var runId = run.id;
    function localInput(value) { if (!value) return ''; var m = String(value).match(/^(\d{2})\/(\d{2})\/(\d{4}) (\d{2}):(\d{2})$/); return m ? `${m[3]}-${m[2]}-${m[1]}T${m[4]}:${m[5]}` : ''; }
    function apiTime(value) { return value ? value.replace('T', ' ') : ''; }
    function adminPost(payload) { return $.post('/api/producao/editar-execucao.php', Object.assign({ execucao_id: runId }, payload)); }
    $('#detalhe-titulo').html(`<h1 class="h2 mb-1">Execução do turno</h1><p class="text-secondary mb-0">${esc(data.fabrica_nome)} · iniciado em ${esc(run.inicio_formatado)}</p>`); $('#turno-fabrica').text(data.fabrica_nome || 'Fábrica não informada'); $('#resumo-turno').attr('data-state', run.status === 'ativa' ? 'active' : run.status === 'pausa' ? 'paused' : 'finished');
    $('#turno-nome').text(run.turno_nome); $('#turno-gerente').text(run.gerente_nome);
    $('#turno-status').addClass(status[1]).text(status[0]);
    $('#turno-inicio').text(run.inicio_formatado); $('#turno-fim').text(run.fim_formatado || (run.status === 'pausa' ? 'Em pausa' : 'Em andamento'));
    $('#edit-inicio').val(localInput(run.inicio_formatado));
    var pauses = data.eventos.filter(function(e){return e.tipo==='pausa'||e.tipo==='retorno';}).sort(function(a,b){return a.ocorrido_em.localeCompare(b.ocorrido_em);});
    var pause = pauses.find(function(e){return e.tipo==='pausa';}), resume = pauses.find(function(e){return e.tipo==='retorno';});
    $('#edit-almoco-inicio').val(pause ? localInput(pause.ocorrido_em) : ''); $('#edit-almoco-fim').val(resume ? localInput(resume.ocorrido_em) : '');
    $('#edit-equipe').html(data.pessoas_disponiveis.map(function(p){var selected=data.equipe.some(function(e){return Number(e.id)===Number(p.id);});return `<option value="${Number(p.id)}" ${selected?'selected':''}>${esc(p.nome)}</option>`;}).join(''));
    $('#form-horarios').on('submit',function(e){e.preventDefault();adminPost({acao:'horarios',inicio:apiTime($('#edit-inicio').val()),almoco_inicio:apiTime($('#edit-almoco-inicio').val()),almoco_fim:apiTime($('#edit-almoco-fim').val())}).done(function(){location.reload();}).fail(function(x){$('#admin-edicao-msg').text(x.responseJSON?.message||'Não foi possível salvar os horários.').addClass('text-danger');});});
    $('#form-equipe').on('submit',function(e){e.preventDefault();adminPost({acao:'equipe',pessoa_ids:$('#edit-equipe').val()||[]}).done(function(){location.reload();}).fail(function(x){$('#admin-edicao-msg').text(x.responseJSON?.message||'Não foi possível salvar a equipe.').addClass('text-danger');});});
    $('#turno-equipe').text(data.equipe.length ? data.equipe.map(function (p) { return p.nome; }).join(' · ') : 'Equipe não informada');
    $('#lista-presencas').html((data.presencas||[]).length ? data.presencas.map(function (presence) { return `<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 border-bottom py-2"><span><strong>${esc(presence.nome)}</strong> · ${presence.inicio ? esc(presence.inicio) : 'Confirmada durante a pausa'}${presence.fim ? ' – ' + esc(presence.fim) : ' · presente'}</span>${presence.foto_url ? `<button class="btn btn-link p-0" type="button" data-foto-url="${esc(presence.foto_url)}" data-foto-titulo="Foto da confirmação de ${esc(presence.nome)}">Ver foto da confirmação</button>` : '<span class="small text-secondary">Sem foto registrada</span>'}</div>`; }).join('') : '<p class="text-secondary mb-0">Nenhuma presença registrada.</p>');
    $('#total-pacotes').text(quantidade(data.pacotes_total));
    $('#meta-hora').text(data.meta_pacotes_hora === null ? 'Não configurada' : quantidade(data.meta_pacotes_hora) + ' pacotes');
    $('#ritmo-hora').text(quantidade(data.ritmo_pacotes_hora) + ' pacotes');
    $('#total-insumos').html(`<div>Concentrado: <strong>${quantidade(data.insumos.concentrado_g)} g</strong></div><div>Bobina: <strong>${quantidade(data.insumos.bobina_g)} g</strong></div>`);
    $('#lista-produtos').html(data.produtos.length ? `<ul class="list-group list-group-flush">${data.produtos.map(function (p) { return `<li class="list-group-item d-flex justify-content-between gap-3 px-0"><span>${esc(p.produto_nome)}</span><strong>${quantidade(p.quantidade)}</strong></li>`; }).join('')}</ul>` : '<p class="text-secondary mb-0">Nenhum pacote produzido nesta execução.</p>');
    $('#manual-produto').html((data.carrinhos||[]).map(function(c){return `<option value="${c.id}">${esc(c.produto_nome)}</option>`;}).join(''));
    function renderCarts(){ $('#lista-carrinhos').html((data.carrinhos||[]).length?data.carrinhos.map(function(c){return `<form class="cart-quantity row g-2 align-items-end border-bottom py-2" data-id="${c.id}"><div class="col-6"><span class="fw-semibold">${esc(c.produto_nome)}</span></div><div class="col-3"><label class="form-label small">Pacotes</label><input class="form-control form-control-sm" type="number" min="1" step="1" value="${c.quantidade}" required></div><div class="col-3 d-grid"><button class="btn btn-sm btn-outline-primary">Salvar quantidade</button></div></form>`;}).join(''):'<p class="text-secondary mb-0">Nenhum registro de carrinho neste turno.</p>'); }
    renderCarts();
    $('#lista-carrinhos').on('submit','.cart-quantity',function(e){e.preventDefault();var form=$(this);adminPost({acao:'carrinho_quantidade',movimento_id:Number(form.data('id')),quantidade:form.find('input').val()}).done(function(){location.reload();}).fail(function(x){$('#carrinho-msg').text(x.responseJSON?.message||'Não foi possível salvar a quantidade.').addClass('text-danger');});});
    $('#form-carrinho-manual').on('submit',function(e){e.preventDefault();adminPost({acao:'carrinho_manual',movimento_id:Number($('#manual-produto').val()),quantidade:$('#manual-quantidade').val()}).done(function(){location.reload();}).fail(function(x){$('#carrinho-msg').text(x.responseJSON?.message||'Não foi possível adicionar o registro.').addClass('text-danger');});});
    var events = Array.isArray(data.eventos) ? data.eventos : [];
    var eventTypes = Array.from(new Set(events.map(function (event) { return event.tipo; })));
    $('#filtro-tipos-eventos').html(eventTypes.map(function (type, index) {
      var meta = tipoEvento(type); var id = 'evento-tipo-' + index;
      return `<label class="form-check form-check-inline mb-0"><input class="form-check-input filtro-tipo-evento" type="checkbox" value="${esc(type)}" id="${id}" checked><span class="form-check-label" for="${id}"><span class="event-type-dot" style="--ponto:${meta[1]}" aria-hidden="true"></span>${esc(meta[0])}</span></label>`;
    }).join(''));
    function renderEvents() {
      var selected = $('.filtro-tipo-evento:checked').map(function () { return this.value; }).get();
      var visible = events.filter(function (event) { return selected.indexOf(event.tipo) !== -1; });
      if (!events.length) { $('#lista-eventos').html('<p class="text-secondary mb-0">Nenhum evento registrado nesta execução.</p>'); return; }
      if (!visible.length) { $('#lista-eventos').html('<p class="text-secondary mb-0">Nenhum evento corresponde aos tipos selecionados.</p>'); return; }
      $('#lista-eventos').html(visible.map(function (event) {
        var meta = tipoEvento(event.tipo);
        var detail = event.produto_nome ? `${quantidade(event.quantidade)} · ${event.produto_nome}` : event.detalhes || '';
        var editable = !event.automatico && !event.movimento_id;
        return `<article class="event-line" style="--ponto:${meta[1]}"><div class="d-flex flex-wrap justify-content-between gap-2"><div><span class="event-type-dot" style="--ponto:${meta[1]}" aria-hidden="true"></span><span class="visually-hidden">${esc(meta[0])}: </span><strong>${esc(event.titulo)}</strong>${event.automatico ? ' <span class="badge text-bg-secondary">automático</span>' : ''}<div class="small text-secondary mt-1">${esc(meta[0])}</div></div><div><time class="small text-nowrap text-secondary">${esc(event.ocorrido_em)}</time>${editable ? ` <button class="btn btn-sm btn-outline-secondary edit-event" data-id="${event.id}" type="button">Editar</button> <button class="btn btn-sm btn-outline-danger delete-event" data-id="${event.id}" type="button">Excluir</button>` : ''}</div></div>${detail ? `<div class="small text-secondary mt-1">${esc(detail)}</div>` : ''}${event.foto_url ? `<button class="btn btn-link btn-sm px-0" type="button" data-foto-url="${esc(event.foto_url)}" data-foto-titulo="${esc(event.titulo)}">Ver foto</button>` : '<div class="small text-secondary">Sem foto registrada</div>'}</article>`;
      }).join(''));
    }
    $('#filtro-tipos-eventos').on('change', '.filtro-tipo-evento', renderEvents);
    $('#limpar-filtro-eventos').on('click', function () { $('.filtro-tipo-evento').prop('checked', true); renderEvents(); });
    $('#novo-evento').on('click',function(){var title=prompt('Título do evento');if(!title)return;var when=prompt('Data e hora (AAAA-MM-DD HH:MM)',run.inicio.replace(/:\d{2}$/,''));if(!when)return;adminPost({acao:'evento',tipo:'aviso',titulo:title,detalhes:'',ocorrido_em:when}).done(function(){location.reload();}).fail(function(x){alert(x.responseJSON?.message||'Não foi possível adicionar o evento.');});});
    $('#lista-eventos').on('click','.edit-event',function(){var event=events.find(function(e){return e.id===Number($(this).data('id'));}.bind(this));if(!event)return;var title=prompt('Título do evento',event.titulo);if(!title)return;var when=prompt('Data e hora (AAAA-MM-DD HH:MM)',event.ocorrido_em.replace(/^(\d{2})\/(\d{2})\/(\d{4}) (.*)$/,'$3-$2-$1 $4'));if(!when)return;adminPost({acao:'evento',id:event.id,tipo:event.tipo,titulo:title,detalhes:event.detalhes||'',ocorrido_em:when}).done(function(){location.reload();}).fail(function(x){alert(x.responseJSON?.message||'Não foi possível atualizar o evento.');});});
    $('#lista-eventos').on('click','.delete-event',function(){if(!confirm('Excluir este evento?'))return;adminPost({acao:'excluir_evento',id:Number($(this).data('id'))}).done(function(){location.reload();}).fail(function(x){alert(x.responseJSON?.message||'Não foi possível excluir o evento.');});});
    renderEvents();
    $('#analise-detalhe').removeClass('d-none');
  }).fail(function (xhr) { erro(xhr.responseJSON && xhr.responseJSON.message || 'Execução não encontrada ou indisponível para esta fábrica.'); });
})();
