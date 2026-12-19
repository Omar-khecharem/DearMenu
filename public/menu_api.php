<?php

declare(strict_types=1);

/**
 * DearMenu - Public menu API (full menu auto-loading)
 *
 * GET /api/menu?slug={slug}
 * GET /api/menu/{slug}
 *
 * Returns every category and every available menu item in saved sort order.
 * Unavailable items are never returned, so they cannot be ordered.
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/menu.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$slug = trim((string)($_GET['slug'] ?? ''), '/');
if ($slug === '') {
    $path = (string)(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '');
    if (preg_match('#^/api/menu/([a-zA-Z0-9\-_]+)/?$#', $path, $m)) {
        $slug = $m[1];
    }
}

if ($slug === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Missing menu slug']);
    exit;
}

try {
    $db = Database::getInstance();
    dm_ensure_schema($db);
    $restaurant = $db->fetchOne(
        'SELECT id, name, slug, auto_load FROM restaurants WHERE slug = :slug LIMIT 1',
        ['slug' => $slug]
    );

    if (!$restaurant) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'Restaurant not found']);
        exit;
    }

    $menu = dm_public_menu_data($db, (int)$restaurant['id']);
    $autoLoad = ((int)($restaurant['auto_load'] ?? 1) === 1);

    echo json_encode([
        'ok'                 => true,
        'restaurant'         => [
            'id'        => (int)$restaurant['id'],
            'name'      => (string)$restaurant['name'],
            'slug'      => (string)$restaurant['slug'],
            'auto_load' => $autoLoad,
        ],
        'auto_load'          => $autoLoad,
        'categories'         => $menu['categories'],
        'items'              => $menu['items'],
        'total_categories'   => $menu['total_categories'],
        'visible_categories' => $menu['visible_categories'],
        'total_items'        => $menu['total_items'],
        'signature'          => $menu['signature'],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('Public menu API error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Unable to load menu']);
}
