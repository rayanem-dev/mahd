<?php
/* Journal d'activité : qui a fait quoi, quand. Directeur seulement ; conservé sans limite de durée. */
require_director();
$from = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['from'] ?? '')) ? $_GET['from'] : date('Y-m-d', strtotime('-7 days'));
$to = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['to'] ?? '')) ? $_GET['to'] : date('Y-m-d');
$uid = (int)($_GET['user'] ?? 0); $grp = (string)($_GET['group'] ?? ''); $search = trim((string)($_GET['q'] ?? ''));
$groups = act_groups(); $pg = max(1, (int)($_GET['pg'] ?? 1)); $per = 50; $a = (string)($_GET['a'] ?? '');

$where = 'creche_id=? AND at >= ? AND at < DATE_ADD(?, INTERVAL 1 DAY)'; $par = [cid(), $from . ' 00:00:00', $to];
if ($uid) { $where .= ' AND user_id=?'; $par[] = $uid; }
if (isset($groups[$grp])) {
    $or = []; foreach ($groups[$grp] as $pfx) { $or[] = 'action LIKE ?'; $par[] = str_replace('_', '\\_', $pfx) . '%'; }
    $where .= ' AND (' . implode(' OR ', $or) . ')';
}
if ($search !== '') { $where .= ' AND (label LIKE ? OR detail LIKE ? OR user_name LIKE ?)'; $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $search) . '%'; array_push($par, $like, $like, $like); }

$line = static function (array $x): array {
    $act = rp_act_label($x['action']);
    return ['at' => $x['at'], 'user' => $x['user_name'] . ($x['support'] ? ' (' . t('act_by_support') . ')' : ''), 'role' => $x['role'] === 'director' ? t('director') : ($x['role'] === 'staff' ? t('staff_role') : ($x['role'] === 'super' ? t('super') : '')),
            'action' => $act, 'label' => $x['label'], 'detail' => $x['detail']];
};

if ($a === 'xlsx' || $a === 'print') {
    $all = rows("SELECT * FROM activity_log WHERE $where ORDER BY id DESC LIMIT 20000", $par);
    $title = t('act_title') . ' — ' . creche()['name']; $sub = date('d/m/Y', strtotime($from)) . ' → ' . date('d/m/Y', strtotime($to)) . ' · ' . count($all) . ' ' . t('act_count');
    if ($a === 'xlsx') {
        $b = new XlsxBook(); $s = $b->sheet(t('act_title'), ['rtl' => lang() === 'ar', 'landscape' => true, 'footer' => 'Mahd — ' . creche()['name']]);
        $s->title($title, 6)->subtitle($sub, 6)->blank()->header([t('date'), t('rp_user'), t('role'), t('rp_action'), t('rp_concerned'), t('rp_detail')], [19, 24, 13, 28, 28, 60]);
        foreach ($all as $x) { $l = $line($x); $s->row([$l['at'], $l['user'], $l['role'], $l['action'], $l['label'], $l['detail']], ['c', 't', 'c', 't', 't', 'w']); }
        $b->download('journal-' . $from . '_' . $to . '.xlsx');
    }
    doc_open($title, $sub, ['landscape' => true]);
    if ($all) doc_table([t('date'), t('rp_user'), t('rp_action'), t('rp_concerned'), t('rp_detail')], array_map(function ($x) use ($line) { $l = $line($x); return [substr($l['at'], 0, 16), $l['user'], $l['action'], $l['label'], $l['detail']]; }, $all), ['c', 'l', 'l', 'l', 'l']); else doc_empty(t('act_empty'));
    doc_close();
}

