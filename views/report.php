<?php
/* Rapport journalier / hebdomadaire : aperçu, export Excel, version PDF, envoi manuel et réglages de l'envoi automatique. Directeur seulement. */
require_perm('finance');
$cid = cid();
$day = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['day'] ?? post('day'))) ? (string)($_GET['day'] ?? post('day')) : date('Y-m-d');
$kind = ((string)($_GET['kind'] ?? post('kind'))) === 'weekly' ? 'weekly' : 'daily';
$a = (string)($_GET['a'] ?? '');
$back = fn() => redirect(url('report', ['day' => $day, 'kind' => $kind]));

if (is_post()) {
    $act = post('act');
    if ($act === 'config') {
        $time = preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', post('time')) ? post('time') : '18:30';
        $days = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['days'] ?? [])), fn($d) => $d >= 0 && $d <= 6)));
        $dirIds = array_map(fn($r) => (int)$r['id'], rows("SELECT id FROM users WHERE creche_id=? AND role='director'", [$cid]));
        $pick = array_values(array_intersect($dirIds, array_map('intval', (array)($_POST['users'] ?? []))));
        set_setting('report_on', post('on') === '1' ? '1' : '0'); set_setting('report_time', $time); set_setting('report_days', implode(',', $days));
        set_setting('report_lang', in_array(post('lang'), ['ar', 'fr', 'en'], true) ? post('lang') : 'fr'); set_setting('report_users', implode(',', $pick));
        set_setting('report_extra', mb_substr(post('extra'), 0, 600)); set_setting('report_attach', post('attach') === '1' ? '1' : '0'); set_setting('report_skip_empty', post('skip_empty') === '1' ? '1' : '0');
        set_setting('report_weekly_on', post('weekly_on') === '1' ? '1' : '0'); set_setting('report_weekly_day', (string)max(0, min(6, (int)post('weekly_day'))));
        flash(t('saved')); $back();
    }
    if ($act === 'send') {
        [$ok, $note] = rp_send($cid, $day, $kind);
        if ($ok > 0) flash(str_replace('{n}', (string)$ok, t('rp_sent_ok')) . ($note ? ' (' . $note . ')' : ''));
        else flash(($note === 'no_recipient' ? t('rp_no_recipient') . ' — ' . t('rp_no_recipient_hint') : t('rp_sent_fail') . ' : ' . $note), 'err');
        $back();
    }
}

if ($a === 'xlsx' || $a === 'print') {
    if ($kind === 'weekly') {
        $w = rp_week($cid, $day);
        if ($a === 'xlsx') {
            $b = new XlsxBook(); $s = $b->sheet(t('rp_title_weekly'), ['rtl' => lang() === 'ar', 'footer' => 'Mahd — ' . $w['creche']]);
            $s->title(t('rp_title_weekly') . ' — ' . $w['creche'], 6)->subtitle(date('d/m/Y', strtotime($w['start'])) . ' → ' . date('d/m/Y', strtotime($w['end'])), 6)->blank();
            $s->header([t('date'), t('rp_present'), t('rp_absent_total'), t('late'), t('rp_collected_today') . ' (' . $w['cur'] . ')', t('rp_activity')], [22, 12, 16, 10, 22, 12]);
            foreach ($w['days'] as $d) $s->row([rp_day_label($d['day']), $d['present'] . ' / ' . $d['active'], $d['absent'] + $d['sick'] + $d['excused'], $d['late'], $d['cash'], $d['acts']], ['t', 'c', 'i', 'i', 'm', 'i']);
            $s->total([t('total'), '', '', '', $w['cash'], $w['acts']], ['t', 't', 't', 't', 'm', 'i']);
            $b->download('resume-semaine-' . $day . '.xlsx');
        }
        doc_open(t('rp_title_weekly'), date('d/m/Y', strtotime($w['start'])) . ' → ' . date('d/m/Y', strtotime($w['end'])));
        doc_kpis([[t('rp_collected_week'), rp_money($w['cash'], $w['cur']), 'ok'], [t('rp_avg_present'), $w['avgPresent'], ''], [t('rp_unpaid'), count($w['month']['unpaid']), $w['month']['unpaid'] ? 'bad' : 'ok'], [t('rp_activity'), $w['acts'], '']]);
        doc_gauge($w['month']['pct'], t('rp_gauge_month') . ' ' . $w['period'], rp_money($w['month']['paid'], $w['cur']) . ' / ' . rp_money($w['month']['due'], $w['cur']), t('rp_rest_month') . ' : ' . rp_money($w['month']['rest'], $w['cur']));
        doc_table([t('date'), t('rp_present'), t('rp_absent_total'), t('late'), t('rp_collected_today')], array_map(fn($d) => [rp_day_label($d['day']), $d['present'] . ' / ' . $d['active'], $d['absent'] + $d['sick'] + $d['excused'], $d['late'], rp_money($d['cash'], $w['cur'])], $w['days']), ['l', 'c', 'c', 'c', 'n'], [t('total'), '', '', '', rp_money($w['cash'], $w['cur'])]);
        doc_close();
    }
    $r = rp_data($cid, $day);
    if ($a === 'xlsx') rp_xlsx($r)->download('rapport-' . $day . '.xlsx');
    rp_doc($r);
}

