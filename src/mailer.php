<?php
declare(strict_types=1);
/* Envoi d'e-mails : SMTP authentifié si `config.php` contient une entrée 'smtp', sinon repli sur mail() de PHP.
   config.php : 'smtp' => ['host' => 'mail.exemple.com', 'port' => 587, 'secure' => 'tls' (ou 'ssl', 'none'), 'user' => '…', 'pass' => '…', 'from' => 'mahd@jawladev.com', 'from_name' => 'Mahd']
   Le mot de passe SMTP reste dans config.php (jamais en base : les sauvegardes téléchargeables ne le contiennent donc pas). */

function mail_cfg(): ?array
{
    $s = $GLOBALS['cfg']['smtp'] ?? null;
    return is_array($s) && !empty($s['host']) ? $s : null;
}
/** Diagnostic (sans aucune valeur secrète) : pourquoi le SMTP n'est pas pris en compte. Chaîne vide si tout va bien. */
function mail_diag(): string
{
    if (mail_cfg()) return '';
    $f = realpath(__DIR__ . '/../config.php') ?: '(config.php introuvable)';
    $c = is_array($GLOBALS['cfg'] ?? null) ? $GLOBALS['cfg'] : [];
    $mt = is_file($f) ? date('Y-m-d H:i:s', (int)filemtime($f)) : '?';
    if (!array_key_exists('smtp', $c)) return "Fichier lu : $f (modifié le $mt). Clés trouvées : " . implode(', ', array_keys($c)) . ". Aucune clé « smtp » : vérifiez que le bloc est bien dans CE fichier, avant la parenthèse ou le crochet final. Si vous venez de l'enregistrer, attendez 1 à 2 minutes (cache PHP du serveur) puis rechargez.";
    if (!is_array($c['smtp'])) return "Fichier lu : $f. La clé « smtp » existe mais n'est pas un tableau ('smtp' => [ … ]).";
    return "Fichier lu : $f. Le bloc « smtp » existe mais « host » est vide ou absent (clés du bloc : " . implode(', ', array_keys($c['smtp'])) . ').';
}
function mail_from(): array
{
    $s = mail_cfg();
    $addr = (string)($s['from'] ?? '') ?: (function_exists('ms_cfg') ? ms_cfg('contact_email') : '') ?: 'no-reply@' . preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
    return [$addr, (string)($s['from_name'] ?? 'Mahd')];
}
/** Nom d'expéditeur sûr : ASCII simple tel quel, sinon encodé (évite l'injection d'en-têtes et les guillemets cassés). */
function mail_name(string $n): string
{
    $n = trim(preg_replace('/[\r\n<>"]+/', ' ', $n));
    return preg_match('/^[A-Za-z0-9 ._-]+$/', $n) ? $n : mail_header_text($n);
}
/** Options d'envoi d'une crèche : nom affiché = nom de la crèche, « Répondre à » = son e-mail de contact (réglage `contact_email`). L'adresse d'envoi reste celle de Mahd (SPF/DKIM). */
function mail_opts_for(int $cid): array
{
    $name = (string)val('SELECT name FROM creches WHERE id=?', [$cid]);
    $rt = trim((string)val("SELECT v FROM settings WHERE creche_id=? AND k='contact_email'", [$cid]));
    return ['from_name' => $name, 'reply_to' => filter_var($rt, FILTER_VALIDATE_EMAIL) ? $rt : ''];
}
function mail_header_text(string $s): string { return preg_match('/[^\x20-\x7E]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s; }

/** Construit le message MIME : texte + HTML (+ pièces jointes). $attach = [['name' => 'x.xlsx', 'mime' => '…', 'data' => binaire]]. */
function mail_build(string $to, string $subject, string $html, string $text, array $attach = [], array $opt = []): string
{
    [$from, $fromName] = mail_from();
    if (trim((string)($opt['from_name'] ?? '')) !== '') $fromName = (string)$opt['from_name'];
    $replyTo = filter_var((string)($opt['reply_to'] ?? ''), FILTER_VALIDATE_EMAIL) ? "Reply-To: <" . $opt['reply_to'] . ">\r\n" : '';
    $b1 = 'mahd_' . bin2hex(random_bytes(8)); $b2 = 'mahd_' . bin2hex(random_bytes(8));
    $h = "Date: " . date('r') . "\r\nFrom: " . mail_name($fromName) . " <$from>\r\n" . $replyTo . "To: <$to>\r\nSubject: " . mail_header_text($subject) . "\r\nMessage-ID: <" . bin2hex(random_bytes(10)) . '@' . (explode('@', $from)[1] ?? 'mahd') . ">\r\nMIME-Version: 1.0\r\n";
    $alt = "--$b2\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text)) . "--$b2\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html)) . "--$b2--\r\n";
    if (!$attach) return $h . "Content-Type: multipart/alternative; boundary=\"$b2\"\r\n\r\n" . $alt;
    $m = $h . "Content-Type: multipart/mixed; boundary=\"$b1\"\r\n\r\n--$b1\r\nContent-Type: multipart/alternative; boundary=\"$b2\"\r\n\r\n" . $alt;
    foreach ($attach as $a) {
        $n = preg_replace('/[^A-Za-z0-9._-]/', '_', (string)$a['name']);
        $m .= "--$b1\r\nContent-Type: {$a['mime']}; name=\"$n\"\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"$n\"\r\n\r\n" . chunk_split(base64_encode((string)$a['data']));
    }
    return $m . "--$b1--\r\n";
}

