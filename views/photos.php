<?php
/* Galerie photos de la crèche. Toute l'équipe peut envoyer et supprimer ses photos ; le consentement des parents est enregistré par la direction. */
$a = (string)($_GET['a'] ?? 'list'); $cur = (int)($_GET['child'] ?? 0); $id = (int)($_GET['id'] ?? 0);
$errs = ['file' => rx('Fichier invalide ou trop lourd (12 Mo max)', 'ملف غير صالح أو ثقيل (12 م.ب كحد أقصى)', 'Invalid or too large file (12 MB max)'), 'type' => rx('Format non accepté (JPEG, PNG ou WebP)', 'صيغة غير مقبولة (JPEG أو PNG أو WebP)', 'Format not accepted (JPEG, PNG or WebP)'),
         'big' => rx('Image trop grande', 'الصورة كبيرة جدا', 'Image too large'), 'quota' => rx('Espace photos de la crèche plein', 'مساحة صور الحضانة ممتلئة', 'Crèche photo space is full'), 'gd' => 'GD', 'save' => rx('Échec d\'enregistrement', 'فشل الحفظ', 'Save failed')];

if (is_post()) {
    $act = post('act');
    if ($act === 'upload') {
        $ids = array_values(array_unique(array_map('intval', (array)($_POST['kids'] ?? []))));
        $ids = $ids ? array_map('intval', array_column(rows('SELECT id FROM children WHERE creche_id=? AND status=\'active\' AND photo_level>=1 AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', array_merge([cid()], $ids)), 'id')) : [];
        $day = preg_match('/^\d{4}-\d{2}-\d{2}$/', post('taken_on')) ? post('taken_on') : date('Y-m-d');
        if (!$ids) { flash(rx('Choisissez au moins un enfant dont les parents ont donné leur accord.', 'اختر طفلا واحدا على الأقل وافق أولياؤه.', 'Pick at least one child whose parents have consented.'), 'err'); redirect(url('photos')); }
        $f = $_FILES['photos'] ?? null; $n = 0; $bad = '';
        if ($f && is_array($f['name'])) {
            $cnt = min(count($f['name']), PH_MAX_BATCH);
            for ($i = 0; $i < $cnt; $i++) {
                [$pid, $err] = ph_store(['name' => $f['name'][$i], 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]], $ids, post('caption'), $day);
                if ($pid) $n++; elseif ($err) $bad = $err;
            }
        }
        if ($n) { flash($n . ' ' . rx('photo(s) enregistrée(s)', 'صورة محفوظة', 'photo(s) saved')); $_SESSION['ph_notify'] = $ids; }
        if ($bad) flash($errs[$bad] ?? $bad, 'err');
        if (!$n && !$bad) flash($errs['file'], 'err');
        redirect(url('photos', $cur ? ['child' => $cur] : []));
    }
    if ($act === 'delete') {
        $p = row('SELECT * FROM photos WHERE id=? AND creche_id=?', [(int)post('photo_id'), cid()]);
        if ($p && (is_director() || (int)$p['uploaded_by'] === (int)(user()['id'] ?? 0))) { ph_remove(cid(), $p); flash(t('deleted')); }
        redirect(url('photos', $cur ? ['child' => $cur] : []));
    }
    if ($act === 'consent') {
        require_director();
        $ok = ph_set_consent((int)post('child_id'), (int)post('level'), post('given_by'), post('paper') === '1', post('note'));
        flash($ok ? t('saved') : rx('Indiquez qui a donné l\'accord.', 'اذكر من منح الموافقة.', 'Say who gave the consent.'), $ok ? 'ok' : 'err');
        redirect(url('photos', ['a' => 'consents', 'child' => (int)post('child_id')]));
    }
    redirect(url('photos'));
}

