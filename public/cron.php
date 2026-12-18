<?php
declare(strict_types=1);
/* Tâche planifiée unique (à appeler toutes les 15 minutes par le cron de l'hébergeur) :
   envoie les rapports journaliers / hebdomadaires dont l'heure est passée. Les sauvegardes sont programmées par la console JawlaDev (minuit, heure d'Alger), plus par ce cron.
   Adresse : https://<site>/cron.php?token=<jeton> (le jeton est affiché dans Clients → Sauvegardes). */
require __DIR__ . '/../src/bootstrap.php';
header('Content-Type: text/plain; charset=utf-8');
$tok = backup_token();
if ($tok === '' || !hash_equals($tok, (string)($_GET['token'] ?? ''))) { http_response_code(403); exit("403\n"); }
$lock = @fopen(sys_get_temp_dir() . '/mahd-cron-' . md5(__DIR__) . '.lock', 'c');
if ($lock && !flock($lock, LOCK_EX | LOCK_NB)) { exit("déjà en cours\n"); }
$out = [];
try { foreach (rp_run_due() as $l) $out[] = 'rapport : ' . $l; } catch (Throwable $e) { $out[] = 'rapport ERREUR ' . $e->getMessage(); }
echo ($out ? implode("\n", $out) : 'rien à faire') . "\n";
