var operacaoEstoque = '';
var marcasEstoque = [];
var produtosEstoque = [];
var marcaSelecionadaEstoque = null;
var produtoSelecionadoEstoque = null;
var carregandoProdutosEstoque = false;
var fotoCapturadaCarrinho = null;
var cameraCarrinhoStream = null;
var cameraCarrinhoRequest = 0;
var sugestaoConcentrado = new URLSearchParams(window.location.search);

$(document).ready(function() {
  operacaoEstoque = $('#form-movimento-estoque').data('operacao');
  carregarContextoEstoque();
  carregarHistoricoEstoque();
  $('#quantidade-estoque').on('input', atualizarConversaoQuantidadeEstoque);
  $(document).on('click', '.opcao-quantidade-estoque', function() {
    $('#quantidade-estoque').val($(this).data('gramas')).trigger('input').trigger('focus');
  });
  $('#abrir-camera-carrinho').on('click', iniciarCameraCarrinho);
  $('#fechar-camera-carrinho').on('click', fecharCameraCarrinho);
  $('#capturar-foto-carrinho').on('click', capturarFotoCarrinho);
  $('#refazer-foto-carrinho').on('click', function() {
    fotoCapturadaCarrinho = null;
    $('#previa-foto-carrinho').addClass('d-none').attr('src', '');
    $('#refazer-foto-carrinho').addClass('d-none');
    iniciarCameraCarrinho();
  });
  verificarAlertaGerente();
  window.setInterval(verificarAlertaGerente, 20000);
});

var alertaOperacaoAtual = null;
function verificarAlertaGerente() {
  if (document.visibilityState === 'hidden') return;
  $.getJSON('/api/producao/painel').done(function(data) {
    var alerta = data && data.alertas && data.alertas.length ? data.alertas[0] : null;
    if (!alerta) { $('#alerta-operacao-gerente').remove(); alertaOperacaoAtual = null; return; }
    if (alertaOperacaoAtual === String(alerta.id)) return;
    alertaOperacaoAtual = String(alerta.id);
    var html = `<div id="alerta-operacao-gerente" style="position:fixed;inset:0;z-index:2000;background:#fff;display:grid;place-items:center;padding:1rem"><section class="alert alert-warning shadow-lg p-4" style="width:min(760px,96vw)" role="alertdialog" aria-modal="true"><i class="fas fa-bell display-4"></i><h1 class="h2 mt-3">${escaparEstoque(alerta.titulo)}</h1><p class="fs-5">${escaparEstoque(alerta.mensagem)}</p><div id="acoes-alerta-operacao" class="d-grid gap-2"></div></section></div>`;
    $('body').append(html);
    var b='';
    if (alerta.codigo==='almoco') b=`<button class="btn btn-primary btn-lg" onclick="responderAlertaOperacao(${Number(alerta.id)},'iniciar_almoco')">Iniciar agora</button><button class="btn btn-outline-primary btn-lg" onclick="adiarAlertaOperacao(${Number(alerta.id)})">Vai ser mais tarde…</button><button class="btn btn-outline-secondary btn-lg" onclick="responderAlertaOperacao(${Number(alerta.id)},'sem_almoco')">Hoje não terá almoço</button>`;
    else if (alerta.codigo==='fim_almoco') b=`<button class="btn btn-primary btn-lg" onclick="responderAlertaOperacao(${Number(alerta.id)},'retornar')">Voltei do almoço</button>`;
    else if (alerta.codigo==='fim_turno') b=`<button class="btn btn-primary btn-lg" onclick="responderAlertaOperacao(${Number(alerta.id)},'encerrar_turno')">Encerrar turno</button><button class="btn btn-outline-secondary btn-lg" onclick="responderAlertaOperacao(${Number(alerta.id)},'adiar_fim')">Continuar por mais 10 minutos</button>`;
    else b=`<button class="btn btn-primary btn-lg" onclick="responderAlertaOperacao(${Number(alerta.id)},'confirmar')">Entendi</button>`;
    $('#acoes-alerta-operacao').html(b);
    tocarSomAlertaOperacao();
  });
}
function responderAlertaOperacao(id,resposta,horario){$.post('/api/producao/acao.php',{acao:'alerta',ocorrencia_id:id,resposta:resposta,horario:horario||''}).done(function(){$('#alerta-operacao-gerente').remove();alertaOperacaoAtual=null;verificarAlertaGerente();}).fail(function(x){alert(x.responseJSON?.message||'Não foi possível responder ao aviso.');});}
function adiarAlertaOperacao(id){var h=prompt('Para que horas? (HH:MM)');if(h)responderAlertaOperacao(id,'adiar',h);}
function tocarSomAlertaOperacao(){try{var C=window.AudioContext||window.webkitAudioContext;if(!C)return;var c=new C(),o=c.createOscillator(),g=c.createGain();o.connect(g);g.connect(c.destination);o.frequency.value=880;g.gain.value=.08;o.start();setTimeout(function(){o.stop();c.close();},900);}catch(e){}}

