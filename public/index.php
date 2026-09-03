<?php
/**
 * DearMenu – Simple Router for PHP Built-in Server
 *
 * commande:  php -S localhost:8000 index.php
 * (lancer depuis le dossier public/)
 */

$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$query = $_SERVER['QUERY_STRING'] ?? '';

// Si c'est un fichier physique qui existe, le servir directement
$file = __DIR__ . $uri;
if ($uri !== '/' && is_file($file)) {
    return false;
}

// Known routes (dashboard / admin)
$routes = [
    '/'                 => 'login.php',
    '/login'            => 'login.php',
    '/register'         => 'register_step1.php',
    '/register/step2'   => 'register_step2.php',
    '/dashboard'        => 'dashboard.php',
    '/live-preview'     => 'dashboard.php',
    '/settings'         => 'settings.php',
    '/qr-codes'         => 'qr_code.php',
    '/menu-builder'     => 'menu_builder.php',
    '/pos'              => 'pos.php',
    '/orders'           => 'orders.php',
];

if (isset($routes[$uri])) {
    require __DIR__ . '/' . $routes[$uri];
    exit;
}

// Check if it's a slug route (public menu)
// slug = anything that's not a known admin route and not a file
// Also pass through table param
require __DIR__ . '/public_menu.php';
