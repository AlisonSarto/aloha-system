$(document).ready(function () {

  if (location.href.indexOf('/?') > -1) {

    url = location.href.split('/?')[1];
    url = '/app/pages/' + url;
    
    iframe(url);

  }else {
    //? Se não existir, clica no primeiro link
    if ($('body').hasClass('sb-topbar-only')) {
      iframe('/app/pages/estoque');
    } else {
      $('a.navigation').first().click();
    }
  }

});

//* Offline
window.addEventListener('offline', function () {
  $('iframe').hide();
  $('#container-skeleton').hide();
  $('body').html(`
    <div class="mx-3">
      <div class="alert alert-danger text-center rounded-0 rounded-bottom" role="alert">
        <i class="fas fa-exclamation-triangle"></i> Você está offline!
      </div>
    </div>
  `);
});

//* Online
window.addEventListener('online', function () {
  location.reload();
});

$('a.navigation').click(function (e) {

  e.preventDefault();
  url = $(this).attr('href');
  url = url.split('/?')[1];
  url = '/app/pages/' + url;

  iframe(url);

});

window.onpopstate = function () {
  
  if (location.href.indexOf('/?') > -1) {

    url = location.href.split('/?')[1];
    url = '/app/pages/' + url;

    iframe(url);

  }else {
    history.pushState(null, null, '/');
    location.reload();
  }

};

function iframe(url) {
  
  $('iframe').hide();
  $('#container-skeleton').show();

  $('body').prepend(`
    <div class="progress rounded-0 bg-dark fixed-top" style="height: 3px; z-index:9999">
      <div class="progress-bar bg-success"></div>
    </div>
  `);

  //? Barra de progresso
  progress = 1;
  $('.progress-bar').css('width', progress + '%');
  var interval = setInterval(() => {
    if (progress >= 100) {
      clearInterval(interval);
    }
    progress += 10;
    $('.progress-bar').css('width', progress + '%');
  }, 600);

  //? Verifica se a url existe no menu
  link = url.replace('/pages/', '/?');
  var rotaMenu = link.split('?').slice(0, 2).join('?');
  if (url === '/app/pages/producao-admin') {
    // Keep the old entry route useful by taking administrators to its successor.
    url = '/app/pages/producao-turnos';
    rotaMenu = '/app/?producao-turnos';
  }
  var rotaOperacionalGerente = $('body').hasClass('sb-topbar-only') && /^\/app\/pages\/estoque(?:\/|$)/.test(url);
  if ($(`a.navigation[href='${rotaMenu}']`).length == 0 && !rotaOperacionalGerente) {

    //? Se não existir, clica no primeiro link
    $('a.navigation').first().click();

    return;
  }

  // Keep the current section visible in the reorganized admin navigation.
  $('a.navigation').removeClass('active').removeAttr('aria-current');
  var activeLink = $(`a.navigation[href='${rotaMenu}']`).addClass('active').attr('aria-current', 'page');
  var activeGroup = activeLink.closest('.collapse');
  if (activeGroup.length) {
    activeGroup.addClass('show').prev('[data-bs-toggle="collapse"]').removeClass('collapsed').attr('aria-expanded', 'true');
  }

  var pagina = url.replace('/app/pages/', '').replace(/\/$/, '');
  var paginasComIndice = ['fabricas', 'marcas', 'usuarios', 'cargos', 'estoque'];
  var urlIframe = url;
  if (paginasComIndice.indexOf(pagina) !== -1 && urlIframe.slice(-1) !== '/') urlIframe += '/';

  urlIframe += (urlIframe.indexOf('?') === -1 ? '?' : '&') + 'v=20261114-3';

  $('iframe').attr('src', urlIframe);

  url = url.replace('pages/', '');
  url = url.replace('app/', 'app/?');

  history.pushState(null, null, url);

  //? Verifica se o frame foi carregada
  $('iframe').on('load', function () {

    clearInterval(interval);
    $('.progress-bar').css('width', '100%');
    setTimeout(() => {
      $('.progress').remove();
    }, 750);

    $('#container-skeleton').hide();
    $('iframe').show();

    var title = $('iframe').contents().find('title').text();
    $('title').text(title);
    if ($('body').hasClass('sb-topbar-only') && typeof installOperatorToolbar === 'function') {
      installOperatorToolbar();
    }

  });

}