/* ---- Formulaire imprimable (à faire signer par le parent) ---- */
if ($a === 'form') {
    $c = row('SELECT * FROM children WHERE id=? AND creche_id=?', [$id, cid()]); if (!$c) { http_response_code(404); exit('404'); }
    $lg = in_array($_GET['lang'] ?? '', ['fr', 'ar', 'en'], true) ? $_GET['lang'] : lang(); [$title, $paras, $opts, $lName, $lSig, $lChild, $lPlace] = ph_consent_text($lg);
    $par = rows('SELECT p.full_name FROM parents p JOIN child_parent cp ON cp.parent_id=p.id WHERE cp.child_id=? AND p.creche_id=? ORDER BY cp.can_pickup DESC LIMIT 2', [$id, cid()]);
    doc_open($title, creche()['name'] . ' · ' . PH_TEXT_VERSION);
    echo '<p dir="' . ($lg === 'ar' ? 'rtl' : 'ltr') . '" style="line-height:1.7"><strong>' . e($lChild) . ' :</strong> ' . e(child_name($c)) . ' (N° ' . str_pad((string)$c['reg_no'], 3, '0', STR_PAD_LEFT) . ($c['birth_date'] ? ' · ' . e($c['birth_date']) : '') . ')</p><div dir="' . ($lg === 'ar' ? 'rtl' : 'ltr') . '" style="line-height:1.65;font-size:13px">';
    foreach ($paras as $p) echo '<p>' . e($p) . '</p>';
    echo '<div style="margin:14px 0">'; foreach ($opts as $o) echo '<p style="margin:9px 0;font-size:14px">☐ ' . e($o) . '</p>'; echo '</div>';
    echo '<p>' . e($lName) . ' : <strong>' . e($par[0]['full_name'] ?? '') . '</strong> ______________________________</p><p>' . e($lPlace) . '</p><p style="margin-top:34px">' . e($lSig) . ' : </p><div style="height:70px;border-bottom:1px solid #999;width:60%"></div></div>';
    doc_close();
}

/* ---- Consentements : liste + historique d'un enfant ---- */
if ($a === 'consents') {
    $kids = rows("SELECT c.id, c.first_name, c.last_name, c.section, c.photo_level, c.reg_no, (SELECT MAX(created_at) FROM photo_consents x WHERE x.child_id=c.id AND x.creche_id=c.creche_id) AS at FROM children c WHERE c.creche_id=? AND c.status='active' ORDER BY c.photo_level, c.section, c.first_name", [cid()]);
    $sel = $cur ? row('SELECT * FROM children WHERE id=? AND creche_id=?', [$cur, cid()]) : null;
    $hist = $sel ? rows('SELECT * FROM photo_consents WHERE child_id=? AND creche_id=? ORDER BY id DESC', [$cur, cid()]) : [];
    $cnt = [0 => 0, 1 => 0, 2 => 0]; foreach ($kids as $k) $cnt[(int)$k['photo_level']]++;
    ?>
    <div class="row between wrap"><h1>📋 <?= e(rx('Autorisations photos', 'تراخيص الصور', 'Photo consents')) ?></h1><a class="btn" href="<?= e(url('photos')) ?>"><?= e(t('back')) ?></a></div>
    <div class="stats"><div class="stat r"><b><?= $cnt[0] ?></b><?= e(ph_level_label(0)) ?></div><div class="stat"><b><?= $cnt[1] ?></b><?= e(ph_level_label(1)) ?></div><div class="stat g"><b><?= $cnt[2] ?></b><?= e(ph_level_label(2)) ?></div></div>
    <?php if ($sel): $par = rows('SELECT p.full_name FROM parents p JOIN child_parent cp ON cp.parent_id=p.id WHERE cp.child_id=? AND p.creche_id=? ORDER BY cp.can_pickup DESC', [$cur, cid()]); ?>
    <div class="card"><h2><?= e(child_name($sel)) ?> <span class="tag <?= e(ph_level_tone((int)$sel['photo_level'])) ?>"><?= e(ph_level_label((int)$sel['photo_level'])) ?></span></h2>
      <p class="row wrap"><?php foreach (['fr' => 'Français', 'ar' => 'العربية', 'en' => 'English'] as $lg => $ln): ?><a class="btn small" target="_blank" href="<?= e(url('photos', ['a' => 'form', 'id' => $cur, 'lang' => $lg])) ?>">🖨 <?= e(rx('Formulaire à signer', 'نموذج للتوقيع', 'Form to sign')) ?> — <?= e($ln) ?></a><?php endforeach; ?></p>
      <?php if (is_director()): ?>
      <form method="post" class="rpf"><?= csrf_field() ?><input type="hidden" name="act" value="consent"><input type="hidden" name="child_id" value="<?= (int)$cur ?>">
        <label><?= e(rx('Décision des parents', 'قرار الأولياء', 'Parents\' decision')) ?>
          <select name="level"><?php foreach ([0, 1, 2] as $l): ?><option value="<?= $l ?>"<?= $l === (int)$sel['photo_level'] ? ' selected' : '' ?>><?= e(ph_level_label($l)) ?></option><?php endforeach; ?></select></label>
        <label><?= e(rx('Donné par (parent / représentant)', 'صاحب الموافقة (الولي / الممثل)', 'Given by (parent / guardian)')) ?>
          <input name="given_by" required list="gb" value="<?= e($par[0]['full_name'] ?? '') ?>"><datalist id="gb"><?php foreach ($par as $p): ?><option value="<?= e($p['full_name']) ?>"><?php endforeach; ?></datalist></label>
        <label class="check"><input type="checkbox" name="paper" value="1" checked> <?= e(rx('Formulaire papier signé reçu et archivé', 'تم استلام النموذج الورقي الموقع وأرشفته', 'Signed paper form received and filed')) ?></label>
        <label><?= e(t('notes')) ?><input name="note" maxlength="250"></label>
        <button class="btn primary"><?= e(t('save')) ?></button>
        <p class="muted small"><?= e(rx('Retirer l\'accord (« Aucune photo ») supprime l\'enfant de toutes ses photos ; celles où il est seul sont effacées.', 'سحب الموافقة يحذف الطفل من كل صوره، وتُمحى الصور التي يظهر فيها وحده.', 'Withdrawing consent removes the child from all photos; photos with only that child are deleted.')) ?></p>
      </form><?php endif; ?>
      <h3><?= e(rx('Historique (preuve)', 'السجل (إثبات)', 'History (proof)')) ?></h3>
      <table><?php foreach ($hist as $h): ?><tr><td class="ltr" style="white-space:nowrap"><?= e(substr($h['created_at'], 0, 16)) ?></td><td><span class="tag <?= e(ph_level_tone((int)$h['level'])) ?>"><?= e(ph_level_label((int)$h['level'])) ?></span></td>
        <td><?= e($h['given_by']) ?> <span class="muted">· <?= e($h['recorded_by_name']) ?> · <?= e($h['text_version']) ?><?= $h['signed_paper'] ? ' · 📄' : '' ?></span><?= $h['note'] ? '<br><span class="muted small">' . e($h['note']) . '</span>' : '' ?></td></tr>
      <?php endforeach; if (!$hist) echo '<tr><td class="muted">' . e(t('none')) . '</td></tr>'; ?></table></div>
    <?php endif; ?>
    <p><input type="search" placeholder="<?= e(t('search')) ?>" data-live="[data-live-item]" data-none="<?= e(t('live_none')) ?>" autocomplete="off"></p>
    <div class="card" style="overflow:auto"><table>
      <?php foreach ($kids as $k): ?><tr data-live-item><td><a href="<?= e(url('photos', ['a' => 'consents', 'child' => $k['id']])) ?>"><strong><?= e(child_name($k)) ?></strong></a> <span class="muted"><?= e($k['section']) ?></span></td>
        <td><span class="tag <?= e(ph_level_tone((int)$k['photo_level'])) ?>"><?= e(ph_level_label((int)$k['photo_level'])) ?></span></td><td class="muted ltr"><?= e(substr((string)$k['at'], 0, 10)) ?></td></tr><?php endforeach; ?></table></div>
    <?php return; }

