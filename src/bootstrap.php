<?php
declare(strict_types=1);

$GLOBALS['cfg'] = is_file(__DIR__ . '/../config.php') ? require __DIR__ . '/../config.php' : null;
if ($GLOBALS['cfg'] === null && basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'install.php') {
    header('Location: install.php');
    exit;
}
$GLOBALS['cfg'] = $GLOBALS['cfg'] ?? ['timezone' => 'Africa/Algiers', 'default_lang' => 'ar', 'base_url' => ''];
date_default_timezone_set($GLOBALS['cfg']['timezone']);

set_exception_handler(function (Throwable $e): void {   // jamais de détail technique à l'écran (sauf 'debug' => true dans config.php)
    error_log('Mahd: ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
    if (!headers_sent()) { http_response_code(500); header('Content-Type: text/html; charset=utf-8'); }
    while (ob_get_level() > 0) ob_end_clean();
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><body style="font-family:sans-serif;text-align:center;padding:3rem"><h2>Erreur interne / خطأ داخلي</h2><p>Réessayez ou contactez le support. / أعد المحاولة أو اتصل بالدعم.</p>';
    if (!empty($GLOBALS['cfg']['debug'])) echo '<pre dir="ltr">Fatal error: ' . htmlspecialchars($e->getMessage()) . '</pre>';
});
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
session_start();

/** Politique de contenu (CSP) : scripts uniquement de ce site ou portant le nonce de la requête ; interrupteur : 'csp' => false dans config.php. */
function csp_nonce(): string { static $n = null; return $n ??= rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '='); }
if (($GLOBALS['cfg']['csp'] ?? true) !== false && !headers_sent() && PHP_SAPI !== 'cli') {
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-" . csp_nonce() . "'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; media-src 'self' blob:; font-src 'self' data:; "
        . "connect-src 'self' https://naim.jawladev.com; frame-src https://www.openstreetmap.org; object-src 'none'; base-uri 'self'; form-action 'self' https://wa.me https://api.whatsapp.com https://web.whatsapp.com; frame-ancestors 'self'");
}

require __DIR__ . '/lang.php';

/** Version publiée : doit être identique à public/version.json (contrôlé par tests/smoke.php). Format AAAA.MM.JJ.n */
const APP_VERSION = '2026.12.17.35';

/* ---------- Base de données ---------- */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = $GLOBALS['cfg'];
        $pdo = new PDO(
            "mysql:host={$c['db_host']};dbname={$c['db_name']};charset=utf8mb4",
            $c['db_user'],
            $c['db_pass'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
        );
        $pdo->exec("SET time_zone = '" . date('P') . "'");
    }
    return $pdo;
}
function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    if (preg_match('/^\s*(INSERT|UPDATE|DELETE|REPLACE)\b/i', $sql)) $GLOBALS['db_writes'] = ($GLOBALS['db_writes'] ?? 0) + $st->rowCount();   // sert au journal d'activité
    return $st;
}
function row(string $sql, array $p = []): ?array { $r = q($sql, $p)->fetch(); return $r ?: null; }
function rows(string $sql, array $p = []): array { return q($sql, $p)->fetchAll(); }
function val(string $sql, array $p = []) { $r = q($sql, $p)->fetchColumn(); return $r === false ? null : $r; }

