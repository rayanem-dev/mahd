<?php
require_director();
if (is_post()) {
    q('UPDATE creches SET name=?, phone=?, address=?, currency=?, open_time=?, close_time=? WHERE id=?',
        [post('name', creche()['name']), post('phone') ?: null, post('address') ?: null, post('currency_label', 'DA'), post('open_time', '06:30') . ':00', post('close_time', '18:30') . ':00', cid()]);
    set_setting('currency_label', post('currency_label', 'DA'));
    set_setting('contact_email', filter_var(trim(post('contact_email')), FILTER_VALIDATE_EMAIL) ? trim(post('contact_email')) : '');
    set_setting('country_code', preg_replace('/\D+/', '', post('country_code', '213')) ?: '213');
    set_setting('sections', post('sections'));
    set_setting('ratio_max', (string)max(1, (int)post('ratio_max', '6')));
    q('DELETE FROM section_capacity WHERE creche_id=?', [cid()]);
    foreach (array_filter(array_map('trim', explode(',', post('sections')))) as $secName) {
        q('INSERT INTO section_capacity (creche_id,name,capacity) VALUES (?,?,?) ON DUPLICATE KEY UPDATE capacity=VALUES(capacity)', [cid(), $secName, max(0, (int)($_POST['cap'][$secName] ?? 0))]);
    }
    set_setting('staff_grace', (string)max(0, min(120, (int)post('staff_grace', '15'))));
    set_setting('late_after', preg_match('/^\d{2}:\d{2}$/', post('late_after')) ? post('late_after') : '09:00');
    foreach (array_keys(default_templates()) as $k) {
        set_setting("tpl_{$k}_on", isset($_POST["on_$k"]) ? '1' : '0');
        set_setting("tpl_{$k}_body", post("body_$k"));
    }
    flash(t('saved'));
    redirect(url('settings'));
}
$c = creche();
?>
<h1><?= e(t('settings')) ?></h1>
<form method="post" class="card grid2"><?= csrf_field() ?>
  <label><?= e(t('creche_name')) ?><input name="name" value="<?= e($c['name']) ?>" required></label>
  <label><?= e(t('phone')) ?><input name="phone" class="ltr" value="<?= e($c['phone']) ?>"></label>
  <label class="span2"><?= e(t('address')) ?><input name="address" value="<?= e($c['address']) ?>"></label>
  <label class="span2"><?= e(t('contact_email')) ?><input type="email" name="contact_email" class="ltr" value="<?= e(setting('contact_email', '')) ?>" placeholder="contact@ma-creche.dz"><small class="muted"><?= e(t('contact_email_hint')) ?></small></label>
  <label><?= e(t('currency')) ?><input name="currency_label" value="<?= e(setting('currency_label', 'DA')) ?>"></label>
  <label><?= e(t('country_code')) ?><input name="country_code" class="ltr" value="<?= e(setting('country_code', '213')) ?>"></label>
  <label><?= e(t('open_time')) ?><input type="time" name="open_time" value="<?= e(substr($c['open_time'], 0, 5)) ?>"></label>
  <label><?= e(t('close_time')) ?><input type="time" name="close_time" value="<?= e(substr($c['close_time'], 0, 5)) ?>"></label>
  <label><?= e(t('late_after')) ?><input type="time" name="late_after" value="<?= e(late_after()) ?>"></label>
  <label><?= e(t('sr_grace')) ?><input type="number" min="0" max="120" name="staff_grace" value="<?= e(setting('staff_grace', '15')) ?>"></label>
  <label><?= e(t('ratio_max')) ?><input type="number" min="1" name="ratio_max" value="<?= (int)setting('ratio_max', 6) ?>"></label>
  <label class="span2"><?= e(t('sections')) ?><input name="sections" value="<?= e(setting('sections', '')) ?>"></label>
  <?php $caps = array_column(rows('SELECT name, capacity FROM section_capacity WHERE creche_id=?', [cid()]), 'capacity', 'name');
  foreach (array_filter(array_map('trim', explode(',', (string)setting('sections', '')))) as $secName): ?>
  <label><?= e(t('capacity')) ?> — <?= e($secName) ?><input type="number" min="0" name="cap[<?= e($secName) ?>]" value="<?= (int)($caps[$secName] ?? 0) ?>"></label>
  <?php endforeach; ?>
  <h3 class="span2"><?= e(t('messages')) ?></h3>
  <p class="span2 muted"><?= e(t('variables')) ?> : <code>{child} {creche} {time} {period} {remaining}</code></p>
  <?php foreach (default_templates() as $k => $_): $tp = template($k); ?>
  <div class="span2 card inner">
    <label class="check"><input type="checkbox" name="on_<?= $k ?>" <?= $tp['on'] ? 'checked' : '' ?>> <?= e(t('k_' . $k)) ?> — <?= e(t('enabled')) ?></label>
    <textarea name="body_<?= $k ?>" rows="2"><?= e($tp['body']) ?></textarea>
  </div>
  <?php endforeach; ?>
  <div class="span2"><button class="btn primary"><?= e(t('save')) ?></button></div>
</form>

<?php if (is_director() && !ms_in_support()):
  $log = rows("SELECT a.at, a.event, a.detail, u.name AS who FROM ms_audit a LEFT JOIN users u ON u.id=a.real_user_id WHERE a.creche_id=? AND a.event LIKE 'support\\_%' ORDER BY a.id DESC LIMIT 20", [cid()]); ?>
<h3><?= e(t('ms_support_log')) ?></h3>
<p class="muted"><?= e(t('ms_support_log_hint')) ?></p>
<div class="card"><table>
<?php foreach ($log as $l): ?><tr><td class="ltr"><?= e($l['at']) ?></td><td><?= e(t('ms_ev_' . $l['event'])) ?></td><td class="muted"><?= e((string)$l['who']) ?></td></tr>
<?php endforeach; if (!$log) echo '<tr><td class="muted">' . e(t('none')) . '</td></tr>'; ?></table></div>
<?php endif; ?>
