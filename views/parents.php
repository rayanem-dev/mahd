<?php
$a = $_GET['a'] ?? 'list';
$id = (int)($_GET['id'] ?? 0);
$fromChild = (int)($_GET['child'] ?? 0);

if (is_post()) {
    if (post('act') === 'save') {
        $f = [post('full_name'), post('phone') ?: null, post('address') ?: null, post('job') ?: null];
        if ($f[0] === '') { flash(t('full_name') . ' ?', 'err'); redirect(url('parents', ['a' => 'form', 'id' => $id])); }
        if ($id && val('SELECT id FROM parents WHERE id=? AND creche_id=?', [$id, cid()])) {
            q('UPDATE parents SET full_name=?,phone=?,address=?,job=? WHERE id=? AND creche_id=?', [...$f, $id, cid()]);
        } else {
            q('INSERT INTO parents (full_name,phone,address,job,creche_id) VALUES (?,?,?,?,?)', [...$f, cid()]);
            $id = (int)db()->lastInsertId();
            if ($fromChild && get_child($fromChild)) {
                q('INSERT IGNORE INTO child_parent (child_id,parent_id,relation) SELECT c.id,p.id,? FROM children c JOIN parents p ON p.creche_id=c.creche_id WHERE c.id=? AND p.id=? AND c.creche_id=?', [post('relation', 'parent'), $fromChild, $id, cid()]);
            }
        }
        if (filter_var(post('email'), FILTER_VALIDATE_EMAIL) || post('email') === '') {   // colonne ajoutée par la migration 006 : tolérant avant migration
            try {
                q('UPDATE parents SET email=? WHERE id=? AND creche_id=?', [post('email') ?: null, $id, cid()]);
                q('UPDATE portal_accounts SET phone_key=?, email_key=? WHERE parent_id=? AND creche_id=?', [pt_phone_key($f[1]) ?: null, strtolower(trim(post('email'))) ?: null, $id, cid()]);   // garde la connexion alignée
            } catch (Throwable $e) {}
        }
        flash(t('saved'));
        redirect($fromChild ? url('children', ['a' => 'file', 'id' => $fromChild]) : url('parents'));
    }
    if (in_array(post('act'), ['portal_invite', 'portal_off', 'portal_on'], true) && is_director() && $id && val('SELECT id FROM parents WHERE id=? AND creche_id=?', [$id, cid()])) {
        if (post('act') === 'portal_invite') {
            $pp = row('SELECT phone, email FROM parents WHERE id=? AND creche_id=?', [$id, cid()]);
            if (pt_phone_key($pp['phone']) === '' && trim((string)($pp['email'] ?? '')) === '') flash(t('pt_need_contact'), 'err');
            else { $raw = pt_invite($id); if ($raw !== null) $_SESSION['pt_link'] = [$id, pt_link($raw)]; flash(t('saved')); }
        } else { pt_set_active($id, post('act') === 'portal_on'); flash(t('saved')); }
        redirect(url('parents', ['a' => 'form', 'id' => $id]));
    }
    if (post('act') === 'portal_bulk' && is_director()) {
        $rowsB = pt_bulk_invite(post('lang'), isset($_POST['again']));
        $_SESSION['pt_bulk'] = ['at' => time(), 'rows' => $rowsB];
        act_log('parent.portal_invite_all', 'parent', null, '', (string)count($rowsB));
        flash(count($rowsB) ? str_replace('{n}', (string)count($rowsB), rx('{n} accès préparés : e-mails envoyés, liens WhatsApp ci-dessous.', 'تم تجهيز {n} دخولا: أُرسلت الرسائل الإلكترونية وروابط واتساب أدناه.', '{n} accesses prepared: e-mails sent, WhatsApp links below.')) : rx('Tous les parents inscrits ont déjà un accès.', 'كل أولياء المسجلين لديهم دخول.', 'All enrolled parents already have access.'));
        redirect(url('parents'));
    }
    if (post('act') === 'portal_bulk_clear') { unset($_SESSION['pt_bulk']); redirect(url('parents')); }
    if (post('act') === 'delete' && is_director()) {
        if ((int)val('SELECT COUNT(*) FROM child_parent cp JOIN children c ON c.id=cp.child_id WHERE cp.parent_id=? AND c.creche_id=? AND (SELECT COUNT(*) FROM child_parent x WHERE x.child_id=c.id)=1', [$id, cid()]) > 0) {
            flash(rx('Suppression refusée : ce parent est le seul responsable d\'un enfant. Ajoutez un autre parent à cet enfant d\'abord.', 'تعذر الحذف: هذا الولي هو المسؤول الوحيد عن طفل. أضف وليا آخر أولا.', 'Deletion refused: this parent is the only guardian of a child. Add another parent to that child first.'), 'err');
            redirect(url('parents', ['a' => 'form', 'id' => $id]));
        }
        q('DELETE FROM parents WHERE id=? AND creche_id=?', [$id, cid()]);
        flash(t('deleted'));
        redirect(url('parents'));
    }
}

