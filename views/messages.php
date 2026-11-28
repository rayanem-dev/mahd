<?php
/* Envoi via WhatsApp (lien wa.me) : le message est journalisé puis WhatsApp s'ouvre pré-rempli. */
if (is_post() && post('act') === 'send') {
    $p = row('SELECT * FROM parents WHERE id=? AND creche_id=?', [(int)post('parent_id'), cid()]);
    $body = post('body');
    if (!$p || $body === '' || phone_digits($p['phone']) === '') { flash(t('phone') . ' ?', 'err'); redirect(url('messages')); }
    $childId = (int)post('child_id');
    q('INSERT INTO messages (creche_id,parent_id,child_id,kind,body,created_by) VALUES (?,?,?,?,?,?)',
        [cid(), $p['id'], ($childId && get_child($childId)) ? $childId : null, post('kind', 'custom'), $body, user()['id']]);
    redirect(wa_link($p['phone'], $body));
}

$parentId = (int)($_GET['parent'] ?? 0);
$childId = (int)($_GET['child'] ?? 0);
$parents = rows('SELECT p.id, p.full_name, p.phone, MAX(m.created_at) last_msg FROM parents p LEFT JOIN messages m ON m.parent_id=p.id
                 WHERE p.creche_id=? GROUP BY p.id ORDER BY MAX(m.created_at) IS NULL, MAX(m.created_at) DESC, p.full_name', [cid()]);
$sel = $parentId ? row('SELECT * FROM parents WHERE id=? AND creche_id=?', [$parentId, cid()]) : null;
$kids = $sel ? rows('SELECT c.* FROM children c JOIN child_parent cp ON cp.child_id=c.id WHERE cp.parent_id=?', [$sel['id']]) : [];
$kid = null;
foreach ($kids as $k) if (!$kid || (int)$k['id'] === $childId) $kid = $k;
$hist = $sel ? rows('SELECT * FROM messages WHERE parent_id=? AND creche_id=? ORDER BY id DESC LIMIT 30', [$sel['id'], cid()]) : [];
$kinds = ['arrival', 'departure', 'absence', 'payment'];
$vars = ['child' => $kid ? child_name($kid) : '', 'creche' => creche()['name'], 'time' => date('H:i'), 'period' => date('Y-m'), 'remaining' => ''];
$tpls = [];
foreach ($kinds as $k) $tpls[$k] = render_tpl(template($k)['body'], $vars);
?>
<h1><?= e(t('messages')) ?></h1>
<div class="split">
  <div class="card list">
    <?php foreach ($parents as $p): ?>
      <a class="item <?= $sel && $sel['id'] == $p['id'] ? 'on' : '' ?>" href="<?= e(url('messages', ['parent' => $p['id']])) ?>">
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
