<?php
/* Personnes, fonctions et droits.
   - Une PERSONNE = un accès (users) + une fiche personnel (staff) reliés par users.staff_id, créés ensemble depuis la page Utilisateurs.
   - Une FONCTION (secrétaire, éducatrice…) est une étiquette qui pré-coche des droits ; la directrice en ajoute et modifie les droits un par un.
   - Les DROITS sont des cases à cocher par personne (users.perms, liste séparée par des virgules). perms NULL = ancien compte « employé » : droits d'avant.
   Pointage : « presences » = pointer les ENFANTS ; « staffatt » = pointer le PERSONNEL, jamais coché par défaut (la directrice désigne qui peut le faire, sinon les collègues se pointeraient entre eux).
   La directrice (et le super-administrateur) ont toujours tous les droits ; Réglages, Utilisateurs et Journal restent à elle seule. */

const PERM_KEYS = ['presences', 'staffatt', 'children', 'parents', 'payments', 'finance', 'photos', 'health', 'messages'];
const PERMS_LEGACY = ['presences', 'children', 'parents', 'payments', 'photos', 'health', 'messages'];   // ce qu'un employé pouvait déjà faire
/** Page → droit nécessaire. Les pages absentes sont ouvertes à toute personne connectée. */
const PAGE_PERM = ['children' => 'children', 'parents' => 'parents', 'attendance' => 'presences', 'payments' => 'payments', 'messages' => 'messages',
                   'photos' => 'photos', 'staff' => 'finance', 'report' => 'finance', 'reports' => 'finance', 'expenses' => 'finance'];
const PAGES_DIRECTOR = ['settings', 'activity', 'users'];
const PAGES_SUPER = ['clients', 'creches'];

function perm_catalog(): array
{
    return [
        'presences' => [rx('Pointer les enfants (arrivées et départs)', 'تسجيل حضور الأطفال (الوصول والمغادرة)', 'Record children\'s attendance (arrivals and departures)'), '🕘'],
        'staffatt' => [rx('Pointer le personnel (réservé à la personne désignée par la direction)', 'تسجيل حضور الموظفين (مخصص للشخص الذي تعيّنه الإدارة)', 'Record staff attendance (only the person the director designates)'), '🪪'],
        'children' => [rx('Gérer les enfants', 'إدارة الأطفال', 'Manage children'), '🧸'],
        'parents' => [rx('Voir et gérer les parents', 'عرض وإدارة الأولياء', 'See and manage parents'), '👪'],
        'payments' => [rx('Voir et encaisser les paiements', 'عرض وتحصيل المدفوعات', 'See and collect payments'), '💰'],
        'finance' => [rx('Finance complète (rapports, dépenses, paie, montants)', 'المالية الكاملة (تقارير، مصاريف، رواتب، مبالغ)', 'Full finance (reports, expenses, payroll, amounts)'), '📊'],
        'photos' => [rx('Envoyer des photos', 'إرسال الصور', 'Upload photos'), '📷'],
        'health' => [rx('Voir la santé et les allergies', 'عرض الصحة والحساسية', 'See health and allergies'), '💊'],
        'messages' => [rx('Communication avec les parents', 'التواصل مع الأولياء', 'Communicate with parents'), '💬'],
    ];
}
function perm_clean($list): string
{
    $l = is_array($list) ? $list : explode(',', (string)$list);
    return implode(',', array_values(array_intersect(PERM_KEYS, array_map('trim', $l))));
}
/** Droits effectifs d'un compte (liste de clés). */
function perms_of(?array $u): array
{
    if (!$u) return [];
    if (in_array($u['role'] ?? '', ['super', 'director'], true)) return PERM_KEYS;
    $p = $u['perms'] ?? null;
    $l = $p === null ? PERMS_LEGACY : array_values(array_filter(explode(',', (string)$p)));
    if (in_array('finance', $l, true) && !in_array('payments', $l, true)) $l[] = 'payments';
    return $l;
}
function has_perm(string $p, ?array $u = null): bool { return in_array($p, perms_of($u ?? user()), true); }
function require_perm(string $p): void { if (!has_perm($p)) { http_response_code(403); exit(t('forbidden')); } }
function can_page(string $p): bool
{
    if (in_array($p, PAGES_SUPER, true)) return is_super();
    if (in_array($p, PAGES_DIRECTOR, true)) return is_director();
    if ($p === 'attendance') return has_perm('presences') || has_perm('staffatt');   // la page sert aux deux pointages ; chaque onglet vérifie son droit
    return !isset(PAGE_PERM[$p]) || has_perm(PAGE_PERM[$p]);
}

