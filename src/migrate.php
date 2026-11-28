<?php
declare(strict_types=1);

/** Applique les migrations de sql/migrations/*.sql pas encore enregistrées dans schema_migrations. */
function run_migrations(PDO $pdo): array
{
    $pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (name VARCHAR(100) PRIMARY KEY, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB');
    $done = $pdo->query('SELECT name FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
    $files = glob(__DIR__ . '/../sql/migrations/*.sql') ?: [];
    sort($files);
    $applied = [];
    foreach ($files as $file) {
        $name = basename($file);
        if (in_array($name, $done, true)) continue;
        $sql = preg_replace('/^\s*--.*$/m', '', (string)file_get_contents($file));
        foreach (preg_split('/;\s*\n/', $sql) as $stmt) {
            $stmt = trim($stmt, " \t\n\r;");
            if ($stmt !== '') $pdo->exec($stmt);
        }
        $pdo->prepare('INSERT INTO schema_migrations (name) VALUES (?)')->execute([$name]);
        $applied[] = $name;
    }
    return $applied;
}
