<?php
require_director();
$id = (int)($_GET['id'] ?? 0);
$fnEdit = (int)($_GET['fn'] ?? 0);
if (is_post() && !$id) $id = (int)post('id');
$C = creche();
$langs = ['fr' => 'Français', 'ar' => 'العربية', 'en' => 'English'];
$myLang = array_key_exists(lang(), $langs) ? lang() : 'fr';
fn_ensure(cid());
if (is_post() && val("SELECT 1 FROM users WHERE email IN ('demo','demo.staff') AND id=? AND creche_id=?", [$id ?: (int)post('id'), cid()])) { flash(t('forbidden'), 'err'); redirect(url('users')); }
$pickLang = fn(string $l) => array_key_exists($l, $langs) ? $l : $myLang;
/** Mémorise (en session, 1 h) l'accès d'une personne pour que la directrice puisse l'envoyer ; le mot de passe n'est jamais relisible ensuite. */
$remember = function (array $u, string $pw) {
    $st = $u['staff_id'] ? row('SELECT phone FROM staff WHERE id=? AND creche_id=?', [$u['staff_id'], cid()]) : null;
    $fnName = $u['function_id'] ? (string)val('SELECT name FROM staff_functions WHERE id=? AND creche_id=?', [$u['function_id'], cid()]) : '';
    $_SESSION['pm_creds'][(int)$u['id']] = ['pw' => $pw, 'login' => $u['email'], 'name' => $u['name'], 'phone' => (string)($st['phone'] ?? ''), 'mail' => (string)($u['contact_email'] ?? ''), 'fn' => $fnName, 'at' => time()];
    if (count($_SESSION['pm_creds']) > 80) array_shift($_SESSION['pm_creds']);
};
if (is_post()) {
    $act = post('act');
    if ($act === 'save') {
        $role = in_array(post('role'), ['director', 'staff'], true) ? post('role') : 'staff';
        $name = trim(post('name')); $pw = (string)($_POST['password'] ?? '');
        $login = trim(post('login') !== '' ? post('login') : post('email'));   // « email » : ancien nom du champ
        $cmail = trim(post('contact_email')); if ($cmail !== '' && !filter_var($cmail, FILTER_VALIDATE_EMAIL)) { flash(t('email') . ' ?', 'err'); redirect(url('users', $id ? ['id' => $id] : [])); }
        $fnId = (int)post('function_id'); if ($fnId && !val('SELECT id FROM staff_functions WHERE id=? AND creche_id=?', [$fnId, cid()])) $fnId = 0;
        $fnName = $fnId ? (string)val('SELECT name FROM staff_functions WHERE id=? AND creche_id=?', [$fnId, cid()]) : trim(post('job'));
        $perms = $role === 'director' ? null : perm_clean($_POST['perms'] ?? []);
        $f = ['phone' => trim(post('phone')) ?: null, 'section' => trim(post('section')) ?: null, 'salary' => (float)post('salary', '0'), 'hire' => post('hire_date') ?: null, 'edu' => isset($_POST['is_educator']) ? 1 : 0];
        if ($name === '') { flash(t('name') . ' ?', 'err'); redirect(url('users', $id ? ['id' => $id] : [])); }
        if ($pw !== '' && strlen($pw) < 8) { flash(t('password') . ' (8+)', 'err'); redirect(url('users', $id ? ['id' => $id] : [])); }
        if ($id && ($u = row("SELECT * FROM users WHERE id=? AND creche_id=? AND role<>'super'", [$id, cid()]))) {
            if ($login === '') $login = $u['email'];
            if ($login !== $u['email'] && val('SELECT id FROM users WHERE email=? AND id<>?', [$login, $id])) { flash(t('login_id') . ' ?', 'err'); redirect(url('users', ['id' => $id])); }
            if ((int)$u['id'] === (int)user()['id']) $role = $u['role'];   // on ne se retire pas ses propres droits
            q('UPDATE users SET name=?, email=?, role=?, perms=?, function_id=?, contact_email=? WHERE id=? AND creche_id=?', [$name, $login, $role, (int)$u['id'] === (int)user()['id'] ? $u['perms'] : $perms, $fnId ?: null, $cmail ?: null, $id, cid()]);
            if ($u['staff_id'] && val('SELECT id FROM staff WHERE id=? AND creche_id=?', [$u['staff_id'], cid()]))
                q('UPDATE staff SET full_name=?, phone=?, job=?, section=?, salary=?, hire_date=?, is_educator=? WHERE id=? AND creche_id=?', [$name, $f['phone'], $fnName ?: null, $f['section'], $f['salary'], $f['hire'], $f['edu'], $u['staff_id'], cid()]);
            elseif (post('staff_link') !== '' && ($sid = (int)post('staff_link')) && val('SELECT id FROM staff WHERE id=? AND creche_id=?', [$sid, cid()]) && !val('SELECT id FROM users WHERE staff_id=? AND creche_id=?', [$sid, cid()]))
                q('UPDATE users SET staff_id=? WHERE id=? AND creche_id=?', [$sid, $id, cid()]);
            if ($pw !== '') { q('UPDATE users SET password_hash=? WHERE id=? AND creche_id=?', [password_hash($pw, PASSWORD_DEFAULT), $id, cid()]); $remember(row('SELECT * FROM users WHERE id=?', [$id]), $pw); pw_session_keep((int)$id); }
            flash(t('saved')); redirect(url('users'));
        }
        // création : toujours un accès, et une fiche personnel (sauf directrice sans fiche, ou fiche existante choisie)
        if ($login === '') $login = pm_login_suggest($name, $C);
        if (val('SELECT id FROM users WHERE email=?', [$login])) { flash(t('login_id') . ' ?', 'err'); redirect(url('users')); }
        $gen = $pw === ''; if ($gen) $pw = pm_gen_password();
        $sid = (int)post('staff_link');
        if ($sid && (!val('SELECT id FROM staff WHERE id=? AND creche_id=?', [$sid, cid()]) || val('SELECT id FROM users WHERE staff_id=? AND creche_id=?', [$sid, cid()]))) $sid = 0;
        if (!$sid && (isset($_POST['make_staff']) || $role === 'staff')) {
            q('INSERT INTO staff (creche_id,code,full_name,phone,job,section,salary,hire_date,status,is_educator) VALUES (?,?,?,?,?,?,?,?,?,?)', [cid(), new_code(), $name, $f['phone'], $fnName ?: null, $f['section'], $f['salary'], $f['hire'] ?: date('Y-m-d'), 'active', $f['edu']]);
            $sid = (int)db()->lastInsertId();
        }
        q('INSERT INTO users (creche_id,name,email,password_hash,role,perms,staff_id,function_id,contact_email) VALUES (?,?,?,?,?,?,?,?,?)', [cid(), $name, $login, password_hash($pw, PASSWORD_DEFAULT), $role, $perms, $sid ?: null, $fnId ?: null, $cmail ?: null]);
        $nid = (int)db()->lastInsertId(); $nu = row('SELECT * FROM users WHERE id=?', [$nid]); $remember($nu, $pw);
        $msg = t('saved');
        if (isset($_POST['send_mail']) && $cmail !== '') {
            $er = pm_send_mail($C, $cmail, $name, $login, $pw, $pickLang(post('lang')), $fnName);
            $msg .= ' · ' . ($er === null ? rx('E-mail envoyé à ', 'تم إرسال البريد إلى ', 'E-mail sent to ') . $cmail : rx('E-mail non envoyé : ', 'لم يُرسل البريد: ', 'E-mail not sent: ') . $er);
        }
        flash($msg); redirect(url('users'));
    }
    if ($act === 'creds') {   // renouveler le mot de passe, ou envoyer par e-mail
        $u = row("SELECT * FROM users WHERE id=? AND creche_id=? AND role<>'super'", [$id ?: (int)post('id'), cid()]);
        if (!$u) { redirect(url('users')); }
        $c0 = $_SESSION['pm_creds'][(int)$u['id']] ?? null;
        if (post('via') === 'new' || !$c0 || time() - (int)$c0['at'] > 3600) {
            $pw = pm_gen_password(); q('UPDATE users SET password_hash=? WHERE id=? AND creche_id=?', [password_hash($pw, PASSWORD_DEFAULT), $u['id'], cid()]); $remember($u, $pw); pw_session_keep((int)$u['id']); $c0 = $_SESSION['pm_creds'][(int)$u['id']];
            flash(rx('Nouveau mot de passe créé : envoyez-le ci-dessous.', 'تم إنشاء كلمة مرور جديدة: أرسلها أدناه.', 'New password created: send it below.'));
        }
        if (post('via') === 'mail') {
            $to = trim(post('to')) ?: $c0['mail'];
            if (!filter_var($to, FILTER_VALIDATE_EMAIL)) flash(t('email') . ' ?', 'err');
            else { $er = pm_send_mail($C, $to, $u['name'], $u['email'], $c0['pw'], $pickLang(post('lang')), $c0['fn']); flash($er === null ? rx('E-mail envoyé à ', 'تم إرسال البريد إلى ', 'E-mail sent to ') . $to : rx('E-mail non envoyé : ', 'لم يُرسل البريد: ', 'E-mail not sent: ') . $er, $er === null ? 'ok' : 'err'); if ($er === null && $to !== (string)$u['contact_email']) q('UPDATE users SET contact_email=? WHERE id=? AND creche_id=?', [$to, $u['id'], cid()]); }
        }
        redirect(url('users'));
    }
    if ($act === 'creds_all') {   // envoi groupé : nouveau mot de passe + e-mail automatique + cartes WhatsApp pour chaque personne concernée
        $everOn = array_column(rows("SELECT DISTINCT user_id FROM activity_log WHERE creche_id=? AND action='login' AND user_id IS NOT NULL", [cid()]), 'user_id', 'user_id'); $nOk = $nMail = $nFail = $nSkip = 0; $lg = $pickLang(post('lang'));
        foreach (rows("SELECT * FROM users WHERE creche_id=? AND role<>'super' AND active=1 AND id<>? ORDER BY name", [cid(), user()['id']]) as $u) {   // pas de nouveaux accès pour un compte désactivé
            if (isset($everOn[$u['id']]) && !isset($_POST['again'])) { $nSkip++; continue; }   // déjà connecté : on ne lui change pas son mot de passe sans demande
            if (in_array($u['email'], ['demo', 'demo.staff'], true)) continue;
            $pw = pm_gen_password(); q('UPDATE users SET password_hash=? WHERE id=? AND creche_id=?', [password_hash($pw, PASSWORD_DEFAULT), $u['id'], cid()]); $remember($u, $pw); $nOk++;
            $to = trim((string)($u['contact_email'] ?? ''));
            if (filter_var($to, FILTER_VALIDATE_EMAIL)) { $er = pm_send_mail($C, $to, $u['name'], $u['email'], $pw, $lg, (string)$_SESSION['pm_creds'][(int)$u['id']]['fn']); if ($er === null) $nMail++; else $nFail++; }
        }
        act_log('user.creds_all', 'user', null, '', $nOk . ' / ' . $nMail);
        flash($nOk ? str_replace(['{n}', '{m}', '{f}'], [(string)$nOk, (string)$nMail, (string)$nFail], rx('{n} accès créés · {m} e-mails envoyés · {f} échecs. Les autres : envoyez par WhatsApp depuis les cartes ci-dessous.', 'تم إنشاء {n} دخولا · {m} بريدا أُرسل · {f} فشل. للبقية: أرسل عبر واتساب من البطاقات أدناه.', '{n} accesses created · {m} e-mails sent · {f} failures. For the others: send by WhatsApp from the cards below.')) : rx('Personne à traiter : tous se sont déjà connectés.', 'لا أحد للمعالجة: الجميع سجل الدخول سابقا.', 'Nobody to process: everyone has already signed in.'));
        redirect(url('users'));
    }
    if ($act === 'close_creds') { unset($_SESSION['pm_creds'][(int)post('id')]); redirect(url('users')); }
    if ($act === 'delete') {
        q("DELETE FROM users WHERE id=? AND creche_id=? AND role<>'super' AND id<>?", [$id ?: (int)post('id'), cid(), user()['id']]);
        flash(t('deleted'));
        redirect(url('users'));
    }
    if ($act === 'fn_save') {
        $nm = trim(post('fn_name')); $fid = (int)post('fn_id');
        if ($nm === '') { flash(t('name') . ' ?', 'err'); redirect(url('users')); }
        if ($fid && val('SELECT id FROM staff_functions WHERE id=? AND creche_id=?', [$fid, cid()])) {
            if (val('SELECT id FROM staff_functions WHERE creche_id=? AND name=? AND id<>?', [cid(), $nm, $fid])) { flash(t('name') . ' ?', 'err'); redirect(url('users', ['fn' => $fid])); }
            q('UPDATE staff_functions SET name=?, perms=?, educator=? WHERE id=? AND creche_id=?', [$nm, perm_clean($_POST['fn_perms'] ?? []), isset($_POST['fn_educator']) ? 1 : 0, $fid, cid()]);
        } elseif (!val('SELECT id FROM staff_functions WHERE creche_id=? AND name=?', [cid(), $nm])) {
            q('INSERT INTO staff_functions (creche_id,name,perms,educator,sort) VALUES (?,?,?,?,?)', [cid(), $nm, perm_clean($_POST['fn_perms'] ?? []), isset($_POST['fn_educator']) ? 1 : 0, 100 + (int)val('SELECT COUNT(*) FROM staff_functions WHERE creche_id=?', [cid()])]);
        } else { flash(t('name') . ' ?', 'err'); redirect(url('users')); }
        flash(t('saved')); redirect(url('users'));
    }
    if ($act === 'fn_delete') {
        $fid = (int)post('fn_id'); q('UPDATE users SET function_id=NULL WHERE function_id=? AND creche_id=?', [$fid, cid()]); q('DELETE FROM staff_functions WHERE id=? AND creche_id=?', [$fid, cid()]);
        flash(t('deleted')); redirect(url('users'));
    }
}
$fns = fn_list(cid()); $fnById = array_column($fns, null, 'id');
$list = rows('SELECT u.*, s.phone sphone, s.salary, s.section FROM users u LEFT JOIN staff s ON s.id=u.staff_id AND s.creche_id=u.creche_id WHERE u.creche_id=? ORDER BY u.role<>"director", u.name', [cid()]);
$orphans = rows('SELECT s.* FROM staff s WHERE s.creche_id=? AND s.status="active" AND NOT EXISTS (SELECT 1 FROM users u WHERE u.staff_id=s.id) ORDER BY s.full_name', [cid()]);
$edit = $id ? row('SELECT u.*, s.phone sphone, s.salary, s.section, s.hire_date, s.is_educator FROM users u LEFT JOIN staff s ON s.id=u.staff_id AND s.creche_id=u.creche_id WHERE u.id=? AND u.creche_id=?', [$id, cid()]) : null;
$fromStaff = !$edit && ($sl = (int)($_GET['staff'] ?? 0)) ? row('SELECT * FROM staff WHERE id=? AND creche_id=? AND NOT EXISTS (SELECT 1 FROM users u WHERE u.staff_id=staff.id)', [$sl, cid()]) : null;
$fe = $fnEdit ? ($fnById[$fnEdit] ?? null) : null;
$cat = perm_catalog();
$creds = array_filter($_SESSION['pm_creds'] ?? [], fn($c) => time() - (int)$c['at'] <= 3600);
$curPerms = $edit ? ($edit['role'] === 'director' ? [] : perms_of($edit)) : [];
$curFn = $edit['function_id'] ?? 0;
$val = fn(string $k, $d = '') => $edit ? ($edit[$k] ?? $d) : ($fromStaff ? ($k === 'name' ? $fromStaff['full_name'] : ($fromStaff[$k] ?? $d)) : $d);
?>
<h1><?= e(t('users')) ?></h1>
<form method="post" class="card row wrap"><?= csrf_field() ?><input type="hidden" name="act" value="creds_all">
  <b>📨 <?= e(rx('Envoyer les accès à toutes les personnes', 'إرسال الدخول لكل الأشخاص', 'Send access to everyone')) ?></b>
  <label><?= e(rx('Langue', 'اللغة', 'Language')) ?> <select name="lang"><?php foreach ($langs as $lk => $ln): ?><option value="<?= e($lk) ?>" <?= $lk === $myLang ? 'selected' : '' ?>><?= e($ln) ?></option><?php endforeach; ?></select></label>
  <label class="check"><input type="checkbox" name="again"> <?= e(rx('Inclure ceux déjà connectés (leur mot de passe sera remplacé)', 'تضمين من سجّل الدخول سابقا (ستُستبدل كلمة مرورهم)', 'Include those already signed in (their password will be replaced)')) ?></label>
  <button class="btn primary" data-confirm="<?= e(rx('Créer un mot de passe et envoyer les accès aux personnes qui ne se sont jamais connectées ?', 'إنشاء كلمة مرور وإرسال الدخول لمن لم يسجل الدخول أبدا؟', 'Create a password and send access to people who never signed in?')) ?>">📨 <?= e(rx('Envoyer', 'إرسال', 'Send')) ?></button>
  <span class="muted small"><?= e(rx('E-mail automatique (adresse de contact) + carte WhatsApp pour chacun.', 'بريد تلقائي (عنوان الاتصال) + بطاقة واتساب لكل شخص.', 'Automatic e-mail (contact address) + a WhatsApp card for each.')) ?></span></form>
