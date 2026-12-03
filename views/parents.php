<?php
$a = $_GET['a'] ?? 'list';
$id = (int)($_GET['id'] ?? 0);
$fromChild = (int)($_GET['child'] ?? 0);

if (is_post()) {
    if (post('act') === 'save') {
        $f = [post('full_name'), post('phone') ?: null, post('address') ?: null, post('job') ?: null];
        if ($f[0] === '') { flash(t('full_name') . ' ?', 'err'); redirect(url('parents', ['a' => 'form', 'id' => $id])); }
        if ($id && val('SELECT id FROM parents WHERE id=? AND creche_id=?', [$id, cid()])) {
            q('UPDATE parents SET full_name=?,phone=?,address=?,job=? WHERE id=? AND creche_id=?', [...$f, $id, cid()]);
        } else {
            q('INSERT INTO parents (full_name,phone,address,job,creche_id) VALUES (?,?,?,?,?)', [...$f, cid()]);
            $id = (int)db()->lastInsertId();
            if ($fromChild && get_child($fromChild)) {
                q('INSERT IGNORE INTO child_parent (child_id,parent_id,relation) SELECT c.id,p.id,? FROM children c JOIN parents p ON p.creche_id=c.creche_id WHERE c.id=? AND p.id=? AND c.creche_id=?', [post('relation', 'parent'), $fromChild, $id, cid()]);
            }
        }
        if (filter_var(post('email'), FILTER_VALIDATE_EMAIL) || post('email') === '') {   // colonne ajoutée par la migration 006 : tolérant avant migration
            try {
                q('UPDATE parents SET email=? WHERE id=? AND creche_id=?', [post('email') ?: null, $id, cid()]);
                q('UPDATE portal_accounts SET phone_key=?, email_key=? WHERE parent_id=? AND creche_id=?', [pt_phone_key($f[1]) ?: null, strtolower(trim(post('email'))) ?: null, $id, cid()]);   // garde la connexion alignée
            } catch (Throwable $e) {}
        }
        flash(t('saved'));
        redirect($fromChild ? url('children', ['a' => 'file', 'id' => $fromChild]) : url('parents'));
    }
    if (in_array(post('act'), ['portal_invite', 'portal_off', 'portal_on'], true) && is_director() && $id && val('SELECT id FROM parents WHERE id=? AND creche_id=?', [$id, cid()])) {
        if (post('act') === 'portal_invite') {
            $pp = row('SELECT phone, email FROM parents WHERE id=? AND creche_id=?', [$id, cid()]);
            if (pt_phone_key($pp['phone']) === '' && trim((string)($pp['email'] ?? '')) === '') flash(t('pt_need_contact'), 'err');
            else { $raw = pt_invite($id); if ($raw !== null) $_SESSION['pt_link'] = [$id, pt_link($raw)]; flash(t('saved')); }
        } else { pt_set_active($id, post('act') === 'portal_on'); flash(t('saved')); }
        redirect(url('parents', ['a' => 'form', 'id' => $id]));
    }
    if (post('act') === 'delete' && is_director()) {
        q('DELETE FROM parents WHERE id=? AND creche_id=?', [$id, cid()]);
        flash(t('deleted'));
        redirect(url('parents'));
    }
}

