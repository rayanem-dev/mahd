<?php
declare(strict_types=1);
/* Galerie photos avec consentement. Principes (voir docs/DECISIONS.md) :
   - une photo n'est jamais enregistrée sans au moins un enfant dont les parents ont donné leur accord (photo_level ≥ 1) ;
   - niveau 1 = album privé des parents ; niveau 2 = en plus, publication possible sur les médias de la crèche (calculé : toutes les personnes de la photo en niveau 2) ;
   - retrait du consentement (niveau 0) = l'enfant est retiré de toutes ses photos, celles qui n'ont plus personne sont supprimées ;
   - chaque consentement est conservé (qui l'a donné, qui l'a saisi, quand, version du texte) : preuve pour les parents, la crèche et l'éditeur ;
   - fichiers hors du web (storage/photos/<crèche>/), servis uniquement après contrôle d'accès (views/photo.php) ; images ré-encodées en JPEG
     (ce qui retire aussi les métadonnées, GPS compris) avec une miniature. Toutes les requêtes portent creche_id. */

const PH_TEXT_VERSION = 'v1.1-2026-12';
const PH_MAX_FILE = 12 * 1024 * 1024;
const PH_MAX_BATCH = 15;

function ph_dir(int $cid): string { $d = dirname(__DIR__) . '/storage/photos/' . $cid; if (!is_dir($d)) @mkdir($d, 0775, true); return $d; }
function ph_quota_mb(int $cid): int { return max(50, (int)rp_set($cid, 'photo_quota_mb', '500')); }
function ph_used(int $cid): int { return (int)val('SELECT COALESCE(SUM(size),0) FROM photos WHERE creche_id=?', [$cid]); }
function ph_level_label(int $l): string
{
    return [0 => rx('Aucune photo', 'لا صور', 'No photos'), 1 => rx('Album des parents', 'ألبوم الأولياء', 'Parents\' album'), 2 => rx('Album + médias de la crèche', 'الألبوم + وسائط الحضانة', 'Album + crèche media')][$l] ?? '';
}
function ph_level_tone(int $l): string { return [0 => 'bad', 1 => 'mid', 2 => 'ok'][$l] ?? ''; }

