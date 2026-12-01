<?php
return ['up' => function (PDO $pdo): void {
  $pdo->exec("CREATE TABLE IF NOT EXISTS producao_pessoas (
    id INT AUTO_INCREMENT PRIMARY KEY, fabrica_id INT NOT NULL, nome VARCHAR(120) NOT NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1, criado_em DATETIME NOT NULL,
    KEY pessoas_fabrica (fabrica_id, ativo),
    CONSTRAINT pessoas_fabrica_fk FOREIGN KEY (fabrica_id) REFERENCES fabricas(id) ON DELETE CASCADE
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  $pdo->exec("CREATE TABLE IF NOT EXISTS producao_turnos (
    id INT AUTO_INCREMENT PRIMARY KEY, fabrica_id INT NOT NULL, nome VARCHAR(100) NOT NULL,
    gerente_id INT NOT NULL, inicio TIME NOT NULL, fim TIME NOT NULL,
    almoco_inicio TIME NULL, almoco_fim TIME NULL, ativo TINYINT(1) NOT NULL DEFAULT 1,
    criado_em DATETIME NOT NULL,
    KEY turnos_fabrica (fabrica_id, ativo),
    CONSTRAINT turnos_fabrica_fk FOREIGN KEY (fabrica_id) REFERENCES fabricas(id) ON DELETE CASCADE
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  $pdo->exec("CREATE TABLE IF NOT EXISTS producao_turno_pessoas (
    turno_id INT NOT NULL, pessoa_id INT NOT NULL, PRIMARY KEY (turno_id, pessoa_id),
    CONSTRAINT turno_pessoas_turno_fk FOREIGN KEY (turno_id) REFERENCES producao_turnos(id) ON DELETE CASCADE,
    CONSTRAINT turno_pessoas_pessoa_fk FOREIGN KEY (pessoa_id) REFERENCES producao_pessoas(id) ON DELETE CASCADE
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  $pdo->exec("CREATE TABLE IF NOT EXISTS producao_execucoes (
    id BIGINT AUTO_INCREMENT PRIMARY KEY, turno_id INT NOT NULL, fabrica_id INT NOT NULL,
    gerente_id INT NOT NULL, inicio DATETIME NOT NULL, fim DATETIME NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'ativa', ultima_cor VARCHAR(7) NULL, almoco_ignorado TINYINT(1) NOT NULL DEFAULT 0,
    KEY exec_fabrica_status (fabrica_id, status), KEY exec_turno_inicio (turno_id, inicio),
    CONSTRAINT exec_turno_fk FOREIGN KEY (turno_id) REFERENCES producao_turnos(id),
    CONSTRAINT exec_fabrica_fk FOREIGN KEY (fabrica_id) REFERENCES fabricas(id) ON DELETE CASCADE
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  $pdo->exec("CREATE TABLE IF NOT EXISTS producao_execucao_pessoas (
    execucao_id BIGINT NOT NULL, pessoa_id INT NOT NULL, presente TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (execucao_id, pessoa_id),
    CONSTRAINT exec_pessoas_exec_fk FOREIGN KEY (execucao_id) REFERENCES producao_execucoes(id) ON DELETE CASCADE,
    CONSTRAINT exec_pessoas_pessoa_fk FOREIGN KEY (pessoa_id) REFERENCES producao_pessoas(id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  $pdo->exec("CREATE TABLE IF NOT EXISTS producao_eventos (
    id BIGINT AUTO_INCREMENT PRIMARY KEY, execucao_id BIGINT NOT NULL, movimento_id INT NULL, tipo VARCHAR(50) NOT NULL,
    titulo VARCHAR(180) NOT NULL, detalhes TEXT NULL, ocorrido_em DATETIME NOT NULL,
    automatico TINYINT(1) NOT NULL DEFAULT 0, chave_idempotencia VARCHAR(190) NULL,
    UNIQUE KEY evento_idempotencia (chave_idempotencia), KEY eventos_exec_data (execucao_id, ocorrido_em),
    CONSTRAINT eventos_exec_fk FOREIGN KEY (execucao_id) REFERENCES producao_execucoes(id) ON DELETE CASCADE,
    CONSTRAINT eventos_movimento_fk FOREIGN KEY (movimento_id) REFERENCES estoque_movimentos(id) ON DELETE SET NULL
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  $pdo->exec("CREATE TABLE IF NOT EXISTS producao_produto_cores (
    marca_id INT NOT NULL, produto_id VARCHAR(50) NOT NULL, produto_nome VARCHAR(150) NOT NULL,
    cor VARCHAR(7) NOT NULL DEFAULT '#0d6efd', PRIMARY KEY (marca_id, produto_id),
    CONSTRAINT produto_cores_marca_fk FOREIGN KEY (marca_id) REFERENCES marcas(id) ON DELETE CASCADE
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  $pdo->exec("CREATE TABLE IF NOT EXISTS producao_alertas (
    id INT AUTO_INCREMENT PRIMARY KEY, fabrica_id INT NOT NULL, codigo VARCHAR(40) NULL,
    titulo VARCHAR(120) NOT NULL, mensagem VARCHAR(500) NOT NULL, tipo VARCHAR(20) NOT NULL,
    habilitado TINYINT(1) NOT NULL DEFAULT 1, minuto_tolerancia INT NOT NULL DEFAULT 0,
    minutos_resposta INT NOT NULL DEFAULT 10, horario TIME NULL, recorrencia VARCHAR(20) NOT NULL DEFAULT 'diaria',
    alvo_automatico VARCHAR(30) NULL, chave_sistema TINYINT(1) NOT NULL DEFAULT 0,
    UNIQUE KEY alerta_sistema (fabrica_id, codigo), KEY alertas_fabrica (fabrica_id, habilitado),
    CONSTRAINT alertas_fabrica_fk FOREIGN KEY (fabrica_id) REFERENCES fabricas(id) ON DELETE CASCADE
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  $pdo->exec("CREATE TABLE IF NOT EXISTS producao_alerta_ocorrencias (
    id BIGINT AUTO_INCREMENT PRIMARY KEY, alerta_id INT NOT NULL, execucao_id BIGINT NULL,
    chave_ocorrencia VARCHAR(190) NOT NULL UNIQUE, estado VARCHAR(20) NOT NULL DEFAULT 'pendente',
    criado_em DATETIME NOT NULL, notificar_em DATETIME NOT NULL, vence_em DATETIME NOT NULL, respondido_em DATETIME NULL,
    resposta VARCHAR(40) NULL,
    CONSTRAINT alerta_oc_alerta_fk FOREIGN KEY (alerta_id) REFERENCES producao_alertas(id) ON DELETE CASCADE,
    CONSTRAINT alerta_oc_exec_fk FOREIGN KEY (execucao_id) REFERENCES producao_execucoes(id) ON DELETE SET NULL
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  $pdo->exec("ALTER TABLE estoque_movimentos ADD COLUMN execucao_id BIGINT NULL, ADD COLUMN cor_produto VARCHAR(7) NULL, ADD KEY movimento_execucao (execucao_id), ADD CONSTRAINT movimento_execucao_fk FOREIGN KEY (execucao_id) REFERENCES producao_execucoes(id) ON DELETE SET NULL");
  $stmt = $pdo->prepare("INSERT INTO producao_alertas (fabrica_id, codigo, titulo, mensagem, tipo, minuto_tolerancia, minutos_resposta, alvo_automatico, chave_sistema) SELECT id, 'almoco', 'Pausa para almoço', 'O horário programado para o almoço chegou. Escolha iniciar, adiar ou informar que hoje não haverá almoço.', 'pausa', 10, 10, 'iniciar_almoco', 1 FROM fabricas");
  $stmt->execute();
  $stmt = $pdo->prepare("INSERT INTO producao_alertas (fabrica_id, codigo, titulo, mensagem, tipo, minuto_tolerancia, minutos_resposta, alvo_automatico, chave_sistema) SELECT id, 'fim_almoco', 'Fim do almoço', 'O horário de retorno do almoço chegou. Confirme que voltou à produção.', 'retorno', 0, 10, 'retornar', 1 FROM fabricas");
  $stmt->execute();
  $pdo->exec("INSERT INTO producao_alertas (fabrica_id, codigo, titulo, mensagem, tipo, minuto_tolerancia, minutos_resposta, alvo_automatico, chave_sistema) SELECT id, 'fim_turno', 'Encerramento do turno', 'O horário do turno terminou. Confirme o encerramento da produção.', 'fim', 0, 10, 'encerrar_turno', 1 FROM fabricas");
}];
