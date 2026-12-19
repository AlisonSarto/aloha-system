$(document).ready(function () {

  var script = document.createElement('script');
  fetch('/asset-version.php?path=' + encodeURIComponent('/assets/js/navigation.js'))
    .then(function (response) { return response.ok ? response.json() : null; })
    .then(function (data) {
      script.src = '/assets/js/navigation.js' + (data && data.version ? '?v=' + data.version : '');
      document.head.appendChild(script);
    });

  $('body').addClass('sb-nav-fixed');

  navbar = `
    <nav class="sb-topnav navbar navbar-expand navbar-dark bg-dark">

      <a href="/">
        <img src="/assets/imgs/logo.png" alt="Aloha System" class="mx-4" width="145">
      </a>

      __MENU_TOGGLE__

      <div class="aloha-shell-factory ms-auto me-3" id="fabrica-contexto" aria-label="Fábrica ativa"></div>

      <ul class="navbar-nav ms-auto ms-md-0 me-lg-4">
        <li class="nav-item dropdown">

          <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" role="button" data-bs-toggle="dropdown">
            <i class="far fa-circle-user fa-lg me-1"></i>
            <span class="d-none d-sm-block me-1 user-name"></span>
          </a>

          <ul class="dropdown-menu dropdown-menu-dark dropdown-menu-end">
            <li>
              <button type="button" class="dropdown-item fw-semibold">
                <i class="fas fa-user me-1"></i>
                <span class="user-name"></span>
              </button>
              <button type="button" class="dropdown-item fw-semibold" id="full-menu">
                <i class="fa-solid fa-expand me-1"></i>
                Tela Cheia
              </button>

              <a class="dropdown-item text-danger fw-semibold" id="exit-menu" href="/logout">
                <i class="fas fa-door-closed me-1"></i>
                Sair
              </a>
            </li>
          </ul>

        </li>
      </ul>

    </nav>
  `;

  $.ajax({
    url: '/api/navbar/?v=20261219-1',
    type: 'GET',
    cache: false,
    async: false,
    success: function (data) {
      navbarList = organizarNavegacaoAdmin(data.navbar);
      menuHabilitado = data.menu_habilitado !== false;
    },
    error: function (data) {
      status = data.responseJSON.status;
      if (status == 401) {
        window.location.href = '/logout';
      }else {
        console(data);
      }
    }
  });

  navbar = navbar.replace('__MENU_TOGGLE__', menuHabilitado ? '<button class="btn btn-link order-1 order-lg-0 me-2 me-lg-0" id="sidebarToggle" aria-label="Abrir menu"><i class="fas fa-bars"></i></button>' : '');
  if (!menuHabilitado) $('body').addClass('sb-topbar-only').removeClass('sb-sidenav-toggled');

  slidebar = menuHabilitado ? createList(navbarList) : '';

  main = $('main').html();

  if (!menuHabilitado) navbar = '';

  page = `

    ${navbar}

    <div id="layoutSidenav">

      ${menuHabilitado ? `<div id="slidebar">
        <nav class="sb-sidenav accordion sb-sidenav-dark" id="sidenavAccordion" aria-label="Navegação principal">
          <div class="sb-sidenav-menu">
            <div class="nav pt-4">
              <label class="aloha-nav-search" for="aloha-nav-filter"><i class="fas fa-magnifying-glass" aria-hidden="true"></i><input id="aloha-nav-filter" type="search" placeholder="Buscar página" autocomplete="off"><kbd>/</kbd></label>
              ${slidebar}
            </div>
          </div>
        </nav>
      </div>` : ''}

      <div id="layoutSidenav_content">
        ${main}
      </div>

    </div>

  `;

  $('body').html(page);

  $('img[src="/assets/imgs/logo.png"]').each(function () {
    var logo = this;
    fetch('/asset-version.php?path=' + encodeURIComponent('/assets/imgs/logo.png'))
      .then(function (response) { return response.ok ? response.json() : null; })
      .then(function (data) {
        if (data && data.version) logo.src = '/assets/imgs/logo.png?v=' + data.version;
      })
      .catch(function () {});
  });

  $('#aloha-nav-filter').on('input', function() {
    var query = $(this).val().trim().toLocaleLowerCase('pt-BR');
    $('#sidenavAccordion .navigation').each(function() {
      $(this).toggleClass('d-none', !!query && !$(this).text().trim().toLocaleLowerCase('pt-BR').includes(query));
    });
    $('#sidenavAccordion .collapse').each(function() {
      var hasMatch = $(this).find('.navigation:not(.d-none)').length > 0;
      $(this).toggleClass('d-none', !!query && !hasMatch);
      if (query && hasMatch) $(this).addClass('show');
    });
    $('#sidenavAccordion .nav-link:not(.navigation)').each(function() {
      var target = $(this).attr('data-bs-target');
      $(this).toggleClass('d-none', !!query && !$(target).find('.navigation:not(.d-none)').length);
    });
    $('#sidenavAccordion .sb-sidenav-menu-heading').each(function() {
      var items = $(this).nextUntil('.sb-sidenav-menu-heading');
      $(this).toggleClass('d-none', !!query && !items.find('.navigation:not(.d-none)').length && !items.filter('.navigation:not(.d-none)').length);
    });
  });
  $('#aloha-nav-filter').on('keydown', function(e) {
    if (e.key === 'Escape') $(this).val('').trigger('input').trigger('blur');
  });
  $(document).on('keydown', function(e) {
    if (e.key === '/' && !/INPUT|TEXTAREA|SELECT/.test(e.target.tagName)) {
      e.preventDefault(); $('#aloha-nav-filter').trigger('focus');
    }
  });

  if (menuHabilitado && localStorage.getItem('alohaSidebarToggled') === 'true') {
    $('body').addClass('sb-sidenav-toggled');
  } else if (menuHabilitado && localStorage.getItem('alohaSidebarToggled') === 'false') {
    $('body').removeClass('sb-sidenav-toggled');
  }

  carregarContextoFabrica();

  //? Puxa o nome do usuário logado e coloca no navbar
  $.ajax({
    url: '/api/login/profile',
    type: 'GET',
    success: function (data) {
      window.alohaProfile = data.profile;
      $('.user-name').html(data.profile.nome);
    },
    error: function (data) {
      console.log(data);
      $('.user-name').remove();
    }
  });

  //* Toggle
  $('#sidebarToggle').on('click', function(e) {
    e.preventDefault();
    $('body').toggleClass('sb-sidenav-toggled');
    localStorage.setItem('alohaSidebarToggled', $('body').hasClass('sb-sidenav-toggled') ? 'true' : 'false');

    $(document).on('click', function(e) {
      if ($(window).width() <= 991 && $('body').hasClass('sb-sidenav-toggled')) {
        if ($(e.target).closest('#layoutSidenav_content').length === 1 || $(e.target).closest('.navigation').length === 1) {
          $('body').removeClass('sb-sidenav-toggled');
          localStorage.setItem('alohaSidebarToggled', 'false');
        }
      }
    });

  });

  //? Hover no btn Exit
  $('#exit-menu').on('mouseenter', function() {
    $(this).find($('.fa-door-closed')).removeClass('fa-door-closed').addClass('fa-door-open');
  }).on('mouseleave', function() {
    $(this).find($('.fa-door-open')).removeClass('fa-door-open').addClass('fa-door-closed');
  });

  //? Full Screen
  let fullScreen = false;
  $('#full-menu').on('click', function() {
    if (!fullScreen) {
      document.documentElement.requestFullscreen();
      fullScreen = true;
      $(this).find($('.fa-expand')).removeClass('fa-expand').addClass('fa-compress');
    } else {
      document.exitFullscreen();
      fullScreen = false;
      $(this).find($('.fa-compress')).removeClass('fa-compress').addClass('fa-expand');
    }
  });

});

