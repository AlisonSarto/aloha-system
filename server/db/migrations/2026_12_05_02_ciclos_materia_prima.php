<?php
return ['up' => function (PDO $pdo): void {
  $pdo->exec("CREATE TABLE IF NOT EXISTS estoque_ciclos_consumo (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    fabrica_id INT NOT NULL,
    materia_prima_tipo ENUM('concentrado','bobina') NOT NULL,
    materia_prima_id VARCHAR(50) NOT NULL,
    materia_prima_nome VARCHAR(150) NOT NULL,
    marca_id INT NOT NULL,
    marca_nome VARCHAR(150) NOT NULL,
    inicio_movimento_id INT NOT NULL,
    fim_movimento_id INT NULL,
    inicio_em DATETIME NOT NULL,
    fim_em DATETIME NULL,
    materia_prima_usada_g DECIMAL(12,3) NOT NULL,
    pacotes_produzidos DECIMAL(12,3) NOT NULL DEFAULT 0,
    media_g_por_pacote DECIMAL(14,6) NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY ciclo_aberto_item (fabrica_id,materia_prima_tipo,materia_prima_id,fim_em),
    KEY ciclo_fabrica_inicio (fabrica_id,inicio_em),
    UNIQUE KEY ciclo_inicio_movimento (inicio_movimento_id),
    CONSTRAINT ciclo_consumo_fabrica_fk FOREIGN KEY (fabrica_id) REFERENCES fabricas(id) ON DELETE CASCADE,
    CONSTRAINT ciclo_consumo_marca_fk FOREIGN KEY (marca_id) REFERENCES marcas(id),
    CONSTRAINT ciclo_consumo_inicio_movimento_fk FOREIGN KEY (inicio_movimento_id) REFERENCES estoque_movimentos(id),
    CONSTRAINT ciclo_consumo_fim_movimento_fk FOREIGN KEY (fim_movimento_id) REFERENCES estoque_movimentos(id) ON DELETE SET NULL
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

  $pdo->exec("CREATE TABLE IF NOT EXISTS estoque_ciclo_pacotes (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    ciclo_id BIGINT NOT NULL,
    marca_id INT NOT NULL,
    marca_nome VARCHAR(150) NOT NULL,
    produto_id VARCHAR(50) NOT NULL,
    produto_nome VARCHAR(150) NOT NULL,
    quantidade DECIMAL(12,3) NOT NULL DEFAULT 0,
    UNIQUE KEY ciclo_pacote_sku (ciclo_id,marca_id,produto_id),
    CONSTRAINT ciclo_pacotes_ciclo_fk FOREIGN KEY (ciclo_id) REFERENCES estoque_ciclos_consumo(id) ON DELETE CASCADE,
    CONSTRAINT ciclo_pacotes_marca_fk FOREIGN KEY (marca_id) REFERENCES marcas(id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}];
