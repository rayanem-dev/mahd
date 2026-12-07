<?php
declare(strict_types=1);
/* Sauvegardes PAR CRÈCHE (brique « sauvegardes » de rayanem-dev/lib, adaptée à Mahd : une base partagée, une crèche = les lignes qui portent son creche_id).
   - Une seule sauvegarde automatique par nuit, pour toutes les crèches (backup.php) ; la direction d'une crèche y puise SES données seulement
     (extraction : jamais une ligne d'une autre crèche ne sort), les télécharge, importe un fichier, restaure, ou efface toutes les données de sa crèche.
   - Fichier d'une crèche : mahd-<code>-AAAAMMJJ-HHMMSS-<type>.zip ; le nom de la crèche est aussi dans manifest.json (« on ne se perd pas »).
   - La restauration valide TOUT avant d'écrire (liste blanche d'instructions, tables autorisées, creche_id de chaque ligne = la crèche visée), fait une copie de
     sécurité, puis remplace les lignes de la crèche dans une transaction (tout ou rien). Jamais de DROP / CREATE : la structure n'est pas touchée.
   - Jamais restaurées par une crèche : la licence et les paiements (ms_*), l'annuaire des crèches, les comptes suprêmes. */

const BK_EXCLUDE = ['ms_sites', 'ms_payments', 'ms_audit', 'ms_prospects'];
const BK_IMPORTS_MAX = 5;
const BK_KEEP_NIGHTS = 3;
const BK_DAYS_DEFAULT = 30;
/** Dossiers de fichiers par crèche : storage/<dossier>/<id crèche>/… */
function bk_file_dirs(): array { return ['documents' => backup_docs_dir(), 'photos' => backup_photos_dir(), 'logos' => backup_logos_dir(), 'avatars' => backup_avatars_dir(), 'expenses' => backup_expenses_dir()]; }

/** Tables dont les lignes appartiennent à une crèche (colonne creche_id), hors licence ; + child_parent (liée par l'enfant). */
function bk_tables(PDO $pdo): array
{
    $t = $pdo->query("SELECT DISTINCT table_name FROM information_schema.columns WHERE table_schema=DATABASE() AND column_name='creche_id' ORDER BY table_name")->fetchAll(PDO::FETCH_COLUMN);
    $t = array_values(array_filter(array_map('strval', $t), fn($n) => !in_array($n, BK_EXCLUDE, true) && preg_match('/^[a-z0-9_]+$/', $n)));
    if (!in_array('child_parent', $t, true)) $t[] = 'child_parent';
    return $t;
}
function bk_columns(PDO $pdo, string $t): array { return array_map(fn($r) => (string)$r['Field'], $pdo->query('SHOW COLUMNS FROM `' . $t . '`')->fetchAll(PDO::FETCH_ASSOC)); }
function bk_lit(PDO $pdo, $v): string { return $v === null ? 'NULL' : $pdo->quote((string)$v); }

/** Code (slug) d'une crèche pour les noms de fichiers : lettres et chiffres, 24 caractères au plus. */
function bk_slug(array $c): string
{
    $s = substr(strtolower(preg_replace('/[^A-Za-z0-9]/', '', (string)($c['slug'] ?? ''))), 0, 24);
    return $s !== '' ? $s : 'c' . (int)$c['id'];
}
/** Nom de fichier analysé : ['slug' => '' (toutes les crèches) ou le code, 'type' => 'auto'|'manuel'|…] ; null si ce n'est pas un nom de sauvegarde. */
function bk_parse_name(string $n): ?array
{
    return preg_match('/^mahd-(?:([a-z0-9]{1,24})-)?(\d{8})-(\d{6})-([a-z0-9-]{1,24})\.zip$/', $n, $m) ? ['slug' => $m[1], 'type' => $m[4], 'date' => $m[2]] : null;
}
function bk_creche_row(int $cid): ?array { $r = row('SELECT id, name, slug FROM creches WHERE id=?', [$cid]); return $r ?: null; }
/** La crèche de démonstration : ces gestes y sont refusés (elle est recréée toutes les 30 minutes). */
function bk_is_demo(int $cid): bool { return (bool)val("SELECT 1 FROM users WHERE creche_id=? AND email='demo' LIMIT 1", [$cid]); }

