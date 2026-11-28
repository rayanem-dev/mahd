<?php
/* Téléchargement d'un document de dossier : authentifié, limité à la crèche courante. */
$d = row('SELECT * FROM child_documents WHERE id=? AND creche_id=?', [(int)($_GET['id'] ?? 0), cid()]);
$path = $d ? dirname(__DIR__) . '/storage/documents/' . cid() . '/' . $d['stored_name'] : '';
if (!$d || !is_file($path)) { http_response_code(404); exit('404'); }
header('Content-Type: ' . $d['mime']);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: inline; filename*=UTF-8\'\'' . rawurlencode($d['original_name']));
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'");
readfile($path);
exit;
