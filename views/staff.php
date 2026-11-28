<?php
require_director();
$a = $_GET['a'] ?? 'list';
$id = (int)($_GET['id'] ?? 0);

if (is_post()) {
    if (post('act') === 'save') {
        $f = [post('full_name'), post('phone') ?: null, post('job') ?: null, post('section') ?: null, (float)post('salary', '0'), post('hire_date') ?: null, post('status') === 'left' ? 'left' : 'active'];
        if ($f[0] === '') { flash(t('full_name') . ' ?', 'err'); redirect(url('staff', ['a' => 'form', 'id' => $id])); }
        if ($id && val('SELECT id FROM staff WHERE id=? AND creche_id=?', [$id, cid()])) {
            q('UPDATE staff SET full_name=?,phone=?,job=?,section=?,salary=?,hire_date=?,status=? WHERE id=? AND creche_id=?', [...$f, $id, cid()]);
        } else {
            q('INSERT INTO staff (full_name,phone,job,section,salary,hire_date,status,creche_id) VALUES (?,?,?,?,?,?,?,?)', [...$f, cid()]);
        }
        flash(t('saved'));
        redirect(url('staff'));
    }
    if (post('act') === 'delete') {
        q('DELETE FROM staff WHERE id=? AND creche_id=?', [$id, cid()]);
        flash(t('deleted'));
        redirect(url('staff'));
    }
}

if ($a === 'form') {
    $s = $id ? row('SELECT * FROM staff WHERE id=? AND creche_id=?', [$id, cid()]) : null;
    if ($id && !$s) { http_response_code(404); exit('404'); }
    $s ??= ['full_name' => '', 'phone' => '', 'job' => '', 'section' => '', 'salary' => '', 'hire_date' => date('Y-m-d'), 'status' => 'active'];
    ?>
    <h1><?= e($id ? t('edit') : t('add')) ?> — <?= e(t('staff')) ?></h1>
    <form method="post" class="card grid2"><?= csrf_field() ?><input type="hidden" name="act" value="save">
      <label><?= e(t('full_name')) ?><input name="full_name" value="<?= e($s['full_name']) ?>" required></label>
      <label><?= e(t('phone')) ?><input name="phone" class="ltr" value="<?= e($s['phone']) ?>"></label>
      <label><?= e(t('job')) ?><input name="job" value="<?= e($s['job']) ?>"></label>
      <label><?= e(t('section')) ?><input name="section" value="<?= e($s['section']) ?>"></label>
      <label><?= e(t('salary')) ?><input type="number" min="0" name="salary" value="<?= e($s['salary']) ?>"></label>
      <label><?= e(t('hire_date')) ?><input type="date" name="hire_date" value="<?= e($s['hire_date']) ?>"></label>
      <label><?= e(t('status')) ?><select name="status"><option value="active" <?= $s['status'] === 'active' ? 'selected' : '' ?>><?= e(t('active')) ?></option><option value="left" <?= $s['status'] === 'left' ? 'selected' : '' ?>><?= e(t('left')) ?></option></select></label>
      <div class="span2 row"><button class="btn primary"><?= e(t('save')) ?></button><a class="btn" href="<?= e(url('staff')) ?>"><?= e(t('cancel')) ?></a>
      <?php if ($id): ?><button class="btn danger" name="act" value="delete" formnovalidate onclick="return confirm('<?= e(t('confirm_delete')) ?>')"><?= e(t('delete')) ?></button><?php endif; ?></div>
    </form>
    <?php
    return;
}
$list = rows('SELECT * FROM staff WHERE creche_id=? ORDER BY status, full_name', [cid()]);
$total = array_sum(array_map(fn($r) => $r['status'] === 'active' ? $r['salary'] : 0, $list));
?>
<div class="row between"><h1><?= e(t('staff')) ?> <span class="muted">(<?= count($list) ?>)</span></h1><a class="btn primary" href="<?= e(url('staff', ['a' => 'form'])) ?>">+ <?= e(t('add')) ?></a></div>
<p class="muted"><?= e(t('total_salaries')) ?> : <strong><?= e(money($total)) ?></strong></p>
<div class="cards">
<?php foreach ($list as $s): ?>
  <div class="card kid <?= $s['status'] === 'left' ? 'dim' : '' ?>">
    <h3><?= e($s['full_name']) ?></h3>
    <div><span class="tag"><?= e($s['job'] ?: '—') ?></span> <?= $s['section'] ? '<span class="tag">' . e($s['section']) . '</span>' : '' ?></div>
    <div class="muted ltr"><?= e($s['phone']) ?></div>
    <div><?= e(t('salary')) ?> : <strong><?= e(money($s['salary'])) ?></strong></div>
    <div class="top-gap"><a class="btn small" href="<?= e(url('staff', ['a' => 'form', 'id' => $s['id']])) ?>"><?= e(t('edit')) ?></a></div>
  </div>
<?php endforeach; ?>
</div>
