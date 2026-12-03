<?php
/* Sert une photo (ou sa miniature) après contrôle d'accès : équipe de la crèche, ou parent lié à un enfant de la photo (consentement ≥ 1). Jamais de lien public. */
$id = (int)($_GET['id'] ?? 0); $thumb = ($_GET['s'] ?? '') === 't'; $cidP = 0;
$S = function_exists('pt_session') ? pt_session() : null;
if (user() && cid()) { $cidP = cid(); $ok = true; }
elseif ($S) { $cidP = (int)$S['cid']; $ok = ph_parent_can($cidP, (int)$S['pid'], $id); }
else $ok = false;
$p = $ok ? row('SELECT file, taken_on FROM photos WHERE id=? AND creche_id=?', [$id, $cidP]) : null;
$path = $p ? dirname(__DIR__) . '/storage/photos/' . $cidP . '/' . $p['file'] . ($thumb ? '_t' : '') . '.jpg' : '';
if (!$p || !is_file($path)) { http_response_code(404); exit('404'); }
header('Content-Type: image/jpeg'); header('Content-Length: ' . filesize($path)); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, max-age=3600');
header("Content-Security-Policy: default-src 'none'; img-src 'self' data:");
if (!empty($_GET['dl'])) header('Content-Disposition: attachment; filename="photo-' . $p['taken_on'] . '-' . $id . '.jpg"');
readfile($path);
exit;