/* ---- Galerie ---- */
if (isset($_GET['dismiss'])) { unset($_SESSION['ph_notify']); redirect(url('photos')); }
$notify = [];
if (!empty($_SESSION['ph_notify']) && is_array($_SESSION['ph_notify'])) {
    $nid = array_values(array_filter(array_map('intval', $_SESSION['ph_notify'])));
    if ($nid) {
        $link = cr_login_url(creche(), 'portal'); $cc = (string)setting('country_code', '213');
        foreach (rows('SELECT pa.id, pa.full_name, pa.phone, GROUP_CONCAT(c.first_name ORDER BY c.first_name SEPARATOR \', \') kids FROM parents pa JOIN child_parent cp ON cp.parent_id=pa.id JOIN children c ON c.id=cp.child_id AND c.creche_id=pa.creche_id
                       WHERE pa.creche_id=? AND c.id IN (' . implode(',', array_fill(0, count($nid), '?')) . ') GROUP BY pa.id ORDER BY pa.full_name', array_merge([cid()], $nid)) as $pp) {
            $msg = rx('Bonjour ' . $pp['full_name'] . ', de nouvelles photos de ' . $pp['kids'] . ' sont disponibles dans votre espace parents 📷 ' . $link, 'مرحبا ' . $pp['full_name'] . '، صور جديدة لـ ' . $pp['kids'] . ' متوفرة في فضاء الأولياء 📷 ' . $link, 'Hello ' . $pp['full_name'] . ', new photos of ' . $pp['kids'] . ' are available in your parents\' space 📷 ' . $link);
            $pp['wa'] = phone_digits($pp['phone']) !== '' ? wa_link((string)$pp['phone'], $msg) : ''; $pp['msg'] = $msg; $notify[] = $pp;
        }
    }
}
$elig = ph_eligible(cid()); $per = 48; $pg = max(0, (int)($_GET['pg'] ?? 0));
$onlyPub = !empty($_GET['pub']);
$list = ph_list(cid(), $cur, $per + 1, $pg * $per); $more = count($list) > $per; $list = array_slice($list, 0, $per);
if ($onlyPub) $list = array_values(array_filter($list, fn($x) => $x['publishable']));
$used = ph_used(cid()); $quota = ph_quota_mb(cid()) * 1048576; $noConsent = (int)val("SELECT COUNT(*) FROM children WHERE creche_id=? AND status='active' AND photo_level=0", [cid()]);
?>
<div class="row between wrap"><h1>📷 <?= e(rx('Photos', 'الصور', 'Photos')) ?></h1><a class="btn" href="<?= e(url('photos', ['a' => 'consents'])) ?>">📋 <?= e(rx('Autorisations des parents', 'تراخيص الأولياء', 'Parents\' consents')) ?><?= $noConsent ? ' <span class="tag bad">' . $noConsent . '</span>' : '' ?></a></div>
<?php if ($notify): ?><div class="card"><div class="row between wrap"><h3 style="margin:0">📣 <?= e(rx('Prévenir les parents', 'إخبار الأولياء', 'Let parents know')) ?></h3><a class="btn small" href="<?= e(url('photos', ['dismiss' => 1])) ?>">✕</a></div>
  <p class="muted small"><?= e(rx('Un clic ouvre WhatsApp avec le message prêt ; vous envoyez vous-même.', 'بنقرة واحدة يفتح واتساب بالرسالة جاهزة؛ ترسلها بنفسك.', 'One tap opens WhatsApp with the message ready; you send it yourself.')) ?></p>
  <table><?php foreach ($notify as $pp): ?><tr><td><strong><?= e($pp['full_name']) ?></strong> <span class="muted small">(<?= e($pp['kids']) ?>)</span></td><td style="text-align:end"><?= $pp['wa'] ? '<a class="btn small" style="background:#25a35a;color:#fff;border-color:#25a35a" target="_blank" rel="noopener" href="' . e($pp['wa']) . '">💬 WhatsApp</a>' : '<span class="muted small">' . e(t('phone')) . ' ?</span>' ?></td></tr><?php endforeach; ?></table></div><?php endif; ?>
<?php if (!$elig): ?><p class="alert err"><?= e(rx('Aucun enfant n\'a encore d\'autorisation photo. Faites signer le formulaire aux parents, puis enregistrez-le dans « Autorisations des parents ».', 'لا يوجد طفل بترخيص صور بعد. اطلب من الأولياء توقيع النموذج ثم سجّله في «تراخيص الأولياء».', 'No child has a photo consent yet. Have parents sign the form, then record it under “Parents\' consents”.')) ?></p>
<?php else: ?>
<form method="post" enctype="multipart/form-data" class="card rpf"><?= csrf_field() ?><input type="hidden" name="act" value="upload">
  <h3 style="margin-top:0">＋ <?= e(rx('Ajouter des photos', 'إضافة صور', 'Add photos')) ?></h3>
  <label><?= e(rx('Photos (appareil photo ou galerie, 15 max)', 'الصور (الكاميرا أو المعرض، 15 كحد أقصى)', 'Photos (camera or gallery, max 15)')) ?><input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple required></label>
  <div class="row wrap"><label><?= e(t('date')) ?><input type="date" name="taken_on" value="<?= e(date('Y-m-d')) ?>"></label><label class="grow"><?= e(rx('Légende (facultatif)', 'تعليق (اختياري)', 'Caption (optional)')) ?><input name="caption" maxlength="200"></label></div>
  <strong><?= e(rx('Qui est sur la photo ?', 'من في الصورة؟', 'Who is in the photo?')) ?></strong> <span class="muted small"><?= e(rx('(seuls les enfants autorisés sont proposés — ne photographiez pas les autres)', '(يظهر الأطفال المرخّص لهم فقط — لا تصوّر الآخرين)', '(only consented children are listed — do not photograph others)')) ?></span>
  <input type="search" placeholder="<?= e(t('search')) ?>" data-live="[data-live-kid]" data-none="<?= e(t('live_none')) ?>" autocomplete="off">
  <div class="row wrap"><?php foreach ($elig as $k): ?><label class="chip" data-live-kid><input type="checkbox" name="kids[]" value="<?= (int)$k['id'] ?>"<?= $cur === (int)$k['id'] ? ' checked' : '' ?>><span><?= e(child_name($k)) ?> <small style="opacity:.7"><?= e($k['section']) ?></small></span></label><?php endforeach; ?></div>
  <button class="btn primary">📤 <?= e(rx('Envoyer', 'إرسال', 'Upload')) ?></button>
</form>
<?php endif; ?>
<form method="get" class="row wrap"><input type="hidden" name="p" value="photos"><select name="child" onchange="this.form.submit()"><option value="0"><?= e(rx('Tous les enfants', 'كل الأطفال', 'All children')) ?></option><?php foreach ($elig as $k): ?><option value="<?= (int)$k['id'] ?>"<?= $cur === (int)$k['id'] ? ' selected' : '' ?>><?= e(child_name($k)) ?></option><?php endforeach; ?></select>
  <span class="muted small"><?= e(round($used / 1048576)) ?> / <?= e($quota / 1048576) ?> <?= e(rx('Mo utilisés', 'م.ب مستعملة', 'MB used')) ?></span></form>
<form id="zipform" method="get" action="<?= e(($GLOBALS['cfg']['base_url'] ?? '') . '/index.php') ?>" class="row wrap"><input type="hidden" name="p" value="photo"><input type="hidden" name="zip" value="1">
  <button type="button" class="btn small" onclick="document.querySelectorAll('input[name=\'ids[]\']').forEach(function(c){c.checked=!c.checked})">☑ <?= e(rx('Tout cocher', 'تحديد الكل', 'Select all')) ?></button>
  <button class="btn small">⬇ <?= e(rx('Télécharger la sélection (zip)', 'تنزيل المحدد (zip)', 'Download selection (zip)')) ?></button>
  <a class="btn small<?= $onlyPub ? ' primary' : '' ?>" href="<?= e(url('photos', array_filter(['child' => $cur, 'pub' => $onlyPub ? 0 : 1]))) ?>">🌐 <?= e(rx('Publiables seulement', 'القابلة للنشر فقط', 'Publishable only')) ?></a></form>
<div class="photogrid" data-gallery><?php foreach ($list as $p): ?>
  <figure class="card ph"><label style="position:absolute;margin:6px"><input type="checkbox" name="ids[]" value="<?= (int)$p['id'] ?>" form="zipform" style="width:20px;height:20px"></label><a href="<?= e(url('photo', ['id' => $p['id']])) ?>" data-full="<?= e(url('photo', ['id' => $p['id']])) ?>" data-dl="<?= e(url('photo', ['id' => $p['id'], 'dl' => 1])) ?>" data-cap="<?= e(trim(($p['caption'] ?: '') . ' ' . $p['taken_on'])) ?>"><img loading="lazy" src="<?= e(url('photo', ['id' => $p['id'], 's' => 't'])) ?>" alt=""></a>
    <figcaption><span class="ltr small muted"><?= e($p['taken_on']) ?></span><?= $p['publishable'] ? ' <span class="tag ok" title="' . e(rx('Tous les parents autorisent la publication', 'كل الأولياء يسمحون بالنشر', 'All parents allow publication')) . '">🌐</span>' : '' ?><br><?= e(implode(', ', array_map(fn($k) => $k['first_name'], $p['kids']))) ?><?= $p['caption'] ? '<br><em>' . e($p['caption']) . '</em>' : '' ?>
      <span class="muted small"><br><?= e($p['uploaded_by_name']) ?></span>
      <?php if (is_director() || (int)$p['uploaded_by'] === (int)(user()['id'] ?? 0)): ?><form method="post" onsubmit="return confirm('<?= e(t('confirm_delete')) ?>')" style="margin:4px 0 0"><?= csrf_field() ?><input type="hidden" name="act" value="delete"><input type="hidden" name="photo_id" value="<?= (int)$p['id'] ?>"><input type="hidden" name="child" value="<?= (int)$cur ?>"><button class="btn small danger">✕</button></form><?php endif; ?></figcaption></figure>
<?php endforeach; ?></div>
<?php if (!$list): ?><p class="muted"><?= e(t('none')) ?></p><?php endif; ?>
<p class="row"><?php if ($pg > 0): ?><a class="btn small" href="<?= e(url('photos', ['child' => $cur, 'pg' => $pg - 1, 'pub' => (int)$onlyPub])) ?>">‹</a><?php endif; ?><?php if ($more): ?><a class="btn small" href="<?= e(url('photos', ['child' => $cur, 'pg' => $pg + 1, 'pub' => (int)$onlyPub])) ?>">›</a><?php endif; ?></p>
<script src="<?= e(asset_url('assets/gallery.js')) ?>"></script>
