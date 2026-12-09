<?php
declare(strict_types=1);
/* Portail parents : accès en LECTURE SEULE (présence, paiements et reçus, messages reçus). Compte par parent, créé par le directeur :
   il génère un lien d'invitation à usage unique (7 jours) que le parent ouvre pour choisir son mot de passe (seule l'empreinte du jeton est stockée).
   Connexion par téléphone ou e-mail + mot de passe, session SÉPARÉE de celle de l'équipe ($_SESSION['portal']). Toutes les requêtes portent
   un creche_id et un parent_id explicites : un parent ne voit que ses propres enfants. Aucun blocage après échecs (décision du propriétaire). */

const PT_INVITE_DAYS = 7;

function pt_phone_key(?string $p): string { $d = preg_replace('/\D+/', '', (string)$p); return strlen($d) >= 6 ? substr($d, -9) : ''; }

/** Crée (ou renouvelle) l'invitation d'un parent de la crèche courante ; renvoie le jeton en clair, ou null si le parent n'existe pas. */
function pt_invite(int $parentId): ?string
{
    $p = row('SELECT * FROM parents WHERE id=? AND creche_id=?', [$parentId, cid()]);
    if (!$p) return null;
    $raw = bin2hex(random_bytes(24));
    q('INSERT INTO portal_accounts (creche_id,parent_id,invite_hash,invite_expires,phone_key,email_key) VALUES (?,?,?,DATE_ADD(NOW(), INTERVAL ' . PT_INVITE_DAYS . ' DAY),?,?)
       ON DUPLICATE KEY UPDATE invite_hash=VALUES(invite_hash), invite_expires=VALUES(invite_expires), phone_key=VALUES(phone_key), email_key=VALUES(email_key), active=1',
        [cid(), $parentId, hash('sha256', $raw), pt_phone_key($p['phone']) ?: null, strtolower(trim((string)($p['email'] ?? ''))) ?: null]);
    return $raw;
}
function pt_link(string $raw): string { $s = (string)(creche()['slug'] ?? ''); return app_base_url() . '/index.php?p=portal_setup&t=' . $raw . ($s !== '' ? '&c=' . rawurlencode($s) : ''); }
function pt_set_active(int $parentId, bool $on): void { q('UPDATE portal_accounts SET active=? WHERE parent_id=? AND creche_id=?', [$on ? 1 : 0, $parentId, cid()]); }
/** État du compte d'un parent (côté équipe) : none | invited | expired | active | off. */
function pt_state(int $parentId): array
{
    try { $a = row('SELECT * FROM portal_accounts WHERE parent_id=? AND creche_id=?', [$parentId, cid()]); } catch (Throwable $e) { return ['state' => 'none']; }
    if (!$a) return ['state' => 'none'];
    if (!(int)$a['active']) return ['state' => 'off', 'last' => $a['last_login']];
    if ($a['password_hash']) return ['state' => 'active', 'last' => $a['last_login']];
    return ['state' => ($a['invite_expires'] && $a['invite_expires'] > date('Y-m-d H:i:s')) ? 'invited' : 'expired', 'until' => $a['invite_expires']];
}

