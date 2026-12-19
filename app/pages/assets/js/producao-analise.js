(function () {
  function esc(value) { return $('<div>').text(value == null ? '' : String(value)).html(); }
  function quantidade(value) { return Number(value || 0).toLocaleString('pt-BR', { maximumFractionDigits: 2 }); }
  function estado(value) {
    return value === 'ativa' ? ['Em produção', 'text-bg-success'] : value === 'pausa' ? ['Em pausa', 'text-bg-warning'] : ['Encerrada', 'text-bg-secondary'];
  }
  var tipos = {
    inicio: ['Início do turno', '#0d6efd'], producao: ['Produção', '#198754'], materia_prima: ['Matéria-prima', '#fd7e14'],
    validade: ['Validade', '#ffc107'], pausa: ['Pausa', '#6f42c1'], retorno: ['Retorno', '#0dcaf0'],
    equipe: ['Equipe', '#d63384'], fim: ['Fim do turno', '#495057'], aviso: ['Aviso', '#dc3545']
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
      $('#lista-execucoes').html('<tr><td colspan="7" class="text-center text-secondary py-4">Carregando execuções...</td></tr>');
      $.getJSON('/api/producao/analise', { acao: 'lista', data: $('#data-execucao').val() }).done(function (data) {
        $('#fabrica-nome').text(data.fabrica_nome || '');
        if (!data.execucoes.length) {
          $('#lista-execucoes').html('<tr><td colspan="7" class="text-center text-secondary py-5">Nenhuma execução encontrada nesta data.</td></tr>');
          return;
        }
        $('#lista-execucoes').html(data.execucoes.map(function (run) {
          var status = estado(run.status);
          var href = '/app/?producao-analise?id=' + encodeURIComponent(run.id);
          return `<tr><td class="fw-semibold">${esc(run.turno_nome)}</td><td>${esc(run.gerente_nome)}</td><td>${esc(run.inicio)}</td><td>${esc(run.fim || 'Em andamento')}</td><td>${quantidade(run.pacotes)}</td><td><span class="badge ${status[1]}">${status[0]}</span></td><td class="text-end"><a class="btn btn-sm btn-outline-primary" href="${href}" target="_top">Detalhes</a></td></tr>`;
        }).join(''));
      }).fail(function (xhr) { erro(xhr.responseJSON && xhr.responseJSON.message); $('#lista-execucoes').empty(); });
    }
    $('#filtro-data').on('submit', function (event) { event.preventDefault(); carregarLista(); });
    carregarLista();
    return;
  }

  $.getJSON('/api/producao/analise', { acao: 'detalhe', id: new URLSearchParams(location.search).get('id') }).done(function (data) {
    var run = data.execucao; var status = estado(run.status);
    $('#detalhe-titulo').html(`<h1 class="h2 mb-1">${esc(run.turno_nome)}</h1><p class="text-secondary mb-0">${esc(data.fabrica_nome)} · Execução ${esc(run.inicio_formatado)}</p>`);
    $('#turno-nome').text(run.turno_nome); $('#turno-gerente').text('Gerente: ' + run.gerente_nome);
    $('#turno-status').addClass(status[1]).text(status[0]);
    $('#turno-horarios').text(`Início: ${run.inicio_formatado}${run.fim_formatado ? ' · Fim: ' + run.fim_formatado : ' · Em andamento'}`);
    $('#turno-equipe').text(data.equipe.length ? data.equipe.map(function (p) { return p.nome; }).join(' · ') : 'Equipe não informada');
    $('#lista-presencas').html((data.presencas||[]).length ? data.presencas.map(function (presence) { return `<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 border-bottom py-2"><span><strong>${esc(presence.nome)}</strong> · ${presence.inicio ? esc(presence.inicio) : 'Confirmada durante a pausa'}${presence.fim ? ' – ' + esc(presence.fim) : ' · presente'}</span>${presence.foto_url ? `<button class="btn btn-link p-0" type="button" data-foto-url="${esc(presence.foto_url)}" data-foto-titulo="Foto da confirmação de ${esc(presence.nome)}">Ver foto da confirmação</button>` : '<span class="small text-secondary">Sem foto registrada</span>'}</div>`; }).join('') : '<p class="text-secondary mb-0">Nenhuma presença registrada.</p>');
    $('#total-pacotes').text(quantidade(data.pacotes_total));
    $('#meta-hora').text(data.meta_pacotes_hora === null ? 'Não configurada' : quantidade(data.meta_pacotes_hora) + ' pacotes');
    $('#ritmo-hora').text(quantidade(data.ritmo_pacotes_hora) + ' pacotes');
    $('#total-insumos').html(`<div>Concentrado: <strong>${quantidade(data.insumos.concentrado_g)} g</strong></div><div>Bobina: <strong>${quantidade(data.insumos.bobina_g)} g</strong></div>`);
    $('#lista-produtos').html(data.produtos.length ? `<ul class="list-group list-group-flush">${data.produtos.map(function (p) { return `<li class="list-group-item d-flex justify-content-between gap-3 px-0"><span>${esc(p.produto_nome)}</span><strong>${quantidade(p.quantidade)}</strong></li>`; }).join('')}</ul>` : '<p class="text-secondary mb-0">Nenhum pacote produzido nesta execução.</p>');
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
        return `<article class="event-line" style="--ponto:${meta[1]}"><div class="d-flex flex-wrap justify-content-between gap-2"><div><span class="event-type-dot" style="--ponto:${meta[1]}" aria-hidden="true"></span><span class="visually-hidden">${esc(meta[0])}: </span><strong>${esc(event.titulo)}</strong>${event.automatico ? ' <span class="badge text-bg-secondary">automático</span>' : ''}<div class="small text-secondary mt-1">${esc(meta[0])}</div></div><time class="small text-nowrap text-secondary">${esc(event.ocorrido_em)}</time></div>${detail ? `<div class="small text-secondary mt-1">${esc(detail)}</div>` : ''}${event.foto_url ? `<button class="btn btn-link btn-sm px-0" type="button" data-foto-url="${esc(event.foto_url)}" data-foto-titulo="${esc(event.titulo)}">Ver foto</button>` : '<div class="small text-secondary">Sem foto registrada</div>'}</article>`;
      }).join(''));
    }
    $('#filtro-tipos-eventos').on('change', '.filtro-tipo-evento', renderEvents);
    $('#limpar-filtro-eventos').on('click', function () { $('.filtro-tipo-evento').prop('checked', true); renderEvents(); });
    renderEvents();
    $('#analise-detalhe').removeClass('d-none');
  }).fail(function (xhr) { erro(xhr.responseJSON && xhr.responseJSON.message || 'Execução não encontrada ou indisponível para esta fábrica.'); });
})();