function escaparEstoque(valor) {
  return $('<div>').text(valor == null ? '' : valor).html();
}

function mostrarMensagemEstoque(texto, tipo) {
  var mensagem = $('#mensagem-estoque');
  if (tipo === 'info') {
    mensagem.addClass('d-none').empty();
    return;
  }
  mensagem.removeClass('d-none alert-info alert-success alert-danger alert-warning').addClass('alert-' + tipo).text(texto);
}

function mensagemErroEstoque(xhr, fallback) {
  return xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : fallback;
}

function pararCameraCarrinho() {
  cameraCarrinhoRequest++;
  if (cameraCarrinhoStream) cameraCarrinhoStream.getTracks().forEach(function(track) { track.stop(); });
  cameraCarrinhoStream = null;
  var video = $('#camera-carrinho').get(0);
  if (video) { video.pause(); video.srcObject = null; }
}

function fecharCameraCarrinho() {
  pararCameraCarrinho();
  $('#camera-carrinho-dialog').addClass('d-none');
  $('#erro-camera-carrinho-fullscreen').addClass('d-none').text('');
  $('#abrir-camera-carrinho').trigger('focus');
}

function iniciarCameraCarrinho() {
  var video = $('#camera-carrinho').get(0);
  $('#erro-camera-carrinho').text('');
  if (!window.isSecureContext) {
    $('#erro-camera-carrinho').text('A câmera só funciona em uma página segura (HTTPS ou localhost).');
    return;
  }
  if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
    $('#erro-camera-carrinho').text('Este navegador não permite acessar a câmera. Abra a página em um navegador compatível e com conexão segura.');
    return;
  }
  pararCameraCarrinho();
  $('#camera-carrinho-dialog').removeClass('d-none');
  $('#erro-camera-carrinho-fullscreen').addClass('d-none').text('');
  var request = ++cameraCarrinhoRequest;
  navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false }).then(function(stream) {
    if (request !== cameraCarrinhoRequest || $('#camera-carrinho-dialog').hasClass('d-none')) {
      stream.getTracks().forEach(function(track) { track.stop(); });
      return;
    }
    cameraCarrinhoStream = stream;
    video.srcObject = stream;
    video.play().catch(function() {
      $('#erro-camera-carrinho-fullscreen').removeClass('d-none').text('A câmera foi autorizada, mas a prévia não iniciou. Tente novamente.');
    });
  }).catch(function(erro) {
    if (request !== cameraCarrinhoRequest || $('#camera-carrinho-dialog').hasClass('d-none')) return;
    var mensagens = {
      NotAllowedError: 'Acesso à câmera negado. Autorize a câmera nas permissões do navegador e tente novamente.',
      NotFoundError: 'Nenhuma câmera foi encontrada neste dispositivo.',
      NotReadableError: 'A câmera está sendo usada por outro aplicativo. Feche-o e tente novamente.',
      OverconstrainedError: 'Não foi possível usar a câmera traseira. Verifique a câmera do dispositivo e tente novamente.'
    };
    $('#erro-camera-carrinho-fullscreen').removeClass('d-none').text(mensagens[erro && erro.name] || 'Não foi possível abrir a câmera. Verifique a permissão de câmera do navegador e tente novamente.');
  });
}

