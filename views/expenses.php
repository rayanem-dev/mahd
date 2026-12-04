<?php
/* Dépenses : paie du personnel (lue dans Personnel) + autres dépenses, catégories, pièces jointes, récurrentes, résultat. Réservé à la finance. */
require_perm('finance');
$cid = cid(); $isDir = in_array(user()['role'] ?? '', ['director', 'super'], true) || has_perm('finance');
ex_ensure($cid); ex_generate($cid);
$month = preg_match('/^\d{4}-\d{2}$/', $_GET['m'] ?? '') ? $_GET['m'] : date('Y-m');
$a = $_GET['a'] ?? 'list';
$cats = ex_cats($cid); $catIds = array_map(fn($c) => (int)$c['id'], $cats);
$method = fn($m) => array_key_exists($m, ex_methods()) ? $m : 'cash';
$catOf = fn($v) => in_array((int)$v, $catIds, true) ? (int)$v : null;
$back = fn(array $x = []) => redirect(url('expenses', $x + ['m' => $month]));

if (is_post()) {
    $act = post('act'); $id = (int)($_POST['id'] ?? 0);
    if ($act === 'save') {
        $amount = round((float)str_replace(',', '.', post('amount')), 2); $date = post('spent_on');
        if ($amount <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) { flash(t('amount') . ' ?', 'err'); $back(); }
        $newCat = mb_substr(post('new_cat'), 0, 80); $catId = $catOf(post('category_id'));
        if ($newCat !== '') { q('INSERT IGNORE INTO expense_categories (creche_id,name,sort) VALUES (?,?,?)', [$cid, $newCat, 99]); $catId = (int)val('SELECT id FROM expense_categories WHERE creche_id=? AND name=?', [$cid, $newCat]); }
        $old = $id ? row('SELECT * FROM expenses WHERE id=? AND creche_id=?', [$id, $cid]) : null;
        if ($id && !$old) { http_response_code(404); exit('404'); }
        [$fn, $ext, $err] = ex_store_file($_FILES['file'] ?? [], $cid);
        if ($err) flash(ex_file_error($err), 'err');
        $sup = mb_substr(post('supplier'), 0, 150) ?: null; $note = mb_substr(post('note'), 0, 255) ?: null;
        if ($old) {
            if ($fn) { ex_drop_file($cid, $old['attachment'], $old['attach_ext']); } else { $fn = $old['attachment']; $ext = $old['attach_ext']; }
            q('UPDATE expenses SET category_id=?,spent_on=?,amount=?,supplier=?,note=?,method=?,attachment=?,attach_ext=? WHERE id=? AND creche_id=?', [$catId, $date, $amount, $sup, $note, $method(post('method')), $fn, $ext, $id, $cid]);
            act_log('expense.update', 'expense', $id, ($sup ?: $note ?: '') . ' ' . $amount);
        } else {
            q('INSERT INTO expenses (creche_id,category_id,spent_on,amount,supplier,note,method,attachment,attach_ext,created_by) VALUES (?,?,?,?,?,?,?,?,?,?)', [$cid, $catId, $date, $amount, $sup, $note, $method(post('method')), $fn, $ext, user()['id'] ?? null]);
            $id = (int)db()->lastInsertId(); act_log('expense.create', 'expense', $id, ($sup ?: $note ?: '') . ' ' . $amount);
            if (isset($_POST['repeat'])) {
                q('INSERT INTO expense_recurring (creche_id,category_id,amount,supplier,note,method,day_of_month,start_month,last_period) VALUES (?,?,?,?,?,?,?,?,?)',
                    [$cid, $catId, $amount, $sup, $note, $method(post('method')), (int)date('j', strtotime($date)), date('Y-m', strtotime($date . ' +1 month')), substr($date, 0, 7)]);
            }
        }
        flash(t('saved')); $back();
    }
    if ($act === 'delete' && $id) {
        $old = row('SELECT * FROM expenses WHERE id=? AND creche_id=?', [$id, $cid]);
        if ($old) { ex_drop_file($cid, $old['attachment'], $old['attach_ext']); q('DELETE FROM expenses WHERE id=? AND creche_id=?', [$id, $cid]); act_log('expense.delete', 'expense', $id, ($old['supplier'] ?: $old['note'] ?: '') . ' ' . $old['amount']); flash(t('deleted')); }
        $back();
    }
    if ($act === 'sal_pay') {   // paiement de salaires depuis la liste (même table que Personnel)
        $d = preg_match('/^\d{4}-\d{2}-\d{2}$/', post('paid_at')) ? post('paid_at') : date('Y-m-d'); $meth = $method(post('method')); $n = 0; $pay = (string)($_POST['pay'] ?? '');
        if ($pay === 'all') { foreach (ex_salary_due($cid, $month) as $r) if ($r['rest'] > 0) $n += ex_salary_pay($cid, $r['id'], $month, $r['rest'], $meth, $d) ? 1 : 0; }
        elseif (ctype_digit($pay)) { $amt = round((float)str_replace(',', '.', (string)($_POST['amt'][$pay] ?? '')), 2); $n += ex_salary_pay($cid, (int)$pay, $month, $amt, $meth, $d) ? 1 : 0; }
        elseif (preg_match('/^(\d+)\|(\d{4}-\d{2})$/', (string)($_POST['arr'] ?? ''), $mm)) {   // retard : on règle le reste calculé côté serveur
            foreach (ex_salary_arrears($cid, $month) as $r) if ($r['id'] === (int)$mm[1] && $r['period'] === $mm[2]) $n += ex_salary_pay($cid, $r['id'], $r['period'], $r['rest'], $meth, $d) ? 1 : 0;
        }
        flash($n ? t('saved') : t('amount') . ' ?', $n ? 'ok' : 'err'); $back(['a' => 'salaries']);
    }
    if ($act === 'rec_toggle' && $id) { q('UPDATE expense_recurring SET active=1-active WHERE id=? AND creche_id=?', [$id, $cid]); $back(); }
    if ($act === 'rec_delete' && $id) { q('DELETE FROM expense_recurring WHERE id=? AND creche_id=?', [$id, $cid]); q('UPDATE expenses SET recurring_id=NULL WHERE recurring_id=? AND creche_id=?', [$id, $cid]); $back(); }
    if ($act === 'cat_add' && post('name') !== '') { q('INSERT IGNORE INTO expense_categories (creche_id,name,sort) VALUES (?,?,?)', [$cid, mb_substr(post('name'), 0, 80), 99]); flash(t('saved')); $back(); }
    if ($act === 'cat_rename' && $id && post('name') !== '') { try { q('UPDATE expense_categories SET name=? WHERE id=? AND creche_id=?', [mb_substr(post('name'), 0, 80), $id, $cid]); flash(t('saved')); } catch (Throwable $e) { flash(t('name') . ' ?', 'err'); } $back(); }
    if ($act === 'cat_delete' && $id) {   // les lignes gardent leur montant, elles passent « sans catégorie »
        q('UPDATE expenses SET category_id=NULL WHERE category_id=? AND creche_id=?', [$id, $cid]); q('UPDATE expense_recurring SET category_id=NULL WHERE category_id=? AND creche_id=?', [$id, $cid]);
        q('DELETE FROM expense_categories WHERE id=? AND creche_id=?', [$id, $cid]); flash(t('deleted')); $back();
    }
}

