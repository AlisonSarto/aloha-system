var entradasTimelineProducao = [];
var fotosValidadeRelatorio = [];

$(document).ready(function() {
  carregarRelatorioProducao();
  carregarCiclosConsumo();
  $('#filtro-relatorio').on('submit', function(event) {
    event.preventDefault();
    carregarRelatorioProducao();
    carregarCiclosConsumo();
  });
  $('#modal-foto-producao').on('hidden.bs.modal', function() {
    $('#imagem-modal-foto-producao').attr('src', '').addClass('d-none');
  });
});

function escaparRelatorio(valor) {
  return $('<div>').text(valor == null ? '' : valor).html();
}

function numeroRelatorio(valor, casas) {
  return Number(valor || 0).toLocaleString('pt-BR', { minimumFractionDigits: 0, maximumFractionDigits: casas || 0 });
}

function formatoKgRelatorio(gramas) {
  return `${numeroRelatorio(Number(gramas || 0) / 1000, 3)} kg`;
}

function dataHoraCiclo(valor) {
  if (!valor) return '<span class="badge text-bg-secondary">Em andamento</span>';
  var partes = String(valor).split(' ');
  var data = (partes[0] || '').split('-');
  return escaparRelatorio(`${data[2] || ''}/${data[1] || ''}/${data[0] || ''} ${partes[1] || ''}`);
}

function desenharCiclosConsumo(ciclos) {
  if (!ciclos || !ciclos.length) {
    $('#tabela-ciclos').html('<tr><td colspan="8" class="text-center text-body-secondary py-4">Nenhum ciclo de consumo registrado ainda.</td></tr>');
    return;
  }

  var html = '';
  $.each(ciclos, function(_, ciclo) {
    var pacotes = ciclo.pacotes_associados || [];
    var pacotesHtml = pacotes.length
      ? pacotes.map(function(pacote) {
          return `<div>${escaparRelatorio(pacote.produto_nome)} <span class="text-body-secondary">· ID ${escaparRelatorio(pacote.produto_id)} · ${escaparRelatorio(pacote.marca_nome)} · ${numeroRelatorio(pacote.quantidade)} un.</span></div>`;
        }).join('')
      : '<span class="text-body-secondary">Nenhum pacote registrado</span>';
    var tipo = ciclo.materia_prima_tipo === 'bobina' ? 'Bobina' : 'Concentrado';
    var fim = dataHoraCiclo(ciclo.fim_em);
    var media = ciclo.media_g_por_pacote == null
      ? '<span class="text-body-secondary">—</span>'
      : `${numeroRelatorio(ciclo.media_g_por_pacote, 6)} g`;
    html += `<tr>
      <td class="text-nowrap">${dataHoraCiclo(ciclo.inicio_em)}<br><span class="small text-body-secondary">até ${fim}</span></td>
      <td><span class="badge ${ciclo.materia_prima_tipo === 'bobina' ? 'text-bg-info' : 'text-bg-warning'}">${tipo}</span></td>
      <td>${escaparRelatorio(ciclo.materia_prima_nome)}<div class="small text-body-secondary">ID ${escaparRelatorio(ciclo.materia_prima_id)}</div></td>
      <td>${escaparRelatorio(ciclo.marca_nome)}<div class="small text-body-secondary">ID ${numeroRelatorio(ciclo.marca_id)}</div></td>
      <td>${pacotesHtml}</td>
      <td class="text-nowrap">${numeroRelatorio(ciclo.pacotes_produzidos, 3)}</td>
      <td class="text-nowrap">${numeroRelatorio(ciclo.materia_prima_usada_g, 3)} g<div class="small text-body-secondary">${formatoKgRelatorio(ciclo.materia_prima_usada_g)}</div></td>
      <td class="text-nowrap fw-semibold">${media}</td>
    </tr>`;
  });
  $('#tabela-ciclos').html(html);
}