/** Texte de consentement (brouillon rédigé par l'éditeur — à faire valider par un juriste, comme les CGU). */
function ph_consent_text(?string $lang = null): array
{
    $lang = $lang ?? lang();
    $T = [
    'fr' => ['Autorisation de prise et d\'utilisation de photographies de mon enfant', [
        'Je soussigné(e), parent ou représentant légal de l\'enfant désigné ci-dessus, déclare avoir été informé(e) que la crèche prend des photographies de mon enfant dans le cadre de ses activités éducatives et de la vie quotidienne.',
        'Ces photographies sont des données à caractère personnel concernant un mineur ; elles sont traitées conformément à la législation algérienne sur la protection des personnes physiques à l\'égard du traitement des données à caractère personnel (loi n° 18-07).',
        'Les photographies sont conservées de façon sécurisée dans l\'application Mahd, accessibles uniquement au personnel de la crèche et aux parents de l\'enfant concerné, avec leur compte personnel. Elles ne sont ni vendues, ni cédées à des tiers, ni utilisées pour de la publicité ciblée.',
        'Mon choix est libre et n\'a aucune incidence sur l\'accueil de mon enfant. Je peux le modifier ou le retirer à tout moment, par simple demande à la direction : mon enfant est alors retiré de toutes les photos conservées et les photos où il est seul sont supprimées. Une publication déjà diffusée sur un support public pourra être retirée par la crèche sur demande, sans pouvoir être rappelée auprès de tiers qui l\'auraient déjà copiée.',
        'Je comprends que la crèche, le prestataire de l\'application (l\'éditeur) et moi-même sommes protégés par ce document : la crèche n\'utilise que les photographies dans la limite de l\'autorisation cochée ci-dessous.'],
        ['Je n\'autorise aucune photographie de mon enfant.', 'J\'autorise les photographies de mon enfant, visibles uniquement par la crèche et par moi-même (album privé des parents).', 'J\'autorise en plus la publication de photographies de mon enfant sur les supports de la crèche (réseaux sociaux, site, affichage, brochures).'],
        'Nom du parent / représentant légal', 'Date et signature', 'Enfant', 'Fait à ______________, le ____ / ____ / ________'],
    'ar' => ['ترخيص بالتقاط واستعمال صور طفلي', [
        'أنا الموقّع(ة) أدناه، ولي أمر الطفل المذكور أعلاه أو ممثله القانوني، أصرّح بأنني أُعلمت بأن الحضانة تلتقط صورًا لطفلي في إطار أنشطتها التربوية وحياته اليومية.',
        'هذه الصور معطيات ذات طابع شخصي تخصّ قاصرًا، وتُعالج وفق التشريع الجزائري المتعلق بحماية الأشخاص الطبيعيين في مجال معالجة المعطيات ذات الطابع الشخصي (القانون رقم 18-07).',
        'تُحفظ الصور بشكل آمن في تطبيق «مهد»، ولا يطّلع عليها إلا موظفو الحضانة وأولياء الطفل المعني بحسابهم الشخصي. لا تُباع ولا تُحال إلى الغير ولا تُستعمل في إعلانات موجّهة.',
        'اختياري حرّ ولا أثر له على استقبال طفلي. يمكنني تعديله أو سحبه في أي وقت بطلب بسيط إلى الإدارة: عندئذ يُحذف طفلي من كل الصور المحفوظة وتُمحى الصور التي يظهر فيها وحده. أما ما نُشر سابقًا على وسيط عمومي فيمكن للحضانة سحبه عند الطلب دون أن تستطيع استرجاعه ممن نسخه.',
        'أفهم أن الحضانة ومقدّم التطبيق (الناشر) وأنا محميّون بهذه الوثيقة: لا تستعمل الحضانة الصور إلا في حدود الترخيص المؤشَّر عليه أدناه.'],
        ['لا أسمح بأي صورة لطفلي.', 'أسمح بالتقاط صور لطفلي لا يراها إلا فريق الحضانة وأنا (ألبوم خاص بالأولياء).', 'أسمح كذلك بنشر صور طفلي على وسائط الحضانة (مواقع التواصل، الموقع، اللوحات، المطويات).'],
        'اسم الولي / الممثل القانوني', 'التاريخ والإمضاء', 'الطفل', 'حرّر في ______________، بتاريخ ____ / ____ / ________'],
    'en' => ['Authorisation to take and use photographs of my child', [
        'I, the undersigned, parent or legal guardian of the child named above, declare that I have been informed that the nursery takes photographs of my child as part of its educational activities and daily life.',
        'These photographs are personal data concerning a minor and are processed in accordance with Algerian law on the protection of individuals with regard to personal data processing (Law No. 18-07).',
        'Photographs are stored securely in the Mahd application and are accessible only to nursery staff and to the parents of the child concerned, through their personal account. They are never sold, passed to third parties or used for targeted advertising.',
        'My choice is free and has no effect on my child\'s place. I may change or withdraw it at any time by asking the management: my child is then removed from all stored photographs and photographs showing only my child are deleted. Content already published on a public medium can be taken down by the nursery on request, but cannot be recalled from third parties who already copied it.',
        'I understand that the nursery, the application provider (the publisher) and I are protected by this document: the nursery uses photographs only within the limit of the authorisation ticked below.'],
        ['I do not authorise any photograph of my child.', 'I authorise photographs of my child, visible only to the nursery and myself (private parents\' album).', 'I also authorise publication of photographs of my child on the nursery\'s media (social networks, website, notice boards, brochures).'],
        'Name of parent / legal guardian', 'Date and signature', 'Child', 'Done at ______________, on ____ / ____ / ________'],
    ];
    return $T[$lang] ?? $T['fr'];
}

