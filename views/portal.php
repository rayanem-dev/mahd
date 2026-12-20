<?php
/* Portail parents (lecture seule). Page publique autonome : connexion par téléphone ou e-mail, puis suivi des enfants du parent. */
$err = ''; $nav = (string)($_GET['a'] ?? '');
if (is_post() && ($_POST['act'] ?? '') === 'logout') { unset($_SESSION['portal']); redirect(url('portal')); }
if (is_post() && ($_POST['act'] ?? '') === 'login') {
    $r = pt_login((string)($_POST['ident'] ?? ''), (string)($_POST['password'] ?? ''), (string)($_POST['creche_code'] ?? ''));
    if ($r === null) redirect(url('portal'));
    $err = $r;
}
$S = pt_session();
if ($S && is_post() && ($_POST['act'] ?? '') === 'avatar') {   // seule écriture permise au parent : la photo de profil de SON enfant
    $kid = row('SELECT c.id, c.first_name, c.last_name FROM children c JOIN child_parent cp ON cp.child_id=c.id WHERE c.id=? AND c.creche_id=? AND cp.parent_id=?', [(int)($_POST['child_id'] ?? 0), $S['cid'], $S['pid']]);
    $err = $kid ? ph_avatar_store($_FILES['avatar'] ?? [], (int)$S['cid'], (int)$kid['id']) : 'file';
    if (!$kid) { $_SESSION['pt_flash'] = ph_avatar_error('file'); }
    elseif ($err) $_SESSION['pt_flash'] = ph_avatar_error($err);
    else { act_log('child.avatar', 'child', (int)$kid['id'], child_name($kid), rx('par le parent', 'من الولي', 'by the parent'), (int)$S['cid'], ['id' => null, 'name' => (string)val('SELECT full_name FROM parents WHERE id=? AND creche_id=?', [$S['pid'], $S['cid']]), 'role' => 'parent']); }
    redirect(url('portal'));
}
if ($S && $nav === 'card' && rp_set((int)$S['cid'], 'parent_card', '0') === '1') {   // carte de SON enfant seulement, si la direction l'autorise
    $kid = row('SELECT c.* FROM children c JOIN child_parent cp ON cp.child_id=c.id WHERE c.id=? AND c.creche_id=? AND cp.parent_id=? AND c.status=\'active\'', [(int)($_GET['id'] ?? 0), $S['cid'], $S['pid']]);
    if ($kid) { echo cards_page([['c' => $kid, 'phone' => (string)val('SELECT phone FROM parents WHERE id=? AND creche_id=?', [$S['pid'], $S['cid']])]], (string)val('SELECT name FROM creches WHERE id=?', [$S['cid']]), t('child_card')); exit; }
    redirect(url('portal'));
}
$GLOBALS['brand_creche'] = $brandC = $S ? row('SELECT * FROM creches WHERE id=?', [$S['cid']]) : brand_public();
$D = $S ? pt_data($S['cid'], $S['pid']) : null;
$M = fn($n) => "\u{2066}" . rp_money($n, $D['cur'] ?? 'DA') . "\u{2069}";
$L = fn($x) => "\u{2066}" . $x . "\u{2069}";
?><!doctype html>
<html lang="<?= lang() ?>" dir="<?= dir_attr() ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>Mahd — <?= e(t('pt_title')) ?></title><?= chrome_head() ?></head>
<body class="<?= $S ? 'pt' : 'auth' ?>"><?php if ($S): ?><div class="pt-wrap"><?php endif; ?>
<?php if (!$S): ?>
<form method="post" class="card auth-card"><?= csrf_field() ?><input type="hidden" name="act" value="login">
  <?= brand_logo_img($brandC, '<img class="logo-login" src="' . e($GLOBALS['cfg']['base_url'] ?? '') . '/assets/logo-' . (lang() === 'ar' ? 'ar' : 'fr') . '.png" alt="Mahd">') ?>
  <h2><?= e($brandC ? $brandC['name'] . ' — ' : '') ?><?= e(t('pt_title')) ?></h2>
  <?php if ($err === 'bad'): ?><p class="alert err"><?= e(t('pt_bad')) ?></p><?php elseif ($err === 'wait'): ?><p class="alert err"><?= e(lg_wait_msg((int)($GLOBALS['pt_wait'] ?? 5))) ?></p><?php elseif ($err === 'suspended'): ?><p class="alert err"><?= e(t('pt_suspended')) ?></p><?php endif; ?>
  <label><?= e(rx('Code de la crèche', 'رمز الحضانة', 'Crèche code')) ?><input name="creche_code" class="ltr" value="<?= e($brandC['slug'] ?? '') ?>" autocapitalize="none" spellcheck="false"></label>
  <label><?= e(t('pt_ident')) ?><input name="ident" class="ltr" autocomplete="username" required autofocus></label>
  <label><?= e(t('password')) ?><input type="password" name="password" autocomplete="current-password" required></label>
  <button class="btn primary"><?= e(t('login')) ?></button>
  <p class="muted"><?= e(t('pt_help')) ?></p><?= brand_powered_html() ?>
