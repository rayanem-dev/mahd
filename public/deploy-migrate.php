<?php
declare(strict_types=1);
// Appelé par le workflow de déploiement (POST + en-tête X-Deploy-Token) pour appliquer les migrations SQL.
$cfgFile = __DIR__ . '/../config.php';
header('Content-Type: application/json');
if (!is_file($cfgFile)) { http_response_code(503); exit('{"error":"not installed"}'); }
$c = require $cfgFile;
$sent = (string)($_SERVER['HTTP_X_DEPLOY_TOKEN'] ?? '');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($c['deploy_token']) || !hash_equals((string)$c['deploy_token'], $sent)) {
    http_response_code(403);
    exit('{"error":"forbidden"}');
}
require __DIR__ . '/../src/migrate.php';
try {
    $pdo = new PDO("mysql:host={$c['db_host']};dbname={$c['db_name']};charset=utf8mb4", $c['db_user'], $c['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    echo json_encode(['ok' => true, 'applied' => run_migrations($pdo)]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}
