<?php
declare(strict_types=1);
/* Reçu de paiement : compact (format A6 / mobile), partageable par lien public à jeton (WhatsApp, e-mail) et imprimable / enregistrable en PDF.
   Les fonctions prennent un $cid explicite : la page publique n'a pas de session. Paiement partiel = « reste à payer », soldé = « payé en totalité ». */

function rc_token(int $payId, ?int $cid = null): string
{
    $cid ??= cid();
    try {   // tolérant : la colonne n'existe qu'après la migration 006 (déploiement FTP avant migrations)
        $t = (string)val('SELECT receipt_token FROM payments WHERE id=? AND creche_id=?', [$payId, $cid]);
        if ($t !== '') return $t;
        $t = bin2hex(random_bytes(12));
        q('UPDATE payments SET receipt_token=? WHERE id=? AND creche_id=? AND receipt_token IS NULL', [$t, $payId, $cid]);
        return (string)val('SELECT receipt_token FROM payments WHERE id=? AND creche_id=?', [$payId, $cid]);
    } catch (Throwable $e) { return ''; }
}
/** Adresse publique de l'application : config.php 'public_url', sinon déduite de la requête. */
function app_base_url(): string
{
    $base = rtrim((string)($GLOBALS['cfg']['public_url'] ?? ''), '/');
    if ($base !== '') return $base;
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $host = preg_replace('/[^A-Za-z0-9.:-]/', '', (string)($_SERVER['HTTP_HOST'] ?? ''));
    $dir = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
    return ($https ? 'https://' : 'http://') . $host . $dir;
}
function rc_url(string $token, string $lang = ''): string
{
    return app_base_url() . '/index.php?p=receipt&t=' . $token . ($lang !== '' ? '&lang=' . $lang : '');
}

/** Données du reçu (reste calculé À LA DATE de ce versement : le reçu ne change pas si d'autres paiements suivent). */
function rc_data(int $cid, int $payId): ?array
{
    $p = row('SELECT p.*, c.first_name, c.last_name, c.reg_no, c.monthly_fee, c.registration_fee, c.transport_fee FROM payments p JOIN children c ON c.id=p.child_id AND c.creche_id=p.creche_id WHERE p.id=? AND p.creche_id=?', [$payId, $cid]);
    if (!$p) return null;
    $kind = in_array($p['kind'], ['monthly', 'registration', 'transport'], true) ? $p['kind'] : 'monthly';
    $due = (float)$p[['monthly' => 'monthly_fee', 'registration' => 'registration_fee', 'transport' => 'transport_fee'][$kind]];
    $prev = rows('SELECT id, paid_at, amount, method FROM payments WHERE creche_id=? AND child_id=? AND kind=? AND period=? AND id<=? ORDER BY id', [$cid, $p['child_id'], $p['kind'], $p['period'], $payId]);
    $paid = array_sum(array_map(fn($x) => (float)$x['amount'], $prev));
    $par = row('SELECT pa.* FROM parents pa JOIN child_parent cp ON cp.parent_id=pa.id WHERE cp.child_id=? AND pa.creche_id=? ORDER BY cp.can_pickup DESC, pa.id LIMIT 1', [$p['child_id'], $cid]);
    $cr = row('SELECT * FROM creches WHERE id=?', [$cid]) ?: ['name' => '', 'phone' => '', 'address' => ''];
    return ['id' => $payId, 'cid' => $cid, 'pay' => $p, 'kind' => $kind, 'due' => $due, 'paid' => $paid, 'rest' => max(0.0, $due - $paid), 'over' => max(0.0, $paid - $due),
            'full' => $due > 0 && $paid >= $due, 'prev' => $prev, 'parent' => $par, 'creche' => $cr, 'cur' => (string)rp_set($cid, 'currency_label', 'DA')];
}

/** Texte WhatsApp / e-mail : modèle « paiement reçu » de la crèche + situation (reste ou soldé) + lien du reçu. */
function rc_message(array $d, string $link): string
{
    $cid = $d['cid']; $tpl = ((string)rp_set($cid, 'tpl_paid_body', '') ?: t('tpl_paid'));
    $cn = trim($d['pay']['first_name'] . ' ' . $d['pay']['last_name']);
    $body = render_tpl($tpl, ['child' => $cn, 'creche' => $d['creche']['name'], 'period' => $d['pay']['period'], 'remaining' => rp_money($d['rest'], $d['cur']), 'receipt' => $link]);
    $line = $d['full'] ? t('rc_msg_full') : t('rc_msg_rest') . ' : ' . rp_money($d['rest'], $d['cur']);
    return $body . "\n" . t('rc_this_pay') . ' : ' . rp_money($d['pay']['amount'], $d['cur']) . "\n" . $line . ($link !== '' && !str_contains($tpl, '{receipt}') ? "\n🧾 " . t('rc_msg_label') . ' : ' . $link : '');
}

