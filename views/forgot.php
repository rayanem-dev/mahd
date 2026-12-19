<?php
/* Mot de passe oublié : page publique autonome. Même réponse que le compte existe ou non. */
$sent = false;
if (is_post()) { pw_request(post('email')); $sent = true; }
?><!doctype html>
<html lang="<?= lang() ?>" dir="<?= dir_attr() ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Mahd — <?= e(t('pw_forgot')) ?></title><?= chrome_head() ?></head>
<body class="auth"><form method="post" class="card auth-card">
<span id="install" class="auth-install"></span>
<img class="logo-login" src="<?= e($GLOBALS['cfg']['base_url'] ?? '') ?>/assets/logo-<?= lang() === 'ar' ? 'ar' : 'fr' ?>.png" alt="Mahd">
<h2><?= e(t('pw_forgot')) ?></h2>
<?php if ($sent): ?>
  <p class="alert ok"><?= e(t('pw_sent')) ?></p>
  <p class="muted small"><?= e(str_replace('{email}', ms_cfg('contact_email') ?: '—', t('pw_sent_help'))) ?></p>
<?php else: ?>
  <p class="muted"><?= e(t('pw_forgot_intro')) ?></p>
  <?= csrf_field() ?>
  <label><?= e(t('email')) ?><input type="email" name="email" maxlength="150" autocomplete="username" required autofocus></label>
  <button class="btn primary"><?= e(t('pw_send_link')) ?></button>
<?php endif; ?>
<a class="btn" href="<?= e(url('login')) ?>"><?= e(t('back')) ?></a>
</form><?= chrome_foot() ?></body></html>