if ($a === 'form') {
    $p = $id ? row('SELECT * FROM parents WHERE id=? AND creche_id=?', [$id, cid()]) : null;
    if ($id && !$p) { http_response_code(404); exit('404'); }
    $p ??= ['full_name' => '', 'phone' => '', 'address' => '', 'job' => ''];
    ?>
    <h1><?= e($id ? t('edit') : t('add')) ?> — <?= e(t('parents')) ?></h1>
    <form method="post" class="card grid2"><?= csrf_field() ?><input type="hidden" name="act" value="save">
      <label><?= e(t('full_name')) ?><input name="full_name" value="<?= e($p['full_name']) ?>" required></label>
      <label><?= e(t('phone')) ?><input name="phone" class="ltr" value="<?= e($p['phone']) ?>"></label>
      <label><?= e(t('address')) ?><input name="address" value="<?= e($p['address']) ?>"></label>
      <label><?= e(t('job')) ?><input name="job" value="<?= e($p['job']) ?>"></label>
      <label><?= e(t('email')) ?><input type="email" name="email" class="ltr" value="<?= e($p['email'] ?? '') ?>"></label>
      <?php if ($fromChild && !$id): ?><label><?= e(t('relation')) ?><select name="relation"><option><?= e(t('father')) ?></option><option><?= e(t('mother')) ?></option><option><?= e(t('other')) ?></option></select></label><?php endif; ?>
      <div class="span2 row"><button class="btn primary"><?= e(t('save')) ?></button><a class="btn" href="<?= e(url('parents')) ?>"><?= e(t('cancel')) ?></a>
      <?php if ($id && is_director()): ?><button class="btn danger" name="act" value="delete" formnovalidate data-confirm="<?= e(t('confirm_delete')) ?>"><?= e(t('delete')) ?></button><?php endif; ?></div>
    </form>
    <?php if ($id && is_director()): $ps = pt_state($id); $lk = ($_SESSION['pt_link'][0] ?? 0) === $id ? $_SESSION['pt_link'][1] : null; unset($_SESSION['pt_link']); ?>
    <div class="card"><h3>👪 <?= e(t('pt_access')) ?></h3>
      <p><span class="tag <?= $ps['state'] === 'active' ? 'ok' : ($ps['state'] === 'invited' ? 'mid' : 'bad') ?>"><?= e(t('pt_st_' . $ps['state'])) ?><?= !empty($ps['until']) ? ' ' . e(substr($ps['until'], 0, 16)) : '' ?><?= !empty($ps['last']) ? ' ' . e(substr($ps['last'], 0, 16)) : '' ?></span></p>
      <?php if ($lk): ?><p><?= e(t('pt_link_ready')) ?></p><input readonly class="ltr" value="<?= e($lk) ?>" data-select style="width:100%">
        <p class="row wrap"><button type="button" class="btn small" data-copy="<?= e($lk) ?>" data-copied="<?= e(t('rc_copied')) ?>"><?= e(t('rc_copy')) ?></button>
        <?php if (phone_digits($p['phone'] ?? '') !== ''): ?><a class="btn small" target="_blank" rel="noopener" href="<?= e(wa_link($p['phone'], render_tpl(t('pt_msg'), ['name' => $p['full_name'], 'creche' => creche()['name'], 'url' => $lk]))) ?>"><?= e(t('pt_send_wa')) ?></a><?php endif; ?></p><?php endif; ?>
      <form method="post" class="row wrap"><?= csrf_field() ?>
        <button class="btn small primary" name="act" value="portal_invite"><?= e($ps['state'] === 'none' ? t('pt_invite') : t('pt_invite_new')) ?></button>
        <?php if ($ps['state'] !== 'none'): ?><button class="btn small" name="act" value="<?= $ps['state'] === 'off' ? 'portal_on' : 'portal_off' ?>"><?= e($ps['state'] === 'off' ? t('pt_on') : t('pt_off')) ?></button><?php endif; ?></form>
    </div>
    <?php endif; ?>
    <?php
    return;
}