$from = $month . '-01'; $to = date('Y-m-t', strtotime($from));
$catName = []; foreach ($cats as $c) $catName[(int)$c['id']] = $c['name'];
$lines = rows('SELECT * FROM expenses WHERE creche_id=? AND spent_on BETWEEN ? AND ? ORDER BY spent_on DESC, id DESC', [$cid, $from, $to]);
$paid = rows('SELECT sp.*, s.full_name FROM staff_payments sp JOIN staff s ON s.id=sp.staff_id AND s.creche_id=sp.creche_id WHERE sp.creche_id=? AND sp.paid_at BETWEEN ? AND ? ORDER BY sp.paid_at DESC', [$cid, $from, $to]);
$tot = ex_month($cid, $month); $sym = setting('currency_label', 'DA');
$byCat = []; foreach ($lines as $l) { $k = $l['category_id'] ? ($catName[(int)$l['category_id']] ?? '—') : rx('Sans catégorie', 'بدون فئة', 'Uncategorised'); $byCat[$k] = ($byCat[$k] ?? 0) + (float)$l['amount']; }
$parts = []; if ($tot['salaries'] > 0) $parts[] = [rx('Salaires', 'الرواتب', 'Salaries'), $tot['salaries']]; foreach ($byCat as $k => $v) $parts[] = [$k, $v];
$edit = ($a === 'edit' && ($id = (int)($_GET['id'] ?? 0))) ? row('SELECT * FROM expenses WHERE id=? AND creche_id=?', [$id, $cid]) : null;
$label = date('m/Y', strtotime($from));

