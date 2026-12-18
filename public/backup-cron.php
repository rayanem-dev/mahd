<?php
declare(strict_types=1);
/* Ancienne sauvegarde automatique : retirée. Les sauvegardes sont maintenant programmées par la console JawlaDev (chaque nuit à minuit, heure d'Alger). */
require __DIR__ . '/../src/bootstrap.php';
header('Content-Type: text/plain; charset=utf-8');
$tok = backup_token();
if ($tok === '' || !hash_equals($tok, (string)($_GET['token'] ?? ''))) { http_response_code(403); exit("403\n"); }
http_response_code(410); echo "410 : sauvegardes programmées par la console JawlaDev\n";