function capturarFotoCarrinho() {
  var video = $('#camera-carrinho').get(0);
  if (!cameraCarrinhoStream || !video.videoWidth) {
    $('#erro-camera-carrinho-fullscreen').removeClass('d-none').text('A câmera ainda está sendo preparada. Tente novamente em instantes.');
    return;
  }
  var canvas = $('#captura-carrinho').get(0);
  canvas.width = video.videoWidth;
  canvas.height = video.videoHeight;
  canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
  canvas.toBlob(function(blob) {
    if (!blob) {
      $('#erro-camera-carrinho-fullscreen').removeClass('d-none').text('Não foi possível capturar a foto. Tente novamente.');
      return;
    }
    fotoCapturadaCarrinho = new File([blob], 'carrinho.jpg', { type: 'image/jpeg' });
    $('#previa-foto-carrinho').attr('src', URL.createObjectURL(blob)).removeClass('d-none');
    $('#refazer-foto-carrinho').removeClass('d-none');
    $('#erro-camera-carrinho').text('');
    fecharCameraCarrinho();
  }, 'image/jpeg', 0.9);
}

function formatarQuantidadeEstoque(quantidade) {
  var valor = Number(quantidade || 0);
  var formatado = valor.toLocaleString('pt-BR');
  if (operacaoEstoque === 'entrada_carrinho') return formatado;
  return `${formatado} g <span class="d-block small text-body-secondary">${(valor / 1000).toLocaleString('pt-BR')} kg</span>`;
}

function atualizarConversaoQuantidadeEstoque() {
  if (operacaoEstoque === 'entrada_carrinho') return;
  var campoQuantidade = $('#quantidade-estoque');
  var quantidade = Number(campoQuantidade.val());
  var erroLimite = 'O máximo por saída é 20.000 g (20 kg). Confira a unidade informada.';
  if (quantidade > 20000) {
    campoQuantidade.get(0).setCustomValidity(erroLimite);
    $('#conversao-quantidade-estoque').text(erroLimite);
  } else {
    campoQuantidade.get(0).setCustomValidity('');
  }
  $('.opcao-quantidade-estoque').each(function() {
    var selecionado = Number($(this).data('gramas')) === quantidade;
    $(this)
      .toggleClass('btn-primary', selecionado)
      .toggleClass('btn-outline-primary', !selecionado)
      .attr('aria-pressed', selecionado ? 'true' : 'false');
  });
  var conversao = Number.isFinite(quantidade) && quantidade > 0
    ? `${quantidade.toLocaleString('pt-BR')} g = ${(quantidade / 1000).toLocaleString('pt-BR')} kg`
    : 'Informe a quantidade em gramas; o equivalente em quilogramas será calculado.';
  if (quantidade <= 20000) $('#conversao-quantidade-estoque').text(conversao);
}

function indicadoresConfirmacaoCarrinho(painel) {
  if (!painel || !Array.isArray(painel.totais)) return '';
  var total = painel.totais.reduce(function(soma, item) { return soma + Number(item.quantidade || 0); }, 0);
  var frequencia = painel.frequencia_real == null ? 'Sem dados' : `${Number(painel.frequencia_real).toLocaleString('pt-BR', { maximumFractionDigits: 2 })} pacotes/h`;
  var estimativa = painel.estimativa_producao == null ? 'Sem dados' : `${Number(painel.estimativa_producao).toLocaleString('pt-BR', { maximumFractionDigits: 0 })} pacotes`;
  return `<section class="row g-3 w-100 text-start mt-3" aria-label="Indicadores atualizados do turno">
    <div class="col-12 col-md-4"><article class="card h-100 text-dark shadow"><div class="card-body"><div class="small text-secondary">Total produzido no turno</div><div class="h2 mb-0">${total.toLocaleString('pt-BR')} <span class="fs-6 fw-normal">pacotes</span></div></div></article></div>
    <div class="col-12 col-md-4"><article class="card h-100 text-dark shadow"><div class="card-body"><div class="small text-secondary">Frequência de produção</div><div class="h2 mb-0">${frequencia}</div></div></article></div>
    <div class="col-12 col-md-4"><article class="card h-100 text-dark shadow"><div class="card-body"><div class="small text-secondary">Estimativa do turno</div><div class="h2 mb-0">${estimativa}</div></div></article></div>
  </section>`;
}

