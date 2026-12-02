<?php
/* multisite : page affichée quand la licence est expirée au-delà de la période de lecture seule (accès suspendu). Autonome. */
?><!doctype html>
<html lang="<?= lang() ?>" dir="<?= dir_attr() ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Mahd — <?= e(t('ms_blocked_title')) ?></title><?= chrome_head() ?></head>
<body class="auth"><div class="card auth-card">
<img class="logo-login" src="<?= e($GLOBALS['cfg']['base_url'] ?? '') ?>/assets/logo-<?= lang() === 'ar' ? 'ar' : 'fr' ?>.png" alt="Mahd">
<h2><?= e(t('ms_blocked_title')) ?></h2>
<p><?= e(str_replace('{email}', ms_cfg('contact_email'), t('ms_blocked_text'))) ?></p>
<a class="btn" href="<?= e(url('logout')) ?>"><?= e(t('logout')) ?></a>
</div><?= chrome_foot(false) ?></body></html>
