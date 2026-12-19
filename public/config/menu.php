<?php

declare(strict_types=1);

require_once __DIR__ . '/schema.php';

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

    try {
        $items = $db->fetchAll(
            'SELECT id, category_id, name, portion_info, description, price, is_veg, is_available, image_url, sizes_json, is_bestseller, is_recommended, sort_order
             FROM menu_items
             WHERE restaurant_id = :rid AND is_available = 1
             ORDER BY category_id ASC, sort_order ASC, id ASC',
            ['rid' => $restaurantId]
        );
    } catch (\Throwable $e) {
        try {
            $items = $db->fetchAll(
                'SELECT id, category_id, name, portion_info, price, is_veg, is_available, image_url, sizes_json, is_bestseller, is_recommended, sort_order
                 FROM menu_items
                 WHERE restaurant_id = :rid AND is_available = 1
                 ORDER BY category_id ASC, sort_order ASC, id ASC',
                ['rid' => $restaurantId]
            );
        } catch (\Throwable $e2) {
            $items = $db->fetchAll(
                'SELECT id, category_id, name, portion_info, price, is_veg, is_available, image_url, sort_order
                 FROM menu_items
                 WHERE restaurant_id = :rid AND is_available = 1
                 ORDER BY category_id ASC, sort_order ASC, id ASC',
                ['rid' => $restaurantId]
            );
        }
    }

    $grouped = [];
    $flat = [];

    foreach ($items as $item) {
        if ((int)($item['is_available'] ?? 0) !== 1) {
            continue;
        }
        $sizes = [];
        if (!empty($item['sizes_json'])) {
            $decodedSizes = json_decode((string)$item['sizes_json'], true);
            if (is_array($decodedSizes)) {
                foreach (['S', 'M', 'L'] as $sizeKey) {
                    $entry = $decodedSizes[$sizeKey] ?? null;
                    if (is_array($entry) && (float)($entry['price'] ?? 0) > 0) {
                        $sizes[$sizeKey] = [
                            'price' => (float)$entry['price'],
                            'available' => !empty($entry['available']) ? 1 : 0,
                        ];
                    }
                }
            }
        }
        $normalized = [
            'id'            => (int)$item['id'],
            'category_id'   => (int)$item['category_id'],
            'name'          => (string)$item['name'],
            'portion_info'  => (string)($item['portion_info'] ?? ''),
            'description'   => trim((string)($item['description'] ?? '')),
            'price'         => (float)$item['price'],
            'price_display' => number_format((float)$item['price'], 0),
            'is_veg'        => (int)($item['is_veg'] ?? 0),
            'is_available'  => 1,
            'image_url'     => !empty($item['image_url']) ? (string)$item['image_url'] : null,
            'is_bestseller' => (int)($item['is_bestseller'] ?? 0),
            'is_recommended'=> (int)($item['is_recommended'] ?? 0),
            'sizes'         => $sizes,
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
                $item['description'],
                $item['price'],
                $item['is_veg'],
                $item['image_url'],
                $item['is_bestseller'],
                $item['sizes'],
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

/**
 * Active banner ads for a restaurant (newest feature, safe when table missing).
 *
 * @return list<array{title:string,body:string,image:string,link:string,button:string}>
 */
function dm_public_ads(Database $db, int $restaurantId): array
{
    try {
        $rows = $db->fetchAll(
            'SELECT title, body, image_url, link_url, button_text
             FROM restaurant_ads
             WHERE restaurant_id = :rid AND is_active = 1
             ORDER BY sort_order ASC, id ASC',
            ['rid' => $restaurantId]
        );
    } catch (\Throwable $e) {
        return [];
    }

    $out = [];
    foreach ($rows as $row) {
        $out[] = [
            'title'  => trim((string)($row['title'] ?? '')),
            'body'   => trim((string)($row['body'] ?? '')),
            'image'  => trim((string)($row['image_url'] ?? '')),
            'link'   => dm_safe_url((string)($row['link_url'] ?? '')),
            'button' => trim((string)($row['button_text'] ?? '')),
        ];
    }
    return $out;
}

/**
 * Published guest reviews + rating summary.
 *
 * @return array{rating: array{avg: float, count: int, dist: array<int,int>}, list: list<array<string,mixed>>}
 */
function dm_public_reviews(Database $db, int $restaurantId, int $limit = 40): array
{
    $dist = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
    $count = 0;
    $sum = 0;
    $list = [];

    try {
        $counts = $db->fetchAll(
            'SELECT rating, COUNT(*) AS c
             FROM restaurant_reviews
             WHERE restaurant_id = :rid AND is_hidden = 0
             GROUP BY rating',
            ['rid' => $restaurantId]
        );
        foreach ($counts as $row) {
            $stars = (int)($row['rating'] ?? 0);
            $c = (int)($row['c'] ?? 0);
            if (isset($dist[$stars]) && $c > 0) {
                $dist[$stars] = $c;
                $count += $c;
                $sum += $stars * $c;
            }
        }

        $limit = max(1, min(200, $limit));
        $rows = $db->fetchAll(
            'SELECT customer_name, rating, comment, table_number, created_at
             FROM restaurant_reviews
             WHERE restaurant_id = :rid AND is_hidden = 0
             ORDER BY created_at DESC, id DESC
             LIMIT ' . $limit,
            ['rid' => $restaurantId]
        );
        foreach ($rows as $row) {
            $name = trim((string)($row['customer_name'] ?? ''));
            $ts = strtotime((string)($row['created_at'] ?? '')) ?: time();
            $list[] = [
                'stars'   => max(1, min(5, (int)($row['rating'] ?? 5))),
                'name'    => $name !== '' ? $name : 'Guest',
                'comment' => trim((string)($row['comment'] ?? '')),
                'date'    => date('j M Y', $ts),
                'table'   => !empty($row['table_number']) ? (int)$row['table_number'] : null,
            ];
        }
    } catch (\Throwable $e) {
        return ['rating' => ['avg' => 0.0, 'count' => 0, 'dist' => $dist], 'list' => []];
    }

    return [
        'rating' => [
            'avg'   => $count > 0 ? round($sum / $count, 2) : 0.0,
            'count' => $count,
            'dist'  => $dist,
        ],
        'list' => $list,
    ];
}
