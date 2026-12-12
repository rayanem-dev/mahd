<?php
require_director();
$setTabs = ['creche' => rx('Crèche', 'الحضانة', 'Crèche'), 'look' => rx('Apparence', 'المظهر', 'Appearance'), 'hours' => rx('Horaires et règles', 'الأوقات والقواعد', 'Hours and rules'),
            'sections' => rx('Sections', 'الأقسام', 'Sections'), 'msgs' => rx('Messages', 'الرسائل', 'Messages')];
if (!ms_in_support()) $setTabs['support'] = rx('Accès support', 'وصول الدعم', 'Support access');
$setTabs['backup'] = rx('Sauvegardes', 'النسخ الاحتياطية', 'Backups');   // toujours le dernier onglet
$setTabs_safe = fn($x) => isset($setTabs[(string)$x]) ? (string)$x : 'creche';
$tab = $setTabs_safe($_GET['tab'] ?? 'creche');
/* ---- Onglet Sauvegardes (brique « sauvegardes » de lib, adaptée : une crèche ne touche jamais aux données d'une autre) ---- */
$bkErr = fn(string $m) => rx('Opération impossible : ', 'تعذّر تنفيذ العملية: ', 'Operation failed: ') . $m;
$bkBack = fn() => redirect(url('settings', ['tab' => 'backup']));
if (($_GET['a'] ?? '') === 'bk_dl') {   // téléchargement du fichier .sbk (chiffré) : SEULEMENT une sauvegarde de cette crèche
    try { $f = Sauvegardes::fichier((string)($_GET['id'] ?? ''), (string)cid()); } catch (Throwable $e) { $f = null; }
    if ($f) { act_log('backup.download', 'backup', null, (string)$_GET['id']); $bin = base64_decode($f['base64']); header('Content-Type: application/octet-stream'); header('Content-Length: ' . strlen($bin)); header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '', $f['nom']) . '"'); echo $bin; exit; }
    flash(rx('Fichier introuvable.', 'الملف غير موجود.', 'File not found.'), 'err'); $bkBack();
}
if (is_post() && str_starts_with(post('act'), 'bk_')) {
    $act = post('act'); $demo = bk_is_demo(cid());
    try {
        if ($demo) flash(rx('Indisponible dans la démonstration.', 'غير متاح في النسخة التجريبية.', 'Not available in the demo.'), 'err');
        elseif ($act === 'bk_now') { $m = Sauvegardes::creer((string)cid(), 'manuelle', 'directrice'); act_log('backup.create', 'backup', null, $m['id']); flash(rx('Sauvegarde créée.', 'تم إنشاء النسخة الاحتياطية.', 'Backup created.')); }
        elseif ($act === 'bk_restore') {
            $r = Sauvegardes::restaurer(post('id'), (string)cid(), post('confirm'), 'directrice'); act_log('backup.restore', 'backup', null, post('id'));
            flash(rx('Restauration terminée. Une copie de sécurité a été faite avant.', 'اكتملت الاستعادة. أُنشئت نسخة أمان قبلها.', 'Restore complete. A safety copy was made first.'));
        }
    } catch (SauvegardesErreur $e) { flash($bkErr($e->getMessage()), 'err'); }
    catch (Throwable $e) { flash($bkErr(t('bk_failed')), 'err'); }
    $bkBack();
}
if (is_post() && post('act') === 'brand') {
    $col = strtolower(post('brand_color'));
    q('UPDATE creches SET brand_color=? WHERE id=?', [preg_match('/^#[0-9a-f]{6}$/', $col) && $col !== CR_ACC ? $col : null, cid()]);
    if (post('remove_logo') === '1') cr_logo_remove(cid());
    $lf = $_FILES['logo'] ?? null; $le = null;
    if ($lf && $lf['error'] !== UPLOAD_ERR_NO_FILE) $le = cr_logo_store($lf, cid());
    if ($le) flash(rx('Logo refusé (PNG, JPEG ou WebP, 3 Mo max).', 'الشعار مرفوض (PNG أو JPEG أو WebP، 3 م.ب كحد أقصى).', 'Logo rejected (PNG, JPEG or WebP, 3 MB max).'), 'err'); else flash(t('saved'));
    redirect(url('settings', ['tab' => 'look']));
}
if (is_post()) {
    q('UPDATE creches SET name=?, phone=?, address=?, currency=?, open_time=?, close_time=? WHERE id=?',
        [post('name', creche()['name']), post('phone') ?: null, post('address') ?: null, post('currency_label', 'DA'), post('open_time', '06:30') . ':00', post('close_time', '18:30') . ':00', cid()]);
    try { q('UPDATE creches SET map_url=? WHERE id=?', [cr_map_clean(post('map_url')), cid()]); } catch (Throwable $e) {}
    set_setting('currency_label', post('currency_label', 'DA'));
    set_setting('contact_email', filter_var(trim(post('contact_email')), FILTER_VALIDATE_EMAIL) ? trim(post('contact_email')) : '');
    set_setting('country_code', preg_replace('/\D+/', '', post('country_code', '213')) ?: '213');
    set_setting('sections', post('sections'));
    set_setting('parent_card', isset($_POST['parent_card']) ? '1' : '0');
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
    redirect(url('settings', ['tab' => $setTabs_safe(post('tab'))]));
}
$c = creche();
?>
<h1><?= e(t('settings')) ?></h1>
<div class="tabs" data-stabs><?php foreach ($setTabs as $k => $label): ?><a class="<?= $tab === $k ? 'on' : '' ?>" data-tab="<?= e($k) ?>" href="<?= e(url('settings', ['tab' => $k])) ?>"><?= e($label) ?></a><?php endforeach; ?></div>
<form method="post" enctype="multipart/form-data" class="card rpf" data-stab="look"<?= $tab === 'look' ? '' : ' hidden' ?>><?= csrf_field() ?><input type="hidden" name="act" value="brand"><input type="hidden" name="tab" value="look">
  <h3 style="margin-top:0">🎨 <?= e(rx('Identité de la crèche', 'هوية الحضانة', 'Crèche identity')) ?></h3>
  <p class="muted small"><?= e(rx('Votre logo et votre couleur apparaissent sur la page de connexion, l\'en-tête, les reçus, les rapports PDF et les e-mails. « Propulsé par Mahd » reste en petit.', 'يظهر شعارك ولونك في صفحة الدخول والرأس والوصولات وتقارير PDF والرسائل. يبقى «مطور من مهد» صغيرا.', 'Your logo and colour appear on the login page, header, receipts, PDF reports and e-mails. “Powered by Mahd” stays small.')) ?></p>
  <div class="row wrap" style="align-items:center"><?php if (cr_logo_url($c)): ?><img src="<?= e(cr_logo_url($c)) ?>" alt="" style="max-height:60px;max-width:200px;object-fit:contain;border:1px solid var(--line);border-radius:8px;padding:4px;background:#fff"><?php endif; ?>
    <label class="grow"><?= e(rx('Logo (PNG, JPEG, WebP)', 'الشعار', 'Logo (PNG, JPEG, WebP)')) ?><input type="file" name="logo" accept="image/png,image/jpeg,image/webp"></label>
    <?php if (cr_logo_url($c)): ?><label class="check"><input type="checkbox" name="remove_logo" value="1"> <?= e(rx('Retirer le logo', 'إزالة الشعار', 'Remove logo')) ?></label><?php endif; ?></div>
  <strong><?= e(rx('Thème de la crèche', 'سمة الحضانة', 'Crèche theme')) ?></strong> <span class="muted small"><?= e(rx('(le clair et le sombre s\'adaptent tout seuls)', '(يتكيف الفاتح والداكن تلقائيا)', '(light and dark adapt automatically)')) ?></span>
  <div class="swatches"><?php foreach (cr_palettes() as $pk => $pv): ?><label class="sw" title="<?= e(rx($pv[0], $pv[1], $pv[2])) ?>"><input type="radio" name="palette" value="<?= e($pv[3]) ?>"<?= cr_color($c) === $pv[3] ? ' checked' : '' ?> data-color-to="bc"><span style="background:<?= e($pv[3]) ?>"></span><small><?= e(rx($pv[0], $pv[1], $pv[2])) ?></small></label><?php endforeach; ?></div>
  <label><?= e(rx('Ou une autre couleur', 'أو لون آخر', 'Or another colour')) ?> <input type="color" id="bc" name="brand_color" value="<?= e(cr_color($c)) ?>" style="width:70px;height:36px;padding:2px"></label>
  <button class="btn primary"><?= e(t('save')) ?></button>
  <?php if (!empty($c['slug'])): ?><hr><p><strong><?= e(rx('Lien de connexion de votre crèche', 'رابط دخول حضانتك', 'Your crèche login link')) ?></strong><br><input readonly class="ltr" value="<?= e(cr_login_url($c)) ?>" data-select style="width:100%"><br>
    <span class="muted small"><?= e(rx('Code de la crèche', 'رمز الحضانة', 'Crèche code')) ?> : <strong class="ltr"><?= e($c['slug']) ?></strong> — <?= e(rx('à donner à votre équipe ; les parents reçoivent le lien dans leur invitation.', 'أعطه لفريقك؛ يتلقى الأولياء الرابط في دعوتهم.', 'give it to your team; parents get the link in their invitation.')) ?></span></p><?php endif; ?>
