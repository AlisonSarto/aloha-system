<?php

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');

$path = $_GET['path'] ?? '';
$version = is_string($path) ? asset_version($path) : null;
if ($version === null) {
    http_response_code(404);
    echo json_encode(['error' => 'Asset not found']);
    exit;
}

echo json_encode(['version' => $version]);