if ($a === 'xlsx') {
    $b = new XlsxBook(); $s = $b->sheet(rx('Dépenses', 'المصاريف', 'Expenses'), ['rtl' => lang() === 'ar', 'footer' => 'Mahd']);
    $s->title(rx('Dépenses', 'المصاريف', 'Expenses') . ' — ' . $label, 6)->blank();
    $s->header([t('date'), rx('Catégorie', 'الفئة', 'Category'), rx('Fournisseur / bénéficiaire', 'المورد / المستفيد', 'Supplier / payee'), rx('Note', 'ملاحظة', 'Note'), t('method'), t('amount') . ' (' . $sym . ')'], [14, 24, 28, 30, 14, 18]);
    foreach ($paid as $p) $s->row([$p['paid_at'], rx('Salaires', 'الرواتب', 'Salaries'), $p['full_name'], $p['period'], ex_methods()[$p['method']] ?? $p['method'], (float)$p['amount']], ['t', 't', 't', 't', 't', 'm']);
    foreach ($lines as $l) $s->row([$l['spent_on'], $l['category_id'] ? ($catName[(int)$l['category_id']] ?? '') : '', (string)$l['supplier'], (string)$l['note'], ex_methods()[$l['method']] ?? $l['method'], (float)$l['amount']], ['t', 't', 't', 't', 't', 'm']);
    $s->total([t('total'), '', '', '', '', $tot['out']], ['t', 't', 't', 't', 't', 'm']);
    $b->download('depenses-' . $month . '.xlsx');
}
if ($a === 'print') {
    doc_open(rx('Dépenses', 'المصاريف', 'Expenses'), $label . ' — ' . ($GLOBALS['creche']['name'] ?? ''));
    doc_kpis([[rx('Recettes', 'الإيرادات', 'Revenue'), money($tot['in'], true), 'ok'], [rx('Salaires', 'الرواتب', 'Salaries'), money($tot['salaries'], true), ''], [rx('Autres dépenses', 'مصاريف أخرى', 'Other expenses'), money($tot['other'], true), ''], [rx('Résultat', 'النتيجة', 'Result'), money($tot['result'], true), $tot['result'] >= 0 ? 'ok' : 'bad']]);
    $rowsP = []; foreach ($paid as $p) $rowsP[] = [$p['paid_at'], rx('Salaires', 'الرواتب', 'Salaries'), $p['full_name'], money($p['amount'], true)];
    foreach ($lines as $l) $rowsP[] = [$l['spent_on'], $l['category_id'] ? ($catName[(int)$l['category_id']] ?? '') : '', trim($l['supplier'] . ' ' . $l['note']), money($l['amount'], true)];
    doc_table([t('date'), rx('Catégorie', 'الفئة', 'Category'), rx('Détail', 'التفاصيل', 'Detail'), t('amount')], $rowsP, ['l', 'l', 'l', 'n'], [t('total'), '', '', money($tot['out'], true)]);
    doc_close();
}

