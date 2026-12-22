<?php
declare(strict_types=1);
// Test de fumée CI : schéma + migrations sur une base vide, idempotence, colonnes/tables attendues.
// Usage : DB_HOST=127.0.0.1 DB_NAME=mahd DB_USER=root DB_PASS=root php tests/smoke.php
require __DIR__ . '/../src/migrate.php';
$pdo = new PDO(
    sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', getenv('DB_HOST') ?: '127.0.0.1', getenv('DB_NAME') ?: 'mahd'),
    getenv('DB_USER') ?: 'root', getenv('DB_PASS') ?: '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
foreach (array_filter(array_map('trim', explode(';', file_get_contents(__DIR__ . '/../sql/schema.sql')))) as $stmt) $pdo->exec($stmt);

$applied = run_migrations($pdo);
$again = run_migrations($pdo);
$fail = [];
if (!$applied) $fail[] = 'aucune migration appliquée';
if ($again) $fail[] = 'migrations non idempotentes : ' . implode(',', $again);

$expect = [
    'children' => ['school_year', 'registration_fee', 'transport_fee', 'medical_notes', 'leave_reason', 'transport_info', 'activities'],
    'attendance' => ['status'], 'payments' => ['kind'], 'staff' => ['code', 'is_educator'],
    'messages' => ['status', 'sent_at', 'dedupe'], 'section_capacity' => ['capacity'], 'menus' => ['lunch'], 'vaccinations' => ['due_on'], 'child_documents' => ['stored_name'],
    'authorized_pickups' => ['child_id'], 'staff_attendance' => ['staff_id'], 'staff_payments' => ['amount'], 'payment_promises' => ['promised_date'],
    'ms_config' => ['k'], 'ms_sites' => ['statut', 'essai_fin', 'licence_fin'], 'ms_payments' => ['doc_kind', 'doc_no'], 'ms_prospects' => ['statut'], 'ms_audit' => ['event'], 'password_resets' => ['token_hash', 'expires_at', 'used_at'],
    'photos' => ['file', 'taken_on'], 'photo_consents' => ['level', 'text_version'], 'photo_children' => ['photo_id'], 'portal_accounts' => ['parent_id', 'password_hash', 'invite_hash', 'phone_key'], 'activity_log' => ['creche_id', 'action', 'label', 'detail'], 'report_log' => ['creche_id', 'kind', 'day', 'ok'],
];
foreach ($expect as $table => $cols) {
    $have = $pdo->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($cols as $c) if (!in_array($c, $have, true)) $fail[] = "$table.$c manquant";
}
// multisite : logique pure des états de licence
require __DIR__ . '/../src/multisite_core.php';
if (ms_add_months('2026-01-31', 1) !== '2026-02-28') $fail[] = 'ms_add_months fin de mois';
$c = ms_compute(['statut' => 'essai', 'essai_fin' => '2026-12-10', 'licence_fin' => null], '2026-12-02', 7);
if ($c['state'] !== 'essai') $fail[] = 'ms_compute essai';
$c = ms_compute(['statut' => 'essai', 'essai_fin' => '2026-12-01', 'licence_fin' => null], '2026-12-02', 7);
if ($c['state'] !== 'grace') $fail[] = 'ms_compute grâce';
$c = ms_compute(['statut' => 'essai', 'essai_fin' => '2026-11-20', 'licence_fin' => null], '2026-12-02', 7);
if ($c['state'] !== 'suspendu') $fail[] = 'ms_compute suspendu';
$c = ms_compute(['statut' => 'actif', 'essai_fin' => null, 'licence_fin' => '2026-12-01'], '2026-12-02', 7);
if ($c['state'] !== 'grace') $fail[] = 'ms_compute licence grâce';
if (ms_compute(null, '2026-12-02', 7)['state'] !== 'actif') $fail[] = 'ms_compute sans site = actif';
// contrat vitrine : version.json identique à APP_VERSION, fichiers PWA présents
$src = file_get_contents(__DIR__ . '/../src/bootstrap.php');
preg_match("/const APP_VERSION = '([^']+)'/", $src, $m);
$vj = json_decode((string)@file_get_contents(__DIR__ . '/../public/version.json'), true);
if (!isset($m[1]) || ($vj['version'] ?? null) !== $m[1]) $fail[] = 'public/version.json différent de APP_VERSION';
// base de connaissances de Naïm : générée depuis l'aide intégrée, doit être à jour (php tests/naim_kb.php --write)
exec('php ' . escapeshellarg(__DIR__ . '/naim_kb.php') . ' --check 2>&1', $nk, $nkc); if ($nkc !== 0) $fail[] = 'public/naim-kb.json : ' . implode(' ', $nk);
$nj = json_decode((string)@file_get_contents(__DIR__ . '/../public/nouveautes.json'), true);
$nv = $nj['versions'] ?? [];
if (!$nv || ($nv[0]['version'] ?? null) !== ($m[1] ?? '') || count($nv) > 20) $fail[] = 'public/nouveautes.json : la 1re version doit être APP_VERSION (20 versions max)';
foreach ($nv as $x) foreach (['fr', 'en', 'ar'] as $lg) if (empty($x[$lg][0]) || !preg_match('/^\\d{4}-\\d\\d-\\d\\d$/', (string)($x['date'] ?? ''))) $fail[] = 'nouveautes.json : ' . ($x['version'] ?? '?') . " sans texte $lg ou date";
foreach (['icon-512.png', 'icon-192.png', 'icon-maskable-512.png', 'apple-touch-icon.png', 'manifest.json', 'sw.js', '.htaccess'] as $f) if (!is_file(__DIR__ . '/../public/' . $f)) $fail[] = "public/$f manquant";
if (preg_match('/github\.io|raw\.githubusercontent\.com/', (string)@shell_exec('cat ' . escapeshellarg(__DIR__ . '/../public/manifest.json')))) $fail[] = 'adresse GitHub dans le manifeste';
// insertion de bout en bout
$pdo->exec("INSERT INTO creches (name) VALUES ('CI')");
$cid = (int)$pdo->lastInsertId();
$pdo->exec("INSERT INTO children (creche_id,reg_no,code,first_name,last_name,enroll_date,status,school_year) VALUES ($cid,1,'CODE000001','A','B','2026-09-01','waiting','2026-27')");
$pdo->exec("INSERT INTO staff (creche_id,full_name,code) VALUES ($cid,'S','STAFF00001')");
$pdo->exec("INSERT INTO payments (creche_id,child_id,period,amount,paid_at,kind) SELECT $cid,id,'2026-27',100,'2026-09-02','registration' FROM children WHERE creche_id=$cid");

if ($fail) { fwrite(STDERR, "ÉCHEC :\n- " . implode("\n- ", $fail) . "\n"); exit(1); }
echo "OK : " . count($applied) . " migration(s) appliquée(s), idempotent.\n";
