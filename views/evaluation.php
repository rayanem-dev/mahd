<?php
/* multisite : demande publique d'évaluation (accès complet gratuit pour une durée définie). Page autonome, sans connexion. */
$err = '';
if (is_post()) {
    $err = ms_prospect_add($_POST);
    if ($err === '') redirect(url('evaluation', ['ok' => 1]));
}
$ok = !empty($_GET['ok']);
$old = static fn(string $k): string => $err !== '' ? e((string)($_POST[$k] ?? '')) : '';
?><!doctype html>
<html lang="<?= lang() ?>" dir="<?= dir_attr() ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Mahd — <?= e(t('ms_eval_title')) ?></title><?= chrome_head() ?></head>
<body class="auth"><form method="post" class="card auth-card">
<span id="install" class="auth-install"></span>
<img class="logo-login" src="<?= e($GLOBALS['cfg']['base_url'] ?? '') ?>/assets/logo-<?= lang() === 'ar' ? 'ar' : 'fr' ?>.png" alt="Mahd">
<h2><?= e(t('ms_eval_title')) ?></h2>
<?php if ($ok): ?>
  <p class="alert ok"><?= e(t('ms_eval_thanks')) ?></p>
  <a class="btn" href="<?= e(url('login')) ?>"><?= e(t('back')) ?></a>
<?php else: ?>
  <p class="muted"><?= e(str_replace('{n}', ms_cfg('essai_jours'), t('ms_eval_intro'))) ?></p>
  <?php if ($err !== ''): ?><p class="alert err"><?= e(t('ms_eval_err_' . $err)) ?></p><?php endif; ?>
  <?= csrf_field() ?>
  <label><?= e(t('ms_eval_creche')) ?><input name="creche_name" value="<?= $old('creche_name') ?>" maxlength="150" required></label>
  <label><?= e(t('ms_eval_contact')) ?><input name="contact_name" value="<?= $old('contact_name') ?>" maxlength="120" required></label>
  <label><?= e(t('email')) ?><input type="email" name="email" value="<?= $old('email') ?>" maxlength="150" required></label>
  <label><?= e(t('phone')) ?><input name="phone" class="ltr" value="<?= $old('phone') ?>" maxlength="30" required></label>
  <label><?= e(t('ms_eval_city')) ?><input name="city" value="<?= $old('city') ?>" maxlength="80"></label>
  <label><?= e(t('ms_eval_message')) ?><textarea name="message" rows="2" maxlength="500"><?= $old('message') ?></textarea></label>
  <div style="position:absolute;left:-9999px" aria-hidden="true"><label>Website<input name="website" tabindex="-1" autocomplete="off"></label></div>
  <button class="btn primary"><?= e(t('ms_eval_send')) ?></button>
  <a class="btn" href="<?= e(url('login')) ?>"><?= e(t('back')) ?></a>
<?php endif; ?>
<p class="muted center small"><a href="<?= e(url('confidentialite')) ?>"><?= e(t('privacy')) ?></a> · <a href="<?= e(url('conditions')) ?>"><?= e(t('terms')) ?></a></p>
</form><?= chrome_foot() ?></body></html>
