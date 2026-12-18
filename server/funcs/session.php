<?php

  // Keep browser and server-side session data for one year unless the user logs out.
  $sessionLifetime = 31536000;
  ini_set('session.gc_maxlifetime', (string) $sessionLifetime);

  $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
  session_set_cookie_params([
    'lifetime' => $sessionLifetime,
    'path' => '/',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
  ]);

  session_start();

?>
