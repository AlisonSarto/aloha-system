<?php
return ['up' => function (PDO $pdo): void {
  $pdo->exec("CREATE TABLE IF NOT EXISTS producao_metas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    fabrica_id INT NOT NULL,
    colaboradores INT NOT NULL,
    pacotes_por_hora DECIMAL(10,2) NOT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY meta_fabrica_equipe (fabrica_id, colaboradores),
    CONSTRAINT metas_fabrica_fk FOREIGN KEY (fabrica_id) REFERENCES fabricas(id) ON DELETE CASCADE
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}];
