<?php
declare(strict_types=1);
/* Tâche planifiée unique (à appeler toutes les 15 minutes par le cron de l'hébergeur) :
   1) envoie les rapports journaliers / hebdomadaires dont l'heure est passée, 2) fait la sauvegarde quotidienne si la dernière a plus de 20 h.
   Adresse : https://<site>/cron.php?token=<jeton> (le jeton est affiché dans Clients → Sauvegardes). */
require __DIR__ . '/../src/bootstrap.php';
header('Content-Type: text/plain; charset=utf-8');
$tok = backup_token();
if ($tok === '' || !hash_equals($tok, (string)($_GET['token'] ?? ''))) { http_response_code(403); exit("403\n"); }
$lock = @fopen(sys_get_temp_dir() . '/mahd-cron-' . md5(__DIR__) . '.lock', 'c');
if ($lock && !flock($lock, LOCK_EX | LOCK_NB)) { exit("déjà en cours\n"); }
$out = [];
try { foreach (rp_run_due() as $l) $out[] = 'rapport : ' . $l; } catch (Throwable $e) { $out[] = 'rapport ERREUR ' . $e->getMessage(); }
try {
    $last = backup_list(); $auto = array_values(array_filter($last, fn($b) => str_ends_with($b['name'], '-auto.zip')));
    if (!$auto || time() - $auto[0]['time'] > 20 * 3600) { $f = backup_create(db(), 'auto'); $out[] = 'sauvegarde : ' . basename($f) . ' (' . round(filesize($f) / 1024) . ' Ko), purgées : ' . backup_prune(14); }
} catch (Throwable $e) { $out[] = 'sauvegarde ERREUR ' . $e->getMessage(); }
echo ($out ? implode("\n", $out) : 'rien à faire') . "\n";
