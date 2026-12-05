<?php
// Routeur de test (serveur PHP intégré) : imite la règle .htaccess de /jawla-admin/ ; le reste est servi comme d'habitude.
if (str_starts_with((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/jawla-admin')) { $_SERVER['HTTPS'] = 'on'; require __DIR__ . '/jawla-admin.php'; return true; }
return false;
