<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
check_csrf();

$page = $_GET['p'] ?? 'dashboard';
$pages = ['dashboard', 'children', 'parents', 'staff', 'attendance', 'payments', 'messages', 'settings', 'creches', 'users', 'login', 'logout', 'card', 'doc'];
if (!in_array($page, $pages, true)) { http_response_code(404); exit('404'); }

if (!in_array($page, ['login', 'logout'], true)) require_login();
if (!in_array($page, ['login', 'logout', 'creches'], true) && !cid()) redirect(url('creches'));

ob_start();
require __DIR__ . '/../views/' . $page . '.php';
$content = ob_get_clean();

if (in_array($page, ['login', 'card', 'doc'], true)) { echo $content; exit; }
require __DIR__ . '/../views/layout.php';