</form>
<form method="post" class="card" data-stab="creche hours sections msgs"<?= in_array($tab, ['creche', 'hours', 'sections', 'msgs'], true) ? '' : ' hidden' ?>><?= csrf_field() ?><input type="hidden" name="tab" value="<?= e($tab) ?>" data-tabfield>
<div class="grid2" data-stab-in="creche"<?= $tab === 'creche' ? '' : ' hidden' ?>>
  <label><?= e(t('creche_name')) ?><input name="name" value="<?= e($c['name']) ?>" required></label>
  <label><?= e(t('phone')) ?><input name="phone" class="ltr" value="<?= e($c['phone']) ?>"></label>
  <label class="span2"><?= e(t('address')) ?><input name="address" value="<?= e($c['address']) ?>"></label>
  <?php $mp = cr_map_link($c); $mc = cr_map_coords($c); ?>
  <label class="span2">📍 <?= e(rx('Position sur la carte', 'الموقع على الخريطة', 'Map position')) ?>
    <input name="map_url" id="mapurl" class="ltr" value="<?= e($c['map_url'] ?? '') ?>" placeholder="36.7538, 3.0588  /  https://maps.app.goo.gl/…">
    <small class="muted"><?= e(rx('Collez un lien Google Maps (Partager) ou des coordonnées. Sans cela, la carte cherche votre adresse.', 'الصق رابط خرائط Google (مشاركة) أو إحداثيات. وإلا ستبحث الخريطة عن عنوانك.', 'Paste a Google Maps link (Share) or coordinates. Otherwise the map searches your address.')) ?></small></label>
  <div class="span2"><button type="button" class="btn" id="geo" data-geo-to="mapurl" data-geo-denied="<?= e(rx('Position refusée : autorisez la localisation dans le navigateur, ou collez un lien.', 'تم رفض الموقع: اسمح بالتحديد في المتصفح أو الصق رابطا.', 'Location denied: allow it in the browser, or paste a link.')) ?>">📍 <?= e(rx('Utiliser ma position actuelle', 'استخدام موقعي الحالي', 'Use my current location')) ?></button>
    <?php if ($mp): ?> <a class="btn" href="<?= e($mp) ?>" target="_blank" rel="noopener">🗺️ <?= e(rx('Voir sur la carte', 'عرض على الخريطة', 'View on map')) ?></a><?php endif; ?></div>
  <?php if ($mc): $d = 0.004; ?><div class="span2 mapbox"><a class="mapfb" href="<?= e($mp) ?>" target="_blank" rel="noopener">📍 <?= e(rx('Ouvrir la carte', 'فتح الخريطة', 'Open the map')) ?><small class="ltr"><?= e(round($mc[0], 5) . ', ' . round($mc[1], 5)) ?></small></a><iframe title="map" loading="lazy" src="https://www.openstreetmap.org/export/embed.html?bbox=<?= e(($mc[1]-$d) . ',' . ($mc[0]-$d) . ',' . ($mc[1]+$d) . ',' . ($mc[0]+$d)) ?>&amp;layer=mapnik&amp;marker=<?= e($mc[0] . ',' . $mc[1]) ?>"></iframe></div><?php endif; ?>
  <label class="span2"><?= e(t('contact_email')) ?><input type="email" name="contact_email" class="ltr" value="<?= e(setting('contact_email', '')) ?>" placeholder="contact@ma-creche.dz"><small class="muted"><?= e(t('contact_email_hint')) ?></small></label>
  <label><?= e(t('currency')) ?><input name="currency_label" value="<?= e(setting('currency_label', 'DA')) ?>"></label>
  <label><?= e(t('country_code')) ?><input name="country_code" class="ltr" value="<?= e(setting('country_code', '213')) ?>"></label>
  <label class="check span2"><input type="checkbox" name="parent_card" value="1" <?= setting('parent_card', '0') === '1' ? 'checked' : '' ?>> <?= e(rx('Les parents peuvent imprimer la carte de leur enfant depuis leur espace (en cas de perte, etc.)', 'يمكن للأولياء طباعة بطاقة طفلهم من فضائهم (عند الضياع مثلا)', 'Parents can print their child\'s card from their space (e.g. if lost)')) ?></label>
