<?php
/* multisite : gestion des clients (crèches) par l'éditeur : essai, licence, paiements, demandes d'évaluation, accès support. Super admin uniquement. */
if (!is_super() || ms_in_support()) { http_response_code(403); exit(t('forbidden')); }
$tab = in_array($_GET['tab'] ?? '', ['requests', 'payments', 'settings', 'backups'], true) ? $_GET['tab'] : 'clients';
$a = (string)($_GET['a'] ?? '');
$back = fn(string $t = 'clients') => url('clients', ['tab' => $t]);

/* Sauvegardes : téléchargement (GET) */
if ($a === 'bk_dl' && ($f = backup_path((string)($_GET['name'] ?? '')))) {
    ms_audit('backup_download', basename($f));
    header('Content-Type: application/zip'); header('Content-Length: ' . filesize($f)); header('Content-Disposition: attachment; filename="' . basename($f) . '"');
    readfile($f); exit;
}
if (is_post() && str_starts_with(post('act'), 'bk_')) {
    $act = post('act'); $bk = fn() => redirect(url('clients', ['tab' => 'backups']));
    try {
        if ($act === 'bk_now') { $f = backup_create(db(), 'manuel'); ms_audit('backup_create', basename($f)); flash(t('bk_done') . ' : ' . basename($f)); }
        elseif ($act === 'bk_now_c' && ($cc = (int)post('creche_id')) && bk_creche_row($cc)) { $f = bk_create_creche(db(), $cc, 'manuel'); ms_audit('backup_create', basename($f)); flash(t('bk_done') . ' : ' . basename($f)); }
        elseif ($act === 'bk_days') { bk_set_days((int)post('days')) ? flash(t('saved')) : flash(t('bk_failed'), 'err'); }
        elseif ($act === 'bk_mailtest') { $e = mail_send(post('to'), 'Mahd — test', '<p>Mahd : ' . e(t('rp_test_ok')) . ' ✔</p>'); $e === null ? flash(t('rp_test_ok') . ' : ' . post('to')) : flash(t('rp_test_fail') . ' (' . $e . ')', 'err'); }
        elseif ($act === 'bk_delete' && ($f = backup_path(post('name')))) { @unlink($f); ms_audit('backup_delete', basename($f)); flash(t('deleted')); }
        elseif ($act === 'bk_restore' && ($f = backup_path(post('name')))) {
            if (post('confirm') !== t('bk_confirm_word')) { flash(t('bk_confirm'), 'err'); $bk(); }
            $mf = backup_inspect($f);
            if (($mf['scope'] ?? 'tout') === 'creche') { $r = bk_apply_creche(db(), $f, (int)$mf['creche']['id']); ms_audit('backup_restore', basename($f)); flash(t('bk_restored') . ' : ' . $r['safety']); $bk(); }
            $r = backup_restore(db(), $f); ms_audit('backup_restore', basename($f));
            session_unset();   // les comptes ont pu changer : on repart d'une session propre
            flash(t('bk_restored') . ' : ' . $r['safety']); redirect(url('login'));
        }
        elseif ($act === 'bk_upload') {
            $up = $_FILES['file'] ?? null;
            if (!$up || $up['error'] !== UPLOAD_ERR_OK || !backup_inspect($up['tmp_name'])) { flash(t('bk_invalid'), 'err'); $bk(); }
            $dest = backup_dir() . '/mahd-' . date('Ymd-His') . '-import.zip';
            move_uploaded_file($up['tmp_name'], $dest) ? flash(t('saved')) : flash(t('bk_failed'), 'err');
        }
    } catch (Throwable $ex) { flash(t('bk_failed') . ' (' . $ex->getMessage() . ')', 'err'); }
    $bk();
}
if (is_post()) {
    $act = post('act'); $id = (int)post('id');
    if ($act === 'enter' && val('SELECT id FROM creches WHERE id=?', [$id])) { $_SESSION['creche_id'] = $id; redirect(url('dashboard')); }
    if ($act === 'support') {
        if (ms_support_start((int)post('user_id'))) redirect(url('dashboard'));
        flash(t('ms_no_user'), 'err'); redirect($back());
    }
    if ($act === 'pwlink') {
        $tu = row("SELECT * FROM users WHERE id=? AND role<>'super' AND active=1 AND email NOT IN ('demo','demo.staff')", [(int)post('user_id')]);
        if ($tu) { $_SESSION['ms_reset'] = ['url' => pw_link(pw_token_create((int)$tu['id'])), 'name' => $tu['name'], 'phone' => (string)val('SELECT phone FROM creches WHERE id=?', [$tu['creche_id']])]; ms_audit('pw_reset_link', $tu['email'], (int)$tu['creche_id'], (int)$tu['id']); }
        else flash(t('ms_no_user'), 'err');
        redirect($back());
    }
    if ($act === 'extend') { ms_trial_extend($id, (int)post('days')) ? flash(t('saved')) : flash(t('ms_days') . ' ?', 'err'); redirect($back()); }
    if ($act === 'pay') {
        $pid = ms_payment_add($id, (int)post('amount'), (int)post('months'), post('method'), post('note'));
        $pid ? flash(t('saved')) : flash(t('amount') . ' ?', 'err');
        redirect($pid ? url('clients', ['tab' => 'payments', 'a' => 'doc', 'id' => $pid]) : $back());
    }
    if ($act === 'suspend' && val('SELECT id FROM creches WHERE id=?', [$id])) { ms_suspend($id, true); flash(t('saved')); redirect($back()); }
    if ($act === 'reactivate' && val('SELECT id FROM creches WHERE id=?', [$id])) { ms_suspend($id, false); flash(t('saved')); redirect($back()); }
    if ($act === 'price' && val('SELECT id FROM creches WHERE id=?', [$id])) {
        $pr = post('prix') === '' ? null : max(0, (int)post('prix'));
        q('INSERT INTO ms_sites (creche_id,statut,prix) VALUES (?, \'actif\', ?) ON DUPLICATE KEY UPDATE prix=VALUES(prix)', [$id, $pr ?: null]);
        flash(t('saved')); redirect($back());
    }
    if ($act === 'convert') {
        $r = ms_prospect_convert($id, max(1, (int)post('days')));
        if ($r) {
            $p = row('SELECT * FROM ms_prospects WHERE id=?', [$id]);
            $_SESSION['ms_created'] = ['email' => $p['email'], 'pw' => $r[1], 'name' => $p['contact_name'], 'phone' => $p['phone'], 'days' => max(1, (int)post('days'))];
            flash(t('saved'));
        } else flash(t('email') . ' ✗', 'err');
        redirect($back('requests'));
    }
    if ($act === 'refuse') { q("UPDATE ms_prospects SET statut='refuse' WHERE id=? AND statut='nouveau'", [$id]); flash(t('saved')); redirect($back('requests')); }
    if ($act === 'config') {
        foreach (['essai_jours' => [1, 365], 'grace_jours' => [0, 90], 'prix_defaut' => [0, 10000000], 'support_minutes' => [5, 240]] as $k => [$lo, $hi]) ms_cfg_set($k, (string)max($lo, min($hi, (int)post($k))));
        ms_cfg_set('doc_kind', post('doc_kind') === 'facture' ? 'facture' : 'recu');
        foreach (['editeur_nom', 'editeur_mentions', 'contact_email'] as $k) ms_cfg_set($k, mb_substr(post($k), 0, 500));
        ms_cfg_set('contact_whatsapp', substr(phone_digits(post('contact_whatsapp')), 0, 15));
        flash(t('saved')); redirect($back('settings'));
    }
}

