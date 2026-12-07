<?php
declare(strict_types=1);
/* Sauvegarde / restauration : un fichier .zip = base de données (database.sql) + documents des enfants (documents/) + manifest.json.
   Aucune dépendance (PDO + ZipArchive). Les fichiers vivent dans storage/backups/ (bloqué à l'accès web, non déployé). */

const BACKUP_FORMAT = 1;

function backup_dir(): string
{
    $d = dirname(__DIR__) . '/storage/backups';
    if (!is_dir($d)) @mkdir($d, 0775, true);
    return $d;
}
function backup_docs_dir(): string { return dirname(__DIR__) . '/storage/documents'; }
function backup_logos_dir(): string { return dirname(__DIR__) . '/storage/logos'; }
function backup_avatars_dir(): string { return dirname(__DIR__) . '/storage/avatars'; }
function backup_expenses_dir(): string { return dirname(__DIR__) . '/storage/expenses'; }
function backup_photos_dir(): string { return dirname(__DIR__) . '/storage/photos'; }
/** Jeton de la tâche planifiée (cron) : dérivé du secret de déploiement, jamais stocké. */
function backup_token(): string
{
    $s = (string)($GLOBALS['cfg']['deploy_token'] ?? '');
    return $s === '' ? '' : substr(hash_hmac('sha256', 'mahd-backup-cron', $s), 0, 40);
}
function backup_ready(): ?string
{
    if (!class_exists('ZipArchive')) return 'ZipArchive';
    if (!is_dir(backup_dir()) || !is_writable(backup_dir())) return 'storage/backups';
    return null;
}

/** Écrit toute la base dans $fh, une instruction par ligne (les valeurs sont échappées : pas de retour à la ligne brut). */
function backup_dump_sql(PDO $pdo, $fh): int
{
    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    fwrite($fh, "-- Mahd " . (defined('APP_VERSION') ? APP_VERSION : '') . " · " . date('c') . "\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n");
    $rowsTotal = 0;
    foreach ($tables as $t) {
        $create = $pdo->query('SHOW CREATE TABLE `' . str_replace('`', '', $t) . '`')->fetch(PDO::FETCH_NUM)[1];
        fwrite($fh, 'DROP TABLE IF EXISTS `' . $t . "`;\n" . preg_replace('/[ \t]*[\r\n]+[ \t]*/', ' ', $create) . ";\n");
        $st = $pdo->query('SELECT * FROM `' . $t . '`', PDO::FETCH_NUM);
        $batch = [];
        while (($r = $st->fetch()) !== false) {
            $batch[] = '(' . implode(',', array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), $r)) . ')';
            $rowsTotal++;
            if (count($batch) >= 200) { fwrite($fh, 'INSERT INTO `' . $t . '` VALUES ' . implode(',', $batch) . ";\n"); $batch = []; }
        }
        if ($batch) fwrite($fh, 'INSERT INTO `' . $t . '` VALUES ' . implode(',', $batch) . ";\n");
    }
    fwrite($fh, "SET FOREIGN_KEY_CHECKS=1;\n");
    return $rowsTotal;
}

/** Noms des crèches contenues dans une sauvegarde complète (pour s'y retrouver dans la liste). */
function backup_creche_names(PDO $pdo): array { try { return array_map('strval', $pdo->query('SELECT name FROM creches ORDER BY id')->fetchAll(PDO::FETCH_COLUMN)); } catch (Throwable $e) { return []; } }

