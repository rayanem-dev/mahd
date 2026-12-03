<?php
declare(strict_types=1);
/* Mot de passe oublié. Principes : réponse identique que le compte existe ou non (pas d'énumération), jeton aléatoire à usage unique
   (seule son empreinte est stockée), validité 2 h, limite de demandes par adresse IP et par compte (JAMAIS de blocage de la connexion elle-même). */

const PW_RESET_HOURS = 2;

function pw_absolute(string $relative): string
{
    $https = !empty($_SERVER['HTTPS']) || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    return ($https ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $relative;
}
/** Crée un jeton pour l'utilisateur (les anciens jetons non utilisés deviennent inutilisables) et renvoie le jeton en clair. */
function pw_token_create(int $userId): string
{
    q('UPDATE password_resets SET used_at=NOW() WHERE user_id=? AND used_at IS NULL', [$userId]);
    $raw = bin2hex(random_bytes(24));
    q('INSERT INTO password_resets (user_id,token_hash,expires_at,ip_hash) VALUES (?,?,DATE_ADD(NOW(), INTERVAL ' . PW_RESET_HOURS . ' HOUR),?)', [$userId, hash('sha256', $raw), ms_ip_hash()]);
    return $raw;
}
function pw_link(string $raw): string { return pw_absolute(url('reset', ['t' => $raw])); }
/** Utilisateur correspondant à un jeton valide (non expiré, non utilisé, compte actif, jamais le compte démo). */
function pw_user_for_token(string $raw): ?array
{
    if (!preg_match('/^[a-f0-9]{48}$/', $raw)) return null;
    return row("SELECT u.* FROM password_resets r JOIN users u ON u.id=r.user_id WHERE r.token_hash=? AND r.used_at IS NULL AND r.expires_at > NOW() AND u.active=1 AND u.email<>'demo'", [hash('sha256', $raw)]);
}
/** Demande depuis la page publique. Ne renvoie rien : l'appelant affiche toujours le même message. */
function pw_request(string $email): void
{
    $email = trim($email);
    if ($email === '' || $email === 'demo' || mb_strlen($email) > 150) return;
    try {
        if ((int)val('SELECT COUNT(*) FROM password_resets WHERE ip_hash=? AND created_at > (NOW() - INTERVAL 1 HOUR)', [ms_ip_hash()]) >= 6) return;
        $u = row("SELECT * FROM users WHERE email=? AND active=1", [$email]);
        if (!$u) return;
        if ((int)val('SELECT COUNT(*) FROM password_resets WHERE user_id=? AND created_at > (NOW() - INTERVAL 1 HOUR)', [$u['id']]) >= 3) return;
        $link = pw_link(pw_token_create((int)$u['id']));
        ms_audit('pw_reset_request', $u['email'], $u['creche_id'] ? (int)$u['creche_id'] : null, (int)$u['id']);
        pw_mail($u, $link);
    } catch (Throwable $e) { /* table absente avant migration, etc. : même réponse neutre */ }
}
function pw_mail(array $u, string $link): bool
{
    $from = ms_cfg('contact_email') ?: 'no-reply@' . preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
    $body = str_replace(['{name}', '{url}', '{h}'], [$u['name'], $link, (string)PW_RESET_HOURS], t('pw_mail_body'));
    $headers = "From: Mahd <$from>\r\nContent-Type: text/plain; charset=UTF-8\r\nMIME-Version: 1.0";
    $to = str_replace(["\r", "\n"], '', (string)$u['email']);
    return filter_var($to, FILTER_VALIDATE_EMAIL) ? @mail($to, '=?UTF-8?B?' . base64_encode(t('pw_mail_subject')) . '?=', $body, $headers) : false;
}
/** Applique le nouveau mot de passe ; renvoie null si OK, sinon le code d'erreur. */
function pw_reset(string $raw, string $pw, string $pw2): ?string
{
    $u = pw_user_for_token($raw);
    if (!$u) return 'token';
    if (strlen($pw) < 8) return 'short';
    if ($pw !== $pw2) return 'match';
    q('UPDATE users SET password_hash=? WHERE id=?', [password_hash($pw, PASSWORD_DEFAULT), $u['id']]);
    q('UPDATE password_resets SET used_at=NOW() WHERE user_id=? AND used_at IS NULL', [$u['id']]);
    ms_audit('pw_reset_done', $u['email'], $u['creche_id'] ? (int)$u['creche_id'] : null, (int)$u['id']);
    return null;
}
