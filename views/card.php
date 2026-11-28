<?php
$c = get_child((int)($_GET['id'] ?? 0));
if (!$c) { http_response_code(404); exit('404'); }
$mp = main_parent((int)$c['id']);
?><!doctype html>
<html lang="<?= lang() ?>" dir="<?= dir_attr() ?>"><head><meta charset="utf-8"><title><?= e(child_name($c)) ?></title>
<link rel="stylesheet" href="<?= e($GLOBALS['cfg']['base_url'] ?? '') ?>/assets/app.css"></head>
<body class="cardpage">
<div class="idcard">
  <div class="idhead"><?= e(creche()['name']) ?> · Mahd</div>
  <div class="idbody">
    <div class="idinfo">
      <div class="badge big"><?= str_pad((string)$c['reg_no'], 3, '0', STR_PAD_LEFT) ?></div>
      <h2><?= e(child_name($c)) ?></h2>
      <div><?= e($c['section']) ?></div>
      <div class="ltr"><?= e($mp['phone'] ?? '') ?></div>
    </div>
    <div id="qr" data-code="<?= e($c['code']) ?>"></div>
  </div>
  <div class="idcode ltr"><?= e($c['code']) ?></div>
</div>
<p class="noprint center"><button class="btn primary" onclick="window.print()"><?= e(t('print')) ?></button></p>
<script src="<?= e($GLOBALS['cfg']['base_url'] ?? '') ?>/assets/qrcode.js"></script>
<script>
var el=document.getElementById('qr'),q=qrcode(0,'M');q.addData(el.dataset.code);q.make();el.innerHTML=q.createSvgTag({cellSize:4,margin:0,scalable:true});
</script>
</body></html>