$rcfg = rp_cfg($cid); $to = rp_recipients($cid);
$directors = rows("SELECT id,name,email FROM users WHERE creche_id=? AND role='director' AND active=1 ORDER BY name", [$cid]);
$hist = rows('SELECT * FROM report_log WHERE creche_id=? ORDER BY id DESC LIMIT 12', [$cid]);
$q = fn(array $o = []) => url('report', ['day' => $day, 'kind' => $kind] + $o);
$preview = $kind === 'weekly' ? rp_week_html(rp_week($cid, $day)) : rp_email_html(rp_data($cid, $day));
$cfgSel = $rcfg['users'];
?>
<div class="row between wrap"><h1>📊 <?= e(t('rp_page_title')) ?></h1>
  <div class="row wrap">
    <a class="btn small" href="<?= e(url('reports')) ?>">← <?= e(rx('Rapports', 'التقارير', 'Reports')) ?></a>
    <form method="get" class="row"><input type="hidden" name="p" value="report"><input type="hidden" name="kind" value="<?= e($kind) ?>"><input type="date" name="day" value="<?= e($day) ?>" data-autosubmit></form>
    <a class="btn small <?= $kind === 'daily' ? 'primary' : '' ?>" href="<?= e(url('report', ['day' => $day, 'kind' => 'daily'])) ?>"><?= e(t('rp_title_daily')) ?></a>
    <a class="btn small <?= $kind === 'weekly' ? 'primary' : '' ?>" href="<?= e(url('report', ['day' => $day, 'kind' => 'weekly'])) ?>"><?= e(t('rp_week_report')) ?></a></div></div>
<div class="row wrap">
  <a class="btn" href="<?= e($q(['a' => 'xlsx'])) ?>">📊 <?= e(t('rp_excel')) ?></a>
  <a class="btn" target="_blank" href="<?= e($q(['a' => 'print'])) ?>">📄 <?= e(t('rp_pdf')) ?></a>
  <form method="post" class="row" id="rp-send" data-confirm="<?= e(t('rp_send_confirm')) ?>"><?= csrf_field() ?><input type="hidden" name="act" value="send"><input type="hidden" name="day" value="<?= e($day) ?>"><input type="hidden" name="kind" value="<?= e($kind) ?>"><button class="btn primary">✉ <?= e(t('rp_send_now')) ?></button></form>
  <span class="muted small"><?= e(t('rp_to')) ?> : <?= $to ? e(implode(', ', $to)) : '<b>' . e(t('rp_no_recipient')) . '</b> — ' . e(t('rp_no_recipient_hint')) ?></span></div>
<div class="card" style="background:#fff;color:#1D2B3A;margin-top:12px"><?= $preview ?></div>