/** Carte du reçu : styles en ligne uniquement (écran, impression, e-mail). */
function rc_card(array $d): string
{
    $p = $d['pay']; $cur = $d['cur']; $L = fn($x) => "\u{2066}" . $x . "\u{2069}"; $M = fn($n) => $L(rp_money($n, $cur)); $rtl = dir_attr() === 'rtl'; $al = $rtl ? 'right' : 'left'; $ar = $rtl ? 'left' : 'right';
    $kinds = ['monthly' => t('kind_monthly'), 'registration' => t('kind_registration'), 'transport' => t('kind_transport')];
    $ink = '#1d2b3a'; $pri = cr_pri($d['creche']); $mut = '#667789'; $line = '#d7dfe9';
    $pill = $d['full'] ? '<span style="display:inline-block;background:#e3f5ee;color:#14866d;border:1px solid #14866d;border-radius:99px;padding:4px 14px;font-weight:700">' . e(t('rc_full')) . '</span>'
        : '<span style="display:inline-block;background:#fff4de;color:#b87500;border:1px solid #b87500;border-radius:99px;padding:4px 14px;font-weight:700">' . e(t('rc_partial')) . '</span>';
    $pct = $d['due'] > 0 ? (int)min(100, round($d['paid'] / $d['due'] * 100)) : 0; $col = $d['full'] ? '#14866d' : '#e0a030';
    $row = fn($l, $v, $st = '') => '<tr><td style="padding:3px 0;color:' . $mut . ';text-align:' . $al . '">' . e($l) . '</td><td style="padding:3px 0;font-weight:600;text-align:' . $ar . ';white-space:nowrap;' . $st . '">' . $v . '</td></tr>';
    $h = '<div dir="' . dir_attr() . '" style="font-family:\'Segoe UI\',Tahoma,Arial,sans-serif;color:' . $ink . ';background:#fff;border:1px solid ' . $line . ';border-radius:12px;overflow:hidden;max-width:400px;margin:0 auto;font-size:13px;line-height:1.45">';
    $lg = cr_logo_url($d['creche'], true);
    $h .= '<div style="background:' . $pri . ';color:#fff;padding:12px 16px">' . ($lg ? '<img src="' . e($lg) . '" alt="" style="max-height:34px;max-width:120px;background:#fff;border-radius:6px;padding:2px;float:' . ($rtl ? 'left' : 'right') . '">' : '') . '<div style="font-size:16px;font-weight:700">' . e($d['creche']['name']) . '</div>'
        . '<div style="font-size:11.5px;opacity:.9">' . e(trim($L($d['creche']['phone'] ?? '') . ' ' . ($d['creche']['address'] ?? ''))) . '</div></div>';
    $h .= '<div style="padding:12px 16px"><div style="display:flex;justify-content:space-between;align-items:baseline"><b style="font-size:15px">🧾 ' . e(t('receipt')) . '</b><span style="color:' . $mut . '">' . e(t('rc_no')) . ' ' . $L((int)$d['id']) . ' · ' . $L(e($p['paid_at'])) . '</span></div>';
    $h .= '<table style="width:100%;border-collapse:collapse;margin:8px 0">'
        . $row(t('children'), e(trim($p['first_name'] . ' ' . $p['last_name'])) . ' (' . $L(str_pad((string)$p['reg_no'], 3, '0', STR_PAD_LEFT)) . ')')
        . ($d['parent'] ? $row(t('rc_parent'), e($d['parent']['full_name'])) : '')
        . $row(t('rc_for'), e($kinds[$d['kind']]) . ' · ' . $L(e($p['period'])))
        . $row(t('method'), e(t($p['method']))) . '</table>';
    $h .= '<div style="text-align:center;background:#eef3f9;border-radius:10px;padding:10px;margin:6px 0"><div style="color:' . $mut . ';font-size:12px">' . e(t('rc_this_pay')) . '</div><div style="font-size:26px;font-weight:800;color:' . $pri . '">' . e($M($p['amount'])) . '</div></div>';
    if ($d['due'] > 0) {
        $h .= '<table style="width:100%;border-collapse:collapse;margin:8px 0;border-top:1px solid ' . $line . '">' . $row(t('rc_due'), e($M($d['due']))) . $row(t('rc_paid_total'), e($M($d['paid'])))
            . ($d['full'] ? ($d['over'] > 0 ? $row(t('rc_surplus'), e($M($d['over']))) : '') : $row(t('rc_rest'), e($M($d['rest'])), 'color:#d64545;font-size:15px')) . '</table>';
        $h .= '<table style="width:100%;border-collapse:collapse;margin:2px 0 8px"><tr><td style="background:#e3e9f0;border-radius:99px;height:9px;padding:0"><table style="width:' . $pct . '%;border-collapse:collapse"><tr><td style="background:' . $col . ';border-radius:99px;height:9px;padding:0"></td></tr></table></td></tr></table>';
        $h .= '<div style="text-align:center;margin:6px 0">' . $pill . '</div>';
    }
    if (count($d['prev']) > 1) {
        $h .= '<div style="font-size:11.5px;color:' . $mut . ';margin-top:8px">' . e(t('rc_prev')) . '</div><table style="width:100%;border-collapse:collapse;font-size:12px">';
        foreach ($d['prev'] as $x) $h .= '<tr><td style="padding:2px 0;text-align:' . $al . '">' . $L(e($x['paid_at'])) . ($x['id'] == $d['id'] ? ' ◀' : '') . '</td><td style="padding:2px 0;text-align:' . $ar . ';white-space:nowrap">' . e($M($x['amount'])) . '</td></tr>';
        $h .= '</table>';
    }
    $h .= '<div style="display:flex;justify-content:space-between;margin-top:16px;color:' . $mut . ';font-size:11.5px"><span>' . e(t('rc_thanks')) . '</span><span style="border-top:1px solid ' . $mut . ';padding-top:2px;min-width:110px;text-align:center">' . e(t('rc_sign')) . '</span></div></div></div>';
    return $h . '<div style="text-align:center;color:#8896a5;font-size:10px;margin-top:10px">' . e(cr_powered()) . '</div>';
}

