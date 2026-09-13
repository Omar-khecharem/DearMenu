<?php

declare(strict_types=1);

/**
 * DearMenu – Application Configuration
 *
 * Centralizes all environment-dependent constants.
 * In production, override via .env or environment variables.
 */

return [

    // ── App ──────────────────────────────────────────
    'name'        => getenv('APP_NAME') ?: 'DearMenu',
    'version'     => '1.0.0',
    'env'         => getenv('APP_ENV') ?: 'production',  // production | development
    'debug'       => (bool)(getenv('APP_DEBUG') ?: false),
    'base_url'    => getenv('APP_URL') ?: 'https://dearmenu.com',
    'timezone'    => 'Asia/Kolkata',

    // ── Database ─────────────────────────────────────
    'db' => [
        'host'     => getenv('DB_HOST') ?: '127.0.0.1',
        'port'     => getenv('DB_PORT') ?: '3306',
        'name'     => getenv('DB_NAME') ?: 'dearmenu',
        'user'     => getenv('DB_USER') ?: 'root',
        'pass'     => getenv('DB_PASS') ?: '',
        'charset'  => 'utf8mb4',
    ],

    // ── Session ──────────────────────────────────────
    'session' => [
        'lifetime' => 7200,          // 2 hours
        'name'     => 'DEARMENU_SID',
    ],

    // ── Auth ─────────────────────────────────────────
    'google' => [
        'client_id'     => getenv('GOOGLE_CLIENT_ID') ?: '827836148116-43rn46jm63a4iemretck72t72uo4063a.apps.googleusercontent.com',
        'client_secret' => getenv('GOOGLE_CLIENT_SECRET') ?: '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',
        'redirect_uri'  => getenv('GOOGLE_REDIRECT_URI') ?: 'https://dearmenu.com/auth/google/callback',
    ],

    // ── QR Code ──────────────────────────────────────
    'qr' => [
        'size'         => 300,
        'margin'       => 2,
        'error_level'  => 'H',    // L | M | Q | H
    ],

    // ── Paths (config/ is at root, so dirname(__DIR__) = project root) ──
    'paths' => [
        'views'  => dirname(__DIR__) . '/views',
        'logs'   => dirname(__DIR__) . '/logs',
        'public' => dirname(__DIR__) . '/public',
    ],
];