</form>
<?php else: $cr = $D['creche']; $first = trim(explode(' ', (string)$D['parent']['full_name'])[0]); $hr = (int)date('G');
  $hello = $hr < 12 ? rx('Bonjour', 'صباح الخير', 'Good morning') : ($hr < 18 ? rx('Bonjour', 'مرحبا', 'Hello') : rx('Bonsoir', 'مساء الخير', 'Good evening'));
  $wa = pt_wa((string)($cr['phone'] ?? ''), $D['cc']); ?>
<div class="pt-hero">
  <form method="post" class="pt-out"><?= csrf_field() ?><input type="hidden" name="act" value="logout"><button class="btn small"><?= e(t('logout')) ?></button></form>
  <?php if (cr_logo_url($cr)): ?><img src="<?= e(cr_logo_url($cr)) ?>" alt="" class="pt-logo"><?php endif; ?>
  <div class="pt-hi"><?= e($hello) ?> <?= e($first) ?> 👋</div><div class="pt-sub"><?= e($cr['name']) ?></div>
  <div class="pt-quick">
    <?php if (!empty($cr['phone'])): ?><a href="tel:<?= e(preg_replace('/[^\d+]/', '', $cr['phone'])) ?>">📞 <span><?= e(rx('Appeler', 'اتصال', 'Call')) ?></span></a><?php endif; ?>
    <?php if ($wa): ?><a href="https://wa.me/<?= e($wa) ?>" target="_blank" rel="noopener">💬 <span>WhatsApp</span></a><?php endif; ?>
    <?php if ($ml = cr_map_link($cr)): ?><a href="<?= e($ml) ?>" target="_blank" rel="noopener">📍 <span><?= e(rx('Itinéraire', 'الموقع', 'Directions')) ?></span></a><?php endif; ?>
    <a href="#pt-msgs">✉️ <span><?= e(t('pt_messages')) ?></span></a>
  </div>
</div>
<main class="pt-main">
<?php if (!empty($_SESSION['pt_flash'])): ?><p class="alert err"><?= e($_SESSION['pt_flash']) ?></p><?php unset($_SESSION['pt_flash']); endif; ?>
<?php if (!$D['kids']): ?><p class="card muted"><?= e(t('pt_nokids')) ?></p><?php endif; ?>
<?php foreach ($D['kids'] as $K): $k = $K['child']; $td = $K['today']; $stt = $K['stats'];
  if ($td && $td['check_in']) { $st = $td['check_out'] ? ['mid', '👋 ' . t('pt_left') . ' ' . $L(substr($td['check_out'], 0, 5))] : ['ok', '😊 ' . t('pt_here') . ' ' . $L(substr($td['check_in'], 0, 5))]; }
  elseif ($td && $td['status'] === 'sick') $st = ['bad', '🤒 ' . t('sick')];
  elseif ($td && $td['status'] === 'excused') $st = ['mid', '✓ ' . t('excused')];
  else $st = ['warn', '⏳ ' . t('pt_not_yet')];
  $restTotal = array_sum(array_column($K['months'], 'rest')); $lateVac = array_filter($K['vaccines'], fn($v) => $v['due_on'] < date('Y-m-d')); ?>
