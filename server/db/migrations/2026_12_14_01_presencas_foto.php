<?php
return ['up' => function (PDO $pdo): void {
  $foto = $pdo->query("SHOW COLUMNS FROM producao_execucao_presencas LIKE 'caminho_foto'")->fetch(PDO::FETCH_ASSOC);
  if (!$foto) {
    $pdo->exec('ALTER TABLE producao_execucao_presencas ADD COLUMN caminho_foto VARCHAR(255) NULL AFTER fim');
  }
  $inicio = $pdo->query("SHOW COLUMNS FROM producao_execucao_presencas LIKE 'inicio'")->fetch(PDO::FETCH_ASSOC);
  if ($inicio && $inicio['Null'] !== 'YES') {
    $pdo->exec('ALTER TABLE producao_execucao_presencas MODIFY inicio DATETIME NULL');
  }
}];
