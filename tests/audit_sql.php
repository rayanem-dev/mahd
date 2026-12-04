<?php
declare(strict_types=1);
// Audit statique : toute requête touchant une table « métier » doit mentionner creche_id (ou être dans la liste blanche justifiée).
$tables = ['children','parents','photos','photo_children','photo_consents','child_parent','staff','attendance','payments','messages','settings','authorized_pickups','staff_attendance','staff_payments','payment_promises','section_capacity','menus','vaccinations','child_documents','users','fee_history','expenses','expense_categories','expense_recurring','staff_functions'];
$root = dirname(__DIR__);
$files = array_merge(glob("$root/views/*.php"), glob("$root/src/*.php"), glob("$root/public/*.php"));
// Liste blanche justifiée : unicité GLOBALE (e-mail, code QR), compte démo (isolé par son e-mail), insertion démo (enfant et parent créés dans la même crèche).
$ok = ['SELECT password_hash FROM users WHERE id=?', 'SELECT id FROM users WHERE email=?', 'SELECT id FROM users WHERE email=? AND id<>?', "SELECT 1 FROM users WHERE email='demo' AND id=?", 'SELECT id FROM children WHERE code=?', 'SELECT id FROM staff WHERE code=?',
       "DELETE FROM users WHERE email='demo'", 'UPDATE users SET password_hash=? WHERE id=?',   // id issu d'un jeton de réinitialisation valide
        'INSERT INTO child_parent (child_id,parent_id,relation,can_pickup) VALUES (?,?,?,1)'];
$bad = []; $n = 0;
foreach ($files as $f) {
    $src = file_get_contents($f);
    // repère les appels q( val( ->prepare( et leur 1er argument chaîne
    if (!preg_match_all('/\b(?:q|val|prepare|exec|query)\(\s*(["\'])((?:\\\\.|(?!\1).)*)\1/s', $src, $m, PREG_OFFSET_CAPTURE)) continue;
    foreach ($m[2] as $i => [$sql, $off]) {
        if (!preg_match('/\b(FROM|UPDATE|INTO|JOIN)\s+`?(' . implode('|', $tables) . ')\b/i', $sql)) continue;
        $n++;
        $line = substr_count(substr($src, 0, $off), "\n") + 1;
        if (!preg_match('/creche_id|cid\(\)/i', $sql) && !in_array(trim(preg_replace('/\s+/', ' ', $sql)), $ok, true)) $bad[] = basename($f) . ":$line  " . preg_replace('/\s+/', ' ', substr($sql, 0, 140));
    }
}
$out = "$n requêtes sur tables métier ; " . count($bad) . " sans creche_id :\n" . implode("\n", $bad) . "\n"; echo $out; exit($bad ? 1 : 0);
