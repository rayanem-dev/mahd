<?php
$a = $_GET['a'] ?? 'list';
$id = (int)($_GET['id'] ?? 0);
$sections = array_filter(array_map('trim', explode(',', (string)setting('sections', ''))));

if (is_post()) children_handle_post($id);

/* ---------- Formulaire ---------- */
if ($a === 'form') {
    $c = $id ? get_child($id) : null;
    if ($id && !$c) { http_response_code(404); exit('404'); }
    $c ??= ['first_name' => '', 'last_name' => '', 'birth_date' => '', 'gender' => 'M', 'section' => '', 'enroll_date' => date('Y-m-d'), 'leave_date' => '', 'monthly_fee' => '', 'allergies' => '', 'notes' => '', 'status' => ($_GET['st'] ?? '') === 'waiting' ? 'waiting' : 'active', 'reg_no' => next_reg_no(), 'school_year' => school_year_of(), 'registration_fee' => '', 'transport_fee' => '', 'medical_notes' => '', 'leave_reason' => '', 'transport_info' => '', 'activities' => ''];
    ?>
    <h1><?= e($id ? t('edit') : t('add')) ?> — <?= e(t('children')) ?></h1>
    <form method="post" class="card grid2">
      <?= csrf_field() ?><input type="hidden" name="act" value="save">
      <label><?= e(t('first_name')) ?><input name="first_name" value="<?= e($c['first_name']) ?>" required></label>
      <label><?= e(t('last_name')) ?><input name="last_name" value="<?= e($c['last_name']) ?>" required></label>
      <label><?= e(t('birth_date')) ?><input type="date" name="birth_date" value="<?= e($c['birth_date']) ?>"></label>
      <label><?= e(t('gender')) ?><select name="gender"><option value="M" <?= $c['gender'] === 'M' ? 'selected' : '' ?>><?= e(t('boy')) ?></option><option value="F" <?= $c['gender'] === 'F' ? 'selected' : '' ?>><?= e(t('girl')) ?></option></select></label>
      <label><?= e(t('section')) ?><input name="section" list="secs" value="<?= e($c['section']) ?>"><datalist id="secs"><?php foreach ($sections as $s): ?><option value="<?= e($s) ?>"><?php endforeach; ?></datalist></label>
      <label><?= e(t('monthly_fee')) ?><input type="number" step="1" min="0" name="monthly_fee" value="<?= e($c['monthly_fee']) ?>"></label>
      <label><?= e(t('enroll_date')) ?><input type="date" name="enroll_date" value="<?= e($c['enroll_date']) ?>"></label>
      <label><?= e(t('leave_date')) ?><input type="date" name="leave_date" value="<?= e($c['leave_date']) ?>"></label>
      <?php if (!$id): ?><label><?= e(t('reg_no')) ?><input type="number" name="reg_no" value="<?= e($c['reg_no']) ?>"></label><?php endif; ?>
      <label><?= e(t('status')) ?><select name="status"><option value="active" <?= $c['status'] === 'active' ? 'selected' : '' ?>><?= e(t('active')) ?></option><option value="waiting" <?= $c['status'] === 'waiting' ? 'selected' : '' ?>><?= e(t('waiting')) ?></option><option value="left" <?= $c['status'] === 'left' ? 'selected' : '' ?>><?= e(t('left')) ?></option></select></label>
      <label><?= e(t('school_year')) ?><input name="school_year" pattern="\d{4}-\d{2}" placeholder="2026-27" value="<?= e($c['school_year']) ?>"></label>
      <label><?= e(t('registration_fee')) ?><input type="number" min="0" name="registration_fee" value="<?= e($c['registration_fee']) ?>"></label>
      <label><?= e(t('transport_fee')) ?><input type="number" min="0" name="transport_fee" value="<?= e($c['transport_fee']) ?>"></label>
      <label><?= e(t('leave_reason')) ?><input name="leave_reason" value="<?= e($c['leave_reason']) ?>"></label>
      <label class="span2"><?= e(t('medical_notes')) ?><input name="medical_notes" value="<?= e($c['medical_notes']) ?>"></label>
      <label><?= e(t('transport_info')) ?><input name="transport_info" value="<?= e($c['transport_info']) ?>"></label>
      <label><?= e(t('activities')) ?><input name="activities" value="<?= e($c['activities']) ?>"></label>
      <?php if (!$id): $allP = rows('SELECT id, full_name, phone FROM parents WHERE creche_id=? ORDER BY full_name', [cid()]); ?>
      <h3 class="span2" style="margin:8px 0 0">👪 <?= e(t('cp_block')) ?></h3>
      <p class="span2 muted" style="margin:0"><?= e(rx('Obligatoire : il reçoit par défaut le droit de récupérer l\'enfant (pointage de sortie). Une autre personne peut être saisie librement à la sortie.', 'إجباري: يحق له استلام الطفل افتراضيا (تسجيل الخروج). يمكن كتابة شخص آخر عند الخروج.', 'Required: this parent may pick the child up by default (check-out). Anyone else can be typed freely at check-out.')) ?></p>
      <?php if ($allP): ?><label class="span2"><?= e(t('cp_existing')) ?><select name="parent_id" data-req-unless=".preq"><option value="">—</option><?php foreach ($allP as $ap): ?><option value="<?= (int)$ap['id'] ?>"><?= e($ap['full_name'] . ($ap['phone'] ? ' · ' . $ap['phone'] : '')) ?></option><?php endforeach; ?></select></label><?php endif; ?>
      <label><?= e(t('cp_name')) ?> *<input name="p_name" class="preq" autocomplete="off" required></label>
      <label><?= e(t('relation')) ?><select name="p_relation"><option value="<?= e(t('father')) ?>"><?= e(t('father')) ?></option><option value="<?= e(t('mother')) ?>"><?= e(t('mother')) ?></option><option value="<?= e(t('other')) ?>"><?= e(t('other')) ?></option></select></label>
      <label><?= e(t('phone')) ?> *<input name="p_phone" class="ltr preq" inputmode="tel" autocomplete="off" required></label>
      <label><?= e(t('email')) ?><input type="email" name="p_email" class="ltr" autocomplete="off"></label>
      <?php endif; ?>
      <label class="span2"><?= e(t('allergies')) ?><input name="allergies" value="<?= e($c['allergies']) ?>"></label>
      <label class="span2"><?= e(t('notes')) ?><textarea name="notes" rows="3"><?= e($c['notes']) ?></textarea></label>
      <div class="span2 row"><button class="btn primary"><?= e(t('save')) ?></button><a class="btn" href="<?= e(url('children')) ?>"><?= e(t('cancel')) ?></a></div>
    </form>
    <?php
    return;
}

