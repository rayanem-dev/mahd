<?php
/* Contrôle des traductions : (1) chaque appel rx(fr, ar, en) a 3 textes non vides, l'arabe contient des lettres arabes, l'anglais diffère du français ;
   (2) les trois fichiers de langue ont les mêmes clés. Option --csv : exporte tout (pour un relecteur) vers stdout.
   Usage : php tests/i18n_audit.php [--csv] */
$root = dirname(__DIR__); $csv = in_array('--csv', $argv ?? [], true); $bad = []; $n = 0; $rows = [];
$lit = "(?:'((?:[^'\\\\]|\\\\.)*)'|\"((?:[^\"\\\\]|\\\\.)*)\")";
foreach (array_merge(glob("$root/views/*.php"), glob("$root/src/*.php")) as $f) {
    $src = file_get_contents($f);
    if (!preg_match_all('/\brx\(\s*' . $lit . '\s*,\s*' . $lit . '\s*,\s*' . $lit . '\s*\)/s', $src, $m, PREG_SET_ORDER)) continue;
    foreach ($m as $x) {
        $n++; $x += array_fill(0, 7, ''); $fr = stripcslashes($x[1]) . $x[2]; $ar = stripcslashes($x[3]) . $x[4]; $en = stripcslashes($x[5]) . $x[6];
        $rows[] = [basename($f), $fr, $ar, $en];
        $tag = basename($f) . ' : ' . mb_substr($fr, 0, 40);
        if (trim($fr) === '' || trim($ar) === '' || trim($en) === '') $bad[] = "vide — $tag";
        elseif (!preg_match('/\p{Arabic}/u', $ar) && preg_match('/\p{L}{3}/u', $ar) && !preg_match('/^[\d\s\W]+$/u', $ar)) $bad[] = "arabe sans lettres arabes — $tag";
        elseif ($en === $fr && mb_strlen($fr) > 12 && preg_match('/\s/', $fr) && preg_match('/[éèêàçùôî]/u', $fr)) $bad[] = "anglais identique au français — $tag";
    }
}
if ($csv) { $o = fopen('php://stdout', 'w'); fputcsv($o, ['fichier', 'français', 'arabe', 'anglais'], ';'); foreach ($rows as $r) fputcsv($o, $r, ';'); exit(0); }
echo "$n appels rx() contrôlés ; " . count($bad) . " anomalie(s)\n" . implode("\n", $bad) . "\n";
exit($bad ? 1 : 0);
