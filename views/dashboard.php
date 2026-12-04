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
$due = fee_due_for_period($period, cid());
$collected = (float)val('SELECT COALESCE(SUM(amount),0) FROM payments WHERE creche_id=? AND period=?', [cid(), $period]);
$unpaidKids = rows('SELECT c.id, c.first_name, c.last_name, c.monthly_fee, COALESCE((SELECT SUM(amount) FROM payments p WHERE p.child_id=c.id AND p.period=?),0) paid
                    FROM children c WHERE c.creche_id=? AND c.status="active" AND c.monthly_fee>0 AND c.enroll_date<=LAST_DAY(?) HAVING paid < c.monthly_fee ORDER BY c.reg_no', [$period, cid(), $today]);
$notPicked = rows('SELECT c.first_name, c.last_name, a.check_in FROM attendance a JOIN children c ON c.id=a.child_id WHERE a.creche_id=? AND a.day=? AND a.check_in IS NOT NULL AND a.check_out IS NULL', [cid(), $today]);
$birthdays = rows('SELECT first_name, last_name, DAY(birth_date) d FROM children WHERE creche_id=? AND status="active" AND MONTH(birth_date)=MONTH(?) ORDER BY d', [cid(), $today]);
$staffCount = (int)val('SELECT COUNT(*) FROM staff WHERE creche_id=? AND status="active"', [cid()]);
$closing = substr(creche()['close_time'], 0, 5);
$fin = has_perm('finance');
if (!$fin) $unpaidKids = [];   // les montants (encaissé, reste à encaisser, impayés) ne s'affichent qu'à la direction
?>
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
<?php
/* ---- Données des graphiques (toutes filtrées par crèche) ---- */
$days14 = [];
for ($i = 13; $i >= 0; $i--) $days14[date('Y-m-d', strtotime("-$i days"))] = 0;
foreach (rows('SELECT day, COUNT(*) n FROM attendance WHERE creche_id=? AND day>=? AND check_in IS NOT NULL GROUP BY day', [cid(), array_key_first($days14)]) as $r) if (isset($days14[$r['day']])) $days14[$r['day']] = (int)$r['n'];
$attBars = []; foreach ($days14 as $d => $n) $attBars[] = [date('j', strtotime($d)), $n, $d === $today];
$openDays = array_filter($days14, fn($n) => $n > 0); $attAvg = $openDays ? round(array_sum($openDays) / count($openDays), 1) : 0;
$months6 = []; for ($i = 5; $i >= 0; $i--) $months6[date('Y-m', strtotime(date('Y-m-01') . " -$i months"))] = 0.0;
foreach (rows('SELECT period, SUM(amount) s FROM payments WHERE creche_id=? AND period>=? GROUP BY period', [cid(), array_key_first($months6)]) as $r) if (isset($months6[$r['period']])) $months6[$r['period']] = (float)$r['s'];
$cashBars = []; $cashTargets = []; foreach ($months6 as $m => $v) { $cashBars[] = [substr($m, 5, 2) . '/' . substr($m, 2, 2), $v, $m === $period]; $cashTargets[] = $m === $period ? $due : fee_due_for_period($m, cid()); }
$ageRows = rows('SELECT CASE WHEN birth_date IS NULL THEN 4 WHEN TIMESTAMPDIFF(MONTH,birth_date,CURDATE())<12 THEN 0 WHEN TIMESTAMPDIFF(MONTH,birth_date,CURDATE())<24 THEN 1 WHEN TIMESTAMPDIFF(MONTH,birth_date,CURDATE())<36 THEN 2 ELSE 3 END b, COUNT(*) n FROM children WHERE creche_id=? AND status="active" GROUP BY b', [cid()]);
$ageN = array_fill(0, 5, 0); foreach ($ageRows as $r) $ageN[(int)$r['b']] = (int)$r['n'];
$ageParts = [[rx('Moins d\'1 an', 'أقل من سنة', 'Under 1'), $ageN[0]], ['1–2 ' . rx('ans', 'سنة', 'yrs'), $ageN[1]], ['2–3 ' . rx('ans', 'سنوات', 'yrs'), $ageN[2]], ['3+ ' . rx('ans', 'سنوات', 'yrs'), $ageN[3]]];
if ($ageN[4]) $ageParts[] = [rx('Non renseigné', 'غير محدد', 'Unknown'), $ageN[4]];
$gN = array_column(rows('SELECT gender g, COUNT(*) n FROM children WHERE creche_id=? AND status="active" GROUP BY gender', [cid()]), 'n', 'g');
$genParts = [[rx('Garçons', 'ذكور', 'Boys'), (int)($gN['M'] ?? 0)], [rx('Filles', 'إناث', 'Girls'), (int)($gN['F'] ?? 0)]];
$capTotal = array_sum(array_map('intval', $caps)); $recov = $due > 0 ? $collected / $due * 100 : 0;
$presPct = $active > 0 ? $present / $active * 100 : 0;
$occPct = $capTotal > 0 ? $active / $capTotal * 100 : 0;
$ratioPct = $educatorsHere > 0 ? $childrenHere / ($educatorsHere * $ratioMax) * 100 : ($childrenHere > 0 ? 100 : 0);
$hr = (int)date('G'); $hello = $hr < 12 ? rx('Bonne matinée', 'صباح الخير', 'Good morning') : ($hr < 18 ? rx('Bon après-midi', 'مساء الخير', 'Good afternoon') : rx('Bonne soirée', 'مساء الخير', 'Good evening'));
$unpaidSum = 0.0; foreach ($unpaidKids as $u) $unpaidSum += $u['monthly_fee'] - $u['paid'];
?>
<section class="dv-hero">
  <div><small><?= e(date('d/m/Y')) ?> · <?= e(creche()['name']) ?></small>
    <h1><?= e($hello) ?>, <?= e(user()['name']) ?> 👋</h1>
    <p><?= $present > 0 ? e(rx($present . ' enfant(s) présent(s) sur ' . $active . ($stillHere ? ', ' . $stillHere . ' encore sur place' : ''), $present . ' حاضر من ' . $active . ($stillHere ? '، ' . $stillHere . ' لا يزال موجودا' : ''), $present . ' of ' . $active . ' children present' . ($stillHere ? ', ' . $stillHere . ' still here' : ''))) : e(rx('Aucun enfant pointé pour le moment.', 'لا يوجد أطفال مسجلون حاليا.', 'No child checked in yet.')) ?></p></div>
  <div class="dv-acts">
    <a class="btn" href="<?= e(url('attendance')) ?>">🕘 <?= e(t('attendance')) ?></a>
    <?php if (can_page('payments')): ?><a class="btn" href="<?= e(url('payments')) ?>">💰 <?= e(t('payments')) ?></a><?php endif; ?>
    <a class="btn" href="<?= e(url('children')) ?>">🧸 <?= e(t('children')) ?></a>
  </div>
</section>
<div class="dv-rings card">
  <?= dv_ring($presPct, round($presPct) . '%', rx('Présence du jour', 'حضور اليوم', 'Today\'s attendance'), $present . ' / ' . $active, $presPct >= 60 ? 'ok' : 'acc') ?>
  <?php if ($fin): ?><?= dv_ring($recov, round($recov) . '%', rx('Encaissement du mois', 'تحصيل الشهر', 'Month collection'), strip_tags(money($collected, true)) . ' / ' . money($due, true), $recov >= 80 ? 'ok' : ($recov >= 50 ? 'warn' : 'bad')) ?><?php endif; ?>
  <?= dv_ring($occPct, $capTotal > 0 ? round($occPct) . '%' : '—', rx('Occupation', 'الإشغال', 'Occupancy'), $capTotal > 0 ? $active . ' / ' . $capTotal . ' ' . rx('places', 'مقاعد', 'places') : rx('Capacités à saisir dans Réglages', 'أدخل السعات في الإعدادات', 'Set capacities in Settings'), $occPct >= 100 ? 'bad' : ($occPct >= 85 ? 'warn' : 'acc')) ?>
  <?= dv_ring(min(100, $ratioPct), $educatorsHere > 0 || $childrenHere > 0 ? $childrenHere . ':' . $educatorsHere : '—', rx('Encadrement', 'التأطير', 'Staffing'), rx('enfants : éducatrices (max ' . $ratioMax . ' par éducatrice)', 'أطفال : مربيات (الحد ' . $ratioMax . ' لكل مربية)', 'children : educators (max ' . $ratioMax . ' each)'), $ratioBad ? 'bad' : ($ratioPct >= 85 ? 'warn' : 'ok')) ?>
</div>
<div class="dv-kpis">
  <div class="dv-k"><i>🧸</i><b><?= $active ?></b><span><?= e(t('active_children')) ?></span></div>
  <div class="dv-k"><i>👩‍🏫</i><b><?= $staffCount ?></b><span><?= e(t('staff')) ?></span></div>
  <?php if ($fin): ?><div class="dv-k"><i>💰</i><b><?= e(money($collected)) ?></b><span><?= e(t('collected_month')) ?></span></div>
  <div class="dv-k <?= $unpaidKids ? 'bad' : '' ?>"><i>⏳</i><b><?= e(money($unpaidSum)) ?></b><span><?= e(t('to_collect')) ?> · <?= count($unpaidKids) ?> <?= e(t('unpaid_month')) ?></span></div><?php endif; ?>
</div>
<div class="grid2">
  <div class="card"><h3>📈 <?= e(rx('Présences — 14 derniers jours', 'الحضور — آخر 14 يوما', 'Attendance — last 14 days')) ?></h3>
    <?= dv_bars($attBars) ?>
    <p class="muted small"><?= e(rx('Moyenne les jours d\'ouverture', 'المتوسط في أيام العمل', 'Average on open days')) ?> : <b><?= e($attAvg) ?></b></p></div>
  <?php if ($fin): ?><div class="card"><h3>💶 <?= e(rx('Encaissements — 6 mois', 'التحصيلات — 6 أشهر', 'Collections — 6 months')) ?></h3>
    <?= dv_bars($cashBars, $cashTargets, ' ' . setting('currency_label', 'DA')) ?>
    <p class="muted small"><span class="dv-dash"></span> <?= e(rx('Objectif de chaque mois (tarifs en vigueur ce mois-là)', 'هدف كل شهر (الأسعار السارية في ذلك الشهر)', 'Each month\'s target (fees in force that month)')) ?> · <?= e(rx('ce mois', 'هذا الشهر', 'this month')) ?> : <b><?= e(money($due)) ?></b></p></div><?php endif; ?>
  <div class="card"><h3>🎈 <?= e(rx('Répartition par âge', 'التوزيع حسب العمر', 'Age breakdown')) ?></h3><?= dv_donut($ageParts, (string)$active) ?></div>
  <div class="card"><h3>👧👦 <?= e(rx('Filles / garçons', 'إناث / ذكور', 'Girls / boys')) ?></h3><?= dv_donut($genParts, (string)$active) ?></div>
</div>
<div class="grid2">
  <div class="card"><h3>⚠️ <?= e(t('alerts')) ?></h3>
    <?php foreach ($notPicked as $n): ?><div class="line">🕘 <?= e($n['first_name'] . ' ' . $n['last_name']) ?> — <?= e(t('not_picked')) ?> <span class="muted ltr">(<?= e(substr($n['check_in'], 0, 5)) ?>)</span></div><?php endforeach; ?>
    <?php if ($fin) foreach (array_slice($unpaidKids, 0, 6) as $u): ?><div class="line">💰 <?= e($u['first_name'] . ' ' . $u['last_name']) ?> — <?= e(money($u['monthly_fee'] - $u['paid'])) ?></div><?php endforeach; ?>
    <?php if (!$notPicked && !$unpaidKids) echo '<p class="muted">' . e(t('no_alerts')) . '</p>'; ?>
    <?php if ($fin): ?><a class="btn small" href="<?= e(url('payments')) ?>"><?= e(t('payments')) ?></a><?php endif; ?>
  </div>
  <div class="card"><h3>🎂 <?= e(t('birthdays')) ?></h3>
    <?php foreach ($birthdays as $b): ?><div class="line"><?= (int)$b['d'] ?> — <?= e($b['first_name'] . ' ' . $b['last_name']) ?></div><?php endforeach; if (!$birthdays) echo '<p class="muted">' . e(t('none')) . '</p>'; ?>
  </div>
</div>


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