function carregarCiclosConsumo() {
  $('#mensagem-ciclos').addClass('d-none').text('');
  $.ajax({
    url: '/api/estoque/ciclos',
    type: 'GET',
    dataType: 'json',
    cache: false,
    success: function(resposta) {
      desenharCiclosConsumo(resposta.ciclos || []);
    },
    error: function(xhr) {
      var mensagem = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : 'Não foi possível carregar os ciclos de consumo.';
      $('#mensagem-ciclos').removeClass('d-none alert-success alert-warning').addClass('alert-danger').text(mensagem);
      $('#tabela-ciclos').html('<tr><td colspan="8" class="text-center text-body-secondary py-4">Erro ao carregar os ciclos.</td></tr>');
    }
  });
}

function desenharEixoTimeline() {
  var html = '';
  for (var hora = 0; hora <= 24; hora += 2) {
    var posicao = (hora / 24) * 100;
    html += `<span class="timeline-hour" style="left:${posicao}%">${String(hora).padStart(2, '0')}:00</span>`;
  }
  return html;
}

function desenharTimelineUsuarios(usuarios) {
  entradasTimelineProducao = [];
  if (!usuarios || !usuarios.length) {
    $('#timeline-producao').html('<div class="text-center text-body-secondary py-5">Nenhuma entrada de produção registrada neste dia.</div>');
    return;
  }

  usuarios.sort(function(a, b) {
    return Number(b.total_pacotes || 0) - Number(a.total_pacotes || 0) || String(a.usuario_nome).localeCompare(String(b.usuario_nome), 'pt-BR');
  });

  var html = `<div class="timeline-scroll"><div class="timeline-canvas"><div class="timeline-axis" aria-hidden="true">${desenharEixoTimeline()}</div>`;
  $.each(usuarios, function(_, usuario) {
    var entradas = (usuario.entradas || []).slice().sort(function(a, b) {
      return Number(a.minutos_dia) - Number(b.minutos_dia);
    });
    var pontos = '';
    $.each(entradas, function(_, entrada) {
      var indice = entradasTimelineProducao.push({ usuario: usuario, entrada: entrada }) - 1;
      var minutos = Math.max(0, Math.min(1439.99, Number(entrada.minutos_dia) || 0));
      var posicao = minutos / 1440 * 100;
      var nivel = [25, 50, 75][indice % 3];
      var rotulo = `${entrada.hora} · ${numeroRelatorio(entrada.quantidade)} pacotes · ${entrada.produto_nome}`;
      pontos += `<button class="timeline-point" type="button" data-entrada-index="${indice}" style="left:${posicao}%; top:${nivel}%" title="${escaparRelatorio(rotulo)}" aria-label="${escaparRelatorio(rotulo)}"></button>`;
    });
    html += `
      <article class="timeline-user py-3" aria-label="Produção de ${escaparRelatorio(usuario.usuario_nome)}">
        <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2 mb-1">
          <h3 class="h6 mb-0">${escaparRelatorio(usuario.usuario_nome)}</h3>
          <span class="small text-body-secondary">${numeroRelatorio(usuario.total_pacotes)} pacotes · ${entradas.length} ${entradas.length === 1 ? 'entrada' : 'entradas'}</span>
        </div>
        <div class="timeline-track" role="group" aria-label="Entradas de produção ao longo do dia">${pontos}</div>
      </article>`;
  });
  html += '</div></div>';
  $('#timeline-producao').html(html);
}

function abrirConferenciaEntrada(indice) {
  var registro = entradasTimelineProducao[indice];
  if (!registro) return;
  var usuario = registro.usuario;
  var entrada = registro.entrada;
  $('#titulo-modal-foto-producao').text('Conferir entrada');
  var detalhes = `${usuario.usuario_nome} · ${entrada.registrado_em} · ${entrada.produto_nome} · ${numeroRelatorio(entrada.quantidade)} pacotes`;
  $('#detalhes-modal-foto-producao').text(detalhes);
  if (entrada.foto_url) {
    $('#sem-foto-modal-producao').addClass('d-none');
    $('#imagem-modal-foto-producao')
      .attr({ src: entrada.foto_url, alt: `Foto do carrinho de ${entrada.produto_nome}, registrado por ${usuario.usuario_nome}` })
      .removeClass('d-none');
  } else {
    $('#imagem-modal-foto-producao').attr('src', '').addClass('d-none');
    $('#sem-foto-modal-producao').removeClass('d-none');
  }
  bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-foto-producao')).show();
}

