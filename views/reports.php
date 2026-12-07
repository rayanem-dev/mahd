<?php
require_perm('finance');
$cat = rx_catalog(); $key = (string)($_GET['r'] ?? ''); $x = (string)($_GET['x'] ?? '');
$cur = setting('currency_label', 'DA');
if ($key !== '' && isset($cat[$key])) {
    $P = rx_params(); $ds = ($cat[$key]['f'])(cid(), $P);
    if ($x === 'xlsx') rx_xlsx($ds, $cur, 'rapport-' . $key . '-' . date('Ymd') . '.xlsx');
    if ($x === 'print') rx_print($ds, $cur);
    $meta = $cat[$key]; $want = $meta['p']; $secs = in_array('section', $want, true) ? rx_sections(cid()) : [];
    ?>
    <div class="row between wrap"><h1>📑 <?= e($ds['title']) ?></h1><a class="btn" href="<?= e(url('reports')) ?>"><?= e(t('back')) ?></a></div>
    <p class="muted"><?= e($ds['sub']) ?></p>
    <form class="card row wrap" method="get" action="<?= e(url('reports')) ?>"><input type="hidden" name="p" value="reports"><input type="hidden" name="r" value="<?= e($key) ?>">
      <?php if (in_array('month', $want, true)): ?><label><?= e(t('period')) ?> <input data-autosubmit type="month" name="month" value="<?= e($P['month']) ?>"></label><?php endif; ?>
      <?php if (in_array('year', $want, true)): ?><label><?= e(rx('Année', 'السنة', 'Year')) ?> <input data-autosubmit type="number" name="year" min="2000" max="2100" value="<?= e($P['year']) ?>" style="width:90px"></label><?php endif; ?>
      <?php if (in_array('from', $want, true)): ?><label><?= e(rx('Du', 'من', 'From')) ?> <input data-autosubmit type="date" name="from" value="<?= e($P['from']) ?>"></label><label><?= e(rx('Au', 'إلى', 'To')) ?> <input data-autosubmit type="date" name="to" value="<?= e($P['to']) ?>"></label><?php endif; ?>
      <?php if (in_array('days', $want, true)): ?><label><?= e(rx('Au moins (jours)', 'على الأقل (أيام)', 'At least (days)')) ?> <input data-autosubmit type="number" name="days" min="1" max="60" value="<?= (int)$P['days'] ?>" style="width:80px"></label><?php endif; ?>
      <?php if ($secs || in_array('section', $want, true)): ?><label><?= e(t('section')) ?> <select data-autosubmit name="section"><option value=""><?= e(rx('Toutes', 'الكل', 'All')) ?></option><?php foreach ($secs as $sc): ?><option<?= $sc === $P['section'] ? ' selected' : '' ?>><?= e($sc) ?></option><?php endforeach; ?></select></label><?php endif; ?>
      <?php if ($want): ?><button class="btn"><?= e(rx('Afficher', 'عرض', 'Show')) ?></button><?php endif; ?>
    </form>
    <?php $q = $_GET; unset($q['x']); $q['p'] = 'reports'; ?>
    <p class="row wrap"><a class="btn primary" href="<?= e('?' . http_build_query($q + ['x' => 'xlsx'])) ?>">📊 <?= e(t('export_excel')) ?></a>
      <a class="btn" target="_blank" href="<?= e('?' . http_build_query($q + ['x' => 'print'])) ?>">📄 <?= e(t('export_pdf')) ?></a></p>
    <?php rx_screen($ds, $cur); return; }
?>
<h1>📑 <?= e(rx('Rapports', 'التقارير', 'Reports')) ?></h1>
<p class="muted"><?= e(rx('Choisissez un rapport : affichage à l\'écran, puis export Excel ou PDF.', 'اختر تقريرا: عرض على الشاشة ثم تصدير Excel أو PDF.', 'Pick a report: view it on screen, then export to Excel or PDF.')) ?></p>
<h2><?= e(rx('Rapport journalier et hebdomadaire', 'التقرير اليومي والأسبوعي', 'Daily and weekly report')) ?></h2>
<div class="grid2">
  <a class="card" href="<?= e(url('report')) ?>" style="text-decoration:none;color:inherit"><strong>📊 <?= e(rx('Rapport journalier', 'التقرير اليومي', 'Daily report')) ?></strong><br><span class="muted small"><?= e(rx('Aperçu du jour, export Excel / PDF, envoi par e-mail et envoi automatique.', 'معاينة اليوم، تصدير Excel / PDF، إرسال بالبريد والإرسال التلقائي.', 'Day preview, Excel / PDF export, e-mail and automatic sending.')) ?></span></a>
  <a class="card" href="<?= e(url('report', ['kind' => 'weekly'])) ?>" style="text-decoration:none;color:inherit"><strong>📈 <?= e(rx('Rapport hebdomadaire', 'التقرير الأسبوعي', 'Weekly report')) ?></strong><br><span class="muted small"><?= e(rx('Résumé de la semaine, même options d\'export et d\'envoi.', 'ملخص الأسبوع بنفس خيارات التصدير والإرسال.', 'Week summary, same export and sending options.')) ?></span></a>
</div>
<?php foreach (rx_groups() as $g => $gl): ?>
  <h2><?= e($gl) ?></h2>
  <div class="grid2">
  <?php foreach ($cat as $k => $m) if ($m['g'] === $g): ?>
    <a class="card" href="<?= e(url('reports', ['r' => $k])) ?>" style="text-decoration:none;color:inherit"><strong><?= e(rx_pick($m['t'])) ?></strong><br><span class="muted small"><?= e(rx_pick($m['d'])) ?></span></a>
  <?php endif; ?>
  </div>
<?php endforeach; ?>