/* ---------- Dossier complet ---------- */
if ($a === 'file') {
    $c = get_child($id);
    if (!$c) { http_response_code(404); exit('404'); }
    $links = rows('SELECT p.*, cp.relation, cp.can_pickup FROM parents p JOIN child_parent cp ON cp.parent_id=p.id WHERE cp.child_id=? ORDER BY p.id', [$id]);
    $allParents = rows('SELECT id, full_name FROM parents WHERE creche_id=? ORDER BY full_name', [cid()]);
    $vaccines = rows('SELECT * FROM vaccinations WHERE child_id=? AND creche_id=? ORDER BY done_on IS NULL DESC, COALESCE(due_on, done_on)', [$id, cid()]);
    $docs = rows('SELECT * FROM child_documents WHERE child_id=? AND creche_id=? ORDER BY id DESC', [$id, cid()]);
    $authPickups = rows('SELECT * FROM authorized_pickups WHERE child_id=? AND creche_id=?', [$id, cid()]);
    $att = rows('SELECT * FROM attendance WHERE child_id=? ORDER BY day DESC LIMIT 15', [$id]);
    $pay = rows('SELECT * FROM payments WHERE child_id=? ORDER BY paid_at DESC, id DESC LIMIT 15', [$id]);
    ?>
    <div class="row between">
      <h1 style="display:flex;align-items:center;gap:12px"><?= ph_avatar_html($c, 56) ?><span><span class="badge"><?= str_pad((string)$c['reg_no'], 3, '0', STR_PAD_LEFT) ?></span> <?= e(child_name($c)) ?></span></h1>
      <div class="row">
        <a class="btn" href="<?= e(url('children', ['a' => 'form', 'id' => $id])) ?>"><?= e(t('edit')) ?></a>
        <a class="btn" target="_blank" href="<?= e(url('card', ['id' => $id])) ?>"><?= e(t('print_card')) ?></a>
        <a class="btn" href="<?= e(url('payments', ['child' => $id])) ?>"><?= e(t('payments')) ?></a>
        <?php if ($c['status'] === 'waiting'): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="enroll"><button class="btn primary"><?= e(t('enroll_now')) ?></button></form><?php endif; ?>
      </div>
    </div>
    <h3 id="parents">👪 <?= e(t('parents')) ?></h3>
    <?php if (!$links): ?><p class="alert err">⚠ <?= e(t('cp_warn_none')) ?> — <?= e(t('cp_hint')) ?></p><?php elseif (!array_filter($links, fn($x) => phone_digits($x['phone']) !== '')): ?><p class="alert err">⚠ <?= e(t('cp_warn_phone')) ?></p><?php endif; ?>
    <div class="card">
      <?php foreach ($links as $p): ?>
        <div class="row between line">
          <div><strong><?= e($p['full_name']) ?></strong> <span class="tag"><?= e($p['relation']) ?></span>
            <?= $p['can_pickup'] ? '' : '<span class="tag warn">✗ ' . e(t('can_pickup')) . '</span>' ?><br><span class="muted ltr"><?= e($p['phone']) ?></span></div>
          <div class="row">
            <a class="btn small" href="<?= e(url('messages', ['parent' => $p['id'], 'child' => $id])) ?>"><?= e(t('send_msg')) ?></a>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="unlink"><input type="hidden" name="parent_id" value="<?= (int)$p['id'] ?>"><button class="btn small danger">✕</button></form>
          </div>
        </div>
      <?php endforeach; if (!$links) echo '<p class="muted">' . e(t('none')) . '</p>'; ?>
      <form method="post" class="row wrap top-gap"><?= csrf_field() ?><input type="hidden" name="act" value="link">
        <select name="parent_id" required><option value="">— <?= e(t('link_parent')) ?> —</option><?php foreach ($allParents as $p): ?><option value="<?= (int)$p['id'] ?>"><?= e($p['full_name']) ?></option><?php endforeach; ?></select>
        <select name="relation"><option value="<?= e(t('father')) ?>"><?= e(t('father')) ?></option><option value="<?= e(t('mother')) ?>"><?= e(t('mother')) ?></option><option value="<?= e(t('other')) ?>"><?= e(t('other')) ?></option></select>
        <select name="can_pickup"><option value="1">✓ <?= e(t('can_pickup')) ?></option><option value="0">✗ <?= e(t('can_pickup')) ?></option></select>
        <button class="btn small primary"><?= e(t('add')) ?></button>
        <a class="btn small" href="<?= e(url('parents', ['a' => 'form', 'child' => $id])) ?>">+ <?= e(t('parents')) ?></a>
      </form>
    </div>

    <div class="card grid2">
      <div><span class="muted"><?= e(t('age')) ?></span><br><?= e(age_label($c['birth_date'])) ?: '—' ?> <?= $c['birth_date'] ? '(' . e($c['birth_date']) . ')' : '' ?></div>
      <div><span class="muted"><?= e(t('section')) ?></span><br><?= e($c['section'] ?: '—') ?></div>
      <div><span class="muted"><?= e(t('enroll_date')) ?></span><br><?= e($c['enroll_date']) ?></div>
      <div><span class="muted"><?= e(t('monthly_fee')) ?></span><br><?= e(money($c['monthly_fee'])) ?></div>
      <div><span class="muted"><?= e(t('allergies')) ?></span><br><?= e($c['allergies'] ?: '—') ?></div>
      <div><span class="muted"><?= e(t('status')) ?></span><br><?= e(['active' => t('active'), 'waiting' => t('waiting'), 'left' => t('left')][$c['status']]) ?></div>
      <div><span class="muted"><?= e(t('school_year')) ?></span><br><?= e($c['school_year'] ?: '—') ?></div>
      <div><span class="muted"><?= e(t('registration_fee')) ?> / <?= e(t('transport_fee')) ?></span><br><?= e(money($c['registration_fee'])) ?> / <?= e(money($c['transport_fee'])) ?></div>
      <?php if ($c['medical_notes']): ?><div class="span2"><span class="muted"><?= e(t('medical_notes')) ?></span><br><span class="tag bad">💊 <?= e($c['medical_notes']) ?></span></div><?php endif; ?>
      <?php if ($c['transport_info'] || $c['activities']): ?><div class="span2"><span class="muted"><?= e(t('transport_info')) ?> / <?= e(t('activities')) ?></span><br><?= e($c['transport_info'] ?: '—') ?> · <?= e($c['activities'] ?: '—') ?></div><?php endif; ?>
      <?php if ($c['status'] === 'left' && $c['leave_reason']): ?><div class="span2"><span class="muted"><?= e(t('leave_reason')) ?></span><br><?= e($c['leave_reason']) ?></div><?php endif; ?>
      <?php if ($c['notes']): ?><div class="span2"><span class="muted"><?= e(t('notes')) ?></span><br><?= nl2br(e($c['notes'])) ?></div><?php endif; ?>
    </div>

    <h3><?= e(t('pickups')) ?></h3>
    <div class="card">
      <?php foreach (pickups($id) as $pk): ?><span class="tag"><?= e($pk['name']) ?><?= $pk['rel'] ? ' · ' . e($pk['rel']) : '' ?></span> <?php endforeach; ?>
      <?php foreach ($authPickups as $ap): ?>
        <form method="post" class="row line"><?= csrf_field() ?><input type="hidden" name="act" value="del_pickup"><input type="hidden" name="pickup_id" value="<?= (int)$ap['id'] ?>">
          <span><?= e($ap['full_name']) ?> <span class="muted"><?= e($ap['relation']) ?> <span class="ltr"><?= e($ap['phone']) ?></span></span></span><button class="btn small danger">✕</button></form>
      <?php endforeach; ?>
      <form method="post" class="row wrap top-gap"><?= csrf_field() ?><input type="hidden" name="act" value="add_pickup">
        <input name="full_name" placeholder="<?= e(t('full_name')) ?>" required><input name="relation" placeholder="<?= e(t('relation')) ?>"><input name="phone" class="ltr" placeholder="<?= e(t('phone')) ?>">
        <button class="btn small primary"><?= e(t('add_pickup')) ?></button></form>
    </div>

    <h3>💉 <?= e(t('vaccinations')) ?></h3>
    <div class="card">
      <?php foreach ($vaccines as $v): $overdue = !$v['done_on'] && $v['due_on'] && $v['due_on'] < date('Y-m-d'); ?>
        <div class="row between line wrap"><span><strong><?= e($v['name']) ?></strong>
          <?php if ($v['done_on']): ?><span class="tag ok">✓ <?= e($v['done_on']) ?></span><?php else: ?><span class="tag <?= $overdue ? 'bad' : 'mid' ?>"><?= e(t('due_on')) ?> <?= e($v['due_on'] ?: '—') ?></span><?php endif; ?></span>
          <span class="row"><?php if (!$v['done_on']): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="vaccine_done"><input type="hidden" name="vid" value="<?= (int)$v['id'] ?>"><button class="btn small primary"><?= e(t('mark_done')) ?></button></form><?php endif; ?>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="del_vaccine"><input type="hidden" name="vid" value="<?= (int)$v['id'] ?>"><button class="btn small danger">✕</button></form></span></div>
      <?php endforeach; if (!$vaccines) echo '<p class="muted">' . e(t('none')) . '</p>'; ?>
      <form method="post" class="row wrap top-gap"><?= csrf_field() ?><input type="hidden" name="act" value="add_vaccine">
        <input name="name" placeholder="<?= e(t('vaccine_name')) ?>" required><input type="date" name="due_on" title="<?= e(t('due_on')) ?>"><input type="date" name="done_on" title="<?= e(t('done_on')) ?>">
        <button class="btn small primary"><?= e(t('add')) ?></button></form>
    </div>

    <h3>📷 <?= e(rx('Photos', 'الصور', 'Photos')) ?></h3>
    <div class="card row wrap" style="align-items:center"><?= ph_avatar_html($c, 64) ?>
      <form method="post" enctype="multipart/form-data" class="row wrap grow" style="align-items:center"><?= csrf_field() ?><input type="hidden" name="act" value="avatar">
        <label class="grow"><span class="muted small"><?= e(rx('Photo de profil de l\'enfant (le parent peut aussi l\'ajouter depuis son espace)', 'الصورة الشخصية للطفل (يمكن للولي إضافتها من فضائه أيضا)', 'Child profile photo (the parent can also add it from their space)')) ?></span><input type="file" name="avatar" accept="image/jpeg,image/png,image/webp" required></label>
        <button class="btn small primary"><?= e(t('save')) ?></button></form>
      <?php if (!empty($c['avatar'])): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="del_avatar"><button class="btn small danger">✕</button></form><?php endif; ?></div>
    <div class="card row between wrap"><div><span class="tag <?= e(ph_level_tone((int)($c['photo_level'] ?? 0))) ?>"><?= e(ph_level_label((int)($c['photo_level'] ?? 0))) ?></span><?= (int)($c['photo_level'] ?? 0) === 0 ? ' <span class="muted small">' . e(rx('Aucune photo ne peut être prise tant que les parents n\'ont pas signé.', 'لا يمكن التقاط صور قبل توقيع الأولياء.', 'No photo may be taken until parents have signed.')) . '</span>' : '' ?></div>
      <div class="row"><a class="btn small" href="<?= e(url('photos', ['a' => 'consents', 'child' => $id])) ?>">📋 <?= e(rx('Autorisation', 'الترخيص', 'Consent')) ?></a><?php if ((int)($c['photo_level'] ?? 0) > 0): ?><a class="btn small" href="<?= e(url('photos', ['child' => $id])) ?>">📷 <?= e(rx('Album', 'الألبوم', 'Album')) ?></a><?php endif; ?></div></div>

    <h3>📎 <?= e(t('documents')) ?></h3>
    <div class="card">
      <?php foreach ($docs as $d): ?>
        <div class="row between line"><span><span class="tag"><?= e(t('doc_' . $d['doc_type'])) ?></span>
          <a target="_blank" href="<?= e(url('doc', ['id' => $d['id']])) ?>"><?= e($d['original_name']) ?></a> <span class="muted"><?= e(round($d['size'] / 1024)) ?> Ko</span></span>
          <form method="post" data-confirm="<?= e(t('confirm_delete')) ?>"><?= csrf_field() ?><input type="hidden" name="act" value="del_doc"><input type="hidden" name="doc_id" value="<?= (int)$d['id'] ?>"><button class="btn small danger">✕</button></form></div>
      <?php endforeach; if (!$docs) echo '<p class="muted">' . e(t('none')) . '</p>'; ?>
      <form method="post" enctype="multipart/form-data" class="row wrap top-gap"><?= csrf_field() ?><input type="hidden" name="act" value="upload_doc">
        <select name="doc_type"><option value="birth"><?= e(t('doc_birth')) ?></option><option value="vaccine"><?= e(t('doc_vaccine')) ?></option><option value="medical"><?= e(t('doc_medical')) ?></option><option value="id"><?= e(t('doc_id')) ?></option><option value="other"><?= e(t('doc_other')) ?></option></select>
        <input type="file" name="doc" accept="application/pdf,image/*" capture="environment" required>
        <button class="btn small primary"><?= e(t('upload')) ?> / <?= e(t('scan_doc')) ?></button></form>
    </div>

    <div class="grid2">
      <div><h3><?= e(t('attendance')) ?></h3><div class="card"><table>
        <?php foreach ($att as $r): ?><tr><td><?= e($r['day']) ?></td><td class="ltr"><?= e(substr((string)$r['check_in'], 0, 5)) ?> → <?= e(substr((string)$r['check_out'], 0, 5)) ?: '…' ?></td></tr><?php endforeach; if (!$att) echo '<tr><td class="muted">' . e(t('none')) . '</td></tr>'; ?>
      </table></div></div>
      <div><h3><?= e(t('payments')) ?></h3><div class="card"><table>
        <?php foreach ($pay as $r): ?><tr><td><?= e($r['period']) ?></td><td><?= e(money($r['amount'])) ?></td><td class="muted"><?= e($r['paid_at']) ?></td></tr><?php endforeach; if (!$pay) echo '<tr><td class="muted">' . e(t('none')) . '</td></tr>'; ?>
      </table></div></div>
    </div>
    <?php if (is_director()): ?>
    <form method="post" data-confirm="<?= e(t('confirm_delete')) ?>" class="top-gap"><?= csrf_field() ?><input type="hidden" name="act" value="delete"><button class="btn danger"><?= e(t('delete')) ?></button></form>
    <?php endif;
    return;
}