/* ---------- Helpers ---------- */
function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function url(string $p = 'dashboard', array $args = []): string
{
    $args = ['p' => $p] + $args;
    return ($GLOBALS['cfg']['base_url'] ?? '') . '/index.php?' . http_build_query($args);
}
function redirect(string $to): never { header('Location: ' . $to); exit; }
function flash(?string $msg = null, string $type = 'ok')
{
    if ($msg !== null) { $_SESSION['flash'][] = [$type, $msg]; return; }
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}
function csrf(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(24));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . e(csrf()) . '">'; }
function check_csrf(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $ok = isset($_POST['_csrf']) && hash_equals($_SESSION['csrf'] ?? '', (string)$_POST['_csrf']);
        if (!$ok) { http_response_code(419); exit('Session expirée / انتهت الجلسة'); }
    }
}
function is_post(): bool { return $_SERVER['REQUEST_METHOD'] === 'POST'; }
/** Montant saisi : 0 si illisible ou trop grand pour la base (évite une erreur 500). */
function amount_in(string $k): float { $v = round((float)str_replace([',', ' '], ['.', ''], post($k)), 2); return ($v > 0 && $v <= 99999999) ? $v : 0.0; }
/** Date AAAA-MM-JJ valide saisie, sinon $default. */
function date_in(string $k, string $default = ''): string { $v = post($k); return (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && checkdate((int)substr($v, 5, 2), (int)substr($v, 8, 2), (int)substr($v, 0, 4))) ? $v : $default; }
function post(string $k, $d = ''): string { return trim((string)($_POST[$k] ?? $d)); }
/** Montant (ex. « 14 000 DA »). Affichage : isolé gauche→droite pour rester lisible en arabe ; $plain = true pour du texte brut (messages WhatsApp). */
function money($n, bool $plain = false): string
{
    $s = number_format((float)$n, 0, ',', ' ') . ' ' . setting('currency_label', 'DA');
    return $plain ? $s : "\u{2066}" . htmlspecialchars($s, ENT_QUOTES, 'UTF-8') . "\u{2069}";   // le libellé de monnaie est saisi par la direction : jamais injecté tel quel dans la page
}
function age_label($birth): string
{
    if (!$birth) return '';
    $d = (new DateTime($birth))->diff(new DateTime());
    $m = $d->y * 12 + $d->m;
    return $m < 24 ? $m . ' ' . t('months') : $d->y . ' ' . t('years');
}
function phone_digits(?string $phone): string
{
    $d = preg_replace('/\D+/', '', (string)$phone);
    $cc = setting('country_code', '213');
    if ($d === '') return '';
    if (str_starts_with($d, '00')) return substr($d, 2);
    if (str_starts_with($d, '0')) return $cc . substr($d, 1);
    return $d;
}

/* ---------- Authentification & multi-crèche ---------- */
function pw_fp(string $hash): string { return substr(hash('sha256', $hash), 0, 24); }
/** Après un changement de mot de passe fait par la personne connectée elle-même : sa session reste ouverte, les autres se ferment. */
function pw_session_keep(int $uid): void { if ($uid === (int)($_SESSION['uid'] ?? 0)) $_SESSION['pwf'] = pw_fp((string)val('SELECT password_hash FROM users WHERE id=?', [$uid])); }
function user(): ?array
{
    static $u = false;
    if ($u === false) {
        $u = isset($_SESSION['uid']) ? row('SELECT * FROM users WHERE id=? AND active=1', [$_SESSION['uid']]) : null;
        /* Changement de mot de passe = les autres sessions de cette personne sont fermées : la session garde l'empreinte du mot de passe avec lequel elle a été ouverte. */
        if ($u && !ms_in_support()) {
            $fp = pw_fp((string)$u['password_hash']);
            if (!isset($_SESSION['pwf'])) $_SESSION['pwf'] = $fp;
            elseif (!hash_equals((string)$_SESSION['pwf'], $fp)) { unset($_SESSION['uid'], $_SESSION['pwf'], $_SESSION['creche_id']); $u = null; }
        }
    }
    return $u;
}
function require_login(): array
{
    $u = user();
    if (!$u) redirect(url('login'));
    return $u;
}
function is_super(): bool { return (user()['role'] ?? '') === 'super'; }
function is_director(): bool { return in_array(user()['role'] ?? '', ['super', 'director'], true); }
function require_director(): void { if (!is_director()) { http_response_code(403); exit(t('forbidden')); } }

