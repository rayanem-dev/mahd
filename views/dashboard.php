<?php
if (is_post() && post('act') === 'save_menu') {
    q('INSERT INTO menus (creche_id,day,lunch,snack,notes) VALUES (?,CURDATE(),?,?,?) ON DUPLICATE KEY UPDATE lunch=VALUES(lunch), snack=VALUES(snack), notes=VALUES(notes)',
        [cid(), post('lunch') ?: null, post('snack') ?: null, post('notes') ?: null]);
    flash(t('saved'));
    redirect(url('dashboard'));
}
ensure_birthday_messages();
$today = date('Y-m-d');
$period = date('Y-m');
$active = (int)val('SELECT COUNT(*) FROM children WHERE creche_id=? AND status="active"', [cid()]);
$present = (int)val('SELECT COUNT(*) FROM attendance WHERE creche_id=? AND day=? AND check_in IS NOT NULL', [cid(), $today]);
$stillHere = (int)val('SELECT COUNT(*) FROM attendance WHERE creche_id=? AND day=? AND check_in IS NOT NULL AND check_out IS NULL', [cid(), $today]);
$due = (float)val('SELECT COALESCE(SUM(monthly_fee),0) FROM children WHERE creche_id=? AND status="active" AND enroll_date<=LAST_DAY(?)', [cid(), $today]);
$collected = (float)val('SELECT COALESCE(SUM(amount),0) FROM payments WHERE creche_id=? AND period=?', [cid(), $period]);
$unpaidKids = rows('SELECT c.id, c.first_name, c.last_name, c.monthly_fee, COALESCE((SELECT SUM(amount) FROM payments p WHERE p.child_id=c.id AND p.period=?),0) paid
                    FROM children c WHERE c.creche_id=? AND c.status="active" AND c.monthly_fee>0 AND c.enroll_date<=LAST_DAY(?) HAVING paid < c.monthly_fee ORDER BY c.reg_no', [$period, cid(), $today]);
$notPicked = rows('SELECT c.first_name, c.last_name, a.check_in FROM attendance a JOIN children c ON c.id=a.child_id WHERE a.creche_id=? AND a.day=? AND a.check_in IS NOT NULL AND a.check_out IS NULL', [cid(), $today]);
$birthdays = rows('SELECT first_name, last_name, DAY(birth_date) d FROM children WHERE creche_id=? AND status="active" AND MONTH(birth_date)=MONTH(?) ORDER BY d', [cid(), $today]);
$staffCount = (int)val('SELECT COUNT(*) FROM staff WHERE creche_id=? AND status="active"', [cid()]);
$closing = substr(creche()['close_time'], 0, 5);
?>
<h1><?= e(t('welcome')) ?> <?= e(user()['name']) ?></h1>
<div class="stats">
  <div class="stat g"><b><?= $present ?>/<?= $active ?></b><?= e(t('present_today')) ?></div>
  <div class="stat"><b><?= e(money($collected)) ?></b><?= e(t('collected_month')) ?></div>
  <div class="stat r"><b><?= count($unpaidKids) ?></b><?= e(t('unpaid_month')) ?></div>
  <div class="stat"><b><?= $active ?></b><?= e(t('active_children')) ?></div>
  <div class="stat"><b><?= $staffCount ?></b><?= e(t('staff')) ?></div>
  <div class="stat"><b><?= e(money(max(0, $due - $collected))) ?></b><?= e(t('to_collect')) ?></div>
</div>
<div class="grid2">
  <div class="card"><h3>⚠️ <?= e(t('alerts')) ?></h3>
    <?php foreach ($notPicked as $n): ?><div class="line">🕘 <?= e($n['first_name'] . ' ' . $n['last_name']) ?> — <?= e(t('not_picked')) ?> <span class="muted ltr">(<?= e(substr($n['check_in'], 0, 5)) ?>)</span></div><?php endforeach; ?>
    <?php foreach (array_slice($unpaidKids, 0, 6) as $u): ?><div class="line">💰 <?= e($u['first_name'] . ' ' . $u['last_name']) ?> — <?= e(money($u['monthly_fee'] - $u['paid'])) ?></div><?php endforeach; ?>
    <?php if (!$notPicked && !$unpaidKids) echo '<p class="muted">' . e(t('no_alerts')) . '</p>'; ?>
    <a class="btn small" href="<?= e(url('payments')) ?>"><?= e(t('payments')) ?></a>
  </div>
  <div class="card"><h3>🎂 <?= e(t('birthdays')) ?></h3>
    <?php foreach ($birthdays as $b): ?><div class="line"><?= (int)$b['d'] ?> — <?= e($b['first_name'] . ' ' . $b['last_name']) ?></div><?php endforeach; if (!$birthdays) echo '<p class="muted">' . e(t('none')) . '</p>'; ?>
  </div>
</div>

<?php
/* ---- Priorité 2 : capacité, ratio, menu, alertes médicales, vaccins ---- */
$secNames = array_filter(array_map('trim', explode(',', (string)setting('sections', ''))));
$caps = array_column(rows('SELECT name, capacity FROM section_capacity WHERE creche_id=?', [cid()]), 'capacity', 'name');
$occ = array_column(rows('SELECT section, COUNT(*) n FROM children WHERE creche_id=? AND status="active" GROUP BY section', [cid()]), 'n', 'section');
$childrenHere = (int)val('SELECT COUNT(*) FROM attendance WHERE creche_id=? AND day=? AND check_in IS NOT NULL AND check_out IS NULL', [cid(), $today]);
$educatorsHere = (int)val('SELECT COUNT(*) FROM staff_attendance sa JOIN staff s ON s.id=sa.staff_id WHERE sa.creche_id=? AND sa.day=? AND sa.check_in IS NOT NULL AND sa.check_out IS NULL AND s.is_educator=1', [cid(), $today]);
$ratioMax = max(1, (int)setting('ratio_max', 6));
$ratioBad = $childrenHere > 0 && $childrenHere > $educatorsHere * $ratioMax;
$menu = row('SELECT * FROM menus WHERE creche_id=? AND day=?', [cid(), $today]);
$presentToday = (int)val('SELECT COUNT(*) FROM attendance WHERE creche_id=? AND day=? AND check_in IS NOT NULL', [cid(), $today]);
$medical = rows('SELECT c.first_name, c.last_name, c.allergies, c.medical_notes FROM attendance a JOIN children c ON c.id=a.child_id
                 WHERE a.creche_id=? AND a.day=? AND a.check_in IS NOT NULL AND (c.allergies IS NOT NULL OR c.medical_notes IS NOT NULL)', [cid(), $today]);
$vacLate = rows('SELECT v.name, v.due_on, c.id cid2, c.first_name, c.last_name FROM vaccinations v JOIN children c ON c.id=v.child_id
                 WHERE v.creche_id=? AND v.done_on IS NULL AND v.due_on < CURDATE() AND c.status="active" ORDER BY v.due_on LIMIT 6', [cid()]);
$pend = pending_count();
?>
<?php if ($ratioBad): ?><div class="alert err">👩‍🏫 <?= e(t('ratio_alert')) ?> (<?= $childrenHere ?> / <?= $educatorsHere ?> × <?= $ratioMax ?>)</div><?php endif; ?>
<?php if ($pend): ?><div class="alert warn">💬 <a href="<?= e(url('messages', ['tab' => 'queue'])) ?>"><?= $pend ?> <?= e(t('queued')) ?> →</a></div><?php endif; ?>
<div class="grid2">
  <div class="card"><h3>🍽 <?= e(t('menu_today')) ?></h3>
    <?php if ($menu): ?><p><strong><?= e(t('lunch')) ?> :</strong> <?= e($menu['lunch'] ?: '—') ?><br><strong><?= e(t('snack')) ?> :</strong> <?= e($menu['snack'] ?: '—') ?><?= $menu['notes'] ? '<br><span class="muted">' . e($menu['notes']) . '</span>' : '' ?><br><span class="tag"><?= $presentToday ?> <?= e(t('portions')) ?></span></p><?php endif; ?>
    <form method="post" class="menu-form"><?= csrf_field() ?><input type="hidden" name="act" value="save_menu">
      <input name="lunch" placeholder="<?= e(t('lunch')) ?>" value="<?= e($menu['lunch'] ?? '') ?>"><input name="snack" placeholder="<?= e(t('snack')) ?>" value="<?= e($menu['snack'] ?? '') ?>">
      <input name="notes" placeholder="<?= e(t('notes')) ?>" value="<?= e($menu['notes'] ?? '') ?>"><button class="btn small primary"><?= e(t('save_menu')) ?></button></form>
  </div>
  <div class="card"><h3>🏫 <?= e(t('sections_cap')) ?></h3>
    <?php foreach ($secNames as $sn): $n = (int)($occ[$sn] ?? 0); $cap = (int)($caps[$sn] ?? 0); $pc = $cap > 0 ? min(100, round($n / $cap * 100)) : 0; ?>
      <div class="row between"><span><?= e($sn) ?></span><span class="muted"><bdi dir="ltr"><?= $n ?><?= $cap > 0 ? ' / ' . $cap : '' ?></bdi></span></div>
      <div class="bar"><i style="width:<?= $pc ?>%;background:<?= $cap > 0 && $n >= $cap ? 'var(--bad)' : 'var(--ok)' ?>"></i></div>
    <?php endforeach; if (!$secNames) echo '<p class="muted">' . e(t('none')) . '</p>'; ?>
  </div>
  <div class="card"><h3>💊 <?= e(t('medical_today')) ?></h3>
    <?php foreach ($medical as $m): ?><div class="line"><?= e($m['first_name'] . ' ' . $m['last_name']) ?> — <span class="tag bad"><?= e(trim(($m['allergies'] ?: '') . ' ' . ($m['medical_notes'] ?: ''))) ?></span></div><?php endforeach; if (!$medical) echo '<p class="muted">' . e(t('none')) . '</p>'; ?>
  </div>
  <div class="card"><h3>💉 <?= e(t('vaccines_due')) ?></h3>
    <?php foreach ($vacLate as $v): ?><div class="line"><a href="<?= e(url('children', ['a' => 'file', 'id' => $v['cid2']])) ?>"><?= e($v['first_name'] . ' ' . $v['last_name']) ?></a> — <?= e($v['name']) ?> <span class="tag bad"><?= e($v['due_on']) ?></span></div><?php endforeach; if (!$vacLate) echo '<p class="muted">' . e(t('none')) . '</p>'; ?>
  </div>
</div>
