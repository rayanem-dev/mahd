<?php
declare(strict_types=1);
/* Identité d'une crèche : code de connexion (slug), logo, couleur. « Propulsé par Mahd » reste visible en petit partout où la crèche s'affiche.
   Le logo est public (il sert sur la page de connexion) ; il est ré-encodé en PNG (≤ 360×160) et rangé hors du web (storage/logos/<crèche>/). */

function cr_powered(): string { return rx('Propulsé par Mahd', 'مطور من مهد', 'Powered by Mahd'); }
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
const CR_ACC = '#7a86d9';   // lavande douce : thème par défaut
/** Palettes proposées à la direction (clé => [fr, ar, en, couleur d'accent]). Tout le thème clair ET sombre en est déduit. */
function cr_palettes(): array
{
    return ['lavande' => ['Lavande', 'لافندر', 'Lavender', '#7a86d9'], 'menthe' => ['Menthe', 'نعناع', 'Mint', '#4fb99f'], 'peche' => ['Pêche', 'خوخي', 'Peach', '#f2937f'], 'rose' => ['Rose', 'وردي', 'Rose', '#e888b1'],
            'ciel' => ['Ciel', 'سماوي', 'Sky', '#5aa9e6'], 'sauge' => ['Sauge', 'مريمية', 'Sage', '#8cb894'], 'abricot' => ['Abricot', 'مشمشي', 'Apricot', '#eba14b'], 'violet' => ['Violette', 'بنفسجي', 'Violet', '#a07be0']];
}
function cr_rgb(string $h): array { return [hexdec(substr($h, 1, 2)), hexdec(substr($h, 3, 2)), hexdec(substr($h, 5, 2))]; }
function cr_hex(array $c): string { return sprintf('#%02x%02x%02x', max(0, min(255, (int)round($c[0]))), max(0, min(255, (int)round($c[1]))), max(0, min(255, (int)round($c[2])))); }
function cr_mix(string $a, string $b, float $t): string { $x = cr_rgb($a); $y = cr_rgb($b); return cr_hex([$x[0] * (1 - $t) + $y[0] * $t, $x[1] * (1 - $t) + $y[1] * $t, $x[2] * (1 - $t) + $y[2] * $t]); }
function cr_scale(string $a, float $f): string { $x = cr_rgb($a); return cr_hex([$x[0] * $f, $x[1] * $f, $x[2] * $f]); }
function cr_contrast(string $a, string $b = '#ffffff'): float
{
    $l = function (string $h): float { $o = 0.0; foreach ([0.2126, 0.7152, 0.0722] as $i => $w) { $v = cr_rgb($h)[$i] / 255; $o += $w * ($v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4); } return $o; };
    $x = $l($a); $y = $l($b); return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
}
/** Couleur d'accent de la crèche (celle choisie, sinon lavande). */
function cr_color(?array $c): string { $h = (string)($c['brand_color'] ?? ''); return preg_match('/^#[0-9a-f]{6}$/i', $h) ? strtolower($h) : CR_ACC; }
/** Couleur de boutons / en-têtes : l'accent, foncé juste ce qu'il faut pour que le texte blanc reste lisible. */
function cr_pri(?array $c): string { return cr_pri_of(cr_color($c)); }
function cr_pri_of(string $acc): string { $f = 1.0; $p = $acc; while (cr_contrast($p) < 4.2 && $f > 0.4) { $f -= 0.03; $p = cr_scale($acc, $f); } return $p; }
/** Toutes les variables du thème, clair et sombre, déduites d'UNE couleur d'accent. */
function cr_theme_vars(string $acc): array
{
    $pri = cr_pri_of($acc); $priD = cr_scale($pri, 0.8); $w = '#ffffff'; $base = '#0f0e17'; $ink = cr_mix($priD, '#000000', 0.55);
    $light = ['bg' => cr_mix($acc, $w, 0.93), 'card' => $w, 'card2' => cr_mix($acc, $w, 0.96), 'ink' => $ink, 'muted' => cr_mix($ink, $w, 0.36), 'pri' => $pri, 'pri-d' => $priD, 'acc' => $acc,
              'soft' => cr_mix($acc, $w, 0.86), 'line' => cr_mix($acc, $w, 0.78), 'inp' => $w, 'inpb' => cr_mix($acc, $w, 0.62), 'tag' => cr_mix($acc, $w, 0.84), 'side' => $priD, 'on' => '#ffffff'];
    $dark = ['bg' => cr_mix($acc, $base, 0.93), 'card' => cr_mix($acc, $base, 0.89), 'card2' => cr_mix($acc, $base, 0.92), 'ink' => '#ece9f6', 'muted' => cr_mix('#ece9f6', $base, 0.42), 'pri' => $acc, 'pri-d' => cr_mix($acc, $w, 0.35), 'acc' => $acc,
             'soft' => cr_mix($acc, $base, 0.8), 'line' => cr_mix($acc, $base, 0.76), 'inp' => cr_mix($acc, $base, 0.93), 'inpb' => cr_mix($acc, $base, 0.7), 'tag' => cr_mix($acc, $base, 0.78), 'side' => cr_mix($acc, $base, 0.86), 'on' => $base];
    return ['light' => $light, 'dark' => $dark];
}
function cr_theme_css(string $acc): string
{
    $t = cr_theme_vars($acc); $f = fn($v) => implode(';', array_map(fn($k, $x) => '--' . $k . ':' . $x, array_keys($v), $v));
    return ':root{' . $f($t['light']) . '}:root[data-theme="dark"]{' . $f($t['dark']) . ';color-scheme:dark}';
}
/** Style de marque à placer dans <head> APRÈS la feuille de style : thème complet de la crèche (rien si elle garde le thème par défaut). */
function brand_css(?array $c): string
{
    $a = cr_color($c); if ($a === CR_ACC) return '';
    return '<style>' . cr_theme_css($a) . '</style><meta name="theme-color" content="' . cr_pri_of($a) . '">';
}
/** Adresse du logo (null si la crèche n'en a pas). $abs = adresse complète (e-mails). */
function cr_logo_url(?array $c, bool $abs = false): ?string
{
    if (!$c || empty($c['logo'])) return null;
    $who = !empty($c['slug']) ? 'c=' . rawurlencode((string)$c['slug']) : 'i=' . (int)($c['id'] ?? 0);   // une crèche sans code a quand même son logo (identifiée par son numéro)
    $q = '/index.php?p=logo&' . $who . '&v=' . substr((string)$c['logo'], 0, 8);
    return ($abs ? app_base_url() : ($GLOBALS['cfg']['base_url'] ?? '')) . $q;
}
function cr_login_url(array $c, string $page = 'login'): string { return app_base_url() . '/index.php?p=' . $page . '&c=' . rawurlencode((string)($c['slug'] ?? '')); }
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

