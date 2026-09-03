<?php

/**
 * DearMenu – Router for PHP Built-in Server
 *
 * Usage: php -S localhost:8000 router.php
 *
 * Simulates Apache mod_rewrite for the PHP dev server.
 */

$uri  = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
$file = __DIR__ . '/public' . $uri;

// Serve static files directly
if ($uri !== '/' && is_file($file)) {
    return false;
}

// Route everything else through the Front Controller
require __DIR__ . '/public/index.php';
