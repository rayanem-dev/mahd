<?php
/* Freinage des tentatives de connexion : DÉLAI CROISSANT, jamais de blocage de compte.
   - même adresse + même identifiant : à partir du 4e échec en 15 min, attente 2, 4, 8… 300 s ;
   - même adresse, tous identifiants : à partir du 21e échec, attente 2, 4, 8… 300 s (robots) ;
   - même identifiant, toutes adresses : à partir du 11e échec, attente 2, 4, 8… 60 s au plus (le vrai titulaire n'attend jamais plus d'une minute).
   Pendant l'attente, le mot de passe n'est même pas vérifié. Table absente (déploiement avant migration) : pas de freinage, pas d'erreur. */

function lg_hash(string $s): string { return hash('sha256', 'mahd|' . $s); }
function lg_keys(string $scope, string $ident): array { return [$scope, lg_hash($_SERVER['REMOTE_ADDR'] ?? '?'), lg_hash(strtolower(trim($ident)))]; }

/** Secondes à attendre avant de pouvoir réessayer (0 = libre). */
function lg_wait(string $scope, string $ident): int
{
    if (($GLOBALS['cfg']['throttle'] ?? true) === false) return 0;
    [$s, $ip, $id] = lg_keys($scope, $ident);
    $rules = [
        ['scope=? AND ip_hash=? AND ident_hash=?', [$s, $ip, $id], 3, 300],
        ['scope=? AND ip_hash=?', [$s, $ip], 20, 300],
        ['scope=? AND ident_hash=?', [$s, $id], 10, 60],
    ];
    $wait = 0;
    try {
        foreach ($rules as [$w, $p, $free, $cap]) {
            $r = row("SELECT COUNT(*) n, TIMESTAMPDIFF(SECOND, MAX(at), NOW()) ago FROM login_attempts WHERE $w AND at > NOW() - INTERVAL 15 MINUTE", $p);
            $n = (int)($r['n'] ?? 0);
            if ($n > $free) $wait = max($wait, min($cap, 1 << min(10, $n - $free)) - (int)$r['ago']);
        }
    } catch (Throwable $e) { return 0; }
    return max(0, $wait);
}
function lg_fail(string $scope, string $ident): void
{
    if (($GLOBALS['cfg']['throttle'] ?? true) === false) return;
    [$s, $ip, $id] = lg_keys($scope, $ident);
    try {
        q('INSERT INTO login_attempts (scope, ip_hash, ident_hash) VALUES (?,?,?)', [$s, $ip, $id]);
        if (random_int(1, 40) === 1) q('DELETE FROM login_attempts WHERE at < NOW() - INTERVAL 1 DAY');
    } catch (Throwable $e) {}
}
function lg_ok(string $scope, string $ident): void
{
    [$s, $ip, $id] = lg_keys($scope, $ident);
    try { q('DELETE FROM login_attempts WHERE scope=? AND ip_hash=? AND ident_hash=?', [$s, $ip, $id]); } catch (Throwable $e) {}
}
function lg_wait_msg(int $sec): string
{
    $txt = $sec >= 90 ? ceil($sec / 60) . ' ' . rx('min', 'د', 'min') : $sec . ' ' . rx('s', 'ث', 's');
    return rx('Trop de tentatives. Réessayez dans ', 'محاولات كثيرة. أعد المحاولة بعد ', 'Too many attempts. Try again in ') . $txt . '.';
}