<section class="card pt-kid">
  <div class="pt-kid-head">
    <form method="post" enctype="multipart/form-data" class="pt-avwrap"><?= csrf_field() ?><input type="hidden" name="act" value="avatar"><input type="hidden" name="child_id" value="<?= (int)$k['id'] ?>">
      <?= ph_avatar_html($k, 56) ?>
      <label class="pt-cam" title="<?= e(rx('Changer la photo de profil', 'تغيير الصورة الشخصية', 'Change profile photo')) ?>">📷<input type="file" name="avatar" accept="image/jpeg,image/png,image/webp" data-autosubmit hidden></label></form>
    <div class="pt-id"><h2><?= e(child_name($k)) ?></h2><div class="muted"><?= e(age_label($k['birth_date'])) ?><?= $k['section'] ? ' · ' . e($k['section']) : '' ?></div></div>
  </div>
  <div class="pt-statebar"><span class="tag <?= $st[0] ?> pt-state"><?= e($st[1]) ?></span></div>
  <?php if ($K['birthday_in'] !== null && $K['birthday_in'] <= 7): ?><p class="pt-banner bday">🎂 <?= e($K['birthday_in'] === 0 ? rx('Joyeux anniversaire', 'عيد ميلاد سعيد', 'Happy birthday') . ' ' . $k['first_name'] . ' ! 🎉' : rx('Anniversaire de ' . $k['first_name'] . ' dans ' . $K['birthday_in'] . ' jour(s)', 'عيد ميلاد ' . $k['first_name'] . ' بعد ' . $K['birthday_in'] . ' يوم', $k['first_name'] . '\'s birthday in ' . $K['birthday_in'] . ' day(s)')) ?></p><?php endif; ?>
  <?php if ($K['photos_today']): ?><p class="pt-banner photo">📷 <?= e(rx($K['photos_today'] . ' nouvelle(s) photo(s) aujourd\'hui', $K['photos_today'] . ' صورة جديدة اليوم', $K['photos_today'] . ' new photo(s) today')) ?></p><?php endif; ?>
  <?php if ($restTotal > 0): ?><p class="pt-banner pay">💰 <?= e(rx('Reste à payer', 'المتبقي للدفع', 'Left to pay')) ?> : <strong><?= e($M($restTotal)) ?></strong></p><?php endif; ?>
  <?php if ($lateVac): ?><p class="pt-banner vac">💉 <?= e(rx('Un vaccin est à faire : ', 'تلقيح مطلوب: ', 'A vaccination is due: ')) ?><?= e(reset($lateVac)['name']) ?></p><?php endif; ?>

  <?php if ($td && $td['check_in'] && $td['nap'] !== null): ?><p class="pt-banner nap">😴 <?= e((int)$td['nap'] === 1 ? rx('A fait la sieste', 'نام قيلولة', 'Had a nap') : rx('Pas de sieste aujourd\'hui', 'لم ينم قيلولة اليوم', 'No nap today')) ?> · 📝 <?= e(trim((string)$td['day_note']) !== '' ? $td['day_note'] : rx('RAS', 'لا جديد', 'Nothing to report')) ?></p><?php endif; ?>
  <?php if (!empty($D['card_ok'])): ?><p class="muted small"><a href="<?= e(url('portal', ['a' => 'card', 'id' => (int)$k['id']])) ?>" target="_blank" rel="noopener">🪪 <?= e(rx('Imprimer la carte de ' . $k['first_name'], 'طباعة بطاقة ' . $k['first_name'], 'Print ' . $k['first_name'] . '\'s card')) ?></a></p><?php endif; ?>
  <?php if ($td && ($td['dropped_by'] || $td['picked_by'])): ?><p class="muted small">🚪 <?= $td['dropped_by'] ? e(rx('Déposé par', 'أحضره', 'Dropped by')) . ' <strong>' . e($td['dropped_by']) . '</strong> ' : '' ?><?= $td['picked_by'] ? ' · ' . e(rx('Récupéré par', 'استلمه', 'Picked up by')) . ' <strong>' . e($td['picked_by']) . '</strong>' : '' ?></p><?php endif; ?>

  <?php if ($K['photos']): ?>
  <details class="pt-sec" open><summary>📷 <?= e(rx('Photos', 'الصور', 'Photos')) ?> <span class="tag"><?= count($K['photos']) ?></span></summary>
    <div class="photogrid small" data-gallery><?php foreach ($K['photos'] as $ph): $cp = ($ph['caption'] ?: $ph['taken_on']); ?><a class="ph" href="<?= e(url('photo', ['id' => $ph['id']])) ?>" data-full="<?= e(url('photo', ['id' => $ph['id']])) ?>" data-dl="<?= e(url('photo', ['id' => $ph['id'], 'dl' => 1])) ?>" data-cap="<?= e($cp) ?>" title="<?= e($cp) ?>"><img loading="lazy" src="<?= e(url('photo', ['id' => $ph['id'], 's' => 't'])) ?>" alt=""></a><?php endforeach; ?></div>
    <p class="row wrap"><a class="btn small" href="<?= e(url('photo', ['zip' => 1, 'child' => $k['id']])) ?>">⬇ <?= e(rx('Télécharger tout l\'album', 'تنزيل الألبوم كاملا', 'Download the whole album')) ?></a></p>
    <p class="muted small"><?= e(rx('Touchez une photo pour l\'agrandir, la télécharger ou la partager. Merci de ne pas publier les photos où apparaissent d\'autres enfants.', 'المس الصورة لتكبيرها أو تنزيلها أو مشاركتها. نرجو عدم نشر الصور التي يظهر فيها أطفال آخرون.', 'Tap a photo to enlarge, download or share it. Please do not post photos showing other children.')) ?></p>
  </details>
  <?php endif; ?>

  <details class="pt-sec"<?= $K['photos'] ? '' : ' open' ?>><summary>🗓 <?= e(rx('Présence', 'الحضور', 'Attendance')) ?><?php if ($stt['rate'] !== null): ?> <span class="tag ok"><?= round($stt['rate'] * 100) ?> %</span><?php endif; ?></summary>
    <?php if ($stt['open']): ?><p class="muted small"><?= e(rx('Ce mois-ci', 'هذا الشهر', 'This month')) ?> : <strong><?= (int)$stt['present'] ?></strong> / <?= (int)$stt['open'] ?> <?= e(rx('jours', 'أيام', 'days')) ?></p>
    <div class="pt-bar"><i style="width:<?= (int)round($stt['rate'] * 100) ?>%"></i></div><?php endif; ?>
    <table><?php foreach ($K['att'] as $x): ?>
      <tr><td class="ltr"><?= e($x['day']) ?></td><td class="ltr"><?php
        if ($x['check_in']) echo e(substr($x['check_in'], 0, 5)) . ' → ' . ($x['check_out'] ? e(substr($x['check_out'], 0, 5)) : '…');
        elseif ($x['status'] === 'sick') echo '🤒 ' . e(t('sick')); elseif ($x['status'] === 'excused') echo '✓ ' . e(t('excused')); else echo '<span class="muted">' . e(t('absent')) . '</span>'; ?></td></tr>
    <?php endforeach; if (!$K['att']) echo '<tr><td class="muted">' . e(t('pt_none')) . '</td></tr>'; ?></table>
  </details>

  <details class="pt-sec"<?= $restTotal > 0 ? ' open' : '' ?>><summary>💰 <?= e(t('pt_payments')) ?><?= $restTotal > 0 ? ' <span class="tag bad">' . e($M($restTotal)) . '</span>' : ' <span class="tag ok">✓</span>' ?></summary>
    <table><?php foreach ($K['months'] as $m): $rest = $m['rest']; ?>
      <tr><td class="ltr" style="white-space:nowrap"><?= e($m['period']) ?></td><td style="white-space:nowrap"><?= e($M($m['due'])) ?></td>
        <td><span class="tag <?= $m['full'] ? 'ok' : ($m['paid'] > 0 ? 'mid' : 'bad') ?>"><?= e($m['full'] ? t('rc_full') : ($m['paid'] > 0 ? t('rc_partial') . ' — ' . t('rc_rest') . ' ' . $M($rest) : t('unpaid') . ' — ' . $M($rest))) ?></span></td></tr>
    <?php endforeach; if (!$K['months']) echo '<tr><td class="muted">—</td></tr>'; ?></table>
  </details>

  <?php if ($k['allergies'] || $k['medical_notes'] || $K['vaccines']): ?>
  <details class="pt-sec"><summary>🩺 <?= e(rx('Santé', 'الصحة', 'Health')) ?></summary>
    <?php if ($k['allergies']): ?><p>⚠️ <strong><?= e(t('allergies')) ?></strong> : <?= e($k['allergies']) ?></p><?php endif; ?>
    <?php if ($k['medical_notes']): ?><p>📝 <?= e($k['medical_notes']) ?></p><?php endif; ?>
    <?php foreach ($K['vaccines'] as $v): ?><p>💉 <?= e($v['name']) ?> — <span class="ltr"><?= e($v['due_on']) ?></span> <?= $v['due_on'] < date('Y-m-d') ? '<span class="tag bad">' . e(rx('en retard', 'متأخر', 'overdue')) . '</span>' : '' ?></p><?php endforeach; ?>
    <p class="muted small"><?= e(rx('Une information à corriger ? Dites-le à la crèche.', 'معلومة تحتاج تصحيحا؟ أخبروا الحضانة.', 'Something to correct? Tell the crèche.')) ?></p>
  </details>
  <?php endif; ?>
