<?php

  function fabricaTemAcesso($conn, $fabricaId, $usuarioId) {
    $fabricaId = (int) $fabricaId;
    $usuarioId = (int) $usuarioId;
    $res = $conn->query("SELECT 1 FROM fabrica_usuarios WHERE fabrica_id = $fabricaId AND usuario_id = $usuarioId LIMIT 1");
    return $res && $res->num_rows > 0;
  }

  function fabricaAdmin() {
    return ($_SESSION['cargo']['nome'] ?? '') === 'Admin';
  }

  function fabricaExigirAdmin() {
    if (!fabricaAdmin()) {
      send([
        'status' => 403,
        'message' => 'Apenas administradores podem configurar fábricas e marcas'
      ]);
    }
  }

  function fabricaCarregar($conn, $fabricaId, $usuarioId = null) {
    $fabricaId = (int) $fabricaId;
    $where = "f.id = $fabricaId";
    if ($usuarioId !== null) {
      $usuarioId = (int) $usuarioId;
      $where .= " AND EXISTS (SELECT 1 FROM fabrica_usuarios fu WHERE fu.fabrica_id = f.id AND fu.usuario_id = $usuarioId)";
    }
    $res = $conn->query("SELECT f.* FROM fabricas f WHERE $where LIMIT 1");
    return $res ? $res->fetch_assoc() : null;
  }

  function fabricaChamarGestaoClick($accessToken, $secretAccessToken, $rota, $dados = []) {
    if (getenv('GESTAO_CLICK_MOCK') === '1') {
      return fabricaRespostaMockGestaoClick($rota, $dados);
    }
    $url = 'https://api.gestaoclick.com/api/' . ltrim($rota, '/');
    $headers = [
      'access-token: ' . $accessToken,
      'secret-access-token: ' . $secretAccessToken
    ];
    $response = curl($url, $headers, 'GET', $dados);
    if (is_array($response)) {
      return [
        'ok' => false,
        'message' => $response['message'] ?? 'Erro ao conectar com o Gestão Click'
      ];
    }
    $json = json_decode($response, true);
    if (!is_array($json)) {
      return ['ok' => false, 'message' => 'Resposta inválida do Gestão Click'];
    }
    if (($json['status'] ?? '') !== 'success' || (int) ($json['code'] ?? 200) >= 400) {
      $message = $json['data']['mensagem'] ?? $json['data']['erro'] ?? 'Não foi possível consultar o Gestão Click';
      return ['ok' => false, 'message' => $message, 'code' => (int) ($json['code'] ?? 502)];
    }
    return ['ok' => true, 'data' => $json['data'] ?? [], 'meta' => $json['meta'] ?? []];
  }

  function fabricaEnviarGestaoClick($fabrica, $rota, $metodo, $consulta, $dados) {
    if (getenv('GESTAO_CLICK_MOCK') === '1') {
      return ['ok' => true, 'data' => ['modo_teste' => true]];
    }
    $url = 'https://api.gestaoclick.com/api/' . ltrim($rota, '/');
    if (!empty($consulta)) $url .= '?' . http_build_query($consulta);
    $headers = [
      'access-token: ' . $fabrica['access_token'],
      'secret-access-token: ' . $fabrica['secret_access_token']
    ];
    $response = curl($url, $headers, $metodo, $dados);
    if (is_array($response)) return ['ok' => false, 'message' => $response['message'] ?? 'Erro ao conectar com o Gestão Click'];
    $json = json_decode($response, true);
    if (!is_array($json)) return ['ok' => false, 'message' => 'Resposta inválida do Gestão Click'];
    if (($json['status'] ?? '') !== 'success' || (int) ($json['code'] ?? 200) >= 400) {
      $message = $json['data']['mensagem'] ?? $json['data']['erro'] ?? 'Não foi possível atualizar o Gestão Click';
      $code = (int) ($json['code'] ?? 502);
      return ['ok' => false, 'message' => $message, 'code' => $code >= 400 ? $code : 502];
    }
    return ['ok' => true, 'data' => $json['data'] ?? []];
  }

  function fabricaRespostaMockGestaoClick($rota, $dados = []) {
    $grupos = [
      ['id' => 'teste-pacotes', 'nome' => 'Produtos finais (teste)'],
      ['id' => 'teste-bobinas', 'nome' => 'Bobinas (teste)'],
      ['id' => 'teste-concentrados', 'nome' => 'Concentrados (teste)'],
    ];
    $produtos = [
      'teste-pacotes' => [
        ['id' => '900001', 'nome' => 'Pacote fictício · Morango', 'estoque' => 1000],
        ['id' => '900002', 'nome' => 'Pacote fictício · Chocolate', 'estoque' => 800],
        ['id' => '900003', 'nome' => 'Pacote fictício · Baunilha', 'estoque' => 600],
      ],
      'teste-bobinas' => [
        ['id' => '910001', 'nome' => 'Bobina fictícia · Transparente', 'estoque' => 50000],
      ],
      'teste-concentrados' => [
        ['id' => '920001', 'nome' => 'Concentrado fictício · Morango', 'estoque' => 25000],
        ['id' => '920002', 'nome' => 'Concentrado fictício · Chocolate', 'estoque' => 25000],
        ['id' => '920003', 'nome' => 'Concentrado fictício · Baunilha', 'estoque' => 25000],
      ],
    ];
    if ($rota === 'lojas') return ['ok' => true, 'data' => [
      ['id' => 'TEST-LOJA', 'nome' => 'Loja fictícia Central'],
      ['id' => 'TEST-LOJA-NORTE', 'nome' => 'Loja fictícia Norte'],
      ['id' => 'TEST-LOJA-SUL', 'nome' => 'Loja fictícia Sul'],
    ], 'meta' => []];
    if ($rota === 'grupos_produtos') return ['ok' => true, 'data' => $grupos, 'meta' => ['total_registros' => count($grupos)]];
    if ($rota === 'produtos') {
      $items = $produtos[(string) ($dados['grupo_id'] ?? '')] ?? [];
      return ['ok' => true, 'data' => $items, 'meta' => ['total_paginas' => 1, 'total_registros' => count($items)]];
    }
    if (preg_match('#^produtos/([^/]+)$#', $rota, $match)) {
      $id = rawurldecode($match[1]);
      foreach ($produtos as $items) foreach ($items as $item) if ((string) $item['id'] === $id) {
        global $conn;
        $fabricaId = (int) ($_SESSION['fabrica_id'] ?? 0);
        if (isset($conn) && $fabricaId > 0) {
          $stock = $conn->prepare('SELECT estoque_atual FROM estoque_movimentos WHERE fabrica_id=? AND produto_id=? ORDER BY id DESC LIMIT 1');
          if ($stock) {
            $stock->bind_param('is', $fabricaId, $id);
            $stock->execute();
            $latest = $stock->get_result()->fetch_assoc();
            if ($latest) $item['estoque'] = (float) $latest['estoque_atual'];
          }
        }
        return ['ok' => true, 'data' => $item, 'meta' => []];
      }
      return ['ok' => false, 'message' => 'Produto fictício não encontrado', 'code' => 404];
    }
    return ['ok' => false, 'message' => 'Rota não disponível no Gestão Click fictício', 'code' => 404];
  }

  function fabricaLojasGestaoClick($accessToken, $secretAccessToken) {
    return fabricaChamarGestaoClick($accessToken, $secretAccessToken, 'lojas');
  }

  function fabricaGruposGestaoClick($accessToken, $secretAccessToken) {
    $grupos = [];
    $pagina = 1;
    do {
      $res = fabricaChamarGestaoClick($accessToken, $secretAccessToken, 'grupos_produtos', [
        'pagina' => $pagina,
        'limite' => 100
      ]);
      if (!$res['ok']) {
        return $res;
      }
      $grupos = array_merge($grupos, $res['data']);
      $total = (int) ($res['meta']['total_registros'] ?? count($grupos));
      $pagina++;
      if (count($grupos) < $total && count($res['data']) > 0) usleep(350000);
    } while (count($grupos) < $total && count($res['data']) > 0);
    return ['ok' => true, 'data' => $grupos];
  }

  function fabricaTodosProdutosGestaoClick($fabrica, $grupoId) {
    $produtos = [];
    $pagina = 1;
    $totalPaginas = null;
    do {
      $res = fabricaChamarGestaoClick($fabrica['access_token'], $fabrica['secret_access_token'], 'produtos', [
        'loja_id' => $fabrica['loja_id'],
        'grupo_id' => $grupoId,
        'pagina' => $pagina,
        'limite' => 100
      ]);
      if (!$res['ok']) {
        return $res;
      }
      $produtos = array_merge($produtos, $res['data']);
      $totalPaginas = (int) ($res['meta']['total_paginas'] ?? $pagina);
      $pagina++;
      if ($pagina <= $totalPaginas && count($res['data']) > 0) usleep(350000);
    } while ($pagina <= $totalPaginas && count($res['data']) > 0);
    return ['ok' => true, 'data' => $produtos];
  }

  function fabricaVerificarSetup($conn) {
    $res = $conn->query("SELECT (SELECT COUNT(*) FROM fabricas) AS fabricas, (SELECT COUNT(*) FROM marcas) AS marcas");
    $setup = $res ? $res->fetch_assoc() : ['fabricas' => 0, 'marcas' => 0];
    return (int) $setup['fabricas'] > 0 && (int) $setup['marcas'] > 0;
  }

?>
