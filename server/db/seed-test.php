<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
  http_response_code(404);
  exit;
}

$pdo = new PDO(
  'mysql:host=' . (getenv('DB_HOST') ?: 'db') . ';port=' . (getenv('DB_PORT') ?: '3306') . ';dbname=' . (getenv('DB_NAME') ?: 'aloha_system_test') . ';charset=utf8mb4',
  getenv('DB_USER') ?: 'aloha_test',
  getenv('DB_PASS') ?: 'aloha_test_only',
  [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

$pdo->beginTransaction();
try {
  $admin = $pdo->query("SELECT id FROM usuarios WHERE email='admin@aloha.com' LIMIT 1")->fetchColumn();
  if (!$admin) throw new RuntimeException('Usuário admin padrão não encontrado; aplique as migrations primeiro.');

  $pdo->exec("INSERT INTO cargos (cargo) SELECT 'Gerente' WHERE NOT EXISTS (SELECT 1 FROM cargos WHERE cargo='Gerente')");
  $managerRole = (int) $pdo->query("SELECT id FROM cargos WHERE cargo='Gerente' LIMIT 1")->fetchColumn();
  $permission = $pdo->query("SELECT id FROM permissoes WHERE pagina='estoque' AND funcao='visualizar' LIMIT 1")->fetchColumn();
  if ($permission) {
    $grant = $pdo->prepare('INSERT IGNORE INTO cargo_permissoes (cargo_id,permissao_id) VALUES (?,?)');
    $grant->execute([$managerRole, (int) $permission]);
  }
  $otherManager = $pdo->query("SELECT id FROM usuarios WHERE email='outro.gerente.teste@aloha.com' LIMIT 1")->fetchColumn();
  if (!$otherManager) {
    $insert = $pdo->prepare('INSERT INTO usuarios (nome,email,senha,cargo_id) VALUES (?,?,?,?)');
    $insert->execute(['Outro gerente de teste', 'outro.gerente.teste@aloha.com', 'teste123', $managerRole]);
    $otherManager = (int) $pdo->lastInsertId();
  }
  $permission = $pdo->query("SELECT id FROM permissoes WHERE pagina='estoque' AND funcao='adicionar' LIMIT 1")->fetchColumn();
  if ($permission) {
    $grant = $pdo->prepare('INSERT IGNORE INTO cargo_permissoes (cargo_id,permissao_id) VALUES (?,?)');
    $grant->execute([$managerRole, (int) $permission]);
  }

  $manager = $pdo->query("SELECT id FROM usuarios WHERE email='gerente.teste@aloha.com' LIMIT 1")->fetchColumn();
  if (!$manager) {
    $insert = $pdo->prepare('INSERT INTO usuarios (nome,email,senha,cargo_id) VALUES (?,?,?,?)');
    $insert->execute(['Gerente de Teste', 'gerente.teste@aloha.com', 'teste123', $managerRole]);
    $manager = (int) $pdo->lastInsertId();
  }

  $operatorRole = (int) $pdo->query("SELECT id FROM cargos WHERE cargo='Operador de Teste' LIMIT 1")->fetchColumn();
  if (!$operatorRole) {
    $pdo->exec("INSERT INTO cargos (cargo) VALUES ('Operador de Teste')");
    $operatorRole = (int) $pdo->lastInsertId();
  }
  $operator = $pdo->query("SELECT id FROM usuarios WHERE email='operador.teste@aloha.com' LIMIT 1")->fetchColumn();
  if (!$operator) {
    $insert = $pdo->prepare('INSERT INTO usuarios (nome,email,senha,cargo_id) VALUES (?,?,?,?)');
    $insert->execute(['Operador sem permissões', 'operador.teste@aloha.com', 'teste123', $operatorRole]);
    $operator = (int) $pdo->lastInsertId();
  }

  $factory = $pdo->query("SELECT id FROM fabricas WHERE nome='Fábrica Fictícia (TESTE)' LIMIT 1")->fetchColumn();
  if (!$factory) {
    $insert = $pdo->prepare('INSERT INTO fabricas (nome,access_token,secret_access_token,loja_id,loja_nome) VALUES (?,?,?,?,?)');
    $insert->execute(['Fábrica Fictícia (TESTE)', 'TEST_ONLY_NOT_A_REAL_TOKEN', 'TEST_ONLY_NOT_A_REAL_SECRET', 'TEST-LOJA', 'Loja fictícia de testes']);
    $factory = (int) $pdo->lastInsertId();
  }
  $link = $pdo->prepare('INSERT IGNORE INTO fabrica_usuarios (fabrica_id,usuario_id) VALUES (?,?)');
  $link->execute([(int) $factory, (int) $manager]);
  $link->execute([(int) $factory, (int) $otherManager]);
  $link->execute([(int) $factory, (int) $admin]);
  $link->execute([(int) $factory, (int) $operator]);

  $findOtherShift = $pdo->prepare("SELECT id FROM producao_turnos WHERE fabrica_id=? AND nome='Turno de Outro Gerente (TESTE)' LIMIT 1");
  $findOtherShift->execute([(int) $factory]);
  if (!$findOtherShift->fetchColumn()) {
    $insertOtherShift = $pdo->prepare('INSERT INTO producao_turnos (fabrica_id,nome,gerente_id,inicio,fim,ativo,criado_em) VALUES (?,?,?,?,?,1,NOW())');
    $insertOtherShift->execute([(int) $factory, 'Turno de Outro Gerente (TESTE)', (int) $otherManager, '09:00', '18:00']);
  }

  $brand = $pdo->query('SELECT id FROM marcas WHERE fabrica_id=' . (int) $factory . " AND nome='Marca Fictícia' LIMIT 1")->fetchColumn();
  if (!$brand) {
    $insert = $pdo->prepare('INSERT INTO marcas (fabrica_id,nome,grupo_pacotes_id,grupo_pacotes_nome,grupo_bobinas_id,grupo_bobinas_nome,grupo_concentrados_id,grupo_concentrados_nome) VALUES (?,?,?,?,?,?,?,?)');
    $insert->execute([(int) $factory, 'Marca Fictícia', 'teste-pacotes', 'Produtos finais (teste)', 'teste-bobinas', 'Bobinas (teste)', 'teste-concentrados', 'Concentrados (teste)']);
    $brand = (int) $pdo->lastInsertId();
  }

  $names = ['Ana Teste', 'Bruno Teste', 'Caio Teste', 'Dani Teste'];
  $people = [];
  foreach ($names as $name) {
    $find = $pdo->prepare('SELECT id FROM producao_pessoas WHERE fabrica_id=? AND nome=? LIMIT 1');
    $find->execute([(int) $factory, $name]);
    $person = $find->fetchColumn();
    if (!$person) {
      $insert = $pdo->prepare('INSERT INTO producao_pessoas (fabrica_id,nome,ativo,criado_em) VALUES (?,?,1,NOW())');
      $insert->execute([(int) $factory, $name]);
      $person = (int) $pdo->lastInsertId();
    }
    $people[] = (int) $person;
  }

  $find = $pdo->prepare("SELECT id FROM producao_turnos WHERE fabrica_id=? AND nome='Turno de Teste' LIMIT 1");
  $find->execute([(int) $factory]);
  $shift = $find->fetchColumn();
  if (!$shift) {
    $insert = $pdo->prepare('INSERT INTO producao_turnos (fabrica_id,nome,gerente_id,inicio,fim,almoco_inicio,almoco_fim,ativo,criado_em) VALUES (?,?,?,?,?,?,?,1,NOW())');
    $insert->execute([(int) $factory, 'Turno de Teste', (int) $manager, '08:00', '17:00', '12:00', '13:00']);
    $shift = (int) $pdo->lastInsertId();
  }
  $associate = $pdo->prepare('INSERT IGNORE INTO producao_turno_pessoas (turno_id,pessoa_id) VALUES (?,?)');
  foreach ($people as $person) $associate->execute([(int) $shift, $person]);

  $goal = $pdo->prepare('INSERT INTO producao_metas (fabrica_id,colaboradores,pacotes_por_hora) VALUES (?,4,30) ON DUPLICATE KEY UPDATE pacotes_por_hora=VALUES(pacotes_por_hora)');
  $goal->execute([(int) $factory]);

  $ensureBrand = static function (PDO $pdo, int $factoryId, string $name): void {
    $find = $pdo->prepare('SELECT id FROM marcas WHERE fabrica_id=? AND nome=? LIMIT 1');
    $find->execute([$factoryId, $name]);
    if ($find->fetchColumn()) return;
    $insert = $pdo->prepare('INSERT INTO marcas (fabrica_id,nome,grupo_pacotes_id,grupo_pacotes_nome,grupo_bobinas_id,grupo_bobinas_nome,grupo_concentrados_id,grupo_concentrados_nome) VALUES (?,?,?,?,?,?,?,?)');
    $insert->execute([$factoryId, $name, 'teste-pacotes', 'Produtos finais (teste)', 'teste-bobinas', 'Bobinas (teste)', 'teste-concentrados', 'Concentrados (teste)']);
  };
  foreach (['Marca Tropical (TESTE)', 'Marca Praia (TESTE)'] as $brandName) $ensureBrand($pdo, (int) $factory, $brandName);

  $extraFactories = [
    ['Fábrica Norte Fictícia (TESTE)', 'TEST-LOJA-NORTE', 'Equipe Norte'],
    ['Fábrica Sul Fictícia (TESTE)', 'TEST-LOJA-SUL', 'Equipe Sul'],
  ];
  foreach ($extraFactories as [$factoryName, $storeId, $teamName]) {
    $findFactory = $pdo->prepare('SELECT id FROM fabricas WHERE nome=? LIMIT 1');
    $findFactory->execute([$factoryName]);
    $extraFactory = $findFactory->fetchColumn();
    if (!$extraFactory) {
      $insertFactory = $pdo->prepare('INSERT INTO fabricas (nome,access_token,secret_access_token,loja_id,loja_nome) VALUES (?,?,?,?,?)');
      $insertFactory->execute([$factoryName, 'TEST_ONLY_NOT_A_REAL_TOKEN', 'TEST_ONLY_NOT_A_REAL_SECRET', $storeId, 'Loja fictícia de testes']);
      $extraFactory = (int) $pdo->lastInsertId();
    }
    $link->execute([(int) $extraFactory, (int) $manager]);
    $link->execute([(int) $extraFactory, (int) $otherManager]);
    $link->execute([(int) $extraFactory, (int) $admin]);
    $link->execute([(int) $extraFactory, (int) $operator]);
    foreach (['Marca Tropical (TESTE)', 'Marca Praia (TESTE)'] as $brandName) $ensureBrand($pdo, (int) $extraFactory, $brandName);

    $teamPeople = [];
    foreach (['Ana', 'Beto', 'Cris', 'Duda'] as $personName) {
      $fullName = $personName . ' · ' . $teamName . ' (TESTE)';
      $findPerson = $pdo->prepare('SELECT id FROM producao_pessoas WHERE fabrica_id=? AND nome=? LIMIT 1');
      $findPerson->execute([(int) $extraFactory, $fullName]);
      $personId = $findPerson->fetchColumn();
      if (!$personId) {
        $insertPerson = $pdo->prepare('INSERT INTO producao_pessoas (fabrica_id,nome,ativo,criado_em) VALUES (?,?,1,NOW())');
        $insertPerson->execute([(int) $extraFactory, $fullName]);
        $personId = (int) $pdo->lastInsertId();
      }
      $teamPeople[] = (int) $personId;
    }

    $findShift = $pdo->prepare('SELECT id FROM producao_turnos WHERE fabrica_id=? AND nome=? LIMIT 1');
    $shiftName = 'Turno de Teste';
    $findShift->execute([(int) $extraFactory, $shiftName]);
    $extraShift = $findShift->fetchColumn();
    if (!$extraShift) {
      $insertShift = $pdo->prepare('INSERT INTO producao_turnos (fabrica_id,nome,gerente_id,inicio,fim,almoco_inicio,almoco_fim,ativo,criado_em) VALUES (?,?,?,?,?,?,?,1,NOW())');
      $insertShift->execute([(int) $extraFactory, $shiftName, (int) $manager, '08:00', '17:00', '12:00', '13:00']);
      $extraShift = (int) $pdo->lastInsertId();
    }
    foreach ($teamPeople as $personId) $associate->execute([(int) $extraShift, $personId]);
    $goal->execute([(int) $extraFactory]);
  }

  $pdo->commit();
  echo "Dados fictícios prontos. Admin: admin@aloha.com / 123. Gerente: gerente.teste@aloha.com / teste123. Operador sem permissões: operador.teste@aloha.com / teste123.\n";
} catch (Throwable $error) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  fwrite(STDERR, 'Falha ao carregar dados fictícios: ' . $error->getMessage() . "\n");
  exit(1);
}