</div>
<div class="grid2" data-stab-in="hours"<?= $tab === 'hours' ? '' : ' hidden' ?>>
  <label><?= e(t('open_time')) ?><input type="time" name="open_time" value="<?= e(substr($c['open_time'], 0, 5)) ?>"></label>
  <label><?= e(t('close_time')) ?><input type="time" name="close_time" value="<?= e(substr($c['close_time'], 0, 5)) ?>"></label>
  <label><?= e(t('late_after')) ?><input type="time" name="late_after" value="<?= e(late_after()) ?>"></label>
  <label><?= e(t('sr_grace')) ?><input type="number" min="0" max="120" name="staff_grace" value="<?= e(setting('staff_grace', '15')) ?>"></label>
  <label><?= e(t('ratio_max')) ?><input type="number" min="1" name="ratio_max" value="<?= (int)setting('ratio_max', 6) ?>"></label>
</div>
<div class="grid2" data-stab-in="sections"<?= $tab === 'sections' ? '' : ' hidden' ?>>
  <label class="span2"><?= e(t('sections')) ?><input name="sections" value="<?= e(setting('sections', '')) ?>"></label>
  <?php $caps = array_column(rows('SELECT name, capacity FROM section_capacity WHERE creche_id=?', [cid()]), 'capacity', 'name');
  foreach (array_filter(array_map('trim', explode(',', (string)setting('sections', '')))) as $secName): ?>
  <label><?= e(t('capacity')) ?> — <?= e($secName) ?><input type="number" min="0" name="cap[<?= e($secName) ?>]" value="<?= (int)($caps[$secName] ?? 0) ?>"></label>
  <?php endforeach; ?>