/* ---------- Liste ---------- */
$s = trim((string)($_GET['s'] ?? ''));
$sec = trim((string)($_GET['sec'] ?? ''));
$st = (string)($_GET['st'] ?? 'active');
if (!in_array($st, ['active', 'waiting', 'left'], true)) $st = 'active';
$years = school_years();
$yr = in_array($_GET['yr'] ?? '', $years, true) ? $_GET['yr'] : '';
$counts = array_column(rows('SELECT status, COUNT(*) n FROM children WHERE creche_id=? GROUP BY status', [cid()]), 'n', 'status');
$sql = 'SELECT DISTINCT c.* FROM children c LEFT JOIN child_parent cp ON cp.child_id=c.id LEFT JOIN parents p ON p.id=cp.parent_id WHERE c.creche_id=? AND c.status=?';
$p = [cid(), $st];
if ($s !== '') {
    $sql .= ' AND (c.first_name LIKE ? OR c.last_name LIKE ? OR c.reg_no = ? OR p.full_name LIKE ? OR p.phone LIKE ?)';
    array_push($p, "%$s%", "%$s%", (int)$s, "%$s%", "%$s%");
}
if ($sec !== '') { $sql .= ' AND c.section=?'; $p[] = $sec; }
if ($yr !== '') { $sql .= ' AND c.school_year=?'; $p[] = $yr; }
$list = rows($sql . ' ORDER BY c.reg_no', $p);
$tabs = ['active' => t('tab_registered'), 'waiting' => t('tab_waiting'), 'left' => t('tab_left')];

