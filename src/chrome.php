<?php
declare(strict_types=1);
/** Éléments communs de toutes les pages : balises d'en-tête (PWA) et bas de page JawlaDev (briques `basdepage` + `boutoninstaller`, copiées telles quelles de rayanem-dev/lib). */

function asset_url(string $p): string { return e(($GLOBALS['cfg']['base_url'] ?? '') . '/' . ltrim($p, '/')); }

function chrome_head(): string
{
    $bc = $GLOBALS['brand_creche'] ?? ((function_exists('user') && user()) ? creche() : null);
    return '<link rel="icon" href="' . asset_url('assets/favicon.png') . '"><link rel="manifest" href="' . asset_url('manifest.json') . '">'
        . '<link rel="apple-touch-icon" href="' . asset_url('apple-touch-icon.png') . '"><meta name="theme-color" content="' . cr_pri_of(cr_color($GLOBALS['brand_creche'] ?? null)) . '">'
        . '<link rel="stylesheet" href="' . asset_url('assets/app.css') . '">' . brand_css($bc);  // après la feuille de style : la couleur de marque doit la surcharger
}

/** Scripts de bas de page. $install = true : bouton « Installer » dans l'élément #install. */
function chrome_foot(bool $install = true): string
{
    $L = lang();
    $base = $GLOBALS['cfg']['base_url'] ?? '';
    $labels = [];   // traduction (français -> langue courante) des libellés internes de la brique
    $map = ['version' => 'bdp_version', 'nouveautés' => 'bdp_news', 'Actualiser' => 'bdp_refresh', 'Relire les données depuis le serveur' => 'bdp_refresh_t',
        '✓ Tout est à jour' => 'bdp_ok', '? Version du site illisible (fichier version.json absent ou hors ligne)' => 'bdp_unknown', 'Langue' => 'bdp_lang',
        'Mode clair / sombre' => 'bdp_theme', 'Mode sombre' => 'bdp_dark', '⚠ Le serveur est en retard : à déployer' => 'bdp_late_srv',
        '⚠ Le site est en retard : à publier (patienter 1 à 2 minutes)' => 'bdp_late_site'];
    foreach ($map as $fr => $key) $labels[$fr] = t($key);
    $cfg = [
        'copy' => ['ar' => '© 2026 JawlaDev — جميع الحقوق محفوظة', 'en' => '© 2026 JawlaDev — All rights reserved'][$L] ?? '© 2026 JawlaDev — Tous droits réservés', 'lang' => $L, 'version' => APP_VERSION, 'versionUrl' => $base . '/version.json', 'labels' => $labels,
        'privacy' => [t('privacy'), url('confidentialite')], 'terms' => [t('terms'), url('conditions')],
    ];
    $j = json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
    $h = '<script src="' . asset_url('assets/ui.js') . '"></script><script src="' . asset_url('assets/basdepage.js') . '"></script>';
    if ($install) $h .= '<script src="' . asset_url('assets/boutoninstaller.js') . '"></script>';
    $h .= '<script nonce="' . csp_nonce() . '">(function(){var C=' . $j . ';'
        . 'BasDePage.monter({nom:"Mahd",version:C.version,comparer:{urlSite:C.versionUrl},'
        . 'copyright:C.copy,copyrightLien:{texte:"JawlaDev",href:"https://jawladev.com"},'
        . 'liens:[{label:C.privacy[0],href:C.privacy[1]},{label:C.terms[0],href:C.terms[1]}],'
        . 'actualiser:function(){location.reload();},'
        . 'langues:[["fr","Français"],["ar","العربية"],["en","English"]],langue:C.lang,cle:"mahd",'
        . 't:function(s){return C.labels[s]||s;},'
        . 'surLangue:function(c){if(c!==C.lang){var u=new URL(location.href);u.searchParams.set("lang",c);location.href=u.toString();}}});'
        . 'BasDePage.langue(C.lang);';   // le serveur reste maître de la langue
    if ($install) $h .= 'BoutonInstaller.monter({cible:"#install",langue:C.lang,serviceWorker:"' . e($base) . '/sw.js"});';
    return $h . '})();</script>';
}
