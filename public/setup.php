<?php declare(strict_types=1);
/**
 * DearMenu – One-time Setup Script
 * 
 * Creates a demo user + restaurant + categories + menu items + images.
 * 
 * USAGE:
 *   1. Upload this file to public_html/setup.php
 *   2. Visit https://dearmenu.com/setup.php in your browser
 *   3. DELETE this file immediately after setup!
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');

echo "<h2>DearMenu Setup</h2><pre>";

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/locales.php';

$db = Database::getInstance();

echo "Database connected OK\n\n";

// ── 1. Create demo user ──────────────────────────────────
$demoEmail = 'demo@dearmenu.com';
$demoPass  = 'demo1234';
$hash = password_hash($demoPass, PASSWORD_BCRYPT);

// Check if user already exists
$existing = $db->fetchOne('SELECT id FROM users WHERE email = :e', ['e' => $demoEmail]);

if ($existing) {
    $userId = (int)$existing['id'];
    // Update password
    $db->query('UPDATE users SET password_hash = :p WHERE id = :id', ['p' => $hash, 'id' => $userId]);
    echo "User already exists (id=$userId), password updated.\n";
} else {
    $userId = (int)$db->insert(
        'INSERT INTO users (email, password_hash, created_at) VALUES (:e, :p, NOW())',
        ['e' => $demoEmail, 'p' => $hash]
    );
    echo "Created demo user: id=$userId\n";
}

// ── 2. Create restaurant ─────────────────────────────────
$rest = $db->fetchOne('SELECT id FROM restaurants WHERE user_id = :uid', ['uid' => $userId]);

if ($rest) {
    $restId = (int)$rest['id'];
    echo "Restaurant already exists (id=$restId).\n";
} else {
    $restId = (int)$db->insert(
        'INSERT INTO restaurants
         (user_id, name, slug, address, country, currency_code, currency_symbol,
          language, order_channel, phone_number, place_type, menu_preference,
          theme_color, promo_active, promo_text, logo_url, created_at)
         VALUES
         (:uid, :name, :slug, :addr, :country, :cc, :cs,
          :lang, :oc, :phone, :pt, :mp, :tc, 1, :promo, :logo, NOW())',
        [
            'uid'    => $userId,
            'name'   => 'Cafe Mocha',
            'slug'   => 'cafe-mocha',
            'addr'   => '123 Coffee Lane, Mumbai, India',
            'country'=> 'India',
            'cc'     => 'INR',
            'cs'     => dm_currency_symbol('INR'),
            'lang'   => 'en',
            'oc'     => 'whatsapp',
            'phone'  => '+91 98765 43210',
            'pt'     => 'cafe',
            'mp'     => 'both',
            'tc'     => 'wine',
            'promo'  => 'Buy any Grande beverage, get a Tall free! Available 4-6 PM daily.',
            'logo'   => '/uploads/logo/logo_1_1788536086.png',
        ]
    );
    echo "Created restaurant: id=$restId, slug=cafe-mocha\n";
}

// ── 3. Create categories ─────────────────────────────────
$cats = [
    ['name' => 'Coffee',      'sort' => 1],
    ['name' => 'Cold Drinks',  'sort' => 2],
    ['name' => 'Snacks',       'sort' => 3],
    ['name' => 'Desserts',     'sort' => 4],
];

$catIds = [];
foreach ($cats as $c) {
    $existing = $db->fetchOne(
        'SELECT id FROM categories WHERE restaurant_id = :rid AND name = :n',
        ['rid' => $restId, 'n' => $c['name']]
    );
    if ($existing) {
        $catIds[$c['name']] = (int)$existing['id'];
    } else {
        $id = (int)$db->insert(
            'INSERT INTO categories (restaurant_id, name, sort_order) VALUES (:rid, :n, :s)',
            ['rid' => $restId, 'n' => $c['name'], 's' => $c['sort']]
        );
        $catIds[$c['name']] = $id;
        echo "Created category: {$c['name']} (id=$id)\n";
    }
}

// ── 4. Create menu items ─────────────────────────────────
$items = [
    // Coffee
    ['cat' => 'Coffee', 'name' => 'Espresso',           'portion' => 'Single Shot',  'price' => 120.00, 'veg' => 1, 'img' => '/uploads/menu/item_1_1788468867.jpg'],
    ['cat' => 'Coffee', 'name' => 'Cappuccino',          'portion' => 'Regular',      'price' => 180.00, 'veg' => 1, 'img' => '/uploads/menu/item_2_1788472220.jpg'],
    ['cat' => 'Coffee', 'name' => 'Cafe Latte',          'portion' => 'Regular',      'price' => 200.00, 'veg' => 1, 'img' => '/uploads/menu/item_3_1788473013.png'],
    ['cat' => 'Coffee', 'name' => 'Mocha',               'portion' => 'Regular',      'price' => 220.00, 'veg' => 1, 'img' => '/uploads/menu/item_4_1788473037.png'],
    ['cat' => 'Coffee', 'name' => 'Flat White',          'portion' => 'Regular',      'price' => 210.00, 'veg' => 1, 'img' => '/uploads/menu/item_5_1788473069.jpg'],
    // Cold Drinks
    ['cat' => 'Cold Drinks', 'name' => 'Iced Americano', 'portion' => 'Tall',         'price' => 170.00, 'veg' => 1, 'img' => '/uploads/menu/item_6_1788473095.png'],
    ['cat' => 'Cold Drinks', 'name' => 'Cold Brew',      'portion' => 'Tall',         'price' => 190.00, 'veg' => 1, 'img' => '/uploads/menu/item_7_1788473126.png'],
    ['cat' => 'Cold Drinks', 'name' => 'Mango Smoothie', 'portion' => 'Regular',      'price' => 160.00, 'veg' => 1, 'img' => '/uploads/menu/item_8_1788473151.png'],
    ['cat' => 'Cold Drinks', 'name' => 'Iced Latte',     'portion' => 'Tall',         'price' => 200.00, 'veg' => 1, 'img' => '/uploads/menu/item_9_1788473219.jpg'],
    // Snacks
    ['cat' => 'Snacks', 'name' => 'Cheese Croissant',    'portion' => '1 Piece',      'price' => 150.00, 'veg' => 1, 'img' => '/uploads/menu/item_10_1788533025.png'],
    ['cat' => 'Snacks', 'name' => 'Chicken Panini',      'portion' => '1 Piece',      'price' => 220.00, 'veg' => 0, 'img' => '/uploads/menu/item_11_1788547971.png'],
    ['cat' => 'Snacks', 'name' => 'Veg Wrap',            'portion' => '1 Piece',      'price' => 140.00, 'veg' => 1, 'img' => '/uploads/menu/item_2_1788472181.webp'],
    // Desserts
    ['cat' => 'Desserts', 'name' => 'Chocolate Brownie', 'portion' => '1 Piece',      'price' => 130.00, 'veg' => 1, 'img' => '/uploads/menu/item_1_1788470969.webp'],
    ['cat' => 'Desserts', 'name' => 'Tiramisu',          'portion' => '1 Slice',      'price' => 180.00, 'veg' => 1, 'img' => '/uploads/menu/item_7_1788473194.jpg'],
    ['cat' => 'Desserts', 'name' => 'Cheesecake',        'portion' => '1 Slice',      'price' => 200.00, 'veg' => 1, 'img' => '/uploads/menu/item_2_1788473256.jpg'],
];

foreach ($items as $item) {
    $catId = $catIds[$item['cat']] ?? null;
    if (!$catId) { echo "SKIP: category {$item['cat']} not found\n"; continue; }

    $existing = $db->fetchOne(
        'SELECT id FROM menu_items WHERE restaurant_id = :rid AND name = :n',
        ['rid' => $restId, 'n' => $item['name']]
    );
    if ($existing) {
        // Update image if missing
        $db->query(
            'UPDATE menu_items SET image_url = :img WHERE id = :id AND (image_url IS NULL OR image_url = "")',
            ['img' => $item['img'], 'id' => (int)$existing['id']]
        );
        continue;
    }

    $db->insert(
        'INSERT INTO menu_items
         (category_id, restaurant_id, name, portion_info, price, is_veg, is_available, image_url)
         VALUES (:cid, :rid, :n, :p, :pr, :veg, 1, :img)',
        [
            'cid'  => $catId,
            'rid'  => $restId,
            'n'    => $item['name'],
            'p'    => $item['portion'],
            'pr'   => $item['price'],
            'veg'  => $item['veg'],
            'img'  => $item['img'],
        ]
    );
    echo "Created item: {$item['name']} ({$item['price']})\n";
}

// ── 5. Create tables ─────────────────────────────────────
for ($i = 1; $i <= 10; $i++) {
    $exists = $db->fetchOne(
        'SELECT id FROM tables WHERE restaurant_id = :rid AND table_number = :tn',
        ['rid' => $restId, 'tn' => $i]
    );
    if (!$exists) {
        $db->insert(
            'INSERT INTO tables (restaurant_id, table_number) VALUES (:rid, :tn)',
            ['rid' => $restId, 'tn' => $i]
        );
    }
}
echo "Created 10 tables.\n";

echo "\n========================================\n";
echo "  SETUP COMPLETE!\n";
echo "========================================\n";
echo "  Login:    demo@dearmenu.com / demo1234\n";
echo "  Menu URL: https://dearmenu.com/cafe-mocha\n";
echo "  Dashboard: https://dearmenu.com/dashboard\n";
echo "========================================\n";
echo "\nDELETE this file after setup!\n";
