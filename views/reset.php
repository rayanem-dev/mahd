<?php
/* Choix d'un nouveau mot de passe via le lien reçu (jeton à usage unique, 2 h). Page publique autonome. */
$tok = (string)($_GET['t'] ?? '');
$u = pw_user_for_token($tok);
$err = ''; $done = false;
if (is_post() && $u) {
    $err = pw_reset($tok, (string)($_POST['password'] ?? ''), (string)($_POST['password2'] ?? '')) ?? '';
    if ($err === '') { $done = true; $u = null; }
}
?><!doctype html>
<html lang="<?= lang() ?>" dir="<?= dir_attr() ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Mahd — <?= e(t('pw_new')) ?></title><?= chrome_head() ?></head>
<body class="auth"><form method="post" class="card auth-card">
<span id="install" class="auth-install"></span>
<img class="logo-login" src="<?= e($GLOBALS['cfg']['base_url'] ?? '') ?>/assets/logo-<?= lang() === 'ar' ? 'ar' : 'fr' ?>.png" alt="Mahd">
<h2><?= e(t('pw_new')) ?></h2>
<?php if ($done): ?>
  <p class="alert ok"><?= e(t('pw_done')) ?></p>
  <a class="btn primary" href="<?= e(url('login')) ?>"><?= e(t('login')) ?></a>
<?php elseif (!$u): ?>
  <p class="alert err"><?= e(t('pw_bad_link')) ?></p>
  <a class="btn primary" href="<?= e(url('forgot')) ?>"><?= e(t('pw_send_link')) ?></a>
<?php else: ?>
  <p class="muted"><?= e($u['name']) ?> · <span class="ltr"><?= e($u['email']) ?></span></p>
  <?php if ($err !== ''): ?><p class="alert err"><?= e(t('pw_err_' . $err)) ?></p><?php endif; ?>
  <?= csrf_field() ?>
  <label><?= e(t('pw_new')) ?><input type="password" name="password" minlength="8" autocomplete="new-password" required autofocus></label>
  <label><?= e(t('pw_repeat')) ?><input type="password" name="password2" minlength="8" autocomplete="new-password" required></label>
  <button class="btn primary"><?= e(t('save')) ?></button>
<?php endif; ?>
</form><?= chrome_foot() ?></body></html>