function mostrarResultadoMovimentoEstoque(sucesso, mensagem, avisoConcentrado, itensExecucao, painel) {
  if (sucesso && avisoConcentrado) {
    var itensHtml = (itensExecucao || []).map(function(item) {
      var tipo = item.operacao === 'entrada_carrinho' ? 'Pacote' : (item.operacao === 'saida_concentrado' ? 'Concentrado' : 'Bobina');
      var quantidade = Number(item.quantidade).toLocaleString('pt-BR');
      return `<li><strong>${tipo}:</strong> ${escaparEstoque(item.produto_nome)} · ${escaparEstoque(item.marca_nome)} · ${quantidade}</li>`;
    }).join('');
    var urlConcentrado = '/app/?estoque/saida-concentrado?sugestao_marca_id=' + encodeURIComponent(avisoConcentrado.marca_id)
      + '&sugestao_sabor=' + encodeURIComponent(avisoConcentrado.pacote_nome);
    $('body').html(`<main class="container-fluid min-vh-100 bg-success text-white d-flex flex-column justify-content-center align-items-center text-center p-4"><i class="fas fa-check-circle display-1 mb-3" aria-hidden="true"></i><h1 class="h2 text-white">Entrada registrada</h1><p class="fs-5">${escaparEstoque(mensagem)}</p>${indicadoresConfirmacaoCarrinho(painel)}<section class="alert alert-warning text-start shadow-lg p-4 mt-3" style="width:min(760px,96vw)" role="alertdialog" aria-modal="true" aria-labelledby="aviso-concentrado-titulo"><h2 class="h3" id="aviso-concentrado-titulo">${escaparEstoque(avisoConcentrado.titulo)}</h2><p>${escaparEstoque(avisoConcentrado.mensagem)}</p><p class="mb-3"><strong>Pacote:</strong> ${escaparEstoque(avisoConcentrado.pacote_nome)} · ${escaparEstoque(avisoConcentrado.marca_nome)}</p><div class="d-grid gap-2"><button class="btn btn-outline-dark btn-lg" type="button" data-bs-toggle="collapse" data-bs-target="#itens-lancados-alerta" aria-expanded="false">Conferir itens lançados nesta produção</button><a class="btn btn-primary btn-lg" href="${urlConcentrado}" target="_top">Lançar concentrado de ${escaparEstoque(avisoConcentrado.pacote_nome)} · ${escaparEstoque(avisoConcentrado.marca_nome)}</a><button class="btn btn-outline-secondary btn-lg" type="button" onclick="window.parent.location.href='/app/?estoque'">Continuar</button></div><div class="collapse mt-3" id="itens-lancados-alerta"><ul class="list-group text-start">${itensHtml || '<li class="list-group-item">Nenhum item lançado nesta produção.</li>'}</ul></div></section></main>`);
    return;
  }
  var cor = sucesso ? 'success' : 'danger';
  var icone = sucesso ? 'check-circle' : 'circle-exclamation';
  var titulo = sucesso ? 'Operação concluída' : 'Operação não concluída';
  var papel = sucesso ? 'status' : 'alert';
  $('html, body').css('background-color', sucesso ? '#198754' : '#dc3545');
  $('body').html(`<main class="container-fluid min-vh-100 bg-${cor} text-white d-flex flex-column justify-content-center align-items-center text-center p-4" role="${papel}" aria-live="assertive"><i class="fas fa-${icone} display-1 mb-4" aria-hidden="true"></i><h1 class="display-5 fw-bold ${sucesso ? 'text-white' : ''}">${titulo}</h1><p class="fs-4 mb-2">${escaparEstoque(mensagem)}</p>${sucesso && operacaoEstoque === 'entrada_carrinho' ? indicadoresConfirmacaoCarrinho(painel) : ''}<p class="mb-0 mt-3">Voltando ao início...</p></main>`);
  window.setTimeout(function() {
    window.parent.location.href = '/app/?estoque';
  }, 1800);
}