$total = (int)val("SELECT COUNT(*) FROM activity_log WHERE $where", $par);
$pages = max(1, (int)ceil($total / $per)); $pg = min($pg, $pages);
$list = rows("SELECT * FROM activity_log WHERE $where ORDER BY id DESC LIMIT $per OFFSET " . (($pg - 1) * $per), $par);
$users = rows('SELECT user_id, MAX(user_name) n FROM activity_log WHERE creche_id=? AND user_id IS NOT NULL GROUP BY user_id ORDER BY n', [cid()]);
$qs = fn(array $o = []) => url('activity', array_filter(['from' => $from, 'to' => $to, 'user' => $uid ?: null, 'group' => $grp ?: null, 'q' => $search ?: null] + $o, fn($v) => $v !== null && $v !== ''));
$tone = fn(string $act) => str_contains($act, 'delete') ? 'bad' : (str_starts_with($act, 'payment.add') || $act === 'child.create' ? 'ok' : '');
?>
<div class="row between wrap"><h1>🧾 <?= e(t('act_title')) ?> <span class="muted">(<?= $total ?>)</span></h1>
  <div class="row"><a class="btn" href="<?= e($qs(['a' => 'xlsx'])) ?>">📊 <?= e(t('export_excel')) ?></a><a class="btn" target="_blank" href="<?= e($qs(['a' => 'print'])) ?>">📄 <?= e(t('export_pdf')) ?></a></div></div>
<p class="muted"><?= e(t('act_hint')) ?></p>
<form method="get" class="card row wrap" data-live-fetch><input type="hidden" name="p" value="activity">
  <label><?= e(t('act_from')) ?> <input type="date" name="from" value="<?= e($from) ?>"></label>
  <label><?= e(t('act_to')) ?> <input type="date" name="to" value="<?= e($to) ?>"></label>
  <label><?= e(t('act_user')) ?> <select name="user"><option value="0"><?= e(t('act_all')) ?></option><?php foreach ($users as $u): ?><option value="<?= (int)$u['user_id'] ?>" <?= $uid === (int)$u['user_id'] ? 'selected' : '' ?>><?= e($u['n']) ?></option><?php endforeach; ?></select></label>
  <label><?= e(t('act_group')) ?> <select name="group"><option value=""><?= e(t('act_all')) ?></option><?php foreach ($groups as $g => $_): ?><option value="<?= e($g) ?>" <?= $grp === $g ? 'selected' : '' ?>><?= e(t('grp_' . $g)) ?></option><?php endforeach; ?></select></label>
  <input type="search" name="q" value="<?= e($search) ?>" placeholder="<?= e(t('act_search')) ?>" autocomplete="off">
  <button class="btn primary"><?= e(t('search')) ?></button></form>
<div id="live-region"><div class="card"><table>
<tr><th><?= e(t('date')) ?></th><th><?= e(t('rp_user')) ?></th><th><?= e(t('rp_action')) ?></th><th><?= e(t('rp_concerned')) ?></th><th><?= e(t('rp_detail')) ?></th></tr>
<?php foreach ($list as $x): $l = $line($x); ?>
<tr><td class="ltr muted" style="white-space:nowrap"><?= e(substr($l['at'], 0, 16)) ?></td><td><?= e($l['user']) ?> <span class="muted small"><?= e($l['role']) ?></span></td>
  <td><?php $tn = $tone($x['action']); ?><span class="tag <?= $tn === 'bad' ? 'bad' : ($tn === 'ok' ? 'ok' : '') ?>"><?= e($l['action']) ?></span></td><td><?= e($l['label']) ?></td><td class="muted small"><?= e($l['detail']) ?></td></tr>
<?php endforeach; if (!$list) echo '<tr><td colspan="5" class="muted">' . e(t('act_empty')) . '</td></tr>'; ?></table></div>
<?php if ($pages > 1): ?><div class="row center"><?php if ($pg > 1): ?><a class="btn small" href="<?= e($qs(['pg' => $pg - 1])) ?>">‹ <?= e(t('prev')) ?></a><?php endif; ?><span class="muted"><?= $pg ?> / <?= $pages ?></span><?php if ($pg < $pages): ?><a class="btn small" href="<?= e($qs(['pg' => $pg + 1])) ?>"><?= e(t('next')) ?> ›</a><?php endif; ?></div><?php endif; ?>
</div>
