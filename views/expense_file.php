<?php
/* Sert la pièce jointe d'une dépense : finance de la crèche uniquement, jamais de lien public. */
require_perm('finance');
$x = row('SELECT attachment, attach_ext FROM expenses WHERE id=? AND creche_id=?', [(int)($_GET['id'] ?? 0), cid()]);
$p = $x ? ex_file_path(cid(), $x['attachment'], $x['attach_ext']) : null;
if (!$p) { http_response_code(404); exit('404'); }
header('Content-Type: ' . ($x['attach_ext'] === 'pdf' ? 'application/pdf' : 'image/jpeg')); header('Content-Length: ' . filesize($p));
header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, no-store'); header('Content-Disposition: inline; filename="depense-' . (int)$_GET['id'] . '.' . $x['attach_ext'] . '"');
readfile($p); exit;