/* Export de la liste (mêmes filtres) : Excel mis en forme ou page imprimable / PDF */
if ($a === 'xlsx' || $a === 'print') {
    $par = [];
    if ($list) foreach (rows('SELECT cp.child_id, p.full_name, p.phone FROM child_parent cp JOIN parents p ON p.id=cp.parent_id WHERE p.creche_id=? AND cp.child_id IN (' . implode(',', array_map('intval', array_column($list, 'id'))) . ') ORDER BY p.full_name', [cid()]) as $x) $par[$x['child_id']][] = $x;
    $cur = setting('currency_label', 'DA'); $title = t('children') . ' — ' . $tabs[$st] . ($sec !== '' ? ' — ' . $sec : '') . ($yr !== '' ? ' — ' . $yr : '');
    $data = array_map(fn($c) => [str_pad((string)$c['reg_no'], 3, '0', STR_PAD_LEFT), child_name($c), $c['gender'] === 'F' ? t('girl') : t('boy'), (string)$c['birth_date'], (string)($c['section'] ?? ''), (string)$c['enroll_date'], (float)$c['monthly_fee'],
        implode(' / ', array_map(fn($x) => $x['full_name'], $par[$c['id']] ?? [])), implode(' / ', array_filter(array_map(fn($x) => $x['phone'], $par[$c['id']] ?? []))), trim($c['allergies'] . ' ' . $c['medical_notes'])], $list);
    if ($a === 'xlsx') {
        $b = new XlsxBook(); $sh = $b->sheet(t('children'), ['rtl' => lang() === 'ar', 'landscape' => true, 'footer' => 'Mahd — ' . creche()['name']]);
        $sh->title($title . ' — ' . creche()['name'], 10)->subtitle(count($list) . ' · ' . date('d/m/Y'), 10)->blank();
        $sh->header([t('reg_no'), t('full_name'), t('gender'), t('birth_date'), t('section'), t('enroll_date'), t('monthly_fee') . ' (' . $cur . ')', t('parents'), t('phone'), t('allergies')], [8, 28, 9, 13, 14, 13, 16, 32, 24, 30]);
        foreach ($data as $r) $sh->row($r, ['c', 't', 'c', 'd', 't', 'd', 'm', 't', 't', 'w']);
        $sh->total(['', t('total') . ' : ' . count($list), '', '', '', '', array_sum(array_column($data, 6)), '', '', ''], ['t', 't', 't', 't', 't', 't', 'm', 't', 't', 't']);
        $b->download('enfants-' . $st . '-' . date('Y-m-d') . '.xlsx');
    }
    doc_open($title, count($list) . ' · ' . date('d/m/Y'), ['landscape' => true]);
    if ($data) doc_table([t('reg_no'), t('full_name'), t('section'), t('birth_date'), t('monthly_fee'), t('parents'), t('phone')], array_map(fn($r) => [$r[0], $r[1], $r[4], $r[3], rp_money($r[6], $cur), $r[7], $r[8]], $data), ['c', 'l', 'l', 'c', 'n', 'l', 'l'], ['', t('total') . ' : ' . count($list), '', '', rp_money(array_sum(array_column($data, 6)), $cur), '', '']); else doc_empty(t('none'));
    doc_close();
}
?>
<div class="row between"><h1><?= e(t('children')) ?></h1>
<div class="row"><a class="btn" target="_blank" href="<?= e(url('card', ['all' => 'children', 'sec' => $sec])) ?>">🪪 <?= e($sec !== '' ? rx('Imprimer les cartes du groupe', 'طباعة بطاقات الفوج', 'Print the group\'s cards') : rx('Imprimer toutes les cartes', 'طباعة كل البطاقات', 'Print all cards')) ?></a><a class="btn" href="<?= e(url('children', ['a' => 'xlsx', 'st' => $st, 'yr' => $yr, 'sec' => $sec, 's' => $s])) ?>">📊 <?= e(t('export_excel')) ?></a><a class="btn" target="_blank" href="<?= e(url('children', ['a' => 'print', 'st' => $st, 'yr' => $yr, 'sec' => $sec, 's' => $s])) ?>">📄 <?= e(t('export_pdf')) ?></a>
<a class="btn primary" href="<?= e(url('children', ['a' => 'form', 'st' => $st])) ?>">+ <?= e(t('add')) ?></a></div></div>
<div class="tabs"><?php foreach ($tabs as $k => $label): ?><a class="<?= $st === $k ? 'on' : '' ?>" href="<?= e(url('children', ['st' => $k, 'yr' => $yr])) ?>"><?= e($label) ?> <span class="muted">(<?= (int)($counts[$k] ?? 0) ?>)</span></a><?php endforeach; ?></div>
<form class="row wrap" method="get"><input type="hidden" name="p" value="children"><input type="hidden" name="st" value="<?= e($st) ?>">
  <input name="s" value="<?= e($s) ?>" placeholder="<?= e(t('search_hint')) ?>" class="grow" data-live=".cards > .card" data-none="<?= e(t('live_none')) ?>" autocomplete="off">
  <select name="yr" data-autosubmit><option value=""><?= e(t('all')) ?> — <?= e(t('school_year')) ?></option><?php foreach ($years as $y): ?><option <?= $y === $yr ? 'selected' : '' ?>><?= e($y) ?></option><?php endforeach; ?></select>
  <select name="sec" data-autosubmit><option value=""><?= e(t('all')) ?> — <?= e(t('section')) ?></option><?php foreach ($sections as $x): ?><option <?= $x === $sec ? 'selected' : '' ?>><?= e($x) ?></option><?php endforeach; ?></select>
  <button class="btn"><?= e(t('search')) ?></button></form>
