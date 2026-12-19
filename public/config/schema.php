<?php

declare(strict_types=1);

/**
 * DearMenu – lightweight, idempotent schema upgrades for the menu experience.
 *
 * Called from the public menu, menu API, settings and menu builder so the new
 * tables/columns appear automatically without a manual migration step.
 */

function dm_ensure_schema(Database $db): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        $db->execute(
            'CREATE TABLE IF NOT EXISTS restaurant_ads (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                restaurant_id INT UNSIGNED NOT NULL,
                title VARCHAR(120) NULL,
                body VARCHAR(255) NULL,
                image_url VARCHAR(500) NULL,
                link_url VARCHAR(500) NULL,
                button_text VARCHAR(40) NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                sort_order INT NOT NULL DEFAULT 0,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_restaurant_ads_restaurant (restaurant_id),
                CONSTRAINT fk_restaurant_ads_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurants(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    } catch (Throwable $e) {
        error_log('Schema restaurant_ads check failed: ' . $e->getMessage());
    }

    try {
        $db->execute(
            'CREATE TABLE IF NOT EXISTS restaurant_reviews (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                restaurant_id INT UNSIGNED NOT NULL,
                customer_name VARCHAR(60) NULL,
                rating TINYINT UNSIGNED NOT NULL DEFAULT 5,
                comment VARCHAR(1000) NULL,
                table_number INT UNSIGNED NULL,
                is_hidden TINYINT(1) NOT NULL DEFAULT 0,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_restaurant_reviews_restaurant (restaurant_id, is_hidden),
                CONSTRAINT fk_restaurant_reviews_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurants(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    } catch (Throwable $e) {
        error_log('Schema restaurant_reviews check failed: ' . $e->getMessage());
    }

    $columns = [
        'menu_items' => [
            'description' => 'ALTER TABLE menu_items ADD COLUMN description TEXT NULL AFTER portion_info',
            'is_recommended' => 'ALTER TABLE menu_items ADD COLUMN is_recommended TINYINT(1) NOT NULL DEFAULT 0 AFTER is_bestseller',
        ],
        'restaurants' => [
            'menu_preference'  => "ALTER TABLE restaurants ADD COLUMN menu_preference ENUM('pure_veg','non_veg','both') NOT NULL DEFAULT 'both' AFTER place_type",
            'service_dine_in'  => 'ALTER TABLE restaurants ADD COLUMN service_dine_in TINYINT(1) NOT NULL DEFAULT 1',
            'service_takeaway' => 'ALTER TABLE restaurants ADD COLUMN service_takeaway TINYINT(1) NOT NULL DEFAULT 1',
            'service_delivery' => 'ALTER TABLE restaurants ADD COLUMN service_delivery TINYINT(1) NOT NULL DEFAULT 1',
            'reviews_enabled'  => 'ALTER TABLE restaurants ADD COLUMN reviews_enabled TINYINT(1) NOT NULL DEFAULT 1',
        ],
    ];

    foreach ($columns as $table => $cols) {
        try {
            $existing = array_column($db->fetchAll('SHOW COLUMNS FROM `' . $table . '`'), 'Field');
            foreach ($cols as $column => $sql) {
                if (!in_array($column, $existing, true)) {
                    $db->execute($sql);
                }
            }
        } catch (Throwable $e) {
            error_log('Schema column check failed (' . $table . '): ' . $e->getMessage());
        }
    }
}

/** Only allow http(s) links; add https:// when missing. */
function dm_safe_url(?string $u): string
{
    $u = trim((string)$u);
    if ($u === '') {
        return '';
    }
    if (!preg_match('#^[a-z][a-z0-9+.-]*:#i', $u)) {
        $u = 'https://' . ltrim($u, '/');
    }
    return preg_match('#^https?://[^\s/$.?\#][^\s]*$#i', $u) ? $u : '';
}

/** Darken a hex colour by factor (0–1). */
function dm_hex_shade(string $hex, float $factor): string
{
    if (!preg_match('/^#[0-9a-f]{6}$/i', $hex)) {
        $hex = '#722F37';
    }
    $hex = ltrim($hex, '#');
    $r = (int)round(hexdec(substr($hex, 0, 2)) * $factor);
    $g = (int)round(hexdec(substr($hex, 2, 2)) * $factor);
    $b = (int)round(hexdec(substr($hex, 4, 2)) * $factor);
    return sprintf('#%02x%02x%02x', max(0, min(255, $r)), max(0, min(255, $g)), max(0, min(255, $b)));
}

/** Light tint of a hex colour (mix with white). */
function dm_hex_tint(string $hex, float $amount): string
{
    if (!preg_match('/^#[0-9a-f]{6}$/i', $hex)) {
        $hex = '#722F37';
    }
    $hex = ltrim($hex, '#');
    $mix = static function (int $c) use ($amount): int {
        return (int)round($c + (255 - $c) * $amount);
    };
    return sprintf(
        '#%02x%02x%02x',
        $mix((int)hexdec(substr($hex, 0, 2))),
        $mix((int)hexdec(substr($hex, 2, 2))),
        $mix((int)hexdec(substr($hex, 4, 2)))
    );
}