</section>
<?php endforeach; ?>

<?php if ($D['menu'] && ($D['menu']['lunch'] || $D['menu']['snack'])): ?>
<section class="card"><h3 style="margin-top:0">🍽 <?= e(rx('Au menu aujourd\'hui', 'قائمة اليوم', 'Today\'s menu')) ?></h3>
  <?php if ($D['menu']['lunch']): ?><p>🥘 <strong><?= e(t('lunch')) ?></strong> : <?= e($D['menu']['lunch']) ?></p><?php endif; ?>
  <?php if ($D['menu']['snack']): ?><p>🍎 <strong><?= e(t('snack')) ?></strong> : <?= e($D['menu']['snack']) ?></p><?php endif; ?>
  <?php if ($D['menu']['notes']): ?><p class="muted"><?= e($D['menu']['notes']) ?></p><?php endif; ?></section>
<?php endif; ?>

<section class="card"><h3 style="margin-top:0">🧾 <?= e(t('pt_receipts')) ?></h3><table>
<?php foreach ($D['pays'] as $p): ?>
  <tr><td class="ltr" style="white-space:nowrap"><?= e($p['paid_at']) ?></td><td><?= e($p['first_name']) ?></td><td style="white-space:nowrap"><strong><?= e($M($p['amount'])) ?></strong></td>
    <td><?php if ($p['token'] !== ''): ?><a class="btn small" target="_blank" rel="noopener" href="<?= e(rc_url($p['token'], lang())) ?>">🧾 <?= e(t('receipt')) ?></a><?php endif; ?></td></tr>