/** Enregistre un consentement (historique + niveau courant). Le retrait retire l'enfant de ses photos. Renvoie false si l'enfant n'est pas de la crèche. */
function ph_set_consent(int $childId, int $level, string $givenBy, bool $paper, string $note = ''): bool
{
    $c = row('SELECT id FROM children WHERE id=? AND creche_id=?', [$childId, cid()]);
    $level = max(0, min(2, $level)); $givenBy = mb_substr(trim($givenBy), 0, 150);
    if (!$c || $givenBy === '') return false;
    q('INSERT INTO photo_consents (creche_id,child_id,level,given_by,recorded_by,recorded_by_name,text_version,signed_paper,note) VALUES (?,?,?,?,?,?,?,?,?)',
        [cid(), $childId, $level, $givenBy, user()['id'] ?? null, mb_substr((string)(user()['name'] ?? ''), 0, 120), PH_TEXT_VERSION, $paper ? 1 : 0, mb_substr($note, 0, 255) ?: null]);
    q('UPDATE children SET photo_level=? WHERE id=? AND creche_id=?', [$level, $childId, cid()]);
    if ($level === 0) { q('DELETE FROM photo_children WHERE child_id=? AND creche_id=?', [$childId, cid()]); ph_gc(cid()); }
    return true;
}
/** Supprime (fichiers compris) les photos de la crèche qui n'ont plus aucun enfant. */
function ph_gc(int $cid): void
{
    try {
        foreach (rows('SELECT id, file FROM photos WHERE creche_id=? AND id NOT IN (SELECT photo_id FROM photo_children WHERE creche_id=?)', [$cid, $cid]) as $p) ph_remove($cid, $p);
    } catch (Throwable $e) { /* avant migration */ }
}
function ph_remove(int $cid, array $p): void
{
    $d = ph_dir($cid); @unlink($d . '/' . $p['file'] . '.jpg'); @unlink($d . '/' . $p['file'] . '_t.jpg');
    q('DELETE FROM photos WHERE id=? AND creche_id=?', [$p['id'], $cid]);
}

/** Enfants que l'on peut photographier (consentement ≥ 1). */
function ph_eligible(int $cid): array { return rows("SELECT id, first_name, last_name, section, photo_level, reg_no FROM children WHERE creche_id=? AND status='active' AND photo_level>=1 ORDER BY section, first_name", [$cid]); }

function ph_image_save($im, string $path, int $max, int $q): bool
{
    $w = imagesx($im); $h = imagesy($im); $r = min(1, $max / max($w, $h)); $nw = max(1, (int)round($w * $r)); $nh = max(1, (int)round($h * $r));
    $out = imagecreatetruecolor($nw, $nh); $white = imagecolorallocate($out, 255, 255, 255); imagefilledrectangle($out, 0, 0, $nw, $nh, $white);
    imagecopyresampled($out, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
    $ok = imagejpeg($out, $path, $q); imagedestroy($out); return $ok;
}
/** Traite un fichier envoyé : contrôle, rotation EXIF, ré-encodage JPEG + miniature. Renvoie [id|null, code d'erreur]. */
function ph_store(array $f, array $childIds, string $caption, string $takenOn): array
{
    $cid = cid();
    if (!function_exists('imagecreatefromstring')) return [null, 'gd'];
    if (empty($f['tmp_name']) || $f['error'] !== UPLOAD_ERR_OK || $f['size'] <= 0 || $f['size'] > PH_MAX_FILE || !is_uploaded_file($f['tmp_name'])) return [null, 'file'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) return [null, 'type'];
    $info = @getimagesize($f['tmp_name']);
    if (!$info || $info[0] * $info[1] > 40000000) return [null, 'big'];
    if (ph_used($cid) + (int)$f['size'] > ph_quota_mb($cid) * 1048576) return [null, 'quota'];
    $im = @imagecreatefromstring((string)file_get_contents($f['tmp_name']));
    if (!$im) return [null, 'type'];
    if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
        $ex = @exif_read_data($f['tmp_name']); $o = (int)($ex['Orientation'] ?? 1);
        $rot = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
        if ($rot) { $r = imagerotate($im, $rot, 0); if ($r) { imagedestroy($im); $im = $r; } }
    }
    $name = bin2hex(random_bytes(16)); $d = ph_dir($cid);
    if (!ph_image_save($im, $d . '/' . $name . '.jpg', 1600, 82) || !ph_image_save($im, $d . '/' . $name . '_t.jpg', 420, 78)) { imagedestroy($im); return [null, 'save']; }
    imagedestroy($im);
    $size = (int)filesize($d . '/' . $name . '.jpg') + (int)filesize($d . '/' . $name . '_t.jpg');
    q('INSERT INTO photos (creche_id,file,caption,taken_on,size,uploaded_by,uploaded_by_name) VALUES (?,?,?,?,?,?,?)',
        [$cid, $name, mb_substr($caption, 0, 200) ?: null, $takenOn, $size, user()['id'] ?? null, mb_substr((string)(user()['name'] ?? ''), 0, 120)]);
    $id = (int)db()->lastInsertId();
    foreach ($childIds as $c) q('INSERT IGNORE INTO photo_children (photo_id,child_id,creche_id) VALUES (?,?,?)', [$id, $c, $cid]);
    return [$id, ''];
}

