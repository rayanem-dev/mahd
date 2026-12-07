<?php
/* Aide intégrée (bouton « ? ») : guides par page + demande d'assistance envoyée par e-mail au nom de la crèche. */
if (!cid()) redirect(url('clients'));
$topics = help_visible(); $cats = help_cats(); $canAsk = !ms_in_support() && !bk_is_demo(cid());   // pas d'envoi depuis la démo ni depuis une session de support
$from = (string)($_GET['from'] ?? post('from')); $from = $from === 'report' ? 'reports' : $from;
if (is_post() && post('act') === 'assist' && $canAsk) {
    $msg = trim((string)($_POST['message'] ?? '')); $cat = isset($cats[post('cat')]) ? post('cat') : 'other'; $ident = 'c' . cid();
    $wait = lg_wait('assist', $ident);
    if ($wait > 0) flash(lg_wait_msg($wait), 'err');
    elseif (mb_strlen($msg) < 10) flash(rx('Décrivez le problème en quelques mots (10 caractères minimum).', 'صف المشكلة في بضع كلمات (10 أحرف على الأقل).', 'Describe the problem in a few words (10 characters minimum).'), 'err');
    else {
        lg_fail('assist', $ident);   // freinage : quelques demandes d'affilée, puis un délai croissant
        $e = help_send($cat, mb_substr($msg, 0, 2000), isset($topics[$from]) ? $topics[$from][1] : '—');
        if ($e === null) { act_log('help.request', 'help', null, $cats[$cat]); flash(rx('Votre demande a été envoyée. Nous vous répondons par e-mail.', 'تم إرسال طلبكم. سنجيبكم بالبريد الإلكتروني.', 'Your request has been sent. We will reply by e-mail.')); }
        else flash(rx('Envoi impossible pour le moment', 'تعذّر الإرسال حاليا', 'Could not send right now') . ' (' . $e . ')', 'err');
    }
    redirect(url('help', $from !== '' ? ['from' => $from] : []) . '#assist');
}
?>
<h1>❓ <?= e(rx('Aide', 'المساعدة', 'Help')) ?></h1>
<p class="muted"><?= e(rx('Des explications courtes, page par page. Vous ne voyez que les pages auxquelles vous avez accès.', 'شروح قصيرة صفحة بصفحة. لا ترى إلا الصفحات المسموح لك بها.', 'Short explanations, page by page. You only see the pages you have access to.')) ?></p>
<?php foreach ($topics as $k => [$ic, $title, $steps]): ?>
<details class="card help-topic" id="h-<?= e($k) ?>"<?= $k === $from ? ' open' : '' ?>><summary><strong><?= $ic ?> <?= e($title) ?></strong></summary>
  <ul><?php foreach ($steps as $st): ?><li><?= e($st) ?></li><?php endforeach; ?></ul>
  <p><a class="btn small" href="<?= e(url($k)) ?>"><?= e(rx('Ouvrir la page', 'فتح الصفحة', 'Open the page')) ?></a></p>
</details>
<?php endforeach; ?>
<?php if ($canAsk): ?>
<h2 id="assist">✉ <?= e(rx('Demander de l\'assistance', 'طلب المساعدة', 'Ask for assistance')) ?></h2>
<form method="post" class="card" action="<?= e(url('help', $from !== '' ? ['from' => $from] : [])) ?>#assist"><?= csrf_field() ?><input type="hidden" name="act" value="assist"><input type="hidden" name="from" value="<?= e($from) ?>">
  <p class="muted small"><?= e(rx('Votre message part directement de votre crèche vers l\'équipe Mahd, avec votre nom et la page concernée. Nous vous répondons par e-mail.', 'تصل رسالتكم مباشرة من حضانتكم إلى فريق مهد مع اسمكم والصفحة المعنية. نجيبكم بالبريد الإلكتروني.', 'Your message goes straight from your crèche to the Mahd team, with your name and the page concerned. We reply by e-mail.')) ?></p>
  <label><?= e(rx('Type de demande', 'نوع الطلب', 'Type of request')) ?><select name="cat"><?php foreach ($cats as $ck => $cl): ?><option value="<?= e($ck) ?>"><?= e($cl) ?></option><?php endforeach; ?></select></label>
  <label><?= e(rx('Quel est le problème ?', 'ما هي المشكلة؟', 'What is the problem?')) ?><textarea name="message" rows="5" maxlength="2000" required placeholder="<?= e(rx('Que faisiez-vous, que s\'est-il passé, que vouliez-vous obtenir ?', 'ماذا كنتم تفعلون، ماذا حدث، وماذا أردتم؟', 'What were you doing, what happened, what did you want?')) ?>"></textarea></label>
  <p><button class="btn primary">✉ <?= e(rx('Envoyer', 'إرسال', 'Send')) ?></button></p>
</form>
<?php else: ?><p class="muted"><?= e(rx('La demande d\'assistance n\'est pas disponible dans la démonstration ni en accès support.', 'طلب المساعدة غير متاح في النسخة التجريبية ولا في وصول الدعم.', 'Assistance requests are not available in the demo or in support access.')) ?></p>
<?php endif; ?>