/** Page autonome (public ou équipe) : carte + barre d'actions masquée à l'impression. $actions = HTML déjà échappé. */
function rc_page(array $d, string $actions = ''): void
{
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: private, no-store'); header('X-Robots-Tag: noindex');
    echo '<!doctype html><html lang="' . e(lang()) . '" dir="' . dir_attr() . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>' . e(t('receipt') . ' ' . $d['id']) . '</title><style>
body{margin:0;background:#e9eef4;padding:14px;font-family:"Segoe UI",Tahoma,Arial,sans-serif}.bar{max-width:400px;margin:0 auto 12px;display:flex;flex-wrap:wrap;gap:8px;justify-content:center}
.bar a,.bar button{border:0;background:' . cr_pri($d['creche']) . ';color:#fff;border-radius:99px;padding:9px 16px;font:600 13px inherit;cursor:pointer;text-decoration:none;font-family:inherit}.bar .g{background:#fff;color:#3f6fa3;border:1px solid #3f6fa3}.bar .w{background:#1a9d56}
.ok{max-width:400px;margin:0 auto 10px;background:#e3f5ee;color:#14866d;border-radius:10px;padding:8px 12px;text-align:center;font-weight:600}
@page{size:A6;margin:6mm}@media print{body{background:#fff;padding:0}.bar,.ok{display:none}}</style></head><body>' . $actions . rc_card($d) . '<script src="' . e(asset_url('assets/ui.js')) . '"></script></body></html>';
}

/** Fin de message (situation + lien) ajoutée au message « paiement reçu » mis en file. */
function rc_status_line(array $d, string $link): string
{
    $tpl = ((string)rp_set($d['cid'], 'tpl_paid_body', '') ?: t('tpl_paid'));
    $line = "\n" . t('rc_this_pay') . ' : ' . rp_money($d['pay']['amount'], $d['cur']) . "\n" . ($d['full'] ? t('rc_msg_full') : t('rc_msg_rest') . ' : ' . rp_money($d['rest'], $d['cur']));
    return $line . ($link !== '' && !str_contains($tpl, '{receipt}') ? "\n🧾 " . t('rc_msg_label') . ' : ' . $link : '');
}

/** Envoie le reçu par e-mail au parent (HTML mis en page + lien). Retourne null si envoyé, sinon le message d'erreur. */
function rc_email(array $d, string $link): ?string
{
    $to = (string)($d['parent']['email'] ?? '');
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return 'e-mail invalide';
    $html = '<div style="background:#e9eef4;padding:16px">' . rc_card($d) . '<p style="text-align:center;font:12px Arial;color:#667789"><a href="' . e($link) . '">' . e(t('rc_msg_label')) . '</a></p></div>';
    $text = rc_message($d, $link);
    return mail_send($to, t('rc_subject') . ' ' . $d['id'] . ' — ' . $d['creche']['name'], $html, $text, [], mail_opts_for((int)$d['cid']));
}