/* ---------- Fonctions ---------- */
function fn_defaults(): array
{
    return [
        [rx('Secrétaire', 'سكرتيرة', 'Secretary'), 'presences,children,parents,payments,photos,health,messages', 0],
        [rx('Éducatrice', 'مربية', 'Educator'), 'presences,children,parents,photos,health,messages', 1],
        [rx('Assistante', 'مساعدة', 'Assistant'), 'presences,children,photos,health', 1],
        [rx('Cuisinière', 'طباخة', 'Cook'), 'health', 0],
        [rx('Agent d\'entretien', 'عامل نظافة', 'Cleaner'), '', 0],
        [rx('Chauffeur', 'سائق', 'Driver'), '', 0],
    ];
}
/** Crée les fonctions de départ d'une crèche si elle n'en a aucune. */
function fn_ensure(int $cid): void
{
    try {
        if ((int)val('SELECT COUNT(*) FROM staff_functions WHERE creche_id=?', [$cid]) > 0) return;
        foreach (fn_defaults() as $i => [$n, $p, $ed]) q('INSERT IGNORE INTO staff_functions (creche_id,name,perms,educator,sort) VALUES (?,?,?,?,?)', [$cid, $n, $p, $ed, $i]);
    } catch (Throwable $e) {}
}
function fn_list(int $cid): array { fn_ensure($cid); try { return rows('SELECT * FROM staff_functions WHERE creche_id=? ORDER BY sort, name', [$cid]); } catch (Throwable $e) { return []; } }

