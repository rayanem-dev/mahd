<?php
$period = preg_match('/^\d{4}-\d{2}$/', (string)($_GET['period'] ?? '')) ? $_GET['period'] : date('Y-m');
$a = $_GET['a'] ?? 'list';
$childFilter = (int)($_GET['child'] ?? 0);

if (is_post()) {
    $act = post('act');
    if ($act === 'pay') {
        $c = get_child((int)post('child_id'));
        $amount = (float)post('amount');
        if ($c && $amount > 0 && preg_match('/^\d{4}-\d{2}$/', post('period'))) {
            q('INSERT INTO payments (creche_id,child_id,period,amount,paid_at,method,note,created_by) VALUES (?,?,?,?,?,?,?,?)',
                [cid(), $c['id'], post('period'), $amount, post('paid_at') ?: date('Y-m-d'), in_array(post('method'), ['cash', 'transfer', 'cheque'], true) ? post('method') : 'cash', post('note') ?: null, user()['id']]);
            flash(t('saved'));
            redirect(url('payments', ['period' => post('period'), 'receipt' => db()->lastInsertId()]));
        }
        flash(t('amount') . ' ?', 'err');
        redirect(url('payments', ['period' => $period]));
    }
    if ($act === 'delete' && is_director()) {
        q('DELETE FROM payments WHERE id=? AND creche_id=?', [(int)post('id'), cid()]);
        flash(t('deleted'));
        redirect(url('payments', ['period' => $period]));
    }
}

/* ---------- Reçu imprimable ---------- */
if ($a === 'receipt') {
    $r = row('SELECT p.*, c.first_name, c.last_name, c.reg_no FROM payments p JOIN children c ON c.id=p.child_id WHERE p.id=? AND p.creche_id=?', [(int)($_GET['id'] ?? 0), cid()]);
    if (!$r) { http_response_code(404); exit('404'); }
    ?>
    <div class="card receipt"><h2>🧾 <?= e(t('receipt')) ?> N° <?= (int)$r['id'] ?></h2>
    <p><strong><?= e(creche()['name']) ?></strong></p>
    <p><?= e(t('children')) ?> : <?= e($r['first_name'] . ' ' . $r['last_name']) ?> (<?= str_pad((string)$r['reg_no'], 3, '0', STR_PAD_LEFT) ?>)</p>
    <p><?= e(t('period')) ?> : <?= e($r['period']) ?></p>
    <p><?= e(t('amount')) ?> : <strong><?= e(money($r['amount'])) ?></strong> — <?= e(t($r['method'])) ?></p>
    <p><?= e(t('date')) ?> : <?= e($r['paid_at']) ?></p>
    <button class="btn primary noprint" onclick="window.print()"><?= e(t('print')) ?></button></div>
    <?php
    return;
}

[$y, $m] = array_map('intval', explode('-', $period));
$monthEnd = date('Y-m-t', mktime(0, 0, 0, $m, 1, $y));
$prev = date('Y-m', mktime(0, 0, 0, $m - 1, 1, $y));
$next = date('Y-m', mktime(0, 0, 0, $m + 1, 1, $y));

$sql = 'SELECT c.*, COALESCE((SELECT SUM(amount) FROM payments p WHERE p.child_id=c.id AND p.period=?),0) paid
        FROM children c WHERE c.creche_id=? AND c.enroll_date<=? AND (c.leave_date IS NULL OR c.leave_date>=?)';
$params = [$period, cid(), $monthEnd, $period . '-01'];
if ($childFilter) { $sql .= ' AND c.id=?'; $params[] = $childFilter; }
$kids = rows($sql . ' ORDER BY c.reg_no', $params);

$due = $paid = 0;
foreach ($kids as $k) { $due += $k['monthly_fee']; $paid += min((float)$k["paid"], (float)$k["monthly_fee"]); }
$history = rows('SELECT p.*, c.first_name, c.last_name FROM payments p JOIN children c ON c.id=p.child_id WHERE p.creche_id=? AND p.period=? ORDER BY p.id DESC', [cid(), $period]);
?>
<div class="row between wrap"><h1><?= e(t('payments')) ?></h1>
<div class="row"><a class="btn small" href="<?= e(url('payments', ['period' => $prev])) ?>">‹</a><strong><?= e($period) ?></strong><a class="btn small" href="<?= e(url('payments', ['period' => $next])) ?>">›</a></div></div>

