<?php

  //? Retorna um JSON com os dados da navbar

  include $_SERVER['DOCUMENT_ROOT'].'/server/funcs/access.php';

  if (env('ALOHA_ACCESS') === 'false') {
    $_SESSION['cargo']['nome'] = 'Admin';
  }

  if (empty($_SESSION['cargo'])) {
    send([
      'status' => 401,
      'message' => 'Faça login para continuar'
    ]);
  }

	if ($_SERVER['REQUEST_METHOD'] === 'GET') {

    $navbar = [];
    $cargo = $_SESSION['cargo'];
    $access = $_SESSION['cargo']['access'] ?? [];
    $admin = $cargo['nome'] == 'Admin' ? true : false;
    $menuHabilitado = ($cargo['nome'] ?? '') !== 'Gerente';
    $setupCompleto = fabricaVerificarSetup($conn);

    if ($setupCompleto === false) {
      if ($admin) {
        $configuracoes = [
          [ 'type' => 'link', 'title' => 'Fábricas', 'icon' => 'industry', 'path' => 'fabricas' ],
          [ 'type' => 'link', 'title' => 'Marcas', 'icon' => 'tags', 'path' => 'marcas' ],
          [ 'type' => 'link', 'title' => 'Turnos', 'icon' => 'clock', 'path' => 'producao-turnos' ],
          [ 'type' => 'link', 'title' => 'Metas por equipe', 'icon' => 'users', 'path' => 'producao-metas' ],
          [ 'type' => 'link', 'title' => 'Objetivos compartilhados', 'icon' => 'bullseye', 'path' => 'producao-objetivos' ],
          [ 'type' => 'link', 'title' => 'Avisos e alertas', 'icon' => 'bell', 'path' => 'producao-alertas' ]
        ];
        if (!empty($_SESSION['fabrica_pendente'])) {
          $configuracoes[] = [ 'type' => 'link', 'title' => 'Selecionar loja', 'icon' => 'store', 'path' => 'fabricas/loja' ];
        }
        $navbar[] = [ 'type' => 'collapse', 'title' => 'Configurações', 'icon' => 'cog', 'pages' => $configuracoes ];
      }
      send([
        'status' => 200,
        'message' => 'Configuração inicial pendente',
        'setup_required' => true,
        'navbar' => $navbar,
        'menu_habilitado' => $menuHabilitado
      ]);
    }

    if ($menuHabilitado && $admin === false && hasAccess($conn, (int) $_SESSION['cargo']['id'], 'estoque', 'visualizar')) {
      $navbar[] = [ 'type' => 'collapse', 'title' => 'Operações', 'icon' => 'boxes-stacked', 'pages' => [
        [ 'type' => 'link', 'title' => 'Início', 'icon' => 'house', 'path' => 'estoque' ],
        [ 'type' => 'link', 'title' => 'Entrada de carrinhos', 'icon' => 'cart-plus', 'path' => 'estoque/entrada-carrinho' ],
        [ 'type' => 'link', 'title' => 'Saída de concentrado', 'icon' => 'flask', 'path' => 'estoque/saida-concentrado' ],
        [ 'type' => 'link', 'title' => 'Saída de bobina', 'icon' => 'scroll', 'path' => 'estoque/saida-bobina' ]
      ]];
    }

    if ($admin === true) {
      $navbar[] = [ 'type' => 'collapse', 'title' => 'Relatórios', 'icon' => 'chart-line', 'pages' => [
        [ 'type' => 'link', 'title' => 'Análise de produção', 'icon' => 'clipboard-check', 'path' => 'producao-analise' ]
      ]];
      $navbar[] = [ 'type' => 'collapse', 'title' => 'Produção', 'icon' => 'gears', 'pages' => [
        [ 'type' => 'link', 'title' => 'Notificações via webhook', 'icon' => 'link', 'path' => 'producao-webhook' ],
        [ 'type' => 'link', 'title' => 'Enviar alerta imediato', 'icon' => 'bell', 'path' => 'producao-alerta-imediato' ]
      ]];
    }

    //? Admin
    if ($admin === true) {

      $navbar[] = [ 'type' => 'link', 'title' => 'Visão geral', 'icon' => 'gauge-high', 'path' => 'dashboard' ];

      array_push($navbar,
        [ 'type' => 'collapse', 'title' => 'Usuários', 'icon' => 'user', 'pages' => [
          [ 'type' => 'link', 'title' => 'Usuários', 'icon' => 'user', 'path' => 'usuarios' ],
          [ 'type' => 'link', 'title' => 'Cargos', 'icon' => 'user-tie', 'path' => 'cargos' ],
        ]]
      );

    }

    //? Configurações
    if ($admin === true) {
      $configuracoes = [
        [ 'type' => 'link', 'title' => 'Fábricas', 'icon' => 'industry', 'path' => 'fabricas' ],
        [ 'type' => 'link', 'title' => 'Marcas', 'icon' => 'tags', 'path' => 'marcas' ],
        [ 'type' => 'link', 'title' => 'Turnos', 'icon' => 'clock', 'path' => 'producao-turnos' ],
        [ 'type' => 'link', 'title' => 'Metas por equipe', 'icon' => 'users', 'path' => 'producao-metas' ],
        [ 'type' => 'link', 'title' => 'Objetivos compartilhados', 'icon' => 'bullseye', 'path' => 'producao-objetivos' ],
        [ 'type' => 'link', 'title' => 'Avisos e alertas', 'icon' => 'bell', 'path' => 'producao-alertas' ]
      ];
      if (!empty($_SESSION['fabrica_pendente'])) {
        $configuracoes[] = [ 'type' => 'link', 'title' => 'Selecionar loja', 'icon' => 'store', 'path' => 'fabricas/loja' ];
      }
      $navbar[] = [ 'type' => 'collapse', 'title' => 'Configurações', 'icon' => 'cog', 'pages' => $configuracoes ];
    }

    if (env('ALOHA_ACCESS') === 'false') {
      session_destroy();
    }

    send([
      'status' => 200,
      'message' => 'Navbar carregada com sucesso',
      'navbar' => $navbar,
      'menu_habilitado' => $menuHabilitado
    ]);

  }else {
		send([
      'status' => 405,
      'message' => 'Método não aceitado'
    ]);
	}

?>
