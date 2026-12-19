<?php
include $_SERVER['DOCUMENT_ROOT'].'/server/funcs/access.php';access('fabricas','visualizar');fabricaExigirAdmin();
header('Location: /app/?producao-turnos', true, 302);
exit;
