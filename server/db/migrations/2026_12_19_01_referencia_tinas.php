<?php
return ['up' => function (PDO $pdo): void {
  $pdo->exec("ALTER TABLE producao_objetivos
    ADD COLUMN referencia_tinas_manual DECIMAL(8,1) NULL DEFAULT NULL AFTER meta_pacotes");
}];
