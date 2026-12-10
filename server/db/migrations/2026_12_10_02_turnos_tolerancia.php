<?php
return ['up' => function (PDO $pdo): void {
  $pdo->exec('ALTER TABLE producao_turnos ADD COLUMN tolerancia_minutos SMALLINT UNSIGNED NOT NULL DEFAULT 30');
}];