/** Identifiant de la crèche courante : tout est filtré dessus (isolation multi-crèche). */
function cid(): int
{
    $u = user();
    if (!$u) return 0;
    if ($u['role'] === 'super') {
        $id = (int)($_SESSION['creche_id'] ?? 0);
        if (!$id || !val('SELECT id FROM creches WHERE id=?', [$id])) {
            $id = (int)val('SELECT id FROM creches ORDER BY id LIMIT 1');
            $_SESSION['creche_id'] = $id;
        }
        return $id;
    }
    return (int)$u['creche_id'];
}
function creche(): ?array { static $c = []; $id = cid(); return $c[$id] ??= row('SELECT * FROM creches WHERE id=?', [$id]); }

function setting(string $k, $default = null)
{
    static $cache = [];
    $id = cid();
    if (!isset($cache[$id])) {
        $cache[$id] = $id ? array_column(rows('SELECT k,v FROM settings WHERE creche_id=?', [$id]), 'v', 'k') : [];
    }
    return $cache[$id][$k] ?? $default;
}
function set_setting(string $k, string $v): void
{
    q('INSERT INTO settings (creche_id,k,v) VALUES (?,?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)', [cid(), $k, $v]);
}

/* ---------- Domaine ---------- */
function next_reg_no(): int { return (int)val('SELECT COALESCE(MAX(reg_no),0)+1 FROM children WHERE creche_id=?', [cid()]); }
function new_code(): string
{
    do {
        $c = strtoupper(bin2hex(random_bytes(5)));
    } while (val('SELECT id FROM children WHERE code=?', [$c]) || val('SELECT id FROM staff WHERE code=?', [$c]));
    return $c;
}
/** Code d'année scolaire (ex. 2026-27) : l'année commence en août. */
function school_year_of(?string $date = null): string
{
    $d = new DateTime($date ?: 'now');
    $y = (int)$d->format('Y');
    if ((int)$d->format('n') < 8) $y--;
    return $y . '-' . substr((string)($y + 1), 2);
}
function school_years(): array
{
    $ys = array_column(rows('SELECT DISTINCT school_year FROM children WHERE creche_id=? AND school_year IS NOT NULL', [cid()]), 'school_year');
    $ys[] = school_year_of();
    $ys = array_unique($ys);
    rsort($ys);
    return $ys;
}
/** Personnes habilitées à récupérer l'enfant : parents liés (can_pickup) + personnes autorisées ajoutées. */
function pickups(int $childId): array
{
    $out = [];
    foreach (rows('SELECT p.full_name, cp.relation FROM parents p JOIN child_parent cp ON cp.parent_id=p.id WHERE cp.child_id=? AND cp.can_pickup=1 AND p.creche_id=?', [$childId, cid()]) as $r) {
        $out[] = ['name' => $r['full_name'], 'rel' => $r['relation']];
    }
    foreach (rows('SELECT full_name, relation FROM authorized_pickups WHERE child_id=? AND creche_id=?', [$childId, cid()]) as $r) {
        $out[] = ['name' => $r['full_name'], 'rel' => (string)$r['relation']];
    }
    return $out;
}
function late_after(): string { return (string)setting('late_after', '09:00'); }
function child_name(array $c): string { return trim($c['first_name'] . ' ' . $c['last_name']); }