function carregarContextoEstoque() {
  $.ajax({
    url: '/api/estoque/context',
    type: 'GET',
    dataType: 'json',
    success: function(data) {
      marcasEstoque = data && Array.isArray(data.marcas) ? data.marcas : [];
      if (!marcasEstoque.length) {
        $('#opcoes-marcas').html('<div class="col-12"><div class="alert alert-warning mb-0">Não há marcas configuradas para esta fábrica.</div></div>');
        $('#proximo-etapa-marca').prop('disabled', true);
        mostrarMensagemEstoque('Não há marcas configuradas para esta fábrica.', 'warning');
        return;
      }
      var fabricaNome = data.fabrica && data.fabrica.nome ? data.fabrica.nome : 'Fábrica ativa';
      var sugestaoMarcaId = Number(sugestaoConcentrado.get('sugestao_marca_id'));
      if (operacaoEstoque === 'saida_concentrado' && sugestaoMarcaId) {
        marcaSelecionadaEstoque = marcasEstoque.find(function(marca) { return Number(marca.id) === sugestaoMarcaId; }) || null;
      }
      renderizarOpcoesMarcas();
      if (marcaSelecionadaEstoque && operacaoEstoque === 'saida_concentrado') {
        carregarProdutosEstoque();
        mostrarMensagemEstoque(`Concentrado sugerido para ${marcaSelecionadaEstoque.nome}. Confira o produto e a quantidade.`, 'info');
      } else {
        mostrarMensagemEstoque(`${fabricaNome} · escolha a marca para começar.`, 'info');
      }
    },
    error: function(xhr) {
      $('#opcoes-marcas').html('<div class="col-12"><div class="alert alert-danger mb-0">Não foi possível carregar as marcas.</div></div>');
      $('#proximo-etapa-marca').prop('disabled', true);
      mostrarMensagemEstoque(mensagemErroEstoque(xhr, 'Não foi possível carregar as marcas desta fábrica.'), 'danger');
    }
  });
}

function renderizarOpcoesMarcas() {
  var html = '';
  $.each(marcasEstoque, function(i, marca) {
    var selecionada = marcaSelecionadaEstoque && Number(marca.id) === Number(marcaSelecionadaEstoque.id);
    html += `<div class="col-12 col-sm-6 col-xl-4"><button class="btn ${selecionada ? 'btn-primary' : 'btn-outline-primary'} escolher-marca w-100 h-100 p-3 text-start" type="button" data-id="${escaparEstoque(marca.id)}" aria-pressed="${selecionada ? 'true' : 'false'}"><span class="d-flex align-items-center gap-3"><span class="fs-3" aria-hidden="true"><i class="fas fa-tag"></i></span><span class="fw-semibold fs-5">${escaparEstoque(marca.nome)}</span></span></button></div>`;
  });
  $('#opcoes-marcas').html(html);
  $('#proximo-etapa-marca').prop('disabled', !marcaSelecionadaEstoque);
}

