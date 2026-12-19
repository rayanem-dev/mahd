<?php
/** Rendu d'une page légale (pas de connexion requise). $doc = 'privacy' | 'terms'. */
$all = require __DIR__ . '/../src/legal.php';
$d = ($all[lang()] ?? $all['fr'])[$doc];   // pas de texte légal anglais validé : repli sur le français
?><!doctype html>
<html lang="<?= lang() ?>" dir="<?= dir_attr() ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($d['title']) ?> — Mahd</title><?= chrome_head() ?>
<style>.legal{max-width:760px;margin:0 auto;padding:20px 16px 60px;line-height:1.75}.legal h1{margin:.4em 0 .1em}.legal h2{font-size:1.05rem;margin:1.6em 0 .3em}.legal ul{padding-inline-start:1.2em}</style></head>
<body><main class="legal">
<p style="text-align:center"><span id="install" class="auth-install"></span></p>
<p><a href="<?= e(url('login')) ?>">← <?= e(t('back')) ?></a></p>
<h1><?= e($d['title']) ?></h1><p class="muted"><?= e($d['updated']) ?></p>
<?php foreach ($d['sections'] as [$h, $items]): ?>
  <h2><?= e($h) ?></h2>
  <?php foreach ($items as $it): ?>
    <?php if (is_array($it)): ?><ul><?php foreach (array_slice($it, 1) as $li): ?><li><?= e($li) ?></li><?php endforeach; ?></ul>
    <?php else: ?><p><?= e($it) ?></p><?php endif; ?>
  <?php endforeach; ?>
<?php endforeach; ?>
</main><?= chrome_foot() ?></body></html>