$s = trim((string)($_GET['s'] ?? ''));
$sql = 'SELECT p.*, pa.active pa_active, (pa.password_hash IS NOT NULL) pa_pw, pa.invite_expires pa_exp FROM parents p LEFT JOIN portal_accounts pa ON pa.parent_id=p.id AND pa.creche_id=p.creche_id WHERE p.creche_id=?';
$params = [cid()];
if ($s !== '') { $sql .= ' AND (p.full_name LIKE ? OR p.phone LIKE ? OR p.email LIKE ?)'; array_push($params, "%$s%", "%$s%", "%$s%"); }
$list = rows($sql . ' ORDER BY p.full_name', $params);
$kidsBy = [];
foreach (rows("SELECT cp.parent_id, c.id, c.first_name, c.last_name, c.avatar, c.status FROM child_parent cp JOIN children c ON c.id=cp.child_id WHERE c.creche_id=? ORDER BY c.first_name", [cid()]) as $k) $kidsBy[(int)$k['parent_id']][] = $k;
$nPortal = $nNoPhone = $nNoKid = 0;
foreach ($list as $p) { if ($p['pa_active'] && $p['pa_pw']) $nPortal++; if (phone_digits($p['phone'] ?? '') === '') $nNoPhone++; if (empty($kidsBy[(int)$p['id']])) $nNoKid++; }
?>
<div class="row between wrap"><h1>👪 <?= e(t('parents')) ?> <span class="muted">(<?= count($list) ?>)</span></h1><a class="btn primary" href="<?= e(url('parents', ['a' => 'form'])) ?>">+ <?= e(t('add')) ?></a></div>
<div class="stats"><div class="stat g"><b><?= $nPortal ?></b><?= e(rx('Espace parents actif', 'فضاء الأولياء مفعّل', 'Parent space active')) ?></div>
  <div class="stat<?= $nNoPhone ? ' r' : '' ?>"><b><?= $nNoPhone ?></b><?= e(rx('Sans téléphone', 'بدون هاتف', 'No phone')) ?></div>
  <div class="stat<?= $nNoKid ? ' r' : '' ?>"><b><?= $nNoKid ?></b><?= e(rx('Sans enfant lié', 'بدون طفل مرتبط', 'No child linked')) ?></div></div>
<?php if (is_director()): $nTodo = (int)val("SELECT COUNT(DISTINCT p.id) FROM parents p JOIN child_parent cp ON cp.parent_id=p.id JOIN children c ON c.id=cp.child_id AND c.creche_id=p.creche_id LEFT JOIN portal_accounts pa ON pa.parent_id=p.id AND pa.creche_id=p.creche_id WHERE p.creche_id=? AND c.status='active' AND pa.id IS NULL", [cid()]);
  $bulk = $_SESSION['pt_bulk'] ?? null; if ($bulk && time() - (int)$bulk['at'] > 3600) { unset($_SESSION['pt_bulk']); $bulk = null; } ?>
