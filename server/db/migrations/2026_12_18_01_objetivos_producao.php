<?php
return ['up' => function (PDO $pdo): void {
  $pdo->exec("CREATE TABLE producao_objetivos (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    fabrica_id INT NOT NULL,
    marca_id INT NOT NULL,
    produto_id VARCHAR(50) NOT NULL,
    produto_nome VARCHAR(150) NOT NULL,
    movimento_inicial_id INT NOT NULL DEFAULT 0,
    movimento_final_id INT NULL,
    meta_pacotes DECIMAL(12,3) NULL,
    status ENUM('ativo','concluido','incompleto','cancelado','substituido') NOT NULL DEFAULT 'ativo',
    criado_por INT NOT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    encerrado_por INT NULL,
    encerrado_em DATETIME NULL,
    KEY objetivos_fabrica_status (fabrica_id,status),
    KEY objetivos_produto (fabrica_id,marca_id,produto_id),
    CONSTRAINT objetivos_fabrica_fk FOREIGN KEY (fabrica_id) REFERENCES fabricas(id) ON DELETE CASCADE,
    CONSTRAINT objetivos_marca_fk FOREIGN KEY (marca_id) REFERENCES marcas(id),
    CONSTRAINT objetivos_criador_fk FOREIGN KEY (criado_por) REFERENCES usuarios(id),
    CONSTRAINT objetivos_encerrador_fk FOREIGN KEY (encerrado_por) REFERENCES usuarios(id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  $pdo->exec("CREATE TABLE producao_objetivo_ajustes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    objetivo_id BIGINT UNSIGNED NOT NULL,
    quantidade DECIMAL(12,3) NOT NULL,
    motivo VARCHAR(500) NOT NULL,
    usuario_id INT NOT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY objetivo_ajustes (objetivo_id,criado_em),
    CONSTRAINT objetivo_ajustes_objetivo_fk FOREIGN KEY (objetivo_id) REFERENCES producao_objetivos(id) ON DELETE CASCADE,
    CONSTRAINT objetivo_ajustes_usuario_fk FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}];