/* ---------- Document imprimable (reçu ou facture, selon le réglage au moment du paiement) ---------- */
if ($a === 'doc') {
    $d = row('SELECT * FROM ms_payments WHERE id=?', [(int)($_GET['id'] ?? 0)]);
    if (!$d) { http_response_code(404); exit('404'); }
    ?>
    <div class="card receipt"><h2><?= e($d['doc_kind'] === 'facture' ? t('ms_doc_facture') : t('receipt')) ?> <?= e(t('ms_doc_no')) ?> <?= e(date('Y', strtotime($d['paid_at'])) . '-' . str_pad((string)$d['doc_no'], 4, '0', STR_PAD_LEFT)) ?></h2>
    <p><strong><?= e(ms_cfg('editeur_nom')) ?></strong></p>
    <?php if (ms_cfg('editeur_mentions') !== ''): ?><p class="muted"><?= nl2br(e(ms_cfg('editeur_mentions'))) ?></p><?php endif; ?>
    <p><?= e(t('ms_clients')) ?> : <strong><?= e($d['creche_name']) ?></strong></p>
    <p><?= e(t('ms_price')) ?> — <?= (int)$d['months'] ?> <?= e(t('ms_months')) ?> · <?= e(t('ms_period')) ?> : <?= e($d['period_from']) ?> → <?= e($d['period_to']) ?></p>
    <p><?= e(t('amount')) ?> : <strong><?= e(money($d['amount'])) ?></strong> — <?= e(t($d['method'])) ?></p>
    <p><?= e(t('date')) ?> : <?= e($d['paid_at']) ?></p>
    <button class="btn primary noprint" data-print><?= e(t('print')) ?></button></div>
    <?php
    return;
}

