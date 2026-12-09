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
if (($_GET['a'] ?? '') === 'bk_dl') {   // téléchargement (GET : reste possible en période de grâce)
    $nm = (string)($_GET['name'] ?? ''); $own = bk_own_path($nm, cid()); $tmpf = null;
    try {
        if ($own) $f = $own;
        elseif (($night = bk_night_path($nm)) && ($cr = bk_creche_row(cid()))) $f = $tmpf = bk_extract_creche($night, $cr);   // extrait de la nuit : SEULEMENT cette crèche
        else $f = null;
    } catch (Throwable $e) { $f = null; }
    if ($f) {
        act_log('backup.download', 'backup', null, $nm);
        $dl = $own ? basename($f) : 'mahd-' . bk_slug(bk_creche_row(cid())) . '-' . (bk_parse_name($nm)['date'] ?? date('Ymd')) . '-nuit.zip';
        header('Content-Type: application/zip'); header('Content-Length: ' . filesize($f)); header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '', $dl) . '"');
        readfile($f); if ($tmpf) @unlink($tmpf); exit;
    }
    flash(rx('Fichier introuvable.', 'الملف غير موجود.', 'File not found.'), 'err'); $bkBack();
}
if (is_post() && str_starts_with(post('act'), 'bk_')) {
    $act = post('act'); $demo = bk_is_demo(cid());
    try {
        if ($act === 'bk_now') { $f = bk_create_creche(db(), cid(), 'manuel'); act_log('backup.create', 'backup', null, basename($f)); flash(rx('Sauvegarde créée.', 'تم إنشاء النسخة الاحتياطية.', 'Backup created.')); }
        elseif ($act === 'bk_delete' && ($f = bk_own_path(post('name'), cid()))) { @unlink($f); act_log('backup.delete', 'backup', null, basename($f)); flash(t('deleted')); }
        elseif (in_array($act, ['bk_upload', 'bk_restore', 'bk_wipe'], true) && $demo) flash(rx('Indisponible dans la démonstration.', 'غير متاح في النسخة التجريبية.', 'Not available in the demo.'), 'err');
        elseif ($act === 'bk_upload') {
            $up = $_FILES['file'] ?? null;
            if (bk_creche_imports(cid()) >= BK_IMPORTS_MAX) flash(rx('Trop de fichiers importés : supprimez-en un d\'abord.', 'عدد الملفات المستوردة كبير: احذف ملفاً أولاً.', 'Too many imported files: delete one first.'), 'err');
            elseif (!$up || $up['error'] !== UPLOAD_ERR_OK || !bk_inspect_creche($up['tmp_name'], cid()) || ($up['size'] ?? 0) > 200 * 1048576) flash(rx('Fichier refusé : ce n\'est pas une sauvegarde de cette crèche.', 'ملف مرفوض: ليس نسخة احتياطية لهذه الحضانة.', 'File rejected: not a backup of this crèche.'), 'err');
            else { $dest = bk_new_path(bk_slug(bk_creche_row(cid())), 'import'); move_uploaded_file($up['tmp_name'], $dest) ? (act_log('backup.import', 'backup', null, basename($dest)) ?: flash(t('saved'))) : flash(t('bk_failed'), 'err'); }
        }
        elseif ($act === 'bk_restore') {
            $f = bk_own_path(post('name'), cid());
            if (!$f) flash(rx('Fichier introuvable.', 'الملف غير موجود.', 'File not found.'), 'err');
            elseif (post('confirm') !== 'RESTAURER') flash(rx('Tapez RESTAURER pour confirmer.', 'اكتب RESTAURER للتأكيد.', 'Type RESTAURER to confirm.'), 'err');
            else { $r = bk_apply_creche(db(), $f, cid()); act_log('backup.restore', 'backup', null, basename($f)); flash(rx('Restauration terminée. Une copie de sécurité a été faite : ', 'اكتملت الاستعادة. أُنشئت نسخة أمان: ', 'Restore complete. A safety copy was made: ') . $r['safety']); }
        }
        elseif ($act === 'bk_wipe') {
            if (post('confirm') !== 'EFFACER') flash(rx('Tapez EFFACER pour confirmer.', 'اكتب EFFACER للتأكيد.', 'Type EFFACER to confirm.'), 'err');
            else { $r = bk_wipe_creche(db(), cid()); act_log('backup.wipe', 'backup', null, $r['safety']); flash(rx('Données effacées. Copie de sécurité : ', 'تم مسح البيانات. نسخة الأمان: ', 'Data erased. Safety copy: ') . $r['safety']); }
        }
    } catch (Throwable $e) { flash($bkErr($e->getMessage()), 'err'); }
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
  $bkAge = bk_last_night_age(); $bkRows = bk_list(cid()); $bkDemo = bk_is_demo(cid()); $bkFmt = fn(int $n) => $n >= 1048576 ? round($n / 1048576, 1) . ' Mo' : max(1, (int)round($n / 1024)) . ' Ko';
  $bkType = ['auto' => rx('Nuit (automatique)', 'ليلية (تلقائية)', 'Nightly (automatic)'), 'manuel' => rx('Manuelle', 'يدوية', 'Manual'), 'import' => rx('Importée', 'مستوردة', 'Imported'), 'avant-restauration' => rx('Avant restauration', 'قبل الاستعادة', 'Before restore'), 'avant-effacement' => rx('Avant effacement', 'قبل المسح', 'Before erase')]; ?>
<h3><?= e(rx('Sauvegardes de ' . $c['name'], 'النسخ الاحتياطية لـ ' . $c['name'], 'Backups of ' . $c['name'])) ?></h3>
<div class="card">
  <p><?php if ($bkAge === null): ?>⚠ <?= e(rx('Aucune sauvegarde automatique pour le moment.', 'لا توجد نسخة تلقائية حالياً.', 'No automatic backup yet.')) ?>
     <?php elseif ($bkAge > 36): ?>⚠ <?= e(rx("La dernière sauvegarde automatique date de plus de $bkAge h : contactez l'éditeur.", "آخر نسخة تلقائية مضى عليها أكثر من $bkAge ساعة: اتصل بالناشر.", "The last automatic backup is more than $bkAge h old: contact the publisher.")) ?>
     <?php else: ?>✓ <?= e(rx('Vos données sont sauvegardées automatiquement chaque nuit. Dernière sauvegarde : il y a ' . $bkAge . ' h.', 'بياناتكم تُحفظ تلقائياً كل ليلة. آخر نسخة: قبل ' . $bkAge . ' ساعة.', 'Your data is backed up automatically every night. Last backup: ' . $bkAge . ' h ago.')) ?><?php endif; ?></p>
  <p class="muted"><?= e(rx('Conservation : ' . bk_days() . ' jours (les 3 dernières nuits sont toujours gardées).', 'مدة الحفظ: ' . bk_days() . ' يوماً (آخر 3 ليالٍ تُحفظ دائماً).', 'Retention: ' . bk_days() . ' days (the 3 latest nights are always kept).')) ?></p>
  <form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="act" value="bk_now"><button class="btn primary">💾 <?= e(rx('Créer une sauvegarde maintenant', 'إنشاء نسخة احتياطية الآن', 'Create a backup now')) ?></button></form>
</div>
<div class="card"><table>
<?php foreach ($bkRows as $b): $mine = $b['scope'] === 'creche'; ?><tr>
  <td class="ltr"><?= e(date('Y-m-d H:i', $b['time'])) ?></td><td><?= e($bkType[$b['type']] ?? $b['type']) ?></td><td class="muted"><?= e($bkFmt((int)$b['size'])) ?></td>
  <td><a class="btn small" href="<?= e(url('settings', ['tab' => 'backup', 'a' => 'bk_dl', 'name' => $b['name']])) ?>">⬇ <?= e(t('bk_download')) ?></a></td>
  <td><?php if ($mine): ?><form method="post" class="row" data-confirm="<?= e(t('confirm_delete')) ?>"><?= csrf_field() ?><input type="hidden" name="act" value="bk_delete"><input type="hidden" name="name" value="<?= e($b['name']) ?>"><button class="btn small danger">🗑</button></form><?php endif; ?></td>
  <td><?php if ($mine && !$bkDemo): ?><form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="act" value="bk_restore"><input type="hidden" name="name" value="<?= e($b['name']) ?>"><input name="confirm" placeholder="RESTAURER" class="ltr" size="11" autocomplete="off"><button class="btn small"><?= e(rx('Restaurer', 'استعادة', 'Restore')) ?></button></form><?php endif; ?></td></tr>
<?php endforeach; if (!$bkRows) echo '<tr><td class="muted">' . e(t('none')) . '</td></tr>'; ?></table></div>
<?php if (!$bkDemo): ?>
<h3><?= e(rx('Importer un fichier de sauvegarde', 'استيراد ملف نسخة احتياطية', 'Import a backup file')) ?></h3>
<form method="post" enctype="multipart/form-data" class="card row"><?= csrf_field() ?><input type="hidden" name="act" value="bk_upload"><input type="file" name="file" accept=".zip" required><button class="btn"><?= e(rx('Importer', 'استيراد', 'Import')) ?></button>
  <p class="muted"><?= e(rx('Seul un fichier téléchargé depuis cette crèche est accepté. Ensuite, restaurez-le dans la liste ci-dessus.', 'يُقبل فقط ملف تم تنزيله من هذه الحضانة. ثم استعده من القائمة أعلاه.', 'Only a file downloaded from this crèche is accepted. Then restore it from the list above.')) ?></p></form>
<h3><?= e(rx('Effacer toutes les données', 'مسح جميع البيانات', 'Erase all data')) ?></h3>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="act" value="bk_wipe">
  <p class="muted"><?= e(rx("Supprime enfants, parents, présences, paiements, messages, photos et personnel. Votre compte, les réglages et les sections sont conservés. Une copie de sécurité est faite avant.", 'يحذف الأطفال والأولياء والحضور والمدفوعات والرسائل والصور والموظفين. يُحتفظ بحسابكم والإعدادات والأقسام. تُنشأ نسخة أمان قبل ذلك.', 'Deletes children, parents, attendance, payments, messages, photos and staff. Your account, settings and sections are kept. A safety copy is made first.')) ?></p>
  <p class="row"><input name="confirm" placeholder="EFFACER" class="ltr" size="11" autocomplete="off"><button class="btn danger"><?= e(rx('Tout effacer', 'مسح الكل', 'Erase everything')) ?></button></p></form>
<?php endif; ?>
</div>