function default_templates(): array
{
    return [
        'arrival'  => ['on' => '1', 'body' => t('tpl_arrival')],
        'departure' => ['on' => '1', 'body' => t('tpl_departure')],
        'absence'  => ['on' => '1', 'body' => t('tpl_absence')],
        'payment'  => ['on' => '1', 'body' => t('tpl_payment')],
        'welcome'  => ['on' => '1', 'body' => t('tpl_welcome')],
        'birthday' => ['on' => '1', 'body' => t('tpl_birthday')],
        'paid'     => ['on' => '1', 'body' => t('tpl_paid')],
    ];
}
function template(string $kind): array
{
    $d = default_templates()[$kind] ?? ['on' => '1', 'body' => ''];
    return ['on' => setting("tpl_{$kind}_on", $d['on']) === '1', 'body' => setting("tpl_{$kind}_body", $d['body'])];
}
function render_tpl(string $body, array $vars): string
{
    $map = [];
    foreach ($vars as $k => $v) $map['{' . $k . '}'] = (string)$v;
    return strtr($body, $map);
}
function wa_link(string $phone, string $text): string
{
    return 'https://wa.me/' . phone_digits($phone) . '?text=' . rawurlencode($text);
}
/** Parent principal (premier lié) d'un enfant. */
function main_parent(int $childId): ?array
{
    return row('SELECT p.* FROM parents p JOIN child_parent cp ON cp.parent_id=p.id WHERE cp.child_id=? AND p.creche_id=? ORDER BY cp.can_pickup DESC, p.id LIMIT 1', [$childId, cid()]);
}
function get_child(int $id): ?array { return row('SELECT * FROM children WHERE id=? AND creche_id=?', [$id, cid()]); }

/**
 * Met un message en file « à envoyer » (jamais d'envoi automatique : l'utilisateur ouvre WhatsApp en un clic).
 * Retourne l'id du message, ou null si le modèle est désactivé, si le parent n'a pas de téléphone, ou si $dedupe existe déjà.
 */
function enqueue_message(string $kind, array $child, array $vars = [], ?string $dedupe = null, string $suffix = ''): ?int
{
    $tpl = template($kind);
    $parent = main_parent((int)$child['id']);
    if (!$tpl['on'] || !$parent || phone_digits($parent['phone']) === '') return null;
    $body = render_tpl($tpl['body'], $vars + ['child' => child_name($child), 'creche' => creche()['name'], 'time' => date('H:i'), 'period' => date('Y-m'), 'remaining' => '']) . $suffix;
    try {
        q("INSERT INTO messages (creche_id,parent_id,child_id,kind,body,created_by,status,dedupe) VALUES (?,?,?,?,?,?,'pending',?)",
            [cid(), $parent['id'], $child['id'], $kind, $body, user()['id'] ?? null, $dedupe]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') return null;   // déjà en file / déjà envoyé (dedupe)
        throw $e;
    }
    return (int)db()->lastInsertId();
}
/** Anniversaires du jour : 1 message en file par enfant et par an. */
function ensure_birthday_messages(): void
{
    if (!template('birthday')['on']) return;
    foreach (rows('SELECT * FROM children WHERE creche_id=? AND status="active" AND birth_date IS NOT NULL AND DATE_FORMAT(birth_date,"%m-%d")=DATE_FORMAT(CURDATE(),"%m-%d")', [cid()]) as $c) {
        enqueue_message('birthday', $c, [], 'birthday-' . $c['id'] . '-' . date('Y'));
    }
}
function pending_count(): int { return (int)val("SELECT COUNT(*) FROM messages WHERE creche_id=? AND status='pending'", [cid()]); }

require __DIR__ . '/backup.php';
require __DIR__ . '/backup_scope.php';
require __DIR__ . '/sauvegardes_mahd.php';
require __DIR__ . '/help.php';
require __DIR__ . '/auth_reset.php';
require __DIR__ . '/activity.php';
require __DIR__ . '/xlsx.php';
require __DIR__ . '/doc.php';
require __DIR__ . '/mailer.php';
require __DIR__ . '/report.php';
require __DIR__ . '/receipt.php';
require __DIR__ . '/portal.php';
require __DIR__ . '/staffrecap.php';
require __DIR__ . '/rcenter.php';
require __DIR__ . '/photos.php';
require __DIR__ . '/brand.php';
require __DIR__ . '/dashviz.php';
require __DIR__ . '/cards.php';
require __DIR__ . '/throttle.php';
require __DIR__ . '/perms.php';
require __DIR__ . '/expenses.php';
require __DIR__ . '/fees.php';
require __DIR__ . '/children_actions.php';
require __DIR__ . '/multisite.php';
require __DIR__ . '/demo.php';
require __DIR__ . '/chrome.php';