/** Crée une sauvegarde complète ; renvoie le chemin du zip, ou lève une exception. */
function backup_create(PDO $pdo, string $label = 'auto'): string
{
    if ($e = backup_ready()) throw new RuntimeException('backup_not_ready:' . $e);
    $label = preg_replace('/[^a-z0-9-]/', '', strtolower($label)) ?: 'auto';
    $sqlFile = tempnam(sys_get_temp_dir(), 'mahdsql');
    $fh = fopen($sqlFile, 'wb');
    $rows = backup_dump_sql($pdo, $fh);
    fclose($fh);
    $ts = time();   // deux sauvegardes dans la même seconde : on décale le nom plutôt que d'écraser
    while (is_file($file = backup_dir() . '/mahd-' . date('Ymd-His', $ts) . '-' . $label . '.zip')) $ts++;
    $zip = new ZipArchive();
    if ($zip->open($file, ZipArchive::CREATE | ZipArchive::EXCL) !== true) { @unlink($sqlFile); throw new RuntimeException('backup_zip'); }
    $docs = 0;
    $zip->addFile($sqlFile, 'database.sql');
    $base = backup_docs_dir();
    if (is_dir($base)) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) if ($f->isFile()) { $zip->addFile($f->getPathname(), 'documents/' . str_replace('\\', '/', substr($f->getPathname(), strlen($base) + 1))); $docs++; }
    }
    foreach (['logos' => backup_logos_dir(), 'avatars' => backup_avatars_dir(), 'expenses' => backup_expenses_dir()] as $lbl => $ld) if (is_dir($ld)) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($ld, FilesystemIterator::SKIP_DOTS)) as $f) if ($f->isFile()) { $zip->addFile($f->getPathname(), $lbl . '/' . str_replace('\\', '/', substr($f->getPathname(), strlen($ld) + 1))); $docs++; }
    }
    $pb = backup_photos_dir();
    if (is_dir($pb)) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($pb, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) if ($f->isFile()) { $zip->addFile($f->getPathname(), 'photos/' . str_replace('\\', '/', substr($f->getPathname(), strlen($pb) + 1))); $docs++; }
    }
    $zip->addFromString('manifest.json', json_encode(['app' => 'mahd', 'format' => BACKUP_FORMAT, 'version' => defined('APP_VERSION') ? APP_VERSION : '', 'created' => date('c'), 'rows' => $rows, 'documents' => $docs, 'label' => $label, 'creches' => backup_creche_names($pdo)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    $ok = $zip->close();
    @unlink($sqlFile);
    if (!$ok || !is_file($file)) throw new RuntimeException('backup_zip');
    @chmod($file, 0640);
    return $file;
}

/** Liste des sauvegardes (la plus récente d'abord). */
function backup_list(): array
{
    $out = [];
    foreach (glob(backup_dir() . '/mahd-*.zip') ?: [] as $f) $out[] = ['name' => basename($f), 'size' => (int)filesize($f), 'time' => (int)filemtime($f)];
    usort($out, fn($a, $b) => [$b['time'], $b['name']] <=> [$a['time'], $a['name']]);
    return $out;
}
function backup_valid_name(string $n): bool { return (bool)preg_match('/^mahd-(?:[a-z0-9]{1,24}-)?\d{8}-\d{6}-[a-z0-9-]+\.zip$/', $n); }
function backup_path(string $n): ?string { return backup_valid_name($n) && is_file(backup_dir() . '/' . $n) ? backup_dir() . '/' . $n : null; }

/** Conserve les $keep plus récentes sauvegardes (hors « avant-restauration » et « manuel », jamais purgées automatiquement). */
function backup_prune(int $keep): int
{
    $n = 0; $i = 0;
    foreach (backup_list() as $b) {
        if (!str_ends_with($b['name'], '-auto.zip')) continue;
        if (++$i > max(1, $keep)) { @unlink(backup_dir() . '/' . $b['name']); $n++; }
    }
    return $n;
}

/** Vérifie un zip sans rien modifier ; renvoie le manifeste ou null. */
function backup_inspect(string $zipPath): ?array
{
    if (!class_exists('ZipArchive')) return null;
    $z = new ZipArchive();
    if ($z->open($zipPath) !== true) return null;
    $m = json_decode((string)$z->getFromName('manifest.json'), true);
    $has = $z->locateName('database.sql') !== false;
    $z->close();
    return (is_array($m) && ($m['app'] ?? '') === 'mahd' && (int)($m['format'] ?? 0) === BACKUP_FORMAT && $has) ? $m : null;
}

/** Restaure la base et les documents depuis un zip. Une sauvegarde « avant-restauration » est faite d'abord. */
function backup_restore(PDO $pdo, string $zipPath): array
{
    $mf = backup_inspect($zipPath); if (!$mf || ($mf['scope'] ?? 'tout') !== 'tout') throw new RuntimeException('backup_invalid');   // un fichier d'une seule crèche passe par bk_apply_creche()
    $safety = backup_create($pdo, 'avant-restauration');
    $z = new ZipArchive();
    $z->open($zipPath);
    $sql = $z->getFromName('database.sql');
    if ($sql === false) throw new RuntimeException('backup_invalid');
    // 1) tout valider avant de toucher à la base (seules les instructions produites par backup_dump_sql() sont acceptées)
    $lines = [];
    foreach (explode("\n", $sql) as $line) {   // pas de \R : en mode octets il couperait sur l'octet 0x85 d'un caractère UTF-8
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '--')) continue;
        if (!preg_match('/^(DROP TABLE IF EXISTS `[A-Za-z0-9_]+`|CREATE TABLE `[A-Za-z0-9_]+` |INSERT INTO `[A-Za-z0-9_]+` VALUES |SET NAMES utf8mb4|SET FOREIGN_KEY_CHECKS=[01])/', $line)) throw new RuntimeException('backup_invalid_sql');
        $lines[] = $line;
    }
    // 2) exécuter
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    $n = 0;
    try { foreach ($lines as $line) { $pdo->exec($line); $n++; } }
    finally { $pdo->exec('SET FOREIGN_KEY_CHECKS=1'); }
    $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    // documents : remplacés par ceux de la sauvegarde (noms contrôlés : pas de « .. », seulement documents/<n>/<fichier>)
    $base = backup_docs_dir();
    if (is_dir($base)) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
    $pb = backup_photos_dir();
    if (is_dir($pb)) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($pb, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
    $ab = backup_avatars_dir();
    if (is_dir($ab)) { foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($ab, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname()); }
    $eb = backup_expenses_dir();
    if (is_dir($eb)) { foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($eb, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname()); }
    $lb = backup_logos_dir();
    if (is_dir($lb)) { foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($lb, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname()); }
    $docs = 0;
    for ($i = 0; $i < $z->numFiles; $i++) {
        $name = (string)$z->getNameIndex($i);
        if (!preg_match('#^(documents|photos|logos|avatars|expenses)/(\d+)/([A-Za-z0-9._-]+)$#', $name, $m)) continue;
        $dir = ($m[1] === 'photos' ? $pb : ($m[1] === 'logos' ? $lb : ($m[1] === 'avatars' ? $ab : ($m[1] === 'expenses' ? $eb : $base)))) . '/' . $m[2]; $m = [0, $m[2], $m[3]];
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        file_put_contents($dir . '/' . $m[2], (string)$z->getFromIndex($i));
        $docs++;
    }
    $z->close();
    return ['statements' => $n, 'documents' => $docs, 'safety' => basename($safety)];
}

/** Dernière sauvegarde : âge en heures (null = aucune). */
function backup_age_hours(): ?int
{
    $l = backup_list();
    return $l ? (int)floor((time() - $l[0]['time']) / 3600) : null;
}
