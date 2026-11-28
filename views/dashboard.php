<?php
$today = date('Y-m-d');
$period = date('Y-m');
$active = (int)val('SELECT COUNT(*) FROM children WHERE creche_id=? AND status="active"', [cid()]);
$present = (int)val('SELECT COUNT(*) FROM attendance WHERE creche_id=? AND day=? AND check_in IS NOT NULL', [cid(), $today]);
$stillHere = (int)val('SELECT COUNT(*) FROM attendance WHERE creche_id=? AND day=? AND check_out IS NULL', [cid(), $today]);
$due = (float)val('SELECT COALESCE(SUM(monthly_fee),0) FROM children WHERE creche_id=? AND status="active" AND enroll_date<=LAST_DAY(?)', [cid(), $today]);
$collected = (float)val('SELECT COALESCE(SUM(amount),0) FROM payments WHERE creche_id=? AND period=?', [cid(), $period]);
$unpaidKids = rows('SELECT c.id, c.first_name, c.last_name, c.monthly_fee, COALESCE((SELECT SUM(amount) FROM payments p WHERE p.child_id=c.id AND p.period=?),0) paid
                    FROM children c WHERE c.creche_id=? AND c.status="active" AND c.monthly_fee>0 AND c.enroll_date<=LAST_DAY(?) HAVING paid < c.monthly_fee ORDER BY c.reg_no', [$period, cid(), $today]);
$notPicked = rows('SELECT c.first_name, c.last_name, a.check_in FROM attendance a JOIN children c ON c.id=a.child_id WHERE a.creche_id=? AND a.day=? AND a.check_out IS NULL', [cid(), $today]);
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
