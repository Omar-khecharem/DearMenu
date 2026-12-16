<?php
/**
 * DearMenu – Simple Router for PHP Built-in Server
 *
 * commande:  php -S localhost:8000 index.php
 * (lancer depuis le dossier public/)
 */

$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$query = $_SERVER['QUERY_STRING'] ?? '';

// Si c'est un fichier physique qui existe (sauf .php), le servir directement
$file = __DIR__ . str_replace('/', DIRECTORY_SEPARATOR, $uri);
$ext = strtolower(pathinfo($uri, PATHINFO_EXTENSION));
if ($uri !== '/' && $ext !== 'php' && is_file($file)) {
    $mimeTypes = [
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'gif'  => 'image/gif',
        'webp' => 'image/webp',
        'svg'  => 'image/svg+xml',
        'ico'  => 'image/x-icon',
        'css'  => 'text/css',
        'js'   => 'application/javascript',
        'json' => 'application/json',
        'woff' => 'font/woff',
        'woff2'=> 'font/woff2',
        'ttf'  => 'font/ttf',
    ];
    $mime = $mimeTypes[$ext] ?? mime_content_type($file) ?: 'application/octet-stream';
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($file));
    readfile($file);
    exit;
}

// Known routes (dashboard / admin / auth)
$routes = [
    '/'                 => 'login.php',
    '/login'            => 'login.php',
    '/login.php'        => 'login.php',
    '/register'         => 'register_email.php',
    '/register.php'     => 'register_email.php',
    '/register_email'   => 'register_email.php',
    '/register_email.php' => 'register_email.php',
    '/register/details' => 'register_step1.php',
    '/register/step1'   => 'register_step1.php',
    '/register/step2'   => 'register_step2.php',
    '/register_step2.php'=> 'register_step2.php',
    '/register_step1.php'=> 'register_step1.php',
    '/admin'             => 'admin.php',
    '/admin.php'         => 'admin.php',
    '/dashboard'        => 'dashboard.php',
    '/dashboard.php'    => 'dashboard.php',
    '/live-preview'     => 'dashboard.php',
    '/settings'         => 'settings.php',
    '/settings.php'     => 'settings.php',
    '/qr-codes'         => 'qr_code.php',
    '/qr_code.php'      => 'qr_code.php',
    '/menu-builder'     => 'menu_builder.php',
    '/menu_builder.php' => 'menu_builder.php',
    '/menu_builder'     => 'menu_builder.php',
    '/pos'              => 'pos.php',
    '/pos.php'          => 'pos.php',
    '/orders'           => 'orders.php',
    '/orders.php'       => 'orders.php',
    '/auth/google/redirect'       => 'auth/google/redirect.php',
    '/auth/google/callback'       => 'auth/google/callback.php',
    '/api/auth/google/redirect'   => 'auth/google/redirect.php',
    '/api/auth/google/callback'   => 'auth/google/callback.php',
    '/api/menu'                   => 'menu_api.php',
    '/api/menu.php'               => 'menu_api.php',
    '/menu_api.php'               => 'menu_api.php',
];

if (isset($routes[$uri])) {
    require __DIR__ . '/' . $routes[$uri];
    exit;
}

if (str_starts_with($uri, '/api/menu/')) {
    require __DIR__ . '/menu_api.php';
    exit;
}

// Everything else = public menu slug (e.g. /starbucks-india)
// Pass slug from URI to public_menu.php
$_GET['slug'] = trim($uri, '/');
require __DIR__ . '/public_menu.php';
