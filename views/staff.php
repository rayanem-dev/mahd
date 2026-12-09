<?php
require_perm('finance');
$a = $_GET['a'] ?? 'list';
$id = (int)($_GET['id'] ?? 0);

if (is_post()) {
    if (post('act') === 'save') {
        $f = [post('full_name'), post('phone') ?: null, post('job') ?: null, post('section') ?: null, (float)post('salary', '0'), post('hire_date') ?: null, post('status') === 'left' ? 'left' : 'active', isset($_POST['is_educator']) ? 1 : 0];
        if (!$id) { redirect(url('users')); }   // la création d'une personne se fait dans Utilisateurs (accès + fiche ensemble)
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
        $amount = amount_in('amount');
        $per = post('period'); $okIn = $sx && $amount > 0 && preg_match('/^\d{4}-\d{2}$/', $per);
        if ($okIn) ex_lock(cid(), $id);   // anti double paiement : contrôle + insertion sous verrou
        if ($okIn && !isset($_POST['extra']) && ex_salary_over(cid(), $id, $per, $amount)) {
            flash(rx('Refusé : ce paiement dépasse le salaire de la période (déjà payé ou montant trop élevé). Pour une prime ou une avance, cochez « Paiement supplémentaire ».', 'مرفوض: الدفعة تتجاوز راتب الفترة (مدفوع مسبقا أو مبلغ كبير). للمنحة أو السلفة فعّل «دفعة إضافية».', 'Refused: this payment exceeds the salary for the period (already paid or amount too high). For a bonus or advance, tick “Extra payment”.'), 'err');
        } elseif ($okIn) {
            q('INSERT INTO staff_payments (creche_id,staff_id,period,amount,paid_at,method,note) VALUES (?,?,?,?,?,?,?)',
                [cid(), $id, $per, $amount, date_in('paid_at', date('Y-m-d')), in_array(post('method'), ['cash', 'transfer', 'cheque'], true) ? post('method') : 'cash', post('note') ?: null]);
            flash(t('saved'));
        } else {
            flash(t('amount') . ' ?', 'err');
        }
        if ($okIn) ex_unlock(cid(), $id);
        redirect(url('staff', ['a' => 'pay', 'id' => $id] + (isset($_GET['from']) ? ['from' => 'expenses'] : [])));
    }
    if (post('act') === 'delete_pay') {
        q('DELETE FROM staff_payments WHERE id=? AND staff_id=? AND creche_id=?', [(int)post('pay_id'), $id, cid()]);
        redirect(url('staff', ['a' => 'pay', 'id' => $id] + (isset($_GET['from']) ? ['from' => 'expenses'] : [])));
    }
    if (post('act') === 'delete') {
        if ((int)val('SELECT COUNT(*) FROM staff_payments WHERE staff_id=? AND creche_id=?', [$id, cid()]) > 0) {   // l'historique de paie (dépenses, bilans) ne doit pas disparaître
            flash(rx('Suppression refusée : des salaires ont été payés à cette personne (ils font partie des dépenses). Passez-la en « Parti » à la place.', 'تعذر الحذف: دُفعت رواتب لهذا الشخص (وهي جزء من المصاريف). اجعل حالته «غادر» بدلا من ذلك.', 'Deletion refused: salaries were paid to this person (they are part of expenses). Set them to “Left” instead.'), 'err');
            redirect(url('staff', ['a' => 'form', 'id' => $id]));
        }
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
      <?php if ($id): ?><button class="btn danger" name="act" value="delete" formnovalidate data-confirm="<?= e(t('confirm_delete')) ?>"><?= e(t('delete')) ?></button><?php endif; ?></div>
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
      <?php $restNow = max(0, (float)$s['salary'] - (float)val('SELECT COALESCE(SUM(amount),0) FROM staff_payments WHERE staff_id=? AND creche_id=? AND period=?', [$id, cid(), date('Y-m')])); ?>
      <input type="number" step="0.01" name="amount" min="0.01" value="<?= e($restNow > 0 ? $restNow : '') ?>" placeholder="<?= e(rx('déjà soldé', 'مسدد', 'settled')) ?>" required>
      <select name="method"><option value="cash"><?= e(t('cash')) ?></option><option value="transfer"><?= e(t('transfer')) ?></option><option value="cheque"><?= e(t('cheque')) ?></option></select>
      <input type="date" name="paid_at" value="<?= e(date('Y-m-d')) ?>">
      <label class="check"><input type="checkbox" name="extra"> <?= e(rx('Paiement supplémentaire (prime, avance)', 'دفعة إضافية (منحة، سلفة)', 'Extra payment (bonus, advance)')) ?></label>
      <button class="btn primary"><?= e(t('pay_salary')) ?></button> <a class="btn" href="<?= e(url(isset($_GET['from']) ? 'expenses' : 'staff')) ?>"><?= e(t('cancel')) ?></a>
    </form>
    <p><a class="btn sm" href="<?= e(url('expenses')) ?>">💸 <?= e(rx('Voir dans Dépenses', 'عرض في المصاريف', 'See in Expenses')) ?></a></p>
    <h3><?= e(t('salary_history')) ?></h3>
    <div class="card"><table>
    <?php foreach ($hist as $h): ?><tr><td><?= e($h['period']) ?></td><td><?= e(money($h['amount'])) ?></td><td class="muted"><?= e($h['paid_at']) ?> · <?= e(t($h['method'])) ?></td>
      <td><form method="post" data-confirm="<?= e(t('confirm_delete')) ?>"><?= csrf_field() ?><input type="hidden" name="act" value="delete_pay"><input type="hidden" name="pay_id" value="<?= (int)$h['id'] ?>"><button class="btn small danger">✕</button></form></td></tr>
    <?php endforeach; if (!$hist) echo '<tr><td class="muted">' . e(t('none')) . '</td></tr>'; ?></table></div>
    <?php
    return;
}
if ($a === 'recap') {
    $month = preg_match('/^\d{4}-\d{2}$/', (string)($_GET['month'] ?? '')) ? (string)$_GET['month'] : date('Y-m');
    $R = sr_data(cid(), $month); $cur = $R['cur']; $x = (string)($_GET['x'] ?? '');
    $sumS = array_sum(array_column($R['rows'], 'salary')); $sumP = array_sum(array_column($R['rows'], 'paid')); $sumH = array_sum(array_column($R['rows'], 'hours'));
    if ($x === 'xlsx') {
        $b = new XlsxBook(); $o = ['rtl' => lang() === 'ar', 'footer' => 'Mahd — ' . creche()['name']];
        $s1 = $b->sheet(t('sr_title'), $o)->title(t('sr_title') . ' — ' . creche()['name'], 11)->subtitle($month . ' · ' . t('sr_open_days') . ' : ' . $R['open_days'], 11)->blank();
        $s1->header([t('full_name'), t('job'), t('sr_open_days'), t('sr_present'), t('sr_absent'), t('sr_rate'), t('sr_late'), t('sr_hours'), t('sr_avg_in'), t('sr_no_out'), t('salary') . ' (' . $cur . ')', t('sr_paid') . ' (' . $cur . ')'], [26, 16, 11, 11, 11, 10, 9, 12, 11, 12, 14, 14]);
        foreach ($R['rows'] as $r) $s1->row([$r['name'], $r['job'], $r['open'], $r['present'], $r['absent'], $r['rate'], $r['late'], round($r['hours'], 1), $r['avg_in'], $r['no_out'], $r['salary'], $r['paid']],
            ['t', 't', 'i', 'i', 'i', 'p', 'i', 'h', 'c', 'i', 'm', 'm'], ['colors' => [4 => $r['absent'] ? 'D64545' : '14866D', 6 => $r['late'] ? 'B87500' : '14866D', 11 => $r['full'] ? '14866D' : 'D64545']]);
        $s1->total([t('total'), '', '', array_sum(array_column($R['rows'], 'present')), array_sum(array_column($R['rows'], 'absent')), '', array_sum(array_column($R['rows'], 'late')), round($sumH, 1), '', '', $sumS, $sumP], ['t', 't', 't', 'i', 'i', 't', 'i', 'h', 't', 't', 'm', 'm']);
        $s2 = $b->sheet(t('sr_detail'), $o)->title(t('sr_detail') . ' — ' . $month, 6)->blank();
        $s2->header([t('full_name'), t('date'), t('check_in'), t('check_out'), t('sr_hours'), t('status')], [26, 13, 10, 10, 11, 14]);
        foreach ($R['detail'] as $d) $s2->row([$d['name'], $d['day'], $d['in'], $d['out'], $d['hours'] === null ? '' : round($d['hours'], 1), $d['late'] ? t('sr_late') : ($d['out'] === '' ? t('sr_no_out') : '')], ['t', 'd', 'c', 'c', 'h', 'c'], ['colors' => [5 => '#B87500']]);
        $b->download('personnel-' . $month . '.xlsx');
    }
    if ($x === 'print') {
        doc_open(t('sr_title'), $month . ' · ' . $R['open_days'] . ' ' . t('sr_open_days'), ['landscape' => true]);
        doc_kpis([[t('sr_open_days'), $R['open_days'], ''], [t('sr_hours'), sr_hm($sumH), ''], [t('salary'), rp_money($sumS, $cur), ''], [t('sr_paid'), rp_money($sumP, $cur), $sumP >= $sumS ? 'ok' : 'warn']]);
        $rowsP = [];
        foreach ($R['rows'] as $r) $rowsP[] = [$r['name'], $r['job'], $r['present'] . ' / ' . $r['open'], ['v' => (string)$r['absent'], 'tone' => $r['absent'] ? 'bad' : ''], ['v' => (string)$r['late'], 'tone' => $r['late'] ? 'warn' : ''], sr_hm($r['hours']), $r['avg_in'], (string)$r['no_out'], rp_money($r['salary'], $cur), ['v' => rp_money($r['paid'], $cur), 'tone' => $r['full'] ? 'ok' : 'bad']];
        doc_table([t('full_name'), t('job'), t('sr_present'), t('sr_absent'), t('sr_late'), t('sr_hours'), t('sr_avg_in'), t('sr_no_out'), t('salary'), t('sr_paid')], $rowsP, ['l', 'l', 'c', 'c', 'c', 'c', 'c', 'c', 'n', 'n'], [t('total'), '', '', '', '', sr_hm($sumH), '', '', rp_money($sumS, $cur), rp_money($sumP, $cur)]);
        echo '<p class="muted">' . e(t('sr_note')) . ' (' . e(t('sr_late')) . ' &gt; ' . e($R['limit']) . ')</p>';
        doc_close();
    }
    $prev = date('Y-m', strtotime($month . '-01 -1 month')); $next = date('Y-m', strtotime($month . '-01 +1 month'));
    ?>
    <div class="row between wrap"><h1>📊 <?= e(t('sr_title')) ?></h1>
      <div class="row"><a class="btn small" href="<?= e(url('staff', ['a' => 'recap', 'month' => $prev])) ?>">‹</a><strong class="ltr"><?= e($month) ?></strong><a class="btn small" href="<?= e(url('staff', ['a' => 'recap', 'month' => $next])) ?>">›</a></div></div>
    <div class="stats"><div class="stat"><b><?= (int)$R['open_days'] ?></b><?= e(t('sr_open_days')) ?></div><div class="stat"><b><?= e(sr_hm($sumH)) ?></b><?= e(t('sr_hours')) ?></div>
      <div class="stat"><b><?= e(money($sumS)) ?></b><?= e(t('salary')) ?></div><div class="stat <?= $sumP >= $sumS ? 'g' : 'r' ?>"><b><?= e(money($sumP)) ?></b><?= e(t('sr_paid')) ?></div></div>
    <p class="row wrap"><a class="btn" href="<?= e(url('staff', ['a' => 'recap', 'month' => $month, 'x' => 'xlsx'])) ?>">📊 <?= e(t('export_excel')) ?></a>
      <a class="btn" target="_blank" href="<?= e(url('staff', ['a' => 'recap', 'month' => $month, 'x' => 'print'])) ?>">📄 <?= e(t('export_pdf')) ?></a><a class="btn" href="<?= e(url('staff')) ?>"><?= e(t('back')) ?></a></p>
    <div class="card"><table>
    <tr><th><?= e(t('full_name')) ?></th><th><?= e(t('sr_present')) ?></th><th><?= e(t('sr_absent')) ?></th><th><?= e(t('sr_late')) ?></th><th><?= e(t('sr_hours')) ?></th><th><?= e(t('sr_avg_in')) ?></th><th><?= e(t('salary')) ?></th><th><?= e(t('sr_paid')) ?></th></tr>
    <?php foreach ($R['rows'] as $r): ?>
    <tr><td><strong><?= e($r['name']) ?></strong><br><span class="muted small"><?= e($r['job']) ?></span></td><td><?= (int)$r['present'] ?> / <?= (int)$r['open'] ?></td>
      <td><span class="tag <?= $r['absent'] ? 'bad' : 'ok' ?>"><?= (int)$r['absent'] ?></span></td><td><span class="tag <?= $r['late'] ? 'mid' : 'ok' ?>"><?= (int)$r['late'] ?></span></td>
      <td class="ltr"><?= e(sr_hm($r['hours'])) ?><?= $r['no_out'] ? ' <span class="tag mid" title="' . e(t('sr_no_out')) . '">⚠ ' . (int)$r['no_out'] . '</span>' : '' ?></td><td class="ltr"><?= e($r['avg_in'] ?: '—') ?></td>
      <td><?= e(money($r['salary'])) ?></td><td><span class="tag <?= $r['full'] ? 'ok' : 'bad' ?>"><?= e(money($r['paid'])) ?></span></td></tr>
    <?php endforeach; if (!$R['rows']) echo '<tr><td class="muted">' . e(t('none')) . '</td></tr>'; ?></table></div>
    <p class="muted small"><?= e(t('sr_note')) ?> (<?= e(t('sr_late')) ?> &gt; <span class="ltr"><?= e($R['limit']) ?></span>)</p>
    <?php
    return;
}
$thisMonth = date('Y-m');
$paidMap = array_column(rows('SELECT staff_id, SUM(amount) amt FROM staff_payments WHERE creche_id=? AND period=? GROUP BY staff_id', [cid(), $thisMonth]), 'amt', 'staff_id');
$list = rows('SELECT s.*, u.email login FROM staff s LEFT JOIN users u ON u.staff_id=s.id AND u.creche_id=s.creche_id WHERE s.creche_id=? ORDER BY s.status, s.full_name', [cid()]);
$total = array_sum(array_map(fn($r) => $r['status'] === 'active' ? $r['salary'] : 0, $list));
?>
<div class="row between"><h1><?= e(t('staff')) ?> <span class="muted">(<?= count($list) ?>)</span></h1><div class="row"><a class="btn" target="_blank" href="<?= e(url('card', ['all' => 'staff'])) ?>">🪪 <?= e(rx('Imprimer toutes les cartes', 'طباعة كل البطاقات', 'Print all cards')) ?></a><a class="btn" href="<?= e(url('staff', ['a' => 'recap'])) ?>"><?= e(t('sr_btn')) ?></a><a class="btn primary" href="<?= e(url('users')) ?>#nouveau">+ <?= e(t('add')) ?></a></div></div>
<p class="muted"><?= e(t('total_salaries')) ?> : <strong><?= e(money($total)) ?></strong></p>
<p><input type="search" placeholder="<?= e(t('search')) ?>" data-live=".cards > .card" data-none="<?= e(t('live_none')) ?>" autocomplete="off"></p>
<div class="cards">
<?php foreach ($list as $s): ?>
  <div class="card kid <?= $s['status'] === 'left' ? 'dim' : '' ?>">
    <h3><?= e($s['full_name']) ?></h3>
    <div><span class="tag"><?= e($s['job'] ?: '—') ?></span> <?= $s['section'] ? '<span class="tag">' . e($s['section']) . '</span>' : '' ?></div>
    <div class="muted ltr"><?= e($s['phone']) ?></div>
    <div class="muted small"><?= $s['login'] ? '🔑 <span class="ltr">' . e($s['login']) . '</span>' : e(rx('Pas d\'accès', 'بدون حساب', 'No login')) . ' · <a href="' . e(url('users', ['staff' => $s['id']])) . '#nouveau">' . e(rx('Créer l\'accès', 'إنشاء الحساب', 'Create login')) . '</a>' ?></div>
    <div><?= e(t('salary')) ?> : <strong><?= e(money($s['salary'])) ?></strong></div>
    <?php $sp = (float)($paidMap[$s['id']] ?? 0); ?>
    <div><span class="tag <?= $sp >= $s['salary'] && $s['salary'] > 0 ? 'ok' : 'bad' ?>"><?= e($sp >= $s['salary'] && $s['salary'] > 0 ? t('salary_paid') : t('salary_unpaid')) ?> · <?= e($thisMonth) ?></span></div>
    <div class="row wrap top-gap"><a class="btn small primary" href="<?= e(url('staff', ['a' => 'pay', 'id' => $s['id']])) ?>"><?= e(t('pay_salary')) ?></a>
      <a class="btn small" href="<?= e(url('staff', ['a' => 'form', 'id' => $s['id']])) ?>"><?= e(t('edit')) ?></a>
      <a class="btn small" target="_blank" href="<?= e(url('card', ['staff' => $s['id']])) ?>">🪪</a></div>
  </div>
<?php endforeach; ?>
</div>