/* ---------- Identifiants ---------- */
function pm_gen_password(int $n = 10): string
{
    $al = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789'; $o = '';
    for ($i = 0; $i < $n; $i++) $o .= $al[random_int(0, strlen($al) - 1)];
    return $o;
}
/** Identifiant proposé : prenom.nom + code de la crèche (unique dans toute l'application). */
function pm_login_suggest(string $name, array $c): string
{
    $b = cr_slugify($name); $b = $b !== '' ? str_replace('-', '.', $b) : 'personne';
    $suffix = !empty($c['slug']) ? '.' . $c['slug'] : '';
    $try = substr($b, 0, 40) . $suffix; $i = 2;
    while (val('SELECT id FROM users WHERE email=?', [$try])) { $try = substr($b, 0, 40) . $i . $suffix; $i++; }
    return $try;
}
function pm_strings(string $lang): array
{
    $S = [
        'fr' => ['subject' => 'Vos accès à %s', 'hello' => 'Bonjour %s,', 'intro' => 'Votre accès à l\'espace de gestion de %s est prêt.', 'code' => 'Code de la crèche', 'login' => 'Identifiant', 'pw' => 'Mot de passe', 'open' => 'Se connecter',
                 'note' => 'Conservez ces informations pour vous. Vous pouvez changer votre mot de passe dans « Mon compte ».', 'role' => 'Fonction', 'dir' => 'ltr'],
        'ar' => ['subject' => 'بيانات دخولكم إلى %s', 'hello' => 'مرحبا %s،', 'intro' => 'تم تجهيز دخولكم إلى فضاء تسيير %s.', 'code' => 'رمز الحضانة', 'login' => 'المعرّف', 'pw' => 'كلمة المرور', 'open' => 'تسجيل الدخول',
                 'note' => 'احتفظوا بهذه المعلومات لأنفسكم. يمكنكم تغيير كلمة المرور من «حسابي».', 'role' => 'الوظيفة', 'dir' => 'rtl'],
        'en' => ['subject' => 'Your access to %s', 'hello' => 'Hello %s,', 'intro' => 'Your access to the %s management space is ready.', 'code' => 'Crèche code', 'login' => 'Login', 'pw' => 'Password', 'open' => 'Sign in',
                 'note' => 'Keep this information to yourself. You can change your password in "My account".', 'role' => 'Role', 'dir' => 'ltr'],
    ];
    return $S[$lang] ?? $S['fr'];
}
function pm_wa_text(array $c, string $name, string $login, string $pw, string $lang, string $fn = ''): string
{
    $s = pm_strings($lang);
    return sprintf($s['hello'], $name) . "\n" . sprintf($s['intro'], $c['name']) . "\n\n" . ($fn !== '' ? $s['role'] . ' : ' . $fn . "\n" : '')
        . $s['code'] . ' : ' . ($c['slug'] ?? '') . "\n" . $s['login'] . ' : ' . $login . "\n" . $s['pw'] . ' : ' . $pw . "\n\n" . $s['open'] . ' : ' . cr_login_url($c) . "\n\n" . $s['note'];
}
/** E-mail HTML aux couleurs de la crèche (logo, couleur, nom). */
function pm_mail_html(array $c, string $name, string $login, string $pw, string $lang, string $fn = ''): string
{
    $s = pm_strings($lang); $E = fn($x) => htmlspecialchars((string)$x, ENT_QUOTES, 'UTF-8'); $pri = cr_pri($c); $logo = cr_logo_url($c, true);
    $row = fn($k, $v) => '<tr><td style="padding:8px 12px;color:#6b7280;font-size:13px;border-bottom:1px solid #eef0f6">' . $E($k) . '</td><td style="padding:8px 12px;font:600 15px monospace;border-bottom:1px solid #eef0f6;direction:ltr;text-align:left">' . $E($v) . '</td></tr>';
    return '<div dir="' . $s['dir'] . '" style="font-family:system-ui,Segoe UI,Arial,sans-serif;max-width:560px;margin:0 auto;background:#fff;border:1px solid #e5e7f2;border-radius:16px;overflow:hidden">'
        . '<div style="background:' . $E($pri) . ';padding:22px;text-align:center;color:#fff">' . ($logo ? '<img src="' . $E($logo) . '" alt="" style="max-height:64px;max-width:200px;background:#fff;border-radius:12px;padding:6px;margin-bottom:8px"><br>' : '')
        . '<span style="font-size:20px;font-weight:700">' . $E($c['name']) . '</span></div>'
        . '<div style="padding:22px;color:#1f2340"><p style="font-size:16px;margin:0 0 8px">' . $E(sprintf($s['hello'], $name)) . '</p><p style="margin:0 0 14px">' . $E(sprintf($s['intro'], $c['name'])) . '</p>'
        . '<table style="width:100%;border-collapse:collapse;background:#f7f8fd;border-radius:12px">' . ($fn !== '' ? $row($s['role'], $fn) : '') . $row($s['code'], (string)($c['slug'] ?? '')) . $row($s['login'], $login) . $row($s['pw'], $pw) . '</table>'
        . '<p style="text-align:center;margin:20px 0"><a href="' . $E(cr_login_url($c)) . '" style="background:' . $E($pri) . ';color:#fff;text-decoration:none;padding:12px 26px;border-radius:99px;font-weight:600;display:inline-block">' . $E($s['open']) . '</a></p>'
        . '<p style="font-size:12px;color:#6b7280;margin:0">' . $E($s['note']) . '</p></div>'
        . '<div style="padding:10px;text-align:center;font-size:11px;color:#9aa0b4;border-top:1px solid #eef0f6">' . $E(rx('Propulsé par Mahd', 'مطور من مهد', 'Powered by Mahd')) . '</div></div>';
}
/** Envoie les accès par e-mail ; null = envoyé, sinon message d'erreur. */
function pm_send_mail(array $c, string $to, string $name, string $login, string $pw, string $lang, string $fn = ''): ?string
{
    $s = pm_strings($lang);
    return mail_send($to, sprintf($s['subject'], $c['name']), pm_mail_html($c, $name, $login, $pw, $lang, $fn), pm_wa_text($c, $name, $login, $pw, $lang, $fn), [], mail_opts_for((int)$c['id']));
}