$created = $_SESSION['ms_created'] ?? null; unset($_SESSION['ms_created']);
$resetLink = $_SESSION['ms_reset'] ?? null; unset($_SESSION['ms_reset']);
$tabs = ['clients' => t('ms_clients'), 'requests' => t('ms_requests'), 'payments' => t('ms_payments'), 'settings' => t('ms_settings'), 'backups' => t('bk_tab')];
$newReq = (int)val("SELECT COUNT(*) FROM ms_prospects WHERE statut='nouveau'");
$wa = fn(string $phone, string $text) => 'https://wa.me/' . phone_digits($phone) . '?text=' . rawurlencode($text);
?>
<h1><?= e(t('ms_clients')) ?></h1>
<div class="tabs"><?php foreach ($tabs as $k => $label): ?><a class="<?= $tab === $k ? 'on' : '' ?>" href="<?= e($back($k)) ?>"><?= e($label) ?><?= $k === 'requests' && $newReq ? ' (' . $newReq . ')' : '' ?></a><?php endforeach; ?></div>

<?php if ($resetLink): ?>
<div class="alert ok"><b><?= e(t('pw_link_ready')) ?></b> — <?= e($resetLink['name']) ?><br><code class="ltr" style="word-break:break-all"><?= e($resetLink['url']) ?></code>
  <?php if ($resetLink['phone']): ?><br><a class="btn small" target="_blank" rel="noopener" href="<?= e($wa($resetLink['phone'], str_replace(['{name}', '{url}'], [$resetLink['name'], $resetLink['url']], t('pw_link_msg')))) ?>">💬 <?= e(t('pw_link_wa')) ?></a><?php endif; ?></div>
<?php endif; ?>
<?php if ($created): $url = ((!empty($_SERVER['HTTPS']) ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? '')); ?>
<div class="alert ok"><?= e(str_replace(['{email}', '{pw}'], [$created['email'], $created['pw']], t('ms_created_pw'))) ?>
  <?php if ($created['phone']): ?><br><a class="btn small" target="_blank" rel="noopener" href="<?= e($wa($created['phone'], render_tpl(t('ms_welcome_msg'), ['name' => $created['name'], 'n' => (string)$created['days'], 'url' => $url, 'email' => $created['email'], 'pw' => $created['pw'], 'editeur' => ms_cfg('editeur_nom')]))) ?>">💬 WhatsApp</a><?php endif; ?></div>
<?php endif; ?>

