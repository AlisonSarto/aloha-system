<?php
return ['up' => function (PDO $pdo): void {
  $pdo->exec("ALTER TABLE producao_objetivos
    ADD COLUMN arquivado_em DATETIME NULL AFTER encerrado_em,
    ADD COLUMN arquivado_por INT NULL AFTER arquivado_em,
    ADD KEY objetivos_fabrica_arquivados (fabrica_id, arquivado_em),
    ADD CONSTRAINT objetivos_arquivador_fk FOREIGN KEY (arquivado_por) REFERENCES usuarios(id)");
}];
