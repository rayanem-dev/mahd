<?php
/* Envoi via WhatsApp (lien wa.me) : le message est journalisé puis WhatsApp s'ouvre pré-rempli. Aucun envoi automatique. */
if (is_post()) {
    $act = post('act');
    if ($act === 'send') {
        $p = row('SELECT * FROM parents WHERE id=? AND creche_id=?', [(int)post('parent_id'), cid()]);
        $body = post('body');
        if (!$p || $body === '' || phone_digits($p['phone']) === '') { flash(t('phone') . ' ?', 'err'); redirect(url('messages')); }
        $childId = (int)post('child_id');
        q("INSERT INTO messages (creche_id,parent_id,child_id,kind,body,created_by,status,sent_at) VALUES (?,?,?,?,?,?,'sent',NOW())",
            [cid(), $p['id'], ($childId && get_child($childId)) ? $childId : null, post('kind', 'custom'), $body, user()['id']]);
        redirect(wa_link($p['phone'], $body));
    }
    if ($act === 'send_queued') {
        $m = row("SELECT m.*, p.phone FROM messages m JOIN parents p ON p.id=m.parent_id WHERE m.id=? AND m.creche_id=? AND m.status='pending'", [(int)post('id'), cid()]);
        if (!$m) { redirect(url('messages', ['tab' => 'queue'])); }
        q("UPDATE messages SET status='sent', sent_at=NOW() WHERE id=? AND creche_id=?", [$m['id'], cid()]);
        redirect(wa_link($m['phone'], $m['body']));
    }
    if ($act === 'dismiss') {
        q("DELETE FROM messages WHERE id=? AND creche_id=? AND status='pending'", [(int)post('id'), cid()]);
        redirect(url('messages', ['tab' => 'queue']));
    }
    if ($act === 'notice') {
        $sec = post('section');
        $body = post('body');
        if ($sec !== '' && $body !== '') {
            $n = 0;
            foreach (rows("SELECT DISTINCT p.id pid, c.id cid2, c.first_name, c.last_name FROM children c JOIN child_parent cp ON cp.child_id=c.id JOIN parents p ON p.id=cp.parent_id
                           WHERE c.creche_id=? AND c.status='active' AND c.section=? AND p.phone IS NOT NULL AND p.phone<>'' GROUP BY p.id", [cid(), $sec]) as $r) {
                q("INSERT INTO messages (creche_id,parent_id,child_id,kind,body,created_by,status) VALUES (?,?,?,'notice',?,?,'pending')",
                    [cid(), $r['pid'], $r['cid2'], render_tpl($body, ['child' => $r['first_name'] . ' ' . $r['last_name'], 'creche' => creche()['name']]), user()['id']]);
                $n++;
            }
            flash($n . ' ' . t('queued'));
        }
        redirect(url('messages', ['tab' => 'queue']));
    }
}
ensure_birthday_messages();

$pending = pending_count();
$tab = $_GET['tab'] ?? ($pending > 0 && empty($_GET['parent']) ? 'queue' : 'chat');
if (!in_array($tab, ['queue', 'chat', 'notice'], true)) $tab = 'chat';
$sections = array_filter(array_map('trim', explode(',', (string)setting('sections', ''))));
?>
<h1><?= e(t('messages')) ?></h1>
<div class="tabs">
  <a class="<?= $tab === 'queue' ? 'on' : '' ?>" href="<?= e(url('messages', ['tab' => 'queue'])) ?>"><?= e(t('to_send')) ?> <span class="muted">(<?= $pending ?>)</span></a>
  <a class="<?= $tab === 'chat' ? 'on' : '' ?>" href="<?= e(url('messages', ['tab' => 'chat'])) ?>"><?= e(t('conversations')) ?></a>
  <a class="<?= $tab === 'notice' ? 'on' : '' ?>" href="<?= e(url('messages', ['tab' => 'notice'])) ?>"><?= e(t('k_notice')) ?></a>
</div>

<?php if ($tab === 'queue'):
  $queue = rows("SELECT m.*, p.full_name, p.phone, c.first_name, c.last_name FROM messages m JOIN parents p ON p.id=m.parent_id LEFT JOIN children c ON c.id=m.child_id
                 WHERE m.creche_id=? AND m.status='pending' ORDER BY m.id", [cid()]); ?>
  <p class="muted"><?= e(t('queue_note')) ?></p>
  <?php if ($queue): ?><p><input type="search" placeholder="<?= e(t('search')) ?>" data-live="[data-live-item]" data-none="<?= e(t('live_none')) ?>" autocomplete="off"></p><?php endif; ?>
  <?php foreach ($queue as $m): ?>
  <div class="card" data-live-item>
    <div class="row between wrap"><div><strong><?= e($m['full_name']) ?></strong> <span class="muted ltr"><?= e($m['phone']) ?></span>
      <span class="tag"><?= e(t('k_' . $m['kind'])) ?></span></div>
      <div class="row">
        <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="send_queued"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><button class="btn small primary" formtarget="_blank">💬 <?= e(t('send_now')) ?></button></form>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="dismiss"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><button class="btn small danger"><?= e(t('dismiss')) ?></button></form>
      </div></div>
    <p><?= nl2br(e($m['body'])) ?></p>
  </div>
  <?php endforeach; if (!$queue) echo '<p class="muted">' . e(t('nothing_to_send')) . '</p>'; ?>

<?php elseif ($tab === 'notice'): ?>
  <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="act" value="notice">
    <label><?= e(t('notice_section')) ?><select name="section" required><option value=""><?= e(t('pick_section')) ?></option><?php foreach ($sections as $x): ?><option><?= e($x) ?></option><?php endforeach; ?></select></label>
    <label class="top-gap"><?= e(t('message')) ?><textarea name="body" rows="4" required placeholder="{child} {creche}"></textarea></label>
    <p class="muted"><?= e(t('queue_note')) ?></p>
    <button class="btn primary"><?= e(t('add')) ?></button>
  </form>

<?php else:
  $parentId = (int)($_GET['parent'] ?? 0);
  $childId = (int)($_GET['child'] ?? 0);
  $parents = rows("SELECT p.id, p.full_name, p.phone, MAX(m.created_at) last_msg FROM parents p LEFT JOIN messages m ON m.parent_id=p.id AND m.status='sent'
                   WHERE p.creche_id=? GROUP BY p.id ORDER BY MAX(m.created_at) IS NULL, MAX(m.created_at) DESC, p.full_name", [cid()]);
  $sel = $parentId ? row('SELECT * FROM parents WHERE id=? AND creche_id=?', [$parentId, cid()]) : null;
  $kids = $sel ? rows('SELECT c.* FROM children c JOIN child_parent cp ON cp.child_id=c.id WHERE cp.parent_id=?', [$sel['id']]) : [];
  $kid = null;
  foreach ($kids as $k) if (!$kid || (int)$k['id'] === $childId) $kid = $k;
  $hist = $sel ? rows("SELECT * FROM messages WHERE parent_id=? AND creche_id=? AND status='sent' ORDER BY id DESC LIMIT 30", [$sel['id'], cid()]) : [];
  $kinds = ['arrival', 'departure', 'absence', 'payment', 'welcome', 'birthday', 'paid'];
  $vars = ['child' => $kid ? child_name($kid) : '', 'creche' => creche()['name'], 'time' => date('H:i'), 'period' => date('Y-m'), 'remaining' => ''];
  $tpls = [];
  foreach ($kinds as $k) $tpls[$k] = render_tpl(template($k)['body'], $vars);
  ?>
<div class="split">
  <div class="card list">
    <?php foreach ($parents as $p): ?>
      <a class="item <?= $sel && $sel['id'] == $p['id'] ? 'on' : '' ?>" href="<?= e(url('messages', ['tab' => 'chat', 'parent' => $p['id']])) ?>">
        <strong><?= e($p['full_name']) ?></strong><br><span class="muted ltr"><?= e($p['phone']) ?></span></a>
    <?php endforeach; ?>
  </div>
  <div>
  <?php if ($sel): ?>
    <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="act" value="send"><input type="hidden" name="parent_id" value="<?= (int)$sel['id'] ?>">
      <h3><?= e(t('to')) ?> : <?= e($sel['full_name']) ?></h3>
      <div class="row wrap">
        <?php if ($kids): ?><select name="child_id"><?php foreach ($kids as $k): ?><option value="<?= (int)$k['id'] ?>" <?= $kid && $kid['id'] == $k['id'] ? 'selected' : '' ?>><?= e(child_name($k)) ?></option><?php endforeach; ?></select><?php endif; ?>
        <select name="kind" id="kind"><option value="custom"><?= e(t('k_custom')) ?></option><?php foreach ($kinds as $k): ?><option value="<?= $k ?>" data-body="<?= e($tpls[$k]) ?>"><?= e(t('k_' . $k)) ?></option><?php endforeach; ?></select>
      </div>
      <textarea name="body" id="body" rows="4" required placeholder="<?= e(t('message')) ?>"></textarea>
      <button class="btn primary">💬 <?= e(t('open_whatsapp')) ?></button>
    </form>
    <h3><?= e(t('history')) ?></h3>
    <div class="card"><?php foreach ($hist as $m): ?><div class="line"><span class="muted"><?= e($m['created_at']) ?> · <?= e(t('k_' . $m['kind'])) ?></span><br><?= nl2br(e($m['body'])) ?></div><?php endforeach; if (!$hist) echo '<p class="muted">' . e(t('none')) . '</p>'; ?></div>
  <?php endif; ?>
  </div>
</div>
<?php endif; ?>
