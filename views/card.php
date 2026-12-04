<?php
$isStaff = isset($_GET['staff']);
if ($isStaff) {
    $st = row('SELECT * FROM staff WHERE id=? AND creche_id=?', [(int)$_GET['staff'], cid()]);
    if (!$st) { http_response_code(404); exit('404'); }
    $c = ['id' => $st['id'], 'reg_no' => '', 'first_name' => $st['full_name'], 'last_name' => '', 'section' => $st['job'], 'code' => $st['code']];
    $mp = ['phone' => $st['phone']];
} else {
    $c = get_child((int)($_GET['id'] ?? 0));
    if (!$c) { http_response_code(404); exit('404'); }
    $mp = main_parent((int)$c['id']);
}
?><!doctype html>
<html lang="<?= lang() ?>" dir="<?= dir_attr() ?>"><head><meta charset="utf-8"><title><?= e(child_name($c)) ?></title>
<link rel="stylesheet" href="<?= e($GLOBALS['cfg']['base_url'] ?? '') ?>/assets/app.css"></head>
<body class="cardpage">
<div class="idcard">
  <div class="idhead"><?= e(creche()['name']) ?> · Mahd</div>
  <div class="idbody">
    <div class="idinfo">
      <?php if (!$isStaff): ?><div class="badge big"><?= str_pad((string)$c['reg_no'], 3, '0', STR_PAD_LEFT) ?></div><?php else: ?><div class="tag"><?= e(t('staff_card')) ?></div><?php endif; ?>
      <h2><?= e(child_name($c)) ?></h2>
      <div><?= e($c['section']) ?></div>
      <div class="ltr"><?= e($mp['phone'] ?? '') ?></div>
    </div>
    <div id="qr" data-code="<?= e($c['code']) ?>"></div>
  </div>
  <div class="idfoot"><svg id="bc" class="ltr"></svg><div class="idvalid"><?= e(t('valid_until')) ?> <?= e(date('d/m/Y', strtotime((((int)date('n') >= 8) ? date('Y') + 1 : date('Y')) . '-08-31'))) ?></div></div>
  <div class="idcode ltr"><?= e($c['code']) ?></div>
</div>
<p class="noprint center"><button class="btn primary" data-print><?= e(t('print')) ?></button></p>
<script src="<?= e(asset_url('assets/ui.js')) ?>"></script>
<script src="<?= e($GLOBALS['cfg']['base_url'] ?? '') ?>/assets/qrcode.js"></script>
<script src="<?= e($GLOBALS['cfg']['base_url'] ?? '') ?>/assets/jsbarcode.code128.min.js"></script>
<script nonce="<?= csp_nonce() ?>">
try{JsBarcode('#bc',document.getElementById('qr').dataset.code,{format:'CODE128',height:28,width:1.3,displayValue:false,margin:0});}catch(e){}
var el=document.getElementById('qr'),q=qrcode(0,'M');q.addData(el.dataset.code);q.make();el.innerHTML=q.createSvgTag({cellSize:4,margin:0,scalable:true});
</script>
</body></html>
