<?php

declare(strict_types=1);

/**
 * Shared public menu loader.
 *
 * Runs exactly two database queries per menu (categories + available items)
 * and groups items under their categories, preserving saved sort order.
 */

function dm_public_menu_data(Database $db, int $restaurantId): array
{
    $categories = $db->fetchAll(
        'SELECT id, name, sort_order
         FROM categories
         WHERE restaurant_id = :rid
         ORDER BY sort_order ASC, id ASC',
        ['rid' => $restaurantId]
    );

    $items = $db->fetchAll(
        'SELECT id, category_id, name, portion_info, price, is_veg, is_available, image_url, sort_order
         FROM menu_items
         WHERE restaurant_id = :rid AND is_available = 1
         ORDER BY category_id ASC, sort_order ASC, id ASC',
        ['rid' => $restaurantId]
    );

    $grouped = [];
    $flat = [];

    foreach ($items as $item) {
        if ((int)($item['is_available'] ?? 0) !== 1) {
            continue;
        }
        $normalized = [
            'id'            => (int)$item['id'],
            'category_id'   => (int)$item['category_id'],
            'name'          => (string)$item['name'],
            'portion_info'  => (string)($item['portion_info'] ?? ''),
            'price'         => (float)$item['price'],
            'price_display' => number_format((float)$item['price'], 0),
            'is_veg'        => (int)($item['is_veg'] ?? 0),
            'is_available'  => 1,
            'image_url'     => !empty($item['image_url']) ? (string)$item['image_url'] : null,
            'sort_order'    => (int)($item['sort_order'] ?? 0),
        ];
        $grouped[$normalized['category_id']][] = $normalized;
        $flat[] = $normalized;
    }

    $outCategories = [];
    $visibleCategories = 0;
    foreach ($categories as $cat) {
        $cid = (int)$cat['id'];
        $catItems = $grouped[$cid] ?? [];
        if (!empty($catItems)) {
            $visibleCategories++;
        }
        $outCategories[] = [
            'id'         => $cid,
            'name'       => (string)$cat['name'],
            'sort_order' => (int)($cat['sort_order'] ?? 0),
            'items'      => $catItems,
            'item_count' => count($catItems),
        ];
    }

    $signatureSource = [];
    foreach ($outCategories as $cat) {
        $catItemSignature = [];
        foreach ($cat['items'] as $item) {
            $catItemSignature[] = [
                $item['id'],
                $item['name'],
                $item['portion_info'],
                $item['price'],
                $item['is_veg'],
                $item['image_url'],
                $item['sort_order'],
            ];
        }
        $signatureSource[] = [$cat['id'], $cat['name'], $cat['sort_order'], $catItemSignature];
    }

    $signature = hash(
        'sha256',
        json_encode($signatureSource, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: ''
    );

    return [
        'categories'         => $outCategories,
        'items'              => $flat,
        'total_categories'   => count($outCategories),
        'visible_categories' => $visibleCategories,
        'total_items'        => count($flat),
        'signature'          => $signature,
    ];
}
