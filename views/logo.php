<?php
/* Logo public d'une crèche (page de connexion, e-mails). Identifié par le code de la crèche. */
$c = isset($_GET['i']) ? row('SELECT * FROM creches WHERE id=? AND (slug IS NULL OR slug=\'\')', [(int)$_GET['i']]) : cr_by_slug((string)($_GET['c'] ?? ''));   // par numéro seulement si la crèche n'a pas de code
$path = ($c && $c['logo']) ? dirname(__DIR__) . '/storage/logos/' . (int)$c['id'] . '/' . $c['logo'] . '.png' : '';
if (!$path || !is_file($path)) { http_response_code(404); exit('404'); }
header('Content-Type: image/png'); header('Content-Length: ' . filesize($path)); header('Cache-Control: public, max-age=86400'); header('X-Content-Type-Options: nosniff');
readfile($path); exit;