if ($a === 'form') {
    $p = $id ? row('SELECT * FROM parents WHERE id=? AND creche_id=?', [$id, cid()]) : null;
    if ($id && !$p) { http_response_code(404); exit('404'); }
    $p ??= ['full_name' => '', 'phone' => '', 'address' => '', 'job' => ''];
    ?>
    <h1><?= e($id ? t('edit') : t('add')) ?> — <?= e(t('parents')) ?></h1>
    <form method="post" class="card grid2"><?= csrf_field() ?><input type="hidden" name="act" value="save">
      <label><?= e(t('full_name')) ?><input name="full_name" value="<?= e($p['full_name']) ?>" required></label>
      <label><?= e(t('phone')) ?><input name="phone" class="ltr" value="<?= e($p['phone']) ?>"></label>
      <label><?= e(t('address')) ?><input name="address" value="<?= e($p['address']) ?>"></label>
      <label><?= e(t('job')) ?><input name="job" value="<?= e($p['job']) ?>"></label>
      <label><?= e(t('email')) ?><input type="email" name="email" class="ltr" value="<?= e($p['email'] ?? '') ?>"></label>
      <?php if ($fromChild && !$id): ?><label><?= e(t('relation')) ?><select name="relation"><option><?= e(t('father')) ?></option><option><?= e(t('mother')) ?></option><option><?= e(t('other')) ?></option></select></label><?php endif; ?>
      <div class="span2 row"><button class="btn primary"><?= e(t('save')) ?></button><a class="btn" href="<?= e(url('parents')) ?>"><?= e(t('cancel')) ?></a>
      <?php if ($id && is_director()): ?><button class="btn danger" name="act" value="delete" formnovalidate onclick="return confirm('<?= e(t('confirm_delete')) ?>')"><?= e(t('delete')) ?></button><?php endif; ?></div>
    </form>
    <?php if ($id && is_director()): $ps = pt_state($id); $lk = ($_SESSION['pt_link'][0] ?? 0) === $id ? $_SESSION['pt_link'][1] : null; unset($_SESSION['pt_link']); ?>
    <div class="card"><h3>👪 <?= e(t('pt_access')) ?></h3>
      <p><span class="tag <?= $ps['state'] === 'active' ? 'ok' : ($ps['state'] === 'invited' ? 'mid' : 'bad') ?>"><?= e(t('pt_st_' . $ps['state'])) ?><?= !empty($ps['until']) ? ' ' . e(substr($ps['until'], 0, 16)) : '' ?><?= !empty($ps['last']) ? ' ' . e(substr($ps['last'], 0, 16)) : '' ?></span></p>
      <?php if ($lk): ?><p><?= e(t('pt_link_ready')) ?></p><input readonly class="ltr" value="<?= e($lk) ?>" onclick="this.select()" style="width:100%">
        <p class="row wrap"><button type="button" class="btn small" onclick="navigator.clipboard.writeText(<?= e(json_encode($lk)) ?>).then(function(){alert(<?= e(json_encode(t('rc_copied'))) ?>)})"><?= e(t('rc_copy')) ?></button>
        <?php if (phone_digits($p['phone'] ?? '') !== ''): ?><a class="btn small" target="_blank" rel="noopener" href="<?= e(wa_link($p['phone'], render_tpl(t('pt_msg'), ['name' => $p['full_name'], 'creche' => creche()['name'], 'url' => $lk]))) ?>"><?= e(t('pt_send_wa')) ?></a><?php endif; ?></p><?php endif; ?>
      <form method="post" class="row wrap"><?= csrf_field() ?>
        <button class="btn small primary" name="act" value="portal_invite"><?= e($ps['state'] === 'none' ? t('pt_invite') : t('pt_invite_new')) ?></button>
        <?php if ($ps['state'] !== 'none'): ?><button class="btn small" name="act" value="<?= $ps['state'] === 'off' ? 'portal_on' : 'portal_off' ?>"><?= e($ps['state'] === 'off' ? t('pt_on') : t('pt_off')) ?></button><?php endif; ?></form>
    </div>
    <?php endif; ?>
    <?php
    return;
}

$s = trim((string)($_GET['s'] ?? ''));
$sql = 'SELECT p.*, GROUP_CONCAT(CONCAT(c.first_name," ",c.last_name) SEPARATOR "، ") kids FROM parents p
        LEFT JOIN child_parent cp ON cp.parent_id=p.id LEFT JOIN children c ON c.id=cp.child_id WHERE p.creche_id=?';
$params = [cid()];
if ($s !== '') { $sql .= ' AND (p.full_name LIKE ? OR p.phone LIKE ?)'; array_push($params, "%$s%", "%$s%"); }
$list = rows($sql . ' GROUP BY p.id ORDER BY p.full_name', $params);
?>
<div class="row between"><h1><?= e(t('parents')) ?> <span class="muted">(<?= count($list) ?>)</span></h1><a class="btn primary" href="<?= e(url('parents', ['a' => 'form'])) ?>">+ <?= e(t('add')) ?></a></div>
<form class="row" method="get"><input type="hidden" name="p" value="parents"><input name="s" value="<?= e($s) ?>" placeholder="<?= e(t('search')) ?>" data-live=".card table tr" data-none="<?= e(t('live_none')) ?>" autocomplete="off"><button class="btn"><?= e(t('search')) ?></button></form>
<div class="card"><table>
<tr><th><?= e(t('full_name')) ?></th><th><?= e(t('phone')) ?></th><th><?= e(t('children')) ?></th><th></th></tr>
<?php foreach ($list as $p): ?>
<tr><td><?= e($p['full_name']) ?></td><td class="ltr"><?= e($p['phone']) ?></td><td><?= e($p['kids']) ?></td>
<td class="row"><a class="btn small" href="<?= e(url('parents', ['a' => 'form', 'id' => $p['id']])) ?>"><?= e(t('edit')) ?></a>
<a class="btn small" href="<?= e(url('messages', ['parent' => $p['id']])) ?>">💬</a></td></tr>
<?php endforeach; ?></table></div>