<p class="muted"><?= e(rx('Une personne = un accès + une fiche personnel, créés ensemble. La fonction pré-coche des droits que vous pouvez modifier.', 'الشخص = حساب دخول + بطاقة موظف تُنشآن معا. الوظيفة تحدد حقوقا مسبقة يمكنك تعديلها.', 'A person = a login + a staff record, created together. The function pre-ticks rights you can change.')) ?></p>

<?php foreach ($creds as $uid => $cr): $waTxt = fn($l) => pm_wa_text($C, $cr['name'], $cr['login'], $cr['pw'], $l, $cr['fn']); ?>
<div class="card creds"><div class="row between"><h3>🔑 <?= e($cr['name']) ?></h3>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="close_creds"><input type="hidden" name="id" value="<?= (int)$uid ?>"><button class="btn small">✕</button></form></div>
  <p class="muted small"><?= e(rx('À envoyer maintenant : le mot de passe ne s\'affichera plus ensuite (vous pourrez en créer un nouveau).', 'أرسله الآن: لن تظهر كلمة المرور لاحقا (يمكنك إنشاء أخرى).', 'Send it now: the password will not be shown again (you can create a new one).')) ?></p>
  <div class="creds-box ltr"><div><span class="muted"><?= e(rx('Code', 'الرمز', 'Code')) ?></span> <b><?= e($C['slug'] ?? '') ?></b></div><div><span class="muted"><?= e(rx('Identifiant', 'المعرّف', 'Login')) ?></span> <b><?= e($cr['login']) ?></b></div><div><span class="muted"><?= e(t('password')) ?></span> <b><?= e($cr['pw']) ?></b></div></div>
  <form method="post" class="row wrap top-gap"><?= csrf_field() ?><input type="hidden" name="act" value="creds"><input type="hidden" name="via" value="mail"><input type="hidden" name="id" value="<?= (int)$uid ?>">
    <input type="email" name="to" class="ltr" value="<?= e($cr['mail']) ?>" placeholder="e-mail" style="min-width:220px">
    <select name="lang"><?php foreach ($langs as $lk => $ln): ?><option value="<?= e($lk) ?>" <?= $lk === $myLang ? 'selected' : '' ?>><?= e($ln) ?></option><?php endforeach; ?></select>
    <button class="btn primary">✉ <?= e(rx('Envoyer par e-mail', 'إرسال بالبريد', 'Send by e-mail')) ?></button></form>
  <p class="row wrap top-gap"><span class="muted">💬 WhatsApp :</span>
    <?php foreach ($langs as $lk => $ln): ?><?php if ($cr['phone'] !== ''): ?><a class="btn small" target="_blank" rel="noopener" href="<?= e(wa_link($cr['phone'], $waTxt($lk))) ?>"><?= e($ln) ?></a><?php endif; ?><?php endforeach; ?>
    <?php if ($cr['phone'] === ''): ?><span class="muted small"><?= e(rx('Ajoutez un téléphone à la fiche pour utiliser WhatsApp.', 'أضف هاتفا في البطاقة لاستعمال واتساب.', 'Add a phone number to use WhatsApp.')) ?></span><?php endif; ?></p>