/* ---------- 1. Export direct d'UNE crèche (sauvegarde manuelle, copies de sécurité) ---------- */
function bk_dump_creche(PDO $pdo, $fh, int $cid): array
{
    $tables = bk_tables($pdo); $rows = 0;
    fwrite($fh, '-- Mahd ' . (defined('APP_VERSION') ? APP_VERSION : '') . ' · crèche ' . $cid . ' · ' . date('c') . "\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n");
    fwrite($fh, bk_del_cp($cid) . "\n");
    foreach ($tables as $t) if ($t !== 'child_parent') fwrite($fh, 'DELETE FROM `' . $t . '` WHERE creche_id=' . $cid . ";\n");
    foreach ($tables as $t) {
        $cols = bk_columns($pdo, $t);
        $head = 'INSERT INTO `' . $t . '` (' . implode(',', array_map(fn($c) => '`' . $c . '`', $cols)) . ') VALUES ';
        $sel = $t === 'child_parent' ? 'SELECT cp.* FROM `child_parent` cp JOIN `children` c ON c.id=cp.child_id WHERE c.creche_id=?' : 'SELECT * FROM `' . $t . '` WHERE creche_id=?';
        $st = $pdo->prepare($sel); $st->execute([$cid]); $batch = [];
        while (($r = $st->fetch(PDO::FETCH_NUM)) !== false) {
            $batch[] = '(' . implode(',', array_map(fn($v) => bk_lit($pdo, $v), $r)) . ')'; $rows++;
            if (count($batch) >= 100) { fwrite($fh, $head . implode(',', $batch) . ";\n"); $batch = []; }
        }
        if ($batch) fwrite($fh, $head . implode(',', $batch) . ";\n");
    }
    fwrite($fh, "SET FOREIGN_KEY_CHECKS=1;\n");
    return [count($tables), $rows];
}
/** Ajoute au zip les fichiers (documents, photos, logo…) d'une crèche ; renvoie leur nombre. */
function bk_add_files(ZipArchive $z, int $cid): int
{
    $n = 0;
    foreach (bk_file_dirs() as $lbl => $base) {
        $d = $base . '/' . $cid;
        if (!is_dir($d)) continue;
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS)) as $f) {
            if ($f->isFile() && preg_match('/^[A-Za-z0-9._-]+$/', $f->getFilename())) { $z->addFile($f->getPathname(), $lbl . '/' . $cid . '/' . $f->getFilename()); $n++; }
        }
    }
    return $n;
}
function bk_manifest(array $c, array $extra): string
{
    return json_encode(['app' => 'mahd', 'format' => BACKUP_FORMAT, 'version' => defined('APP_VERSION') ? APP_VERSION : '', 'created' => date('c'), 'scope' => 'creche',
        'creche' => ['id' => (int)$c['id'], 'name' => (string)$c['name'], 'slug' => bk_slug($c)]] + $extra, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
function bk_new_path(string $slug, string $label): string
{
    $label = preg_replace('/[^a-z0-9-]/', '', strtolower($label)) ?: 'manuel'; $ts = time();
    while (is_file($f = backup_dir() . '/mahd-' . ($slug !== '' ? $slug . '-' : '') . date('Ymd-His', $ts) . '-' . $label . '.zip')) $ts++;
    return $f;
}
/** Sauvegarde d'une seule crèche (ses lignes + ses fichiers) ; renvoie le chemin du zip. */
function bk_create_creche(PDO $pdo, int $cid, string $label = 'manuel'): string
{
    if ($e = backup_ready()) throw new RuntimeException('backup_not_ready:' . $e);
    $c = bk_creche_row($cid); if (!$c) throw new RuntimeException('backup_creche');
    $tmp = tempnam(sys_get_temp_dir(), 'mahdcsql'); $fh = fopen($tmp, 'wb'); [$nt, $nl] = bk_dump_creche($pdo, $fh, $cid); fclose($fh);
    $f = bk_new_path(bk_slug($c), $label); $z = new ZipArchive();
    if ($z->open($f, ZipArchive::CREATE | ZipArchive::EXCL) !== true) { @unlink($tmp); throw new RuntimeException('backup_zip'); }
    $z->addFile($tmp, 'database.sql'); $nf = bk_add_files($z, $cid);
    $z->addFromString('manifest.json', bk_manifest($c, ['tables' => $nt, 'rows' => $nl, 'documents' => $nf, 'label' => $label]));
    $ok = $z->close(); @unlink($tmp);
    if (!$ok || !is_file($f)) throw new RuntimeException('backup_zip');
    @chmod($f, 0640); return $f;
}

/* ---------- 2. Lecture stricte d'un fichier SQL ---------- */
/** Découpe « (a,b),(c,d) » en n-uplets de valeurs brutes (NULL, nombres, chaînes entre apostrophes) ; null si autre chose. Aucune instruction cachée possible. */
function bk_tuples(string $s): ?array
{
    $n = strlen($s); $i = 0; $out = [];
    if ($n === 0) return null;
    while (true) {
        if ($i >= $n || $s[$i] !== '(') return null; $i++; $row = [];
        while (true) {
            if ($i >= $n) return null; $st = $i;
            if ($s[$i] === "'") {
                $i++;
                while (true) {
                    if ($i >= $n) return null;
                    if ($s[$i] === '\\') { $i += 2; continue; }
                    if ($s[$i] === "'") { if (($s[$i + 1] ?? '') === "'") { $i += 2; continue; } $i++; break; }
                    $i++;
                }
            } elseif (substr($s, $i, 4) === 'NULL') { $i += 4; }
            elseif (preg_match('/\G-?\d+(?:\.\d+)?(?:[eE][-+]?\d+)?/', $s, $m, 0, $i)) { $i += strlen($m[0]); }
            else return null;
            $row[] = substr($s, $st, $i - $st);
            if ($i >= $n) return null;
            if ($s[$i] === ',') { $i++; continue; }
            if ($s[$i] === ')') { $i++; break; }
            return null;
        }
        $out[] = $row;
        if ($i < $n && $s[$i] === ',') { $i++; continue; }
        return $i === $n ? $out : null;
    }
}
/** Suppression des liens enfant/parent d'une crèche (par l'enfant OU le parent : pas de doublon si une des deux fiches a déjà disparu). */
function bk_del_cp(int $cid): string { return 'DELETE FROM `child_parent` WHERE child_id IN (SELECT id FROM `children` WHERE creche_id=' . $cid . ') OR parent_id IN (SELECT id FROM `parents` WHERE creche_id=' . $cid . ');'; }
/** Valeur brute d'un littéral SQL : 12 et '12' sont la même valeur. */
function bk_un(string $v): string { return strlen($v) >= 2 && $v[0] === "'" ? substr($v, 1, -1) : $v; }
/** Valide database.sql d'une sauvegarde de crèche et renvoie la liste des instructions ; lève RuntimeException('backup_invalid_sql') au moindre doute. Rien n'est exécuté. */
function bk_statements(string $sql, int $cid, array $allowed, array $okChildIds = [], array $okParentIds = []): array
{
    $bad = fn() => new RuntimeException('backup_invalid_sql'); $out = []; $un = 'bk_un'; $kids = []; $pars = []; $links = [];
    $delCpOld = 'DELETE FROM `child_parent` WHERE child_id IN (SELECT id FROM `children` WHERE creche_id=' . $cid . ');'; $delCp = bk_del_cp($cid);   // l'ancienne forme reste acceptée
    foreach (explode("\n", $sql) as $l) {
        $l = trim($l); if ($l === '' || str_starts_with($l, '--')) continue;
        if ($l === 'SET NAMES utf8mb4;' || $l === 'SET FOREIGN_KEY_CHECKS=0;' || $l === 'SET FOREIGN_KEY_CHECKS=1;' || $l === $delCp || $l === $delCpOld) { $out[] = $l; continue; }
        if (preg_match('/^DELETE FROM `([a-z0-9_]+)` WHERE creche_id=' . $cid . ';$/', $l, $m) && $m[1] !== 'child_parent' && in_array($m[1], $allowed, true)) { $out[] = $l; continue; }
        if (!preg_match('/^INSERT INTO `([a-z0-9_]+)` \(((?:`[A-Za-z0-9_]+`,?)+)\) VALUES /', $l, $m) || !in_array($m[1], $allowed, true) || substr($l, -1) !== ';') throw $bad();
        $t = $m[1]; $cols = array_map(fn($c) => trim($c, '`'), explode(',', $m[2]));
        $rows = bk_tuples(substr($l, strlen($m[0]), -1)); if ($rows === null) throw $bad();
        $ci = array_search('creche_id', $cols, true); $ri = array_search('role', $cols, true); $ii = array_search('id', $cols, true);
        foreach ($rows as $r) {
            if (count($r) !== count($cols)) throw $bad();
            if ($t === 'child_parent') {
                $a = array_search('child_id', $cols, true); $b = array_search('parent_id', $cols, true); if ($a === false || $b === false) throw $bad();
                $links[] = [$un($r[$a]), $un($r[$b])]; continue;
            }
            if ($ci === false || $un($r[$ci]) !== (string)$cid) throw $bad();   // la ligne doit être à la crèche visée, et à aucune autre
            if ($t === 'users' && $ri !== false && $un($r[$ri]) === 'super') throw $bad();
            if ($t === 'children' && $ii !== false) $kids[$un($r[$ii])] = true;
            if ($t === 'parents' && $ii !== false) $pars[$un($r[$ii])] = true;
        }
        $out[] = $l;
    }
    foreach ($links as [$a, $b]) if ((!isset($kids[$a]) && !in_array((int)$a, $okChildIds, true)) || (!isset($pars[$b]) && !in_array((int)$b, $okParentIds, true))) throw $bad();
    return $out;
}

/* ---------- 3. Extraction d'UNE crèche depuis la sauvegarde de nuit (toutes les crèches) ---------- */
/** Lit un database.sql complet et écrit, dans $out, uniquement les lignes de la crèche $cid (même format que bk_dump_creche). Renvoie [tables, lignes]. */
function bk_extract_sql(ZipArchive $zs, $out, int $cid, array $allowed): array
{
    $cols = []; $nl = 0; $kids = [];
    $scan = function (callable $each) use ($zs) {
        $in = $zs->getStream('database.sql'); if (!$in) throw new RuntimeException('backup_invalid');
        while (($l = fgets($in)) !== false) $each(rtrim($l, "\r\n"));
        fclose($in);
    };
    // passe 1 : colonnes de chaque table (lues dans CREATE TABLE) et ids des enfants de la crèche
    $scan(function (string $l) use (&$cols, &$kids, $cid) {
        if (preg_match('/^CREATE TABLE `([^`]+)` \((.*)\)[^)]*$/', $l, $m)) {
            preg_match_all('/(?:\(|,) ?`([A-Za-z0-9_]+)` /', '(' . $m[2], $mm); $cols[$m[1]] = $mm[1];
        } elseif (preg_match('/^INSERT INTO `children` VALUES /', $l, $m) && isset($cols['children'])) {
            $ci = array_search('creche_id', $cols['children'], true); $ii = array_search('id', $cols['children'], true);
            $rows = bk_tuples(substr($l, strlen($m[0]), -1)); if ($rows === null || $ci === false || $ii === false) throw new RuntimeException('backup_invalid_sql');
            foreach ($rows as $r) { if (count($r) !== count($cols['children'])) throw new RuntimeException('backup_invalid_sql'); if (bk_un($r[$ci]) === (string)$cid) $kids[bk_un($r[$ii])] = true; }
        }
    });
    // passe 2 : on ne garde que les lignes de la crèche
    $seen = [];
    $scan(function (string $l) use (&$cols, &$kids, &$seen, &$nl, $out, $cid, $allowed) {
        if (!preg_match('/^INSERT INTO `([^`]+)` VALUES /', $l, $m) || !in_array($m[1], $allowed, true) || !isset($cols[$m[1]])) return;
        $t = $m[1]; $c = $cols[$t]; $rows = bk_tuples(substr($l, strlen($m[0]), -1)); if ($rows === null) throw new RuntimeException('backup_invalid_sql');
        $keep = []; foreach ($rows as $r) if (count($r) !== count($c)) throw new RuntimeException('backup_invalid_sql');   // colonnes mal lues : on s'arrête plutôt que de perdre des lignes
        if ($t === 'child_parent') { $a = array_search('child_id', $c, true); if ($a === false) return; foreach ($rows as $r) if (isset($kids[bk_un($r[$a])])) $keep[] = $r; }
        else { $ci = array_search('creche_id', $c, true); if ($ci === false) return; foreach ($rows as $r) if (bk_un($r[$ci]) === (string)$cid) $keep[] = $r; }
        if (!$keep) return;
        $seen[$t] = true; $nl += count($keep);
        $head = 'INSERT INTO `' . $t . '` (' . implode(',', array_map(fn($x) => '`' . $x . '`', $c)) . ') VALUES ';
        foreach (array_chunk($keep, 100) as $chunk) fwrite($out, $head . implode(',', array_map(fn($r) => '(' . implode(',', $r) . ')', $chunk)) . ";\n");
    });
    return [count($seen), $nl];
}
/** Zip temporaire contenant UNIQUEMENT les données et fichiers de la crèche, extrait d'une nuit ; renvoie son chemin. */
function bk_extract_creche(string $nightPath, array $creche): string
{
    $cid = (int)$creche['id']; $zs = new ZipArchive();
    if ($zs->open($nightPath) !== true) throw new RuntimeException('backup_invalid');
    $allowed = bk_tables(db()); $tmp = tempnam(sys_get_temp_dir(), 'mahdext'); $o = fopen($tmp, 'wb');
    fwrite($o, '-- Mahd · crèche ' . $cid . ' · extrait de ' . basename($nightPath) . "\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n");
    fwrite($o, bk_del_cp($cid) . "\n");
    foreach ($allowed as $t) if ($t !== 'child_parent') fwrite($o, 'DELETE FROM `' . $t . '` WHERE creche_id=' . $cid . ";\n");
    try { [$nt, $nl] = bk_extract_sql($zs, $o, $cid, $allowed); } catch (Throwable $e) { fclose($o); @unlink($tmp); $zs->close(); throw $e; }
    fwrite($o, "SET FOREIGN_KEY_CHECKS=1;\n"); fclose($o);
    $f = tempnam(sys_get_temp_dir(), 'mahdzip'); $z = new ZipArchive();
    if ($z->open($f, ZipArchive::OVERWRITE) !== true) { @unlink($tmp); @unlink($f); $zs->close(); throw new RuntimeException('backup_zip'); }
    $z->addFile($tmp, 'database.sql'); $nf = 0;
    for ($i = 0; $i < $zs->numFiles; $i++) {
        $nm = (string)$zs->getNameIndex($i);
        if (preg_match('#^(documents|photos|logos|avatars|expenses)/' . $cid . '/[A-Za-z0-9._-]+$#', $nm)) { $z->addFromString($nm, (string)$zs->getFromIndex($i)); $nf++; }
    }
    $z->addFromString('manifest.json', bk_manifest($creche, ['tables' => $nt, 'rows' => $nl, 'documents' => $nf, 'label' => 'nuit', 'from' => basename($nightPath)]));
    $ok = $z->close(); $zs->close(); @unlink($tmp);
    if (!$ok) { @unlink($f); throw new RuntimeException('backup_zip'); }
    return $f;
}

/* ---------- 4. Restauration et effacement d'une crèche ---------- */
function bk_inspect_creche(string $zip, int $cid): ?array
{
    $m = backup_inspect($zip);
    return ($m && ($m['scope'] ?? '') === 'creche' && (int)($m['creche']['id'] ?? 0) === $cid) ? $m : null;
}
/** Vide les dossiers de fichiers d'une crèche. */
function bk_clear_files(int $cid): void
{
    foreach (bk_file_dirs() as $base) {
        $d = $base . '/' . $cid; if (!is_dir($d)) continue;
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        @rmdir($d);
    }
}
/** Verrou d'écriture unique (une seule restauration / un seul effacement à la fois). */
function bk_lock(PDO $pdo, callable $fn)
{
    if (!$pdo->query("SELECT GET_LOCK('mahd_backup_write', 25)")->fetchColumn()) throw new RuntimeException('backup_busy');
    try { return $fn(); } finally { $pdo->query("DO RELEASE_LOCK('mahd_backup_write')"); }
}
/** Remplace les données et fichiers de la crèche par ceux du zip (déjà reconnu comme sauvegarde de CETTE crèche). Copie de sécurité d'abord, transaction. */
function bk_apply_creche(PDO $pdo, string $zipPath, int $cid): array
{
    if (!bk_inspect_creche($zipPath, $cid)) throw new RuntimeException('backup_invalid');
    $z = new ZipArchive(); if ($z->open($zipPath) !== true) throw new RuntimeException('backup_invalid');
    $sql = $z->getFromName('database.sql'); if ($sql === false) { $z->close(); throw new RuntimeException('backup_invalid'); }
    $okK = array_map('intval', $pdo->query('SELECT id FROM children WHERE creche_id=' . $cid)->fetchAll(PDO::FETCH_COLUMN));
    $okP = array_map('intval', $pdo->query('SELECT id FROM parents WHERE creche_id=' . $cid)->fetchAll(PDO::FETCH_COLUMN));
    $lines = bk_statements($sql, $cid, bk_tables($pdo), $okK, $okP); unset($sql);   // 1) tout valider avant de toucher à quoi que ce soit
    try {
        return bk_lock($pdo, function () use ($pdo, $z, $lines, $cid) {
            $safety = bk_create_creche($pdo, $cid, 'avant-restauration');   // 2) filet de sécurité
            $n = 0; $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
            try {
                $pdo->beginTransaction();
                foreach ($lines as $l) { $pdo->exec($l); $n++; }
                $pdo->commit();
            } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); $pdo->exec('SET FOREIGN_KEY_CHECKS=1'); throw $e; }
            $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
            bk_clear_files($cid); $nf = 0;
            for ($i = 0; $i < $z->numFiles; $i++) {
                $nm = (string)$z->getNameIndex($i);
                if (!preg_match('#^(documents|photos|logos|avatars|expenses)/' . $cid . '/([A-Za-z0-9._-]+)$#', $nm, $m)) continue;
                $d = bk_file_dirs()[$m[1]] . '/' . $cid; if (!is_dir($d)) @mkdir($d, 0775, true);
                file_put_contents($d . '/' . $m[2], (string)$z->getFromIndex($i)); $nf++;
            }
            return ['statements' => $n, 'documents' => $nf, 'safety' => basename($safety)];
        });
    } finally { $z->close(); }
}
/** Efface TOUTES les données de la crèche (enfants, parents, présences, paiements, messages, photos, personnel…) ; garde le compte de la direction, les réglages,
 *  les sections, les fonctions, les catégories de dépenses et le journal d'activité. Copie de sécurité d'abord. */
