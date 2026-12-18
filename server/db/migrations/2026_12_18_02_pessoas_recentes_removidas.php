<?php
return ['up' => function (PDO $pdo): void {
  $pdo->exec("CREATE TABLE IF NOT EXISTS producao_pessoas_recentes_removidas (
    gerente_id INT NOT NULL,
    turno_id INT NOT NULL,
    pessoa_id INT NOT NULL,
    removido_em DATETIME NOT NULL,
    PRIMARY KEY (gerente_id, turno_id, pessoa_id),
    CONSTRAINT pessoas_recentes_gerente_fk FOREIGN KEY (gerente_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    CONSTRAINT pessoas_recentes_turno_fk FOREIGN KEY (turno_id) REFERENCES producao_turnos(id) ON DELETE CASCADE,
    CONSTRAINT pessoas_recentes_pessoa_fk FOREIGN KEY (pessoa_id) REFERENCES producao_pessoas(id) ON DELETE CASCADE
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}];