<?php if ($tab === 'clients'):
  $list = rows('SELECT c.*, (SELECT COUNT(*) FROM children k WHERE k.creche_id=c.id AND k.status="active") kids FROM creches c ORDER BY c.id');
  $stateCls = ['essai' => 'mid', 'actif' => 'ok', 'grace' => 'mid', 'suspendu' => 'bad']; ?>
<div class="card"><table>
<tr><th><?= e(t('ms_clients')) ?></th><th><?= e(t('status')) ?></th><th><?= e(t('ms_end')) ?></th><th><?= e(t('children')) ?></th><th><?= e(t('ms_price')) ?></th><th></th></tr>
<?php foreach ($list as $c):
  $st = ms_state((int)$c['id']); $site = ms_site((int)$c['id']);
  $users = rows("SELECT id,name,email,role FROM users WHERE creche_id=? AND role<>'super' AND active=1 ORDER BY role, name", [$c['id']]);
  $soon = $st['days_left'] !== null && $st['days_left'] <= 7 && in_array($st['state'], ['essai', 'actif', 'grace'], true); ?>
<tr class="<?= $st['state'] === 'suspendu' ? 'dim' : '' ?>">
  <td><strong><?= e($c['name']) ?></strong><br><span class="muted ltr"><?= e((string)$c['phone']) ?></span></td>
  <td><span class="tag <?= $stateCls[$st['state']] ?>"><?= e(t('ms_state_' . $st['state'])) ?></span></td>
  <td><?= $st['end'] ? e($st['end']) . '<br><span class="muted">' . ($st['days_left'] >= 0 ? $st['days_left'] . ' ' . e(t('ms_left')) : '−' . abs($st['days_left']) . ' ' . e(t('ms_days'))) . '</span>' : e(t('ms_no_limit')) ?></td>
  <td><?= (int)$c['kids'] ?></td>
  <td><?= e(money(ms_price((int)$c['id']))) ?><?= !empty($site['prix']) ? ' <span class="muted">(' . e(t('ms_custom_price')) . ')</span>' : '' ?></td>
  <td>
    <details><summary class="btn small"><?= e(t('edit')) ?></summary>
      <form method="post" class="row wrap top-gap"><?= csrf_field() ?><input type="hidden" name="act" value="enter"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="btn small primary"><?= e(t('switch_creche')) ?></button></form>
      <form method="post" class="row wrap top-gap"><?= csrf_field() ?><input type="hidden" name="act" value="support">
        <select name="user_id" required><option value="">— <?= e(t('ms_support_as')) ?> —</option><?php foreach ($users as $u): ?><option value="<?= (int)$u['id'] ?>"><?= e($u['name'] . ' (' . ($u['role'] === 'director' ? t('director') : t('staff_role')) . ')') ?></option><?php endforeach; ?></select>
        <button class="btn small">🛟 <?= e(t('ms_support')) ?></button></form>
      <form method="post" class="row wrap top-gap"><?= csrf_field() ?><input type="hidden" name="act" value="pwlink">
        <select name="user_id" required><option value="">— <?= e(t('pw_link_btn')) ?> —</option><?php foreach ($users as $u): ?><option value="<?= (int)$u['id'] ?>"><?= e($u['name']) ?></option><?php endforeach; ?></select>
        <button class="btn small">🔑</button></form>
      <form method="post" class="row wrap top-gap"><?= csrf_field() ?><input type="hidden" name="act" value="extend"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
        <input type="number" name="days" min="1" max="365" class="amt" value="<?= (int)ms_cfg('essai_jours') ?>"> <?= e(t('ms_days')) ?> <button class="btn small"><?= e(t('ms_extend_trial')) ?></button></form>
      <form method="post" class="row wrap top-gap"><?= csrf_field() ?><input type="hidden" name="act" value="pay"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
        <input type="number" name="months" min="1" max="36" class="amt" value="1"> <?= e(t('ms_months')) ?>
        <input type="number" name="amount" min="1" class="amt" value="<?= ms_price((int)$c['id']) ?>">
        <select name="method"><option value="cash"><?= e(t('cash')) ?></option><option value="transfer"><?= e(t('transfer')) ?></option><option value="cheque"><?= e(t('cheque')) ?></option></select>
        <button class="btn small primary"><?= e(t('ms_add_payment')) ?></button></form>
      <form method="post" class="row wrap top-gap"><?= csrf_field() ?><input type="hidden" name="act" value="price"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
        <input type="number" name="prix" min="0" class="amt" value="<?= e((string)($site['prix'] ?? '')) ?>" placeholder="<?= e(ms_cfg('prix_defaut')) ?>"> <button class="btn small"><?= e(t('ms_custom_price')) ?></button></form>
      <form method="post" class="top-gap"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
        <?php if ($st['state'] === 'suspendu'): ?><input type="hidden" name="act" value="reactivate"><button class="btn small">▶ <?= e(t('ms_reactivate')) ?></button>
        <?php else: ?><input type="hidden" name="act" value="suspend"><button class="btn small danger">⏸ <?= e(t('ms_suspend')) ?></button><?php endif; ?></form>
    </details>
    <?php if ($soon && $c['phone']): ?><a class="btn small top-gap" target="_blank" rel="noopener" href="<?= e($wa((string)$c['phone'], render_tpl(t('ms_remind_msg'), ['name' => $c['name'], 'what' => t($st['state'] === 'essai' ? 'ms_remind_trial' : 'ms_remind_license'), 'date' => (string)$st['end'], 'editeur' => ms_cfg('editeur_nom')]))) ?>">💬 <?= e(t('ms_remind')) ?></a><?php endif; ?>
  </td></tr>
