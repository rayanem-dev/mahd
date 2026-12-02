<?php
declare(strict_types=1);
/* Sauvegarde automatique : à appeler chaque jour par la tâche planifiée (cron) de l'hébergeur.
   Adresse : https://<site>/backup-cron.php?token=<jeton> (le jeton est affiché dans Clients → Sauvegardes). */
require __DIR__ . '/../src/bootstrap.php';
header('Content-Type: text/plain; charset=utf-8');
$tok = backup_token();
if ($tok === '' || !hash_equals($tok, (string)($_GET['token'] ?? ''))) { http_response_code(403); exit("403\n"); }
try {
    $f = backup_create(db(), 'auto');
    $pruned = backup_prune(14);
    echo 'OK ' . basename($f) . ' (' . round(filesize($f) / 1024) . " Ko), purgées : $pruned\n";
} catch (Throwable $e) { http_response_code(500); echo 'ERREUR ' . $e->getMessage() . "\n"; }
