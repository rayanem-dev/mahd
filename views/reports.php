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
<?php
$gIcon = ['daily' => ['📅', '#4a6fa5'], 'kids' => ['👶', '#e0833b'], 'att' => ['✅', '#14866d'], 'money' => ['💰', '#b87500'], 'staff' => ['👩‍🏫', '#6a5acd'], 'health' => ['🩺', '#d64545'], 'comm' => ['💬', '#2e8fb8'], 'dir' => ['📈', '#5a6b7f']];
$rIcon = ['headcount' => '👥', 'moves' => '🔁', 'classlist' => '📋', 'birthdays' => '🎂', 'att_month' => '🗓️', 'att_grid' => '🧾', 'long_absent' => '🛏️', 'late_arrivals' => '⏰',
    'unpaid_aging' => '⏳', 'cash_period' => '💵', 'financial' => '🏦', 'expenses_list' => '🧮', 'payroll' => '💼', 'staff_ratio' => '⚖️', 'allergies' => '🥜', 'vaccines_late' => '💉',
    'pickups' => '🚪', 'parents_dir' => '📒', 'messages_log' => '✉️', 'missing_contact' => '📵', 'dashboard' => '🧭'];
$rcCard = function (string $href, string $icon, string $tone, string $title, string $desc): string {
    return '<a class="rc-card" style="--rc:' . e($tone) . '" href="' . e($href) . '"><span class="rc-ic">' . $icon . '</span><span class="rc-tx"><strong>' . e($title) . '</strong><span class="muted small">' . e($desc) . '</span></span><span class="rc-go" aria-hidden="true">›</span></a>';
};
?>
<h2 class="rc-h" style="--rc:<?= $gIcon['daily'][1] ?>"><span class="rc-hi"><?= $gIcon['daily'][0] ?></span><?= e(rx('Rapport journalier et hebdomadaire', 'التقرير اليومي والأسبوعي', 'Daily and weekly report')) ?></h2>
<div class="rc-grid">
  <?= $rcCard(url('report'), '📊', '#4a6fa5', rx('Rapport journalier', 'التقرير اليومي', 'Daily report'), rx('Aperçu du jour (présences, menu, sieste, caisse…), export Excel / PDF, envoi par e-mail et envoi automatique.', 'معاينة اليوم (الحضور، القائمة، القيلولة، الصندوق…)، تصدير Excel / PDF، إرسال بالبريد وإرسال تلقائي.', 'Today at a glance (attendance, menu, nap, cash…), Excel / PDF export, e-mail and automatic sending.')) ?>
  <?= $rcCard(url('report', ['kind' => 'weekly']), '📈', '#2e8fb8', rx('Rapport hebdomadaire', 'التقرير الأسبوعي', 'Weekly report'), rx('Résumé de la semaine, mêmes options d\'export et d\'envoi.', 'ملخص الأسبوع، نفس خيارات التصدير والإرسال.', 'Summary of the week, same export and sending options.')) ?>
</div>
<?php foreach (rx_groups() as $g => $gl): $gi = $gIcon[$g] ?? ['📑', '#5a6b7f']; ?>
  <h2 class="rc-h" style="--rc:<?= e($gi[1]) ?>"><span class="rc-hi"><?= $gi[0] ?></span><?= e($gl) ?></h2>
  <div class="rc-grid">
  <?php foreach ($cat as $k => $m) if ($m['g'] === $g): ?>
    <?= $rcCard(url('reports', ['r' => $k]), $rIcon[$k] ?? '📑', $gi[1], rx_pick($m['t']), rx_pick($m['d'])) ?>
  <?php endif; ?>
  </div>
<?php endforeach; ?>