/* 6 derniers mois : dépenses (barres) face aux recettes (trait) */
$bars = []; $tg = [];
for ($i = 5; $i >= 0; $i--) { $m = date('Y-m', strtotime($from . " -$i month")); $x = ex_month($cid, $m); $bars[] = [date('m/y', strtotime($m . '-01')), $x['out'], $m === $month]; $tg[] = $x['in']; }
$ratio = $tot['in'] > 0 ? $tot['out'] / $tot['in'] * 100 : ($tot['out'] > 0 ? 100 : 0);
$recs = rows('SELECT * FROM expense_recurring WHERE creche_id=? ORDER BY id', [$cid]);
$prev = date('Y-m', strtotime($from . ' -1 month')); $next = date('Y-m', strtotime($from . ' +1 month'));
$e0 = $edit ?: ['id' => 0, 'category_id' => null, 'spent_on' => min($to, max($from, date('Y-m-d'))), 'amount' => '', 'supplier' => '', 'note' => '', 'method' => 'cash', 'attachment' => null, 'attach_ext' => null];
?>
<div class="row" style="justify-content:space-between;align-items:center"><h1>💸 <?= e(rx('Dépenses', 'المصاريف', 'Expenses')) ?></h1>
  <div class="row"><a class="btn" href="<?= e(url('expenses', ['m' => $prev])) ?>">‹</a><b><?= e($label) ?></b><a class="btn" href="<?= e(url('expenses', ['m' => $next])) ?>">›</a>
  <a class="btn" href="<?= e(url('expenses', ['a' => 'xlsx', 'm' => $month])) ?>">⬇ Excel</a><a class="btn" target="_blank" href="<?= e(url('expenses', ['a' => 'print', 'm' => $month])) ?>">🖨 <?= e(t('print')) ?></a></div></div>

<div class="dv-kpis">
  <div class="dv-k ok"><i>💰</i><b><?= money($tot['in']) ?></b><span><?= e(rx('Recettes', 'الإيرادات', 'Revenue')) ?></span></div>
  <div class="dv-k"><i>👩‍🏫</i><b><?= money($tot['salaries']) ?></b><span><?= e(rx('Salaires', 'الرواتب', 'Salaries')) ?></span></div>
  <div class="dv-k"><i>🧾</i><b><?= money($tot['other']) ?></b><span><?= e(rx('Autres dépenses', 'مصاريف أخرى', 'Other expenses')) ?></span></div>
  <div class="dv-k <?= $tot['result'] >= 0 ? 'ok' : 'bad' ?>"><i>⚖️</i><b><?= money($tot['result']) ?></b><span><?= e(rx('Résultat du mois', 'نتيجة الشهر', 'Month result')) ?></span></div>
</div>
<div class="grid2">
  <div class="card"><?= dv_ring(min(100, $ratio), round($ratio) . '%', rx('Dépenses / recettes', 'المصاريف / الإيرادات', 'Expenses / revenue'), money($tot['out'], true) . ' / ' . money($tot['in'], true), $ratio <= 80 ? 'ok' : ($ratio <= 100 ? 'warn' : 'bad')) ?></div>
  <div class="card"><h3>📊 <?= e(rx('6 mois : dépenses (barres) et recettes (trait)', '6 أشهر: المصاريف (أعمدة) والإيرادات (خط)', '6 months: expenses (bars) and revenue (line)')) ?></h3><?= dv_bars($bars, $tg, ' ' . $sym) ?></div>
  <div class="card"><h3>🍩 <?= e(rx('Répartition du mois', 'توزيع الشهر', 'Month breakdown')) ?></h3><?= $parts ? dv_donut($parts, '') : '<p class="muted">—</p>' ?></div>
</div>

<details class="card"><summary><b>💵 <?= e(t('pay_salary')) ?></b> <span class="muted">— <?= e(rx('même page que Personnel', 'نفس صفحة الموظفين', 'same page as Staff')) ?></span></summary>
<div class="row wrap"><?php foreach (rows("SELECT id, full_name FROM staff WHERE creche_id=? AND status='active' ORDER BY full_name", [$cid]) as $sx): ?><a class="btn sm" href="<?= e(url('staff', ['a' => 'pay', 'id' => (int)$sx['id'], 'from' => 'expenses'])) ?>"><?= e($sx['full_name']) ?></a><?php endforeach; ?></div></details>

