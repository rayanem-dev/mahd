<?php
require_director();
$id = (int)($_GET['id'] ?? 0);
if (is_post() && val("SELECT 1 FROM users WHERE email='demo' AND id=?", [$id ?: (int)post('id')])) { flash(t('forbidden'), 'err'); redirect(url('users')); }
/* Un directeur gère les comptes de sa crèche ; le super admin ceux de la crèche courante. */
if (is_post()) {
    $act = post('act');
    if ($act === 'save') {
        $role = in_array(post('role'), ['director', 'staff'], true) ? post('role') : 'staff';
        $pw = (string)($_POST['password'] ?? '');
        if ($id && ($u = row("SELECT * FROM users WHERE id=? AND creche_id=? AND role<>'super'", [$id, cid()]))) {
            q('UPDATE users SET name=?, email=?, role=? WHERE id=? AND creche_id=?', [post('name'), post('email'), $role, $id, cid()]);
            if ($pw !== '') {
                if (strlen($pw) < 8) { flash(t('password') . ' (8+)', 'err'); redirect(url('users')); }
                q('UPDATE users SET password_hash=? WHERE id=? AND creche_id=?', [password_hash($pw, PASSWORD_DEFAULT), $id, cid()]);
            }
        } else {
            if (strlen($pw) < 8 || post('email') === '' || val('SELECT id FROM users WHERE email=?', [post('email')])) { flash(t('email') . ' / ' . t('password') . ' ?', 'err'); redirect(url('users')); }
            q('INSERT INTO users (creche_id,name,email,password_hash,role) VALUES (?,?,?,?,?)', [cid(), post('name'), post('email'), password_hash($pw, PASSWORD_DEFAULT), $role]);
        }
        flash(t('saved'));
        redirect(url('users'));
    }
    if ($act === 'delete') {
        q("DELETE FROM users WHERE id=? AND creche_id=? AND role<>'super' AND id<>?", [$id ?: (int)post('id'), cid(), user()['id']]);
        flash(t('deleted'));
        redirect(url('users'));
    }
}
$list = rows('SELECT * FROM users WHERE creche_id=? ORDER BY name', [cid()]);
$edit = $id ? row('SELECT * FROM users WHERE id=? AND creche_id=?', [$id, cid()]) : null;
?>
<h1><?= e(t('users')) ?></h1>
<div class="card"><table>
<?php foreach ($list as $u): ?><tr><td><?= e($u['name']) ?></td><td class="ltr"><?= e($u['email']) ?></td><td><?= e($u['role'] === 'director' ? t('director') : t('staff_role')) ?></td>
<td class="row"><a class="btn small" href="<?= e(url('users', ['id' => $u['id']])) ?>"><?= e(t('edit')) ?></a>
<?php if ($u['id'] != user()['id']): ?><form method="post" onsubmit="return confirm('<?= e(t('confirm_delete')) ?>')"><?= csrf_field() ?><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><button class="btn small danger">✕</button></form><?php endif; ?></td></tr>
<?php endforeach; ?></table></div>
<h3><?= e($edit ? t('edit') : t('add')) ?></h3>
<form method="post" class="card grid2"><?= csrf_field() ?><input type="hidden" name="act" value="save">
  <label><?= e(t('name')) ?><input name="name" value="<?= e($edit['name'] ?? '') ?>" required></label>
  <label><?= e(t('email')) ?><input type="email" name="email" value="<?= e($edit['email'] ?? '') ?>" required></label>
  <label><?= e(t('role')) ?><select name="role"><option value="staff"><?= e(t('staff_role')) ?></option><option value="director" <?= ($edit['role'] ?? '') === 'director' ? 'selected' : '' ?>><?= e(t('director')) ?></option></select></label>
  <label><?= e($edit ? t('new_password') : t('password')) ?><input type="password" name="password" minlength="8" <?= $edit ? '' : 'required' ?>></label>
  <div class="span2"><button class="btn primary"><?= e(t('save')) ?></button></div>
</form>