<div class="card"><h3>📨 <?= e(rx('Envoyer les accès aux parents inscrits', 'إرسال الدخول لأولياء المسجلين', 'Send access to enrolled parents')) ?></h3>
  <p class="muted small"><?= e(rx('Pour chaque parent d\'un enfant inscrit qui n\'a pas encore d\'accès : e-mail envoyé automatiquement (s\'il a une adresse) et lien WhatsApp prêt à envoyer. Jamais de SMS payant.', 'لكل ولي طفل مسجل بلا دخول: بريد إلكتروني يُرسل تلقائيا (إن وُجد عنوان) ورابط واتساب جاهز. بدون رسائل مدفوعة.', 'For each parent of an enrolled child without access: e-mail sent automatically (if they have an address) and a ready WhatsApp link. No paid SMS.')) ?></p>
  <form method="post" class="row wrap"><?= csrf_field() ?><input type="hidden" name="act" value="portal_bulk">
    <label><?= e(rx('Langue', 'اللغة', 'Language')) ?> <select name="lang"><option value="fr" <?= lang() === 'fr' ? 'selected' : '' ?>>Français</option><option value="ar" <?= lang() === 'ar' ? 'selected' : '' ?>>العربية</option><option value="en" <?= lang() === 'en' ? 'selected' : '' ?>>English</option></select></label>
    <label class="check"><input type="checkbox" name="again"> <?= e(rx('Relancer aussi ceux déjà invités', 'إعادة إرسال لمن دُعي سابقا', 'Also resend to those already invited')) ?></label>
    <button class="btn primary" data-confirm="<?= e(rx('Envoyer les accès à tous les parents sans accès ?', 'إرسال الدخول لكل الأولياء بلا دخول؟', 'Send access to every parent without access?')) ?>">📨 <?= e(rx('Envoyer les accès', 'إرسال الدخول', 'Send access')) ?> (<?= $nTodo ?>)</button></form>
  <?php if ($bulk): ?><h4><?= e(rx('Résultat', 'النتيجة', 'Result')) ?></h4><div class="tablewrap"><table><tbody>
    <?php foreach ($bulk['rows'] as $r): ?><tr><td><b><?= e($r['name']) ?></b><br><span class="muted small"><?= e($r['kids']) ?></span></td>
      <td><?= e(['sent' => '✉️ ✓ ' . rx('e-mail envoyé', 'أُرسل البريد', 'e-mail sent'), 'fail' => '✉️ ✗ ' . rx('échec e-mail', 'فشل البريد', 'e-mail failed'), 'none' => '— ' . rx('pas d\'e-mail', 'بلا بريد', 'no e-mail'), 'nocontact' => '⚠ ' . rx('ni téléphone ni e-mail', 'بلا هاتف ولا بريد', 'no phone or e-mail')][$r['mail']] ?? '') ?></td>
      <td><?php if ($r['wa']): ?><a class="btn sm" style="background:#25a35a;border-color:#25a35a;color:#fff" target="_blank" rel="noopener" href="<?= e($r['wa']) ?>">💬 WhatsApp</a><?php endif; ?>
        <?php if ($r['link']): ?><button type="button" class="btn sm" data-copy="<?= e($r['link']) ?>" data-copied="<?= e(t('rc_copied')) ?>"><?= e(t('rc_copy')) ?></button><?php endif; ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <form method="post"><?= csrf_field() ?><button class="btn sm" name="act" value="portal_bulk_clear"><?= e(rx('Fermer', 'إغلاق', 'Close')) ?></button></form>
    <p class="muted small"><?= e(rx('Les liens sont à usage personnel et visibles ici 1 heure.', 'الروابط شخصية وتظهر هنا لمدة ساعة.', 'Links are personal and shown here for 1 hour.')) ?></p><?php endif; ?></div>
