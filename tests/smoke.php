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
];
foreach ($expect as $table => $cols) {
    $have = $pdo->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($cols as $c) if (!in_array($c, $have, true)) $fail[] = "$table.$c manquant";
}
// contrat vitrine : version.json identique à APP_VERSION, fichiers PWA présents
$src = file_get_contents(__DIR__ . '/../src/bootstrap.php');
preg_match("/const APP_VERSION = '([^']+)'/", $src, $m);
$vj = json_decode((string)@file_get_contents(__DIR__ . '/../public/version.json'), true);
if (!isset($m[1]) || ($vj['version'] ?? null) !== $m[1]) $fail[] = 'public/version.json différent de APP_VERSION';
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