</div>
<?php endforeach; ?>

<div class="card"><table>
<?php foreach ($list as $u): $pl = $u['role'] === 'director' ? [] : perms_of($u); ?><tr>
  <td><strong><?= e($u['name']) ?></strong><br><span class="muted small"><?= e($u['role'] === 'director' ? t('director') : ($fnById[$u['function_id']]['name'] ?? t('staff_role'))) ?></span></td>
  <td class="ltr muted"><?= e($u['email']) ?></td>
  <td><?php if ($u['role'] === 'director'): ?><span class="tag ok"><?= e(rx('Tous les droits', 'كل الحقوق', 'All rights')) ?></span><?php else: foreach ($pl as $pk): ?><span class="tag" title="<?= e($cat[$pk][0]) ?>"><?= $cat[$pk][1] ?></span> <?php endforeach; endif; ?></td>
  <td class="row"><a class="btn small" href="<?= e(url('users', ['id' => $u['id']])) ?>"><?= e(t('edit')) ?></a>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="creds"><input type="hidden" name="via" value="new"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><button class="btn small" title="<?= e(rx('Nouveau mot de passe à envoyer', 'كلمة مرور جديدة للإرسال', 'New password to send')) ?>">🔑</button></form>
<?php if ($u['id'] != user()['id']): ?><form method="post" data-confirm="<?= e(t('confirm_delete')) ?>"><?= csrf_field() ?><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><button class="btn small danger">✕</button></form><?php endif; ?></td></tr>
<?php endforeach; ?></table></div>

