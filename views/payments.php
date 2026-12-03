<?php
$kind = (string)($_GET['kind'] ?? 'monthly');
if (!in_array($kind, ['monthly', 'registration', 'transport'], true)) $kind = 'monthly';
$yearKind = $kind === 'registration';              // les droits d'inscription se règlent par année scolaire (ex. 2026-27)
$periodRe = '/^\d{4}-\d{2}$/';   // AAAA-MM (mensuel/transport) ou AAAA-AA (année scolaire)
$defPeriod = $yearKind ? school_year_of() : date('Y-m');
$period = preg_match($periodRe, (string)($_GET['period'] ?? '')) ? $_GET['period'] : $defPeriod;
$a = $_GET['a'] ?? 'list';
$childFilter = (int)($_GET['child'] ?? 0);
$kinds = ['monthly' => t('kind_monthly'), 'registration' => t('kind_registration'), 'transport' => t('kind_transport')];

if (is_post()) {
    $act = post('act');
    $pk = in_array(post('kind'), array_keys($kinds), true) ? post('kind') : 'monthly';
    if ($act === 'pay') {
        $c = get_child((int)post('child_id'));
        $amount = (float)post('amount');
        if ($c && $amount > 0 && preg_match('/^\d{4}-\d{2}$/', post('period'))) {
            q('INSERT INTO payments (creche_id,child_id,period,amount,paid_at,method,note,created_by,kind) VALUES (?,?,?,?,?,?,?,?,?)',
                [cid(), $c['id'], post('period'), $amount, post('paid_at') ?: date('Y-m-d'), in_array(post('method'), ['cash', 'transfer', 'cheque'], true) ? post('method') : 'cash', post('note') ?: null, user()['id'], $pk]);
            $payId = db()->lastInsertId();
            enqueue_message('paid', $c, ['period' => post('period')]);
            flash(t('saved'));
            redirect(url('payments', ['kind' => $pk, 'period' => post('period'), 'receipt' => $payId]));
        }
        flash(t('amount') . ' ?', 'err');
        redirect(url('payments', ['kind' => $pk, 'period' => $period]));
    }
    if ($act === 'promise') {
        $c = get_child((int)post('child_id'));
        if ($c && preg_match('/^\d{4}-\d{2}-\d{2}$/', post('promised_date')) && preg_match('/^\d{4}-\d{2}$/', post('period'))) {
            q('INSERT INTO payment_promises (creche_id,child_id,kind,period,promised_date) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE promised_date=VALUES(promised_date)',
                [cid(), $c['id'], $pk, post('period'), post('promised_date')]);
            flash(t('saved'));
        }
        redirect(url('payments', ['kind' => $pk, 'period' => post('period')]));
    }
    if ($act === 'delete' && is_director()) {
        q('DELETE FROM payments WHERE id=? AND creche_id=?', [(int)post('id'), cid()]);
        flash(t('deleted'));
        redirect(url('payments', ['kind' => $kind, 'period' => $period]));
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
    <p><?= e($kinds[$r['kind']]) ?> — <?= e(t('period')) ?> : <?= e($r['period']) ?></p>
    <p><?= e(t('amount')) ?> : <strong><?= e(money($r['amount'])) ?></strong> — <?= e(t($r['method'])) ?></p>
    <p><?= e(t('date')) ?> : <?= e($r['paid_at']) ?></p>
    <button class="btn primary noprint" onclick="window.print()"><?= e(t('print')) ?></button></div>
    <?php
    return;
}

/* ---------- Liste des dus pour le type et la période choisis ---------- */
$feeCol = ['monthly' => 'monthly_fee', 'registration' => 'registration_fee', 'transport' => 'transport_fee'][$kind];
$params = [$kind, $period, cid()];
$sql = "SELECT c.*, c.$feeCol AS due, COALESCE((SELECT SUM(amount) FROM payments p WHERE p.child_id=c.id AND p.kind=? AND p.period=?),0) paid,
        (SELECT promised_date FROM payment_promises pp WHERE pp.child_id=c.id AND pp.kind='$kind' AND pp.period='$period') promised
        FROM children c WHERE c.creche_id=? AND c.status<>'waiting'";
if ($yearKind) {
    $sql .= ' AND c.school_year=? AND c.registration_fee>0';
    $params[] = $period;
    $prev = $next = null;
} else {
    [$y, $m] = array_map('intval', explode('-', $period));
    $sql .= " AND c.enroll_date<=? AND (c.leave_date IS NULL OR c.leave_date>=?)" . ($kind === 'transport' ? ' AND c.transport_fee>0' : '');
    array_push($params, date('Y-m-t', mktime(0, 0, 0, $m, 1, $y)), $period . '-01');
    $prev = date('Y-m', mktime(0, 0, 0, $m - 1, 1, $y));
    $next = date('Y-m', mktime(0, 0, 0, $m + 1, 1, $y));
}
if ($childFilter) { $sql .= ' AND c.id=?'; $params[] = $childFilter; }
$kids = rows($sql . ' ORDER BY c.reg_no', $params);

$due = $paid = 0;
foreach ($kids as $k) { $due += $k['due']; $paid += min((float)$k['paid'], (float)$k['due']); }
$pct = $due > 0 ? min(100, round($paid / $due * 100)) : 0;
$history = rows('SELECT p.*, c.first_name, c.last_name FROM payments p JOIN children c ON c.id=p.child_id WHERE p.creche_id=? AND p.kind=? AND p.period=? ORDER BY p.id DESC', [cid(), $kind, $period]);
$today = date('Y-m-d');

/* ---------- Export Excel (.xlsx mis en forme : titre, en-têtes, lignes alternées, jauge, totaux, 2 feuilles) ---------- */
if ($a === 'xlsx' || $a === 'csv') {   // « csv » : ancien lien, désormais servi en .xlsx
    $cur = setting('currency_label', 'DA');
    $b = new XlsxBook(); $o = ['rtl' => lang() === 'ar', 'footer' => 'Mahd — ' . creche()['name']];
    $s1 = $b->sheet(t('state_title'), $o)->title(t('state_title') . ' — ' . creche()['name'], 8)->subtitle($kinds[$kind] . ' · ' . $period . ' · ' . date('d/m/Y'), 8)->blank();
    $s1->header([t('reg_no'), t('children'), t('section'), t('due') . ' (' . $cur . ')', t('paid') . ' (' . $cur . ')', t('remaining') . ' (' . $cur . ')', t('rp_rate'), t('status')], [8, 28, 14, 14, 14, 14, 11, 14]);
    foreach ($kids as $k) {
        $full = $k['due'] > 0 && $k['paid'] >= $k['due'];
        $state = $full ? t('paid_full') : ($k['paid'] > 0 ? t('partial') : t('unpaid'));
        $s1->row([(int)$k['reg_no'], child_name($k), (string)($k['section'] ?? ''), (float)$k['due'], (float)$k['paid'], max(0, (float)$k['due'] - (float)$k['paid']), $k['due'] > 0 ? min(1, (float)$k['paid'] / (float)$k['due']) : 0, $state],
            ['i', 't', 't', 'm', 'm', 'm', 'p', 'c'], ['colors' => [7 => $full ? '14866D' : ($k['paid'] > 0 ? 'B87500' : 'D64545')]]);
    }
    $s1->dataBar(6)->total(['', t('total'), '', $due, $paid, max(0, $due - $paid), $pct / 100, ''], ['t', 't', 't', 'm', 'm', 'm', 'p', 't']);
    $s2 = $b->sheet(t('rp_money'), $o)->title(t('rp_money') . ' — ' . $kinds[$kind] . ' ' . $period, 5)->blank();
    $s2->header([t('date'), t('children'), t('amount') . ' (' . $cur . ')', t('method'), t('notes')], [13, 28, 16, 14, 40]);
    $sum = 0;
    foreach ($history as $h) { $sum += (float)$h['amount']; $s2->row([$h['paid_at'], trim($h['first_name'] . ' ' . $h['last_name']), (float)$h['amount'], t($h['method']), (string)($h['note'] ?? '')], ['d', 't', 'm', 'c', 'w']); }
    $s2->total([t('total'), '', $sum, '', ''], ['t', 't', 'm', 't', 't']);
    $b->download('paiements-' . $kind . '-' . $period . '.xlsx');
}

/* ---------- Version imprimable / PDF (page autonome mise en forme ; « Imprimer → Enregistrer en PDF ») ---------- */
if ($a === 'print') {
    $cur = setting('currency_label', 'DA'); $M = fn($n) => rp_money($n, $cur);
    doc_open(t('state_title') . ' — ' . $kinds[$kind], $period . ' · ' . date('d/m/Y'));
    doc_kpis([[t('due'), $M($due), ''], [t('collected'), $M($paid), 'ok'], [t('to_collect'), $M(max(0, $due - $paid)), $due > $paid ? 'bad' : 'ok'], [t('active_children'), count($kids), '']]);
    doc_gauge($pct, t('rp_gauge_month'), $M($paid) . ' / ' . $M($due), t('rp_rest_month') . ' : ' . $M(max(0, $due - $paid)));
    $rowsP = [];
    foreach ($kids as $k) {
        $full = $k['due'] > 0 && $k['paid'] >= $k['due']; $tone = $full ? 'ok' : ($k['paid'] > 0 ? 'warn' : 'bad');
        $rowsP[] = [str_pad((string)$k['reg_no'], 3, '0', STR_PAD_LEFT), child_name($k), (string)($k['section'] ?? ''), $M($k['due']), $M($k['paid']), ['v' => $M(max(0, $k['due'] - $k['paid'])), 'tone' => $full ? '' : 'bad'],
            ['v' => $full ? t('paid_full') : ($k['paid'] > 0 ? t('partial') : t('unpaid')), 'tone' => $tone]];
    }
    if ($rowsP) doc_table([t('reg_no'), t('children'), t('section'), t('due'), t('paid'), t('remaining'), t('status')], $rowsP, ['c', 'l', 'l', 'n', 'n', 'n', 'c'], ['', t('total'), '', $M($due), $M($paid), $M(max(0, $due - $paid)), $pct . '%']); else doc_empty(t('none'));
    doc_close();
}
?>
<div class="row between wrap"><h1><?= e(t('payments')) ?></h1>
<?php if ($yearKind): ?>
  <form method="get" class="row"><input type="hidden" name="p" value="payments"><input type="hidden" name="kind" value="registration">
    <select name="period" onchange="this.form.submit()"><?php foreach (school_years() as $y2): ?><option <?= $y2 === $period ? 'selected' : '' ?>><?= e($y2) ?></option><?php endforeach; ?></select></form>
<?php else: ?>
  <div class="row"><a class="btn small" href="<?= e(url('payments', ['kind' => $kind, 'period' => $prev])) ?>">‹</a><strong><?= e($period) ?></strong><a class="btn small" href="<?= e(url('payments', ['kind' => $kind, 'period' => $next])) ?>">›</a></div>
<?php endif; ?></div>
<div class="tabs"><?php foreach ($kinds as $k2 => $label): ?><a class="<?= $kind === $k2 ? 'on' : '' ?>" href="<?= e(url('payments', ['kind' => $k2])) ?>"><?= e($label) ?></a><?php endforeach; ?></div>

<div class="stats">
  <div class="stat"><b><?= e(money($due)) ?></b><?= e(t('due')) ?></div>
  <div class="stat g"><b><?= e(money($paid)) ?></b><?= e(t('collected')) ?></div>
  <div class="stat r"><b><?= e(money(max(0, $due - $paid))) ?></b><?= e(t('to_collect')) ?></div>
</div>
<div class="bar" title="<?= $pct ?>%"><i style="width:<?= $pct ?>%"></i></div>

<p class="row wrap">
  <a class="btn" href="<?= e(url('payments', ['a' => 'xlsx', 'kind' => $kind, 'period' => $period])) ?>">📊 <?= e(t('export_excel')) ?></a>
  <a class="btn" target="_blank" href="<?= e(url('payments', ['a' => 'print', 'kind' => $kind, 'period' => $period])) ?>">📄 <?= e(t('export_pdf')) ?></a>
</p>

<?php if (!empty($_GET['receipt'])): ?><p><a class="btn" target="_blank" href="<?= e(url('payments', ['a' => 'receipt', 'id' => (int)$_GET['receipt']])) ?>">🧾 <?= e(t('receipt')) ?></a></p><?php endif; ?>

<div class="card"><table>
<tr><th><?= e(t('children')) ?></th><th><?= e(t('due')) ?></th><th><?= e(t('paid')) ?></th><th><?= e(t('status')) ?></th><th></th></tr>
<?php foreach ($kids as $k):
  $rest = $k['due'] - $k['paid'];
  $state = $k['due'] > 0 && $k['paid'] >= $k['due'] ? 'ok' : ($k['paid'] > 0 ? 'mid' : 'bad');
  $mp = main_parent((int)$k['id']); ?>
<tr>
  <td><?= e(child_name($k)) ?></td><td><?= e(money($k['due'])) ?></td><td><?= e(money($k['paid'])) ?></td>
  <td><span class="tag <?= $state ?>"><?= e($state === 'ok' ? t('paid_full') : ($state === 'mid' ? t('partial') : t('unpaid'))) ?></span>
    <?php if ($state !== 'ok' && $k['promised']): ?><br><span class="tag <?= $k['promised'] < $today ? 'bad' : 'mid' ?>" title="<?= e(t('promise')) ?>">🤝 <?= e($k['promised']) ?><?= $k['promised'] < $today ? ' · ' . e(t('overdue')) : '' ?></span><?php endif; ?></td>
  <td>
    <?php if ($state !== 'ok'): ?>
    <form method="post" class="row wrap"><?= csrf_field() ?><input type="hidden" name="act" value="pay"><input type="hidden" name="child_id" value="<?= (int)$k['id'] ?>"><input type="hidden" name="period" value="<?= e($period) ?>"><input type="hidden" name="kind" value="<?= e($kind) ?>">
      <input type="number" name="amount" min="1" class="amt" value="<?= $rest > 0 ? (int)$rest : '' ?>" placeholder="<?= e(t('amount')) ?>">
      <select name="method"><option value="cash"><?= e(t('cash')) ?></option><option value="transfer"><?= e(t('transfer')) ?></option><option value="cheque"><?= e(t('cheque')) ?></option></select>
      <button class="btn small primary"><?= e(t('add_payment')) ?></button>
    </form>
    <form method="post" class="row wrap top-gap"><?= csrf_field() ?><input type="hidden" name="act" value="promise"><input type="hidden" name="child_id" value="<?= (int)$k['id'] ?>"><input type="hidden" name="period" value="<?= e($period) ?>"><input type="hidden" name="kind" value="<?= e($kind) ?>">
      <input type="date" name="promised_date" value="<?= e($k['promised']) ?>" required title="<?= e(t('promise_date')) ?>"><button class="btn small">🤝 <?= e(t('promise')) ?></button>
    </form>
    <?php if ($mp && $mp['phone'] && template('payment')['on']):
      $body = render_tpl(template('payment')['body'], ['child' => child_name($k), 'creche' => creche()['name'], 'period' => $period, 'remaining' => money($rest, true)]); ?>
    <form method="post" action="<?= e(url('messages')) ?>" target="_blank" class="top-gap"><?= csrf_field() ?><input type="hidden" name="act" value="send">
      <input type="hidden" name="parent_id" value="<?= (int)$mp['id'] ?>"><input type="hidden" name="child_id" value="<?= (int)$k['id'] ?>"><input type="hidden" name="kind" value="payment"><input type="hidden" name="body" value="<?= e($body) ?>">
      <button class="btn small"><?= e(t('k_payment')) ?> 💬</button></form>
    <?php endif; endif; ?>
  </td>
</tr>
<?php endforeach; if (!$kids) echo '<tr><td class="muted">' . e(t('none')) . '</td></tr>'; ?></table></div>

<h3><?= e(t('history')) ?></h3>
<div class="card"><table>
<?php foreach ($history as $h): ?>
<tr><td><?= e($h['paid_at']) ?></td><td><?= e($h['first_name'] . ' ' . $h['last_name']) ?></td><td><?= e(money($h['amount'])) ?></td><td class="muted"><?= e(t($h['method'])) ?></td>
<td class="row"><a class="btn small" target="_blank" href="<?= e(url('payments', ['a' => 'receipt', 'id' => $h['id']])) ?>">🧾</a>
<?php if (is_director()): ?><form method="post" onsubmit="return confirm('<?= e(t('confirm_delete')) ?>')"><?= csrf_field() ?><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?= (int)$h['id'] ?>"><button class="btn small danger">✕</button></form><?php endif; ?></td></tr>
<?php endforeach; if (!$history) echo '<tr><td class="muted">' . e(t('none')) . '</td></tr>'; ?></table></div>