<?php endforeach; ?></table></div>

<?php elseif ($tab === 'requests'):
  $reqs = rows('SELECT * FROM ms_prospects ORDER BY (statut="nouveau") DESC, id DESC LIMIT 200'); ?>
<div class="card"><table>
<?php foreach ($reqs as $r): ?>
<tr><td><strong><?= e($r['creche_name']) ?></strong><br><span class="muted"><?= e($r['city'] ?? '') ?></span></td>
  <td><?= e($r['contact_name']) ?><br><span class="muted ltr"><?= e($r['phone']) ?> · <?= e($r['email']) ?></span><?= $r['message'] ? '<br><span class="muted">' . e($r['message']) . '</span>' : '' ?></td>
  <td><span class="tag <?= $r['statut'] === 'nouveau' ? 'mid' : ($r['statut'] === 'converti' ? 'ok' : 'bad') ?>"><?= e(t('ms_p_' . $r['statut'])) ?></span><br><span class="muted"><?= e(substr($r['created_at'], 0, 10)) ?></span></td>
  <td><?php if ($r['statut'] === 'nouveau'): ?>
    <form method="post" class="row wrap"><?= csrf_field() ?><input type="hidden" name="act" value="convert"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
      <input type="number" name="days" min="1" max="365" class="amt" value="<?= (int)ms_cfg('essai_jours') ?>"> <?= e(t('ms_days')) ?> <button class="btn small primary"><?= e(t('ms_convert')) ?></button></form>
    <form method="post" class="top-gap"><?= csrf_field() ?><input type="hidden" name="act" value="refuse"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn small danger"><?= e(t('ms_refuse')) ?></button></form>
  <?php endif; ?></td></tr>
<?php endforeach; if (!$reqs) echo '<tr><td class="muted">' . e(t('none')) . '</td></tr>'; ?></table></div>

<?php elseif ($tab === 'payments'):
  $pays = rows('SELECT * FROM ms_payments ORDER BY id DESC LIMIT 300'); ?>
