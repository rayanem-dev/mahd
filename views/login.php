<?php
if (is_post() && post('demo') !== '') { $as = in_array(post('demo'), ['staff', 'parent'], true) ? post('demo') : 'director'; demo_login($as); redirect(url($as === 'parent' ? 'portal' : 'dashboard')); }
if (is_post() && demo_enabled() && post('email') === 'demo' && ($_POST['password'] ?? '') === 'demo') { demo_login(); redirect(url('dashboard')); }
if (is_post()) {
    $wait = lg_wait('staff', post('email'));
    if ($wait > 0) { flash(lg_wait_msg($wait), 'err'); http_response_code(429); goto render; }
    $u = row('SELECT * FROM users WHERE email=? AND active=1', [post('email')]);
    $code = strtolower(post('creche_code')); $bc = $code !== '' ? cr_by_slug($code) : null;
    // le code désigne l'espace : l'utilisateur doit en être membre (le super-administrateur entre partout) ; sans code = ancienne connexion, tolérée sauf si login_code_required
    $spaceOk = $code === '' ? empty($GLOBALS['cfg']['login_code_required']) : ($bc && $u && ((int)$u['creche_id'] === (int)$bc['id'] || $u['role'] === 'super'));
    if ($u && $spaceOk && password_verify($_POST['password'] ?? '', $u['password_hash'])) {
        brand_remember($bc ?: ($u['creche_id'] ? row('SELECT * FROM creches WHERE id=?', [$u['creche_id']]) : null));
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$u['id'];
        if ($u['creche_id']) act_log('login', 'user', (int)$u['id'], $u['name'], '', (int)$u['creche_id'], $u);
        lg_ok('staff', post('email'));
        redirect(url('dashboard'));
    }
    lg_fail('staff', post('email'));
    flash(t('bad_login'), 'err');
}
render:
$GLOBALS['brand_creche'] = $brandC = $bc ?? brand_public(); $codeVal = $brandC['slug'] ?? '';
?><!doctype html>
<html lang="<?= lang() ?>" dir="<?= dir_attr() ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Mahd — <?= e(t('login')) ?></title><?= chrome_head() ?></head>
<body class="auth"><form method="post" class="card auth-card">
<span id="install" class="auth-install"></span>
<?= brand_logo_img($brandC, '<img class="logo-login" src="' . e($GLOBALS['cfg']['base_url'] ?? '') . '/assets/logo-' . (lang() === 'ar' ? 'ar' : 'fr') . '.png" alt="Mahd">') ?>
<?php if ($brandC): ?><h2 style="margin:6px 0;text-align:center"><?= e($brandC['name']) ?></h2><?php endif; ?>
<?php foreach (flash() as [$type, $msg]): ?><p class="alert <?= e($type) ?>"><?= e($msg) ?></p><?php endforeach; ?>
<?= csrf_field() ?>
<label><?= e(rx('Code de la crèche', 'رمز الحضانة', 'Crèche code')) ?><input name="creche_code" class="ltr" value="<?= e($codeVal) ?>" autocomplete="organization" autocapitalize="none" spellcheck="false"<?= $codeVal === '' ? ' autofocus' : '' ?> placeholder="<?= e(rx('ex. nour', 'مثال: nour', 'e.g. nour')) ?>"<?= !empty($GLOBALS['cfg']['login_code_required']) ? ' required' : '' ?>></label>
<label><?= e(t('login_id')) ?><input name="email" autocomplete="username" required<?= $codeVal !== '' ? ' autofocus' : '' ?>></label>
<label><?= e(t('password')) ?><input type="password" name="password" required></label>
<button class="btn primary"><?= e(t('login')) ?></button>
<div class="auth-links"><a href="<?= e(url('forgot')) ?>"><?= e(t('pw_forgot')) ?></a><span class="muted"><a href="<?= e(url('confidentialite')) ?>"><?= e(t('privacy')) ?></a> · <a href="<?= e(url('conditions')) ?>"><?= e(t('terms')) ?></a></span></div>
<p class="muted center" style="margin:10px 0 0;font-size:.85em"><a href="https://jawladev.com/#mahd/essai" rel="noopener"><?= e(rx('Pas encore client ? Essayer gratuitement', 'لستم زبائن بعد؟ جرّبوا مجانا', 'Not a customer yet? Try it free')) ?></a></p>
<?= brand_powered_html() ?>
</form><?= chrome_foot() ?></body></html>
