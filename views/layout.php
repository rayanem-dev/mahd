<?php
$nav = [
    'dashboard' => ['🏠', t('dashboard')], 'children' => ['🧸', t('children')], 'parents' => ['👪', t('parents')],
    'staff' => ['👩‍🏫', t('staff')], 'attendance' => ['🕘', t('attendance')], 'payments' => ['💰', t('payments')],
    'messages' => ['💬', t('messages')], 'settings' => ['⚙️', t('settings')],
];
if (is_super()) $nav['creches'] = ['🏫', t('creches')];
$other = lang() === 'ar' ? 'fr' : 'ar';
?><!doctype html>
<html lang="<?= lang() ?>" dir="<?= dir_attr() ?>"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e(creche()['name'] ?? t('app')) ?> — <?= e(t('app')) ?></title>
<link rel="icon" href="<?= e($GLOBALS['cfg']['base_url'] ?? '') ?>/assets/favicon.png"><link rel="stylesheet" href="<?= e($GLOBALS['cfg']['base_url'] ?? '') ?>/assets/app.css"></head>
<body>
<header class="top">
  <button class="burger" onclick="document.body.classList.toggle('nav-open')" aria-label="menu">☰</button>
  <strong class="brand"><img src="<?= e($GLOBALS['cfg']['base_url'] ?? '') ?>/assets/logo-mark.png" alt="Mahd"> <?= e(creche()['name'] ?? t('app')) ?></strong>
  <span class="grow"></span>
  <span class="muted"><?= e(user()['name']) ?></span>
  <a class="btn small" href="?p=<?= e($page) ?>&lang=<?= $other ?>"><?= strtoupper($other) ?></a>
  <a class="btn small" href="<?= e(url('logout')) ?>"><?= e(t('logout')) ?></a>
</header>
<div class="shell">
  <nav class="side">
    <?php foreach ($nav as $k => [$ic, $label]): ?>
      <a href="<?= e(url($k)) ?>" class="<?= $page === $k ? 'on' : '' ?>"><span><?= $ic ?></span> <?= e($label) ?></a>
    <?php endforeach; ?>
    <?php if (is_director()): ?><a href="<?= e(url('users')) ?>" class="<?= $page === 'users' ? 'on' : '' ?>"><span>🔑</span> <?= e(t('users')) ?></a><?php endif; ?>
  </nav>
  <main>
    <?php foreach (flash() as [$type, $msg]): ?><div class="alert <?= e($type) ?>"><?= e($msg) ?></div><?php endforeach; ?>
    <?= $content ?>
  </main>
</div>
<script src="<?= e($GLOBALS['cfg']['base_url'] ?? '') ?>/assets/app.js"></script>
</body></html>
