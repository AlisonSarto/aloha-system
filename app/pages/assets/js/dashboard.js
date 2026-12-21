(function () {
  var apiUrl = '/api/dashboard.php';

  function escapeHtml(value) {
    return $('<div>').text(value == null ? '' : String(value)).html();
  }

  function formatNumber(value, digits) {
    return new Intl.NumberFormat('pt-BR', { maximumFractionDigits: digits == null ? 0 : digits }).format(value);
  }

  function formatConcentrateDate(value) {
    var match = String(value == null ? '' : value).match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}):(\d{2}))?/);
    if (!match) return value == null ? '' : String(value);

    var recorded = new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3]));
    if (recorded.getFullYear() !== Number(match[1]) || recorded.getMonth() !== Number(match[2]) - 1 || recorded.getDate() !== Number(match[3])) {
      return String(value);
    }
    var today = new Date();
    var recordedDay = Date.UTC(recorded.getFullYear(), recorded.getMonth(), recorded.getDate());
    var todayDay = Date.UTC(today.getFullYear(), today.getMonth(), today.getDate());
    var daysAgo = Math.round((todayDay - recordedDay) / 86400000);

    if (daysAgo === 0) return 'Hoje';
    if (daysAgo === 1) return 'Ontem';
    if (daysAgo > 1 && daysAgo <= 7) {
      return new Intl.DateTimeFormat('pt-BR', { weekday: 'long' }).format(recorded);
    }
    return match[1] + '-' + match[2] + '-' + match[3];
  }

  function showMessage(message) {
    $('#dashboard-message').removeClass('d-none alert-success').addClass('alert-danger').text(message);
  }

  function renderGoals(goals) {
    $('#goal-count').text(goals.length);
    if (!goals.length) {
      $('#dashboard-goals').html('<div class="dashboard-empty"><strong>Nenhum objetivo em andamento</strong>Adicione um objetivo para acompanhar o avanço da produção compartilhada.</div>');
      return;
    }
    var html = goals.map(function (goal) {
      var produced = Number(goal.produzido || 0);
      var target = goal.meta_pacotes == null ? null : Number(goal.meta_pacotes);
      var progress = target && target > 0 ? Math.min(100, produced / target * 100) : null;
      var progressText = target == null
        ? formatNumber(produced, 3) + ' pacotes produzidos · sem meta definida'
        : formatNumber(produced, 3) + ' de ' + formatNumber(target, 3) + ' pacotes';
      return '<article class="dashboard-goal"><div><div class="dashboard-goal-name">' + escapeHtml(goal.produto_nome || 'Produto sem nome') + '</div>' +
        '<div class="dashboard-goal-brand">' + escapeHtml(goal.marca_nome || 'Marca não informada') + '</div></div>' +
        '<div class="dashboard-goal-progress">' + progressText + (progress === null ? '' : '<div class="progress" role="progressbar" aria-label="Progresso do objetivo" aria-valuenow="' + Math.round(progress) + '" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar bg-success" style="width:' + progress + '%"></div></div>') + '</div></article>';
    }).join('');
    $('#dashboard-goals').html(html);
  }

  function metric(label, value, note) {
    return '<article class="dashboard-metric"><div class="dashboard-metric-label">' + label + '</div><div class="dashboard-metric-value">' + value + '</div>' + (note ? '<div class="dashboard-metric-note">' + note + '</div>' : '') + '</article>';
  }

  function renderShift(shift, latest) {
    var concentrate = latest
      ? '<div class="dashboard-concentrate"><span class="dashboard-concentrate-label">Última saída de concentrado</span><span class="dashboard-concentrate-value">' + escapeHtml(latest.produto_nome || 'Produto sem nome') + ' · ' + formatNumber(Number(latest.quantidade), 3) + ' · ' + escapeHtml(formatConcentrateDate(latest.registrado_em)) + '</span></div>'
      : '<div class="dashboard-concentrate"><span class="dashboard-concentrate-label">Última saída de concentrado</span><span class="dashboard-concentrate-value">Nenhuma saída registrada.</span></div>';
    if (!shift) {
      $('#shift-live').addClass('d-none');
      $('#dashboard-shift').html('<div class="dashboard-empty"><strong>Nenhum turno em andamento</strong>Quando a produção começar, os indicadores do turno aparecerão aqui.</div>' + concentrate);
      return;
    }
    $('#shift-live').attr('href', '/app/?producao-analise?id=' + encodeURIComponent(shift.id)).removeClass('d-none');
    $('#shift-live-label').text(shift.status === 'pausa' ? 'Turno em pausa' : 'Turno em andamento');
    var product = shift.produto_atual ? escapeHtml(shift.produto_atual) : 'Sem produção registrada';
    var frequency = shift.frequencia == null ? 'Sem dados' : formatNumber(Number(shift.frequencia), 2) + ' pacotes/h';
    $('#dashboard-shift').html('<p class="dashboard-shift-name">' + escapeHtml(shift.turno) + (shift.status === 'pausa' ? ' · em pausa' : '') + '</p><div class="dashboard-metrics">' +
      metric('Pessoas trabalhando', formatNumber(Number(shift.pessoas), 0), 'Presentes neste turno') +
      metric('Frequência de produção', frequency, shift.frequencia == null ? 'Ainda sem tempo de produção' : 'Média durante o tempo ativo') +
      metric('Total produzido', formatNumber(Number(shift.total_produzido), 3), 'Pacotes no turno atual') +
      metric('Produto em produção', product, shift.produto_atual ? 'Último produto registrado' : 'Nenhum pacote registrado ainda') +
      '</div>' + concentrate);
  }

  function loadDashboard() {
    $('#dashboard-goals').html('<div class="dashboard-loading">Carregando objetivos…</div>');
    $('#dashboard-shift').html('<div class="dashboard-loading">Carregando resumo do turno…</div>');
    $.getJSON(apiUrl).done(function (data) {
      renderGoals(Array.isArray(data.objetivos) ? data.objetivos : []);
      renderShift(data.turno || null, data.ultima_saida_concentrado || null);
    }).fail(function (xhr) {
      showMessage(xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : 'Não foi possível carregar os dados da dashboard.');
      $('#dashboard-goals').html('<div class="dashboard-empty">Não foi possível carregar os objetivos.</div>');
      $('#dashboard-shift').html('<div class="dashboard-empty">Não foi possível carregar os dados do turno.</div>');
    });
  }

  function loadFactories() {
    $.getJSON('/api/fabricas/context').done(function (data) {
      var select = $('#dashboard-factory');
      (data.fabricas || []).forEach(function (factory) {
        $('<option>').val(factory.id).text(factory.nome).prop('selected', Number(factory.id) === Number(data.fabrica_id)).appendTo(select);
      });
      select.on('change', function () {
        $.post('/api/fabricas/context', { fabrica_id: select.val() }).done(loadDashboard).fail(function (xhr) {
          showMessage(xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : 'Não foi possível trocar a fábrica.');
        });
      });
      loadDashboard();
    }).fail(function () { showMessage('Não foi possível carregar as fábricas disponíveis.'); });
  }

  loadFactories();
})();