function installOperatorToolbar() {
  var frame = $('iframe')[0];
  var frameBody = frame && frame.contentDocument && frame.contentDocument.body;
  if (!frameBody || frameBody.querySelector('.aloha-operator-tools')) return;

  frameBody.insertAdjacentHTML('afterbegin', `
    <div class="aloha-operator-tools" role="region" aria-label="Controles do gerente">
      <span class="aloha-operator-name"></span>
      <div id="fabrica-contexto" class="aloha-operator-factory"></div>
      <button type="button" class="btn btn-light btn-sm" id="manager-fullscreen" aria-label="Ativar tela cheia"><i class="fas fa-expand" aria-hidden="true"></i></button>
      <a class="btn btn-light btn-sm" href="/logout" target="_top" aria-label="Sair"><i class="fas fa-right-from-bracket" aria-hidden="true"></i></a>
    </div>
  `);

  if (window.alohaProfile) {
    $(frame.contentDocument).find('.aloha-operator-name').text(window.alohaProfile.nome || 'Gerente');
  } else {
    $.ajax({
      url: '/api/login/profile',
      type: 'GET',
      success: function(data) {
        window.alohaProfile = data.profile;
        $(frame.contentDocument).find('.aloha-operator-name').text(data.profile.nome || 'Gerente');
      }
    });
  }

  $(frame.contentDocument).on('click', '#manager-fullscreen', function() {
    var root = window.parent.document.documentElement;
    if (!window.parent.document.fullscreenElement) {
      root.requestFullscreen();
    } else {
      window.parent.document.exitFullscreen();
    }
  });
  $(frame.contentDocument).on('change', '#contexto-fabrica', function() {
    carregarContextoFabrica($(this).val());
  });
  carregarContextoFabrica();
}