<div class="cards">
<?php foreach ($list as $c): $mp = main_parent((int)$c['id']); ?>
  <div class="card kid">
    <div class="row between"><span class="badge"><?= str_pad((string)$c['reg_no'], 3, '0', STR_PAD_LEFT) ?></span><span class="tag"><?= e($c['section'] ?: '—') ?></span></div>
    <h3 style="display:flex;align-items:center;gap:8px"><?= ph_avatar_html($c, 34) ?><?= e(child_name($c)) ?></h3>
    <div class="muted"><?= e(age_label($c['birth_date'])) ?></div>
    <div class="muted"><?= e($mp['full_name'] ?? '') ?> <span class="ltr"><?= e($mp['phone'] ?? '') ?></span></div>
    <?php if (!$mp): ?><span class="tag bad">⚠ <?= e(t('cp_warn_none')) ?></span><?php elseif (phone_digits($mp['phone']) === ''): ?><span class="tag mid">⚠ <?= e(t('cp_warn_phone')) ?></span><?php endif; ?>
    <div class="top-gap"><?php if ($c['allergies']): ?><span class="tag bad">⚠ <?= e($c['allergies']) ?></span> <?php endif; ?><?php if ($c['medical_notes']): ?><span class="tag bad">💊 <?= e($c['medical_notes']) ?></span><?php endif; ?></div>
    <div class="row top-gap"><a class="btn small primary" href="<?= e(url('children', ['a' => 'file', 'id' => $c['id']])) ?>"><?= e(t('file')) ?></a>
    <a class="btn small" href="<?= e(url('children', ['a' => 'form', 'id' => $c['id']])) ?>"><?= e(t('edit')) ?></a></div>
  </div>
<?php endforeach; if (!$list) echo '<p class="muted">' . e(t('none')) . '</p>'; ?>
</div>
