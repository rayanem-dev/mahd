<?php
/**
 * Adaptateur Mahd pour le cœur commun src/sauvegardes.php (règle JawlaDev, brique lib/sauvegardes 3.0.0, format de Sijil 3.69.0).
 *  - un espace = l'éditeur (code « ADMIN », portée « editeur » : réglages de l'éditeur seulement, jamais l'annuaire des clients ni les licences)
 *    ou UNE crèche (code = son numéro, portée « espace ») ;
 *  - contenu d'une crèche = le zip « database.sql + fichiers + manifest.json » déjà produit par src/backup_scope.php (lignes de CETTE crèche seulement,
 *    SQL revalidé instruction par instruction à la restauration), encodé en base64 dans le contenu chiffré ;
 *  - jamais de restauration croisée : le cœur compare application, espace et portée avant tout (voir Sauvegardes::restaurer).
 */
require_once __DIR__ . '/sauvegardes.php';

final class SauvegardesHoteMahd implements SauvegardesHote {
    public function application(): string { return 'mahd'; }
    public function version(): string { return defined('APP_VERSION') ? APP_VERSION : ''; }
    /** Version du schéma = nombre de migrations : une sauvegarde plus récente que l'application est refusée. */
    public function schema(): int { return count(glob(dirname(__DIR__) . '/sql/migrations/*.sql') ?: []); }
    public function espaces(): array {
        $o = ['ADMIN' => ['code' => 'ADMIN', 'nom' => 'Éditeur', 'prefixe' => '', 'portee' => 'editeur']];
        foreach (rows('SELECT id, name FROM creches ORDER BY id') as $c) {
            if (bk_is_demo((int)$c['id'])) continue;   // la démonstration est recréée toute seule
            $o[(string)$c['id']] = ['code' => (string)$c['id'], 'nom' => (string)$c['name'], 'prefixe' => '', 'portee' => 'espace'];
        }
        return $o;
    }
    public function exporter(array $espace): array {
        if ($espace['portee'] === 'editeur') return ['ms_config' => rows('SELECT k, v FROM ms_config ORDER BY k')];
        $cid = (int)$espace['code']; $c = bk_creche_row($cid); if (!$c) throw new RuntimeException('backup_creche');
        $pdo = db(); $tmp = tempnam(sys_get_temp_dir(), 'mahdsbk'); $zf = tempnam(sys_get_temp_dir(), 'mahdsbz');
        try {
            $fh = fopen($tmp, 'wb'); [$nt, $nl] = bk_dump_creche($pdo, $fh, $cid); fclose($fh);
            $z = new ZipArchive(); if ($z->open($zf, ZipArchive::OVERWRITE) !== true) throw new RuntimeException('backup_zip');
            $z->addFile($tmp, 'database.sql'); $nf = bk_add_files($z, $cid);
            $z->addFromString('manifest.json', bk_manifest($c, ['tables' => $nt, 'rows' => $nl, 'documents' => $nf, 'label' => 'console']));
            if (!$z->close()) throw new RuntimeException('backup_zip');
            return ['zip' => base64_encode((string)file_get_contents($zf)), 'tables' => $nt, 'lignes' => $nl, 'documents' => $nf];
        } finally { @unlink($tmp); @unlink($zf); }
    }
    public function importer(array $espace, array $contenu): array {
        if ($espace['portee'] === 'editeur') {
            $pdo = db(); $ok = array_keys(MS_DEFAULTS); $n = 0;
            $pdo->beginTransaction();
            try {
                $pdo->exec('DELETE FROM ms_config');
                foreach ((array)($contenu['ms_config'] ?? []) as $r) if (is_array($r) && in_array($r['k'] ?? null, $ok, true)) { q('INSERT INTO ms_config (k,v) VALUES (?,?)', [$r['k'], (string)($r['v'] ?? '')]); $n++; }
                $pdo->commit();
            } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
            $GLOBALS['ms_cfg_all'] = null;
            return ['reglages' => $n];
        }
        $zip = base64_decode((string)($contenu['zip'] ?? ''), true); if ($zip === false || $zip === '') throw new RuntimeException('backup_invalid');
        $tmp = tempnam(sys_get_temp_dir(), 'mahdsbi');
        try { file_put_contents($tmp, $zip); return bk_apply_creche(db(), $tmp, (int)$espace['code']); } finally { @unlink($tmp); }   // revalide le SQL et ne touche que les lignes de cette crèche
    }
    /** Un seul espace écrit à la fois : bk_apply_creche prend déjà le verrou de la base (GET_LOCK). */
    public function exclusif(callable $f) { return $f(); }
    public function nomsConfirmation(array $espace): array { $c = $espace['portee'] === 'espace' ? bk_creche_row((int)$espace['code']) : null; return $c && !empty($c['slug']) ? [(string)$c['slug']] : []; }
    public function dossierDonnees(): string { return dirname(__DIR__) . '/storage'; }
    public function urlBase(): string {
        $b = (string)($GLOBALS['cfg']['base_url'] ?? '');
        if (str_starts_with($b, 'http')) return rtrim($b, '/');
        $h = (string)($_SERVER['HTTP_HOST'] ?? ''); return $h !== '' && preg_match('/^[a-z0-9.-]+(:\d+)?$/i', $h) ? 'https://' . $h : '';
    }
    public function cleConfiguree(): string { return (string)($GLOBALS['cfg']['backup_key'] ?? '') ?: (string)getenv('MAHD_BACKUP_KEY'); }
}
Sauvegardes::hote(new SauvegardesHoteMahd());