<?php if ($a === 'salaries'):
  $due = ex_salary_due($cid, $month); $arr = ex_salary_arrears($cid, $month); $restAll = array_sum(array_column($due, 'rest')); ?>
<form method="post" class="card" id="exform"><?= csrf_field() ?><input type="hidden" name="act" value="sal_pay">
  <h3>💵 <?= e(rx('Salaires du personnel', 'رواتب الموظفين', 'Staff salaries')) ?> — <?= e($label) ?></h3>
  <div class="row wrap"><label><?= e(t('date')) ?> <input type="date" name="paid_at" value="<?= e(date('Y-m-d')) ?>"></label>
    <label><?= e(t('method')) ?> <select name="method"><?php foreach (ex_methods() as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?></select></label>
    <?php if ($restAll > 0): ?><button class="btn primary" name="pay" value="all" data-confirm="<?= e(rx('Payer tous les restes dus de ce mois ?', 'دفع كل المتبقي لهذا الشهر؟', 'Pay every remaining amount for this month?')) ?>">✔ <?= e(rx('Tout payer', 'دفع الكل', 'Pay all')) ?> (<?= money($restAll, true) ?>)</button><?php endif; ?></div>
  <div class="tablewrap"><table><thead><tr><th><?= e(t('full_name')) ?></th><th><?= e(t('salary')) ?></th><th><?= e(rx('Déjà payé', 'المدفوع', 'Paid')) ?></th><th><?= e(rx('Reste dû', 'المتبقي', 'Remaining')) ?></th><th><?= e(t('amount')) ?></th><th></th></tr></thead><tbody>
  <?php foreach ($due as $r): ?><tr><td><?= e($r['name']) ?><br><span class="muted small"><?= e($r['job']) ?></span></td>
    <?php if ($r['salary'] <= 0): ?><td colspan="4" class="muted"><?= e(rx('Salaire non défini', 'الراتب غير محدد', 'Salary not set')) ?></td><td><a class="btn sm" href="<?= e(url('staff', ['a' => 'form', 'id' => $r['id']])) ?>">✏️</a></td>
    <?php elseif ($r['rest'] <= 0): ?><td><?= money($r['salary']) ?></td><td><?= money($r['paid']) ?></td><td colspan="2"><span class="tag ok">✓ <?= e(rx('payé', 'مدفوع', 'paid')) ?></span></td><td><a class="btn sm" href="<?= e(url('staff', ['a' => 'pay', 'id' => $r['id'], 'from' => 'expenses'])) ?>">↗</a></td>
    <?php else: ?><td><?= money($r['salary']) ?></td><td><?= money($r['paid']) ?></td><td><b><?= money($r['rest']) ?></b></td><td><input type="number" step="0.01" min="0.01" name="amt[<?= (int)$r['id'] ?>]" value="<?= e($r['rest']) ?>" style="width:7.5em"></td><td><button class="btn sm primary" name="pay" value="<?= (int)$r['id'] ?>"><?= e(rx('Payer', 'دفع', 'Pay')) ?></button></td><?php endif; ?></tr>
  <?php endforeach; if (!$due): ?><tr><td colspan="6" class="muted">—</td></tr><?php endif; ?></tbody></table></div>
  <?php if ($arr): ?><h3>⏳ <?= e(rx('Mois précédents non soldés', 'أشهر سابقة غير مسددة', 'Previous months not settled')) ?></h3>
  <div class="tablewrap"><table><tbody><?php foreach ($arr as $r): ?><tr><td><?= e($r['name']) ?></td><td><?= e($r['period']) ?></td><td><b><?= money($r['rest']) ?></b></td><td><button class="btn sm" name="arr" value="<?= (int)$r['id'] ?>|<?= e($r['period']) ?>"><?= e(rx('Régler', 'تسوية', 'Settle')) ?></button></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
  <p class="muted small"><?= e(rx('Mêmes données que la page Personnel : un paiement saisi ici y apparaît aussi.', 'نفس بيانات صفحة الموظفين: أي دفعة هنا تظهر هناك.', 'Same data as the Staff page: a payment entered here shows there too.')) ?> <a href="<?= e(url('expenses', ['m' => $month])) ?>">← <?= e(rx('Autre dépense', 'مصروف آخر', 'Other expense')) ?></a></p>
</form>
<?php else: ?>
<form method="post" enctype="multipart/form-data" class="card grid2" id="exform"><?= csrf_field() ?><input type="hidden" name="act" value="save"><input type="hidden" name="id" value="<?= (int)$e0['id'] ?>">
  <h3 class="span2"><?= e($edit ? t('edit') : rx('Ajouter une dépense', 'إضافة مصروف', 'Add an expense')) ?></h3>
  <label><?= e(t('date')) ?><input type="date" name="spent_on" value="<?= e($e0['spent_on']) ?>" required></label>
  <label><?= e(t('amount')) ?> (<?= e($sym) ?>)<input type="number" step="0.01" min="0.01" name="amount" value="<?= e($e0['amount']) ?>" required></label>
  <label><?= e(rx('Catégorie', 'الفئة', 'Category')) ?><select name="category_id" data-goto-value="__sal" data-goto="<?= e(url('expenses', ['a' => 'salaries', 'm' => $month])) ?>"><option value="">—</option><option value="__sal">💵 <?= e(rx('Salaires du personnel', 'رواتب الموظفين', 'Staff salaries')) ?></option><?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)$e0['category_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></label>
  <label><?= e(rx('…ou nouvelle catégorie', '…أو فئة جديدة', '…or new category')) ?><input name="new_cat" maxlength="80"></label>
  <label><?= e(rx('Fournisseur / bénéficiaire', 'المورد / المستفيد', 'Supplier / payee')) ?><input name="supplier" maxlength="150" value="<?= e($e0['supplier']) ?>"></label>
  <label><?= e(t('method')) ?><select name="method"><?php foreach (ex_methods() as $k => $v): ?><option value="<?= e($k) ?>" <?= $e0['method'] === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></label>
  <label class="span2"><?= e(rx('Note', 'ملاحظة', 'Note')) ?><input name="note" maxlength="255" value="<?= e($e0['note']) ?>"></label>
  <label class="span2"><?= e(rx('Pièce jointe (photo de la facture ou PDF, 5 Mo max)', 'المرفق (صورة الفاتورة أو PDF، 5 م.ب)', 'Attachment (invoice photo or PDF, 5 MB max)')) ?><input type="file" name="file" accept="image/*,application/pdf" capture="environment"></label>
  <?php if (!$edit): ?><label class="check span2"><input type="checkbox" name="repeat"> <?= e(rx('Répéter chaque mois (loyer, abonnement…)', 'تكرار كل شهر (إيجار، اشتراك…)', 'Repeat every month (rent, subscription…)')) ?></label><?php endif; ?>
  <div class="span2 row"><button class="btn primary"><?= e(t('save')) ?></button><?php if ($edit): ?><a class="btn" href="<?= e(url('expenses', ['m' => $month])) ?>"><?= e(t('cancel')) ?></a><?php endif; ?></div>
</form>
<?php endif; ?>

<?php $oth = rows('SELECT sp.paid_at, sp.amount, s.full_name FROM staff_payments sp JOIN staff s ON s.id=sp.staff_id AND s.creche_id=sp.creche_id WHERE sp.creche_id=? AND sp.period=? AND sp.paid_at NOT BETWEEN ? AND ?', [$cid, $month, $from, $to]); ?>
<p class="muted small">ℹ️ <?= e(rx('Un salaire apparaît au mois de sa date de paiement (pas de la période payée).', 'يظهر الراتب في شهر تاريخ الدفع (وليس شهر الفترة المدفوعة).', 'A salary appears in the month of its payment date (not the period paid).')) ?>
<?php foreach ($oth as $o): ?><br>↪ <?= e($o['full_name']) ?> — <?= money($o['amount']) ?> <?= e(rx('payé le', 'دُفع في', 'paid on')) ?> <a href="<?= e(url('expenses', ['m' => substr($o['paid_at'], 0, 7)])) ?>"><?= e($o['paid_at']) ?></a><?php endforeach; ?></p>
<div class="card"><h3><?= e(rx('Dépenses du mois', 'مصاريف الشهر', 'Month expenses')) ?> — <?= e($label) ?></h3>
<div class="tablewrap"><table><thead><tr><th><?= e(t('date')) ?></th><th><?= e(rx('Catégorie', 'الفئة', 'Category')) ?></th><th><?= e(rx('Détail', 'التفاصيل', 'Detail')) ?></th><th><?= e(t('amount')) ?></th><th></th></tr></thead><tbody>
<?php foreach ($paid as $p): ?><tr><td><?= e($p['paid_at']) ?></td><td><span class="chip">👩‍🏫 <?= e(rx('Salaires', 'الرواتب', 'Salaries')) ?></span></td><td><?= e($p['full_name']) ?> <span class="muted"><?= e($p['period']) ?></span></td><td><?= money($p['amount']) ?></td><td><a class="btn sm" href="<?= e(url('staff', ['a' => 'pay', 'id' => (int)$p['staff_id'], 'from' => 'expenses'])) ?>">↗</a></td></tr><?php endforeach; ?>
<?php foreach ($lines as $l): ?><tr><td><?= e($l['spent_on']) ?></td><td><?= e($l['category_id'] ? ($catName[(int)$l['category_id']] ?? '') : '—') ?></td>
  <td><?= e(trim($l['supplier'] . ' ' . $l['note'])) ?><?= $l['recurring_id'] ? ' <span class="muted">🔁</span>' : '' ?></td><td><?= money($l['amount']) ?></td>
  <td class="row"><?php if ($l['attachment']): ?><a class="btn sm" target="_blank" href="<?= e(url('expense_file', ['id' => (int)$l['id']])) ?>">📎</a><?php endif; ?>
    <a class="btn sm" href="<?= e(url('expenses', ['a' => 'edit', 'id' => (int)$l['id'], 'm' => $month])) ?>#exform">✏️</a>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?= (int)$l['id'] ?>"><button class="btn sm danger" data-confirm="<?= e(t('confirm_delete')) ?>">🗑</button></form></td></tr><?php endforeach; ?>
<?php if (!$paid && !$lines): ?><tr><td colspan="5" class="muted">—</td></tr><?php endif; ?>
</tbody><tfoot><tr><th colspan="3"><?= e(t('total')) ?></th><th><?= money($tot['out']) ?></th><th></th></tr></tfoot></table></div></div>

<?php if ($recs): ?><div class="card"><h3>🔁 <?= e(rx('Dépenses récurrentes', 'المصاريف المتكررة', 'Recurring expenses')) ?></h3>
<?php foreach ($recs as $r): ?><form method="post" class="row" style="justify-content:space-between"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
  <span><?= e($r['supplier'] ?: $r['note'] ?: ($catName[(int)$r['category_id']] ?? '—')) ?> — <b><?= money($r['amount']) ?></b> <span class="muted">(<?= e(rx('le', 'يوم', 'on day')) ?> <?= (int)$r['day_of_month'] ?>)</span></span>
  <span class="row"><button class="btn sm" name="act" value="rec_toggle"><?= e($r['active'] ? '⏸' : '▶') ?></button><button class="btn sm danger" name="act" value="rec_delete" data-confirm="<?= e(t('confirm_delete')) ?>">🗑</button></span></form><?php endforeach; ?></div><?php endif; ?>

<details class="card"><summary><b>🏷 <?= e(rx('Catégories', 'الفئات', 'Categories')) ?></b></summary>
<?php foreach ($cats as $c): ?><form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><input name="name" value="<?= e($c['name']) ?>" maxlength="80"><button class="btn sm" name="act" value="cat_rename">✔</button><button class="btn sm danger" name="act" value="cat_delete" data-confirm="<?= e(t('confirm_delete')) ?>">🗑</button></form><?php endforeach; ?>
<form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="act" value="cat_add"><input name="name" maxlength="80" placeholder="<?= e(rx('Nouvelle catégorie', 'فئة جديدة', 'New category')) ?>" required><button class="btn primary sm"><?= e(t('add')) ?></button></form></details>
