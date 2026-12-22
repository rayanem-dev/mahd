<?php
/* Base de connaissances pour Naïm (assistant JawlaDev) : GÉNÉRÉE à partir de l'aide intégrée (src/help.php), jamais écrite à la main.
   php tests/naim_kb.php          -> affiche le JSON
   php tests/naim_kb.php --write  -> écrit public/naim-kb.json
   php tests/naim_kb.php --check  -> échoue si public/naim-kb.json n'est pas à jour (utilisé par tests/smoke.php) */
require __DIR__ . '/../src/lang.php'; require __DIR__ . '/../src/rcenter.php'; require __DIR__ . '/../src/help.php';
const NAIM_RESPONSABLE = ['users', 'settings', 'activity', 'expenses', 'reports', 'payments', 'staff'];

function naim_kb_build(string $version): string
{
    $passages = [];
    foreach (['fr', 'en', 'ar'] as $lg) {
        $GLOBALS['lang'] = $lg;
        foreach (help_topics() as $k => [$ic, $title, $steps]) {
            foreach ($steps as $n => $txt) {
                $txt = $title . ' : ' . $txt;   // chaque passage se comprend seul
                $passages[] = ['id' => $k . '-' . ($n + 1), 'langue' => $lg, 'titre' => $title, 'texte' => $txt,
                    'url' => '/index.php?p=help&from=' . $k . '#h-' . $k, 'audience' => in_array($k, NAIM_RESPONSABLE, true) ? 'responsable' : 'utilisateur'];
            }
        }
    }
    return json_encode(['schema' => 1, 'appli' => 'mahd', 'version' => $version, 'passages' => $passages], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n";
}

/** Contrôles du contrat : retourne la liste des problèmes. */
function naim_kb_check(string $json): array
{
    $err = []; $d = json_decode($json, true); if (!is_array($d)) return ['JSON invalide'];
    if (count($d['passages']) > 600 || strlen($json) > 400 * 1024) $err[] = 'trop gros';
    foreach ($d['passages'] as $p) {
        $l = mb_strlen($p['texte']); $t = mb_strlen($p['titre']);
        if ($l < 40 || $l > 1200 || $t < 3 || $t > 120) $err[] = 'longueur : ' . $p['id'] . ' ' . $p['langue'];
        if (preg_match('/@(?!jawladev\.com)|github|https?:\/\/(?!mahd\.jawladev\.com)|\d{2}[ .]?\d{2}[ .]?\d{2}[ .]?\d{2}[ .]?\d{2}|token|jeton|api[_ ]?key|ms_|jawla-admin|éditeur|editor|console|prix|price/iu', $p['titre'] . ' ' . $p['texte'], $m)) $err[] = 'interdit « ' . $m[0] . ' » : ' . $p['id'] . ' ' . $p['langue'];
    }
    return $err;
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['argv'][0] ?? '') === __FILE__) {
    preg_match("/const APP_VERSION = '([^']+)'/", (string)file_get_contents(__DIR__ . '/../src/bootstrap.php'), $m);
    $json = naim_kb_build($m[1]); $file = __DIR__ . '/../public/naim-kb.json'; $mode = $argv[1] ?? '';
    $err = naim_kb_check($json);
    if ($err) { fwrite(STDERR, implode("\n", $err) . "\n"); exit(1); }
    if ($mode === '--write') { file_put_contents($file, $json); echo "écrit : " . count(json_decode($json, true)['passages']) . " passages\n"; }
    elseif ($mode === '--check') { if (@file_get_contents($file) !== $json) { fwrite(STDERR, "public/naim-kb.json n'est pas à jour : php tests/naim_kb.php --write\n"); exit(1); } echo "naim-kb.json à jour\n"; }
    else echo $json;
}