<div class="card"><table>
<?php foreach ($pays as $d): ?>
<tr><td><?= e($d['paid_at']) ?></td><td><?= e($d['creche_name']) ?></td><td><?= e(money($d['amount'])) ?></td><td class="muted"><?= (int)$d['months'] ?> <?= e(t('ms_months')) ?> · <?= e($d['period_from']) ?> → <?= e($d['period_to']) ?></td>
  <td><a class="btn small" target="_blank" href="<?= e(url('clients', ['tab' => 'payments', 'a' => 'doc', 'id' => $d['id']])) ?>"><?= e($d['doc_kind'] === 'facture' ? t('ms_doc_facture') : t('receipt')) ?> <?= (int)$d['doc_no'] ?></a></td></tr>
<?php endforeach; if (!$pays) echo '<tr><td class="muted">' . e(t('none')) . '</td></tr>'; ?></table></div>

<?php elseif ($tab === 'backups'):
$miss = backup_ready(); $list = bk_list(); $crList = rows('SELECT id, name FROM creches ORDER BY name'); $age = backup_age_hours();
$cron = ((!empty($_SERVER['HTTPS']) ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? '')) . '/cron.php?token=' . backup_token();
?>
<?php if ($miss): ?><div class="alert err"><?= e(t('bk_missing')) ?> (<?= e($miss) ?>)</div><?php endif; ?>
<?php if ($age === null): ?><div class="alert err"><?= e(t('bk_never')) ?></div><?php elseif ($age > 48): ?><div class="alert err"><?= e(str_replace('{h}', (string)$age, t('bk_old'))) ?></div><?php endif; ?>
<p class="muted"><?= e(t('bk_hint')) ?></p>
<form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="act" value="bk_now"><button class="btn primary" <?= $miss ? 'disabled' : '' ?>>💾 <?= e(t('bk_now')) ?></button></form>
<form method="post" class="row wrap top-gap"><?= csrf_field() ?><input type="hidden" name="act" value="bk_now_c"><select name="creche_id"><?php foreach ($crList as $cr): ?><option value="<?= (int)$cr['id'] ?>"><?= e($cr['name']) ?></option><?php endforeach; ?></select><button class="btn small" <?= $miss ? 'disabled' : '' ?>>💾 <?= e(rx('Sauvegarder une seule crèche', 'نسخ حضانة واحدة', 'Back up one crèche only')) ?></button></form>
<form method="post" class="row wrap top-gap"><?= csrf_field() ?><input type="hidden" name="act" value="bk_days"><label><?= e(rx('Conservation (jours, 3 à 365)', 'مدة الحفظ (أيام، 3 إلى 365)', 'Retention (days, 3 to 365)')) ?> <input type="number" name="days" min="3" max="365" value="<?= (int)bk_days() ?>"></label><button class="btn small"><?= e(t('save')) ?></button><span class="muted small"><?= e(rx('Les 3 dernières nuits sont toujours gardées.', 'آخر 3 ليالٍ تُحفظ دائماً.', 'The 3 latest nights are always kept.')) ?></span></form>
<div class="card"><table>
<?php foreach ($list as $b): ?>
<tr><td class="ltr"><?= e($b['name']) ?><br><small class="muted"><?= e($b['scope'] === 'creche' ? rx('Une crèche : ', 'حضانة واحدة: ', 'One crèche: ') . $b['creche_name'] : rx('Toutes les crèches', 'جميع الحضانات', 'All crèches') . ($b['names'] ? ' (' . implode(', ', $b['names']) . ')' : '')) ?></small></td><td class="muted"><?= e(round($b['size'] / 1024)) ?> Ko</td><td class="row">
  <a class="btn small" href="<?= e(url('clients', ['tab' => 'backups', 'a' => 'bk_dl', 'name' => $b['name']])) ?>">⬇ <?= e(t('bk_download')) ?></a>
  <form method="post" class="row" data-confirm="<?= e(t('confirm_delete')) ?>"><?= csrf_field() ?><input type="hidden" name="act" value="bk_delete"><input type="hidden" name="name" value="<?= e($b['name']) ?>"><button class="btn small danger">✕</button></form>
  <form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="act" value="bk_restore"><input type="hidden" name="name" value="<?= e($b['name']) ?>"><input name="confirm" placeholder="<?= e(t('bk_confirm_word')) ?>" size="11" autocomplete="off"><button class="btn small"><?= e(t('bk_restore')) ?></button></form>
