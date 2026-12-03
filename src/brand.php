<?php
declare(strict_types=1);
/* Identité d'une crèche : code de connexion (slug), logo, couleur. « Propulsé par Mahd » reste visible en petit partout où la crèche s'affiche.
   Le logo est public (il sert sur la page de connexion) ; il est ré-encodé en PNG (≤ 360×160) et rangé hors du web (storage/logos/<crèche>/). */

function cr_powered(): string { return rx('Propulsé par Mahd', 'مدعوم من مهد', 'Powered by Mahd'); }
function cr_slugify(string $name): string
{
    $s = function_exists('iconv') ? (string)@iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) : '';
    $s = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $s), '-'));
    $s = substr($s, 0, 24);
    return strlen($s) >= 3 ? $s : 'creche';
}
function cr_slug_ok(string $s): bool { return (bool)preg_match('/^[a-z0-9](?:[a-z0-9-]{1,28})[a-z0-9]$/', $s); }
/** Donne un code unique à une crèche qui vient d'être créée (sans erreur avant migration). */
function cr_assign_slug(int $id, string $name): void
{
    try {
        $base = cr_slugify($name); $s = $base; $i = 1;
        while (val('SELECT id FROM creches WHERE slug=? AND id<>?', [$s, $id])) $s = $base . '-' . (++$i);
        q('UPDATE creches SET slug=? WHERE id=?', [$s, $id]);
    } catch (Throwable $e) { }
}
function cr_by_slug(string $s): ?array
{
    $s = strtolower(trim($s)); if (!cr_slug_ok($s)) return null;
    try { return row('SELECT * FROM creches WHERE slug=?', [$s]); } catch (Throwable $e) { return null; }
}
function cr_color(?array $c): string { $h = (string)($c['brand_color'] ?? ''); return preg_match('/^#[0-9a-f]{6}$/i', $h) ? strtolower($h) : '#3f6fa3'; }
function cr_dark(string $hex, float $f = 0.78): string
{
    [$r, $g, $b] = [hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2))];
    return sprintf('#%02x%02x%02x', (int)($r * $f), (int)($g * $f), (int)($b * $f));
}
/** Adresse du logo (null si la crèche n'en a pas). $abs = adresse complète (e-mails). */
function cr_logo_url(?array $c, bool $abs = false): ?string
{
    if (!$c || empty($c['logo']) || empty($c['slug'])) return null;
    $q = '/index.php?p=logo&c=' . rawurlencode($c['slug']) . '&v=' . substr((string)$c['logo'], 0, 8);
    return ($abs ? app_base_url() : ($GLOBALS['cfg']['base_url'] ?? '')) . $q;
}
function cr_login_url(array $c, string $page = 'login'): string { return app_base_url() . '/index.php?p=' . $page . '&c=' . rawurlencode((string)($c['slug'] ?? '')); }
/** Style de marque (couleur principale) à placer dans <head>. */
function brand_css(?array $c): string
{
    $h = cr_color($c); if ($h === '#3f6fa3') return '';
    return '<style>:root{--pri:' . $h . ';--pri-d:' . cr_dark($h) . '}</style><meta name="theme-color" content="' . $h . '">';
}
/** Crèche à afficher sur une page publique : ?c=code, sinon le dernier code utilisé sur cet appareil. */
function brand_public(): ?array
{
    $s = (string)($_GET['c'] ?? $_COOKIE['mahd_c'] ?? '');
    return $s !== '' ? cr_by_slug($s) : null;
}
function brand_remember(?array $c): void { if ($c && !empty($c['slug']) && !headers_sent()) setcookie('mahd_c', (string)$c['slug'], ['expires' => time() + 31536000, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']); }
function brand_logo_img(?array $c, string $fallback, string $cls = 'logo-login'): string
{
    $u = cr_logo_url($c);
    return $u ? '<img class="' . $cls . '" src="' . e($u) . '" alt="' . e($c['name']) . '" style="object-fit:contain">' : $fallback;
}
function brand_powered_html(): string { return '<p class="muted center small" style="margin:10px 0 0">' . e(cr_powered()) . ' · <img src="' . e(($GLOBALS['cfg']['base_url'] ?? '') . '/assets/logo-mark.png') . '" alt="" style="height:14px;vertical-align:middle"></p>'; }

/** Enregistre le logo envoyé par la direction. Renvoie null si OK, sinon un code d'erreur (file | type | gd). */
function cr_logo_store(array $f, int $cid): ?string
{
    if (!function_exists('imagecreatefromstring')) return 'gd';
    if (empty($f['tmp_name']) || $f['error'] !== UPLOAD_ERR_OK || $f['size'] <= 0 || $f['size'] > 3 * 1048576 || !is_uploaded_file($f['tmp_name'])) return 'file';
    if (!in_array((new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']), ['image/jpeg', 'image/png', 'image/webp'], true)) return 'type';
    $info = @getimagesize($f['tmp_name']); if (!$info || $info[0] * $info[1] > 25000000) return 'file';
    $im = @imagecreatefromstring((string)file_get_contents($f['tmp_name'])); if (!$im) return 'type';
    $w = imagesx($im); $h = imagesy($im); $r = min(1, 360 / $w, 160 / $h); $nw = max(1, (int)round($w * $r)); $nh = max(1, (int)round($h * $r));
    $out = imagecreatetruecolor($nw, $nh); imagealphablending($out, false); imagesavealpha($out, true); imagefill($out, 0, 0, imagecolorallocatealpha($out, 255, 255, 255, 127));
    imagecopyresampled($out, $im, 0, 0, 0, 0, $nw, $nh, $w, $h); imagedestroy($im);
    $dir = dirname(__DIR__) . '/storage/logos/' . $cid; if (!is_dir($dir)) @mkdir($dir, 0775, true);
    $name = bin2hex(random_bytes(16)); $ok = imagepng($out, $dir . '/' . $name . '.png', 8); imagedestroy($out);
    if (!$ok) return 'file';
    $old = (string)val('SELECT logo FROM creches WHERE id=?', [$cid]);
    q('UPDATE creches SET logo=? WHERE id=?', [$name, $cid]);
    if ($old !== '') @unlink($dir . '/' . $old . '.png');
    return null;
}
function cr_logo_remove(int $cid): void
{
    $old = (string)val('SELECT logo FROM creches WHERE id=?', [$cid]);
    if ($old !== '') @unlink(dirname(__DIR__) . '/storage/logos/' . $cid . '/' . $old . '.png');
    q('UPDATE creches SET logo=NULL WHERE id=?', [$cid]);
}
