<?php
return ['up' => function (PDO $pdo): void {
  $pdo->exec("CREATE TABLE IF NOT EXISTS producao_fotos_validade (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    execucao_id BIGINT NOT NULL,
    fabrica_id INT NOT NULL,
    gerente_id INT NOT NULL,
    previsto_em DATETIME NOT NULL,
    capturado_em DATETIME NULL,
    caminho_foto VARCHAR(255) NULL,
    evento_id BIGINT NULL,
    criado_em DATETIME NOT NULL,
    UNIQUE KEY foto_validade_hora (execucao_id, previsto_em),
    UNIQUE KEY foto_validade_evento (evento_id),
    KEY foto_validade_fabrica_data (fabrica_id, previsto_em),
    CONSTRAINT foto_validade_exec_fk FOREIGN KEY (execucao_id) REFERENCES producao_execucoes(id) ON DELETE CASCADE,
    CONSTRAINT foto_validade_fabrica_fk FOREIGN KEY (fabrica_id) REFERENCES fabricas(id) ON DELETE CASCADE,
    CONSTRAINT foto_validade_gerente_fk FOREIGN KEY (gerente_id) REFERENCES usuarios(id),
    CONSTRAINT foto_validade_evento_fk FOREIGN KEY (evento_id) REFERENCES producao_eventos(id) ON DELETE SET NULL
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}];
