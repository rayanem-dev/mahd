<?php
$canKids = has_perm('presences'); $canTeam = has_perm('staffatt');   // deux droits distincts : seule la personne désignée par la direction pointe le personnel
$tab = ($_GET['tab'] ?? '') === 'team' ? 'team' : (($_GET['tab'] ?? '') === 'kids' ? 'kids' : ($canKids ? 'kids' : 'team'));
if ($tab === 'team' && !$canTeam) $tab = 'kids';
if ($tab === 'kids' && !$canKids) $tab = 'team';
$noRight = fn() => (flash(rx('Vous n\'avez pas le droit de faire ce pointage.', 'ليس لديك صلاحية هذا التسجيل.', 'You are not allowed to record this attendance.'), 'err') ?: redirect(url('attendance', ['tab' => $tab])));
$day = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['day'] ?? '')) ? $_GET['day'] : date('Y-m-d');
$isToday = $day === date('Y-m-d');
$now = date('H:i:s');
$lateAfter = late_after() . ':00';

/** Pointage enfant : 1re lecture = arrivée (ou fin d'un statut malade/justifié), 2e = départ. */
function punch(array $c, string $day, string $now, string $by = ''): string
{
    $r = row('SELECT * FROM attendance WHERE child_id=? AND day=?', [$c['id'], $day]);
    if (!$r) {
        q('INSERT INTO attendance (creche_id,child_id,day,check_in,dropped_by) VALUES (?,?,?,?,?)', [cid(), $c['id'], $day, $now, $by ?: null]);
        return 'in';
    }
    if ($r['check_in'] === null) {
        q("UPDATE attendance SET check_in=?, dropped_by=?, status='present' WHERE id=? AND creche_id=?", [$now, $by ?: null, $r['id'], cid()]);
        return 'in';
    }
    if ($r['check_out'] === null) {
        q('UPDATE attendance SET check_out=?, picked_by=? WHERE id=? AND creche_id=?', [$now, $by ?: null, $r['id'], cid()]);
        return 'out';
    }
    return 'done';
}
function punch_staff(array $s, string $day, string $now): string
{
    $r = row('SELECT * FROM staff_attendance WHERE staff_id=? AND day=?', [$s['id'], $day]);
    if (!$r) { q('INSERT INTO staff_attendance (creche_id,staff_id,day,check_in) VALUES (?,?,?,?)', [cid(), $s['id'], $day, $now]); return 'in'; }
    if ($r['check_out'] === null) { q('UPDATE staff_attendance SET check_out=? WHERE id=? AND creche_id=?', [$now, $r['id'], cid()]); return 'out'; }
    return 'done';
}
function who(): string { return post('by_other') !== '' ? post('by_other') : post('by'); }

if (is_post()) {
    $act = post('act');
    $c = null;
    $msgDone = fn(string $res) => $res === 'in' ? t('checked_in') : ($res === 'out' ? t('checked_out') : t('already_done'));
    if ($act === 'scan') {
        $code = strtoupper(post('code'));
        $c = row('SELECT * FROM children WHERE creche_id=? AND status="active" AND (code=? OR reg_no=?)', [cid(), $code, (int)$code]);
        if ($c) {
            if (!$canKids) $noRight();
            $day = date('Y-m-d');
        } elseif ($st = row('SELECT * FROM staff WHERE creche_id=? AND status="active" AND code=?', [cid(), $code])) {
            if (!$canTeam) $noRight();
            $res = punch_staff($st, date('Y-m-d'), $now);
            flash($msgDone($res) . ' : ' . $st['full_name'], $res === 'done' ? 'warn' : 'ok');
            redirect(url('attendance', ['tab' => 'team']));
        } else {
            flash(t('unknown_code'), 'err');
            redirect(url('attendance'));
        }
    } elseif (in_array($act, ['in', 'out', 'sick', 'excused', 'reset'], true)) {
        if (!$canKids) $noRight();
        $c = get_child((int)post('child_id'));
        $day = post('day', $day);
        if ($c && $act === 'sick' || $c && $act === 'excused') {
            $ex = row('SELECT id FROM attendance WHERE child_id=? AND day=?', [$c['id'], $day]);
            if ($ex) q('UPDATE attendance SET status=? WHERE id=? AND creche_id=?', [$act, $ex['id'], cid()]);
            else q('INSERT INTO attendance (creche_id,child_id,day,status) VALUES (?,?,?,?)', [cid(), $c['id'], $day, $act]);
            flash(t('saved') . ' : ' . child_name($c));
            redirect(url('attendance', ['day' => $day]));
        }
        if ($c && $act === 'reset') {
            q('DELETE FROM attendance WHERE child_id=? AND day=? AND creche_id=?', [$c['id'], $day, cid()]);
            redirect(url('attendance', ['day' => $day]));
        }
    } elseif ($act === 'daynote') {   // sieste + petit mot du jour (visibles par le parent ; mot vide = RAS)
        if (!$canKids) $noRight();
        $c = get_child((int)post('child_id')); $day = post('day', $day);
        if ($c && row('SELECT id FROM attendance WHERE child_id=? AND day=? AND creche_id=? AND check_in IS NOT NULL', [$c['id'], $day, cid()])) {
            q('UPDATE attendance SET nap=?, day_note=? WHERE child_id=? AND day=? AND creche_id=?', [isset($_POST['nap']) ? 1 : 0, mb_substr(trim(post('day_note')), 0, 255) ?: null, $c['id'], $day, cid()]);
            flash(t('saved') . ' : ' . child_name($c));
        }
        redirect(url('attendance', ['day' => $day]));
    } elseif (in_array($act, ['sin', 'sout'], true)) {
        if (!$canTeam) $noRight();
        $s = row('SELECT * FROM staff WHERE id=? AND creche_id=?', [(int)post('staff_id'), cid()]);
        if ($s) { punch_staff($s, post('day', $day), $now); }
        redirect(url('attendance', ['tab' => 'team', 'day' => post('day', $day)]));
    }
    if ($c) {
        $res = punch($c, $day, $now, who());
        flash($msgDone($res) . ' : ' . child_name($c), $res === 'done' ? 'warn' : 'ok');
        $tpl = $res === 'in' ? 'arrival' : ($res === 'out' ? 'departure' : null);
        if ($tpl && $day === date('Y-m-d')) {
            $mid = enqueue_message($tpl, $c);
            if ($mid) $_SESSION['suggest'] = $mid;
        }
    }
    redirect(url('attendance', ['day' => $day]));
}