</div>
<div class="grid2" data-stab-in="msgs"<?= $tab === 'msgs' ? '' : ' hidden' ?>>
  <h3 class="span2"><?= e(t('messages')) ?></h3>
  <p class="span2 muted"><?= e(t('variables')) ?> : <code>{child} {creche} {time} {period} {remaining}</code></p>
  <?php foreach (default_templates() as $k => $_): $tp = template($k); ?>
  <div class="span2 card inner">
    <label class="check"><input type="checkbox" name="on_<?= $k ?>" <?= $tp['on'] ? 'checked' : '' ?>> <?= e(t('k_' . $k)) ?> — <?= e(t('enabled')) ?></label>
    <textarea name="body_<?= $k ?>" rows="2"><?= e($tp['body']) ?></textarea>
  </div>
  <?php endforeach; ?>
</div>
  <p><button class="btn primary"><?= e(t('save')) ?></button></p>
</form>

<?php if (is_director() && !ms_in_support()): ?><div data-stab="support"<?= $tab === 'support' ? '' : ' hidden' ?>><?php
  $log = rows("SELECT a.at, a.event, a.detail, u.name AS who FROM ms_audit a LEFT JOIN users u ON u.id=a.real_user_id WHERE a.creche_id=? AND a.event LIKE 'support\\_%' ORDER BY a.id DESC LIMIT 20", [cid()]); ?>
