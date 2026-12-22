<?php
declare(strict_types=1);
/** Éléments communs de toutes les pages : balises d'en-tête (PWA) et bas de page JawlaDev (briques `basdepage` + `boutoninstaller`, copiées telles quelles de rayanem-dev/lib). */

function asset_url(string $p): string { return e(($GLOBALS['cfg']['base_url'] ?? '') . '/' . ltrim($p, '/')); }

function chrome_head(): string
{
    $bc = $GLOBALS['brand_creche'] ?? ((function_exists('user') && user()) ? creche() : null);
    return '<link rel="icon" href="' . asset_url('assets/favicon.png') . '"><link rel="manifest" href="' . asset_url('manifest.json') . '">'
        . '<link rel="apple-touch-icon" href="' . asset_url('apple-touch-icon.png') . '"><meta name="theme-color" content="' . cr_pri_of(cr_color($GLOBALS['brand_creche'] ?? null)) . '">'
        . '<link rel="stylesheet" href="' . asset_url('assets/app.css') . '"><link rel="stylesheet" href="' . asset_url('assets/themedynamique.css') . '">' . brand_css($bc);  // après la feuille de style : la couleur de marque doit la surcharger
}

/** Bulle WhatsApp (aide de l'éditeur) : seulement si un numéro est réglé (Clients → réglages de l'éditeur). */
function wa_bubble(): string
{
    $n = phone_digits(ms_cfg('contact_whatsapp'));
    if ($n === '') return '';
    $c = function_exists('cid') && cid() ? (string)(creche()['name'] ?? '') : '';
    $msg = $c !== ''
        ? rx("Bonjour, je suis la crèche « $c » et j'ai une question sur Mahd.", "مرحبا، أنا حضانة «$c» ولدي سؤال حول مهد.", "Hello, this is the nursery “$c” and I have a question about Mahd.")
        : rx("Bonjour, j'ai une question sur Mahd.", 'مرحبا، لدي سؤال حول مهد.', 'Hello, I have a question about Mahd.');
    $lab = rx('Écrire sur WhatsApp', 'راسلنا على واتساب', 'Chat on WhatsApp');
    return '<a class="wa-bubble" target="_blank" rel="noopener" href="' . e(wa_link($n, $msg)) . '" title="' . e($lab) . '" aria-label="' . e($lab) . '">'
        . '<svg viewBox="0 0 32 32" width="28" height="28" aria-hidden="true"><path fill="#fff" d="M16 3C9 3 3.4 8.5 3.4 15.4c0 2.4.7 4.7 1.9 6.600L3.200 29l7.200-1.900c1.900 1 4 1.600 6.100 1.600 7 0 12.600-5.500 12.600-12.400S23 3 16 3zm0 22.700c-1.900 0-3.800-.5-5.400-1.500l-.4-.2-4.300 1.100 1.200-4.100-.3-.4a10 10 0 0 1-1.600-5.300C5.200 9.800 10 5.300 16 5.300s10.800 4.500 10.800 10.100S22 25.700 16 25.700zm5.900-7.500c-.3-.2-1.900-.9-2.200-1s-.5-.2-.7.200-.8 1-1 1.200-.4.200-.7.100a8.600 8.600 0 0 1-4.300-3.700c-.3-.6.300-.5.900-1.700.1-.2 0-.4 0-.5l-1-2.300c-.2-.6-.5-.5-.7-.5h-.6c-.2 0-.5.100-.8.400s-1 1-1 2.400 1 2.800 1.200 3c.1.200 2.100 3.200 5.100 4.500 1.900.8 2.600.9 3.500.7.600-.1 1.900-.8 2.100-1.500s.3-1.400.2-1.500-.3-.2-.6-.3z"/></svg></a>';
}

/** Scripts de bas de page. $install = true : bouton « Installer » dans l'élément #install. */
function chrome_foot(bool $install = true, string $themeMode = 'accueil'): string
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
    $h = wa_bubble() . '<script src="' . asset_url('assets/ui.js') . '"></script><script src="' . asset_url('assets/basdepage.js') . '"></script><script src="' . asset_url('assets/themedynamique.js') . '"></script><script src="' . asset_url('assets/naim.js') . '"></script>';
    if ($install) $h .= '<script src="' . asset_url('assets/boutoninstaller.js') . '"></script>';
    $h .= '<script nonce="' . csp_nonce() . '">(function(){var C=' . $j . ';'
        . 'BasDePage.monter({nom:"Mahd",version:C.version,comparer:{urlSite:C.versionUrl},'
        . 'copyright:C.copy,copyrightLien:{texte:"JawlaDev",href:"https://jawladev.com"},'
        . 'liens:[{label:C.privacy[0],href:C.privacy[1]},{label:C.terms[0],href:C.terms[1]}],'
        . 'actualiser:function(){location.reload();},'
        . 'langues:[["fr","Français"],["ar","العربية"],["en","English"]],langue:C.lang,cle:"mahd",'
        . 't:function(s){return C.labels[s]||s;},'
        . 'surLangue:function(c){if(c!==C.lang){var u=new URL(location.href);u.searchParams.set("lang",c);location.href=u.toString();}}});'
        . 'BasDePage.langue(C.lang);'
        . 'Naim.monter({app:"mahd"});';   // le serveur reste maître de la langue ; Naïm (brique lib naim) : aide à l'utilisation, suit la langue et le thème de basdepage
    if ($install) $h .= 'BoutonInstaller.monter({cible:"#install",icone:"' . e($base) . '/icon-192.png",langue:C.lang,serviceWorker:"' . e($base) . '/sw.js"});';
    $h .= 'ThemeDynamique.monter({langue:C.lang,mode:"' . ($themeMode === 'travail' ? 'travail' : 'accueil') . '"' . ($themeMode === 'travail' ? ',entete:".top"' : '') . ',theme:{a:"var(--pri)",b:"var(--acc)"}});';   // thème saisonnier (brique lib themedynamique) : interrupteur facultatif themedynamique.json à la racine
    return $h . '})();</script>';
}
