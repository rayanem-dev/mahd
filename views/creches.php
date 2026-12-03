<?php
if (!is_super()) { http_response_code(403); exit(t('forbidden')); }

if (is_post()) {
    $act = post('act');
    if ($act === 'select') {
        if (val('SELECT id FROM creches WHERE id=?', [(int)post('id')])) $_SESSION['creche_id'] = (int)post('id');
        redirect(url('dashboard'));
    }
    if ($act === 'create' && post('name') !== '') {
        q('INSERT INTO creches (name, phone) VALUES (?,?)', [post('name'), post('phone') ?: null]);
        $newId = (int)db()->lastInsertId(); cr_assign_slug($newId, post('name'));
        if (post('admin_email') !== '' && strlen($_POST['admin_pass'] ?? '') >= 8) {
            if (val('SELECT id FROM users WHERE email=?', [post('admin_email')])) { flash('E-mail ✗', 'err'); redirect(url('creches')); }
            q("INSERT INTO users (creche_id,name,email,password_hash,role) VALUES (?,?,?,?, 'director')",
                [$newId, post('admin_name', post('name')), post('admin_email'), password_hash($_POST['admin_pass'], PASSWORD_DEFAULT)]);
        }
        ms_site_create($newId, 'essai');
        $_SESSION['creche_id'] = $newId;
        set_setting('sections', 'Bébés, Petits, Moyens, Grands');
        flash(t('saved'));
        redirect(url('dashboard'));
    }
    if ($act === 'slug') {
        $s = strtolower(post('slug')); $cid2 = (int)post('id');
        if (!cr_slug_ok($s) || val('SELECT id FROM creches WHERE slug=? AND id<>?', [$s, $cid2])) flash(rx('Code invalide ou déjà pris (3-30 lettres minuscules, chiffres, tirets).', 'رمز غير صالح أو مستعمل.', 'Invalid or taken code.'), 'err');
        else { q('UPDATE creches SET slug=? WHERE id=?', [$s, $cid2]); flash(t('saved')); }
        redirect(url('creches'));
    }
    if ($act === 'toggle') {
        $cc = row('SELECT id,active FROM creches WHERE id=?', [(int)post('id')]);
        if ($cc) ms_suspend((int)$cc['id'], (bool)$cc['active']);
        redirect(url('creches'));
    }
}
$list = rows('SELECT c.*, (SELECT COUNT(*) FROM children k WHERE k.creche_id=c.id AND k.status="active") kids FROM creches c ORDER BY c.id');
?>
<h1><?= e(t('creches')) ?></h1>
<div class="card"><table>
<?php foreach ($list as $c): ?>
<tr class="<?= $c['active'] ? '' : 'dim' ?>"><td><strong><?= e($c['name']) ?></strong> <?= cid() == $c['id'] ? '✓' : '' ?></td><td><?= (int)$c['kids'] ?> <?= e(t('children')) ?></td><td><form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="act" value="slug"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><input name="slug" class="ltr" value="<?= e($c['slug'] ?? '') ?>" size="14" title="<?= e(rx('Code de connexion', 'رمز الدخول', 'Login code')) ?>"><button class="btn small">✓</button></form></td>
<td class="row"><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="select"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="btn small primary"><?= e(t('switch_creche')) ?></button></form>
<form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="toggle"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="btn small"><?= $c['active'] ? '⏸' : '▶' ?></button></form></td></tr>
<?php endforeach; ?></table></div>

<h3><?= e(t('new_creche')) ?></h3>
<form method="post" class="card grid2"><?= csrf_field() ?><input type="hidden" name="act" value="create">
  <label><?= e(t('creche_name')) ?><input name="name" required></label>
  <label><?= e(t('phone')) ?><input name="phone" class="ltr"></label>
  <h4 class="span2"><?= e(t('creche_admin')) ?></h4>
  <label><?= e(t('name')) ?><input name="admin_name"></label>
  <label><?= e(t('email')) ?><input type="email" name="admin_email"></label>
  <label><?= e(t('password')) ?> (8+)<input type="password" name="admin_pass" minlength="8"></label>
  <div class="span2"><button class="btn primary"><?= e(t('add')) ?></button></div>
</form>