function bk_wipe_creche(PDO $pdo, int $cid): array
{
    $keep = ['settings', 'section_capacity', 'staff_functions', 'expense_categories', 'activity_log', 'users'];
    return bk_lock($pdo, function () use ($pdo, $cid, $keep) {
        $safety = bk_create_creche($pdo, $cid, 'avant-effacement');
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        try {
            $pdo->beginTransaction();
            $pdo->exec(rtrim(bk_del_cp($cid), ';'));
            foreach (bk_tables($pdo) as $t) if ($t !== 'child_parent' && !in_array($t, $keep, true)) $pdo->exec('DELETE FROM `' . $t . '` WHERE creche_id=' . $cid);
            $pdo->exec("UPDATE users SET staff_id=NULL WHERE creche_id=" . $cid . " AND role='director'");
            $gone = $pdo->exec("DELETE FROM users WHERE creche_id=" . $cid . " AND role<>'director'");
            $pdo->commit();
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); $pdo->exec('SET FOREIGN_KEY_CHECKS=1'); throw $e; }
        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        foreach (['documents', 'photos', 'avatars', 'expenses'] as $k) {
            $d = bk_file_dirs()[$k] . '/' . $cid; if (!is_dir($d)) continue;
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        return ['safety' => basename($safety), 'accounts_removed' => (int)$gone];
    });
}