</td></tr>
<?php endforeach; if (!$list) echo '<tr><td class="muted">' . e(t('none')) . '</td></tr>'; ?></table></div>
<form method="post" enctype="multipart/form-data" class="card row"><?= csrf_field() ?><input type="hidden" name="act" value="bk_upload"><input type="file" name="file" accept=".zip" required><button class="btn small"><?= e(t('bk_upload')) ?></button></form>
<div class="card"><b><?= e(t('rp_cron_title')) ?></b><p class="muted small"><?= e(t('rp_cron_hint')) ?></p><code class="ltr" style="word-break:break-all"><?= e($cron) ?></code></div>
<div class="card"><b>✉ SMTP</b> — <?= mail_cfg() ? '<span class="tag ok">✔ ' . e(t('rp_smtp_ok')) . '</span>' : '<span class="muted">' . e(t('rp_smtp_missing')) . '</span><br><small class="ltr muted">' . e(mail_diag()) . '</small>' ?>
  <form method="post" class="row wrap top-gap"><?= csrf_field() ?><input type="hidden" name="act" value="bk_mailtest"><input type="email" name="to" placeholder="<?= e(t('rp_test_to')) ?>" required><button class="btn small"><?= e(t('rp_smtp_test')) ?></button></form></div>

<?php else: ?>
<form method="post" class="card grid2"><?= csrf_field() ?><input type="hidden" name="act" value="config">
  <label><?= e(t('ms_set_essai_jours')) ?><input type="number" name="essai_jours" min="1" max="365" value="<?= e(ms_cfg('essai_jours')) ?>"></label>
  <label><?= e(t('ms_set_grace')) ?><input type="number" name="grace_jours" min="0" max="90" value="<?= e(ms_cfg('grace_jours')) ?>"></label>
  <label><?= e(t('ms_set_prix')) ?><input type="number" name="prix_defaut" min="0" value="<?= e(ms_cfg('prix_defaut')) ?>"></label>
  <label><?= e(t('ms_set_doc')) ?><select name="doc_kind"><option value="recu" <?= ms_cfg('doc_kind') === 'recu' ? 'selected' : '' ?>><?= e(t('ms_doc_recu')) ?></option><option value="facture" <?= ms_cfg('doc_kind') === 'facture' ? 'selected' : '' ?>><?= e(t('ms_doc_facture')) ?></option></select></label>
  <label><?= e(t('ms_set_support')) ?><input type="number" name="support_minutes" min="5" max="240" value="<?= e(ms_cfg('support_minutes')) ?>"></label>
  <label><?= e(t('ms_set_editeur')) ?><input name="editeur_nom" value="<?= e(ms_cfg('editeur_nom')) ?>"></label>
  <label><?= e(t('email')) ?><input type="email" name="contact_email" value="<?= e(ms_cfg('contact_email')) ?>"></label>
  <label><?= e(rx('Numéro WhatsApp de l\'éditeur (bulle d\'aide)', 'رقم واتساب الناشر (فقاعة المساعدة)', 'Publisher WhatsApp number (help bubble)')) ?><input name="contact_whatsapp" inputmode="tel" placeholder="213xxxxxxxxx" value="<?= e(ms_cfg('contact_whatsapp')) ?>"><small class="muted"><?= e(rx('Avec l\'indicatif du pays, sans + ni espaces. Vide = pas de bulle.', 'مع رمز الدولة، دون + ولا فراغات. فارغ = بدون فقاعة.', 'With country code, no + or spaces. Empty = no bubble.')) ?></small></label>
  <label class="span2"><?= e(t('ms_set_mentions')) ?><textarea name="editeur_mentions" rows="3"><?= e(ms_cfg('editeur_mentions')) ?></textarea></label>
  <div class="span2"><button class="btn primary"><?= e(t('save')) ?></button></div>
</form>
<?php endif; ?>
