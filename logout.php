<?php
  include_once $_SERVER['DOCUMENT_ROOT'].'/server/funcs/session.php';
  session_unset();
  session_destroy();

  $cookieParams = session_get_cookie_params();
  setcookie(session_name(), '', [
    'expires' => time() - 42000,
    'path' => $cookieParams['path'],
    'domain' => $cookieParams['domain'],
    'secure' => $cookieParams['secure'],
    'httponly' => $cookieParams['httponly'],
    'samesite' => $cookieParams['samesite'],
  ]);
  header("Location: /login");
?>