$suggest = null;
if (!empty($_SESSION['suggest'])) {
    $suggest = row("SELECT m.*, p.full_name FROM messages m JOIN parents p ON p.id=m.parent_id WHERE m.id=? AND m.creche_id=? AND m.status='pending'", [(int)$_SESSION['suggest'], cid()]);
    unset($_SESSION['suggest']);
}

$kids = rows('SELECT c.*, a.check_in, a.check_out, a.status att_status, a.dropped_by, a.picked_by, a.nap, a.day_note FROM children c LEFT JOIN attendance a ON a.child_id=c.id AND a.day=?
              WHERE c.creche_id=? AND c.status="active" AND c.enroll_date<=? ORDER BY c.section, c.reg_no', [$day, cid(), $day]);
$cnt = ['present' => 0, 'left' => 0, 'late' => 0, 'sick' => 0, 'excused' => 0, 'absent' => 0];
foreach ($kids as $k) {
    if ($k['att_status'] === 'sick' && !$k['check_in']) $cnt['sick']++;
    elseif ($k['att_status'] === 'excused' && !$k['check_in']) $cnt['excused']++;
    elseif (!$k['check_in']) $cnt['absent']++;
    elseif ($k['check_out']) $cnt['left']++;
    else $cnt['present']++;
    if ($k['check_in'] && $k['check_in'] > $lateAfter) $cnt['late']++;
}
$staff = rows('SELECT s.*, sa.check_in, sa.check_out FROM staff s LEFT JOIN staff_attendance sa ON sa.staff_id=s.id AND sa.day=? WHERE s.creche_id=? AND s.status="active" ORDER BY s.full_name', [$day, cid()]);
$staffPresent = count(array_filter($staff, fn($s) => $s['check_in'] && !$s['check_out']));

/** Sélecteur « qui dépose / récupère » : personnes autorisées + saisie libre. */
function who_widget(int $childId, bool $first = false): void
{
    echo '<select name="by" class="by">' . ($first ? '' : '<option value="">' . e(t('select_who')) . '</option>');   // à la sortie : le parent principal est présélectionné
    foreach (pickups($childId) as $pk) echo '<option value="' . e($pk['name']) . '">' . e($pk['name']) . ($pk['rel'] ? ' (' . e($pk['rel']) . ')' : '') . '</option>';
    echo '</select><input name="by_other" class="by" placeholder="' . e(t('name_other')) . '">';
}
?>
<div class="row between wrap"><h1><?= e(t('attendance')) ?></h1>
<form method="get" class="row"><input type="hidden" name="p" value="attendance"><input type="hidden" name="tab" value="<?= e($tab) ?>"><input type="date" name="day" value="<?= e($day) ?>" data-autosubmit></form></div>
<?php if ($canKids && $canTeam): ?><div class="tabs">
  <a class="<?= $tab === 'kids' ? 'on' : '' ?>" href="<?= e(url('attendance', ['tab' => 'kids', 'day' => $day])) ?>"><?= e(t('kids_tab')) ?> <span class="muted">(<?= $cnt['present'] ?>/<?= count($kids) ?>)</span></a>
  <a class="<?= $tab === 'team' ? 'on' : '' ?>" href="<?= e(url('attendance', ['tab' => 'team', 'day' => $day])) ?>"><?= e(t('team')) ?> <span class="muted">(<?= $staffPresent ?>/<?= count($staff) ?>)</span></a>
</div><?php endif; ?>

<?php if ($suggest): ?>
<div class="alert ok row between wrap"><span>💬 <?= e(t('k_' . $suggest['kind'])) ?> — <?= e($suggest['full_name']) ?></span>
<form method="post" action="<?= e(url('messages')) ?>" target="_blank"><?= csrf_field() ?><input type="hidden" name="act" value="send_queued"><input type="hidden" name="id" value="<?= (int)$suggest['id'] ?>">
<button class="btn small primary"><?= e(t('send_now')) ?></button></form></div>
<?php endif; ?>

<?php if ($isToday): $scanCodes = array_values(array_filter(array_merge(($canKids ? array_column(rows('SELECT code FROM children WHERE creche_id=? AND status="active"', [cid()]), 'code') : []), ($canTeam ? array_column(rows('SELECT code FROM staff WHERE creche_id=? AND status="active"', [cid()]), 'code') : []))))   // les codes du personnel ne sont donnés qu'à la personne désignée; ?>
<form method="post" class="card row wrap scan"><?= csrf_field() ?><input type="hidden" name="act" value="scan">
  <input id="code" name="code" placeholder="<?= e(t('scan_code')) ?>" autocomplete="off" autofocus class="grow ltr" data-live="tr[data-kid]" data-none="<?= e(t('live_none')) ?>" data-codes="<?= e(json_encode($scanCodes)) ?>">
  <button class="btn primary"><?= e(t('scan')) ?></button>
  <button type="button" class="btn" id="cam"><?= e(t('camera')) ?></button>
  <video id="vid" playsinline muted hidden></video>
</form>
<?php endif; ?>

<?php if ($tab === 'team'): ?>
<div class="card"><table>
<tr><th><?= e(t('full_name')) ?></th><th><?= e(t('job')) ?></th><th><?= e(t('check_in')) ?></th><th><?= e(t('check_out')) ?></th><th></th></tr>
<?php foreach ($staff as $s): ?>
<tr data-kid><td><?= e($s['full_name']) ?></td><td><?= e($s['job']) ?></td>
<td class="ltr"><?= $s['check_in'] ? e(substr($s['check_in'], 0, 5)) : '<span class="tag warn">' . e(t('absent')) . '</span>' ?></td>
<td class="ltr"><?= $s['check_out'] ? e(substr($s['check_out'], 0, 5)) : '—' ?></td>
<td><?php if (!$s['check_in'] || !$s['check_out']): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="staff_id" value="<?= (int)$s['id'] ?>"><input type="hidden" name="day" value="<?= e($day) ?>">
<button class="btn small <?= $s['check_in'] ? '' : 'primary' ?>" name="act" value="<?= $s['check_in'] ? 'sout' : 'sin' ?>"><?= e($s['check_in'] ? t('mark_out') : t('mark_in')) ?></button></form><?php endif; ?></td></tr>
<?php endforeach; ?></table></div>
<?php return; endif; ?>

<div class="chips">
  <span class="tag ok">● <?= e(t('present_now')) ?> <?= $cnt['present'] ?></span>
  <span class="tag"><?= e(t('left_today')) ?> <?= $cnt['left'] ?></span>
  <span class="tag mid">⏰ <?= e(t('late')) ?> <?= $cnt['late'] ?></span>
  <span class="tag bad">✗ <?= e(t('absent')) ?> <?= $cnt['absent'] ?></span>
  <span class="tag bad">🤒 <?= e(t('sick')) ?> <?= $cnt['sick'] ?></span>
  <span class="tag mid">✓ <?= e(t('excused')) ?> <?= $cnt['excused'] ?></span>
</div>

<?php $groups = []; foreach ($kids as $k) $groups[$k['section'] ?: t('group_none')][] = $k; ?>
<?php foreach ($groups as $gname => $gk): ?>
<div class="group"><?= e($gname) ?> (<?= count($gk) ?>)</div>
<div class="card"><table>
<?php foreach ($gk as $k):
  $mp = main_parent((int)$k['id']);
  $noIn = !$k['check_in'];
  $isLate = $k['check_in'] && $k['check_in'] > $lateAfter; ?>
<tr data-kid data-q="<?= e((int)$k['reg_no']) ?>">
  <td><span class="badge"><?= str_pad((string)$k['reg_no'], 3, '0', STR_PAD_LEFT) ?></span></td>
  <td><?= e(child_name($k)) ?><?php if ($k['allergies'] || $k['medical_notes']): ?> <span class="tag bad" title="<?= e($k['allergies'] . ' ' . $k['medical_notes']) ?>">⚠</span><?php endif; ?></td>
  <td class="ltr"><?php
    if ($noIn && $k['att_status'] === 'sick') echo '<span class="tag bad">🤒 ' . e(t('sick')) . '</span>';
    elseif ($noIn && $k['att_status'] === 'excused') echo '<span class="tag mid">✓ ' . e(t('excused')) . '</span>';
    elseif ($noIn) echo '<span class="tag warn">' . e(t('absent')) . '</span>';
    else echo e(substr($k['check_in'], 0, 5)) . ($isLate ? ' <span class="tag mid">' . e(t('late')) . '</span>' : '') . ($k['dropped_by'] ? ' <span class="muted">' . e($k['dropped_by']) . '</span>' : '');
  ?></td>
  <td class="ltr"><?= $k['check_out'] ? e(substr($k['check_out'], 0, 5)) . ' <span class="muted">' . e($k['picked_by']) . '</span>' : '—' ?></td>
  <td>
    <form method="post" class="row wrap"><?= csrf_field() ?><input type="hidden" name="child_id" value="<?= (int)$k['id'] ?>"><input type="hidden" name="day" value="<?= e($day) ?>">
      <?php if ($noIn): ?>
        <?php who_widget((int)$k['id']); ?><button class="btn small primary" name="act" value="in"><?= e(t('mark_in')) ?></button>
        <button class="btn small" name="act" value="sick">🤒</button><button class="btn small" name="act" value="excused" title="<?= e(t('excused')) ?>">✓</button>
      <?php elseif (!$k['check_out']): ?>
        <?php who_widget((int)$k['id'], true); ?><button class="btn small" name="act" value="out"><?= e(t('mark_out')) ?></button>
      <?php endif; ?>
      <?php if ($k['att_status'] !== null || $k['check_in']): ?><button class="btn small danger" name="act" value="reset" title="<?= e(t('reset')) ?>" data-confirm="<?= e(t('reset')) ?> ?">↺</button><?php endif; ?>
    </form>
    <?php if (!$noIn): ?>
    <form method="post" class="row wrap top-gap daynote"><?= csrf_field() ?><input type="hidden" name="act" value="daynote"><input type="hidden" name="child_id" value="<?= (int)$k['id'] ?>"><input type="hidden" name="day" value="<?= e($day) ?>">
      <label class="check" title="<?= e(rx('Sieste faite', 'نام قيلولة', 'Had a nap')) ?>"><input type="checkbox" name="nap" value="1" <?= (int)$k['nap'] === 1 ? 'checked' : '' ?>> 😴</label>
      <input name="day_note" maxlength="255" value="<?= e((string)$k['day_note']) ?>" placeholder="<?= e(rx('Petit mot pour le parent (vide = RAS)', 'كلمة للولي (فارغ = لا جديد)', 'Note for the parent (empty = nothing to report)')) ?>" class="grow">
      <button class="btn small<?= $k['nap'] === null ? '' : ' ok' ?>" title="<?= e(t('save')) ?>"><?= $k['nap'] === null ? '💾' : '✓' ?></button>
    </form>
    <?php endif; ?>
    <?php if ($noIn && !in_array($k['att_status'], ['sick', 'excused'], true) && $mp && $mp['phone'] && $isToday && template('absence')['on']):
      $body = render_tpl(template('absence')['body'], ['child' => child_name($k), 'creche' => creche()['name'], 'time' => date('H:i')]); ?>
    <form method="post" action="<?= e(url('messages')) ?>" target="_blank"><?= csrf_field() ?><input type="hidden" name="act" value="send">
      <input type="hidden" name="parent_id" value="<?= (int)$mp['id'] ?>"><input type="hidden" name="child_id" value="<?= (int)$k['id'] ?>"><input type="hidden" name="kind" value="absence"><input type="hidden" name="body" value="<?= e($body) ?>">
      <button class="btn small" title="<?= e(t('k_absence')) ?>">💬</button></form>
    <?php endif; ?>
  </td>
</tr>
<?php endforeach; ?></table></div>
<?php endforeach; ?>