<?php endif; ?>
<form class="row" method="get"><input type="hidden" name="p" value="parents"><input name="s" value="<?= e($s) ?>" placeholder="<?= e(t('search')) ?>" class="grow" data-live=".pcard" data-none="<?= e(t('live_none')) ?>" autocomplete="off"><button class="btn"><?= e(t('search')) ?></button></form>
<div class="pgrid">
<?php foreach ($list as $p): $ks = $kidsBy[(int)$p['id']] ?? []; $ph = phone_digits($p['phone'] ?? '') !== '';
  $ps = !$p['pa_active'] && $p['pa_active'] !== null ? 'off' : ($p['pa_pw'] ? 'active' : ($p['pa_exp'] ? ($p['pa_exp'] > date('Y-m-d H:i:s') ? 'invited' : 'expired') : 'none')); ?>
  <div class="card pcard">
    <div class="row between" style="align-items:flex-start"><div style="display:flex;gap:10px;align-items:center;min-width:0"><span class="av av-i" style="width:42px;height:42px;font-size:1.1rem"><?= e(mb_substr((string)$p['full_name'], 0, 1)) ?></span>
      <div style="min-width:0"><strong><?= e($p['full_name']) ?></strong><div class="muted small"><?= e($p['job'] ?: '') ?></div></div></div>
      <span class="tag <?= $ps === 'active' ? 'ok' : ($ps === 'invited' ? 'mid' : ($ps === 'none' ? '' : 'bad')) ?>" title="<?= e(t('pt_access')) ?>">👪 <?= e(['active' => rx('Actif', 'مفعّل', 'Active'), 'invited' => rx('Invité', 'مدعو', 'Invited'), 'expired' => rx('Invitation expirée', 'انتهت الدعوة', 'Invite expired'), 'off' => rx('Désactivé', 'معطّل', 'Disabled'), 'none' => rx('Pas de compte', 'بدون حساب', 'No account')][$ps]) ?></span></div>
    <div class="row wrap top-gap" style="gap:6px">
      <?php if ($ph): ?><a class="btn small" href="tel:<?= e(preg_replace('/[^\d+]/', '', $p['phone'])) ?>">📞 <span class="ltr"><?= e($p['phone']) ?></span></a>
        <a class="btn small" style="background:#25a35a;border-color:#25a35a;color:#fff" target="_blank" rel="noopener" href="<?= e(wa_link($p['phone'], '')) ?>">💬 WhatsApp</a>
      <?php else: ?><span class="tag mid">⚠ <?= e(t('cp_warn_phone')) ?></span><?php endif; ?>
      <?php if (!empty($p['email'])): ?><a class="btn small" href="mailto:<?= e($p['email']) ?>">✉️</a><?php endif; ?></div>
    <div class="top-gap"><?php foreach ($ks as $k): ?><a class="chiplink" href="<?= e(url('children', ['a' => 'file', 'id' => $k['id']])) ?>"><?= ph_avatar_html($k, 22) ?> <?= e(child_name($k)) ?></a> <?php endforeach; if (!$ks) echo '<span class="tag bad">⚠ ' . e(rx('Aucun enfant lié', 'لا يوجد طفل مرتبط', 'No child linked')) . '</span>'; ?></div>
    <div class="row top-gap"><a class="btn small primary" href="<?= e(url('parents', ['a' => 'form', 'id' => $p['id']])) ?>"><?= e(t('edit')) ?></a><a class="btn small" href="<?= e(url('messages', ['parent' => $p['id']])) ?>">💬 <?= e(t('messages')) ?></a></div>
  </div>
<?php endforeach; if (!$list) echo '<p class="muted">' . e(t('none')) . '</p>'; ?>
</div>