<h3><?= e(t('ms_support_log')) ?></h3>
<p class="muted"><?= e(t('ms_support_log_hint')) ?></p>
<div class="card"><table>
<?php foreach ($log as $l): ?><tr><td class="ltr"><?= e($l['at']) ?></td><td><?= e(t('ms_ev_' . $l['event'])) ?></td><td class="muted"><?= e((string)$l['who']) ?></td></tr>
<?php endforeach; if (!$log) echo '<tr><td class="muted">' . e(t('none')) . '</td></tr>'; ?></table></div>
</div><?php endif; ?>

<div data-stab="backup"<?= $tab === 'backup' ? '' : ' hidden' ?>><?php
  $bkRows = array_values(array_filter(Sauvegardes::lister(), fn($x) => (string)$x['espace'] === (string)cid())); $bkDemo = bk_is_demo(cid()); $bkNom = (string)(bk_creche_row(cid())['name'] ?? ''); $bkFmt = fn(int $n) => $n >= 1048576 ? round($n / 1048576, 1) . ' Mo' : max(1, (int)round($n / 1024)) . ' Ko';
  $bkType = ['auto' => rx('Nuit (automatique)', 'ليلية (تلقائية)', 'Nightly (automatic)'), 'manuelle' => rx('Manuelle', 'يدوية', 'Manual'), 'avant_restauration' => rx('Avant restauration', 'قبل الاستعادة', 'Before restore')];
  $bkLast = null; foreach ($bkRows as $b) if ($b['type'] === 'auto') { $bkLast = $b['date']; break; } ?>
<h3><?= e(rx('Sauvegardes de ' . $bkNom, 'النسخ الاحتياطية لـ ' . $bkNom, 'Backups of ' . $bkNom)) ?></h3>
<div class="card">
  <p><?php if ($bkLast === null): ?>ℹ <?= e(rx('Les sauvegardes automatiques sont programmées chaque nuit par JawlaDev.', 'تُبرمج النسخ التلقائية كل ليلة من طرف JawlaDev.', 'Automatic backups are scheduled every night by JawlaDev.')) ?>
     <?php else: ?>✓ <?= e(rx('Vos données sont sauvegardées chaque nuit. Dernière sauvegarde automatique : ' . date('Y-m-d H:i', (int)strtotime($bkLast)) . '.', 'بياناتكم تُحفظ كل ليلة. آخر نسخة تلقائية: ' . date('Y-m-d H:i', (int)strtotime($bkLast)) . '.', 'Your data is backed up every night. Last automatic backup: ' . date('Y-m-d H:i', (int)strtotime($bkLast)) . '.')) ?><?php endif; ?></p>
  <?php if (!$bkDemo): ?><form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="act" value="bk_now"><button class="btn primary">💾 <?= e(rx('Créer une sauvegarde maintenant', 'إنشاء نسخة احتياطية الآن', 'Create a backup now')) ?></button></form><?php endif; ?>
</div>
<div class="card"><table>
<?php foreach ($bkRows as $b): ?><tr>
  <td class="ltr"><?= e(date('Y-m-d H:i', (int)strtotime($b['date']))) ?></td><td><?= e($bkType[$b['type']] ?? $b['type']) ?></td><td class="muted"><?= e($bkFmt((int)$b['taille'])) ?></td>
  <td><a class="btn small" href="<?= e(url('settings', ['tab' => 'backup', 'a' => 'bk_dl', 'id' => $b['id']])) ?>">⬇ <?= e(t('bk_download')) ?></a></td>
  <td><?php if (!$bkDemo): ?><form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="act" value="bk_restore"><input type="hidden" name="id" value="<?= e($b['id']) ?>"><input name="confirm" placeholder="<?= e(rx('Retapez le nom de la crèche', 'أعد كتابة اسم الحضانة', 'Retype the crèche name')) ?>" size="18" autocomplete="off"><button class="btn small danger">↩ <?= e(rx('Restaurer', 'استعادة', 'Restore')) ?></button></form><?php endif; ?></td></tr>
<?php endforeach; if (!$bkRows) echo '<tr><td class="muted">' . e(t('none')) . '</td></tr>'; ?></table></div>
</div>
