<?php
/* Petites visualisations SVG sans dépendance (thème : variables CSS --acc, --ok, --warn, --bad, --soft, --line, --muted). */

/** Jauge circulaire. $pct 0..100 ; $tone : acc|ok|warn|bad. */
function dv_ring(float $pct, string $big, string $label, string $sub = '', string $tone = 'acc'): string
{
    $p = max(0, min(100, $pct));
    return '<div class="dv-ring ' . e($tone) . '"><svg viewBox="0 0 120 120" role="img" aria-label="' . e($label . ' ' . $big) . '">'
        . '<circle class="t" cx="60" cy="60" r="50" pathLength="100"/>'
        . '<circle class="v" cx="60" cy="60" r="50" pathLength="100" stroke-dasharray="' . round($p, 1) . ' 100" transform="rotate(-90 60 60)"/>'
        . '<text x="60" y="66" text-anchor="middle">' . e($big) . '</text></svg>'
        . '<div class="dv-cap"><b>' . e($label) . '</b>' . ($sub !== '' ? '<span>' . e($sub) . '</span>' : '') . '</div></div>';
}

/** Histogramme. $data = [[label, value, highlight?], ...] ; $target = ligne pointillée (ou null). */
function dv_bars(array $data, float|array|null $target = null, string $unit = ''): string
{
    $n = max(1, count($data));
    $tg = is_array($target) ? array_map('floatval', $target) : ($target !== null ? [(float)$target] : []);
    $max = max(1.0, ...$tg, ...array_map(fn($d) => (float)$d[1], $data ?: [[0, 0]]));
    $W = 320; $H = 150; $base = 126; $top = 16; $gap = 6; $bw = ($W - $gap * ($n + 1)) / $n;
    $s = '<svg class="dv-bars" viewBox="0 0 ' . $W . ' ' . $H . '" preserveAspectRatio="none" role="img">';
    foreach ([0.5, 1] as $g) { $y = $base - ($base - $top) * $g; $s .= '<line class="g" x1="0" x2="' . $W . '" y1="' . round($y, 1) . '" y2="' . round($y, 1) . '"/>'; }
    foreach ($data as $i => $d) {
        $h = ($base - $top) * ((float)$d[1] / $max); $x = $gap + $i * ($bw + $gap); $y = $base - $h;
        $s .= '<g><title>' . e($d[0] . ' : ' . (is_float($d[1]) ? number_format($d[1], 0, ',', ' ') : $d[1]) . $unit) . '</title>'
            . '<rect class="b' . (!empty($d[2]) ? ' hi' : '') . '" x="' . round($x, 1) . '" y="' . round($y, 1) . '" width="' . round($bw, 1) . '" height="' . round(max($h, 1.5), 1) . '" rx="' . round(min(6, $bw / 2), 1) . '" style="animation-delay:' . ($i * 40) . 'ms"/>'
            . '<text class="l" x="' . round($x + $bw / 2, 1) . '" y="' . ($H - 6) . '" text-anchor="middle">' . e($d[0]) . '</text></g>';
    }
    if (is_array($target)) {   // un trait par barre : l'objectif de CE mois
        foreach ($data as $i => $d) { $t = (float)($tg[$i] ?? 0); if ($t <= 0) continue; $x = $gap / 2 + $i * ($bw + $gap); $y = $base - ($base - $top) * ($t / $max);
            $s .= '<line class="tg" x1="' . round($x, 1) . '" x2="' . round($x + $bw + $gap, 1) . '" y1="' . round($y, 1) . '" y2="' . round($y, 1) . '"><title>' . e(number_format($t, 0, ',', ' ') . $unit) . '</title></line>'; }
    } elseif ($target !== null && $target > 0) { $y = $base - ($base - $top) * ($target / $max); $s .= '<line class="tg" x1="0" x2="' . $W . '" y1="' . round($y, 1) . '" y2="' . round($y, 1) . '"/>'; }
    return $s . '</svg>';
}

/** Anneau de répartition + légende. $parts = [[label, value], ...]. */
function dv_donut(array $parts, string $center = ''): string
{
    $tot = array_sum(array_map(fn($p) => (float)$p[1], $parts));
    $o = '<div class="dv-donut"><svg viewBox="0 0 120 120" role="img"><circle class="t" cx="60" cy="60" r="46" pathLength="100"/>';
    $off = 0.0;
    if ($tot > 0) foreach ($parts as $i => $p) {
        $v = (float)$p[1] / $tot * 100; if ($v <= 0) continue;
        $o .= '<circle class="s s' . ($i % 6) . '" cx="60" cy="60" r="46" pathLength="100" stroke-dasharray="' . round(max(0, $v - 1.2), 2) . ' 100" stroke-dashoffset="' . round(-$off, 2) . '" transform="rotate(-90 60 60)"/>';
        $off += $v;
    }
    $o .= '<text x="60" y="66" text-anchor="middle">' . e($center) . '</text></svg><ul>';
    foreach ($parts as $i => $p) $o .= '<li><i class="s' . ($i % 6) . '"></i>' . e($p[0]) . ' <b>' . (int)$p[1] . '</b></li>';
    return $o . '</ul></div>';
}
