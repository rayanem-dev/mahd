<?php
/* Reçu public (lien partagé au parent) : accès par jeton aléatoire de 96 bits, lecture seule, aucune session. */
$tok = (string)($_GET['t'] ?? '');
$r = preg_match('/^[a-f0-9]{24}$/', $tok) ? row('SELECT id, creche_id FROM payments WHERE receipt_token=?', [$tok]) : null;
$d = $r ? rc_data((int)$r['creche_id'], (int)$r['id']) : null;
if (!$d) { http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); exit('404'); }
$l = (string)($_GET['lang'] ?? '');
with_lang(in_array($l, ['ar', 'fr', 'en'], true) ? $l : lang(), function () use ($d) {
    rc_page($d, '<div class="bar"><button onclick="window.print()">🖨 ' . e(t('doc_print_pdf')) . '</button></div>');
});
exit;
