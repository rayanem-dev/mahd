<?php
if (is_post() && post('demo') !== '') { demo_login(); redirect(url('dashboard')); }
if (is_post() && demo_enabled() && post('email') === 'demo' && ($_POST['password'] ?? '') === 'demo') { demo_login(); redirect(url('dashboard')); }
if (is_post()) {
    $u = row('SELECT * FROM users WHERE email=? AND active=1', [post('email')]);
    if ($u && password_verify($_POST['password'] ?? '', $u['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$u['id'];
        if ($u['creche_id']) act_log('login', 'user', (int)$u['id'], $u['name'], '', (int)$u['creche_id'], $u);
        redirect(url('dashboard'));
    }
    flash(t('bad_login'), 'err');
}
?><!doctype html>
<html lang="<?= lang() ?>" dir="<?= dir_attr() ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Mahd — <?= e(t('login')) ?></title><?= chrome_head() ?></head>
<body class="auth"><form method="post" class="card auth-card">
<img class="logo-login" src="<?= e($GLOBALS['cfg']['base_url'] ?? '') ?>/assets/logo-<?= lang() === 'ar' ? 'ar' : 'fr' ?>.png" alt="Mahd">
<?php foreach (flash() as [$type, $msg]): ?><p class="alert <?= e($type) ?>"><?= e($msg) ?></p><?php endforeach; ?>
<?= csrf_field() ?>
<label><?= e(t('login_id')) ?><input name="email" autocomplete="username" required autofocus></label>
<label><?= e(t('password')) ?><input type="password" name="password" required></label>
<button class="btn primary"><?= e(t('login')) ?></button>
<?php if (demo_enabled()): ?><button class="btn" name="demo" value="1" formnovalidate>▶ <?= e(t('try_demo')) ?></button><p class="muted center small"><?= e(t('demo_hint')) ?></p><?php endif; ?>
<p class="center small"><a href="<?= e(url('forgot')) ?>"><?= e(t('pw_forgot')) ?></a></p>
<p class="center small"><a href="<?= e(url('evaluation')) ?>"><?= e(t('ms_request_eval')) ?></a></p>
<p class="muted center small"><a href="<?= e(url('confidentialite')) ?>"><?= e(t('privacy')) ?></a> · <a href="<?= e(url('conditions')) ?>"><?= e(t('terms')) ?></a></p>
<span id="install"></span>
</form><?= chrome_foot() ?></body></html>
