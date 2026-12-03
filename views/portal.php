<?php
/* Portail parents (lecture seule). Page publique autonome : connexion par téléphone ou e-mail, puis suivi des enfants du parent. */
$err = ''; $nav = (string)($_GET['a'] ?? '');
if (is_post() && ($_POST['act'] ?? '') === 'logout') { unset($_SESSION['portal']); redirect(url('portal')); }
if (is_post() && ($_POST['act'] ?? '') === 'login') {
    $r = pt_login((string)($_POST['ident'] ?? ''), (string)($_POST['password'] ?? ''), (string)($_POST['creche_code'] ?? ''));
    if ($r === null) redirect(url('portal'));
    $err = $r;
}
$S = pt_session();
$GLOBALS['brand_creche'] = $brandC = $S ? row('SELECT * FROM creches WHERE id=?', [$S['cid']]) : brand_public();
$D = $S ? pt_data($S['cid'], $S['pid']) : null;
$M = fn($n) => "\u{2066}" . rp_money($n, $D['cur'] ?? 'DA') . "\u{2069}";
$L = fn($x) => "\u{2066}" . $x . "\u{2069}";
?><!doctype html>
<html lang="<?= lang() ?>" dir="<?= dir_attr() ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>Mahd — <?= e(t('pt_title')) ?></title><?= chrome_head() ?></head>
<body class="<?= $S ? '' : 'auth' ?>">
<?php if (!$S): ?>
<form method="post" class="card auth-card"><?= csrf_field() ?><input type="hidden" name="act" value="login">
  <?= brand_logo_img($brandC, '<img class="logo-login" src="' . e($GLOBALS['cfg']['base_url'] ?? '') . '/assets/logo-' . (lang() === 'ar' ? 'ar' : 'fr') . '.png" alt="Mahd">') ?>
  <h2><?= e($brandC ? $brandC['name'] . ' — ' : '') ?><?= e(t('pt_title')) ?></h2>
  <?php if ($err === 'bad'): ?><p class="alert err"><?= e(t('pt_bad')) ?></p><?php elseif ($err === 'suspended'): ?><p class="alert err"><?= e(t('pt_suspended')) ?></p><?php endif; ?>
  <label><?= e(rx('Code de la crèche', 'رمز الحضانة', 'Crèche code')) ?><input name="creche_code" class="ltr" value="<?= e($brandC['slug'] ?? '') ?>" autocapitalize="none" spellcheck="false"></label>
  <label><?= e(t('pt_ident')) ?><input name="ident" class="ltr" autocomplete="username" required autofocus></label>
  <label><?= e(t('password')) ?><input type="password" name="password" autocomplete="current-password" required></label>
  <button class="btn primary"><?= e(t('login')) ?></button>
  <p class="muted"><?= e(t('pt_help')) ?></p><?= brand_powered_html() ?>
</form>
<?php else: $cr = $D['creche']; ?>
<div class="topbar" style="display:flex;justify-content:space-between;align-items:center;gap:10px;padding:10px 14px;background:var(--card,#fff);border-bottom:1px solid #d7dfe9">
  <div><strong><?= e($cr['name']) ?></strong><div class="muted"><?= e($D['parent']['full_name']) ?> · <span class="ltr"><?= e($cr['phone'] ?? '') ?></span></div></div>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="logout"><button class="btn small"><?= e(t('logout')) ?></button></form></div>
<main style="max-width:760px;margin:0 auto;padding:12px">
<?php if (!$D['kids']): ?><p class="card muted"><?= e(t('pt_nokids')) ?></p><?php endif; ?>
<?php foreach ($D['kids'] as $K): $k = $K['child']; $td = $K['today'];
  if ($td && $td['check_in']) { $st = $td['check_out'] ? ['mid', t('pt_left') . ' ' . $L(substr($td['check_out'], 0, 5))] : ['ok', t('pt_here') . ' ' . $L(substr($td['check_in'], 0, 5))]; }
  elseif ($td && $td['status'] === 'sick') $st = ['bad', '🤒 ' . t('sick')];
  elseif ($td && $td['status'] === 'excused') $st = ['mid', '✓ ' . t('excused')];
  else $st = ['warn', t('pt_not_yet')]; ?>
