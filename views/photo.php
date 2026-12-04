<?php
/* Sert une photo (ou sa miniature) après contrôle d'accès : équipe de la crèche, ou parent lié à un enfant de la photo (consentement ≥ 1). Jamais de lien public. */
$id = (int)($_GET['id'] ?? 0); $thumb = ($_GET['s'] ?? '') === 't'; $cidP = 0;
$S = function_exists('pt_session') ? pt_session() : null;
if (user() && cid()) { $cidP = cid(); $ok = has_perm('photos'); }
elseif ($S) { $cidP = (int)$S['cid']; $ok = ph_parent_can($cidP, (int)$S['pid'], $id); }
else $ok = false;
/* Photo de profil d'un enfant : équipe de sa crèche ou parent lié */
if (isset($_GET['avatar'])) {
    $aid = (int)$_GET['avatar'];
    if (user() && cid()) $ac = row('SELECT id, creche_id, avatar FROM children WHERE id=? AND creche_id=?', [$aid, cid()]);
    elseif ($S) $ac = row('SELECT c.id, c.creche_id, c.avatar FROM children c JOIN child_parent cp ON cp.child_id=c.id WHERE c.id=? AND c.creche_id=? AND cp.parent_id=?', [$aid, (int)$S['cid'], (int)$S['pid']]);
    else $ac = null;
    $ap = ($ac && $ac['avatar']) ? dirname(__DIR__) . '/storage/avatars/' . (int)$ac['creche_id'] . '/' . $ac['avatar'] . '.jpg' : '';
    if (!$ap || !is_file($ap)) { http_response_code(404); exit('404'); }
    header('Content-Type: image/jpeg'); header('Content-Length: ' . filesize($ap)); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, max-age=86400');
    readfile($ap); exit;
}
/* Téléchargement groupé (zip) : album d'un enfant (parent lié ou équipe) ou sélection de photos (équipe) */
if (isset($_GET['zip'])) {
    $staff = (bool)(user() && cid()); $cidZ = $staff ? cid() : (int)($S['cid'] ?? 0); $childZ = (int)($_GET['child'] ?? 0);
    $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_GET['ids'] ?? [])))));
    $list = [];
    if ($cidZ && $childZ) {
        $okChild = $staff ? row('SELECT id FROM children WHERE id=? AND creche_id=?', [$childZ, $cidZ]) : row('SELECT c.id FROM children c JOIN child_parent cp ON cp.child_id=c.id WHERE c.id=? AND c.creche_id=? AND cp.parent_id=? AND c.photo_level>=1', [$childZ, $cidZ, (int)$S['pid']]);
        if ($okChild) $list = rows('SELECT p.id, p.file, p.taken_on FROM photos p JOIN photo_children pc ON pc.photo_id=p.id AND pc.creche_id=p.creche_id WHERE p.creche_id=? AND pc.child_id=? ORDER BY p.taken_on DESC, p.id DESC LIMIT 200', [$cidZ, $childZ]);
        if ($ids) $list = array_values(array_filter($list, fn($x) => in_array((int)$x['id'], $ids, true)));
    } elseif ($staff && $ids) {
        $ids = array_slice($ids, 0, 200);
        $list = rows('SELECT id, file, taken_on FROM photos WHERE creche_id=? AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY taken_on DESC, id DESC', array_merge([$cidZ], $ids));
    }
    if (!$list || !class_exists('ZipArchive')) { http_response_code(404); exit('404'); }
    $tmp = tempnam(sys_get_temp_dir(), 'mz'); $z = new ZipArchive(); $z->open($tmp, ZipArchive::OVERWRITE);
    foreach ($list as $x) { $f = dirname(__DIR__) . '/storage/photos/' . $cidZ . '/' . $x['file'] . '.jpg'; if (is_file($f)) $z->addFile($f, 'photo-' . $x['taken_on'] . '-' . $x['id'] . '.jpg'); }
    $z->close();
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: application/zip'); header('Content-Length: ' . filesize($tmp)); header('Content-Disposition: attachment; filename="photos-' . date('Ymd') . '.zip"'); header('X-Content-Type-Options: nosniff');
    readfile($tmp); @unlink($tmp); exit;
}
$p = $ok ? row('SELECT file, taken_on FROM photos WHERE id=? AND creche_id=?', [$id, $cidP]) : null;
$path = $p ? dirname(__DIR__) . '/storage/photos/' . $cidP . '/' . $p['file'] . ($thumb ? '_t' : '') . '.jpg' : '';
if (!$p || !is_file($path)) { http_response_code(404); exit('404'); }
header('Content-Type: image/jpeg'); header('Content-Length: ' . filesize($path)); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, max-age=3600');
header("Content-Security-Policy: default-src 'none'; img-src 'self' data:");
if (!empty($_GET['dl'])) header('Content-Disposition: attachment; filename="photo-' . $p['taken_on'] . '-' . $id . '.jpg"');
readfile($path);
exit;
