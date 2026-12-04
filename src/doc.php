<?php
declare(strict_types=1);
/* Documents imprimables / PDF (via « Imprimer → Enregistrer en PDF » du navigateur) : en-tête avec logo et crèche, indicateurs, jauge, tableaux à lignes alternées,
   totaux, pied de page numéroté. Page autonome (sans menu). Utilisé par les rapports, l'état des paiements, le journal et les listes. */

function doc_open(string $title, string $subtitle = '', array $o = []): void
{
    $land = !empty($o['landscape']); $base = $GLOBALS['cfg']['base_url'] ?? '';
    $cr = creche()['name'] ?? ''; $rtl = dir_attr() === 'rtl';
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="' . e(lang()) . '" dir="' . dir_attr() . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . e($title . ' — ' . $cr) . '</title><style>
:root{--pri:' . cr_pri(creche()) . ';--ink:#1d2b3a;--muted:#667789;--line:#d7dfe9;--soft:#eef3f9;--ok:#14866d;--bad:#d64545;--warn:#b87500}
*{box-sizing:border-box}body{font:13px/1.45 "Segoe UI",Tahoma,Arial,sans-serif;color:var(--ink);margin:0;background:#e9eef4}
.sheet{max-width:' . ($land ? '1100' : '800') . 'px;margin:18px auto;background:#fff;padding:26px 30px;border-radius:10px;box-shadow:0 2px 14px #0002}
.head{display:flex;align-items:center;gap:14px;border-bottom:3px solid var(--pri);padding-bottom:12px;margin-bottom:14px}.head img{height:46px}
.head .t{flex:1}.head h1{margin:0;font-size:20px;color:var(--pri)}.head .s{color:var(--muted);font-size:12px}.head .c{font-weight:700;text-align:' . ($rtl ? 'left' : 'right') . '}
.kpis{display:flex;gap:10px;flex-wrap:wrap;margin:12px 0}.kpi{flex:1 1 130px;border:1px solid var(--line);border-radius:10px;padding:9px 12px;background:var(--soft)}
.kpi b{display:block;font-size:19px}.kpi span{color:var(--muted);font-size:11.5px}.kpi.ok b{color:var(--ok)}.kpi.bad b{color:var(--bad)}.kpi.warn b{color:var(--warn)}
h2{font-size:14px;margin:18px 0 6px;color:var(--pri);border-bottom:1px solid var(--line);padding-bottom:3px}
table{width:100%;border-collapse:collapse;margin:6px 0 10px}th{background:var(--pri);color:#fff;font-weight:600;padding:6px 8px;text-align:center;font-size:12px}
td{padding:5px 8px;border-bottom:1px solid var(--line)}tr:nth-child(even) td{background:var(--soft)}td.n{text-align:right;white-space:nowrap}td.c{text-align:center}
tr.tot td{font-weight:700;background:#dce6f2!important;border-top:2px solid var(--pri)}.ok{color:var(--ok);font-weight:600}.bad{color:var(--bad);font-weight:600}.warn{color:var(--warn);font-weight:600}
.gauge{margin:8px 0 12px}.gauge .bar{height:16px;background:#e3e9f0;border-radius:99px;overflow:hidden}.gauge .bar i{display:block;height:100%;background:linear-gradient(90deg,#14866d,#42b99a)}
.gauge .l{display:flex;justify-content:space-between;font-size:12px;margin-top:3px;color:var(--muted)}.muted{color:var(--muted)}.empty{color:var(--muted);font-style:italic;padding:4px 0}
.foot{margin-top:18px;border-top:1px solid var(--line);padding-top:6px;color:var(--muted);font-size:11px;display:flex;justify-content:space-between}
.bar2{max-width:' . ($land ? '1100' : '800') . 'px;margin:14px auto 0;display:flex;gap:8px;justify-content:center}.btn{border:0;background:var(--pri);color:#fff;border-radius:99px;padding:9px 20px;font:inherit;cursor:pointer;text-decoration:none}.btn.g{background:#fff;color:var(--pri);border:1px solid var(--pri)}
@page{size:A4 ' . ($land ? 'landscape' : 'portrait') . ';margin:14mm 12mm 16mm;@bottom-center{content:counter(page) " / " counter(pages);font-size:10px;color:#667789}}
@media print{body{background:#fff}.sheet{box-shadow:none;margin:0;padding:0;max-width:none;border-radius:0}.bar2{display:none}thead{display:table-header-group}tr{break-inside:avoid}h2{break-after:avoid}*{-webkit-print-color-adjust:exact;print-color-adjust:exact}}
</style></head><body><div class="bar2"><button class="btn" data-print>🖨 ' . e(t('doc_print_pdf')) . '</button><a class="btn g" href="javascript:history.back()">' . e(t('back')) . '</a></div>
<div class="sheet"><div class="head"><img src="' . e(cr_logo_url(creche()) ?: ($base . '/assets/logo-' . (lang() === 'ar' ? 'ar' : 'fr') . '.png')) . '" alt="' . e($cr) . '"><div class="t"><h1>' . e($title) . '</h1><div class="s">' . e($subtitle) . '</div></div><div class="c">' . e($cr) . '</div></div>';
}
function doc_kpis(array $items): void
{
    echo '<div class="kpis">';
    foreach ($items as [$label, $value, $tone]) echo '<div class="kpi ' . e((string)$tone) . '"><b>' . e((string)$value) . '</b><span>' . e((string)$label) . '</span></div>';
    echo '</div>';
}
function doc_gauge(int $pct, string $label, string $left = '', string $right = ''): void
{
    $pct = max(0, min(100, $pct));
    echo '<div class="gauge"><div class="l"><b>' . e($label) . '</b><b>' . $pct . '%</b></div><div class="bar"><i style="width:' . $pct . '%"></i></div><div class="l"><span>' . e($left) . '</span><span>' . e($right) . '</span></div></div>';
}
function doc_section(string $title): void { echo '<h2>' . e($title) . '</h2>'; }
function doc_empty(string $text): void { echo '<div class="empty">' . e($text) . '</div>'; }
/** $align : un code par colonne — « l » gauche, « n » nombre (aligné à droite), « c » centré. Une cellule peut être ['v' => texte, 'tone' => 'ok|bad|warn']. */
function doc_table(array $headers, array $rows, array $align = [], ?array $total = null): void
{
    $cell = static function ($v, string $a, string $tag = 'td') {
        $tone = ''; if (is_array($v)) { $tone = (string)($v['tone'] ?? ''); $v = $v['v'] ?? ''; }
        return '<' . $tag . ($a === 'n' ? ' class="n' . ($tone ? ' ' . $tone : '') . '"' : ($a === 'c' ? ' class="c' . ($tone ? ' ' . $tone : '') . '"' : ($tone ? ' class="' . $tone . '"' : ''))) . '>' . e((string)$v) . '</' . $tag . '>';
    };
    echo '<table><thead><tr>' . implode('', array_map(fn($h) => '<th>' . e((string)$h) . '</th>', $headers)) . '</tr></thead><tbody>';
    foreach ($rows as $r) { echo '<tr>'; foreach (array_values($r) as $i => $v) echo $cell($v, $align[$i] ?? 'l'); echo '</tr>'; }
    if ($total) { echo '<tr class="tot">'; foreach (array_values($total) as $i => $v) echo $cell($v, $align[$i] ?? 'l'); echo '</tr>'; }
    echo '</tbody></table>';
}
function doc_close(string $footLeft = ''): never
{
    echo '<div class="foot"><span>' . e($footLeft ?: cr_powered() . ' — ' . (creche()['name'] ?? '')) . '</span><span>' . e(date('d/m/Y H:i')) . '</span></div></div><script src="' . e(asset_url('assets/ui.js')) . '"></script></body></html>';
    exit;
}
