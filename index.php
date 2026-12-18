<?php

  include $_SERVER['DOCUMENT_ROOT'].'/server/funcs/env.php';

  include_once $_SERVER['DOCUMENT_ROOT'].'/server/funcs/session.php';

  if (isset($_SESSION['email']) || env('ALOHA_ACCESS') === 'false') {

    header("Location: /app");
    exit;

  }else {
    header('Location: /logout');
    exit;
  }

?>
