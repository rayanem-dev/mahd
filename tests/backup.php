<?php
declare(strict_types=1);
// Test des sauvegardes : aller-retour complet (base + documents), restauration, fichiers piégés, jeton cron.
// Usage : php tests/backup.php <dossier de l'application de test> [url du serveur]   (lancé par tests/isolation.sh)
$app = $argv[1] ?? ''; $srv = $argv[2] ?? 'http://127.0.0.1:8098';
if (!is_dir("$app/src")) { fwrite(STDERR, "usage : php tests/backup.php <app> [url]\n"); exit(2); }
chdir("$app/public"); $_SERVER += ['REQUEST_METHOD' => 'GET', 'SCRIPT_NAME' => '/index.php', 'REMOTE_ADDR' => '127.0.0.1'];
require "$app/src/bootstrap.php";
$pdo = db(); $fail = []; $n = 0;
function t_chk(string $name, bool $c, string $x = ''): void { global $fail, $n; $n++; if (!$c) $fail[] = "$name $x"; }
function tables_hash(PDO $pdo): array
{
    $h = [];
    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) $h[$t] = md5(json_encode($pdo->query("SELECT * FROM `$t` ORDER BY 1,2")->fetchAll(PDO::FETCH_NUM)));
    return $h;
}
foreach (glob(backup_dir() . '/*.zip') as $f) @unlink($f);   // état propre (le test web précédent a pu en créer)
t_chk('prêt', backup_ready() === null, (string)backup_ready());
// données piégées : retours à la ligne, guillemets, antislash, octet 0x85 (Å), arabe, emoji, NULL
$cid = (int)val('SELECT MIN(id) FROM creches');
$tricky = "ligne1\nligne2\r\nl'apostrophe \"guillemets\" \\ antislash ; -- fin ÅÅ … مرحبا 🙂 ;\n);DROP TABLE users;--";
q('UPDATE children SET notes=? WHERE creche_id=? ORDER BY id LIMIT 1', [$tricky, $cid]);
$docDir = backup_docs_dir() . "/$cid"; @mkdir($docDir, 0775, true); file_put_contents("$docDir/zz-test.pdf", "%PDF-contenu-" . random_bytes(300));
$docMd5 = md5_file("$docDir/zz-test.pdf");
$ref = tables_hash($pdo);

$zip = backup_create($pdo, 'manuel');
t_chk('zip créé', is_file($zip) && filesize($zip) > 500);
$m = backup_inspect($zip);
t_chk('manifeste valide', is_array($m) && $m['documents'] >= 1 && $m['rows'] > 10, json_encode($m));
t_chk('liste + nom valide', count(backup_list()) === 1 && backup_path(basename($zip)) === $zip);
t_chk('nom piégé refusé', backup_path('../../config.php') === null && backup_path('mahd-1-2-x.zip') === null);

// sinistre : on casse tout
$pdo->exec('SET FOREIGN_KEY_CHECKS=0'); $pdo->exec('DELETE FROM payments'); $pdo->exec('DELETE FROM children'); $pdo->exec('DROP TABLE messages'); $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
@unlink("$docDir/zz-test.pdf"); file_put_contents("$docDir/intrus.txt", 'x');
t_chk('sinistre simulé', tables_hash($pdo) !== $ref);

$r = backup_restore($pdo, $zip);
$now = tables_hash($pdo);
foreach ($ref as $t => $h) t_chk("restauration : table $t identique", ($now[$t] ?? '') === $h, $t);
t_chk('restauration : texte piégé intact', val('SELECT notes FROM children WHERE creche_id=? ORDER BY id LIMIT 1', [$cid]) === $tricky);
t_chk('restauration : document revenu à l\'identique', is_file("$docDir/zz-test.pdf") && md5_file("$docDir/zz-test.pdf") === $docMd5);
t_chk('restauration : fichier intrus supprimé', !is_file("$docDir/intrus.txt"));
t_chk('sauvegarde de sécurité faite avant', str_contains($r['safety'], 'avant-restauration') && backup_path($r['safety']) !== null);
t_chk('les tables ont toujours leurs clés étrangères', (int)val("SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE()") > 5);