function carregarContextoFabrica(fabricaId) {
  var dados = {};
  if (fabricaId) dados.fabrica_id = fabricaId;
  $.ajax({
    url: '/api/fabricas/context',
    type: 'GET',
    data: dados,
    success: function(data) {

      var fabricas = data.fabricas || [];
      if (!fabricas.length) return;

      var html = `
        <div class="d-flex align-items-center text-uppercase small fw-semibold text-secondary border-bottom border-secondary pb-2 mb-3">
          <i class="fas fa-industry me-2" aria-hidden="true"></i>
          Fábrica ativa
        </div>
        <label class="form-label small fw-semibold mb-1" for="contexto-fabrica">Selecione uma fábrica</label>
        <select class="form-select form-select-sm bg-dark text-light border-secondary w-100" id="contexto-fabrica" aria-label="Fábrica ativa">
      `;
      $.each(fabricas, function(i, fabrica) {
        var selected = Number(fabrica.id) === Number(data.fabrica_id) ? 'selected' : '';
        html += `<option value="${fabrica.id}" ${selected}>${escaparContexto(fabrica.nome)}</option>`;
      });
      html += `
        </select>
      `;
      var context = $('.sb-topnav').length
        ? $('#fabrica-contexto')
        : $('iframe').contents().find('#fabrica-contexto');
      context.html(html);
    }
  });
}

function escaparContexto(texto) {
  return $('<div>').text(texto == null ? '' : texto).html();
}

$(document).on('change', '#contexto-fabrica', function() {
  carregarContextoFabrica($(this).val());
});

//* Funções
function createList(pages) {

  var list = '';

  for (var i = 0; i < pages.length; i++) {

    var page = pages[i];

    if (page.type == 'header') {
      list += `<div class="sb-sidenav-menu-heading">${page.title}</div>`;
    } else if (page.type == 'link') {
      list += `
        <a class="nav-link navigation" href="/app/?${page.path}">
          <div class="sb-nav-link-icon"><i class="fas fa-${page.icon}"></i></div>
          ${page.title}
        </a>
      `;
    }else if (page.type == 'collapse') {
      list += `
        <a class="nav-link collapsed" href="#" data-bs-toggle="collapse" data-bs-target="#collapse${i}">
          <div class="sb-nav-link-icon"><i class="fas fa-${page.icon}"></i></div>
          ${page.title}
          <div class="sb-sidenav-collapse-arrow"><i class="fas fa-angle-down"></i></div>
        </a>
        <div class="collapse" id="collapse${i}" aria-labelledby="heading${i}" data-bs-parent="#sidenavAccordion">
          <nav class="sb-sidenav-menu-nested nav">
            ${createList(page.pages)}
          </nav>
        </div>
      `;
    }
  }

  return list;
}

function organizarNavegacaoAdmin(items) {
  var paginas = {};
  function mapear(pages) {
    (pages || []).forEach(function(page) {
      if (page.type === 'link') paginas[page.path] = page;
      if (page.pages) mapear(page.pages);
    });
  }
  mapear(items);

  // Full admin navigation has all of these routes. Keep setup-pending and
  // permission-scoped menus in the shape supplied by the existing API.
  if (!paginas['producao-analise'] || !paginas.usuarios || !paginas.cargos || !paginas.fabricas || !paginas.marcas) return items;

  return [
    { type: 'header', title: 'ACOMPANHAMENTO' },
    paginas.dashboard,
    paginas['producao-analise'],
    paginas['producao-alerta-imediato'],
    { type: 'header', title: 'PRODUÇÃO' },
    { type: 'collapse', title: 'Planejamento', icon: 'gears', pages: [
      paginas['producao-turnos'], paginas['producao-metas'], paginas['producao-objetivos']
    ].filter(Boolean) },
    { type: 'collapse', title: 'Comunicações', icon: 'comments', pages: [
      paginas['producao-alertas'], paginas['producao-webhook']
    ].filter(Boolean) },
    { type: 'header', title: 'ACESSO' },
    { type: 'collapse', title: 'Pessoas e permissões', icon: 'user', pages: [paginas.usuarios, paginas.cargos] },
    { type: 'header', title: 'ESTRUTURA' },
    paginas.fabricas,
    paginas.marcas,
    paginas['fabricas/loja']
  ].filter(Boolean);
}