function carregarProdutosEstoque() {
  if (!marcaSelecionadaEstoque || carregandoProdutosEstoque) return;
  carregandoProdutosEstoque = true;
  produtoSelecionadoEstoque = null;
  produtosEstoque = [];
  $('#proximo-etapa-marca').prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1" aria-hidden="true"></i>Carregando produtos...');
  $('#opcoes-produtos').html('<div class="col-12 text-body-secondary" role="status">Carregando produtos...</div>');
  $.ajax({
    url: '/api/estoque/produtos',
    type: 'GET',
    dataType: 'json',
    data: { marca_id: marcaSelecionadaEstoque.id, operacao: operacaoEstoque },
    success: function(data) {
      if (!data || !Array.isArray(data.produtos)) {
        $('#opcoes-produtos').html('<div class="col-12"><div class="alert alert-danger mb-0">A Gestão Click retornou uma lista de produtos inválida.</div></div>');
        mostrarMensagemEstoque(data && data.message ? data.message : 'A Gestão Click retornou uma lista de produtos inválida.', 'danger');
        return;
      }
      produtosEstoque = data.produtos;
      $('#marca-escolhida-produto').text(marcaSelecionadaEstoque.nome);
      var saborSugerido = sugestaoConcentrado.get('sugestao_sabor');
      if (operacaoEstoque === 'saida_concentrado' && saborSugerido) {
        var nomeSabor = normalizarNomeSaborEstoque(saborSugerido, marcaSelecionadaEstoque.nome);
        produtoSelecionadoEstoque = produtosEstoque.find(function(produto) {
          var nomeProduto = normalizarNomeSaborEstoque(produto.nome, marcaSelecionadaEstoque.nome);
          return nomeProduto && nomeProduto === nomeSabor;
        }) || null;
      }
      if (!produtosEstoque.length) {
        $('#opcoes-produtos').html('<div class="col-12"><div class="alert alert-warning mb-0">Este grupo não possui produtos disponíveis.</div></div>');
        mostrarMensagemEstoque('Este grupo não possui produtos disponíveis.', 'warning');
      } else {
        renderizarOpcoesProdutos();
        mostrarMensagemEstoque(produtoSelecionadoEstoque ? 'Produto sugerido selecionado. Confira os dados antes de registrar.' : 'Produtos carregados. Escolha o produto.', 'info');
      }
      $('#historico-operacoes-estoque').addClass('d-none');
      mostrarEtapaEstoque(2);
    },
    error: function(xhr, status) {
      var mensagem = status === 'parsererror' ? 'A Gestão Click retornou uma resposta fora do formato JSON.' : mensagemErroEstoque(xhr, 'Não foi possível carregar os produtos no Gestão Click.');
      $('#opcoes-produtos').html(`<div class="col-12"><div class="alert alert-danger mb-0">${escaparEstoque(mensagem)}</div></div>`);
      mostrarMensagemEstoque(mensagem, 'danger');
    },
    complete: function() {
      carregandoProdutosEstoque = false;
      $('#proximo-etapa-marca').prop('disabled', !marcaSelecionadaEstoque).html('Próximo <i class="fas fa-arrow-right ms-1" aria-hidden="true"></i>');
    }
  });
}

