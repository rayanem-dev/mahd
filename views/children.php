<?php
$a = $_GET['a'] ?? 'list';
$id = (int)($_GET['id'] ?? 0);
$sections = array_filter(array_map('trim', explode(',', (string)setting('sections', ''))));

if (is_post()) {
    $act = post('act');
    if ($act === 'save') {
        $f = [
            post('first_name'), post('last_name'), post('birth_date') ?: null, post('gender') === 'F' ? 'F' : 'M', post('section') ?: null,
            post('enroll_date') ?: date('Y-m-d'), post('leave_date') ?: null, (float)post('monthly_fee', '0'),
            post('allergies') ?: null, post('notes') ?: null, post('status') === 'left' ? 'left' : 'active',
        ];
        if ($f[0] === '' || $f[1] === '') { flash(t('first_name') . ' ?', 'err'); redirect(url('children', ['a' => 'form', 'id' => $id])); }
        if ($id && get_child($id)) {
            q('UPDATE children SET first_name=?,last_name=?,birth_date=?,gender=?,section=?,enroll_date=?,leave_date=?,monthly_fee=?,allergies=?,notes=?,status=? WHERE id=? AND creche_id=?', [...$f, $id, cid()]);
        } else {
            $reg = (int)post('reg_no') ?: next_reg_no();
            if (val('SELECT id FROM children WHERE creche_id=? AND reg_no=?', [cid(), $reg])) $reg = next_reg_no();
            q('INSERT INTO children (first_name,last_name,birth_date,gender,section,enroll_date,leave_date,monthly_fee,allergies,notes,status,creche_id,reg_no,code) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [...$f, cid(), $reg, new_code()]);
            $id = (int)db()->lastInsertId();
        }
        flash(t('saved'));
        redirect(url('children', ['a' => 'file', 'id' => $id]));
    }
    if ($act === 'delete' && is_director() && get_child($id)) {
        q('DELETE FROM children WHERE id=? AND creche_id=?', [$id, cid()]);
        flash(t('deleted'));
        redirect(url('children'));
    }
    if ($act === 'link' && get_child($id)) {
        $pid = (int)post('parent_id');
        if ($pid && val('SELECT id FROM parents WHERE id=? AND creche_id=?', [$pid, cid()])) {
            q('INSERT INTO child_parent (child_id,parent_id,relation,can_pickup) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE relation=VALUES(relation), can_pickup=VALUES(can_pickup)',
                [$id, $pid, post('relation', 'parent'), post('can_pickup') === '0' ? 0 : 1]);
            flash(t('saved'));
        }
        redirect(url('children', ['a' => 'file', 'id' => $id]));
    }
    if ($act === 'unlink' && get_child($id)) {
        q('DELETE FROM child_parent WHERE child_id=? AND parent_id=?', [$id, (int)post('parent_id')]);
        redirect(url('children', ['a' => 'file', 'id' => $id]));
    }
}

/* ---------- Formulaire ---------- */
if ($a === 'form') {
    $c = $id ? get_child($id) : null;
    if ($id && !$c) { http_response_code(404); exit('404'); }
    $c ??= ['first_name' => '', 'last_name' => '', 'birth_date' => '', 'gender' => 'M', 'section' => '', 'enroll_date' => date('Y-m-d'), 'leave_date' => '', 'monthly_fee' => '', 'allergies' => '', 'notes' => '', 'status' => 'active', 'reg_no' => next_reg_no()];
    ?>
    <h1><?= e($id ? t('edit') : t('add')) ?> — <?= e(t('children')) ?></h1>
    <form method="post" class="card grid2">
      <?= csrf_field() ?><input type="hidden" name="act" value="save">
      <label><?= e(t('first_name')) ?><input name="first_name" value="<?= e($c['first_name']) ?>" required></label>
      <label><?= e(t('last_name')) ?><input name="last_name" value="<?= e($c['last_name']) ?>" required></label>
      <label><?= e(t('birth_date')) ?><input type="date" name="birth_date" value="<?= e($c['birth_date']) ?>"></label>
      <label><?= e(t('gender')) ?><select name="gender"><option value="M" <?= $c['gender'] === 'M' ? 'selected' : '' ?>><?= e(t('boy')) ?></option><option value="F" <?= $c['gender'] === 'F' ? 'selected' : '' ?>><?= e(t('girl')) ?></option></select></label>
      <label><?= e(t('section')) ?><input name="section" list="secs" value="<?= e($c['section']) ?>"><datalist id="secs"><?php foreach ($sections as $s): ?><option value="<?= e($s) ?>"><?php endforeach; ?></datalist></label>
      <label><?= e(t('monthly_fee')) ?><input type="number" step="1" min="0" name="monthly_fee" value="<?= e($c['monthly_fee']) ?>"></label>
      <label><?= e(t('enroll_date')) ?><input type="date" name="enroll_date" value="<?= e($c['enroll_date']) ?>"></label>
      <label><?= e(t('leave_date')) ?><input type="date" name="leave_date" value="<?= e($c['leave_date']) ?>"></label>
      <?php if (!$id): ?><label><?= e(t('reg_no')) ?><input type="number" name="reg_no" value="<?= e($c['reg_no']) ?>"></label><?php endif; ?>
      <label><?= e(t('status')) ?><select name="status"><option value="active" <?= $c['status'] === 'active' ? 'selected' : '' ?>><?= e(t('active')) ?></option><option value="left" <?= $c['status'] === 'left' ? 'selected' : '' ?>><?= e(t('left')) ?></option></select></label>
      <label class="span2"><?= e(t('allergies')) ?><input name="allergies" value="<?= e($c['allergies']) ?>"></label>
      <label class="span2"><?= e(t('notes')) ?><textarea name="notes" rows="3"><?= e($c['notes']) ?></textarea></label>
      <div class="span2 row"><button class="btn primary"><?= e(t('save')) ?></button><a class="btn" href="<?= e(url('children')) ?>"><?= e(t('cancel')) ?></a></div>
    </form>
    <?php
    return;
}

/* ---------- Dossier complet ---------- */
if ($a === 'file') {
    $c = get_child($id);
    if (!$c) { http_response_code(404); exit('404'); }
    $links = rows('SELECT p.*, cp.relation, cp.can_pickup FROM parents p JOIN child_parent cp ON cp.parent_id=p.id WHERE cp.child_id=? ORDER BY p.id', [$id]);
    $allParents = rows('SELECT id, full_name FROM parents WHERE creche_id=? ORDER BY full_name', [cid()]);
    $att = rows('SELECT * FROM attendance WHERE child_id=? ORDER BY day DESC LIMIT 15', [$id]);
    $pay = rows('SELECT * FROM payments WHERE child_id=? ORDER BY paid_at DESC, id DESC LIMIT 15', [$id]);
    ?>
    <div class="row between">
      <h1><span class="badge"><?= str_pad((string)$c['reg_no'], 3, '0', STR_PAD_LEFT) ?></span> <?= e(child_name($c)) ?></h1>
      <div class="row">
        <a class="btn" href="<?= e(url('children', ['a' => 'form', 'id' => $id])) ?>"><?= e(t('edit')) ?></a>
        <a class="btn" target="_blank" href="<?= e(url('card', ['id' => $id])) ?>"><?= e(t('print_card')) ?></a>
        <a class="btn" href="<?= e(url('payments', ['child' => $id])) ?>"><?= e(t('payments')) ?></a>
      </div>
    </div>
    <div class="card grid2">
      <div><span class="muted"><?= e(t('age')) ?></span><br><?= e(age_label($c['birth_date'])) ?: '—' ?> <?= $c['birth_date'] ? '(' . e($c['birth_date']) . ')' : '' ?></div>
      <div><span class="muted"><?= e(t('section')) ?></span><br><?= e($c['section'] ?: '—') ?></div>
      <div><span class="muted"><?= e(t('enroll_date')) ?></span><br><?= e($c['enroll_date']) ?></div>
      <div><span class="muted"><?= e(t('monthly_fee')) ?></span><br><?= e(money($c['monthly_fee'])) ?></div>
      <div><span class="muted"><?= e(t('allergies')) ?></span><br><?= e($c['allergies'] ?: '—') ?></div>
      <div><span class="muted"><?= e(t('status')) ?></span><br><?= e($c['status'] === 'active' ? t('active') : t('left')) ?></div>
      <?php if ($c['notes']): ?><div class="span2"><span class="muted"><?= e(t('notes')) ?></span><br><?= nl2br(e($c['notes'])) ?></div><?php endif; ?>
    </div>

    <h3><?= e(t('parents')) ?></h3>
    <div class="card">
      <?php foreach ($links as $p): ?>
        <div class="row between line">
          <div><strong><?= e($p['full_name']) ?></strong> <span class="tag"><?= e($p['relation']) ?></span>
            <?= $p['can_pickup'] ? '' : '<span class="tag warn">✗ ' . e(t('can_pickup')) . '</span>' ?><br><span class="muted ltr"><?= e($p['phone']) ?></span></div>
          <div class="row">
            <a class="btn small" href="<?= e(url('messages', ['parent' => $p['id'], 'child' => $id])) ?>"><?= e(t('send_msg')) ?></a>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="unlink"><input type="hidden" name="parent_id" value="<?= (int)$p['id'] ?>"><button class="btn small danger">✕</button></form>
          </div>
        </div>
      <?php endforeach; if (!$links) echo '<p class="muted">' . e(t('none')) . '</p>'; ?>
      <form method="post" class="row wrap top-gap"><?= csrf_field() ?><input type="hidden" name="act" value="link">
        <select name="parent_id" required><option value="">— <?= e(t('link_parent')) ?> —</option><?php foreach ($allParents as $p): ?><option value="<?= (int)$p['id'] ?>"><?= e($p['full_name']) ?></option><?php endforeach; ?></select>
        <select name="relation"><option value="<?= e(t('father')) ?>"><?= e(t('father')) ?></option><option value="<?= e(t('mother')) ?>"><?= e(t('mother')) ?></option><option value="<?= e(t('other')) ?>"><?= e(t('other')) ?></option></select>
        <select name="can_pickup"><option value="1">✓ <?= e(t('can_pickup')) ?></option><option value="0">✗ <?= e(t('can_pickup')) ?></option></select>
        <button class="btn small primary"><?= e(t('add')) ?></button>
        <a class="btn small" href="<?= e(url('parents', ['a' => 'form', 'child' => $id])) ?>">+ <?= e(t('parents')) ?></a>
      </form>
    </div>

    <div class="grid2">
      <div><h3><?= e(t('attendance')) ?></h3><div class="card"><table>
        <?php foreach ($att as $r): ?><tr><td><?= e($r['day']) ?></td><td class="ltr"><?= e(substr((string)$r['check_in'], 0, 5)) ?> → <?= e(substr((string)$r['check_out'], 0, 5)) ?: '…' ?></td></tr><?php endforeach; if (!$att) echo '<tr><td class="muted">' . e(t('none')) . '</td></tr>'; ?>
      </table></div></div>
      <div><h3><?= e(t('payments')) ?></h3><div class="card"><table>
        <?php foreach ($pay as $r): ?><tr><td><?= e($r['period']) ?></td><td><?= e(money($r['amount'])) ?></td><td class="muted"><?= e($r['paid_at']) ?></td></tr><?php endforeach; if (!$pay) echo '<tr><td class="muted">' . e(t('none')) . '</td></tr>'; ?>
      </table></div></div>
    </div>
    <?php if (is_director()): ?>
    <form method="post" onsubmit="return confirm('<?= e(t('confirm_delete')) ?>')" class="top-gap"><?= csrf_field() ?><input type="hidden" name="act" value="delete"><button class="btn danger"><?= e(t('delete')) ?></button></form>
    <?php endif;
    return;
}

/* ---------- Liste ---------- */
$s = trim((string)($_GET['s'] ?? ''));
$sec = trim((string)($_GET['sec'] ?? ''));
$st = ($_GET['st'] ?? 'active') === 'left' ? 'left' : 'active';
$sql = 'SELECT * FROM children WHERE creche_id=? AND status=?';
$p = [cid(), $st];
if ($s !== '') { $sql .= ' AND (first_name LIKE ? OR last_name LIKE ? OR reg_no = ?)'; array_push($p, "%$s%", "%$s%", (int)$s); }
if ($sec !== '') { $sql .= ' AND section=?'; $p[] = $sec; }
$list = rows($sql . ' ORDER BY reg_no', $p);
?>
<div class="row between"><h1><?= e(t('children')) ?> <span class="muted">(<?= count($list) ?>)</span></h1>
<a class="btn primary" href="<?= e(url('children', ['a' => 'form'])) ?>">+ <?= e(t('add')) ?></a></div>
<form class="row wrap" method="get"><input type="hidden" name="p" value="children">
  <input name="s" value="<?= e($s) ?>" placeholder="<?= e(t('search')) ?>">
  <select name="sec" onchange="this.form.submit()"><option value=""><?= e(t('all')) ?> — <?= e(t('section')) ?></option><?php foreach ($sections as $x): ?><option <?= $x === $sec ? 'selected' : '' ?>><?= e($x) ?></option><?php endforeach; ?></select>
  <select name="st" onchange="this.form.submit()"><option value="active" <?= $st === 'active' ? 'selected' : '' ?>><?= e(t('active')) ?></option><option value="left" <?= $st === 'left' ? 'selected' : '' ?>><?= e(t('left')) ?></option></select>
  <button class="btn"><?= e(t('search')) ?></button></form>
<div class="cards">
<?php foreach ($list as $c): $mp = main_parent((int)$c['id']); ?>
  <div class="card kid">
    <div class="row between"><span class="badge"><?= str_pad((string)$c['reg_no'], 3, '0', STR_PAD_LEFT) ?></span><span class="tag"><?= e($c['section'] ?: '—') ?></span></div>
    <h3><?= e(child_name($c)) ?></h3>
    <div class="muted"><?= e(age_label($c['birth_date'])) ?></div>
    <div class="muted ltr"><?= e($mp['phone'] ?? '') ?></div>
    <div class="row top-gap"><a class="btn small primary" href="<?= e(url('children', ['a' => 'file', 'id' => $c['id']])) ?>"><?= e(t('file')) ?></a>
    <a class="btn small" href="<?= e(url('children', ['a' => 'form', 'id' => $c['id']])) ?>"><?= e(t('edit')) ?></a></div>
  </div>
<?php endforeach; if (!$list) echo '<p class="muted">' . e(t('none')) . '</p>'; ?>
</div>
