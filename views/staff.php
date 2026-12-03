<?php
require_director();
$a = $_GET['a'] ?? 'list';
$id = (int)($_GET['id'] ?? 0);

if (is_post()) {
    if (post('act') === 'save') {
        $f = [post('full_name'), post('phone') ?: null, post('job') ?: null, post('section') ?: null, (float)post('salary', '0'), post('hire_date') ?: null, post('status') === 'left' ? 'left' : 'active', isset($_POST['is_educator']) ? 1 : 0];
        if ($f[0] === '') { flash(t('full_name') . ' ?', 'err'); redirect(url('staff', ['a' => 'form', 'id' => $id])); }
        if ($id && val('SELECT id FROM staff WHERE id=? AND creche_id=?', [$id, cid()])) {
            q('UPDATE staff SET full_name=?,phone=?,job=?,section=?,salary=?,hire_date=?,status=?,is_educator=? WHERE id=? AND creche_id=?', [...$f, $id, cid()]);
        } else {
            q('INSERT INTO staff (full_name,phone,job,section,salary,hire_date,status,is_educator,creche_id,code) VALUES (?,?,?,?,?,?,?,?,?,?)', [...$f, cid(), new_code()]);
        }
        flash(t('saved'));
        redirect(url('staff'));
    }
    if (post('act') === 'pay_salary') {
        $sx = row('SELECT * FROM staff WHERE id=? AND creche_id=?', [$id, cid()]);
        $amount = (float)post('amount');
        if ($sx && $amount > 0 && preg_match('/^\d{4}-\d{2}$/', post('period'))) {
            q('INSERT INTO staff_payments (creche_id,staff_id,period,amount,paid_at,method,note) VALUES (?,?,?,?,?,?,?)',
                [cid(), $id, post('period'), $amount, post('paid_at') ?: date('Y-m-d'), in_array(post('method'), ['cash', 'transfer', 'cheque'], true) ? post('method') : 'cash', post('note') ?: null]);
            flash(t('saved'));
        } else {
            flash(t('amount') . ' ?', 'err');
        }
        redirect(url('staff', ['a' => 'pay', 'id' => $id]));
    }
    if (post('act') === 'delete_pay') {
        q('DELETE FROM staff_payments WHERE id=? AND staff_id=? AND creche_id=?', [(int)post('pay_id'), $id, cid()]);
        redirect(url('staff', ['a' => 'pay', 'id' => $id]));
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
    $s ??= ['full_name' => '', 'phone' => '', 'job' => '', 'section' => '', 'salary' => '', 'hire_date' => date('Y-m-d'), 'status' => 'active', 'is_educator' => 1];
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
      <label class="check span2"><input type="checkbox" name="is_educator" <?= $s['is_educator'] ? 'checked' : '' ?>> <?= e(t('is_educator')) ?></label>
      <div class="span2 row"><button class="btn primary"><?= e(t('save')) ?></button><a class="btn" href="<?= e(url('staff')) ?>"><?= e(t('cancel')) ?></a>
      <?php if ($id): ?><button class="btn danger" name="act" value="delete" formnovalidate onclick="return confirm('<?= e(t('confirm_delete')) ?>')"><?= e(t('delete')) ?></button><?php endif; ?></div>
    </form>
    <?php
    return;
}
if ($a === 'pay') {
    $s = row('SELECT * FROM staff WHERE id=? AND creche_id=?', [$id, cid()]);
    if (!$s) { http_response_code(404); exit('404'); }
    $hist = rows('SELECT * FROM staff_payments WHERE staff_id=? ORDER BY period DESC, id DESC LIMIT 36', [$id]);
    ?>
    <h1><?= e(t('pay_salary')) ?> — <?= e($s['full_name']) ?></h1>
    <p class="muted"><?= e(t('salary')) ?> : <strong><?= e(money($s['salary'])) ?></strong></p>
    <form method="post" class="card row wrap"><?= csrf_field() ?><input type="hidden" name="act" value="pay_salary">
      <input type="month" name="period" value="<?= e(date('Y-m')) ?>" required>
      <input type="number" name="amount" min="1" value="<?= (int)$s['salary'] ?>" required>
      <select name="method"><option value="cash"><?= e(t('cash')) ?></option><option value="transfer"><?= e(t('transfer')) ?></option><option value="cheque"><?= e(t('cheque')) ?></option></select>
      <input type="date" name="paid_at" value="<?= e(date('Y-m-d')) ?>">
      <button class="btn primary"><?= e(t('pay_salary')) ?></button> <a class="btn" href="<?= e(url('staff')) ?>"><?= e(t('cancel')) ?></a>
    </form>
    <h3><?= e(t('salary_history')) ?></h3>
    <div class="card"><table>
    <?php foreach ($hist as $h): ?><tr><td><?= e($h['period']) ?></td><td><?= e(money($h['amount'])) ?></td><td class="muted"><?= e($h['paid_at']) ?> · <?= e(t($h['method'])) ?></td>
      <td><form method="post" onsubmit="return confirm('<?= e(t('confirm_delete')) ?>')"><?= csrf_field() ?><input type="hidden" name="act" value="delete_pay"><input type="hidden" name="pay_id" value="<?= (int)$h['id'] ?>"><button class="btn small danger">✕</button></form></td></tr>
    <?php endforeach; if (!$hist) echo '<tr><td class="muted">' . e(t('none')) . '</td></tr>'; ?></table></div>
    <?php
    return;
}
$thisMonth = date('Y-m');
$paidMap = array_column(rows('SELECT staff_id, SUM(amount) amt FROM staff_payments WHERE creche_id=? AND period=? GROUP BY staff_id', [cid(), $thisMonth]), 'amt', 'staff_id');
$list = rows('SELECT * FROM staff WHERE creche_id=? ORDER BY status, full_name', [cid()]);
$total = array_sum(array_map(fn($r) => $r['status'] === 'active' ? $r['salary'] : 0, $list));
?>
<div class="row between"><h1><?= e(t('staff')) ?> <span class="muted">(<?= count($list) ?>)</span></h1><a class="btn primary" href="<?= e(url('staff', ['a' => 'form'])) ?>">+ <?= e(t('add')) ?></a></div>
<p class="muted"><?= e(t('total_salaries')) ?> : <strong><?= e(money($total)) ?></strong></p>
<p><input type="search" placeholder="<?= e(t('search')) ?>" data-live=".cards > .card" data-none="<?= e(t('live_none')) ?>" autocomplete="off"></p>
<div class="cards">
<?php foreach ($list as $s): ?>
  <div class="card kid <?= $s['status'] === 'left' ? 'dim' : '' ?>">
    <h3><?= e($s['full_name']) ?></h3>
    <div><span class="tag"><?= e($s['job'] ?: '—') ?></span> <?= $s['section'] ? '<span class="tag">' . e($s['section']) . '</span>' : '' ?></div>
    <div class="muted ltr"><?= e($s['phone']) ?></div>
    <div><?= e(t('salary')) ?> : <strong><?= e(money($s['salary'])) ?></strong></div>
    <?php $sp = (float)($paidMap[$s['id']] ?? 0); ?>
    <div><span class="tag <?= $sp >= $s['salary'] && $s['salary'] > 0 ? 'ok' : 'bad' ?>"><?= e($sp >= $s['salary'] && $s['salary'] > 0 ? t('salary_paid') : t('salary_unpaid')) ?> · <?= e($thisMonth) ?></span></div>
    <div class="row wrap top-gap"><a class="btn small primary" href="<?= e(url('staff', ['a' => 'pay', 'id' => $s['id']])) ?>"><?= e(t('pay_salary')) ?></a>
      <a class="btn small" href="<?= e(url('staff', ['a' => 'form', 'id' => $s['id']])) ?>"><?= e(t('edit')) ?></a>
      <a class="btn small" target="_blank" href="<?= e(url('card', ['staff' => $s['id']])) ?>">🪪</a></div>
  </div>
<?php endforeach; ?>
</div>
