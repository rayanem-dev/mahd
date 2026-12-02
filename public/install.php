<?php
declare(strict_types=1);
// Installateur : crée config.php, les tables, la première crèche et le compte super admin.
// Supprimez ce fichier après installation.
$root = dirname(__DIR__);
if (is_file($root . '/config.php')) {
    http_response_code(403);
    exit('Déjà installé. Supprimez public/install.php. / تم التثبيت مسبقا.');
}
require $root . '/src/bootstrap.php';
require $root . '/src/migrate.php';
check_csrf();

$err = '';
$old = static fn(string $k, string $d = ''): string => htmlspecialchars((string)($_POST[$k] ?? $d), ENT_QUOTES, 'UTF-8');   // garde les champs après une erreur (jamais les mots de passe)
$connect = static fn(array $c): PDO => new PDO("mysql:host={$c['db_host']};dbname={$c['db_name']};charset=utf8mb4", $c['db_user'], $c['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 15]);
/** Une instruction ; si l'hébergeur a coupé la connexion (2006/2013), on se reconnecte une seule fois et on réessaie (le schéma est en IF NOT EXISTS). */
$execRetry = static function (PDO &$pdo, array $c, string $stmt) use ($connect): void {
    try { $pdo->exec($stmt); }
    catch (PDOException $e) {
        if (!in_array((int)($e->errorInfo[1] ?? 0), [2006, 2013], true)) throw $e;
        $pdo = $connect($c);
        $pdo->exec($stmt);
    }
};
if (is_post()) {
    try {
        $c = [
            'db_host' => post('db_host', 'localhost'), 'db_name' => post('db_name'), 'db_user' => post('db_user'), 'db_pass' => (string)($_POST['db_pass'] ?? ''),
            'base_url' => rtrim(post('base_url'), '/'), 'default_lang' => (in_array(post('default_lang'), ['fr', 'en'], true) ? post('default_lang') : 'ar'), 'timezone' => 'Africa/Algiers',
            'deploy_token' => bin2hex(random_bytes(20)),
            'demo' => true,   // bouton « Essayer la démo » (crèche fictive isolée) ; false pour le désactiver
        ];
        if ($c['db_name'] === '' || $c['db_user'] === '') throw new Exception('Renseignez la base et l’utilisateur MySQL (cPanel → Bases de données MySQL).');
        $pdo = $connect($c);
        if (strlen($_POST['admin_pass'] ?? '') < 8) throw new Exception('Mot de passe admin : 8 caractères minimum.');
        $sql = file_get_contents($root . '/sql/schema.sql');
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) $execRetry($pdo, $c, $stmt);
        run_migrations($pdo);
        $pdo->prepare('INSERT INTO creches (name) VALUES (?)')->execute([post('creche_name', 'Ma crèche')]);
        $pdo->prepare("INSERT INTO users (creche_id,name,email,password_hash,role) VALUES (NULL,?,?,?, 'super')")
            ->execute([post('admin_name', 'Admin'), post('admin_email'), password_hash($_POST['admin_pass'], PASSWORD_DEFAULT)]);
        if (file_put_contents($root . '/config.php', "<?php\nreturn " . var_export($c, true) . ";\n") === false) {
            throw new Exception('Impossible d’écrire config.php (droits du dossier).');
        }
        exit('<p style="font-family:sans-serif">OK ✔ — supprimez <b>public/install.php</b> puis <a href="index.php">ouvrez l’application</a>.</p><p style="font-family:sans-serif">Secret de déploiement (à copier dans GitHub → secret <code>DEPLOY_TOKEN</code>) :<br><code>' . htmlspecialchars($c['deploy_token']) . '</code></p>');
    } catch (Throwable $e) {
        $err = $e->getMessage();
        if ($e instanceof PDOException && in_array((int)($e->errorInfo[1] ?? 0), [2006, 2013], true)) {
            $err .= ' — Le serveur MySQL a coupé la connexion. Essayez l’hôte 127.0.0.1 au lieu de localhost, vérifiez dans cPanel que l’utilisateur est bien ajouté à la base avec tous les privilèges, puis relancez (l’installation est reprenable).';
        }
    }
}
?><!doctype html>
<html lang="fr" dir="ltr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Installation — Mahd</title><link rel="stylesheet" href="assets/app.css"></head>
<body class="auth"><form method="post" class="card auth-card">
<h2>Installation — Mahd</h2>
<?php if ($err): ?><p class="alert err"><?= e($err) ?></p><?php endif; ?>
<?= csrf_field() ?>
<h4>MySQL</h4>
<label>Hôte<input name="db_host" value="<?= $old('db_host', 'localhost') ?>" required></label>
<label>Base<input name="db_name" value="<?= $old('db_name') ?>" required></label>
<label>Utilisateur<input name="db_user" value="<?= $old('db_user') ?>" required></label>
<label>Mot de passe<input type="password" name="db_pass"></label>
<label>Sous-dossier (base_url, optionnel)<input name="base_url" value="<?= $old('base_url') ?>" placeholder="/creche/public"></label>
<h4>Première crèche</h4>
<label>Nom<input name="creche_name" value="<?= $old('creche_name') ?>" required></label>
<h4>Compte super admin</h4>
<label>Nom<input name="admin_name" value="<?= $old('admin_name') ?>" required></label>
<label>E-mail<input type="email" name="admin_email" value="<?= $old('admin_email') ?>" required></label>
<label>Mot de passe (8+)<input type="password" name="admin_pass" minlength="8" required></label>
<label>Langue par défaut<select name="default_lang"><option value="ar">العربية</option><option value="en" <?= ($_POST['default_lang'] ?? '') === 'en' ? 'selected' : '' ?>>English</option><option value="fr" <?= ($_POST['default_lang'] ?? '') === 'fr' ? 'selected' : '' ?>>Français</option></select></label>
<button class="btn primary">Installer</button>
</form></body></html>
