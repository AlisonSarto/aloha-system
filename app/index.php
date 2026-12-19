<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="theme-color" content="#04aa6d">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
  <link rel="manifest" href="/manifest.json">
  <link rel="apple-touch-icon" href="/assets/imgs/pwa/icon-192.png">
  <link rel="icon" href="/favicon.ico">
  <title>Aloha System</title>
  <link rel="stylesheet" href="/libs/bootstrap/bootstrap.css">
  <link rel="stylesheet" href="/assets/css/design-system.css?v=20261219-4">
  <style>
    #layoutSidenav #layoutSidenav_content {
      height: calc(100vh - 56px);
      height: calc(100dvh - 56px);
      min-height: 0;
    }

    .sb-topbar-only #layoutSidenav #layoutSidenav_content {
      height: 100vh;
      height: 100dvh;
    }

    .sb-topbar-only #layoutSidenav #layoutSidenav_content {
      margin-left: 0;
      padding-left: 0;
      width: 100%;
    }
  </style>
</head>
<body>

  <main>

    <!-- Skeleton -->
    <div class="mt-4 container-fluid px-4" id="container-skeleton">

      <div>
        <div class="col-7 col-md-3">
          <div class="skeleton mb-3" style="height: 42px;"></div>
        </div>
      </div>

    </div>

    <!-- iFrame -->
    <iframe src="" class="w-100 h-100" style="display:none" title="Conteúdo do Aloha System" allow="camera"></iframe>

  </main>

  <script src="/libs/bootstrap/bootstrap.js"></script>
  <script src="/libs/font-aweresome/font-aweresome.js"></script>
  <script src="/libs/jquery/jquery.js"></script>
  <script src="/assets/js/navbar.js?v=20261219-4"></script>
  <script>
    if ('serviceWorker' in navigator) {
      window.addEventListener('load', function () {
        navigator.serviceWorker.register('/service-worker.js', { updateViaCache: 'none' }).catch(function (error) {
          console.warn('Não foi possível registrar o service worker.', error);
        });
      });
    }
  </script>
</body>
</html>
