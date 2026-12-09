<?php
/* Carte(s) à imprimer : ?id= (un enfant), ?staff= (un membre), ?all=children[&sec=] ou ?all=staff (planche groupée). */
$items = []; $title = t('child_card');
if (($_GET['all'] ?? '') === 'children') {
    if (!can_page('children')) { http_response_code(403); exit(t('forbidden')); }
    $sec = (string)($_GET['sec'] ?? '');
    foreach (rows("SELECT * FROM children WHERE creche_id=? AND status='active'" . ($sec !== '' ? ' AND section=?' : '') . ' ORDER BY section, reg_no', $sec !== '' ? [cid(), $sec] : [cid()]) as $c) {
        $mp = main_parent((int)$c['id']); $items[] = ['c' => $c, 'phone' => (string)($mp['phone'] ?? '')];
    }
} elseif (($_GET['all'] ?? '') === 'staff') {
    if (!can_page('staff')) { http_response_code(403); exit(t('forbidden')); }
    $title = t('staff_card');
    foreach (rows("SELECT * FROM staff WHERE creche_id=? AND status='active' ORDER BY full_name", [cid()]) as $st)
        $items[] = ['staff' => true, 'c' => ['reg_no' => '', 'first_name' => $st['full_name'], 'last_name' => '', 'section' => $st['job'], 'code' => $st['code']], 'phone' => (string)$st['phone']];
} elseif (isset($_GET['staff'])) {
    $st = row('SELECT * FROM staff WHERE id=? AND creche_id=?', [(int)$_GET['staff'], cid()]);
    if (!$st) { http_response_code(404); exit('404'); }
    $title = t('staff_card');
    $items[] = ['staff' => true, 'c' => ['reg_no' => '', 'first_name' => $st['full_name'], 'last_name' => '', 'section' => $st['job'], 'code' => $st['code']], 'phone' => (string)$st['phone']];
} else {
    $c = get_child((int)($_GET['id'] ?? 0));
    if (!$c) { http_response_code(404); exit('404'); }
    $mp = main_parent((int)$c['id']); $items[] = ['c' => $c, 'phone' => (string)($mp['phone'] ?? '')];
}
if (!$items) { http_response_code(404); exit(t('none')); }
echo cards_page($items, creche()['name'], $title);
