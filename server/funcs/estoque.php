<?php

  function estoqueFabricaAtual($conn) {
    $usuarioId = (int) ($_SESSION['id'] ?? 0);
    if ($usuarioId < 1) send(['status' => 401, 'message' => 'Faça login para acessar o estoque']);

    $fabricaId = (int) ($_SESSION['fabrica_id'] ?? 0);
    if ($fabricaId < 1 && fabricaAdmin()) {
      $res = $conn->query('SELECT id FROM fabricas ORDER BY id LIMIT 1');
      $fabrica = $res ? $res->fetch_assoc() : null;
      $fabricaId = (int) ($fabrica['id'] ?? 0);
    }
    if ($fabricaId < 1) send(['status' => 403, 'message' => 'Selecione uma fábrica associada ao usuário']);

    $fabrica = fabricaCarregar($conn, $fabricaId, fabricaAdmin() ? null : $usuarioId);
    if (!$fabrica) send(['status' => 403, 'message' => 'Você não tem acesso a esta fábrica']);
    $_SESSION['fabrica_id'] = $fabricaId;
    return $fabrica;
  }

  function estoqueCategoria($operacao) {
    $categorias = [
      'entrada_carrinho' => 'pacotes',
      'saida_concentrado' => 'concentrados',
      'saida_bobina' => 'bobinas'
    ];
    return $categorias[$operacao] ?? null;
  }

  function estoqueTextoNormalizar(string $nome): string {
    $texto = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nome) ?: $nome;
    $texto = strtolower($texto);
    return trim(preg_replace('/[^a-z0-9]+/', ' ', $texto));
  }

  function estoqueSaborNormalizar(string $nome, string $marcaNome = ''): string {
    $texto = estoqueTextoNormalizar($nome);
    $marca = estoqueTextoNormalizar($marcaNome);
    $ignoradas = array_merge(preg_split('/\s+/', trim($marca)), [
      'pacote', 'pacotes', 'concentrado', 'concentrados', 'sabor', 'grama', 'gramas', 'gram', 'grams',
      'kg', 'kgs', 'g', 'ml', 'l', 'un', 'unidade', 'unidades', 'cx', 'caixa', 'caixas', 'pct',
      'de', 'da', 'do', 'das', 'dos', 'ficticio', 'ficticia'
    ]);
    $ignoradas = array_filter($ignoradas, fn($palavra) => $palavra !== '');
    $tokens = array_values(array_filter(explode(' ', trim($texto)), function($palavra) use ($ignoradas) {
      return $palavra !== ''
        && !in_array($palavra, $ignoradas, true)
        && !ctype_digit($palavra)
        && !preg_match('/^\d+(?:\.\d+)?(?:kg|kgs|g|gr|gramas?|ml|l|un|unidades?|cx|pct)$/', $palavra);
    }));
    sort($tokens);
    return implode(' ', $tokens);
  }

  function estoqueGrupoMarca($marca, $categoria) {
    $grupos = [
      'pacotes' => 'grupo_pacotes_id',
      'bobinas' => 'grupo_bobinas_id',
      'concentrados' => 'grupo_concentrados_id'
    ];
    return isset($grupos[$categoria]) ? $marca[$grupos[$categoria]] : null;
  }

  function estoqueMarcaCarregar($conn, $marcaId, $fabricaId) {
    $marcaId = (int) $marcaId;
    $fabricaId = (int) $fabricaId;
    $res = $conn->query("SELECT * FROM marcas WHERE id = $marcaId AND fabrica_id = $fabricaId LIMIT 1");
    return $res ? $res->fetch_assoc() : null;
  }

  function estoqueProdutosDaMarca($marca, $fabrica, $categoria) {
    $grupoId = estoqueGrupoMarca($marca, $categoria);
    if (!$grupoId) return ['ok' => false, 'message' => 'O grupo de produtos não está configurado para esta marca'];
    return fabricaTodosProdutosGestaoClick($fabrica, $grupoId);
  }

  function estoqueCicloTipoMateriaPrima(string $operacao): ?string {
    return [
      'saida_concentrado' => 'concentrado',
      'saida_bobina' => 'bobina'
    ][$operacao] ?? null;
  }

  function estoqueCicloRegistrarSaida($conn, int $fabricaId, string $tipo, string $produtoId, string $produtoNome, int $marcaId, string $marcaNome, int $movimentoId, float $quantidade): void {
    $aberto = $conn->prepare("SELECT id, materia_prima_usada_g, pacotes_produzidos FROM estoque_ciclos_consumo WHERE fabrica_id=? AND materia_prima_tipo=? AND materia_prima_id=? AND fim_em IS NULL ORDER BY id DESC LIMIT 1 FOR UPDATE");
    $aberto->bind_param('iss', $fabricaId, $tipo, $produtoId);
    if (!$aberto->execute()) throw new RuntimeException('Não foi possível localizar o ciclo de consumo aberto');
    $ciclo = $aberto->get_result()->fetch_assoc();

    if ($ciclo) {
      $pacotes = (float) $ciclo['pacotes_produzidos'];
      $media = $pacotes > 0 ? (string) ((float) $ciclo['materia_prima_usada_g'] / $pacotes) : null;
      $fechar = $conn->prepare('UPDATE estoque_ciclos_consumo SET fim_movimento_id=?, fim_em=NOW(), media_g_por_pacote=? WHERE id=? AND fim_em IS NULL');
      $cicloId = (int) $ciclo['id'];
      $fechar->bind_param('isi', $movimentoId, $media, $cicloId);
      if (!$fechar->execute() || $fechar->affected_rows !== 1) throw new RuntimeException('Não foi possível fechar o ciclo de consumo anterior');
    }

    $abrir = $conn->prepare('INSERT INTO estoque_ciclos_consumo (fabrica_id,materia_prima_tipo,materia_prima_id,materia_prima_nome,marca_id,marca_nome,inicio_movimento_id,inicio_em,materia_prima_usada_g) VALUES (?,?,?,?,?,?,?,NOW(),?)');
    $abrir->bind_param('isssisid', $fabricaId, $tipo, $produtoId, $produtoNome, $marcaId, $marcaNome, $movimentoId, $quantidade);
    if (!$abrir->execute()) throw new RuntimeException('Não foi possível abrir o ciclo de consumo');
  }

  function estoqueCicloRegistrarPacotes($conn, int $fabricaId, int $marcaId, string $marcaNome, string $produtoId, string $produtoNome, float $quantidade): void {
    $abertos = $conn->prepare('SELECT id, materia_prima_usada_g, pacotes_produzidos FROM estoque_ciclos_consumo WHERE fabrica_id=? AND fim_em IS NULL FOR UPDATE');
    $abertos->bind_param('i', $fabricaId);
    if (!$abertos->execute()) throw new RuntimeException('Não foi possível atualizar os ciclos abertos');
    $ciclos = $abertos->get_result()->fetch_all(MYSQLI_ASSOC);

    foreach ($ciclos as $ciclo) {
      $cicloId = (int) $ciclo['id'];
      $totalPacotes = (float) $ciclo['pacotes_produzidos'] + $quantidade;
      $media = $totalPacotes > 0 ? (string) ((float) $ciclo['materia_prima_usada_g'] / $totalPacotes) : null;
      $atualizar = $conn->prepare('UPDATE estoque_ciclos_consumo SET pacotes_produzidos=?, media_g_por_pacote=? WHERE id=? AND fim_em IS NULL');
      $atualizar->bind_param('dsi', $totalPacotes, $media, $cicloId);
      if (!$atualizar->execute()) throw new RuntimeException('Não foi possível atualizar a quantidade do ciclo');

      $associar = $conn->prepare('INSERT INTO estoque_ciclo_pacotes (ciclo_id,marca_id,marca_nome,produto_id,produto_nome,quantidade) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE marca_nome=VALUES(marca_nome),produto_nome=VALUES(produto_nome),quantidade=quantidade+VALUES(quantidade)');
      $associar->bind_param('iisssd', $cicloId, $marcaId, $marcaNome, $produtoId, $produtoNome, $quantidade);
      if (!$associar->execute()) throw new RuntimeException('Não foi possível associar os pacotes ao ciclo');
    }
  }

?>