<div class="card">
  <div class="row between wrap"><h2 style="margin:0"><?= e(child_name($k)) ?> <span class="muted"><?= e($k['section'] ?: '') ?></span></h2><span class="tag <?= $st[0] ?>"><?= e($st[1]) ?></span></div>
  <?php if ($K['photos']): ?><h3>📷 <?= e(rx('Photos', 'الصور', 'Photos')) ?></h3>
  <div class="photogrid small"><?php foreach ($K['photos'] as $ph): ?><a class="ph" href="<?= e(url('photo', ['id' => $ph['id']])) ?>" target="_blank" title="<?= e($ph['caption'] ?: $ph['taken_on']) ?>"><img loading="lazy" src="<?= e(url('photo', ['id' => $ph['id'], 's' => 't'])) ?>" alt=""></a><?php endforeach; ?></div>
  <p class="muted small"><?= e(rx('Touchez une photo pour l\'agrandir ; « Enregistrer l\'image » pour la télécharger.', 'المس الصورة لتكبيرها ثم احفظها لتنزيلها.', 'Tap a photo to enlarge it; save the image to download it.')) ?></p><?php endif; ?>
  <h3><?= e(t('pt_payments')) ?></h3>
  <table><?php foreach ($K['months'] as $m): $rest = $m['rest']; ?>
    <tr><td class="ltr" style="white-space:nowrap"><?= e($m['period']) ?></td><td style="white-space:nowrap"><?= e($M($m['due'])) ?></td>
      <td><span class="tag <?= $m['full'] ? 'ok' : ($m['paid'] > 0 ? 'mid' : 'bad') ?>"><?= e($m['full'] ? t('rc_full') : ($m['paid'] > 0 ? t('rc_partial') . ' — ' . t('rc_rest') . ' ' . $M($rest) : t('unpaid') . ' — ' . $M($rest))) ?></span></td></tr>
  <?php endforeach; if (!$K['months']) echo '<tr><td class="muted">—</td></tr>'; ?></table>
  <h3><?= e(t('pt_attendance')) ?></h3>
  <table><?php foreach ($K['att'] as $x): ?>
    <tr><td class="ltr"><?= e($x['day']) ?></td><td class="ltr"><?php
      if ($x['check_in']) echo e(substr($x['check_in'], 0, 5)) . ' → ' . ($x['check_out'] ? e(substr($x['check_out'], 0, 5)) : '…');
      elseif ($x['status'] === 'sick') echo '🤒 ' . e(t('sick')); elseif ($x['status'] === 'excused') echo '✓ ' . e(t('excused')); else echo '<span class="muted">' . e(t('absent')) . '</span>'; ?></td></tr>
  <?php endforeach; if (!$K['att']) echo '<tr><td class="muted">' . e(t('pt_none')) . '</td></tr>'; ?></table>
</div>
<?php endforeach; ?>
<div class="card"><h3><?= e(t('pt_receipts')) ?></h3><table>
<?php foreach ($D['pays'] as $p): ?>
  <tr><td class="ltr" style="white-space:nowrap"><?= e($p['paid_at']) ?></td><td><?= e($p['first_name']) ?></td><td style="white-space:nowrap"><strong><?= e($M($p['amount'])) ?></strong></td>
    <td><?php if ($p['token'] !== ''): ?><a class="btn small" target="_blank" rel="noopener" href="<?= e(rc_url($p['token'], lang())) ?>">🧾 <?= e(t('receipt')) ?></a><?php endif; ?></td></tr>
<?php endforeach; if (!$D['pays']) echo '<tr><td class="muted">' . e(t('pt_none')) . '</td></tr>'; ?></table></div>
<div class="card"><h3><?= e(t('pt_messages')) ?></h3>
<?php foreach ($D['msgs'] as $m): ?><div class="line"><span class="muted ltr"><?= e(substr((string)$m['at'], 0, 16)) ?></span> <span class="tag"><?= e(t('k_' . $m['kind'])) ?></span><br><?= nl2br(e($m['body'])) ?></div><hr>
<?php endforeach; if (!$D['msgs']) echo '<p class="muted">' . e(t('pt_none')) . '</p>'; ?></div>
</main>
<?php endif; ?>
<?php if ($S): ?><p class="muted center small" style="margin:14px"><?= e(cr_powered()) ?></p><?php endif; ?><?= chrome_foot(false) ?></body></html>