// fichiers piégés
$bad = backup_dir() . '/mahd-20200101-000000-manuel.zip'; $z = new ZipArchive(); $z->open($bad, ZipArchive::CREATE);
$z->addFromString('database.sql', "SET NAMES utf8mb4;\n"); $z->addFromString('manifest.json', json_encode(['app' => 'mahd', 'format' => 1])); $z->addFromString('documents/../../evil.php', '<?php'); $z->addFromString('documents/1/../x.php', '<?php'); $z->close();
backup_restore($pdo, $bad);
t_chk('zip-slip : rien hors de documents/', !is_file(dirname(backup_docs_dir()) . '/evil.php') && !is_file(backup_docs_dir() . '/x.php') && !is_file(backup_docs_dir() . '/1/../x.php'));
$junk = backup_dir() . '/mahd-20200102-000000-manuel.zip'; file_put_contents($junk, 'pas un zip');
$thrown = false; try { backup_restore($pdo, $junk); } catch (RuntimeException $e) { $thrown = true; }
t_chk('zip invalide refusé (aucune restauration)', $thrown && backup_inspect($junk) === null);
$other = backup_dir() . '/mahd-20200103-000000-manuel.zip'; $z = new ZipArchive(); $z->open($other, ZipArchive::CREATE); $z->addFromString('database.sql', 'DROP TABLE users;'); $z->addFromString('manifest.json', json_encode(['app' => 'autre', 'format' => 1])); $z->close();
t_chk('zip d\'une autre application refusé', backup_inspect($other) === null);

$evil = backup_dir() . '/mahd-20200104-000000-manuel.zip'; $z = new ZipArchive(); $z->open($evil, ZipArchive::CREATE);
$z->addFromString('database.sql', "SET NAMES utf8mb4;\nDROP USER 'iso'@'127.0.0.1';\n"); $z->addFromString('manifest.json', json_encode(['app' => 'mahd', 'format' => 1])); $z->close();
$thrown = false; try { backup_restore($pdo, $evil); } catch (RuntimeException $e) { $thrown = $e->getMessage() === 'backup_invalid_sql'; }
t_chk('SQL non prévu dans un zip refusé', $thrown);
t_chk('base toujours en état après refus', (int)val('SELECT COUNT(*) FROM creches') >= 2);
// purge : seules les sauvegardes « auto » sont purgées
foreach ([1, 2, 3, 4] as $i) { $f = backup_create($pdo, 'auto'); rename($f, backup_dir() . "/mahd-2021010$i-000000-auto.zip"); }
$before = count(backup_list()); $pr = backup_prune(2);
t_chk('purge : garde 2 auto, jamais manuel / avant-restauration', $pr === 2 && count(backup_list()) === $before - 2 && backup_path(basename($zip)) !== null && backup_path($r['safety']) !== null);

// cron HTTP
$tok = backup_token();
t_chk('jeton cron non vide', strlen($tok) === 40);
$ctx = stream_context_create(['http' => ['ignore_errors' => true]]);
$bad403 = @file_get_contents("$srv/backup-cron.php?token=faux", false, $ctx); $c403 = $http_response_header[0] ?? '';
t_chk('cron : mauvais jeton = 403', str_contains($c403, '403'), $c403);
$bad403 = @file_get_contents("$srv/backup-cron.php", false, $ctx); t_chk('cron : sans jeton = 403', str_contains($http_response_header[0] ?? '', '403'));
$out = (string)@file_get_contents("$srv/backup-cron.php?token=$tok", false, $ctx);
t_chk('cron : bon jeton = sauvegarde', str_starts_with($out, 'OK mahd-'), $out);
// la page Clients (téléchargement, restauration) est réservée au super admin : couvert par isolation.py (directeur refusé)
foreach (glob(backup_dir() . '/*.zip') as $f) @unlink($f);
if ($fail) { fwrite(STDERR, "ÉCHEC sauvegardes :\n- " . implode("\n- ", $fail) . "\n"); exit(1); }
echo "$n OK (sauvegardes)\n";
