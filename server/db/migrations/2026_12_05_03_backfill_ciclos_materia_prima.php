<?php
return ['up' => function (PDO $pdo): void {
  $pdo->beginTransaction();
  try {
    $limiteMovimentos = (int) $pdo->query('SELECT COALESCE(MAX(id),0) FROM estoque_movimentos')->fetchColumn();
    $existentes = array_fill_keys(
      array_map('intval', $pdo->query('SELECT inicio_movimento_id FROM estoque_ciclos_consumo')->fetchAll(PDO::FETCH_COLUMN)),
      true
    );

    $movimentos = $pdo->prepare("SELECT m.id,m.fabrica_id,m.marca_id,ma.nome AS marca_nome,m.operacao,m.produto_id,m.produto_nome,m.quantidade,m.registrado_em,
        LEAD(m.id) OVER (PARTITION BY m.fabrica_id,m.operacao,m.produto_id ORDER BY m.id) AS fim_movimento_id,
        LEAD(m.registrado_em) OVER (PARTITION BY m.fabrica_id,m.operacao,m.produto_id ORDER BY m.id) AS fim_em
      FROM estoque_movimentos m
      INNER JOIN marcas ma ON ma.id=m.marca_id
      WHERE m.operacao IN ('saida_concentrado','saida_bobina') AND m.id<=?
      ORDER BY m.id");
    $movimentos->execute([$limiteMovimentos]);

    $pacotesFechados = $pdo->prepare("SELECT p.marca_id,ma.nome AS marca_nome,p.produto_id,p.produto_nome,SUM(p.quantidade) AS quantidade
      FROM estoque_movimentos p
      INNER JOIN marcas ma ON ma.id=p.marca_id
      WHERE p.fabrica_id=? AND p.operacao='entrada_carrinho' AND p.id>? AND p.id<?
      GROUP BY p.marca_id,ma.nome,p.produto_id,p.produto_nome");
    $pacotesAbertos = $pdo->prepare("SELECT p.marca_id,ma.nome AS marca_nome,p.produto_id,p.produto_nome,SUM(p.quantidade) AS quantidade
      FROM estoque_movimentos p
      INNER JOIN marcas ma ON ma.id=p.marca_id
      WHERE p.fabrica_id=? AND p.operacao='entrada_carrinho' AND p.id>? AND p.id<=?
      GROUP BY p.marca_id,ma.nome,p.produto_id,p.produto_nome");
    $criarCiclo = $pdo->prepare('INSERT INTO estoque_ciclos_consumo (fabrica_id,materia_prima_tipo,materia_prima_id,materia_prima_nome,marca_id,marca_nome,inicio_movimento_id,fim_movimento_id,inicio_em,fim_em,materia_prima_usada_g,pacotes_produzidos,media_g_por_pacote) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $criarPacote = $pdo->prepare('INSERT INTO estoque_ciclo_pacotes (ciclo_id,marca_id,marca_nome,produto_id,produto_nome,quantidade) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE marca_nome=VALUES(marca_nome),produto_nome=VALUES(produto_nome),quantidade=quantidade+VALUES(quantidade)');

    while ($movimento = $movimentos->fetch(PDO::FETCH_ASSOC)) {
      $movimentoId = (int) $movimento['id'];
      if (isset($existentes[$movimentoId])) continue;

      $fimMovimentoId = $movimento['fim_movimento_id'] === null ? null : (int) $movimento['fim_movimento_id'];
      $tipo = $movimento['operacao'] === 'saida_bobina' ? 'bobina' : 'concentrado';
      if ($fimMovimentoId === null) {
        $pacotesAbertos->execute([(int) $movimento['fabrica_id'],$movimentoId,$limiteMovimentos]);
      } else {
        $pacotesFechados->execute([(int) $movimento['fabrica_id'],$movimentoId,$fimMovimentoId]);
      }

      $pacotes = $fimMovimentoId === null ? $pacotesAbertos->fetchAll(PDO::FETCH_ASSOC) : $pacotesFechados->fetchAll(PDO::FETCH_ASSOC);
      $totalPacotes = 0.0;
      foreach ($pacotes as $pacote) $totalPacotes += (float) $pacote['quantidade'];
      $materiaPrimaUsada = (float) $movimento['quantidade'];
      $media = $totalPacotes > 0 ? $materiaPrimaUsada / $totalPacotes : null;

      $criarCiclo->execute([
        (int) $movimento['fabrica_id'],
        $tipo,
        (string) $movimento['produto_id'],
        (string) $movimento['produto_nome'],
        (int) $movimento['marca_id'],
        (string) $movimento['marca_nome'],
        $movimentoId,
        $fimMovimentoId,
        $movimento['registrado_em'],
        $movimento['fim_em'],
        $materiaPrimaUsada,
        $totalPacotes,
        $media
      ]);
      $cicloId = (int) $pdo->lastInsertId();

      foreach ($pacotes as $pacote) {
        $criarPacote->execute([
          $cicloId,
          (int) $pacote['marca_id'],
          (string) $pacote['marca_nome'],
          (string) $pacote['produto_id'],
          (string) $pacote['produto_nome'],
          (float) $pacote['quantidade']
        ]);
      }
      $existentes[$movimentoId] = true;
    }

    $pdo->commit();
  } catch (Throwable $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    throw $error;
  }
}];
