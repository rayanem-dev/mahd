<?php
/* Cartes d'identité (enfants / personnel) : une carte ou une planche de cartes à imprimer (2 colonnes, 10 par page A4). */

/** Page HTML complète. $items = [['staff' => bool, 'c' => [reg_no, first_name, last_name, section, code], 'phone' => string], ...] */
function cards_page(array $items, string $crecheName, string $title): string
{
    $many = count($items) > 1; $base = $GLOBALS['cfg']['base_url'] ?? '';
    $valid = date('d/m/Y', strtotime((((int)date('n') >= 8) ? date('Y') + 1 : date('Y')) . '-08-31'));
    $h = '<!doctype html><html lang="' . lang() . '" dir="' . dir_attr() . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . e($title) . '</title>'
        . '<link rel="stylesheet" href="' . e($base) . '/assets/app.css">' . ($many ? '<style>@page{size:A4;margin:6mm}</style>' : '') . '</head><body class="cardpage">'
        . '<div class="' . ($many ? 'cardsheet' : 'cardone') . '">';
    foreach ($items as $it) {
        $c = $it['c']; $staff = !empty($it['staff']);
        $h .= '<div class="idcard"><div class="idhead">' . e($crecheName) . ' · Mahd</div><div class="idbody"><div class="idinfo">'
            . ($staff ? '<div class="tag">' . e(t('staff_card')) . '</div>' : '<div class="badge big">' . str_pad((string)$c['reg_no'], 3, '0', STR_PAD_LEFT) . '</div>')
            . '<h2>' . e(trim($c['first_name'] . ' ' . $c['last_name'])) . '</h2><div>' . e($c['section']) . '</div><div class="ltr">' . e($it['phone'] ?? '') . '</div></div>'
            . '<div class="qr" data-code="' . e($c['code']) . '"></div></div>'
            . '<div class="idfoot"><svg class="bc ltr" data-code="' . e($c['code']) . '"></svg><div class="idvalid">' . e(t('valid_until')) . ' ' . e($valid) . '</div></div>'
            . '<div class="idcode ltr">' . e($c['code']) . '</div></div>';
    }
    $h .= '</div><p class="noprint center"><button class="btn primary" data-print>' . e(t('print')) . ($many ? ' (' . count($items) . ')' : '') . '</button></p>'
        . '<script src="' . e(asset_url('assets/ui.js')) . '"></script><script src="' . e($base) . '/assets/qrcode.js"></script><script src="' . e($base) . '/assets/jsbarcode.code128.min.js"></script>'
        . '<script nonce="' . csp_nonce() . '">document.querySelectorAll(".bc").forEach(function(s){try{JsBarcode(s,s.dataset.code,{format:"CODE128",height:28,width:1.3,displayValue:false,margin:0});}catch(e){}});'
        . 'document.querySelectorAll(".qr").forEach(function(el){var q=qrcode(0,"M");q.addData(el.dataset.code);q.make();el.innerHTML=q.createSvgTag({cellSize:4,margin:0,scalable:true});});</script></body></html>';
    return $h;
}