/* ---------- 5. Liste, durée de conservation, état ---------- */
function bk_days(): int { $v = (int)ms_cfg('backup_jours'); return $v >= 3 && $v <= 365 ? $v : BK_DAYS_DEFAULT; }
function bk_set_days(int $n): bool { if ($n < 3 || $n > 365) return false; ms_cfg_set('backup_jours', (string)$n); return true; }
/** Liste détaillée (la plus récente d'abord) : type, crèche (nom lu dans le manifeste) ; avec $cid, nuits + fichiers de cette crèche seulement. */
function bk_list(?int $cid = null): array
{
    $out = [];
    foreach (backup_list() as $b) {
        $a = bk_parse_name($b['name']); if (!$a) continue;
        $m = backup_inspect(backup_dir() . '/' . $b['name']);
        if (!$m) continue;
        $scope = ($m['scope'] ?? 'tout') === 'creche' ? 'creche' : 'tout'; $mc = (int)($m['creche']['id'] ?? 0);
        if ($cid !== null && !($scope === 'tout' ? $a['type'] === 'auto' : $mc === $cid)) continue;   // une crèche voit les nuits (sans pouvoir les ouvrir) et SES fichiers
        $names = $scope === 'creche' ? [(string)($m['creche']['name'] ?? '')] : array_map('strval', (array)($m['creches'] ?? []));
        $out[] = $b + ['type' => $a['type'], 'scope' => $scope, 'creche_id' => $mc, 'names' => $names, 'creche_name' => $scope === 'creche' ? (string)($m['creche']['name'] ?? '') : ''];
    }
    return $out;
}
/** Efface ce qui dépasse la durée : sauvegardes automatiques (les BK_KEEP_NIGHTS plus récentes restent toujours), copies de sécurité et fichiers importés d'une crèche. Les sauvegardes manuelles ou importées de l'éditeur ne sont jamais effacées seules. */
function bk_purge(?int $days = null): int
{
    $limit = time() - ($days ?? bk_days()) * 86400; $n = 0; $nights = 0;
    foreach (backup_list() as $b) {
        $a = bk_parse_name($b['name']); if (!$a) continue; $old = $b['time'] < $limit; $del = false;
        if ($a['slug'] !== '') $del = $old && in_array($a['type'], ['avant-restauration', 'avant-effacement', 'import'], true);
        elseif ($a['type'] === 'auto') $del = ++$nights > BK_KEEP_NIGHTS && $old;
        if ($del && @unlink(backup_dir() . '/' . $b['name'])) $n++;
    }
    return $n;
}
/** Âge en heures de la dernière nuit (null = aucune). */
function bk_last_night_age(): ?int
{
    foreach (backup_list() as $b) { $a = bk_parse_name($b['name']); if ($a && $a['slug'] === '' && $a['type'] === 'auto') return max(0, (int)floor((time() - $b['time']) / 3600)); }
    return null;
}
function bk_creche_imports(int $cid): int { return count(array_filter(bk_list($cid), fn($b) => $b['scope'] === 'creche' && $b['type'] === 'import')); }
/** Chemin d'un fichier de cette crèche (jamais celui d'une autre) ; null sinon. */
function bk_own_path(string $name, int $cid): ?string
{
    $p = backup_path($name); $a = bk_parse_name($name);
    return ($p && $a && $a['slug'] !== '' && bk_inspect_creche($p, $cid)) ? $p : null;
}
/** Chemin d'une nuit (sauvegarde automatique de toutes les crèches) ; null sinon. */
function bk_night_path(string $name): ?string
{
    $p = backup_path($name); $a = bk_parse_name($name);
    return ($p && $a && $a['slug'] === '' && $a['type'] === 'auto' && backup_inspect($p)) ? $p : null;
}
