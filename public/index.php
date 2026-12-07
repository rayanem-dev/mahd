<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
ms_support_tick();   // coupe un accès support expiré avant toute lecture de la session
check_csrf();

$page = $_GET['p'] ?? 'dashboard';
$pages = ['dashboard', 'children', 'parents', 'staff', 'attendance', 'payments', 'messages', 'settings', 'creches', 'users', 'login', 'logout', 'card', 'doc', 'receipt', 'portal', 'portal_setup', 'account', 'confidentialite', 'conditions', 'clients', 'evaluation', 'support', 'forgot', 'reset', 'activity', 'report', 'reports', 'photos', 'photo', 'logo', 'expenses', 'expense_file', 'help'];
if (!in_array($page, $pages, true)) { http_response_code(404); exit('404'); }


$public = ['logo', 'photo', 'receipt', 'portal', 'portal_setup', 'login', 'logout', 'confidentialite', 'conditions', 'evaluation', 'forgot', 'reset'];
if (!in_array($page, $public, true)) require_login();
if (!in_array($page, PAGES_SUPER, true) && !can_page($page)) { http_response_code(403); exit(t('forbidden')); }   // même règle que le menu
if (!in_array($page, array_merge($public, ['creches']), true) && !cid()) redirect(url('creches'));

/* Verrou de licence (clients non super, hors accès support) : suspendu = page de licence ; grâce = lecture seule (aucune écriture). */
if (!in_array($page, $public, true) && ($gate = ms_gate_state())) {
    if ($gate['state'] === 'suspendu' && $page !== 'logout') { require __DIR__ . '/../views/licence.php'; exit; }
    if ($gate['state'] === 'grace' && is_post() && $page !== 'logout') { flash(t('ms_readonly_blocked'), 'err'); redirect(url($page)); }
}

act_watch($page);   // journal d'activité (avant/après)
ob_start();
require __DIR__ . '/../views/' . $page . '.php';
$content = ob_get_clean();

if (in_array($page, ['logo', 'photo', 'expense_file', 'receipt', 'portal', 'portal_setup', 'login', 'card', 'doc', 'confidentialite', 'conditions', 'evaluation', 'support', 'forgot', 'reset'], true)) { echo $content; exit; }
require __DIR__ . '/../views/layout.php';