<h2><?= e(t('rp_settings')) ?></h2>
<?php if (mail_cfg()): ?><p class="alert ok">✔ <?= e(t('rp_smtp_ok')) ?></p><?php else: ?><p class="alert warn"><?= e(t('rp_smtp_missing')) ?><br><small class="ltr" style="display:block;opacity:.85"><?= e(mail_diag()) ?></small></p><?php endif; ?>
<form method="post" class="rpf"><?= csrf_field() ?><input type="hidden" name="act" value="config"><input type="hidden" name="day" value="<?= e($day) ?>"><input type="hidden" name="kind" value="<?= e($kind) ?>">
  <div class="card">
    <h3>📅 <?= e(t('rp_sec_daily')) ?></h3>
    <label class="check"><input type="checkbox" name="on" value="1" <?= $rcfg['on'] ? 'checked' : '' ?>> <?= e(t('rp_on')) ?></label>
    <div class="fld2">
      <label><?= e(t('rp_time_label')) ?><input type="time" name="time" value="<?= e($rcfg['time']) ?>"></label>
      <label><?= e(t('rp_lang')) ?><select name="lang"><?php foreach (['fr' => 'Français', 'ar' => 'العربية', 'en' => 'English'] as $k => $n): ?><option value="<?= $k ?>" <?= $rcfg['lang'] === $k ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select></label>
    </div>
    <div class="flbl"><?= e(t('rp_days')) ?></div>
    <div class="chips"><?php for ($d = 0; $d <= 6; $d++): ?><label class="chip"><input type="checkbox" name="days[]" value="<?= $d ?>" <?= in_array($d, $rcfg['days'], true) ? 'checked' : '' ?>><span><?= e(t('rp_dow_' . $d)) ?></span></label><?php endfor; ?></div>
  </div>
  <div class="card">
    <h3>👥 <?= e(t('rp_recipients')) ?></h3>
    <?php foreach ($directors as $u): ?><label class="check"><input type="checkbox" name="users[]" value="<?= (int)$u['id'] ?>" <?= $cfgSel === null || in_array((int)$u['id'], $cfgSel, true) ? 'checked' : '' ?>> <span><?= e($u['name']) ?> <span class="muted small ltr"><?= e($u['email']) ?></span></span></label><?php endforeach; ?>
    <label class="top-gap"><?= e(t('rp_extra')) ?><textarea name="extra" rows="2" placeholder="proprietaire@exemple.com"><?= e((string)rp_set($cid, 'report_extra', '')) ?></textarea><span class="muted small"><?= e(t('rp_extra_hint')) ?></span></label>
  </div>
  <div class="card">
    <h3>⚙ <?= e(t('rp_sec_options')) ?></h3>
    <label class="check"><input type="checkbox" name="attach" value="1" <?= $rcfg['attach'] ? 'checked' : '' ?>> <?= e(t('rp_attach')) ?></label>
    <label class="check"><input type="checkbox" name="skip_empty" value="1" <?= $rcfg['skip_empty'] ? 'checked' : '' ?>> <?= e(t('rp_skip_empty')) ?></label>
  </div>
  <div class="card">
    <h3>🗓 <?= e(t('rp_sec_weekly')) ?></h3>
    <label class="check"><input type="checkbox" name="weekly_on" value="1" <?= $rcfg['weekly_on'] ? 'checked' : '' ?>> <?= e(t('rp_weekly_on')) ?></label>
    <div class="fld2"><label><?= e(t('rp_weekly_day')) ?><select name="weekly_day"><?php for ($d = 0; $d <= 6; $d++): ?><option value="<?= $d ?>" <?= $rcfg['weekly_day'] === $d ? 'selected' : '' ?>><?= e(t('rp_dow_' . $d)) ?></option><?php endfor; ?></select></label></div>
  </div>
  <button class="btn primary"><?= e(t('save')) ?></button>
</form>

<h2><?= e(t('rp_history')) ?></h2>
<div class="card"><table><tr><th><?= e(t('date')) ?></th><th><?= e(t('rp_page_title')) ?></th><th><?= e(t('rp_to')) ?></th><th><?= e(t('rp_result')) ?></th></tr>
<?php foreach ($hist as $h): ?><tr><td class="ltr"><?= e(substr($h['sent_at'], 0, 16)) ?></td><td><?= e($h['kind'] === 'weekly' ? t('rp_week_report') : t('rp_title_daily')) ?> <span class="muted ltr"><?= e($h['day']) ?></span></td><td class="small"><?= e($h['recipients']) ?></td><td><?= $h['ok'] ? '<span class="tag ok">✔</span>' : '<span class="tag bad">✗</span> <span class="muted small">' . e($h['note']) . '</span>' ?></td></tr>
<?php endforeach; if (!$hist) echo '<tr><td colspan="4" class="muted">' . e(t('none')) . '</td></tr>'; ?></table></div>
<script nonce="<?= csp_nonce() ?>">
// « Envoyer maintenant » enregistre d'abord le formulaire de réglages (adresses saisies mais pas encore enregistrées), puis envoie.
(function () {
  var s = document.getElementById('rp-send'), c = document.querySelector('form.rpf');
  if (!s || !c || !window.fetch) return;
  s.addEventListener('submit', function (e) {
    if (e.defaultPrevented || s._ok) return;   // annulé à la confirmation, ou déjà enregistré
    e.preventDefault();
    var done = function () { s._ok = true; s.submit(); };
    fetch(location.href, { method: 'POST', body: new URLSearchParams(new FormData(c)), credentials: 'same-origin' }).then(done, done);
  });
})();
</script>
