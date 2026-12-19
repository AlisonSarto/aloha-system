<?php
return ['up' => function (PDO $pdo): void {
  $pdo->exec("ALTER TABLE producao_objetivos
    ADD COLUMN prioridade INT NOT NULL DEFAULT 0 AFTER meta_pacotes");

  $pdo->exec("WITH ranked AS (
    SELECT id, ROW_NUMBER() OVER (
      PARTITION BY fabrica_id
      ORDER BY (status='ativo') DESC, criado_em DESC, id DESC
    ) AS posicao
    FROM producao_objetivos
  )
  UPDATE producao_objetivos o
  JOIN ranked r ON r.id=o.id
  SET o.prioridade=r.posicao");
}];
