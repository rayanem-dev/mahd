<?php
// DIAGNOSTIC TEMPORAIRE : à supprimer. N'affiche aucun secret (version PHP, chemins, présence de fichiers, erreurs de syntaxe).
header('Content-Type: text/plain; charset=utf-8');
error_reporting(E_ALL); ini_set('display_errors', '1');
$root = dirname(__DIR__);
echo 'PHP ', PHP_VERSION, ' ', php_sapi_name(), "\n";
echo 'open_basedir=', ini_get('open_basedir') ?: '(vide)', "\n";
echo 'script=', __FILE__, "\nroot=", $root, "\n";
foreach (['src/bootstrap.php', 'src/lang.php', 'src/lang_en.php', 'src/chrome.php', 'views/layout.php', 'config.php', 'sql/schema.sql'] as $f) echo str_pad($f, 22), is_file("$root/$f") ? 'present' : 'ABSENT', "\n";
echo 'contenu de root : ', implode(', ', array_diff((array)@scandir($root), ['.', '..'])), "\n";
echo 'contenu de src  : ', implode(', ', array_diff((array)@scandir("$root/src"), ['.', '..'])), "\n";
foreach (['src/bootstrap.php', 'src/lang.php', 'src/lang_en.php', 'src/chrome.php', 'src/legal.php', 'src/demo.php', 'public/install.php', 'public/index.php'] as $f) {
    $p = "$root/$f";
    if (!is_file($p)) { echo "syntaxe $f : fichier absent\n"; continue; }
    try { token_get_all((string)file_get_contents($p), TOKEN_PARSE); echo "syntaxe $f : OK\n"; }
    catch (Throwable $e) { echo "syntaxe $f : ERREUR ", get_class($e), ' ', $e->getMessage(), ' ligne ', $e->getLine(), "\n"; }
}
echo 'extensions : ', implode(',', array_intersect(['pdo_mysql', 'mbstring', 'session', 'json'], get_loaded_extensions())), "\n";