/** Photos d'une crèche (avec leurs enfants), filtrables. Explicite : $cid. */
function ph_list(int $cid, int $childId = 0, int $limit = 60, int $offset = 0): array
{
    $w = 'p.creche_id=?'; $a = [$cid];
    if ($childId) { $w .= ' AND p.id IN (SELECT photo_id FROM photo_children WHERE child_id=? AND creche_id=?)'; $a[] = $childId; $a[] = $cid; }
    $list = rows("SELECT p.* FROM photos p WHERE $w ORDER BY p.taken_on DESC, p.id DESC LIMIT " . (int)$limit . ' OFFSET ' . (int)$offset, $a);
    foreach ($list as &$p) {
        $p['kids'] = rows('SELECT c.id, c.first_name, c.last_name, c.photo_level FROM photo_children pc JOIN children c ON c.id=pc.child_id AND c.creche_id=pc.creche_id WHERE pc.photo_id=? AND pc.creche_id=? ORDER BY c.first_name', [$p['id'], $cid]);
        $p['publishable'] = $p['kids'] && !array_filter($p['kids'], fn($k) => (int)$k['photo_level'] < 2);
    }
    return $list;
}
/** Un parent peut-il voir cette photo ? (lié à un enfant de la photo, consentement ≥ 1, même crèche) */
function ph_parent_can(int $cid, int $pid, int $photoId): bool
{
    return (bool)val('SELECT 1 FROM photo_children pc JOIN child_parent cp ON cp.child_id=pc.child_id JOIN children c ON c.id=pc.child_id AND c.creche_id=pc.creche_id
                      WHERE pc.photo_id=? AND pc.creche_id=? AND cp.parent_id=? AND c.photo_level>=1 LIMIT 1', [$photoId, $cid, $pid]);
}
function ph_album(int $cid, int $childId, int $limit = 60): array
{
    try { return rows('SELECT p.id, p.caption, p.taken_on FROM photos p JOIN photo_children pc ON pc.photo_id=p.id AND pc.creche_id=p.creche_id JOIN children c ON c.id=pc.child_id AND c.creche_id=pc.creche_id
                      WHERE p.creche_id=? AND pc.child_id=? AND c.photo_level>=1 ORDER BY p.taken_on DESC, p.id DESC LIMIT ' . (int)$limit, [$cid, $childId]); }
    catch (Throwable $e) { return []; }
}

/* ---- Photo de profil de l'enfant (distincte de la galerie : n'apparaît dans aucun album) ---- */
function ph_avatar_url(?array $c, bool $abs = false): ?string
{
    if (!$c || empty($c['avatar'])) return null;
    return ($abs ? app_base_url() : ($GLOBALS['cfg']['base_url'] ?? '')) . '/index.php?p=photo&avatar=' . (int)$c['id'] . '&v=' . substr((string)$c['avatar'], 0, 8);
}
/** Enregistre la photo de profil (recadrée au carré, 400 px, JPEG). Renvoie null si OK, sinon file | type | big | gd. $cid explicite (équipe ou portail). */
function ph_avatar_store(array $f, int $cid, int $childId): ?string
{
    if (!function_exists('imagecreatefromstring')) return 'gd';
    if (empty($f['tmp_name']) || $f['error'] !== UPLOAD_ERR_OK || $f['size'] <= 0 || $f['size'] > PH_MAX_FILE || !is_uploaded_file($f['tmp_name'])) return 'file';
    $child = row('SELECT id, avatar FROM children WHERE id=? AND creche_id=?', [$childId, $cid]); if (!$child) return 'file';
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) return 'type';
    $info = @getimagesize($f['tmp_name']); if (!$info || $info[0] * $info[1] > 40000000) return 'big';
    $im = @imagecreatefromstring((string)file_get_contents($f['tmp_name'])); if (!$im) return 'type';
    if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
        $o = (int)((@exif_read_data($f['tmp_name']))['Orientation'] ?? 1); $rot = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
        if ($rot) { $r = imagerotate($im, $rot, 0); if ($r) { imagedestroy($im); $im = $r; } }
    }
    $w = imagesx($im); $h = imagesy($im); $s = min($w, $h); $out = imagecreatetruecolor(400, 400);
    imagecopyresampled($out, $im, 0, 0, intdiv($w - $s, 2), intdiv($h - $s, 2), 400, 400, $s, $s); imagedestroy($im);
    $dir = dirname(__DIR__) . '/storage/avatars/' . $cid; if (!is_dir($dir)) @mkdir($dir, 0775, true);
    $name = bin2hex(random_bytes(16)); $ok = imagejpeg($out, $dir . '/' . $name . '.jpg', 85); imagedestroy($out);
    if (!$ok) return 'file';
    q('UPDATE children SET avatar=? WHERE id=? AND creche_id=?', [$name, $childId, $cid]);
    if ($child['avatar']) @unlink($dir . '/' . $child['avatar'] . '.jpg');
    return null;
}
function ph_avatar_remove(int $cid, int $childId): void
{
    $old = (string)val('SELECT avatar FROM children WHERE id=? AND creche_id=?', [$childId, $cid]);
    if ($old !== '') @unlink(dirname(__DIR__) . '/storage/avatars/' . $cid . '/' . $old . '.jpg');
    q('UPDATE children SET avatar=NULL WHERE id=? AND creche_id=?', [$childId, $cid]);
}
function ph_avatar_error(string $e): string
{
    return ['type' => rx('Format non accepté (JPEG, PNG ou WebP).', 'صيغة غير مقبولة (JPEG أو PNG أو WebP).', 'Format not accepted (JPEG, PNG or WebP).'), 'big' => rx('Image trop grande.', 'الصورة كبيرة جدا.', 'Image too large.')][$e]
        ?? rx('Fichier invalide ou trop lourd (12 Mo max).', 'ملف غير صالح أو ثقيل (12 م.ب كحد أقصى).', 'Invalid or too large file (12 MB max).');
}
/** Pastille ronde : photo de profil ou initiale. $size en px. */
function ph_avatar_html(array $c, int $size = 44): string
{
    $u = ph_avatar_url($c);
    return $u ? '<img src="' . e($u) . '" alt="" class="av" style="width:' . $size . 'px;height:' . $size . 'px">'
              : '<span class="av av-i" style="width:' . $size . 'px;height:' . $size . 'px;font-size:' . (int)($size * .45) . 'px">' . e(mb_substr((string)$c['first_name'], 0, 1)) . '</span>';
}