/** Position carte saisie par la direction : coordonnées « lat, lng » ou lien https (Google Maps, OSM…). Retourne la valeur nettoyée ou null. */
function cr_map_clean(string $v): ?string {
    $v = trim($v);
    if ($v === '') return null;
    if (preg_match('/^(-?\d{1,2}(?:\.\d+)?)\s*[,; ]\s*(-?\d{1,3}(?:\.\d+)?)$/', $v, $m) && abs((float)$m[1]) <= 90 && abs((float)$m[2]) <= 180) return $m[1] . ',' . $m[2];
    if (preg_match('~^https://[^\s<>"\']{4,480}$~i', $v)) return $v;
    return null;
}
/** Coordonnées [lat, lng] si connues (valeur directe ou « @lat,lng » / « !3dlat!4dlng » d'un lien Google Maps). */
function cr_map_coords(?array $c): ?array {
    $v = (string)($c['map_url'] ?? '');
    if (preg_match('/^(-?[\d.]+),(-?[\d.]+)$/', $v, $m)) return [(float)$m[1], (float)$m[2]];
    if (preg_match('/@(-?\d{1,2}\.\d+),(-?\d{1,3}\.\d+)/', $v, $m) || preg_match('/!3d(-?\d{1,2}\.\d+)!4d(-?\d{1,3}\.\d+)/', $v, $m)) return [(float)$m[1], (float)$m[2]];
    return null;
}
/** Lien « ouvrir la carte / itinéraire » : position précise si saisie, sinon recherche sur l'adresse ; null si rien. */
function cr_map_link(?array $c): ?string {
    $v = (string)($c['map_url'] ?? '');
    if ($v !== '') return preg_match('/^https:/i', $v) ? $v : 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($v);
    $a = trim((string)($c['address'] ?? ''));
    return $a !== '' ? 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($a) : null;
}
