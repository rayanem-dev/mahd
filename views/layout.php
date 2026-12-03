<?php
$nav = [
    'dashboard' => ['🏠', t('dashboard')], 'children' => ['🧸', t('children')], 'parents' => ['👪', t('parents')],
    'staff' => ['👩‍🏫', t('staff')], 'attendance' => ['🕘', t('attendance')], 'payments' => ['💰', t('payments')],
    'messages' => ['💬', t('messages')], 'settings' => ['⚙️', t('settings')],
];
if (is_super()) { $nav['clients'] = ['📇', t('ms_clients')]; $nav['creches'] = ['🏫', t('creches')]; }
?><!doctype html>
<html lang="<?= lang() ?>" dir="<?= dir_attr() ?>"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e(creche()['name'] ?? t('app')) ?> — <?= e(t('app')) ?></title>
<?= chrome_head() ?></head>
<body>
<header class="top">
  <button class="burger" onclick="document.body.classList.toggle('nav-open')" aria-label="menu">☰</button>
  <strong class="brand"><img src="<?= e(cr_logo_url(creche()) ?: (($GLOBALS['cfg']['base_url'] ?? '') . '/assets/logo-mark.png')) ?>" alt="<?= e(creche()['name'] ?? 'Mahd') ?>" style="object-fit:contain;<?= cr_logo_url(creche()) ? 'background:#fff;border-radius:8px;padding:2px;max-width:90px' : '' ?>"> <span><?= e(creche()['name'] ?? t('app')) ?></span></strong>
  <span class="grow"></span>
  <span class="muted"><?= e(user()['name']) ?></span>
  <span id="install"></span>
  <a class="btn small" href="<?= e(url('logout')) ?>"><?= e(t('logout')) ?></a>
</header>
<?php /* multisite : bandeau d'accès support ou d'état de licence */
$msBar = null;
if (ms_in_support()) $msBar = ['support', e(t('ms_support_mode')) . ' — ' . e(t('ms_support_connected')) . ' <strong>' . e(user()['name']) . '</strong> (' . e(creche()['name'] ?? '') . ') ' . e(t('ms_support_until')) . ' ' . e(date('H:i', (int)($_SESSION['ms_until'] ?? 0)))];
elseif (!is_super() && cid()) {
    $ms = ms_state(cid());
    if ($ms['state'] === 'essai' && $ms['days_left'] !== null) $msBar = [$ms['days_left'] <= 3 ? 'warn' : 'info', e(str_replace('{n}', (string)$ms['days_left'], t('ms_banner_trial')))];
    elseif ($ms['state'] === 'actif' && $ms['days_left'] !== null && $ms['days_left'] <= 7) $msBar = ['warn', e(str_replace('{date}', (string)$ms['end'], t('ms_banner_license')))];
    elseif ($ms['state'] === 'grace') $msBar = ['bad', e(str_replace(['{date}', '{email}'], [(string)$ms['grace_end'], ms_cfg('contact_email')], t('ms_banner_grace')))];
}
if ($msBar): ?><div class="msbar <?= $msBar[0] ?>"><span><?= $msBar[1] ?></span>
  <?php if ($msBar[0] === 'support'): ?><form method="post" action="<?= e(url('support')) ?>"><?= csrf_field() ?><input type="hidden" name="act" value="stop"><button class="btn small"><?= e(t('ms_back_admin')) ?></button></form><?php endif; ?></div><?php endif; ?>
<div class="shell">
  <nav class="side">
    <?php foreach ($nav as $k => [$ic, $label]): ?>
      <a href="<?= e(url($k)) ?>" class="<?= $page === $k ? 'on' : '' ?>"><span><?= $ic ?></span> <?= e($label) ?></a>
    <?php endforeach; ?>
    <a href="<?= e(url('photos')) ?>" class="<?= $page === 'photos' ? 'on' : '' ?>"><span>📷</span> <?= e(rx('Photos', 'الصور', 'Photos')) ?></a>
    <?php if (is_director()): ?>
      <a href="<?= e(url('report')) ?>" class="<?= $page === 'report' ? 'on' : '' ?>"><span>📊</span> <?= e(t('nav_report')) ?></a>
      <a href="<?= e(url('reports')) ?>" class="<?= $page === 'reports' ? 'on' : '' ?>"><span>📑</span> <?= e(rx('Rapports', 'التقارير', 'Reports')) ?></a>
      <a href="<?= e(url('activity')) ?>" class="<?= $page === 'activity' ? 'on' : '' ?>"><span>🧾</span> <?= e(t('nav_activity')) ?></a>
      <a href="<?= e(url('users')) ?>" class="<?= $page === 'users' ? 'on' : '' ?>"><span>🔑</span> <?= e(t('users')) ?></a><?php endif; ?>
  </nav>
  <main>
    <?php foreach (flash() as [$type, $msg]): ?><div class="alert <?= e($type) ?>"><?= e($msg) ?></div><?php endforeach; ?>
    <?= $content ?>
  </main>
</div>
<script src="<?= e($GLOBALS['cfg']['base_url'] ?? '') ?>/assets/app.js"></script>
<?= chrome_foot() ?>
</body></html>