<div class="stats">
  <div class="stat"><b><?= e(money($due)) ?></b><?= e(t('due')) ?></div>
  <div class="stat g"><b><?= e(money($paid)) ?></b><?= e(t('collected')) ?></div>
  <div class="stat r"><b><?= e(money(max(0, $due - $paid))) ?></b><?= e(t('to_collect')) ?></div>
</div>

<?php if (!empty($_GET['receipt'])): ?><p><a class="btn" target="_blank" href="<?= e(url('payments', ['a' => 'receipt', 'id' => (int)$_GET['receipt']])) ?>">🧾 <?= e(t('receipt')) ?></a></p><?php endif; ?>

<div class="card"><table>
<tr><th><?= e(t('children')) ?></th><th><?= e(t('due')) ?></th><th><?= e(t('paid')) ?></th><th><?= e(t('status')) ?></th><th></th></tr>
<?php foreach ($kids as $k):
  $rest = $k['monthly_fee'] - $k['paid'];
  $state = $k['monthly_fee'] > 0 && $k['paid'] >= $k['monthly_fee'] ? 'ok' : ($k['paid'] > 0 ? 'mid' : 'bad');
  $mp = main_parent((int)$k['id']); ?>
<tr>
  <td><?= e(child_name($k)) ?></td><td><?= e(money($k['monthly_fee'])) ?></td><td><?= e(money($k['paid'])) ?></td>
  <td><span class="tag <?= $state ?>"><?= e($state === 'ok' ? t('paid_full') : ($state === 'mid' ? t('partial') : t('unpaid'))) ?></span></td>
  <td>
    <form method="post" class="row wrap"><?= csrf_field() ?><input type="hidden" name="act" value="pay"><input type="hidden" name="child_id" value="<?= (int)$k['id'] ?>"><input type="hidden" name="period" value="<?= e($period) ?>">
      <input type="number" name="amount" min="1" class="amt" value="<?= $rest > 0 ? (int)$rest : '' ?>" placeholder="<?= e(t('amount')) ?>">
      <select name="method"><option value="cash"><?= e(t('cash')) ?></option><option value="transfer"><?= e(t('transfer')) ?></option><option value="cheque"><?= e(t('cheque')) ?></option></select>
      <button class="btn small primary"><?= e(t('add_payment')) ?></button>
    </form>
    <?php if ($rest > 0 && $mp && $mp['phone'] && template('payment')['on']):
      $body = render_tpl(template('payment')['body'], ['child' => child_name($k), 'creche' => creche()['name'], 'period' => $period, 'remaining' => money($rest)]); ?>
    <form method="post" action="<?= e(url('messages')) ?>" target="_blank"><?= csrf_field() ?><input type="hidden" name="act" value="send">
      <input type="hidden" name="parent_id" value="<?= (int)$mp['id'] ?>"><input type="hidden" name="child_id" value="<?= (int)$k['id'] ?>"><input type="hidden" name="kind" value="payment"><input type="hidden" name="body" value="<?= e($body) ?>">
      <button class="btn small"><?= e(t('k_payment')) ?> 💬</button></form>
    <?php endif; ?>
  </td>
</tr>
<?php endforeach; ?></table></div>

<h3><?= e(t('history')) ?></h3>
<div class="card"><table>
<?php foreach ($history as $h): ?>
<tr><td><?= e($h['paid_at']) ?></td><td><?= e($h['first_name'] . ' ' . $h['last_name']) ?></td><td><?= e(money($h['amount'])) ?></td><td class="muted"><?= e(t($h['method'])) ?></td>
<td class="row"><a class="btn small" target="_blank" href="<?= e(url('payments', ['a' => 'receipt', 'id' => $h['id']])) ?>">🧾</a>
<?php if (is_director()): ?><form method="post" onsubmit="return confirm('<?= e(t('confirm_delete')) ?>')"><?= csrf_field() ?><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?= (int)$h['id'] ?>"><button class="btn small danger">✕</button></form><?php endif; ?></td></tr>
<?php endforeach; if (!$history) echo '<tr><td class="muted">' . e(t('none')) . '</td></tr>'; ?></table></div>