/** Compte correspondant à un lien d'invitation valide (non expiré, actif). Public : la crèche vient de l'enregistrement. */
function pt_for_invite(string $raw): ?array
{
    if (!preg_match('/^[a-f0-9]{48}$/', $raw)) return null;
    try {
        return row('SELECT a.id, a.creche_id, a.parent_id, p.full_name, p.phone, p.email FROM portal_accounts a JOIN parents p ON p.id=a.parent_id AND p.creche_id=a.creche_id
                    WHERE a.invite_hash=? AND a.invite_expires > NOW() AND a.active=1', [hash('sha256', $raw)]);
    } catch (Throwable $e) { return null; }
}
/** Choisit le mot de passe via l'invitation ; null si OK, sinon code d'erreur (token | short | match). */
function pt_set_password(string $raw, string $pw, string $pw2): ?string
{
    $a = pt_for_invite($raw);
    if (!$a) return 'token';
    if (strlen($pw) < 8) return 'short';
    if ($pw !== $pw2) return 'match';
    q('UPDATE portal_accounts SET password_hash=?, invite_hash=NULL, invite_expires=NULL WHERE id=? AND creche_id=?', [password_hash($pw, PASSWORD_DEFAULT), $a['id'], $a['creche_id']]);
    return null;
}

/** La crèche du parent est-elle utilisable (active, pas suspendue par la licence) ? */
function pt_creche_ok(int $cid): bool
{
    $c = row('SELECT active FROM creches WHERE id=?', [$cid]);
    return $c && (int)$c['active'] === 1 && ms_state($cid)['state'] !== 'suspendu';
}
/** Connexion : renvoie null si OK, sinon 'bad' (identifiants) ou 'suspended'. */
function pt_login(string $ident, string $pw, string $code = ''): ?string
{
    $ident = trim($ident);
    if ($ident === '' || mb_strlen($ident) > 150 || $pw === '') return 'bad';
    if (str_contains($ident, '@')) { $col = 'email_key'; $key = strtolower($ident); } else { $col = 'phone_key'; $key = pt_phone_key($ident); }
    if ($key === '') return 'bad';
    if (($w = lg_wait('portal', $key)) > 0) { $GLOBALS['pt_wait'] = $w; return 'wait'; }
    $bc = trim($code) !== '' ? cr_by_slug($code) : null;
    if (trim($code) !== '' && !$bc) return 'bad';
    try {
        $cands = rows("SELECT a.id, a.creche_id, a.parent_id, a.password_hash FROM portal_accounts a WHERE a.$col=? AND a.active=1 AND a.password_hash IS NOT NULL" . ($bc ? ' AND a.creche_id=' . (int)$bc['id'] : '') . ' LIMIT 10', [$key]);
    } catch (Throwable $e) { return 'bad'; }
    $susp = false;
    foreach ($cands as $a) {
        if (!password_verify($pw, (string)$a['password_hash'])) continue;
        if (!pt_creche_ok((int)$a['creche_id'])) { $susp = true; continue; }
        q('UPDATE portal_accounts SET last_login=NOW() WHERE id=? AND creche_id=?', [$a['id'], $a['creche_id']]);
        session_regenerate_id(true);
        brand_remember(cr_by_slug((string)val('SELECT slug FROM creches WHERE id=?', [$a['creche_id']])));
        $_SESSION['portal'] = ['aid' => (int)$a['id'], 'cid' => (int)$a['creche_id'], 'pid' => (int)$a['parent_id']];
        lg_ok('portal', $key);
        return null;
    }
    lg_fail('portal', $key);
    return $susp ? 'suspended' : 'bad';
}
/** Session parent encore valide (compte actif, crèche utilisable) ; sinon null et la session est fermée. */
function pt_session(): ?array
{
    $s = $_SESSION['portal'] ?? null;
    if (!$s) return null;
    try {
        $ok = row('SELECT a.id FROM portal_accounts a WHERE a.id=? AND a.creche_id=? AND a.parent_id=? AND a.active=1 AND a.password_hash IS NOT NULL', [$s['aid'], $s['cid'], $s['pid']]);
    } catch (Throwable $e) { $ok = null; }
    if (!$ok || !pt_creche_ok((int)$s['cid'])) { unset($_SESSION['portal']); return null; }
    return $s;
}

/** Tout ce que voit un parent (explicite : crèche + parent). */
function pt_data(int $cid, int $pid): array
{
    $today = date('Y-m-d'); $cur = rp_set($cid, 'currency_label', 'DA');
    $par = row('SELECT * FROM parents WHERE id=? AND creche_id=?', [$pid, $cid]);
    $cr = row('SELECT * FROM creches WHERE id=?', [$cid]);
    $kids = rows("SELECT c.* FROM children c JOIN child_parent cp ON cp.child_id=c.id WHERE cp.parent_id=? AND c.creche_id=? AND c.status='active' ORDER BY c.first_name", [$pid, $cid]);
    $out = [];
    foreach ($kids as $k) {
        $att = rows('SELECT day, status, check_in, check_out, dropped_by, picked_by, nap, day_note FROM attendance WHERE child_id=? AND creche_id=? AND day>=? ORDER BY day DESC', [$k['id'], $cid, date('Y-m-d', strtotime('-13 days'))]);
        $months = [];
        for ($i = 0; $i < 3; $i++) {
            $per = date('Y-m', strtotime(date('Y-m-01') . " -$i month"));
            if ($per < substr((string)$k['enroll_date'], 0, 7) || ($k['leave_date'] && $per > substr((string)$k['leave_date'], 0, 7))) continue;
            $due = (float)$k['monthly_fee'];
            $paid = (float)val("SELECT COALESCE(SUM(amount),0) FROM payments WHERE creche_id=? AND child_id=? AND kind='monthly' AND period=?", [$cid, $k['id'], $per]);
            $last = (int)val("SELECT COALESCE(MAX(id),0) FROM payments WHERE creche_id=? AND child_id=? AND kind='monthly' AND period=?", [$cid, $k['id'], $per]);
            $months[] = ['period' => $per, 'due' => $due, 'paid' => $paid, 'rest' => max(0.0, $due - $paid), 'full' => $due > 0 && $paid >= $due, 'last' => $last];
        }
        $ym = date('Y-m'); $monthPres = (int)val('SELECT COUNT(*) FROM attendance WHERE child_id=? AND creche_id=? AND check_in IS NOT NULL AND day>=?', [$k['id'], $cid, $ym . '-01']);
        $openDays = (int)val('SELECT COUNT(DISTINCT day) FROM attendance WHERE creche_id=? AND check_in IS NOT NULL AND day>=?', [$cid, $ym . '-01']);
        $vac = rows('SELECT name, due_on, done_on FROM vaccinations WHERE child_id=? AND creche_id=? AND done_on IS NULL AND due_on IS NOT NULL ORDER BY due_on LIMIT 3', [$k['id'], $cid]);
        $bd = null;
        if ($k['birth_date']) { $n = date('Y') . substr((string)$k['birth_date'], 4); if ($n < $today) $n = (date('Y') + 1) . substr((string)$k['birth_date'], 4); $bd = (int)((strtotime($n) - strtotime($today)) / 86400); }
        $ph = (int)($k['photo_level'] ?? 0) >= 1 ? ph_album($cid, (int)$k['id'], 120) : [];
        $stats = ['present' => $monthPres, 'open' => $openDays, 'rate' => $openDays ? min(1, $monthPres / $openDays) : null];
        $out[] = ['stats' => $stats, 'vaccines' => $vac, 'birthday_in' => $bd, 'photos_today' => count(array_filter($ph, fn($x) => $x['taken_on'] === $today)),
                  'child' => $k, 'photos' => $ph, 'att' => $att, 'today' => $att && $att[0]['day'] === $today ? $att[0] : null, 'months' => $months];
    }
    $pays = rows("SELECT p.id, p.amount, p.paid_at, p.period, p.kind, c.first_name FROM payments p JOIN children c ON c.id=p.child_id AND c.creche_id=p.creche_id JOIN child_parent cp ON cp.child_id=c.id
                  WHERE p.creche_id=? AND cp.parent_id=? ORDER BY p.paid_at DESC, p.id DESC LIMIT 10", [$cid, $pid]);
    foreach ($pays as &$p) $p['token'] = rc_token((int)$p['id'], $cid);
    unset($p);
    $msgs = rows("SELECT body, kind, COALESCE(sent_at, created_at) AS at FROM messages WHERE creche_id=? AND parent_id=? AND status='sent' ORDER BY id DESC LIMIT 15", [$cid, $pid]);
    try { $menu = row('SELECT lunch, snack, notes FROM menus WHERE creche_id=? AND day=?', [$cid, $today]); } catch (Throwable $e) { $menu = null; }
    return ['card_ok' => rp_set($cid, 'parent_card', '0') === '1', 'cc' => (string)rp_set($cid, 'country_code', '213'), 'menu' => $menu, 'parent' => $par, 'creche' => $cr, 'kids' => $out, 'pays' => $pays, 'msgs' => $msgs, 'cur' => $cur];
}

/** Numéro WhatsApp international (chiffres) d'un téléphone local, sans dépendre de la crèche de la session équipe. */
function pt_wa(string $phone, string $cc): string
{
    $d = preg_replace('/\D+/', '', $phone); if ($d === '') return '';
    if (str_starts_with($d, '00')) return substr($d, 2);
    return str_starts_with($d, '0') ? $cc . substr($d, 1) : $d;
}

/* ---------- Envoi groupé des accès « espace parents » (directrice) ---------- */
function pt_mail_strings(string $lang): array
{
    return ['fr' => ['dir' => 'ltr', 'subject' => 'Votre accès à l\'espace parents — %s', 'hello' => 'Bonjour %s,', 'intro' => 'Suivez vos enfants à %s : présences, paiements, photos et messages.', 'btn' => 'Créer mon mot de passe', 'note' => 'Ce lien est personnel et valable %d jours. Ensuite, connectez-vous avec votre téléphone ou votre e-mail.'],
            'ar' => ['dir' => 'rtl', 'subject' => 'دخولكم إلى فضاء الأولياء — %s', 'hello' => 'مرحبا %s،', 'intro' => 'تابعوا أطفالكم في %s: الحضور والمدفوعات والصور والرسائل.', 'btn' => 'إنشاء كلمة المرور', 'note' => 'هذا الرابط شخصي وصالح %d أيام. بعدها ادخلوا برقم هاتفكم أو بريدكم.'],
            'en' => ['dir' => 'ltr', 'subject' => 'Your parent space access — %s', 'hello' => 'Hello %s,', 'intro' => 'Follow your children at %s: attendance, payments, photos and messages.', 'btn' => 'Create my password', 'note' => 'This link is personal and valid for %d days. Afterwards sign in with your phone or e-mail.']][$lang] ?? null ?: pt_mail_strings('fr');
}
function pt_mail_html(array $c, string $name, string $link, string $lang): string
{
    $s = pt_mail_strings($lang); $E = fn($x) => htmlspecialchars((string)$x, ENT_QUOTES, 'UTF-8'); $pri = cr_pri($c); $logo = cr_logo_url($c, true);
    return '<div dir="' . $s['dir'] . '" style="font-family:system-ui,Segoe UI,Arial,sans-serif;max-width:560px;margin:0 auto;background:#fff;border:1px solid #e5e7f2;border-radius:16px;overflow:hidden">'
        . '<div style="background:' . $E($pri) . ';padding:22px;text-align:center;color:#fff">' . ($logo ? '<img src="' . $E($logo) . '" alt="" style="max-height:64px;max-width:200px;background:#fff;border-radius:12px;padding:6px;margin-bottom:8px"><br>' : '') . '<span style="font-size:20px;font-weight:700">' . $E($c['name']) . '</span></div>'
        . '<div style="padding:22px;color:#1f2340"><p style="font-size:16px;margin:0 0 8px">' . $E(sprintf($s['hello'], $name)) . '</p><p style="margin:0 0 14px">' . $E(sprintf($s['intro'], $c['name'])) . '</p>'
        . '<p style="text-align:center;margin:20px 0"><a href="' . $E($link) . '" style="background:' . $E($pri) . ';color:#fff;text-decoration:none;padding:12px 26px;border-radius:99px;font-weight:600;display:inline-block">' . $E($s['btn']) . '</a></p>'
        . '<p style="font-size:12px;color:#6b7280;margin:0">' . $E(sprintf($s['note'], PT_INVITE_DAYS)) . '</p></div>'
        . '<div style="padding:10px;text-align:center;font-size:11px;color:#9aa0b4;border-top:1px solid #eef0f6">' . $E(rx('Propulsé par Mahd', 'مطور من مهد', 'Powered by Mahd')) . '</div></div>';
}
/** Prépare les accès de tous les parents d'enfants inscrits (actifs) qui n'en ont pas encore : e-mail envoyé tout de suite, lien WhatsApp prêt. Retourne les lignes à afficher. */
function pt_bulk_invite(string $lang, bool $again): array
{
    $lang = in_array($lang, ['fr', 'ar', 'en'], true) ? $lang : 'fr'; $c = creche(); $out = []; $n = 0;
    $kids = []; foreach (rows("SELECT cp.parent_id, c.first_name, c.last_name FROM child_parent cp JOIN children c ON c.id=cp.child_id WHERE c.creche_id=? AND c.status='active' ORDER BY c.first_name", [cid()]) as $k) $kids[(int)$k['parent_id']][] = child_name($k);
    foreach (rows("SELECT DISTINCT p.id, p.full_name, p.phone, p.email FROM parents p JOIN child_parent cp ON cp.parent_id=p.id JOIN children c ON c.id=cp.child_id AND c.creche_id=p.creche_id WHERE p.creche_id=? AND c.status='active' ORDER BY p.full_name", [cid()]) as $p) {
        $st = pt_state((int)$p['id'])['state'];
        if ($st === 'active' || $st === 'off' || ($st === 'invited' && !$again)) continue;
        $row = ['id' => (int)$p['id'], 'name' => $p['full_name'], 'kids' => implode(', ', $kids[(int)$p['id']] ?? []), 'phone' => (string)$p['phone'], 'email' => (string)$p['email'], 'link' => '', 'wa' => '', 'mail' => ''];
        $hasMail = filter_var((string)$p['email'], FILTER_VALIDATE_EMAIL); $hasPhone = pt_phone_key($p['phone']) !== '';
        if (!$hasMail && !$hasPhone) { $row['mail'] = 'nocontact'; $out[] = $row; continue; }
        if ($n++ >= 150) break;   // lot raisonnable : on recommence ensuite pour les suivants
        $raw = pt_invite((int)$p['id']); if ($raw === null) continue;
        $row['link'] = pt_link($raw);
        if ($hasPhone) $row['wa'] = wa_link($p['phone'], with_lang($lang, fn() => render_tpl(t('pt_msg'), ['name' => $p['full_name'], 'creche' => $c['name'], 'url' => $row['link']])));
        if ($hasMail) { $err = mail_send((string)$p['email'], sprintf(pt_mail_strings($lang)['subject'], $c['name']), pt_mail_html($c, $p['full_name'], $row['link'], $lang), $row['link'], [], mail_opts_for((int)$c['id'])); $row['mail'] = $err === null ? 'sent' : 'fail'; }
        else $row['mail'] = 'none';
        $out[] = $row;
    }
    return $out;
}