<?php endforeach; if (!$D['pays']) echo '<tr><td class="muted">' . e(t('pt_none')) . '</td></tr>'; ?></table></section>

<section class="card" id="pt-msgs"><h3 style="margin-top:0">✉️ <?= e(t('pt_messages')) ?></h3>
<?php foreach ($D['msgs'] as $m): ?><div class="line"><span class="muted ltr"><?= e(substr((string)$m['at'], 0, 16)) ?></span> <span class="tag"><?= e(t('k_' . $m['kind'])) ?></span><br><?= nl2br(e($m['body'])) ?></div>
<?php endforeach; if (!$D['msgs']) echo '<p class="muted">' . e(t('pt_none')) . '</p>'; ?></section>

<section class="card muted small center">🕘 <?= e(rx('Horaires', 'الأوقات', 'Opening hours')) ?> : <span class="ltr"><?= e(substr((string)$cr['open_time'], 0, 5)) ?> – <?= e(substr((string)$cr['close_time'], 0, 5)) ?></span><?= !empty($cr['phone']) ? ' · 📞 <span class="ltr">' . e($cr['phone']) . '</span>' : '' ?><?= !empty($cr['address']) ? '<br>' . (($ml = cr_map_link($cr)) ? '<a href="' . e($ml) . '" target="_blank" rel="noopener">📍 ' . e($cr['address']) . '</a>' : '📍 ' . e($cr['address'])) : '' ?></section>
</main>
<script src="<?= e(asset_url('assets/gallery.js')) ?>"></script>
<?php endif; ?>
<?php if ($S): ?><p class="muted center small" style="margin:14px"><?= e(cr_powered()) ?></p></div><?php endif; ?><?= chrome_foot(false, "travail") ?></body></html>
