<?php
if (is_post()) {
    $u = row('SELECT * FROM users WHERE email=? AND active=1', [post('email')]);
    if ($u && password_verify($_POST['password'] ?? '', $u['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$u['id'];
        redirect(url('dashboard'));
    }
    flash(t('bad_login'), 'err');
}
?><!doctype html>
<html lang="<?= lang() ?>" dir="<?= dir_attr() ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Mahd — <?= e(t('login')) ?></title><link rel="icon" href="<?= e($GLOBALS['cfg']['base_url'] ?? '') ?>/assets/favicon.png"><link rel="stylesheet" href="<?= e($GLOBALS['cfg']['base_url'] ?? '') ?>/assets/app.css"></head>
<body class="auth"><form method="post" class="card auth-card">
<img class="logo-login" src="<?= e($GLOBALS['cfg']['base_url'] ?? '') ?>/assets/logo-<?= lang() ?>.png" alt="Mahd">
<?php foreach (flash() as [$type, $msg]): ?><p class="alert <?= e($type) ?>"><?= e($msg) ?></p><?php endforeach; ?>
<?= csrf_field() ?>
<label><?= e(t('email')) ?><input type="email" name="email" required autofocus></label>
<label><?= e(t('password')) ?><input type="password" name="password" required></label>
<button class="btn primary"><?= e(t('login')) ?></button>
<p class="muted center"><a href="?p=login&lang=<?= lang() === 'ar' ? 'fr' : 'ar' ?>"><?= lang() === 'ar' ? 'Français' : 'العربية' ?></a></p>
</form></body></html>
