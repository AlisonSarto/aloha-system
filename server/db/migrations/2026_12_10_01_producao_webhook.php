<?php
return ['up' => function (PDO $pdo): void {
  $pdo->exec("ALTER TABLE fabricas ADD COLUMN webhook_producao_url VARCHAR(2048) NOT NULL DEFAULT 'https://new-backend.botconversa.com.br/api/v1/webhooks-automation/catch/11565/44Kovedc6rak/'");
}];
