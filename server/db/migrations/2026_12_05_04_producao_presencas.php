<?php
return ['up' => function (PDO $pdo): void {
  $pdo->exec("CREATE TABLE IF NOT EXISTS producao_execucao_presencas (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    execucao_id BIGINT NOT NULL,
    pessoa_id INT NOT NULL,
    inicio DATETIME NOT NULL,
    fim DATETIME NULL,
    KEY presencas_execucao_intervalo (execucao_id, inicio, fim),
    KEY presencas_pessoa_intervalo (pessoa_id, inicio, fim),
    CONSTRAINT presencas_execucao_fk FOREIGN KEY (execucao_id) REFERENCES producao_execucoes(id) ON DELETE CASCADE,
    CONSTRAINT presencas_pessoa_fk FOREIGN KEY (pessoa_id) REFERENCES producao_pessoas(id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

  // Current active runs begin accruing precise presence intervals from deployment onward.
  // Older completed runs cannot be reconstructed reliably from the previous presence flag.
  $people = $pdo->query("SELECT e.id AS execucao_id, ep.pessoa_id
    FROM producao_execucoes e
    JOIN producao_execucao_pessoas ep ON ep.execucao_id=e.id AND ep.presente=1
    WHERE e.status='ativa'")->fetchAll(PDO::FETCH_ASSOC);
  $hasOpen = $pdo->prepare('SELECT id FROM producao_execucao_presencas WHERE execucao_id=? AND pessoa_id=? AND fim IS NULL LIMIT 1');
  $insert = $pdo->prepare('INSERT INTO producao_execucao_presencas (execucao_id,pessoa_id,inicio,fim) VALUES (?,?,NOW(),NULL)');
  foreach ($people as $person) {
    $hasOpen->execute([(int)$person['execucao_id'], (int)$person['pessoa_id']]);
    if (!$hasOpen->fetchColumn()) {
      $insert->execute([(int)$person['execucao_id'], (int)$person['pessoa_id']]);
    }
  }
}];
