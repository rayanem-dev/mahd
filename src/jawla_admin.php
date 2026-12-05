<?php
declare(strict_types=1);
/* API d'administration JawlaDev — LECTURE SEULE, version 1.
   Routes : GET /jawla-admin/v1/ping et GET /jawla-admin/v1/clients (voir public/jawla-admin.php).
   Indépendante de l'authentification et du compte suprême de l'application : pas de session, aucune écriture en base.
   Clé : variable d'environnement JAWLA_ADMIN_KEY (≥ 32 caractères), ou à défaut la clé 'jawla_admin_key' du config.php du SERVEUR (jamais dans le dépôt).
   Le suivi (nonces, limite d'appels, journal) est écrit dans storage/jawla/ (fichiers, jamais dans la base). */

const JD_TIME_TOLERANCE = 120;     // secondes
const JD_NONCE_KEEP = 300;         // 5 minutes
const JD_RATE_PER_MIN = 30;
const JD_MAX_CLIENTS = 2000;

function jd_key(array $cfg): string
{
    $k = getenv('JAWLA_ADMIN_KEY');
    if (!is_string($k) || $k === '') $k = (string)($_SERVER['JAWLA_ADMIN_KEY'] ?? $_ENV['JAWLA_ADMIN_KEY'] ?? '');
    if ($k === '') $k = (string)($cfg['jawla_admin_key'] ?? '');
    return strlen($k) >= 32 ? $k : '';
}
function jd_dir(): string { $d = dirname(__DIR__) . '/storage/jawla'; if (!is_dir($d)) @mkdir($d, 0750, true); return $d; }
function jd_log(string $result, string $path): void
{
    $f = jd_dir() . '/calls.log';
    if (is_file($f) && filesize($f) > 524288) { $t = (string)file_get_contents($f); file_put_contents($f, substr($t, (int)(strlen($t) / 2)), LOCK_EX); }   // garde la seconde moitié
    @file_put_contents($f, gmdate('c') . ' ' . $result . ' ' . preg_replace('/[^A-Za-z0-9_\/.-]/', '', $path) . "\n", FILE_APPEND | LOCK_EX);
}
function jd_out(int $code, ?array $body = null): never
{
    http_response_code($code);
    header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff'); header('Content-Type: application/json; charset=utf-8');
    echo $body === null ? '{}' : json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
/** 30 appels par minute et par adresse (les appels refusés comptent aussi : freine les essais de clé). */
function jd_rate_ok(): bool
{
    $f = jd_dir() . '/rate.json'; $fh = @fopen($f, 'c+'); if (!$fh) return true;
    flock($fh, LOCK_EX); $d = json_decode((string)stream_get_contents($fh), true); $min = (int)floor(time() / 60);
    if (!is_array($d) || ($d['m'] ?? 0) !== $min) $d = ['m' => $min, 'c' => []];
    $ip = substr(hash('sha256', (string)($_SERVER['REMOTE_ADDR'] ?? '')), 0, 16); $d['c'][$ip] = (int)($d['c'][$ip] ?? 0) + 1;
    if (count($d['c']) > 5000) $d['c'] = [$ip => $d['c'][$ip]];
    ftruncate($fh, 0); rewind($fh); fwrite($fh, json_encode($d)); flock($fh, LOCK_UN); fclose($fh);
    return $d['c'][$ip] <= JD_RATE_PER_MIN;
}
/** Vérifie la signature HMAC puis consomme le nonce (usage unique, 5 minutes). true = requête authentifiée. */
function jd_verify(string $key, string $method, string $path, string $body): bool
{
    $t = (int)($_SERVER['HTTP_X_JD_TIME'] ?? 0); $n = (string)($_SERVER['HTTP_X_JD_NONCE'] ?? ''); $s = (string)($_SERVER['HTTP_X_JD_SIG'] ?? '');
    if ($t <= 0 || abs(time() - $t) > JD_TIME_TOLERANCE || !preg_match('/^[a-f0-9]{16,64}$/', $n) || !preg_match('/^[a-f0-9]{64}$/', $s)) return false;
    $expected = hash_hmac('sha256', $method . "\n" . $path . "\n" . $t . "\n" . $n . "\n" . hash('sha256', $body), $key);
    if (!hash_equals($expected, $s)) return false;
    $fh = @fopen(jd_dir() . '/nonces.json', 'c+'); if (!$fh) return false;
    flock($fh, LOCK_EX); $d = json_decode((string)stream_get_contents($fh), true); $now = time(); $d = is_array($d) ? $d : [];
    foreach ($d as $k => $at) if ($now - (int)$at > JD_NONCE_KEEP) unset($d[$k]);
    $fresh = !isset($d[$n]); if ($fresh) $d[$n] = $now;
    ftruncate($fh, 0); rewind($fh); fwrite($fh, json_encode($d)); flock($fh, LOCK_UN); fclose($fh);
    return $fresh;
}
function jd_version(): string { $j = json_decode((string)@file_get_contents(__DIR__ . '/../public/version.json'), true); return (string)($j['version'] ?? ''); }

/** États de l'application → contrat : actif | essai | grace | lecture_seule | suspendu | expire | archive. */
function jd_status(array $st): string
{
    return match ($st['state']) { 'essai' => 'essai', 'grace' => 'grace', 'suspendu' => (($st['reason'] ?? '') === 'expire' ? 'expire' : 'suspendu'), default => 'actif' };
}
/** Liste des clients (lecture seule). Seuls les champs du contrat sont construits ici : rien d'autre ne peut sortir. */
function jd_clients(PDO $pdo, string $today): array
{
    require_once __DIR__ . '/multisite_core.php';
    $all = fn(string $sql) => $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    $grace = 7; try { $g = $all("SELECT v FROM ms_config WHERE k='grace_jours'"); if ($g) $grace = max(0, (int)$g[0]['v']); } catch (Throwable $e) {}
    $sites = []; try { foreach ($all('SELECT * FROM ms_sites') as $r) $sites[(int)$r['creche_id']] = $r; } catch (Throwable $e) {}
    $pay = []; try { foreach ($all('SELECT p.creche_id, p.months, p.period_from FROM ms_payments p JOIN (SELECT creche_id, MAX(id) mid FROM ms_payments GROUP BY creche_id) m ON m.mid=p.id') as $r) $pay[(int)$r['creche_id']] = $r; } catch (Throwable $e) {}
    $nUsers = []; try { foreach ($all("SELECT creche_id, COUNT(*) n FROM users WHERE creche_id IS NOT NULL AND role<>'super' AND active=1 GROUP BY creche_id") as $r) $nUsers[(int)$r['creche_id']] = (int)$r['n']; } catch (Throwable $e) {}
    $demo = []; try { foreach ($all("SELECT creche_id FROM users WHERE email='demo' AND creche_id IS NOT NULL") as $r) $demo[(int)$r['creche_id']] = true; } catch (Throwable $e) {}
    $mail = [];
    try { $rowsD = $all("SELECT creche_id, email, contact_email FROM users WHERE role='director' AND active=1 AND creche_id IS NOT NULL ORDER BY id"); }
    catch (Throwable $e) { try { $rowsD = $all("SELECT creche_id, email, NULL contact_email FROM users WHERE role='director' AND active=1 AND creche_id IS NOT NULL ORDER BY id"); } catch (Throwable $e2) { $rowsD = []; } }
    foreach ($rowsD as $r) { $c = (int)$r['creche_id']; if (isset($mail[$c])) continue; foreach ([$r['contact_email'] ?? '', $r['email'] ?? ''] as $m) if (filter_var((string)$m, FILTER_VALIDATE_EMAIL)) { $mail[$c] = (string)$m; break; } }
    $last = []; try { foreach ($all("SELECT creche_id, MAX(created_at) at FROM activity_log WHERE action='login' GROUP BY creche_id") as $r) $last[(int)$r['creche_id']] = (string)$r['at']; } catch (Throwable $e) {}
    $out = [];
    foreach ($all('SELECT id, name, active, created_at FROM creches ORDER BY id LIMIT ' . JD_MAX_CLIENTS) as $c) {
        $id = (int)$c['id']; if (isset($demo[$id])) continue;   // la démonstration publique n'est pas un client
        $site = $sites[$id] ?? null; $st = ms_compute($site, $today, $grace, (bool)$c['active']);
        $type = 'autre'; $debut = null; $fin = null;
        if ($site) {
            if (($site['statut'] ?? '') === 'essai' || (!$site['licence_fin'] && $site['essai_fin'])) { $type = 'essai'; $debut = $site['created_at'] ? substr((string)$site['created_at'], 0, 10) : null; $fin = $site['essai_fin'] ?: null; }
            elseif ($site['licence_fin']) { $type = ((int)($pay[$id]['months'] ?? 1) >= 12) ? 'annuel' : 'mensuel'; $debut = !empty($pay[$id]['period_from']) ? (string)$pay[$id]['period_from'] : null; $fin = (string)$site['licence_fin']; }
        }
        $out[] = ['id' => (string)$id, 'nom' => (string)$c['name'], 'contact_email' => $mail[$id] ?? null,
            'licence' => ['type' => $type, 'debut' => $debut, 'fin' => $fin, 'statut' => jd_status($st)],
            'utilisateurs' => $nUsers[$id] ?? 0, 'limite_utilisateurs' => null, 'modules' => null,
            'cree' => $c['created_at'] ? substr((string)$c['created_at'], 0, 10) : null,
            'derniere_connexion' => !empty($last[$id]) ? date('c', strtotime($last[$id])) : null];
    }
    return $out;
}
/** Point d'entrée de la route : répond et termine. */
function jd_handle(): never
{
    $cfg = is_file(dirname(__DIR__) . '/config.php') ? (array)require dirname(__DIR__) . '/config.php' : [];
    date_default_timezone_set((string)($cfg['timezone'] ?? 'UTC'));
    $path = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH); $method = (string)($_SERVER['REQUEST_METHOD'] ?? '');
    if (empty($_SERVER['HTTPS']) && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') !== 'https') { jd_log('http', $path); jd_out(403); }
    $key = jd_key($cfg);
    if ($key === '') { jd_log('503', $path); jd_out(503); }
    if (!jd_rate_ok()) { jd_log('429', $path); jd_out(429); }
    $isPing = $path === '/jawla-admin/v1/ping'; $isClients = $path === '/jawla-admin/v1/clients';
    if (!$isPing && !$isClients) { jd_log('404', $path); jd_out(404); }
    if ($method !== 'GET') { jd_log('405', $path); jd_out(405); }
    if (!jd_verify($key, $method, $path, (string)file_get_contents('php://input'))) { jd_log('401', $path); jd_out(401); }
    $head = ['api' => 1, 'app' => 'mahd', 'version' => jd_version()];
    if ($isPing) { jd_log('200', $path); jd_out(200, $head); }
    try {
        $pdo = new PDO("mysql:host={$cfg['db_host']};dbname={$cfg['db_name']};charset=utf8mb4", (string)$cfg['db_user'], (string)$cfg['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $pdo->exec("SET time_zone = '" . date('P') . "'");
        $clients = jd_clients($pdo, date('Y-m-d'));
    } catch (Throwable $e) { error_log('Mahd jawla-admin: ' . $e->getMessage()); jd_log('500', $path); jd_out(500); }
    jd_log('200', $path);
    jd_out(200, $head + ['generated' => date('c'), 'clients' => $clients]);
}