/** Dialogue SMTP minimal. Renvoie null si OK, sinon le message d'erreur. */
function smtp_send(array $s, string $from, string $to, string $raw): ?string
{
    $secure = (string)($s['secure'] ?? 'tls'); $port = (int)($s['port'] ?? ($secure === 'ssl' ? 465 : 587));
    $errno = 0; $errstr = '';
    $fp = @stream_socket_client(($secure === 'ssl' ? 'ssl://' : 'tcp://') . $s['host'] . ':' . $port, $errno, $errstr, 15, STREAM_CLIENT_CONNECT);
    if (!$fp) return "connexion impossible ($errstr)";
    stream_set_timeout($fp, 20);
    $read = static function () use ($fp): array {
        $code = 0; $text = '';
        while (($l = fgets($fp, 1024)) !== false) { $text .= $l; $code = (int)substr($l, 0, 3); if (strlen($l) < 4 || $l[3] !== '-') break; }
        return [$code, trim($text)];
    };
    $cmd = static function (string $c, array $ok) use ($fp, $read): ?string { fwrite($fp, $c . "\r\n"); [$code, $txt] = $read(); return in_array($code, $ok, true) ? null : "SMTP $code : " . $txt; };
    try {
        [$code] = $read(); if ($code !== 220) return 'SMTP : accueil refusé';
        $host = $_SERVER['HTTP_HOST'] ?? 'mahd'; $host = preg_replace('/[^A-Za-z0-9.-]/', '', $host) ?: 'mahd';
        if ($e = $cmd("EHLO $host", [250])) return $e;
        if ($secure === 'tls') {
            if ($e = $cmd('STARTTLS', [220])) return $e;
            if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) return 'SMTP : échec du chiffrement TLS';
            if ($e = $cmd("EHLO $host", [250])) return $e;
        }
        if (!empty($s['user'])) {
            if ($e = $cmd('AUTH LOGIN', [334])) return $e;
            if ($e = $cmd(base64_encode((string)$s['user']), [334])) return $e;
            if ($e = $cmd(base64_encode((string)($s['pass'] ?? '')), [235])) return 'SMTP : identifiants refusés';
        }
        if ($e = $cmd("MAIL FROM:<$from>", [250])) return $e;
        if ($e = $cmd("RCPT TO:<$to>", [250, 251])) return $e;
        if ($e = $cmd('DATA', [354])) return $e;
        $body = preg_replace('/^\./m', '..', str_replace(["\r\n", "\r"], "\n", $raw)); $body = str_replace("\n", "\r\n", $body);
        fwrite($fp, $body . "\r\n.\r\n"); [$code, $txt] = $read();
        if ($code !== 250) return "SMTP $code : $txt";
        $cmd('QUIT', [221]);
        return null;
    } finally { @fclose($fp); }
}

/** Envoie un e-mail. Renvoie null si OK, sinon un message d'erreur court. */
function mail_send(string $to, string $subject, string $html, string $text = '', array $attach = [], array $opt = []): ?string
{
    $to = str_replace(["\r", "\n", '<', '>'], '', trim($to));
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return 'adresse invalide';
    $text = $text !== '' ? $text : trim(html_entity_decode(strip_tags(preg_replace('/<br\s*\/?>|<\/(p|div|tr|h\d)>/i', "\n", $html)), ENT_QUOTES, 'UTF-8'));
    $raw = mail_build($to, $subject, $html, $text, $attach, $opt);
    if ($s = mail_cfg()) return smtp_send($s, mail_from()[0], $to, $raw);
    // repli : mail() (peu fiable en mutualisé) — les en-têtes MIME sont ceux du message construit
    $pos = strpos($raw, "\r\n\r\n"); $hdr = substr($raw, 0, $pos); $body = substr($raw, $pos + 4);
    $hdr = preg_replace('/^(To|Subject): .*\r\n/mi', '', $hdr . "\r\n"); 
    return @mail($to, mail_header_text($subject), $body, rtrim($hdr)) ? null : 'mail() a refusé l\'envoi';
}