<?php if ($orphans): ?><div class="card"><h3><?= e(rx('Fiches personnel sans accès', 'بطاقات موظفين بدون حساب', 'Staff records without a login')) ?></h3>
  <?php foreach ($orphans as $o): ?><div class="row between line"><span><?= e($o['full_name']) ?> <span class="muted small"><?= e($o['job']) ?></span></span><a class="btn small primary" href="<?= e(url('users', ['staff' => $o['id']])) ?>#nouveau"><?= e(rx('Créer l\'accès', 'إنشاء الحساب', 'Create login')) ?></a></div><?php endforeach; ?></div><?php endif; ?>

<h3 id="nouveau"><?= e($edit ? t('edit') . ' — ' . $edit['name'] : rx('Nouvelle personne', 'شخص جديد', 'New person')) ?></h3>
<form method="post" class="card grid2"><?= csrf_field() ?><input type="hidden" name="act" value="save">
  <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>
  <?php if ($fromStaff): ?><input type="hidden" name="staff_link" value="<?= (int)$fromStaff['id'] ?>"><?php endif; ?>
  <label><?= e(t('full_name')) ?><input name="name" value="<?= e($val('name')) ?>" required></label>
  <label><?= e(rx('Fonction', 'الوظيفة', 'Function')) ?><select name="function_id" data-fn-perms>
    <option value="0" data-perms="" data-educator="0">— <?= e(rx('Autre / directrice', 'أخرى / مديرة', 'Other / director')) ?> —</option>
    <?php foreach ($fns as $fx): ?><option value="<?= (int)$fx['id'] ?>" data-perms="<?= e($fx['perms']) ?>" data-educator="<?= (int)$fx['educator'] ?>" <?= (int)$fx['id'] === (int)$curFn ? 'selected' : '' ?>><?= e($fx['name']) ?></option><?php endforeach; ?></select></label>
  <label><?= e(rx('Identifiant', 'المعرّف', 'Login')) ?><input name="login" class="ltr" value="<?= $edit ? e($edit['email']) : '' ?>" placeholder="<?= e(rx('(automatique : prenom.nom + code crèche)', '(تلقائي: الاسم + رمز الحضانة)', '(automatic: first.last + crèche code)')) ?>" autocomplete="off"></label>
  <label><?= e(t('email')) ?> <span class="muted small">(<?= e(rx('pour envoyer les accès', 'لإرسال بيانات الدخول', 'to send the login')) ?>)</span><input type="email" name="contact_email" class="ltr" value="<?= e($edit['contact_email'] ?? '') ?>"></label>
  <label><?= e(t('phone')) ?> <span class="muted small">(WhatsApp)</span><input name="phone" class="ltr" value="<?= e($edit ? ($edit['sphone'] ?? '') : ($fromStaff['phone'] ?? '')) ?>"></label>
  <label><?= e(t('section')) ?><input name="section" value="<?= e($edit ? ($edit['section'] ?? '') : ($fromStaff['section'] ?? '')) ?>"></label>
  <label><?= e(t('salary')) ?><input type="number" min="0" name="salary" value="<?= e($edit ? ($edit['salary'] ?? '') : ($fromStaff['salary'] ?? '')) ?>"></label>
  <label><?= e(t('hire_date')) ?><input type="date" name="hire_date" value="<?= e($edit ? ($edit['hire_date'] ?? date('Y-m-d')) : ($fromStaff['hire_date'] ?? date('Y-m-d'))) ?>"></label>
  <label><?= e(t('role')) ?><select name="role"><option value="staff"><?= e(t('staff_role')) ?></option><option value="director" <?= ($edit['role'] ?? '') === 'director' ? 'selected' : '' ?>><?= e(t('director')) ?></option></select></label>
  <label><?= e($edit ? t('new_password') : t('password') . ' (' . rx('vide = créé automatiquement', 'فارغ = تلقائي', 'empty = automatic') . ')') ?><input type="password" name="password" minlength="8" autocomplete="new-password"></label>
  <label class="check span2"><input type="checkbox" id="is_educator" name="is_educator" <?= ($edit ? ($edit['is_educator'] ?? 0) : ($fromStaff['is_educator'] ?? 1)) ? 'checked' : '' ?>> <?= e(t('is_educator')) ?></label>
  <fieldset class="span2 perms"><legend><?= e(rx('Droits de cette personne', 'حقوق هذا الشخص', 'This person\'s rights')) ?></legend>
    <?php foreach ($cat as $pk => [$pl, $pi]): ?><label class="check"><input type="checkbox" name="perms[]" value="<?= e($pk) ?>" <?= in_array($pk, $curPerms, true) ? 'checked' : '' ?>> <?= $pi ?> <?= e($pl) ?></label><?php endforeach; ?>
    <p class="muted small"><?= e(rx('La directrice a toujours tous les droits. Réglages, Utilisateurs et Journal restent réservés à la direction.', 'المديرة لديها كل الحقوق دائما. الإعدادات والمستخدمون والسجل للإدارة فقط.', 'The director always has every right. Settings, Users and Journal stay director-only.')) ?></p></fieldset>
  <?php if (!$edit): ?>
  <label class="check span2"><input type="checkbox" name="send_mail" checked> ✉ <?= e(rx('Envoyer les accès par e-mail (si une adresse est saisie)', 'إرسال بيانات الدخول بالبريد (إذا أُدخل عنوان)', 'Send the login by e-mail (if an address is entered)')) ?></label>
  <label><?= e(rx('Langue du message', 'لغة الرسالة', 'Message language')) ?><select name="lang"><?php foreach ($langs as $lk => $ln): ?><option value="<?= e($lk) ?>" <?= $lk === $myLang ? 'selected' : '' ?>><?= e($ln) ?></option><?php endforeach; ?></select></label>
  <?php elseif (!$edit['staff_id'] && $orphans): ?>
  <label class="span2"><?= e(rx('Relier à une fiche personnel existante', 'ربط ببطاقة موظف موجودة', 'Link to an existing staff record')) ?><select name="staff_link"><option value="">—</option><?php foreach ($orphans as $o): ?><option value="<?= (int)$o['id'] ?>"><?= e($o['full_name']) ?></option><?php endforeach; ?></select></label>
  <?php endif; ?>
  <div class="span2 row"><button class="btn primary"><?= e(t('save')) ?></button><?php if ($edit || $fromStaff): ?><a class="btn" href="<?= e(url('users')) ?>"><?= e(t('cancel')) ?></a><?php endif; ?></div>
