<?php
$u = user(); $cat = perm_catalog(); $C = creche();
if (is_post() && post('act') === 'password') {
    $cur = (string)($_POST['current'] ?? ''); $n1 = (string)($_POST['new'] ?? ''); $n2 = (string)($_POST['new2'] ?? '');
    if (($w = lg_wait('account', (string)$u['id'])) > 0) flash(lg_wait_msg($w), 'err');
    elseif (!password_verify($cur, $u['password_hash'])) { lg_fail('account', (string)$u['id']); flash(rx('Mot de passe actuel incorrect.', 'كلمة المرور الحالية غير صحيحة.', 'Current password is incorrect.'), 'err'); }
    elseif (strlen($n1) < 8) flash(t('password') . ' (8+)', 'err');
    elseif ($n1 !== $n2) flash(rx('Les deux mots de passe sont différents.', 'كلمتا المرور غير متطابقتين.', 'The two passwords differ.'), 'err');
    else { q('UPDATE users SET password_hash=? WHERE id=?', [password_hash($n1, PASSWORD_DEFAULT), $u['id']]); pw_session_keep((int)$u['id']); lg_ok('account', (string)$u['id']); flash(rx('Enregistré. Vos autres sessions ouvertes ont été fermées.', 'تم الحفظ. أُغلقت جلساتك الأخرى المفتوحة.', 'Saved. Your other open sessions were closed.')); }
    redirect(url('account'));
}
$fn = $u['function_id'] ? (string)val('SELECT name FROM staff_functions WHERE id=? AND creche_id=?', [$u['function_id'], cid()]) : '';
$mine = perms_of($u);
?>
<h1>👤 <?= e(rx('Mon compte', 'حسابي', 'My account')) ?></h1>
<div class="card"><h3><?= e($u['name']) ?></h3>
  <p class="muted"><?= e($u['role'] === 'director' ? t('director') : ($fn ?: t('staff_role'))) ?> · <?= e($C['name'] ?? '') ?></p>
  <p><span class="muted"><?= e(rx('Code de la crèche', 'رمز الحضانة', 'Crèche code')) ?></span> <b class="ltr"><?= e($C['slug'] ?? '') ?></b> · <span class="muted"><?= e(rx('Identifiant', 'المعرّف', 'Login')) ?></span> <b class="ltr"><?= e($u['email']) ?></b></p>
  <p><?php foreach ($mine as $pk): ?><span class="tag"><?= $cat[$pk][1] ?> <?= e($cat[$pk][0]) ?></span> <?php endforeach; ?></p></div>
<h3><?= e(rx('Changer mon mot de passe', 'تغيير كلمة المرور', 'Change my password')) ?></h3>
<form method="post" class="card grid2"><?= csrf_field() ?><input type="hidden" name="act" value="password">
  <label class="span2"><?= e(rx('Mot de passe actuel', 'كلمة المرور الحالية', 'Current password')) ?><input type="password" name="current" autocomplete="current-password" required></label>
  <label><?= e(t('new_password')) ?><input type="password" name="new" minlength="8" autocomplete="new-password" required></label>
  <label><?= e(rx('Répéter le nouveau', 'أعد كتابتها', 'Repeat the new one')) ?><input type="password" name="new2" minlength="8" autocomplete="new-password" required></label>
  <div class="span2"><button class="btn primary"><?= e(t('save')) ?></button></div></form>
