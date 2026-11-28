<?php
$day = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['day'] ?? '')) ? $_GET['day'] : date('Y-m-d');
$isToday = $day === date('Y-m-d');
$now = date('H:i:s');

/** Pointage : première lecture = arrivée, deuxième = départ. */
function punch(array $c, string $day, string $now, string $by = ''): string
{
    $r = row('SELECT * FROM attendance WHERE child_id=? AND day=?', [$c['id'], $day]);
    if (!$r) {
        q('INSERT INTO attendance (creche_id,child_id,day,check_in,dropped_by) VALUES (?,?,?,?,?)', [cid(), $c['id'], $day, $now, $by ?: null]);
        return 'in';
    }
    if ($r['check_out'] === null) {
        q('UPDATE attendance SET check_out=?, picked_by=? WHERE id=?', [$now, $by ?: null, $r['id']]);
        return 'out';
    }
    return 'done';
}

if (is_post()) {
    $act = post('act');
    $c = null;
    if ($act === 'scan') {
        $c = row('SELECT * FROM children WHERE creche_id=? AND status="active" AND (code=? OR reg_no=?)', [cid(), strtoupper(post('code')), (int)post('code')]);
        if (!$c) { flash(t('unknown_code'), 'err'); redirect(url('attendance')); }
        $day = date('Y-m-d');
    } elseif (in_array($act, ['in', 'out'], true)) {
        $c = get_child((int)post('child_id'));
        $day = post('day', $day);
    }
    if ($c) {
        $res = punch($c, $day, $now, post('by'));
        $msg = $res === 'in' ? t('checked_in') : ($res === 'out' ? t('checked_out') : t('already_done'));
        flash($msg . ' : ' . child_name($c), $res === 'done' ? 'warn' : 'ok');
        $tpl = $res === 'in' ? 'arrival' : ($res === 'out' ? 'departure' : null);
        if ($tpl && template($tpl)['on'] && ($mp = main_parent((int)$c['id'])) && $mp['phone']) {
            $_SESSION['suggest'] = ['child' => (int)$c['id'], 'parent' => (int)$mp['id'], 'kind' => $tpl];
        }
    }
    redirect(url('attendance', ['day' => $day]));
}

$suggest = null;
if (!empty($_SESSION['suggest'])) {
    $s = $_SESSION['suggest'];
    unset($_SESSION['suggest']);
    $c = get_child($s['child']);
    $p = row('SELECT * FROM parents WHERE id=? AND creche_id=?', [$s['parent'], cid()]);
    if ($c && $p) {
        $body = render_tpl(template($s['kind'])['body'], ['child' => child_name($c), 'creche' => creche()['name'], 'time' => date('H:i')]);
        $suggest = ['p' => $p, 'c' => $c, 'kind' => $s['kind'], 'body' => $body];
    }
}

$kids = rows('SELECT c.*, a.check_in, a.check_out FROM children c LEFT JOIN attendance a ON a.child_id=c.id AND a.day=?
              WHERE c.creche_id=? AND c.status="active" AND c.enroll_date<=? ORDER BY c.reg_no', [$day, cid(), $day]);
$present = $left = $absent = 0;
foreach ($kids as $k) { if (!$k['check_in']) $absent++; elseif ($k['check_out']) $left++; else $present++; }
?>
<div class="row between wrap"><h1><?= e(t('attendance')) ?></h1>
<form method="get" class="row"><input type="hidden" name="p" value="attendance"><input type="date" name="day" value="<?= e($day) ?>" onchange="this.form.submit()"></form></div>

<?php if ($suggest): ?>
<div class="alert ok row between wrap"><span>💬 <?= e(t('send_msg')) ?> — <?= e($suggest['p']['full_name']) ?></span>
<form method="post" action="<?= e(url('messages')) ?>" target="_blank"><?= csrf_field() ?>
<input type="hidden" name="act" value="send"><input type="hidden" name="parent_id" value="<?= (int)$suggest['p']['id'] ?>"><input type="hidden" name="child_id" value="<?= (int)$suggest['c']['id'] ?>">
<input type="hidden" name="kind" value="<?= e($suggest['kind']) ?>"><input type="hidden" name="body" value="<?= e($suggest['body']) ?>">
<button class="btn small primary"><?= e(t('open_whatsapp')) ?></button></form></div>
<?php endif; ?>

<?php if ($isToday): ?>
<form method="post" class="card row wrap scan"><?= csrf_field() ?><input type="hidden" name="act" value="scan">
  <input id="code" name="code" placeholder="<?= e(t('scan_code')) ?>" autocomplete="off" autofocus class="grow ltr">
  <button class="btn primary"><?= e(t('scan')) ?></button>
  <button type="button" class="btn" id="cam"><?= e(t('camera')) ?></button>
  <video id="vid" playsinline muted hidden></video>
</form>
<?php endif; ?>

<div class="stats">
  <div class="stat g"><b><?= $present ?></b><?= e(t('present_now')) ?></div>
  <div class="stat"><b><?= $left ?></b><?= e(t('left_today')) ?></div>
  <div class="stat r"><b><?= $absent ?></b><?= e(t('absent')) ?></div>
</div>

<div class="card"><table>
<tr><th><?= e(t('reg_no')) ?></th><th><?= e(t('children')) ?></th><th><?= e(t('check_in')) ?></th><th><?= e(t('check_out')) ?></th><th></th></tr>
<?php foreach ($kids as $k):
  $mp = main_parent((int)$k['id']); ?>
<tr>
  <td><span class="badge"><?= str_pad((string)$k['reg_no'], 3, '0', STR_PAD_LEFT) ?></span></td>
  <td><?= e(child_name($k)) ?></td>
  <td class="ltr"><?= $k['check_in'] ? e(substr($k['check_in'], 0, 5)) : '<span class="tag warn">' . e(t('absent')) . '</span>' ?></td>
  <td class="ltr"><?= $k['check_out'] ? e(substr($k['check_out'], 0, 5)) : '—' ?></td>
  <td class="row">
    <?php if (!$k['check_in'] || !$k['check_out']): ?>
    <form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="child_id" value="<?= (int)$k['id'] ?>"><input type="hidden" name="day" value="<?= e($day) ?>">
      <?php if (!$k['check_in']): ?><button class="btn small primary" name="act" value="in"><?= e(t('mark_in')) ?></button>
      <?php else: ?><input name="by" placeholder="<?= e(t('picked_by')) ?>" class="by"><button class="btn small" name="act" value="out"><?= e(t('mark_out')) ?></button><?php endif; ?>
    </form>
    <?php endif; ?>
    <?php if (!$k['check_in'] && $mp && $mp['phone'] && $isToday && template('absence')['on']):
      $body = render_tpl(template('absence')['body'], ['child' => child_name($k), 'creche' => creche()['name'], 'time' => date('H:i')]); ?>
    <form method="post" action="<?= e(url('messages')) ?>" target="_blank"><?= csrf_field() ?><input type="hidden" name="act" value="send">
      <input type="hidden" name="parent_id" value="<?= (int)$mp['id'] ?>"><input type="hidden" name="child_id" value="<?= (int)$k['id'] ?>"><input type="hidden" name="kind" value="absence"><input type="hidden" name="body" value="<?= e($body) ?>">
      <button class="btn small" title="<?= e(t('k_absence')) ?>">💬</button></form>
    <?php endif; ?>
  </td>
</tr>
<?php endforeach; ?></table></div>