</form>

<h3><?= e(rx('Fonctions', 'الوظائف', 'Functions')) ?></h3>
<div class="card"><table>
<?php foreach ($fns as $fx): ?><tr><td><strong><?= e($fx['name']) ?></strong></td><td><?php foreach (array_filter(explode(',', $fx['perms'])) as $pk): ?><span class="tag" title="<?= e($cat[$pk][0] ?? '') ?>"><?= $cat[$pk][1] ?? '' ?></span> <?php endforeach; ?></td>
  <td class="row"><a class="btn small" href="<?= e(url('users', ['fn' => $fx['id']])) ?>#fonction"><?= e(t('edit')) ?></a>
  <form method="post" data-confirm="<?= e(t('confirm_delete')) ?>"><?= csrf_field() ?><input type="hidden" name="act" value="fn_delete"><input type="hidden" name="fn_id" value="<?= (int)$fx['id'] ?>"><button class="btn small danger">✕</button></form></td></tr>
<?php endforeach; ?></table></div>
<form method="post" class="card grid2" id="fonction"><?= csrf_field() ?><input type="hidden" name="act" value="fn_save"><input type="hidden" name="fn_id" value="<?= (int)($fe['id'] ?? 0) ?>">
  <label><?= e($fe ? t('edit') : rx('Nouvelle fonction', 'وظيفة جديدة', 'New function')) ?><input name="fn_name" value="<?= e($fe['name'] ?? '') ?>" required></label>
  <label class="check"><input type="checkbox" name="fn_educator" <?= !empty($fe['educator']) ? 'checked' : '' ?>> <?= e(t('is_educator')) ?></label>
  <fieldset class="span2 perms"><legend><?= e(rx('Droits cochés par défaut', 'الحقوق الافتراضية', 'Default rights')) ?></legend>
    <?php $fp = $fe ? array_filter(explode(',', $fe['perms'])) : []; foreach ($cat as $pk => [$pl, $pi]): ?><label class="check"><input type="checkbox" name="fn_perms[]" value="<?= e($pk) ?>" <?= in_array($pk, $fp, true) ? 'checked' : '' ?>> <?= $pi ?> <?= e($pl) ?></label><?php endforeach; ?></fieldset>
  <div class="span2"><button class="btn primary"><?= e(t('save')) ?></button><?php if ($fe): ?> <a class="btn" href="<?= e(url('users')) ?>"><?= e(t('cancel')) ?></a><?php endif; ?></div>
</form>
