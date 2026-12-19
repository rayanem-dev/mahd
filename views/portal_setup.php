<?php
/* Choix du mot de passe du portail parents via le lien d'invitation (usage unique, 7 jours). Page publique autonome. */
$tok = (string)($_GET['t'] ?? '');
$a = pt_for_invite($tok);
$err = ''; $done = false;
if (is_post() && $a) {
    $err = pt_set_password($tok, (string)($_POST['password'] ?? ''), (string)($_POST['password2'] ?? '')) ?? '';
    if ($err === '') { $done = true; $a = null; }
}
$GLOBALS['brand_creche'] = $brandC = $a ? row('SELECT * FROM creches WHERE id=?', [$a['creche_id']]) : brand_public();
?><!doctype html>
<html lang="<?= lang() ?>" dir="<?= dir_attr() ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>Mahd — <?= e(t('pt_title')) ?></title><?= chrome_head() ?></head>
<body class="auth"><form method="post" class="card auth-card">
<span id="install" class="auth-install"></span>
<?= brand_logo_img($brandC, '<img class="logo-login" src="' . e($GLOBALS['cfg']['base_url'] ?? '') . '/assets/logo-' . (lang() === 'ar' ? 'ar' : 'fr') . '.png" alt="Mahd">') ?>
<h2><?= e(t('pt_title')) ?></h2>
<?php if ($done): ?>
  <p class="alert ok"><?= e(t('pt_setup_done')) ?></p><a class="btn primary" href="<?= e(url('portal', $brandC ? ['c' => $brandC['slug']] : [])) ?>"><?= e(t('login')) ?></a>
<?php elseif (!$a): ?>
  <p class="alert err"><?= e(t('pt_bad_link')) ?></p>
<?php else: ?>
  <p class="muted"><?= e($a['full_name']) ?></p>
  <?php if ($err !== ''): ?><p class="alert err"><?= e(t('pw_err_' . $err)) ?></p><?php endif; ?>
  <?= csrf_field() ?>
  <label><?= e(t('pw_new')) ?><input type="password" name="password" minlength="8" autocomplete="new-password" required autofocus></label>
  <label><?= e(t('pw_repeat')) ?><input type="password" name="password2" minlength="8" autocomplete="new-password" required></label>
  <button class="btn primary"><?= e(t('save')) ?></button>
<?php endif; ?>
<?= brand_powered_html() ?></form><?= chrome_foot() ?></body></html>