function normalizarNomeSaborEstoque(nome, marcaNome) {
  var ignoradas = ['pacote', 'pacotes', 'concentrado', 'concentrados', 'sabor', 'grama', 'gramas', 'gram', 'grams', 'kg', 'kgs', 'g', 'ml', 'l', 'un', 'unidade', 'unidades', 'cx', 'caixa', 'caixas', 'pct', 'de', 'da', 'do', 'das', 'dos', 'ficticio', 'ficticia'];
  var marca = String(marcaNome || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim().split(/\s+/);
  return String(nome || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim().split(/\s+/)
    .filter(function(token) { return token && ignoradas.indexOf(token) === -1 && marca.indexOf(token) === -1 && !/^\d+$/.test(token) && !/^\d+(?:\.\d+)?(?:kg|kgs|g|gr|gramas?|ml|l|un|unidades?|cx|pct)$/.test(token); })
    .sort().join(' ');
}

function renderizarOpcoesProdutos() {
  var html = '';
  $.each(produtosEstoque, function(i, produto) {
    var selecionado = produtoSelecionadoEstoque && Number(produto.id) === Number(produtoSelecionadoEstoque.id);
    var saldo = Number(produto.estoque || 0);
    html += `<div class="col-12 col-sm-6 col-xl-4"><button class="btn ${selecionado ? 'btn-primary' : 'btn-outline-secondary'} escolher-produto w-100 h-100 p-3 text-start" type="button" data-id="${escaparEstoque(produto.id)}" aria-pressed="${selecionado ? 'true' : 'false'}"><span class="d-flex flex-column gap-2"><span class="fw-semibold fs-5">${escaparEstoque(produto.nome)}</span><span class="small ${selecionado ? '' : 'text-body-secondary'}">Saldo: ${saldo.toLocaleString('pt-BR')} · unidade do estoque</span></span></button></div>`;
  });
  $('#opcoes-produtos').html(html);
  $('#proximo-etapa-produto').prop('disabled', !produtoSelecionadoEstoque);
}

function mostrarEtapaEstoque(etapa) {
  $('.etapa-movimento').addClass('d-none').filter(`[data-etapa="${etapa}"]`).removeClass('d-none');
  var titulos = { 1: 'Escolha a marca', 2: 'Escolha o produto', 3: 'Informe a quantidade' };
  $('#etapa-titulo').text(`Etapa ${etapa} de 3 · ${titulos[etapa]}`);
  $('#etapa-progresso').css('width', `${(etapa / 3) * 100}%`).parent().attr('aria-valuenow', etapa);
}

$(document).on('click', '.escolher-marca', function() {
  var marcaId = Number($(this).data('id'));
  marcaSelecionadaEstoque = marcasEstoque.find(function(marca) { return Number(marca.id) === marcaId; }) || null;
  renderizarOpcoesMarcas();
});

$('#proximo-etapa-marca').on('click', carregarProdutosEstoque);

$(document).on('click', '.escolher-produto', function() {
  var produtoId = Number($(this).data('id'));
  produtoSelecionadoEstoque = produtosEstoque.find(function(produto) { return Number(produto.id) === produtoId; }) || null;
  renderizarOpcoesProdutos();
});

$('#proximo-etapa-produto').on('click', function() {
  if (!marcaSelecionadaEstoque || !produtoSelecionadoEstoque) return;
  var saldo = Number(produtoSelecionadoEstoque.estoque || 0);
  $('#produto-escolhido-resumo').text(`${marcaSelecionadaEstoque.nome} · ${produtoSelecionadoEstoque.nome}`);
  $('#saldo-produto').text(`Saldo atual no Gestão Click: ${saldo.toLocaleString('pt-BR')} · unidade do estoque.`);
  mostrarEtapaEstoque(3);
  $('#quantidade-estoque').trigger('focus');
});

$(document).on('click', '[data-voltar-etapa]', function() {
  mostrarEtapaEstoque(Number($(this).data('voltar-etapa')));
});

$('#form-movimento-estoque').on('submit', function(event) {
  event.preventDefault();
  if (!marcaSelecionadaEstoque || !produtoSelecionadoEstoque) return;
  var fotoCarrinho = fotoCapturadaCarrinho;
  if (operacaoEstoque === 'entrada_carrinho' && !fotoCarrinho) {
    mostrarMensagemEstoque('Tire uma foto do carrinho antes de registrar a entrada.', 'warning');
    $('#abrir-camera-carrinho').trigger('focus');
    return;
  }
  var botao = $('#salvar-movimento-estoque');
  var dados = new FormData();
  dados.append('operacao', operacaoEstoque);
  dados.append('marca_id', marcaSelecionadaEstoque.id);
  dados.append('produto_id', produtoSelecionadoEstoque.id);
  dados.append('quantidade', $('#quantidade-estoque').val());
  if (fotoCarrinho) dados.append('foto_carrinho', fotoCarrinho);
  botao.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1" aria-hidden="true"></i>Salvando...');
  $.ajax({
    url: '/api/estoque/movimentar',
    type: 'POST',
    dataType: 'json',
    data: dados,
    processData: false,
    contentType: false,
    success: function(data) {
      var quantidade = Number(data.quantidade);
      var quantidadeFormatada = operacaoEstoque === 'entrada_carrinho'
        ? `${quantidade.toLocaleString('pt-BR')} pacotes`
        : `${quantidade.toLocaleString('pt-BR')} g (${(quantidade / 1000).toLocaleString('pt-BR')} kg)`;
      var mensagem = `${data.message}: ${data.produto_nome} · ${quantidadeFormatada}`;
      if (operacaoEstoque === 'entrada_carrinho') {
        $.getJSON('/api/producao/painel')
          .done(function(painel) {
            mostrarResultadoMovimentoEstoque(true, mensagem, data.aviso_concentrado || null, data.itens_execucao || [], painel);
          })
          .fail(function() {
            mostrarResultadoMovimentoEstoque(true, mensagem, data.aviso_concentrado || null, data.itens_execucao || []);
          });
        return;
      }
      mostrarResultadoMovimentoEstoque(true, mensagem, data.aviso_concentrado || null, data.itens_execucao || []);
    },
    error: function(xhr) {
      mostrarResultadoMovimentoEstoque(false, mensagemErroEstoque(xhr, 'Não foi possível atualizar o estoque no Gestão Click.'));
    },
    complete: function() {
      botao.prop('disabled', false).html(operacaoEstoque === 'entrada_carrinho' ? '<i class="fas fa-check me-1" aria-hidden="true"></i>Registrar entrada' : '<i class="fas fa-arrow-up-from-bracket me-1" aria-hidden="true"></i>Registrar saída');
    }
  });
});

function carregarHistoricoEstoque() {
  $.ajax({
    url: '/api/estoque/historico',
    type: 'GET',
    dataType: 'json',
    data: { operacao: operacaoEstoque },
    success: function(data) {
      var movimentos = data && Array.isArray(data.movimentos) ? data.movimentos : [];
      var totaisProdutos = data && Array.isArray(data.totais_produtos) ? data.totais_produtos : [];
      $('#total-pacotes-hoje').text(Number(data && data.total_hoje || 0).toLocaleString('pt-BR'));
      var totaisHtml = '';
      $.each(totaisProdutos, function(i, item) {
        var unidade = operacaoEstoque === 'entrada_carrinho' ? ' pacotes' : '';
        totaisHtml += `<span class="d-block">${escaparEstoque(item.produto_nome)}: ${formatarQuantidadeEstoque(item.quantidade)}${unidade}</span>`;
      });
      $('#total-produtos-hoje').html(totaisHtml || 'Nenhum lançamento hoje.');
      if (operacaoEstoque !== 'entrada_carrinho') {
        var totalGramas = Number(data && data.total_hoje || 0);
        $('#conversao-total-hoje').text(`${(totalGramas / 1000).toLocaleString('pt-BR')} kg`);
      }
      var html = '';
      $.each(movimentos, function(i, item) {
        var total = item.total_produto_hoje;
        var quantidade = operacaoEstoque === 'entrada_carrinho' ? Number(item.quantidade).toLocaleString('pt-BR') : formatarQuantidadeEstoque(item.quantidade);
        var foto = operacaoEstoque === 'entrada_carrinho' && item.foto_url
          ? `<a href="${escaparEstoque(item.foto_url)}" target="_blank" rel="noopener">Ver foto</a>`
          : (operacaoEstoque === 'entrada_carrinho' ? '—' : '');
        html += operacaoEstoque === 'entrada_carrinho'
          ? `<tr><th scope="row">${escaparEstoque(item.produto_nome)}</th><td>${quantidade}</td><td>${foto}</td><td>${formatarQuantidadeEstoque(total)}</td><td>${escaparEstoque(item.usuario_nome)}</td><td>${escaparEstoque(item.registrado_em)}</td></tr>`
          : `<tr><th scope="row">${escaparEstoque(item.produto_nome)}</th><td>${quantidade}</td><td>${formatarQuantidadeEstoque(total)}</td><td>${escaparEstoque(item.usuario_nome)}</td><td>${escaparEstoque(item.registrado_em)}</td></tr>`;
      });
      $('#historico-estoque').html(html || '<tr><td colspan="5" class="text-center text-body-secondary py-4">Nenhum lançamento registrado.</td></tr>');
    },
    error: function() {
      $('#historico-estoque').html('<tr><td colspan="5" class="text-center text-body-secondary py-4">Não foi possível carregar o histórico.</td></tr>');
    }
  });
}