function desenharFotosValidade(fotos) {
  fotosValidadeRelatorio = fotos || [];
  if (!fotosValidadeRelatorio.length) {
    $('#timeline-validade').html('<div class="text-center text-body-secondary py-4">Nenhuma cobrança de validade neste dia.</div>');
    return;
  }
  var html = '<div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Horário previsto</th><th>Gerente</th><th>Turno</th><th>Status</th><th>Registro</th><th></th></tr></thead><tbody>';
  $.each(fotosValidadeRelatorio, function(index, foto) {
    var status = foto.status === 'Registrada' ? '<span class="badge text-bg-success">Registrada</span>' : '<span class="badge text-bg-warning">Pendente</span>';
    var captura = foto.capturado_em ? escaparRelatorio(foto.capturado_em) : '—';
    var acao = foto.foto_url ? `<button type="button" class="btn btn-sm btn-outline-primary foto-validade-ver" data-index="${index}">Ver foto</button>` : '—';
    html += `<tr><td>${escaparRelatorio(foto.previsto_em)}</td><td>${escaparRelatorio(foto.gerente_nome)}</td><td>${escaparRelatorio(foto.turno_nome)}</td><td>${status}</td><td>${captura}</td><td>${acao}</td></tr>`;
  });
  $('#timeline-validade').html(html + '</tbody></table></div>');
}

$(document).on('click', '.timeline-point', function() {
  abrirConferenciaEntrada(Number($(this).data('entrada-index')));
});

function carregarRelatorioProducao() {
  var botao = $('#atualizar-relatorio');
  var data = $('#relatorio-data').val();
  if (!data) return;
  botao.prop('disabled', true).text('Carregando...');
  $('#mensagem-relatorio').addClass('d-none').text('');
  $.ajax({
    url: '/api/estoque/relatorio',
    type: 'GET',
    dataType: 'json',
    cache: false,
    data: { de: data, ate: data },
    success: function(resposta) {
      var totais = resposta.totais || {};
      $('#fabrica-relatorio').text(resposta.fabrica_nome || 'Fábrica ativa');
      $('#total-produzido').text(`${numeroRelatorio(totais.produzido_pacotes)} pacotes`);
      $('#total-concentrado').text(formatoKgRelatorio(totais.concentrado_usado_g));
      $('#total-bobina').text(formatoKgRelatorio(totais.bobina_usada_g));
      desenharTimelineUsuarios(resposta.producao_por_usuario || []);
      desenharFotosValidade(resposta.fotos_validade || []);
    },
    error: function(xhr) {
      var mensagem = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : 'Não foi possível carregar o relatório.';
      $('#mensagem-relatorio').removeClass('d-none alert-success alert-warning').addClass('alert-danger').text(mensagem);
      $('#timeline-producao').html('<div class="text-center text-body-secondary py-4">Erro ao carregar a produção.</div>');
      $('#timeline-validade').html('<div class="text-center text-body-secondary py-4">Erro ao carregar as conferências de validade.</div>');
    },
    complete: function() {
      botao.prop('disabled', false).text('Ver produção');
    }
  });
}

$(document).on('click', '.foto-validade-ver', function() {
  var foto = fotosValidadeRelatorio[Number($(this).data('index'))];
  if (!foto || !foto.foto_url) return;
  $('#titulo-modal-foto-producao').text('Foto da validade');
  $('#detalhes-modal-foto-producao').text(`${foto.gerente_nome} · ${foto.turno_nome} · Prevista ${foto.previsto_em} · Registrada ${foto.capturado_em}`);
  $('#sem-foto-modal-producao').addClass('d-none');
  $('#imagem-modal-foto-producao').attr({src: foto.foto_url, alt: `Foto da validade registrada por ${foto.gerente_nome}`}).removeClass('d-none');
  bootstrap.Modal.getOrCreateInstance(document.getElementById('modal-foto-producao')).show();
});
