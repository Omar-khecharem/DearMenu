<?php declare(strict_types=1);

/**
 * DearMenu – Public Mobile Menu (Customer-Facing)
 * Premium app-like experience · PHP 8.2 + PDO + Vanilla JS
 *
 * URL: /{slug} or /{slug}?table={N}
 */

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate, max-age=0, s-maxage=0');
header('Pragma: no-cache');
header('Expires: 0');
header('X-LiteSpeed-Cache-Control: no-cache, private');
header('Vary: Accept-Encoding');

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/locales.php';
require_once __DIR__ . '/config/menu.php';

$slug = trim((string)(filter_input(INPUT_GET, 'slug', FILTER_SANITIZE_FULL_SPECIAL_CHARS) ?? ''), '/');
$tableParam = filter_input(INPUT_GET, 'table', FILTER_VALIDATE_INT);
$table = ($tableParam !== null && $tableParam !== false && (int)$tableParam > 0) ? min(999, (int)$tableParam) : null;

if ($slug === '') {
    $slug = 'starbucks-india';
}

$db = Database::getInstance();
dm_ensure_schema($db);

$restaurant = null;
try {
    $restaurant = $db->fetchOne(
        'SELECT id, name, slug, address, phone_number, order_channel,
                country, region, currency_code, currency_symbol, language, theme_color,
                promo_active, promo_text, auto_load, place_type, menu_preference, logo_url,
                service_dine_in, service_takeaway, service_delivery, reviews_enabled
         FROM restaurants WHERE slug = :slug LIMIT 1',
        ['slug' => $slug]
    );
} catch (Throwable $e) {
    $restaurant = $db->fetchOne(
        'SELECT id, name, slug, address, phone_number, order_channel,
                country, region, currency_code, currency_symbol, language, theme_color,
                promo_active, promo_text, auto_load, place_type, menu_preference, logo_url
         FROM restaurants WHERE slug = :slug LIMIT 1',
        ['slug' => $slug]
    );
}

if (!$restaurant) {
    http_response_code(404);
    echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Not Found</title></head><body style="display:flex;align-items:center;justify-content:center;height:100vh;font-family:system-ui;color:#888"><div style="text-align:center"><h1 style="font-size:48px;margin:0">404</h1><p>Restaurant not found</p></div></body></html>';
    exit;
}

$restaurantId = (int)$restaurant['id'];
$menuPreference = in_array((string)($restaurant['menu_preference'] ?? 'both'), ['pure_veg', 'non_veg', 'both'], true)
    ? (string)($restaurant['menu_preference'] ?? 'both')
    : 'both';
$menuData = dm_public_menu_data($db, $restaurantId);
$categories = $menuData['categories'];
$items = $menuData['items'];
if ($menuPreference === 'pure_veg') {
    $items = array_values(array_filter($items, static fn(array $it): bool => (int)($it['is_veg'] ?? 0) === 1));
    $filteredCats = [];
    foreach ($categories as $cat) {
        $catItems = array_values(array_filter($items, static fn(array $it): bool => (int)($it['category_id'] ?? 0) === (int)$cat['id']));
        if (!$catItems) {
            continue;
        }
        $cat['items'] = $catItems;
        $cat['item_count'] = count($catItems);
        $filteredCats[] = $cat;
    }
    $categories = $filteredCats;
    $menuData['signature'] = hash('sha256', (string)json_encode([$menuPreference, $categories, $items]));
}
$autoLoad = ((int)($restaurant['auto_load'] ?? 1) === 1);
$menuSignature = (string)$menuData['signature'];

$themeMap = [
    'forest'     => '#046A38', 'terracotta' => '#C85A32', 'charcoal'   => '#2B2B2B',
    'wine'       => '#722F37', 'ocean'      => '#1D5D9B', 'amber'      => '#C68B59',
];
$theme = $themeMap[(string)($restaurant['theme_color'] ?? '')] ?? '#722F37';
$themeDark = dm_hex_shade($theme, 0.70);
$themeSoft = dm_hex_tint($theme, 0.88);
$themeSoftText = dm_hex_shade($theme, 0.55);

$lang = dm_normalize_language(isset($restaurant['language']) ? (string)$restaurant['language'] : 'en');
$langMeta = dm_language_meta($lang);
$dir = $langMeta['dir'];
$ogLocale = $langMeta['locale'];
$t = static function (string $key, array $replace = []) use ($lang): string {
    return dm_t($lang, $key, $replace);
};
$e = static function ($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};

$sym = dm_restaurant_currency_symbol($restaurant);
$symPrefix = dm_currency_prefix($sym);
$currencyCode = dm_restaurant_currency_code($restaurant);
$countryCode = dm_country_iso((string)($restaurant['country'] ?? ''));

$placeLabelKey = 'place_' . (string)($restaurant['place_type'] ?? 'restaurant');
$placeLabel = $t($placeLabelKey);
if ($placeLabel === $placeLabelKey) {
    $placeLabel = $t('place_restaurant');
}

$phoneRaw = trim((string)($restaurant['phone_number'] ?? ''));
$phoneClean = preg_replace('/[^\d]/', '', $phoneRaw) ?? '';
$channel = (($restaurant['order_channel'] ?? 'whatsapp') === 'telegram') ? 'telegram' : 'whatsapp';
$channelLabel = $channel === 'telegram' ? 'Telegram' : 'WhatsApp';
$channelColor = $channel === 'telegram' ? '#229ED9' : '#1FA855';
$chatUrl = $channel === 'telegram'
    ? 'https://t.me/' . ltrim($phoneClean, '0')
    : 'https://wa.me/' . $phoneClean;
$mapsUrl = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode(trim((string)$restaurant['name'] . ', ' . (string)$restaurant['address']));

$services = [
    'dine_in'  => ((int)($restaurant['service_dine_in'] ?? 1) === 1),
    'takeaway' => ((int)($restaurant['service_takeaway'] ?? 1) === 1),
    'delivery' => ((int)($restaurant['service_delivery'] ?? 1) === 1),
];
if ($table !== null) {
    $services['dine_in'] = true;
}
if (!in_array(true, $services, true)) {
    $services = ['dine_in' => true, 'takeaway' => true, 'delivery' => true];
}
$typeOrder = ['dine_in', 'takeaway', 'delivery'];
$activeTypes = [];
foreach ($typeOrder as $tk) {
    if ($services[$tk]) {
        $activeTypes[] = $tk;
    }
}
$initialType = $table !== null ? 'dine_in' : ($activeTypes[0] ?? 'dine_in');
$orderTypeLabels = [
    'dine_in'  => $t('dine_in'),
    'takeaway' => $t('takeaway'),
    'delivery' => $t('delivery'),
];

$reviewsEnabled = ((int)($restaurant['reviews_enabled'] ?? 1) === 1);
$reviewsData = $reviewsEnabled
    ? dm_public_reviews($db, $restaurantId)
    : ['rating' => ['avg' => 0.0, 'count' => 0, 'dist' => [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0]], 'list' => []];
$ads = dm_public_ads($db, $restaurantId);
$promoActive = ((int)($restaurant['promo_active'] ?? 0) === 1) && trim((string)($restaurant['promo_text'] ?? '')) !== '';
$promoText = trim((string)($restaurant['promo_text'] ?? ''));

// ── Create order from public menu (WhatsApp / Telegram flow) ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_order') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');

    $rawItems = json_decode((string)($_POST['items'] ?? '[]'), true);
    if (!is_array($rawItems) || empty($rawItems)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'No items'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $menuById = [];
    foreach ($items as $mi) {
        $menuById[(int)$mi['id']] = $mi;
    }

    $quantities = [];
    foreach ($rawItems as $line) {
        if (!is_array($line)) {
            continue;
        }
        $itemId = (int)($line['id'] ?? 0);
        $qty = (int)($line['qty'] ?? 0);
        if ($itemId <= 0 || $qty <= 0 || !isset($menuById[$itemId])) {
            continue;
        }
        $size = strtoupper(trim((string)($line['size'] ?? '')));
        if ($size !== '') {
            $sizeInfo = $menuById[$itemId]['sizes'][$size] ?? null;
            if (!is_array($sizeInfo) || empty($sizeInfo['available']) || (float)($sizeInfo['price'] ?? 0) <= 0) {
                continue;
            }
        }
        $key = $itemId . ':' . $size;
        $existing = $quantities[$key]['qty'] ?? 0;
        $quantities[$key] = ['id' => $itemId, 'size' => $size, 'qty' => min(99, $existing + $qty)];
    }
    if (empty($quantities)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid items'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $orderItems = [];
    $total = 0.0;
    foreach ($quantities as $q) {
        $mi = $menuById[$q['id']];
        $size = (string)$q['size'];
        $sizeInfo = $size !== '' ? ($mi['sizes'][$size] ?? null) : null;
        if (is_array($sizeInfo) && !empty($sizeInfo['available']) && (float)($sizeInfo['price'] ?? 0) > 0) {
            $price = (float)$sizeInfo['price'];
            $name = (string)$mi['name'] . ' (' . $size . ')';
        } else {
            $price = (float)$mi['price'];
            $name = (string)$mi['name'];
        }
        $qty = (int)$q['qty'];
        $orderItems[] = ['name' => $name, 'price' => $price, 'qty' => $qty];
        $total += $price * $qty;
    }

    $postedTable = filter_input(INPUT_POST, 'table', FILTER_VALIDATE_INT);
    $tableNumber = ($postedTable !== null && $postedTable !== false && (int)$postedTable > 0)
        ? min(999, (int)$postedTable)
        : $table;

    $orderType = trim((string)($_POST['order_type'] ?? ''));
    if ($tableNumber !== null) {
        $orderType = 'dine_in';
    }
    if (!isset($services[$orderType]) || !$services[$orderType]) {
        $orderType = $tableNumber !== null ? 'dine_in' : ($activeTypes[0] ?? 'dine_in');
    }

    $customerName = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 80, 'UTF-8');
    $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 500, 'UTF-8');
    $address = mb_substr(trim((string)($_POST['address'] ?? '')), 0, 300, 'UTF-8');
    $phone = mb_substr(trim((string)($_POST['phone'] ?? '')), 0, 40, 'UTF-8');

    if ($orderType === 'delivery' && ($address === '' || $phone === '')) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => $t('delivery_required')], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $notesLines = ['Order type: ' . ($orderTypeLabels[$orderType] ?? $orderType)];
    if ($tableNumber !== null) {
        $notesLines[] = 'Table: ' . $tableNumber;
    }
    if ($customerName !== '') {
        $notesLines[] = 'Name: ' . $customerName;
    }
    if ($orderType === 'delivery') {
        $notesLines[] = 'Address: ' . $address;
        $notesLines[] = 'Phone: ' . $phone;
    } elseif ($phone !== '') {
        $notesLines[] = 'Phone: ' . $phone;
    }
    if ($note !== '') {
        $notesLines[] = 'Note: ' . $note;
    }
    $notes = implode("\n", $notesLines);

    $source = $channel === 'telegram' ? 'telegram' : 'whatsapp';

    try {
        $orderId = (int)$db->insert(
            'INSERT INTO orders (restaurant_id, table_number, order_type, payment_method, source, items, total, status, notes)
             VALUES (:rid, :tn, :ot, :pm, :src, :items, :total, :status, :notes)',
            [
                'rid'    => $restaurantId,
                'tn'     => $tableNumber,
                'ot'     => $orderType,
                'pm'     => 'cash',
                'src'    => $source,
                'items'  => json_encode($orderItems, JSON_UNESCAPED_UNICODE),
                'total'  => round($total, 2),
                'status' => 'pending',
                'notes'  => $notes,
            ]
        );
        echo json_encode([
            'ok'               => true,
            'order_id'         => $orderId,
            'source'           => $source,
            'order_type'       => $orderType,
            'order_type_label' => $orderTypeLabels[$orderType] ?? $orderType,
            'table_number'     => $tableNumber,
            'total'            => round($total, 2),
            'total_display'    => dm_money($total, $restaurant),
            'name'             => $customerName,
            'phone'            => $phone,
            'note'             => $note,
        ], JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Could not save order'], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// ── Guest review submission ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit_review') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');

    if (!$reviewsEnabled) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Reviews are disabled'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (session_status() === PHP_SESSION_NONE) {
        @session_start();
    }

    $stars = (int)($_POST['stars'] ?? 0);
    if ($stars < 1 || $stars > 5) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => $t('review_stars_required')], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $now = time();
    if (isset($_SESSION['dm_last_review']) && ($now - (int)$_SESSION['dm_last_review']) < 30) {
        http_response_code(429);
        echo json_encode(['ok' => false, 'error' => $t('review_wait')], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $reviewName = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 40, 'UTF-8');
    $reviewComment = mb_substr(trim((string)($_POST['comment'] ?? '')), 0, 500, 'UTF-8');
    $postedTable = filter_input(INPUT_POST, 'table', FILTER_VALIDATE_INT);
    $reviewTable = ($postedTable !== null && $postedTable !== false && (int)$postedTable > 0)
        ? min(999, (int)$postedTable)
        : $table;

    try {
        $db->insert(
            'INSERT INTO restaurant_reviews (restaurant_id, customer_name, rating, comment, table_number)
             VALUES (:rid, :cn, :rating, :comment, :tn)',
            [
                'rid'    => $restaurantId,
                'cn'     => $reviewName !== '' ? $reviewName : null,
                'rating' => $stars,
                'comment' => $reviewComment !== '' ? $reviewComment : null,
                'tn'     => $reviewTable,
            ]
        );
        $_SESSION['dm_last_review'] = $now;
        $fresh = dm_public_reviews($db, $restaurantId);
        echo json_encode([
            'ok'     => true,
            'rating' => $fresh['rating'],
            'review' => [
                'stars'   => $stars,
                'name'    => $reviewName !== '' ? $reviewName : $t('guest'),
                'comment' => $reviewComment,
                'date'    => date('j M Y'),
                'table'   => $reviewTable,
            ],
        ], JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Could not save review'], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// ── Derived presentation data ──
$initial = mb_strtoupper(mb_substr((string)$restaurant['name'], 0, 1, 'UTF-8'), 'UTF-8');
$logoUrl = trim((string)($restaurant['logo_url'] ?? ''));
$restaurantType = (string)($restaurant['place_type'] ?? 'restaurant');

$metaTitle = (string)$restaurant['name'] . ' | ' . $t('digital_menu') . ' – DearMenu';
$metaDescription = (string)$restaurant['name'] . ' – Explore the full menu at ' . (string)$restaurant['address']
    . '. Browse dishes, prices & order directly via ' . ucfirst($channel) . '. Contactless QR menu by DearMenu.';
$ogImage = $logoUrl !== '' ? $logoUrl : 'https://dearmenu.com/og-default.png';
$canonicalUrl = 'https://dearmenu.com/' . (string)$restaurant['slug'];

// ── JSON-LD (server-rendered for SEO) ──
$ldSections = [];
foreach ($categories as $cat) {
    if (empty($cat['items'])) {
        continue;
    }
    $ldItems = [];
    foreach ($cat['items'] as $item) {
        $minPrice = (float)$item['price'];
        $availPrices = [];
        foreach (($item['sizes'] ?? []) as $si) {
            if (!empty($si['available']) && (float)($si['price'] ?? 0) > 0) {
                $availPrices[] = (float)$si['price'];
            }
        }
        if ($availPrices) {
            $minPrice = min($availPrices);
        }
        $desc = trim((string)($item['description'] ?? ''));
        if ($desc === '') {
            $desc = trim((string)($item['portion_info'] ?? ''));
        }
        if ($desc === '') {
            $desc = (string)$item['name'];
        }
        $li = [
            '@type'       => 'MenuItem',
            'name'        => (string)$item['name'],
            'description' => $desc,
            'offers'      => [
                '@type'         => 'Offer',
                'price'         => round($minPrice, 2),
                'priceCurrency' => $currencyCode,
                'availability'  => 'https://schema.org/InStock',
            ],
        ];
        if (!empty($item['image_url'])) {
            $li['image'] = (string)$item['image_url'];
        }
        $ldItems[] = $li;
    }
    $ldSections[] = [
        '@type'        => 'MenuSection',
        'name'         => (string)$cat['name'],
        'hasMenuItem'  => $ldItems,
    ];
}
$jsonLd = [
    '@context'    => 'https://schema.org',
    '@type'       => 'Restaurant',
    'name'        => (string)$restaurant['name'],
    'description' => $metaDescription,
    'url'         => $canonicalUrl,
    'telephone'   => $phoneRaw,
    'address'     => [
        '@type'           => 'PostalAddress',
        'streetAddress'   => (string)$restaurant['address'],
        'addressCountry'  => $countryCode,
    ],
    'servesCuisine' => ucfirst($restaurantType),
    'hasMenu'       => [
        '@type'            => 'Menu',
        'name'             => (string)$restaurant['name'] . ' Menu',
        'description'      => 'Full menu for ' . (string)$restaurant['name'],
        'hasMenuSection'   => $ldSections,
    ],
];
if ($logoUrl !== '') {
    $jsonLd['image'] = $logoUrl;
}
if ($reviewsEnabled && (int)$reviewsData['rating']['count'] > 0) {
    $jsonLd['aggregateRating'] = [
        '@type'       => 'AggregateRating',
        'ratingValue' => (float)$reviewsData['rating']['avg'],
        'reviewCount' => (int)$reviewsData['rating']['count'],
        'bestRating'  => 5,
        'worstRating' => 1,
    ];
}

// ── Client bootstrap payload ──
$catsJs = [];
foreach ($categories as $cat) {
    if (empty($cat['items'])) {
        continue;
    }
    $catsJs[] = ['id' => (int)$cat['id'], 'name' => (string)$cat['name'], 'count' => count($cat['items'])];
}
$itemsJs = [];
foreach ($items as $mi) {
    $sizesJs = [];
    foreach (($mi['sizes'] ?? []) as $sk => $si) {
        if (!empty($si['available']) && (float)($si['price'] ?? 0) > 0) {
            $sizesJs[] = ['key' => (string)$sk, 'price' => (float)$si['price']];
        }
    }
    $itemsJs[] = [
        'id'      => (int)$mi['id'],
        'cat'     => (int)$mi['category_id'],
        'name'    => (string)$mi['name'],
        'desc'    => (string)($mi['description'] ?? ''),
        'portion' => (string)($mi['portion_info'] ?? ''),
        'price'   => (float)$mi['price'],
        'veg'     => ((int)($mi['is_veg'] ?? 0) === 1) ? 1 : 0,
        'best'    => ((int)($mi['is_bestseller'] ?? 0) === 1) ? 1 : 0,
        'rec'     => ((int)($mi['is_recommended'] ?? 0) === 1) ? 1 : 0,
        'image'   => (string)($mi['image_url'] ?? ''),
        'sizes'   => $sizesJs,
    ];
}
$jsKeys = [
    'add', 'more', 'onwards', 'customizable', 'veg_only', 'non_veg', 'bestseller',
    'pure_veg', 'non_veg_pref', 'both_pref',
    'explore_menu', 'dishes', 'dish', 'recommended', 'recommended_sub', 'about_dish',
    'serving_size', 'recommended_by_chef', 'chef_pick', 'choose_size', 'add_item', 'done', 'menu', 'cart', 'info',
    'your_order', 'your_cart', 'empty_cart_title', 'empty_cart_sub', 'browse_menu',
    'your_name', 'optional', 'kitchen_note', 'kitchen_note_ph', 'delivery_address',
    'delivery_address_ph', 'delivery_phone', 'delivery_phone_ph', 'place_order', 'placing_order',
    'order_placed', 'order_ready_send', 'order_send_desc', 'send_on', 'back_to_menu',
    'rate_experience', 'rate_question', 'tap_star', 'submit_review', 'sending',
    'review_name_ph', 'review_comment_ph', 'review_thanks', 'review_thanks_sub',
    'see_all_reviews', 'ratings_reviews', 'write_review', 'no_reviews_title', 'no_reviews_sub',
    'reviews', 'review', 'new_rate_us', 'star_1', 'star_2', 'star_3', 'star_4', 'star_5',
    'view_all', 'directions', 'chat', 'call', 'restaurant_info', 'address', 'phone',
    'orders_on', 'you_are_at', 'todays_offer', 'limited_time', 'order_easy_title',
    'order_easy_sub', 'browse_categories', 'close', 'powered_by', 'order_summary',
    'items_added', 'item_added_up', 'menu_updated', 'review_thanks_short', 'full_menu',
    'tap_to_explore', 'spice_kitchen', 'order_now', 'added_toast', 'order_on_channel',
    'order_fine', 'delivery_required', 'order_error', 'order_type_label', 'send_order',
    'review_wait', 'review_stars_required', 'your_review', 'search_placeholder',
    'order_type', 'dine_in', 'takeaway', 'delivery', 'no_results_title', 'no_results_sub',
    'sold_out', 'currently_sold_out', 'loading_menu', 'menu_load_error', 'retry', 'table',
    'item', 'items', 'menu_coming_soon', 'check_back_later', 'clear_filters', 'guest',
    'total', 'thank_you', 'categories', 'special_offer',
    'rate_sub', 'review_placeholder', 'rate_words_1', 'rate_words_2', 'rate_words_3',
    'rate_words_4', 'rate_words_5', 'reviews_kicker', 'what_guests_say', 'guest_reviews',
    'based_on_reviews', 'be_the_first', 'no_reviews', 'order_via_chat', 'chat_banner_sub',
    'in_cart', 'back', 'send_via', 'cart_empty', 'cart_empty_sub', 'order_note',
    'name_optional', 'address_placeholder', 'phone_placeholder', 'note_placeholder',
    'pay_at_counter', 'send_order_via', 'new_order', 'more_info', 'loading',
    'load_error', 'view_cart',
];
$Ljs = [];
foreach ($jsKeys as $k) {
    $Ljs[$k] = $t($k);
}

$payload = [
    'slug'           => (string)$restaurant['slug'],
    'name'           => (string)$restaurant['name'],
    'initial'        => $initial,
    'address'        => (string)$restaurant['address'],
    'phoneClean'     => $phoneClean,
    'phoneRaw'       => $phoneRaw,
    'placeLabel'     => $placeLabel,
    'channel'        => $channel,
    'channelLabel'   => $channelLabel,
    'channelColor'   => $channelColor,
    'chatUrl'        => $chatUrl,
    'mapsUrl'        => $mapsUrl,
    'currency'       => $symPrefix,
    'currencySymbol' => $sym,
    'currencyCode'   => $currencyCode,
    'logo'           => $logoUrl,
    'services'       => $services,
    'table'          => $table,
    'reviewsEnabled' => $reviewsEnabled,
    'promo'          => ['active' => $promoActive, 'text' => $promoText],
    'menuPreference' => $menuPreference,
    'ads'            => $ads,
    'categories'     => $catsJs,
    'items'          => $itemsJs,
    'reviews'        => $reviewsData['list'],
    'rating'         => [
        'avg'   => (float)$reviewsData['rating']['avg'],
        'count' => (int)$reviewsData['rating']['count'],
        'dist'  => $reviewsData['rating']['dist'],
    ],
    'L'              => $Ljs,
    'autoLoad'       => $autoLoad,
    'signature'      => $menuSignature,
];
$menuJson = json_encode(
    $payload,
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
) ?: '{}';

$ic = static function (string $name, int $size = 18): string {
    $paths = [
        'pin'      => '<path d="M12 21s7-5.6 7-11a7 7 0 10-14 0c0 5.4 7 11 7 11z"/><circle cx="12" cy="10" r="2.6"/>',
        'search'   => '<circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/>',
        'x'        => '<path d="M6 6l12 12M18 6L6 18"/>',
        'menu'     => '<path d="M4 7h16M4 12h16M4 17h10"/>',
        'cart'     => '<path d="M6 7h12l1.2 13H4.8L6 7z"/><path d="M9 7a3 3 0 016 0"/>',
        'info'     => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>',
        'dine_in'  => '<path d="M6 3v6a2 2 0 004 0V3M8 3v18M17 3c-1.5 1.2-2 3-2 5.5s.7 3.5 2 3.5v9"/>',
        'takeaway' => '<path d="M6 7h12l1 13H5L6 7z"/><path d="M9 7a3 3 0 016 0"/>',
        'delivery' => '<path d="M3 16V8h10v8M13 10h4l3 3v3"/><circle cx="6.5" cy="17" r="2"/><circle cx="17.5" cy="17" r="2"/>',
    ];
    $p = $paths[$name] ?? '';
    return '<svg class="ic" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
};
?>
<!DOCTYPE html>
<html lang="<?= $e($lang) ?>" dir="<?= $e($dir) ?>" prefix="og: https://ogp.me/ns#">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= $e($metaTitle) ?></title>
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <meta name="description" content="<?= $e($metaDescription) ?>">
    <meta name="keywords" content="<?= $e($restaurant['name']) ?>, menu, <?= $e($restaurantType) ?>, food, order online, digital menu, QR code menu, DearMenu, <?= $e($restaurant['address']) ?>">
    <meta name="author" content="DearMenu">
    <meta name="robots" content="index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1">
    <link rel="canonical" href="<?= $e($canonicalUrl) ?>">

    <meta property="og:type" content="restaurant">
    <meta property="og:url" content="<?= $e($canonicalUrl) ?>">
    <meta property="og:title" content="<?= $e($metaTitle) ?>">
    <meta property="og:description" content="<?= $e($metaDescription) ?>">
    <meta property="og:image" content="<?= $e($ogImage) ?>">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="<?= $e($metaTitle) ?>">
    <meta property="og:site_name" content="DearMenu">
    <meta property="og:locale" content="<?= $e($ogLocale) ?>">
    <meta property="restaurant:contact_phone" content="<?= $e($phoneRaw) ?>">
    <meta property="restaurant:street_address" content="<?= $e($restaurant['address']) ?>">

    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= $e($metaTitle) ?>">
    <meta name="twitter:description" content="<?= $e($metaDescription) ?>">
    <meta name="twitter:image" content="<?= $e($ogImage) ?>">
    <meta name="twitter:image:alt" content="<?= $e($metaTitle) ?>">
    <meta name="twitter:site" content="@DearMenu">

    <meta name="theme-color" content="<?= $e($theme) ?>">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="<?= $e($metaTitle) ?>">
    <link rel="manifest" href="/manifest.json">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hanken+Grotesk:wght@400;500;600;700;800&family=Instrument+Serif:ital@0;1&display=swap" rel="stylesheet">

    <script type="application/ld+json"><?= json_encode($jsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>

    <style>
        :root {
            --accent: <?= $theme ?>;
            --accent-dark: <?= $themeDark ?>;
            --soft: <?= $themeSoft ?>;
            --soft-text: <?= $themeSoftText ?>;
            --channel: <?= $channelColor ?>;
            --ink: #1c1917;
            --muted: #8a8178;
            --line: #eee9e3;
            --paper: #fdfbf8;
            --card: #ffffff;
            --serif: 'Instrument Serif', Georgia, 'Times New Roman', serif;
            --sans: 'Hanken Grotesk', system-ui, -apple-system, 'Segoe UI', sans-serif;
            --shadow: 0 1px 2px rgba(28,25,23,.04), 0 8px 24px -12px rgba(28,25,23,.14);
            --safe-b: env(safe-area-inset-bottom, 0px);
            --safe-t: env(safe-area-inset-top, 0px);
            --tabh: 68px;
        }
        *, *::before, *::after { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; height: 100%; }
        html { -webkit-text-size-adjust: 100%; -webkit-tap-highlight-color: transparent; }
        body {
            font-family: var(--sans);
            color: var(--ink);
            background: #f2ede7;
            -webkit-font-smoothing: antialiased;
            text-rendering: optimizeLegibility;
            overflow: hidden;
        }
        button, input, textarea { font-family: inherit; }
        button { -webkit-tap-highlight-color: transparent; }
        img { max-width: 100%; }
        [hidden] { display: none !important; }
        .ic { display: inline-block; vertical-align: middle; flex-shrink: 0; }

        /* ── App shell ── */
        .app {
            position: relative;
            width: 100%;
            max-width: 560px;
            height: 100dvh;
            margin: 0 auto;
            overflow: hidden;
            background: var(--paper);
            isolation: isolate;
        }
        @media (min-width: 640px) {
            body {
                display: flex;
                align-items: center;
                justify-content: center;
                padding: 20px;
                background:
                    radial-gradient(60% 50% at 15% 10%, rgba(114,47,55,.10), transparent 70%),
                    radial-gradient(50% 45% at 85% 90%, rgba(198,139,89,.14), transparent 70%),
                    #efeae4;
            }
            .app {
                height: calc(100dvh - 40px);
                border-radius: 36px;
                box-shadow: 0 50px 120px -40px rgba(28,25,23,.5), 0 0 0 1px rgba(28,25,23,.06);
            }
        }
        .scroll {
            position: absolute;
            inset: 0;
            overflow-y: auto;
            overflow-x: hidden;
            overscroll-behavior: contain;
            -webkit-overflow-scrolling: touch;
            scroll-behavior: smooth;
            padding-bottom: calc(var(--tabh) + var(--safe-b) + 104px);
        }

        /* ── Hero ── */
        .hero {
            position: relative;
            overflow: hidden;
            background: linear-gradient(160deg, var(--accent) 0%, var(--accent-dark) 100%);
            color: #fff;
            padding: calc(18px + var(--safe-t)) 22px 58px;
        }
        .hero::before {
            content: '';
            position: absolute;
            inset: 0;
            background:
                radial-gradient(65% 80% at 88% -5%, rgba(255,255,255,.24), transparent 62%),
                radial-gradient(55% 60% at -5% 105%, rgba(0,0,0,.28), transparent 65%);
            pointer-events: none;
        }
        .hero::after {
            content: '';
            position: absolute;
            inset: 0;
            background-image: radial-gradient(rgba(255,255,255,.16) 1px, transparent 1px);
            background-size: 18px 18px;
            -webkit-mask-image: linear-gradient(160deg, #000 0%, transparent 58%);
            mask-image: linear-gradient(160deg, #000 0%, transparent 58%);
            opacity: .7;
            pointer-events: none;
        }
        .hero-mark {
            position: absolute;
            right: -.06em;
            top: -.2em;
            font-family: var(--serif);
            font-size: 290px;
            line-height: 1;
            color: rgba(255,255,255,.07);
            pointer-events: none;
            user-select: none;
            z-index: 0;
        }
        .hero-inner { position: relative; z-index: 1; }
        .hero-top { display: flex; align-items: center; gap: 14px; }
        .logo-tile {
            width: 56px;
            height: 56px;
            flex-shrink: 0;
            border-radius: 18px;
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
            background: rgba(255,255,255,.14);
            border: 1px solid rgba(255,255,255,.24);
            -webkit-backdrop-filter: blur(10px);
            backdrop-filter: blur(10px);
            box-shadow: 0 12px 30px -12px rgba(0,0,0,.45);
            color: #fff;
        }
        .logo-tile img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .logo-tile span { font-family: var(--serif); font-size: 28px; line-height: 1; }
        .logo-tile.xl { width: 76px; height: 76px; border-radius: 24px; margin: 0 auto 12px; }
        .logo-tile.xl span { font-size: 38px; }
        .hero-id { min-width: 0; flex: 1; }
        .eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 5px 10px;
            border-radius: 999px;
            background: rgba(255,255,255,.12);
            border: 1px solid rgba(255,255,255,.16);
            -webkit-backdrop-filter: blur(8px);
            backdrop-filter: blur(8px);
            font-size: 9.5px;
            font-weight: 700;
            letter-spacing: .18em;
            text-transform: uppercase;
            color: rgba(255,255,255,.88);
        }
        .live-dot {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: #84e3a9;
            box-shadow: 0 0 0 3px rgba(132,227,169,.25);
            animation: pulse 2.2s ease-in-out infinite;
        }
        .hero h1 {
            margin: 9px 0 0;
            font-family: var(--serif);
            font-weight: 400;
            font-size: 34px;
            line-height: 1.04;
            letter-spacing: -.01em;
            text-wrap: balance;
        }
        .hero-addr {
            display: flex;
            align-items: flex-start;
            gap: 6px;
            margin: 10px 0 0;
            font-size: 12px;
            line-height: 1.5;
            color: rgba(255,255,255,.74);
        }
        .hero-addr .ic { margin-top: 2px; opacity: .7; }
        .hero-chips { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 14px; }
        .chip-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 11px;
            border-radius: 999px;
            border: 1px solid rgba(255,255,255,.18);
            background: rgba(255,255,255,.13);
            -webkit-backdrop-filter: blur(8px);
            backdrop-filter: blur(8px);
            color: #fff;
            font-size: 11.5px;
            font-weight: 600;
            line-height: 1;
            cursor: pointer;
            transition: background .2s ease, transform .15s ease;
        }
        .chip-btn:active { transform: scale(.96); }
        .chip-btn .ic { opacity: .92; }
        .chip-btn .gold { color: #ffd27a; }
        .order-bar {
            display: flex;
            gap: 4px;
            margin-top: 16px;
            padding: 4px;
            border-radius: 999px;
            background: rgba(255,255,255,.13);
            border: 1px solid rgba(255,255,255,.16);
            -webkit-backdrop-filter: blur(12px);
            backdrop-filter: blur(12px);
        }
        .order-bar button {
            flex: 1;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            min-width: 0;
            height: 38px;
            padding: 0 8px;
            border: 0;
            border-radius: 999px;
            background: transparent;
            color: rgba(255,255,255,.78);
            font-size: 12px;
            font-weight: 600;
            white-space: nowrap;
            cursor: pointer;
            transition: background .22s ease, color .22s ease, box-shadow .22s ease;
        }
        .order-bar button.active {
            background: #fff;
            color: var(--accent-dark);
            box-shadow: 0 8px 20px -8px rgba(0,0,0,.4);
        }
        .order-bar button:disabled { cursor: default; }
        .order-bar.locked button:not(.active) { display: none; }
        .order-bar .ic { width: 15px; height: 15px; }
        .search {
            display: flex;
            align-items: center;
            gap: 10px;
            height: 48px;
            margin-top: 14px;
            padding: 0 7px 0 15px;
            border-radius: 999px;
            background: #fff;
            color: var(--ink);
            box-shadow: 0 14px 32px -14px rgba(0,0,0,.4);
        }
        .search > .ic { color: var(--muted); }
        .search input {
            flex: 1;
            min-width: 0;
            height: 100%;
            border: 0;
            outline: none;
            background: transparent;
            color: var(--ink);
            font-size: 14px;
            font-weight: 500;
        }
        .search input::placeholder { color: #aaa198; font-weight: 400; }
        .search input::-webkit-search-cancel-button { -webkit-appearance: none; appearance: none; }
        .search-clear {
            display: none;
            align-items: center;
            justify-content: center;
            width: 34px;
            height: 34px;
            flex-shrink: 0;
            border: 0;
            border-radius: 50%;
            background: var(--soft);
            color: var(--accent-dark);
            cursor: pointer;
        }
        .search.has-val .search-clear { display: inline-flex; }
        .search.sm {
            display: flex;
            height: 42px;
            margin: 0;
            flex: 1;
            border: 1px solid var(--line);
            box-shadow: var(--shadow);
        }
        .hero-banner { position: relative; z-index: 1; padding: 14px 22px 0; }

        /* ── Banner carousel ── */
        .banner-track {
            display: flex;
            gap: 10px;
            overflow-x: auto;
            scroll-snap-type: x mandatory;
            scrollbar-width: none;
            -ms-overflow-style: none;
            border-radius: 22px;
        }
        .banner-track::-webkit-scrollbar { display: none; }
        .bslide {
            position: relative;
            flex: 0 0 100%;
            height: 134px;
            display: flex;
            align-items: stretch;
            overflow: hidden;
            border-radius: 22px;
            background: #241b17;
            color: #fff;
            text-decoration: none;
            scroll-snap-align: start;
            border: 0;
            font: inherit;
            text-align: left;
        }
        .b-img { background-size: cover; background-position: center; }
        .bshade {
            position: absolute;
            inset: 0;
            background: linear-gradient(90deg, rgba(14,10,8,.86) 0%, rgba(14,10,8,.42) 62%, rgba(14,10,8,.08) 100%);
        }
        .bcontent {
            position: relative;
            z-index: 1;
            display: flex;
            flex-direction: column;
            justify-content: center;
            gap: 4px;
            max-width: 80%;
            padding: 16px 18px;
        }
        .beyebrow {
            font-size: 9.5px;
            font-weight: 700;
            letter-spacing: .16em;
            text-transform: uppercase;
            color: rgba(255,255,255,.72);
        }
        .bslide h3 {
            margin: 0;
            font-family: var(--serif);
            font-weight: 400;
            font-size: 23px;
            line-height: 1.08;
            letter-spacing: -.01em;
            text-wrap: balance;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }
        .btxt {
            font-size: 11.5px;
            line-height: 1.45;
            color: rgba(255,255,255,.78);
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }
        .bfine { font-size: 10px; letter-spacing: .03em; color: rgba(255,255,255,.55); }
        .b-abtn {
            align-self: flex-start;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            margin-top: 4px;
            padding: 7px 12px;
            border-radius: 999px;
            background: #fff;
            color: var(--ink);
            font-size: 11px;
            font-weight: 800;
        }
        .b-promo { background: linear-gradient(135deg, #241b17 0%, #4b332a 100%); }
        .b-promo-art {
            position: absolute;
            right: -4px;
            bottom: -38px;
            font-family: var(--serif);
            font-size: 156px;
            line-height: 1;
            color: rgba(255,255,255,.09);
            pointer-events: none;
        }
        .b-spot {
            background: linear-gradient(135deg, var(--soft) 0%, #fff 100%);
            color: var(--ink);
            cursor: pointer;
        }
        .b-spot .beyebrow { color: var(--accent); }
        .b-spot .bcontent { max-width: 58%; }
        .bprice { font-size: 13px; font-weight: 800; color: var(--accent-dark); }
        .bspot-img {
            position: absolute;
            right: 14px;
            top: 50%;
            transform: translateY(-50%);
            width: 96px;
            height: 96px;
            border-radius: 50%;
            overflow: hidden;
            border: 3px solid #fff;
            background: var(--soft);
            box-shadow: var(--shadow);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--soft-text);
        }
        .bspot-img img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .b-chat { background: var(--channel); background-image: linear-gradient(135deg, rgba(255,255,255,.18), rgba(0,0,0,.24)); }
        .bchat-ic {
            position: absolute;
            right: 16px;
            top: 50%;
            transform: translateY(-50%);
            width: 64px;
            height: 64px;
            border-radius: 22px;
            background: rgba(255,255,255,.16);
            display: flex;
            align-items: center;
            justify-content: center;
            -webkit-backdrop-filter: blur(6px);
            backdrop-filter: blur(6px);
        }
        .bdots { display: flex; justify-content: center; gap: 5px; margin-top: 10px; }
        .bdot {
            width: 5px;
            height: 5px;
            padding: 0;
            border: 0;
            border-radius: 99px;
            background: rgba(255,255,255,.38);
            cursor: pointer;
            transition: width .25s ease, background .25s ease;
        }
        .bdot.on { width: 18px; background: #fff; }

        /* ── Sheet body ── */
        .sheet {
            position: relative;
            z-index: 2;
            margin-top: -28px;
            padding-top: 6px;
            min-height: 55vh;
            border-radius: 28px 28px 0 0;
            background: var(--paper);
            box-shadow: 0 -14px 34px -22px rgba(0,0,0,.35);
        }
        .grab { width: 38px; height: 4px; margin: 6px auto 10px; border-radius: 99px; background: #ded7cf; }
        .filters {
            display: flex;
            gap: 8px;
            padding: 2px 20px 12px;
            overflow-x: auto;
            scrollbar-width: none;
        }
        .filters::-webkit-scrollbar { display: none; }
        .fchip {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            flex-shrink: 0;
            padding: 8px 13px;
            border-radius: 999px;
            border: 1px solid var(--line);
            background: #fff;
            color: #5b534b;
            font-size: 12px;
            font-weight: 600;
            line-height: 1;
            white-space: nowrap;
            cursor: pointer;
            transition: background .2s ease, color .2s ease, border-color .2s ease;
        }
        .fchip.on { background: var(--ink); border-color: var(--ink); color: #fff; }
        .fchip .ic { color: #e2a13a; }
        .diet {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 14px;
            height: 14px;
            flex-shrink: 0;
            border: 1.5px solid currentColor;
            border-radius: 3.5px;
        }
        .diet.veg { color: #1a8a4a; }
        .diet.nonveg { color: #a3502e; }
        .diet i { width: 6px; height: 6px; border-radius: 50%; background: currentColor; }
        .diet.nonveg i {
            width: 0;
            height: 0;
            border-radius: 0;
            background: none;
            border-left: 4px solid transparent;
            border-right: 4px solid transparent;
            border-bottom: 7px solid currentColor;
        }
        .fchip.on .diet.veg { color: #8ff0b6; }
        .fchip.on .diet.nonveg { color: #ffb894; }

        .sec {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 10px;
            padding: 10px 20px 12px;
        }
        .sec.sm { padding-top: 4px; padding-bottom: 12px; }
        .kicker {
            margin: 0 0 4px;
            font-size: 9.5px;
            font-weight: 700;
            letter-spacing: .16em;
            text-transform: uppercase;
            color: var(--accent);
        }
        .sec h2 {
            margin: 0;
            font-family: var(--serif);
            font-weight: 400;
            font-size: 25px;
            line-height: 1.08;
            letter-spacing: -.01em;
        }
        .sec.sm h2 { font-size: 21px; }
        .sec p { margin: 4px 0 0; font-size: 12px; line-height: 1.45; color: var(--muted); }

        .explore {
            display: flex;
            gap: 16px;
            padding: 2px 20px 16px;
            overflow-x: auto;
            scrollbar-width: none;
        }
        .explore::-webkit-scrollbar { display: none; }
        .ex {
            flex: 0 0 auto;
            width: 70px;
            padding: 0;
            border: 0;
            background: none;
            color: inherit;
            font: inherit;
            text-align: center;
            cursor: pointer;
        }
        .ex-ring {
            width: 64px;
            height: 64px;
            margin: 0 auto;
            padding: 3px;
            border-radius: 50%;
            background: conic-gradient(from 210deg, var(--accent), var(--soft) 55%, var(--accent));
            display: flex;
            align-items: center;
            justify-content: center;
            transition: transform .18s ease;
        }
        .ex:active .ex-ring { transform: scale(.94); }
        .ex-img {
            width: 100%;
            height: 100%;
            border-radius: 50%;
            overflow: hidden;
            border: 2px solid var(--paper);
            background: var(--soft);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--soft-text);
            font-family: var(--serif);
            font-size: 22px;
            line-height: 1;
        }
        .ex-img img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .ex-name {
            margin-top: 7px;
            font-size: 11px;
            font-weight: 600;
            line-height: 1.25;
            color: #4a433c;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }
        .rule {
            height: 1px;
            margin: 6px 20px 4px;
            background: linear-gradient(90deg, transparent, var(--line) 12%, var(--line) 88%, transparent);
        }

        /* ── Category + dish rows ── */
        .cat { padding-top: 6px; }
        .cat-head {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            gap: 10px;
            padding: 14px 20px 4px;
            scroll-margin-top: 70px;
        }
        .cat-head h2 {
            margin: 0;
            font-family: var(--serif);
            font-weight: 400;
            font-size: 23px;
            line-height: 1.1;
            letter-spacing: -.01em;
        }
        .cat-count {
            flex-shrink: 0;
            padding: 3px 9px;
            border-radius: 999px;
            border: 1px solid var(--line);
            background: #fff;
            font-size: 10.5px;
            font-weight: 600;
            color: var(--muted);
            white-space: nowrap;
        }
        .dish {
            display: flex;
            gap: 14px;
            padding: 14px 20px;
            border-bottom: 1px solid rgba(238,233,227,.75);
            animation: rise .5s cubic-bezier(.22,1,.36,1) both;
            cursor: pointer;
            transition: background .15s ease;
            -webkit-tap-highlight-color: transparent;
        }
        .dish:last-child { border-bottom: 0; }
        .dish:active { background: rgba(28,25,23,.035); }
        @media (hover: hover) {
            .dish:hover { background: rgba(28,25,23,.022); }
        }
        .dish-info { flex: 1; min-width: 0; display: flex; flex-direction: column; min-height: 112px; }
        .dish-top { display: flex; align-items: flex-start; gap: 7px; }
        .dish-top .diet { margin-top: 3px; }
        .dish-name-wrap { min-width: 0; flex: 1; }
        .dish h3 {
            margin: 0;
            font-family: var(--sans);
            font-size: 15px;
            font-weight: 700;
            line-height: 1.3;
            letter-spacing: -.01em;
            color: var(--ink);
        }
        .dish-portion {
            margin: 3px 0 0;
            font-size: 10.5px;
            font-weight: 700;
            line-height: 1.35;
            letter-spacing: .015em;
            color: var(--accent);
        }
        .dish-price {
            display: flex;
            align-items: baseline;
            gap: 4px;
            margin-top: 5px;
            font-size: 14px;
            font-weight: 700;
            color: var(--ink);
        }
        .onwards { font-size: 10.5px; font-weight: 500; color: var(--muted); }
        .dish-desc {
            margin: 5px 0 0;
            font-size: 12px;
            line-height: 1.5;
            color: var(--muted);
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }
        .dish-pick {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            margin-top: 6px;
            font-size: 9.5px;
            font-weight: 700;
            letter-spacing: .05em;
            text-transform: uppercase;
            color: #b0761c;
        }
        .dish-pick .ic { width: 11px; height: 11px; }
        .dish-picks { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 10px; }
        .dish-picks .dish-pick { margin-top: 0; }
        .dish-pick.rec { color: #9a5b00; }
        .dish-more {
            align-self: flex-start;
            display: inline-flex;
            align-items: center;
            gap: 2px;
            margin-top: auto;
            padding: 7px 0 0;
            border: 0;
            background: none;
            font-size: 11.5px;
            font-weight: 700;
            color: var(--accent-dark);
            cursor: pointer;
        }
        .dish-pic { position: relative; width: 136px; flex-shrink: 0; }
        .pic-media {
            position: relative;
            height: 112px;
            overflow: hidden;
            border-radius: 18px;
            background: linear-gradient(145deg, var(--soft), #f1ece6);
            box-shadow: var(--shadow);
        }
        .pic-media img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .pic-ph {
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--soft-text);
            opacity: .5;
        }
        .ribbon {
            position: absolute;
            top: 8px;
            left: 8px;
            z-index: 2;
            display: inline-flex;
            align-items: center;
            gap: 3px;
            padding: 4px 7px;
            border-radius: 999px;
            background: linear-gradient(135deg, #f6c76b, #e8a33a);
            color: #4a2c05;
            font-size: 8px;
            font-weight: 800;
            letter-spacing: .06em;
            text-transform: uppercase;
            line-height: 1;
            box-shadow: 0 4px 10px -3px rgba(180,120,10,.5);
            white-space: nowrap;
        }
        .pic-btn {
            position: absolute;
            inset: 0;
            z-index: 1;
            border: 0;
            padding: 0;
            background: transparent;
            cursor: pointer;
        }
        .add-wrap {
            display: flex;
            align-items: center;
            margin-top: 10px;
        }
        .add {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
            min-width: 88px;
            height: 34px;
            padding: 0 14px;
            border-radius: 11px;
            border: 0;
            background: var(--accent);
            color: #fff;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: .05em;
            text-transform: uppercase;
            line-height: 1;
            white-space: nowrap;
            cursor: pointer;
            box-shadow: 0 8px 16px -10px var(--accent);
            transition: transform .15s ease, background .15s ease, box-shadow .15s ease;
        }
        .add:hover { background: var(--accent-dark); }
        .add:active { transform: scale(.95); }
        .stepper {
            display: inline-flex;
            align-items: center;
            height: 34px;
            overflow: hidden;
            border-radius: 11px;
            background: #fff;
            box-shadow: 0 6px 18px -6px rgba(28,25,23,.4), 0 0 0 1px rgba(28,25,23,.05);
            cursor: default;
        }
        .add-wrap .stepper {
            background: var(--soft);
            box-shadow: inset 0 0 0 1px rgba(28,25,23,.07);
        }
        .add-wrap .stepper button { color: var(--accent-dark); }
        .stepper button {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 32px;
            height: 34px;
            border: 0;
            background: transparent;
            color: var(--accent-dark);
            font-size: 17px;
            font-weight: 600;
            line-height: 1;
            cursor: pointer;
        }
        .stepper button:active { background: var(--soft); }
        .stepper span {
            min-width: 22px;
            text-align: center;
            font-size: 12.5px;
            font-weight: 800;
            color: var(--accent-dark);
        }
        .stepper.lg { height: 46px; border-radius: 15px; flex-shrink: 0; }
        .stepper.lg button { width: 42px; height: 46px; font-size: 20px; }
        .stepper.lg span { min-width: 26px; font-size: 14px; }

        .empty { padding: 44px 26px; text-align: center; }
        .empty-ic {
            width: 64px;
            height: 64px;
            margin: 0 auto 14px;
            border-radius: 22px;
            background: var(--soft);
            color: var(--soft-text);
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .empty h3 {
            margin: 0;
            font-family: var(--serif);
            font-weight: 400;
            font-size: 23px;
            line-height: 1.15;
        }
        .empty p { margin: 6px 0 0; font-size: 12.5px; line-height: 1.5; color: var(--muted); }
        .empty .btn { margin: 16px auto 0; width: auto; min-height: 42px; padding: 0 20px; font-size: 12.5px; }

        /* ── Reviews card ── */
        .rev-card {
            margin: 22px 16px 6px;
            padding: 20px;
            border-radius: 24px;
            border: 1px solid var(--line);
            background: #fff;
            box-shadow: var(--shadow);
        }
        .rev-title {
            margin: 0;
            font-family: var(--serif);
            font-weight: 400;
            font-size: 24px;
            line-height: 1.1;
        }
        .rev-sum { display: flex; align-items: center; gap: 16px; margin-top: 12px; }
        .rev-avg {
            font-family: var(--serif);
            font-size: 46px;
            line-height: .9;
            letter-spacing: -.02em;
            color: var(--ink);
        }
        .rev-sum-meta { flex: 1; min-width: 0; }
        .rev-count { margin-top: 4px; font-size: 11.5px; color: var(--muted); }
        .stars { display: inline-flex; gap: 2px; }
        .star-ic { display: inline-flex; color: #e4ddd5; }
        .star-ic svg { width: 14px; height: 14px; display: block; }
        .star-ic.on { color: #e8a33a; }
        .stars.lg .star-ic svg { width: 16px; height: 16px; }
        .bars { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 4px; }
        .bar-row { display: flex; align-items: center; gap: 7px; font-size: 10px; font-weight: 600; color: var(--muted); }
        .bar { flex: 1; height: 5px; border-radius: 99px; background: var(--line); overflow: hidden; }
        .bar i { display: block; height: 100%; border-radius: 99px; background: #e8a33a; }
        .rev-mini {
            display: flex;
            gap: 10px;
            padding: 12px 0;
            border-top: 1px solid var(--line);
            margin-top: 14px;
        }
        .rev-mini:first-of-type { margin-top: 16px; }
        .rev-avatar {
            width: 34px;
            height: 34px;
            flex-shrink: 0;
            border-radius: 50%;
            background: var(--soft);
            color: var(--soft-text);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 13px;
            font-weight: 800;
        }
        .rev-body { flex: 1; min-width: 0; }
        .rev-top { display: flex; align-items: baseline; justify-content: space-between; gap: 8px; }
        .rev-name { font-size: 12.5px; font-weight: 700; color: var(--ink); }
        .rev-date { font-size: 10.5px; color: var(--muted); white-space: nowrap; }
        .rev-text { margin: 5px 0 0; font-size: 12.5px; line-height: 1.55; color: #5b534b; }
        .rev-card .btn.soft { margin-top: 14px; min-height: 42px; font-size: 12.5px; }
        .rate-box { margin-top: 18px; padding-top: 18px; border-top: 1px solid var(--line); }
        .rate-title {
            margin: 0;
            font-family: var(--serif);
            font-weight: 400;
            font-size: 21px;
            line-height: 1.15;
        }
        .rate-q { margin: 4px 0 0; font-size: 12px; color: var(--muted); }
        .starpick { display: flex; gap: 2px; margin: 10px 0 2px -4px; }
        .starpick button {
            display: inline-flex;
            padding: 4px;
            border: 0;
            background: none;
            color: #ddd5cc;
            cursor: pointer;
            transition: transform .15s ease, color .15s ease;
        }
        .starpick button:active { transform: scale(.9); }
        .starpick button svg { width: 30px; height: 30px; display: block; }
        .starpick button.on { color: #e8a33a; }
        .rate-word { min-height: 17px; font-size: 11.5px; font-weight: 700; color: #b0761c; }
        .rate-fields { display: flex; flex-direction: column; gap: 10px; margin-top: 10px; }
        .rate-done {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-top: 14px;
            padding: 14px;
            border-radius: 18px;
            background: var(--soft);
        }
        .rate-done .tick-sm {
            width: 38px;
            height: 38px;
            flex-shrink: 0;
            border-radius: 50%;
            background: #fff;
            color: var(--accent-dark);
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .rate-done b { display: block; font-size: 13px; }
        .rate-done small { display: block; margin-top: 2px; font-size: 11.5px; line-height: 1.4; color: var(--muted); }

        /* ── Form controls ── */
        .field { display: flex; flex-direction: column; gap: 5px; }
        .field label {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            gap: 8px;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: .02em;
            color: #5b534b;
        }
        .field label small { font-weight: 500; color: #b3aba2; letter-spacing: 0; }
        .input {
            width: 100%;
            padding: 11px 13px;
            border-radius: 14px;
            border: 1px solid var(--line);
            background: #fff;
            color: var(--ink);
            font-size: 13.5px;
            font-weight: 500;
            line-height: 1.4;
            outline: none;
            transition: border-color .15s ease, box-shadow .15s ease;
        }
        .input::placeholder { color: #b3aba2; font-weight: 400; }
        .input:focus { border-color: var(--accent); box-shadow: 0 0 0 3px var(--soft); }
        .req { color: #c0392b; }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            width: 100%;
            min-height: 48px;
            padding: 0 18px;
            border: 0;
            border-radius: 16px;
            background: var(--accent);
            color: #fff;
            font-size: 14px;
            font-weight: 700;
            line-height: 1.2;
            text-decoration: none;
            cursor: pointer;
            box-shadow: 0 14px 28px -14px var(--accent);
            transition: transform .15s ease, filter .15s ease, opacity .15s ease;
        }
        .btn:active { transform: scale(.985); }
        .btn:disabled { opacity: .65; cursor: default; }
        .btn.channel { background: var(--channel); box-shadow: 0 14px 28px -14px var(--channel); }
        .btn.ghost { background: #fff; color: var(--ink); border: 1px solid var(--line); box-shadow: none; }
        .btn.soft { background: var(--soft); color: var(--accent-dark); box-shadow: none; }
        .btn.sm { min-height: 42px; font-size: 12.5px; border-radius: 14px; }

        /* ── Footer ── */
        .foot { padding: 14px 20px 26px; text-align: center; color: var(--muted); font-size: 11px; }
        .foot strong {
            display: block;
            margin-bottom: 3px;
            font-family: var(--serif);
            font-weight: 400;
            font-size: 17px;
            letter-spacing: .01em;
            color: #5b534b;
        }

        /* ── Sticky search ── */
        .sticky {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            z-index: 25;
            display: flex;
            align-items: center;
            gap: 8px;
            padding: calc(10px + var(--safe-t)) 16px 10px;
            background: rgba(253,251,248,.93);
            -webkit-backdrop-filter: blur(16px);
            backdrop-filter: blur(16px);
            border-bottom: 1px solid var(--line);
            transform: translateY(-110%);
            transition: transform .32s cubic-bezier(.22,1,.36,1);
            pointer-events: none;
        }
        .sticky.show { transform: none; pointer-events: auto; }
        .sticky .fchip { height: 42px; padding: 0 12px; }

        /* ── Dock (FAB + cart bar) ── */
        .dock {
            position: absolute;
            left: 0;
            right: 0;
            bottom: calc(var(--tabh) + var(--safe-b) + 12px);
            z-index: 26;
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 10px;
            padding: 0 16px;
            pointer-events: none;
        }
        .dock > * { pointer-events: auto; }
        .fab {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            height: 46px;
            padding: 0 16px;
            border: 0;
            border-radius: 999px;
            background: var(--ink);
            color: #fff;
            font-size: 12.5px;
            font-weight: 700;
            cursor: pointer;
            box-shadow: 0 16px 32px -12px rgba(28,25,23,.55);
            animation: rise .3s cubic-bezier(.22,1,.36,1) both;
        }
        .cartbar {
            flex: 1;
            min-width: 0;
            display: flex;
            align-items: center;
            gap: 10px;
            height: 54px;
            padding: 0 10px 0 9px;
            border: 0;
            border-radius: 999px;
            background: var(--ink);
            color: #fff;
            text-align: left;
            cursor: pointer;
            box-shadow: 0 18px 38px -14px rgba(28,25,23,.6);
            animation: rise .3s cubic-bezier(.22,1,.36,1) both;
        }
        .cartbar-ic {
            width: 38px;
            height: 38px;
            flex-shrink: 0;
            border-radius: 50%;
            background: var(--accent);
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .cartbar-txt { flex: 1; min-width: 0; display: flex; flex-direction: column; line-height: 1.15; }
        .cartbar-txt small {
            font-size: 8.5px;
            font-weight: 700;
            letter-spacing: .12em;
            text-transform: uppercase;
            color: rgba(255,255,255,.6);
        }
        .cartbar-txt b { font-size: 14px; font-weight: 800; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .cartbar-go {
            width: 34px;
            height: 34px;
            flex-shrink: 0;
            border-radius: 50%;
            background: rgba(255,255,255,.14);
            display: flex;
            align-items: center;
            justify-content: center;
        }

        /* ── Tab bar ── */
        .tabbar {
            position: absolute;
            left: 0;
            right: 0;
            bottom: 0;
            z-index: 28;
            display: flex;
            align-items: stretch;
            height: calc(var(--tabh) + var(--safe-b));
            padding: 4px 10px var(--safe-b);
            background: rgba(255,255,255,.94);
            -webkit-backdrop-filter: blur(18px);
            backdrop-filter: blur(18px);
            border-top: 1px solid var(--line);
        }
        .tab-btn {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 3px;
            border: 0;
            background: none;
            color: var(--muted);
            font-size: 10px;
            font-weight: 700;
            letter-spacing: .01em;
            cursor: pointer;
            transition: color .2s ease;
        }
        .tab-btn .ic { width: 21px; height: 21px; }
        .tab-btn.active { color: var(--accent-dark); }
        .tab-ic { position: relative; display: inline-flex; }
        .tab-badge {
            position: absolute;
            top: -5px;
            right: -11px;
            min-width: 17px;
            height: 17px;
            padding: 0 4px;
            border-radius: 999px;
            background: var(--accent);
            color: #fff;
            font-size: 9.5px;
            font-weight: 800;
            line-height: 17px;
            text-align: center;
        }

        /* ── Toast + load pill ── */
        .toast {
            position: absolute;
            left: 50%;
            bottom: calc(var(--tabh) + var(--safe-b) + 86px);
            z-index: 60;
            max-width: calc(100% - 40px);
            padding: 10px 16px;
            border-radius: 999px;
            background: var(--ink);
            color: #fff;
            font-size: 12.5px;
            font-weight: 600;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            box-shadow: 0 16px 32px -10px rgba(0,0,0,.45);
            opacity: 0;
            transform: translate(-50%, 14px);
            pointer-events: none;
            transition: opacity .25s ease, transform .25s ease;
        }
        .toast.show { opacity: 1; transform: translate(-50%, 0); }
        .load-pill {
            position: absolute;
            top: calc(12px + var(--safe-t));
            left: 50%;
            z-index: 70;
            display: none;
            align-items: center;
            gap: 8px;
            padding: 8px 14px;
            border-radius: 999px;
            background: rgba(28,25,23,.88);
            -webkit-backdrop-filter: blur(10px);
            backdrop-filter: blur(10px);
            color: #fff;
            font-size: 11.5px;
            font-weight: 600;
            white-space: nowrap;
            box-shadow: var(--shadow);
            transform: translateX(-50%);
        }
        .load-pill.show { display: inline-flex; }
        .load-pill.bad { background: #7f1d1d; }
        .spin {
            width: 12px;
            height: 12px;
            border-radius: 50%;
            border: 2px solid rgba(255,255,255,.35);
            border-top-color: #fff;
            animation: spin .8s linear infinite;
        }
        .load-pill button {
            border: 0;
            padding: 0;
            background: none;
            color: #fff;
            font-size: 11.5px;
            font-weight: 800;
            text-decoration: underline;
            text-underline-offset: 2px;
            cursor: pointer;
        }

        /* ── Overlay + sheets ── */
        .overlay { position: absolute; inset: 0; z-index: 50; display: none; }
        .overlay.open { display: block; }
        .scrim {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            padding: 0;
            border: 0;
            background: rgba(20,16,14,.48);
            -webkit-backdrop-filter: blur(3px);
            backdrop-filter: blur(3px);
            cursor: default;
            animation: fade .25s ease both;
        }
        .sheet-panel {
            position: absolute;
            left: 0;
            right: 0;
            bottom: 0;
            max-height: 90%;
            overflow-y: auto;
            overscroll-behavior: contain;
            border-radius: 28px 28px 0 0;
            background: var(--paper);
            box-shadow: 0 -24px 60px -24px rgba(0,0,0,.5);
            padding-bottom: calc(14px + var(--safe-b));
            animation: sheetUp .4s cubic-bezier(.22,1,.36,1) both;
            outline: none;
        }
        .sh-head {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
            padding: 20px 20px 0;
        }
        .sh-title {
            margin: 0;
            font-family: var(--serif);
            font-weight: 400;
            font-size: 25px;
            line-height: 1.08;
        }
        .sh-sub { margin: 5px 0 0; font-size: 12px; color: var(--muted); }
        .icon-btn {
            width: 36px;
            height: 36px;
            flex-shrink: 0;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            border: 1px solid var(--line);
            background: #fff;
            color: var(--ink);
            cursor: pointer;
            box-shadow: var(--shadow);
        }
        .sh-body { padding: 14px 20px 0; }
        .ms-list { display: flex; flex-direction: column; gap: 8px; padding: 14px 20px 0; }
        .ms-row {
            display: flex;
            align-items: center;
            gap: 12px;
            width: 100%;
            padding: 8px;
            border-radius: 18px;
            border: 1px solid var(--line);
            background: #fff;
            color: var(--ink);
            font: inherit;
            text-align: left;
            cursor: pointer;
        }
        .ms-thumb {
            width: 50px;
            height: 50px;
            flex-shrink: 0;
            overflow: hidden;
            border-radius: 14px;
            background: var(--soft);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--soft-text);
            font-family: var(--serif);
            font-size: 20px;
        }
        .ms-thumb img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .ms-txt { flex: 1; min-width: 0; }
        .ms-txt b { display: block; font-size: 13.5px; font-weight: 700; line-height: 1.25; }
        .ms-txt small { display: block; margin-top: 2px; font-size: 11px; color: var(--muted); }
        .ms-row > .ic { color: #c9c1b8; }

        /* ── Detail sheet ── */
        .ds-hero {
            position: relative;
            height: 248px;
            overflow: hidden;
            background: linear-gradient(145deg, var(--soft), #efe9e2);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--soft-text);
        }
        .ds-hero img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .ds-hero .ribbon { top: auto; left: 16px; bottom: 16px; font-size: 9px; padding: 5px 9px; }
        .ds-close {
            position: absolute;
            top: 14px;
            right: 14px;
            z-index: 3;
            width: 36px;
            height: 36px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border: 0;
            border-radius: 50%;
            background: rgba(255,255,255,.92);
            -webkit-backdrop-filter: blur(8px);
            backdrop-filter: blur(8px);
            color: var(--ink);
            cursor: pointer;
            box-shadow: var(--shadow);
        }
        .ds-body { padding: 18px 20px 0; }
        .ds-title {
            margin: 0;
            font-family: var(--serif);
            font-weight: 400;
            font-size: 29px;
            line-height: 1.06;
            letter-spacing: -.01em;
        }
        .ds-top { display: flex; align-items: flex-start; gap: 8px; }
        .ds-top .diet { margin-top: 7px; }
        .ds-price {
            display: flex;
            align-items: baseline;
            gap: 5px;
            margin-top: 7px;
            font-size: 17px;
            font-weight: 800;
            color: var(--accent-dark);
        }
        .ds-price .onwards { font-size: 11px; font-weight: 500; }
        .ds-sec { margin-top: 16px; }
        .ds-sec .kicker { margin-bottom: 7px; color: var(--muted); }
        .ds-about { margin: 0; font-size: 13px; line-height: 1.65; color: #5b534b; }
        .chips { display: flex; flex-wrap: wrap; gap: 6px; }
        .chip {
            display: inline-flex;
            padding: 6px 10px;
            border-radius: 999px;
            border: 1px solid var(--line);
            background: #fff;
            font-size: 11.5px;
            font-weight: 600;
            color: #5b534b;
        }
        .chef {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            margin-top: 12px;
            padding: 7px 11px;
            border-radius: 999px;
            background: var(--soft);
            color: var(--soft-text);
            font-size: 11px;
            font-weight: 700;
        }
        .chef .ic { color: #e2a13a; }
        .size-list { display: flex; flex-direction: column; gap: 8px; margin-top: 8px; }
        .size-row {
            display: flex;
            align-items: center;
            gap: 10px;
            width: 100%;
            padding: 13px 15px;
            border-radius: 16px;
            border: 1px solid var(--line);
            background: #fff;
            color: var(--ink);
            font: inherit;
            font-size: 13.5px;
            cursor: pointer;
            text-align: left;
            transition: border-color .15s ease, background .15s ease;
        }
        .size-row.on {
            border-color: var(--accent);
            background: var(--soft);
            box-shadow: inset 0 0 0 1px var(--accent);
        }
        .size-k { flex: 1; font-weight: 700; }
        .size-p { font-weight: 800; color: var(--accent-dark); }
        .sz-radio {
            width: 18px;
            height: 18px;
            flex-shrink: 0;
            border-radius: 50%;
            border: 1.5px solid #cfc7be;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .size-row.on .sz-radio { border-color: var(--accent); }
        .size-row.on .sz-radio::after {
            content: '';
            width: 9px;
            height: 9px;
            border-radius: 50%;
            background: var(--accent);
        }
        .sz-plus {
            width: 28px;
            height: 28px;
            flex-shrink: 0;
            border-radius: 50%;
            background: var(--soft);
            color: var(--accent-dark);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 17px;
            font-weight: 700;
            line-height: 1;
        }
        .sz-head { display: flex; align-items: center; gap: 12px; padding: 20px 20px 0; }
        .sz-thumb {
            width: 54px;
            height: 54px;
            flex-shrink: 0;
            overflow: hidden;
            border-radius: 16px;
            background: var(--soft);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--soft-text);
        }
        .sz-thumb img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .sz-title {
            margin: 0;
            font-family: var(--serif);
            font-weight: 400;
            font-size: 22px;
            line-height: 1.1;
        }
        .ds-foot {
            position: sticky;
            bottom: 0;
            display: flex;
            align-items: center;
            gap: 10px;
            margin-top: 16px;
            padding: 14px 20px calc(10px + var(--safe-b));
            background: linear-gradient(to top, var(--paper) 72%, rgba(253,251,248,0));
        }
        .ds-foot .btn { flex: 1; }

        /* ── Pages (cart / info) ── */
        .page { min-height: 100%; animation: pageIn .32s cubic-bezier(.22,1,.36,1) both; }
        .page-head {
            position: sticky;
            top: 0;
            z-index: 20;
            display: flex;
            align-items: center;
            gap: 12px;
            padding: calc(12px + var(--safe-t)) 16px 12px;
            background: rgba(253,251,248,.93);
            -webkit-backdrop-filter: blur(16px);
            backdrop-filter: blur(16px);
            border-bottom: 1px solid var(--line);
        }
        .page-head-txt { flex: 1; min-width: 0; }
        .page-title {
            margin: 0;
            font-family: var(--serif);
            font-weight: 400;
            font-size: 24px;
            line-height: 1.05;
        }
        .page-sub { margin: 3px 0 0; font-size: 11.5px; color: var(--muted); }
        .clines { padding: 6px 0 2px; }
        .cline {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 11px 16px;
            border-bottom: 1px solid var(--line);
        }
        .cline:last-child { border-bottom: 0; }
        .cthumb {
            width: 58px;
            height: 58px;
            flex-shrink: 0;
            overflow: hidden;
            border-radius: 15px;
            background: var(--soft);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--soft-text);
        }
        .cthumb img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .cinfo { flex: 1; min-width: 0; }
        .cinfo b { display: block; font-size: 13.5px; font-weight: 700; line-height: 1.3; }
        .cinfo small { display: block; margin-top: 3px; font-size: 11px; color: var(--muted); }
        .cprice { margin-top: 4px; font-size: 12.5px; font-weight: 700; color: var(--accent-dark); }
        .card {
            margin: 14px 16px 0;
            padding: 16px;
            border-radius: 22px;
            border: 1px solid var(--line);
            background: #fff;
            box-shadow: var(--shadow);
        }
        .card-title {
            margin: 0 0 12px;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: .15em;
            text-transform: uppercase;
            color: var(--muted);
        }
        .form-grid { display: flex; flex-direction: column; gap: 12px; }
        .seg {
            display: flex;
            gap: 4px;
            margin-bottom: 14px;
            padding: 4px;
            border-radius: 999px;
            background: #f3efe9;
        }
        .seg button {
            flex: 1;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
            height: 38px;
            min-width: 0;
            padding: 0 6px;
            border: 0;
            border-radius: 999px;
            background: transparent;
            color: #6f675f;
            font-size: 12px;
            font-weight: 700;
            white-space: nowrap;
            cursor: pointer;
        }
        .seg button.on { background: #fff; color: var(--accent-dark); box-shadow: var(--shadow); }
        .seg .ic { width: 15px; height: 15px; }
        .tot-row {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            gap: 10px;
            font-size: 13px;
            color: var(--muted);
        }
        .tot-row b { font-size: 22px; font-weight: 800; color: var(--ink); letter-spacing: -.01em; }
        .fine {
            margin: 10px 0 0;
            padding: 0 24px;
            text-align: center;
            font-size: 11px;
            line-height: 1.5;
            color: var(--muted);
        }
        .done { padding: 38px 24px 20px; text-align: center; }
        .done .tick {
            width: 76px;
            height: 76px;
            margin: 0 auto 18px;
            border-radius: 50%;
            background: var(--soft);
            color: var(--accent-dark);
            display: flex;
            align-items: center;
            justify-content: center;
            animation: rise .5s cubic-bezier(.22,1,.36,1) both;
        }
        .done h2 {
            margin: 0;
            font-family: var(--serif);
            font-weight: 400;
            font-size: 27px;
            line-height: 1.1;
            text-wrap: balance;
        }
        .done p { margin: 10px auto 0; max-width: 320px; font-size: 13px; line-height: 1.6; color: var(--muted); }
        .done .btn { margin-top: 20px; }
        .done .btn.ghost { margin-top: 10px; }

        /* ── Info page ── */
        .info-hero {
            position: relative;
            overflow: hidden;
            margin: 14px 16px 0;
            padding: 26px 20px 24px;
            border-radius: 26px;
            background: linear-gradient(160deg, var(--accent) 0%, var(--accent-dark) 100%);
            color: #fff;
            text-align: center;
        }
        .info-hero::before {
            content: '';
            position: absolute;
            inset: 0;
            background: radial-gradient(60% 70% at 85% 0%, rgba(255,255,255,.2), transparent 60%);
            pointer-events: none;
        }
        .info-hero > * { position: relative; z-index: 1; }
        .info-name {
            margin: 0;
            font-family: var(--serif);
            font-weight: 400;
            font-size: 28px;
            line-height: 1.08;
            letter-spacing: -.01em;
            text-wrap: balance;
        }
        .info-meta { display: flex; flex-wrap: wrap; justify-content: center; gap: 6px; margin-top: 10px; }
        .info-pill {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 5px 10px;
            border-radius: 999px;
            background: rgba(255,255,255,.15);
            border: 1px solid rgba(255,255,255,.16);
            font-size: 10.5px;
            font-weight: 700;
            letter-spacing: .04em;
        }
        .info-pill .ic { color: #ffd27a; }
        .info-addr {
            display: flex;
            align-items: flex-start;
            justify-content: center;
            gap: 5px;
            margin: 12px auto 0;
            max-width: 290px;
            font-size: 12px;
            line-height: 1.5;
            color: rgba(255,255,255,.78);
        }
        .info-addr .ic { margin-top: 2px; opacity: .7; }
        .qa { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; margin: 14px 16px 0; }
        .qa.two { grid-template-columns: repeat(2, 1fr); }
        .qa a {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 7px;
            padding: 14px 8px;
            border-radius: 20px;
            border: 1px solid var(--line);
            background: #fff;
            color: var(--ink);
            font-size: 11.5px;
            font-weight: 700;
            text-decoration: none;
            box-shadow: var(--shadow);
        }
        .qa-ic {
            width: 38px;
            height: 38px;
            border-radius: 13px;
            background: var(--soft);
            color: var(--accent-dark);
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .irow {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            padding: 11px 0;
            border-bottom: 1px solid var(--line);
        }
        .irow:last-child { border-bottom: 0; padding-bottom: 0; }
        .irow:first-child { padding-top: 0; }
        .iic {
            width: 34px;
            height: 34px;
            flex-shrink: 0;
            border-radius: 11px;
            background: var(--soft);
            color: var(--accent-dark);
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .itxt { flex: 1; min-width: 0; }
        .itxt small {
            display: block;
            font-size: 9.5px;
            font-weight: 700;
            letter-spacing: .12em;
            text-transform: uppercase;
            color: var(--muted);
        }
        .itxt b {
            display: block;
            margin-top: 2px;
            font-size: 13px;
            font-weight: 600;
            line-height: 1.45;
            color: var(--ink);
            overflow-wrap: anywhere;
        }
        .itxt a { color: var(--accent-dark); text-decoration: none; font-weight: 700; }
        .promo-card {
            display: flex;
            align-items: center;
            gap: 12px;
            margin: 14px 16px 0;
            padding: 15px 16px;
            border-radius: 22px;
            background: var(--soft);
            border: 1px solid rgba(28,25,23,.04);
        }
        .promo-card .iic { background: #fff; }
        .promo-card .kicker { color: var(--soft-text); }
        .promo-card b { display: block; font-size: 13px; font-weight: 700; line-height: 1.4; color: var(--accent-dark); }
        .promo-card small { display: block; margin-top: 2px; font-size: 10.5px; color: var(--soft-text); opacity: .8; }
        .rev-mini-card { text-align: left; }
        .rev-mini-card .rev-sum { margin-top: 0; }
        .rev-mini-btns { display: flex; flex-direction: column; gap: 8px; margin-top: 14px; }
        .rev-mini-btns .btn { min-height: 44px; font-size: 12.5px; }

        /* ── RTL + motion ── */
        html[dir="rtl"] .hero-mark { right: auto; left: -.06em; }
        html[dir="rtl"] .dish, html[dir="rtl"] .cline, html[dir="rtl"] .irow { flex-direction: row-reverse; }
        html[dir="rtl"] .dish-info { text-align: right; }
        html[dir="rtl"] .dish-top { flex-direction: row-reverse; }
        html[dir="rtl"] .hero-top, html[dir="rtl"] .rev-mini, html[dir="rtl"] .ms-row, html[dir="rtl"] .sz-head { flex-direction: row-reverse; }
        html[dir="rtl"] .ms-row { text-align: right; }
        html[dir="rtl"] .rev-top { flex-direction: row-reverse; }
        html[dir="rtl"] .bslide { direction: rtl; }
        html[dir="rtl"] .itxt { text-align: right; }

        @keyframes rise {
            from { opacity: 0; transform: translateY(12px); }
            to { opacity: 1; transform: translateY(0); }
        }
        @keyframes fade { from { opacity: 0; } to { opacity: 1; } }
        @keyframes sheetUp {
            from { transform: translateY(100%); }
            to { transform: translateY(0); }
        }
        @keyframes pageIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        @keyframes spin { to { transform: rotate(360deg); } }
        @keyframes pulse {
            0%, 100% { opacity: 1; box-shadow: 0 0 0 3px rgba(132,227,169,.25); }
            50% { opacity: .7; box-shadow: 0 0 0 5px rgba(132,227,169,.08); }
        }
        /* ── Component bindings ── */
        .b-cover { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; display: block; pointer-events: none; }
        .cprice { display: block; }
        .card.clines { padding: 4px 0; }
        .card.clines .cline { padding: 11px 16px; }
        #cartPage > .btn { width: calc(100% - 32px); margin: 14px 16px 0; }
        #reviews .btn.soft.sm { width: 100%; }
        .rev-mini .stars { margin-top: 4px; gap: 1px; }
        .rev-mini .stars .star-ic svg { width: 12px; height: 12px; }
        .rev-sum .rev-count { margin-top: 6px; }
        .rev-mini-card .rev-sum { margin-top: 12px; }
        .sh-body .rev-sum { margin-top: 0; }
        .sh-body > .btn.soft { margin: 14px 0 2px; width: 100%; }
        .info-hero .logo-tile.xl { background: rgba(255,255,255,.16); color: #fff; overflow: hidden; }
        .done .tick .ic { width: 34px; height: 34px; }
        .b-spot .btxt { color: #5b534b; margin-top: 2px; }
        .b-spot .bprice { display: block; margin-top: 2px; }

        /* clean scrollbars everywhere */
        html, body, .scroll, .sheet-panel, .sheet-body {
            scrollbar-width: none;
            -ms-overflow-style: none;
        }
        html::-webkit-scrollbar, body::-webkit-scrollbar, .scroll::-webkit-scrollbar,
        .sheet-panel::-webkit-scrollbar, .sheet-body::-webkit-scrollbar {
            width: 0;
            height: 0;
            display: none;
        }
        html.embed, html.embed body { background: var(--paper); }

        /* Responsive: tablets and large screens */
        @media (min-width: 720px) {
            .app { max-width: 900px; }
            .hero { padding-left: 32px; padding-right: 32px; }
            .hero-banner { padding-left: 32px; padding-right: 32px; }
            .hero-inner > .order-bar,
            .hero-inner > .search { max-width: 520px; }
            .bslide { height: 156px; }
            .filters { padding-left: 32px; padding-right: 32px; }
            .sec { padding-left: 32px; padding-right: 32px; }
            .explore {
                display: grid;
                grid-template-columns: repeat(auto-fill, minmax(88px, 1fr));
                gap: 16px 10px;
                overflow-x: visible;
                padding: 2px 32px 18px;
            }
            .explore .ex { width: auto; justify-self: center; }
            .rule { margin-left: 32px; margin-right: 32px; }
            .cat {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                column-gap: 14px;
                align-items: start;
            }
            .cat-head { grid-column: 1 / -1; padding-left: 32px; padding-right: 32px; }
            .dish {
                min-width: 0;
                padding: 14px 24px;
                border-bottom: 1px solid rgba(238,233,227,.85);
            }
            .dish-pic { width: 124px; }
            .dish h3 { font-size: 16px; }
            .dish-desc { font-size: 12.5px; }
            .foot { padding-left: 32px; padding-right: 32px; }
            .sticky { padding-left: 28px; padding-right: 28px; }
            .sheet-panel { max-width: 720px; margin: 0 auto; }
            .page { max-width: 760px; margin: 0 auto; }
            .dock { padding-left: 28px; padding-right: 28px; }
        }
        @media (min-width: 1200px) {
            body { padding: 24px; }
            .app { max-width: 1120px; height: calc(100dvh - 48px); }
            .cat { grid-template-columns: repeat(3, minmax(0, 1fr)); }
            .hero { padding: calc(26px + var(--safe-t)) 40px 62px; }
            .hero h1 { font-size: 40px; }
            .hero-banner { padding-left: 40px; padding-right: 40px; }
            .filters, .sec, .cat-head { padding-left: 40px; padding-right: 40px; }
            .explore { padding-left: 40px; padding-right: 40px; grid-template-columns: repeat(auto-fill, minmax(96px, 1fr)); }
            .rule { margin-left: 40px; margin-right: 40px; }
            .dish { padding: 15px 28px; }
            .dish-pic { width: 118px; }
            .foot { padding-left: 40px; padding-right: 40px; }
        }

        /* Small phones */
        @media (max-width: 380px) {
            .hero { padding-left: 16px; padding-right: 16px; }
            .hero h1 { font-size: 29px; }
            .hero-banner { padding-left: 16px; padding-right: 16px; }
            .filters { padding-left: 16px; padding-right: 16px; }
            .sec { padding-left: 16px; padding-right: 16px; }
            .explore { padding-left: 16px; padding-right: 16px; gap: 12px; }
            .rule { margin-left: 16px; margin-right: 16px; }
            .cat-head { padding-left: 16px; padding-right: 16px; }
            .dish { padding-left: 16px; padding-right: 16px; gap: 10px; }
            .dish-pic { width: 108px; }
            .dish h3 { font-size: 14px; }
            .foot { padding-left: 16px; padding-right: 16px; }
            .sticky { padding-left: 12px; padding-right: 12px; }
            .sheet, .sheet-panel { border-radius: 24px 24px 0 0; }
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: .001ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: .001ms !important;
                scroll-behavior: auto !important;
            }
        }
    </style>
</head>
<body>
<div class="app" id="app">
    <div class="scroll" id="scroll">
        <div id="menuTab">
            <header class="hero">
                <div class="hero-mark" aria-hidden="true"><?= $e($initial) ?></div>
                <div class="hero-inner">
                    <div class="hero-top">
                        <div class="logo-tile">
                            <?php if ($logoUrl !== ''): ?>
                                <img src="<?= $e($logoUrl) ?>" alt="<?= $e($restaurant['name']) ?>">
                            <?php else: ?>
                                <span><?= $e($initial) ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="hero-id">
                            <div class="eyebrow"><span class="live-dot"></span><?= $e($placeLabel) ?></div>
                            <h1><?= $e($restaurant['name']) ?></h1>
                        </div>
                    </div>
                    <p class="hero-addr">
                        <?= $ic('pin', 14) ?>
                        <span><?= $e($restaurant['address']) ?></span>
                    </p>
                    <div class="hero-chips" id="heroChips"></div>
                    <div class="order-bar<?= $table !== null ? ' locked' : '' ?>" id="orderBar" role="group" aria-label="<?= $e($t('order_type')) ?>">
                        <?php foreach ($activeTypes as $tk): ?>
                            <button type="button"
                                    data-action="ordertype"
                                    data-type="<?= $e($tk) ?>"
                                    class="<?= $tk === $initialType ? 'active' : '' ?>"
                                    aria-pressed="<?= $tk === $initialType ? 'true' : 'false' ?>"
                                    <?= $table !== null ? 'disabled' : '' ?>>
                                <?= $ic($tk, 15) ?>
                                <?= $e($orderTypeLabels[$tk]) ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                    <div class="search" id="searchBox">
                        <?= $ic('search', 18) ?>
                        <input id="search" type="search" placeholder="<?= $e($t('search_placeholder')) ?>" autocomplete="off" enterkeyhint="search" aria-label="<?= $e($t('search_placeholder')) ?>">
                        <button type="button" class="search-clear" id="searchClear" data-action="clear-search" aria-label="<?= $e($t('clear_filters')) ?>"><?= $ic('x', 15) ?></button>
                    </div>
                </div>
                <div class="hero-banner">
                    <div id="banner"></div>
                </div>
            </header>

            <div class="sheet">
                <div class="grab"></div>
                <div id="filters"></div>
                <div id="explore"></div>
                <div id="rec"></div>
                <div id="list"></div>
                <div id="reviews"></div>
                <footer class="foot">
                    <strong>DearMenu</strong>
                    <span><?= $e($t('powered_by')) ?></span>
                </footer>
            </div>
        </div>

        <section id="cartPage" class="page" hidden></section>
        <section id="infoPage" class="page" hidden></section>
    </div>

    <div id="sticky" class="sticky">
        <div class="search sm" id="searchBox2">
            <?= $ic('search', 17) ?>
            <input id="search2" type="search" placeholder="<?= $e($t('search_placeholder')) ?>" autocomplete="off" enterkeyhint="search" aria-label="<?= $e($t('search_placeholder')) ?>">
            <button type="button" class="search-clear" data-action="clear-search" aria-label="<?= $e($t('clear_filters')) ?>"><?= $ic('x', 15) ?></button>
        </div>
        <button type="button" class="fchip" data-action="filter" data-filter="veg">
            <span class="diet veg"><i></i></span><?= $e($t('veg_only')) ?>
        </button>
    </div>

    <div id="dock" class="dock"></div>

    <nav class="tabbar" id="tabbar" aria-label="Primary">
        <button type="button" class="tab-btn active" data-action="tab" data-tab="menu">
            <span class="tab-ic"><?= $ic('menu', 21) ?></span>
            <span><?= $e($t('menu')) ?></span>
        </button>
        <button type="button" class="tab-btn" data-action="tab" data-tab="cart">
            <span class="tab-ic"><?= $ic('cart', 21) ?><span class="tab-badge" id="tabBadge" hidden>0</span></span>
            <span><?= $e($t('cart')) ?></span>
        </button>
        <button type="button" class="tab-btn" data-action="tab" data-tab="info">
            <span class="tab-ic"><?= $ic('info', 21) ?></span>
            <span><?= $e($t('info')) ?></span>
        </button>
    </nav>

    <div id="toast" class="toast" role="status" aria-live="polite"></div>
    <div id="loadStatus" class="load-pill" role="status" aria-live="polite"></div>

    <div id="overlay" class="overlay" aria-hidden="true">
        <button type="button" class="scrim" data-action="close" tabindex="-1" aria-label="<?= $e($t('close')) ?>"></button>
        <div class="sheet-panel" id="sheet" role="dialog" aria-modal="true" tabindex="-1"></div>
    </div>
</div>

<script id="menu-data" type="application/json"><?= $menuJson ?></script>
<script>
(() => {
    'use strict';

    const R = JSON.parse(document.getElementById('menu-data').textContent);
    const IS_EMBED = new URLSearchParams(location.search).has('embed');
    if (IS_EMBED) document.documentElement.classList.add('embed');
    const L = R.L || {};
    const $ = (sel, root) => (root || document).querySelector(sel);
    const $$ = (sel, root) => Array.from((root || document).querySelectorAll(sel));

    const scrollEl = $('#scroll');
    const menuTab = $('#menuTab');
    const cartPage = $('#cartPage');
    const infoPage = $('#infoPage');
    const sheetEl = $('#sheet');
    const overlayEl = $('#overlay');
    const dockEl = $('#dock');
    const toastEl = $('#toast');
    const loadEl = $('#loadStatus');
    const stickyEl = $('#sticky');
    const tabbarEl = $('#tabbar');
    const bannerHost = $('#banner');
    const reviewsEl = $('#reviews');
    const listEl = $('#list');
    const recEl = $('#rec');
    const exploreEl = $('#explore');
    const filtersEl = $('#filters');

    const CART_KEY = 'dearmenu_cart_v1_' + R.slug;
    const MENU_API = '/api/menu';
    const REDUCED = !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);

    const IC = {
        pin: '<path d="M12 21s7-5.6 7-11a7 7 0 10-14 0c0 5.4 7 11 7 11z"/><circle cx="12" cy="10" r="2.6"/>',
        chevron: '<path d="M9 5l7 7-7 7"/>',
        arrow: '<path d="M15 5l-7 7 7 7"/>',
        x: '<path d="M6 6l12 12M18 6L6 18"/>',
        check: '<path d="M5 13l4 4L19 7"/>',
        search: '<circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/>',
        bag: '<path d="M6 7h12l1.2 13H4.8L6 7z"/><path d="M9 7a3 3 0 016 0"/>',
        menu: '<path d="M4 7h16M4 12h16M4 17h10"/>',
        cart: '<path d="M6 7h12l1.2 13H4.8L6 7z"/><path d="M9 7a3 3 0 016 0"/>',
        info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>',
        chat: '<path d="M21 11.5a8.5 8.5 0 01-8.5 8.5H7l-4 3V11.5A8.5 8.5 0 0111.5 3h1A8.5 8.5 0 0121 11.5z"/>',
        phone: '<path d="M5 4h4l2 5-2.5 1.5a12 12 0 006 6L16 14l5 2v4a2 2 0 01-2 2A17 17 0 013 6a2 2 0 012-2z"/>',
        directions: '<path d="M3 11l18-8-8 18-2-8-8-2z"/>',
        dish: '<circle cx="12" cy="12" r="8"/><circle cx="12" cy="12" r="3.5"/>',
        spark: '<path d="M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8L12 3z"/>',
        dine_in: '<path d="M6 3v6a2 2 0 004 0V3M8 3v18M17 3c-1.5 1.2-2 3-2 5.5s.7 3.5 2 3.5v9"/>',
        takeaway: '<path d="M6 7h12l1 13H5L6 7z"/><path d="M9 7a3 3 0 016 0"/>',
        delivery: '<path d="M3 16V8h10v8M13 10h4l3 3v3"/><circle cx="6.5" cy="17" r="2"/><circle cx="17.5" cy="17" r="2"/>',
        table: '<path d="M4 8h16M7 8v12M17 8v12M4 14h16"/>'
    };

    function icon(name, size) {
        const s = size || 18;
        return '<svg class="ic" width="' + s + '" height="' + s + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (IC[name] || '') + '</svg>';
    }

    function starIcon(size, cls) {
        const s = size || 14;
        return '<svg class="ic' + (cls ? ' ' + cls : '') + '" width="' + s + '" height="' + s + '" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2.8l2.8 5.7 6.3.9-4.6 4.5 1.1 6.3L12 17.3 6.4 20.2l1.1-6.3L2.9 9.4l6.3-.9L12 2.8z"/></svg>';
    }

    function esc(value) {
        return String(value == null ? '' : value).replace(/[&<>"']/g, ch => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[ch]));
    }

    function t(key, repl) {
        let s = L[key] != null ? String(L[key]) : key;
        if (repl) {
            Object.keys(repl).forEach(k => { s = s.split('{' + k + '}').join(String(repl[k])); });
        }
        return s;
    }

    function fmt(n) {
        const v = Number(n) || 0;
        const body = Math.abs(Math.abs(v) % 1) < 0.005
            ? Math.round(Math.abs(v)).toLocaleString('en-US')
            : Math.abs(v).toFixed(2);
        return R.currency + (v < 0 ? '-' + body : body);
    }

    const enabledTypes = ['dine_in', 'takeaway', 'delivery'].filter(k => R.services && R.services[k]);
    const hasTable = R.table !== null && R.table !== undefined;

    const state = {
        tab: 'menu',
        q: '',
        veg: 'all',
        best: false,
        rec: false,
        orderType: hasTable ? 'dine_in' : (enabledTypes[0] || 'dine_in'),
        cart: {},
        form: { name: '', note: '', address: '', phone: '' },
        placing: false,
        lastOrder: null,
        sheet: null,
        detail: null,
        ratingPick: 0,
        reviewDone: false,
        reviewBusy: false,
        review: { name: '', comment: '' },
        bannerIdx: 0,
        bannerCount: 0,
        bannerTimer: null,
        toastTimer: null,
        autoLoadInFlight: false,
        autoLoadDone: false
    };

    let catsById = {};

    function rebuildCats() {
        catsById = {};
        (R.categories || []).forEach(c => { catsById[c.id] = c.name; });
    }

    // ── Cart ──────────────────────────────────────
    function itemById(id) {
        const num = Number(id);
        for (let i = 0; i < R.items.length; i++) {
            if (R.items[i].id === num) return R.items[i];
        }
        return null;
    }

    function variantKey(id, size) {
        return size ? id + ':' + size : String(id);
    }

    function sizePrice(it, size) {
        if (size && it.sizes) {
            for (let i = 0; i < it.sizes.length; i++) {
                if (it.sizes[i].key === size) return Number(it.sizes[i].price) || 0;
            }
        }
        return 0;
    }

    function unitPrice(it, size) {
        return size ? sizePrice(it, size) : (Number(it.price) || 0);
    }

    function loadCart() {
        const out = {};
        try {
            const raw = JSON.parse(localStorage.getItem(CART_KEY) || '{}');
            if (!raw || typeof raw !== 'object') return out;
            Object.keys(raw).forEach(k => {
                const line = raw[k];
                if (!line) return;
                const it = itemById(line.id);
                if (!it) return;
                const size = String(line.size || '');
                const sized = !!(it.sizes && it.sizes.length);
                if (sized && sizePrice(it, size) <= 0) return;
                if (!sized && size) return;
                const qty = Math.max(0, Math.min(99, parseInt(line.qty, 10) || 0));
                if (qty <= 0) return;
                out[variantKey(it.id, size)] = { id: it.id, size: size, qty: qty };
            });
        } catch (err) {}
        return out;
    }

    function saveCart() {
        try { localStorage.setItem(CART_KEY, JSON.stringify(state.cart)); } catch (err) {}
    }

    function cartLines() {
        const out = [];
        Object.keys(state.cart).forEach(k => {
            const l = state.cart[k];
            const it = itemById(l.id);
            if (!it) return;
            const size = l.size || '';
            const price = unitPrice(it, size);
            out.push({ key: k, id: it.id, item: it, size: size, qty: l.qty, price: price, total: price * l.qty });
        });
        return out;
    }

    function cartCount() {
        return cartLines().reduce((s, l) => s + l.qty, 0);
    }

    function cartTotal() {
        return cartLines().reduce((s, l) => s + l.total, 0);
    }

    function qtyOfVariant(id, size) {
        const l = state.cart[variantKey(id, size || '')];
        return l ? l.qty : 0;
    }

    function qtyOfDish(it) {
        let n = 0;
        if (it.sizes && it.sizes.length) {
            it.sizes.forEach(s => { n += qtyOfVariant(it.id, s.key); });
        } else {
            n = qtyOfVariant(it.id, '');
        }
        return n;
    }

    function toast(msg) {
        if (!toastEl) return;
        toastEl.textContent = msg;
        toastEl.classList.add('show');
        clearTimeout(state.toastTimer);
        state.toastTimer = setTimeout(() => toastEl.classList.remove('show'), 1900);
    }

    function addVariant(id, size, qty, silent) {
        const it = itemById(id);
        if (!it) return;
        let sz = size || '';
        if (it.sizes && it.sizes.length && !sz) sz = it.sizes[0].key;
        if (sz && unitPrice(it, sz) <= 0) return;
        const key = variantKey(it.id, sz);
        const cur = state.cart[key];
        const was = cur ? cur.qty : 0;
        state.cart[key] = { id: it.id, size: sz, qty: Math.min(99, was + (qty || 1)) };
        saveCart();
        syncCartUI();
        if (!silent && was === 0) toast(t('added_toast', { name: it.name }));
    }

    function changeVariant(key, delta) {
        const l = state.cart[key];
        if (!l) return;
        const q = l.qty + delta;
        if (q <= 0) delete state.cart[key];
        else state.cart[key] = { id: l.id, size: l.size || '', qty: Math.min(99, q) };
        saveCart();
        syncCartUI();
    }

    function incDish(id) {
        const it = itemById(id);
        if (!it) return;
        if (it.sizes && it.sizes.length) addVariant(it.id, it.sizes[0].key, 1, true);
        else addVariant(it.id, '', 1, true);
    }

    function decDish(id) {
        const it = itemById(id);
        if (!it) return;
        if (it.sizes && it.sizes.length) {
            let key = '';
            for (let i = 0; i < it.sizes.length; i++) {
                if (qtyOfVariant(it.id, it.sizes[i].key) > 0) { key = variantKey(it.id, it.sizes[i].key); break; }
            }
            if (key) changeVariant(key, -1);
        } else {
            changeVariant(String(it.id), -1);
        }
    }

    function actionHtml(it) {
        const qty = qtyOfDish(it);
        if (qty > 0) {
            return '<div class="stepper">'
                + '<button type="button" data-action="dec" data-id="' + it.id + '" aria-label="-">−</button>'
                + '<span>' + qty + '</span>'
                + '<button type="button" data-action="inc" data-id="' + it.id + '" aria-label="+">+</button>'
                + '</div>';
        }
        if (it.sizes && it.sizes.length) {
            return '<button type="button" class="add" data-action="open-size" data-id="' + it.id + '">' + esc(t('add')) + '</button>';
        }
        return '<button type="button" class="add" data-action="add" data-id="' + it.id + '">' + esc(t('add')) + '</button>';
    }

    function syncCartUI(opts) {
        opts = opts || {};
        $$('.dish[data-dish-id]').forEach(row => {
            const it = itemById(row.dataset.dishId);
            const wrap = $('.add-wrap', row);
            if (it && wrap) wrap.innerHTML = actionHtml(it);
        });
        renderDock();
        renderTabbar();
        updateDetailFoot();
        if (state.tab === 'cart' && !opts.skipPage) renderCartPage();
    }

    // ── Menu rendering ────────────────────────────
    function isFiltering() {
        return state.q.trim() !== '' || state.veg !== 'all' || !!state.best || !!state.rec;
    }

    function matches(it) {
        if (state.veg === 'veg' && !it.veg) return false;
        if (state.veg === 'nonveg' && it.veg) return false;
        if (state.best && !it.best) return false;
        if (state.rec && !it.rec) return false;
        const q = state.q.trim().toLowerCase();
        if (q) {
            const cat = (catsById[it.cat] || '').toLowerCase();
            const hay = (it.name + ' ' + (it.desc || '') + ' ' + (it.portion || '') + ' ' + cat).toLowerCase();
            if (hay.indexOf(q) === -1) return false;
        }
        return true;
    }

    function filteredCats() {
        const out = [];
        (R.categories || []).forEach(c => {
            const items = R.items.filter(it => it.cat === c.id && matches(it));
            if (items.length) out.push({ id: c.id, name: c.name, items: items });
        });
        return out;
    }

    function emptyHtml(iconName, title, sub, extra) {
        return '<div class="empty"><div class="empty-ic">' + icon(iconName, 26) + '</div>'
            + '<h3>' + esc(title) + '</h3><p>' + esc(sub) + '</p>' + (extra || '') + '</div>';
    }

    function renderChips() {
        const host = $('#heroChips');
        if (!host) return;
        let html = '';
        if (R.reviewsEnabled) {
            const r = R.rating || { avg: 0, count: 0 };
            if (r.count > 0) {
                html += '<button type="button" class="chip-btn" data-action="open-reviews">'
                    + starIcon(13, 'gold') + ' <span class="gold">' + esc(Number(r.avg).toFixed(1)) + '</span> · '
                    + r.count + ' ' + esc(r.count === 1 ? t('review') : t('reviews')) + ' ' + icon('chevron', 12)
                    + '</button>';
            } else {
                html += '<button type="button" class="chip-btn" data-action="rate-now">'
                    + starIcon(13, 'gold') + ' ' + esc(t('new_rate_us')) + '</button>';
            }
        }
        if (hasTable) {
            html += '<span class="chip-btn" style="cursor:default">' + icon('table', 13) + ' ' + esc(t('table')) + ' ' + R.table + '</span>';
        }
        host.innerHTML = html;
    }

    function renderFilters() {
        if (!filtersEl) return;
        const prefNow = R.menuPreference || 'both';
        filtersEl.innerHTML = '<div class="filters">'
            + (prefNow === 'pure_veg' ? '' : '<button type="button" class="fchip' + (state.veg === 'veg' ? ' on' : '') + '" data-action="filter" data-filter="veg"><span class="diet veg"><i></i></span>' + esc(t('veg_only')) + '</button>'
                + '<button type="button" class="fchip' + (state.veg === 'nonveg' ? ' on' : '') + '" data-action="filter" data-filter="nonveg"><span class="diet nonveg"><i></i></span>' + esc(t('non_veg')) + '</button>')
            + '<button type="button" class="fchip' + (state.best ? ' on' : '') + '" data-action="filter" data-filter="best">' + starIcon(12) + esc(t('bestseller')) + '</button>'
            + '<button type="button" class="fchip' + (state.rec ? ' on' : '') + '" data-action="filter" data-filter="rec">' + icon('spark', 12) + esc(t('chef_pick')) + '</button>'
            + '</div>';
        refreshFilterUI();
    }

    function refreshFilterUI() {
        $$('[data-action="filter"]').forEach(b => {
            const f = b.dataset.filter;
            const on = f === 'best' ? !!state.best : (f === 'rec' ? !!state.rec : state.veg === f);
            b.classList.toggle('on', on);
            b.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
    }

    function toggleFilter(f) {
        if (f === 'best') state.best = !state.best;
        else if (f === 'rec') state.rec = !state.rec;
        else if (f === 'veg') state.veg = state.veg === 'veg' ? 'all' : 'veg';
        else if (f === 'nonveg') state.veg = state.veg === 'nonveg' ? 'all' : 'nonveg';
        else return;
        renderFilters();
        renderExplore();
        renderRecommended();
        renderList();
        updateSticky();
    }

    function clearFilters() {
        state.q = '';
        state.veg = 'all';
        state.best = false;
        state.rec = false;
        updateSearchUi();
        renderFilters();
        renderExplore();
        renderRecommended();
        renderList();
        updateSticky();
    }

    function renderExplore() {
        if (!exploreEl) return;
        if (isFiltering() || !R.categories.length) { exploreEl.innerHTML = ''; return; }
        let h = '<div class="sec sm"><div><p class="kicker">' + esc(t('full_menu')) + '</p><h2>' + esc(t('explore_menu')) + '</h2></div></div><div class="explore">';
        R.categories.forEach(c => {
            const first = R.items.filter(i => i.cat === c.id)[0];
            const inner = first && first.image
                ? '<img src="' + esc(first.image) + '" alt="" loading="lazy" decoding="async">'
                : esc(String(c.name || '?').charAt(0).toUpperCase());
            h += '<button type="button" class="ex" data-action="jump" data-jump="' + c.id + '">'
                + '<span class="ex-ring"><span class="ex-img">' + inner + '</span></span>'
                + '<span class="ex-name">' + esc(c.name) + '</span></button>';
        });
        exploreEl.innerHTML = h + '</div>';
    }

    function renderRecommended() {
        if (!recEl) return;
        const recs = R.items.filter(i => i.rec || i.best).slice(0, 6);
        if (isFiltering() || !recs.length) { recEl.innerHTML = ''; return; }
        let h = '<div class="sec"><div><p class="kicker">' + esc(t('spice_kitchen')) + '</p><h2>' + esc(t('recommended')) + '</h2><p>' + esc(t('recommended_sub')) + '</p></div></div>';
        h += recs.map((it, i) => dishRow(it, i)).join('');
        recEl.innerHTML = h;
    }

    function renderList() {
        if (!listEl) return;
        if (!R.items.length) {
            listEl.innerHTML = emptyHtml('dish', t('menu_coming_soon'), t('check_back_later'), '');
            return;
        }
        const cats = filteredCats();
        if (!cats.length) {
            listEl.innerHTML = emptyHtml('search', t('no_results_title'), t('no_results_sub'),
                '<button type="button" class="btn soft sm" data-action="clear-filters">' + esc(t('clear_filters')) + '</button>');
            return;
        }
        let h = isFiltering() ? '' : '<div class="rule"></div>';
        cats.forEach(c => {
            h += '<section class="cat" id="cat-' + c.id + '"><div class="cat-head"><h2>' + esc(c.name) + '</h2>'
                + '<span class="cat-count">' + c.items.length + ' ' + esc(c.items.length === 1 ? t('dish') : t('dishes')) + '</span></div>';
            h += c.items.map((it, i) => dishRow(it, i)).join('');
            h += '</section>';
        });
        listEl.innerHTML = h;
    }

    function dishRow(it, idx) {
        const sized = !!(it.sizes && it.sizes.length);
        const fromPrice = sized ? Math.min.apply(null, it.sizes.map(s => Number(s.price) || 0)) : Number(it.price) || 0;
        const portion = it.portion || '';
        const desc = it.desc || '';
        return '<article class="dish" data-dish-id="' + it.id + '" style="animation-delay:' + Math.min(idx, 10) * 35 + 'ms">'
            + '<div class="dish-info">'
            + '<div class="dish-top"><span class="diet ' + (it.veg ? 'veg' : 'nonveg') + '"><i></i></span><div class="dish-name-wrap"><h3>' + esc(it.name) + '</h3>'
            + (portion ? '<p class="dish-portion">' + esc(portion) + '</p>' : '') + '</div></div>'
            + '<div class="dish-price">' + esc(fmt(fromPrice)) + (sized ? ' <span class="onwards">· ' + esc(t('onwards')) + '</span>' : '') + '</div>'
            + (desc ? '<p class="dish-desc">' + esc(desc) + '</p>' : '')
            + ((it.best || it.rec) ? '<div class="dish-picks">'
                + (it.rec ? '<span class="dish-pick rec">' + icon('spark', 11) + ' ' + esc(t('recommended_by_chef')) + '</span>' : '')
                + (it.best ? '<span class="dish-pick">' + starIcon(11) + ' ' + esc(t('bestseller')) + '</span>' : '')
                + '</div>' : '')
            + '<div class="add-wrap">' + actionHtml(it) + '</div>'
            + '</div>'
            + '<div class="dish-pic">'
            + '<div class="pic-media">'
            + (it.image ? '<img src="' + esc(it.image) + '" alt="' + esc(it.name) + '" loading="lazy" decoding="async">' : '<div class="pic-ph">' + icon('dish', 30) + '</div>')
            + (it.best ? '<span class="ribbon">' + starIcon(9) + ' ' + esc(t('bestseller')) + '</span>' : '')
            + '<button type="button" class="pic-btn" data-action="open-detail" data-id="' + it.id + '" aria-label="' + esc(it.name) + '"></button>'
            + '</div>'
            + '</div>'
            + '</article>';
    }

    // ── Reviews ───────────────────────────────────
    function starsHtml(n, cls) {
        const v = Math.max(0, Math.min(5, Math.round(Number(n) || 0)));
        let h = '<span class="stars' + (cls ? ' ' + cls : '') + '">';
        for (let i = 0; i < 5; i++) h += '<span class="star-ic' + (i < v ? ' on' : '') + '">' + starIcon(14) + '</span>';
        return h + '</span>';
    }

    function ratingSummaryHtml(rating) {
        const r = rating || { avg: 0, count: 0, dist: { 1: 0, 2: 0, 3: 0, 4: 0, 5: 0 } };
        if (!r.count) return '';
        let bars = '';
        for (let s = 5; s >= 1; s--) {
            const c = (r.dist && r.dist[s]) || 0;
            const pct = r.count ? Math.round((c / r.count) * 100) : 0;
            bars += '<div class="bar-row"><span>' + s + '</span>'
                + '<span class="bar"><i style="width:' + pct + '%"></i></span>'
                + '<span>' + c + '</span></div>';
        }
        return '<div class="rev-sum">'
            + '<span class="rev-avg">' + Number(r.avg).toFixed(1) + '</span>'
            + '<div class="rev-sum-meta">' + starsHtml(r.avg, 'lg')
            + '<div class="rev-count">' + r.count + ' ' + esc(r.count === 1 ? t('review') : t('reviews')) + '</div></div>'
            + '<div class="bars">' + bars + '</div>'
            + '</div>';
    }

    function reviewItemHtml(r) {
        return '<div class="rev-mini">'
            + '<span class="rev-avatar">' + esc(String(r.name || t('guest')).charAt(0).toUpperCase()) + '</span>'
            + '<div class="rev-body">'
            + '<div class="rev-top"><span class="rev-name">' + esc(r.name || t('guest')) + '</span><span class="rev-date">' + esc(r.date || '') + '</span></div>'
            + starsHtml(r.stars)
            + (r.comment ? '<p class="rev-text">' + esc(r.comment) + '</p>' : '')
            + '</div></div>';
    }

    function reviewFormHtml() {
        if (state.reviewDone) {
            return '<div class="rate-done"><span class="tick-sm">' + icon('check', 18) + '</span>'
                + '<div><b>' + esc(t('review_thanks_short')) + '</b><small>' + esc(t('review_thanks')) + '</small></div></div>';
        }
        const pick = state.ratingPick;
        let pickHtml = '';
        for (let i = 1; i <= 5; i++) {
            pickHtml += '<button type="button" class="sp' + (i <= pick ? ' on' : '') + '" data-action="star" data-star="' + i + '" aria-label="' + i + '">' + starIcon(22) + '</button>';
        }
        const word = pick > 0 ? t('rate_words_' + pick) : '';
        return '<div class="rate-box">'
            + '<h3 class="rate-title">' + esc(t('rate_experience')) + '</h3>'
            + '<p class="rate-q">' + esc(t('rate_sub')) + '</p>'
            + '<div class="starpick" id="starPick">' + pickHtml + '</div>'
            + '<div class="rate-word" id="rateWord">' + esc(word) + '</div>'
            + '<div class="rate-fields">'
            + '<div class="field"><label>' + esc(t('your_name')) + '</label><input class="input" type="text" maxlength="40" data-rfield="name" value="' + esc(state.review.name) + '" placeholder="' + esc(t('review_name_ph')) + '"></div>'
            + '<div class="field"><label>' + esc(t('your_review')) + '</label><textarea class="input" rows="3" maxlength="500" data-rfield="comment" placeholder="' + esc(t('review_placeholder')) + '">' + esc(state.review.comment) + '</textarea></div>'
            + '</div>'
            + '<button type="button" class="btn" style="margin-top:12px" data-action="submit-review"' + (state.reviewBusy ? ' disabled' : '') + '>' + esc(state.reviewBusy ? t('sending') : t('submit_review')) + '</button>'
            + '</div>';
    }

    function renderReviews() {
        if (!reviewsEl) return;
        if (!R.reviewsEnabled) { reviewsEl.innerHTML = ''; return; }
        const rating = R.rating || { avg: 0, count: 0 };
        const list = R.reviews || [];
        let h = '<div class="sec"><div><p class="kicker">' + esc(t('reviews_kicker')) + '</p><h2>' + esc(t('what_guests_say')) + '</h2></div></div>';
        h += '<div class="rev-card" id="reviewCard">';
        h += '<h3 class="rev-title">' + esc(t('guest_reviews')) + '</h3>'
            + '<p class="rate-q">' + esc(rating.count ? t('based_on_reviews', { count: rating.count }) : t('be_the_first')) + '</p>';
        if (rating.count > 0) {
            h += ratingSummaryHtml(rating);
            if (list.length) h += list.slice(0, 2).map(reviewItemHtml).join('');
            if (rating.count > 2) {
                h += '<button type="button" class="btn soft sm" data-action="open-reviews">' + esc(t('see_all_reviews')) + ' (' + rating.count + ')</button>';
            }
        } else {
            h += '<p class="rate-q" style="margin-top:10px">' + esc(t('no_reviews')) + '</p>';
        }
        h += reviewFormHtml();
        h += '</div>';
        reviewsEl.innerHTML = h;
        bindStarHover();
    }

    function bindStarHover() {
        const box = $('#starPick');
        if (!box) return;
        const btns = $$('.sp', box);
        const word = $('#rateWord');
        const paint = n => {
            btns.forEach(b => b.classList.toggle('on', Number(b.dataset.star) <= n));
            if (word) word.textContent = n > 0 ? t('rate_words_' + n) : '';
        };
        btns.forEach(b => {
            const n = Number(b.dataset.star);
            b.addEventListener('pointerenter', e => { if (e.pointerType !== 'touch') paint(n); });
            b.addEventListener('pointerdown', e => { if (e.pointerType === 'touch') paint(n); });
        });
        box.addEventListener('pointerleave', () => paint(state.ratingPick));
    }

    function pickStar(n) {
        state.ratingPick = Math.max(1, Math.min(5, Number(n) || 0));
        const box = $('#starPick');
        if (!box) return;
        $$('.sp', box).forEach(b => b.classList.toggle('on', Number(b.dataset.star) <= state.ratingPick));
        const word = $('#rateWord');
        if (word) word.textContent = t('rate_words_' + state.ratingPick);
    }

    function rateNow() {
        closeSheet();
        setTab('menu');
        setTimeout(() => {
            const card = $('#reviewCard');
            if (!card) return;
            const top = card.getBoundingClientRect().top - scrollEl.getBoundingClientRect().top + scrollEl.scrollTop - 70;
            scrollEl.scrollTo({ top: Math.max(0, top), behavior: REDUCED ? 'auto' : 'smooth' });
            const pick = $('#starPick');
            if (pick) pick.scrollIntoView({ block: 'nearest', behavior: REDUCED ? 'auto' : 'smooth' });
        }, 60);
    }

    // ── Banner ────────────────────────────────────
    function bannerSlides() {
        const slides = [];
        (R.ads || []).forEach(ad => {
            if (ad.image) {
                slides.push({
                    img: ad.image,
                    kicker: t('special_offer'),
                    title: ad.title || '',
                    body: ad.body || '',
                    cta: ad.link && ad.button ? { label: ad.button, href: ad.link } : null
                });
            } else {
                slides.push({ promo: true, icon: 'spark', title: ad.title || '', body: ad.body || '', cta: ad.link && ad.button ? { label: ad.button, href: ad.link } : null });
            }
        });
        const best = R.items.filter(i => i.best).slice(0, 4);
        if (best.length) slides.push({ spot: true, items: best, title: t('bestseller') });
        if (R.chatUrl) slides.push({ chat: true, title: t('order_via_chat', { channel: R.channelLabel }), body: t('chat_banner_sub'), href: R.chatUrl });
        return slides;
    }

    function renderBanner() {
        if (!bannerHost) return;
        const slides = bannerSlides();
        state.bannerCount = slides.length;
        if (!slides.length) { bannerHost.innerHTML = ''; return; }
        state.bannerIdx = Math.min(state.bannerIdx, slides.length - 1);

        let track = '';
        slides.forEach((s, i) => {
            if (s.img) {
                track += '<div class="bslide">'
                    + '<img class="b-cover" src="' + esc(s.img) + '" alt="" loading="' + (i === 0 ? 'eager' : 'lazy') + '" decoding="async">'
                    + '<span class="bshade"></span>'
                    + '<div class="bcontent"><span class="beyebrow">' + esc(s.kicker) + '</span>'
                    + '<h3>' + esc(s.title) + '</h3>'
                    + (s.body ? '<span class="btxt">' + esc(s.body) + '</span>' : '')
                    + (s.cta ? '<a class="b-abtn" href="' + esc(s.cta.href) + '" target="_blank" rel="noopener">' + esc(s.cta.label) + ' ' + icon('chevron', 11) + '</a>' : '')
                    + '</div></div>';
            } else if (s.promo) {
                track += '<div class="bslide b-promo">'
                    + '<span class="b-promo-art" aria-hidden="true">%</span>'
                    + '<div class="bcontent"><span class="beyebrow">' + esc(t('special_offer')) + '</span>'
                    + '<h3>' + esc(s.title) + '</h3>'
                    + (s.body ? '<span class="btxt">' + esc(s.body) + '</span>' : '')
                    + (s.cta ? '<a class="b-abtn" href="' + esc(s.cta.href) + '" target="_blank" rel="noopener">' + esc(s.cta.label) + ' ' + icon('chevron', 11) + '</a>' : '')
                    + '</div></div>';
            } else if (s.spot) {
                const it = s.items[0];
                track += '<button type="button" class="bslide b-spot" data-action="open-detail" data-id="' + it.id + '">'
                    + '<div class="bcontent"><span class="beyebrow">' + esc(s.title) + '</span>'
                    + '<h3>' + esc(it.name) + '</h3>'
                    + '<span class="bprice">' + esc(fmt(it.sizes && it.sizes.length ? Math.min.apply(null, it.sizes.map(x => x.price)) : it.price)) + '</span>'
                    + '<span class="btxt">' + esc(it.desc || it.portion || t('recommended_by_chef')) + '</span>'
                    + '</div><span class="bspot-img">'
                    + (it.image ? '<img src="' + esc(it.image) + '" alt="" loading="lazy" decoding="async">' : icon('dish', 34))
                    + '</span></button>';
            } else if (s.chat) {
                track += '<a class="bslide b-chat" href="' + esc(s.href) + '" target="_blank" rel="noopener">'
                    + '<span class="bchat-ic">' + icon('chat', 26) + '</span>'
                    + '<div class="bcontent"><span class="beyebrow">' + esc(t('order_via_chat', { channel: R.channelLabel })) + '</span>'
                    + '<h3>' + esc(s.title) + '</h3>'
                    + '<span class="btxt">' + esc(s.body) + '</span></div></a>';
            }
        });

        let dots = '';
        if (slides.length > 1) {
            dots = '<div class="bdots" id="bdots">' + slides.map((s, i) =>
                '<button type="button" class="bdot' + (i === state.bannerIdx ? ' on' : '') + '" data-action="banner" data-i="' + i + '" aria-label="' + (i + 1) + '"></button>'
            ).join('') + '</div>';
        }

        bannerHost.innerHTML = '<div class="banner-track" id="bannerTrack">' + track + '</div>' + dots;
        const tr = $('#bannerTrack');
        if (tr) {
            const first = tr.children[state.bannerIdx];
            tr.scrollLeft = first ? first.offsetLeft : 0;
            let raf = null;
            tr.addEventListener('scroll', () => {
                if (raf) return;
                raf = requestAnimationFrame(() => {
                    raf = null;
                    let best = 0;
                    let bestDist = Infinity;
                    Array.from(tr.children).forEach((c, k) => {
                        const d = Math.abs(c.offsetLeft - tr.scrollLeft);
                        if (d < bestDist) { bestDist = d; best = k; }
                    });
                    if (best !== state.bannerIdx) {
                        state.bannerIdx = best;
                        setBannerDot(best);
                    }
                });
            }, { passive: true });
            tr.addEventListener('pointerenter', clearBannerTimer);
            tr.addEventListener('pointerleave', startBannerTimer);
            tr.addEventListener('touchstart', clearBannerTimer, { passive: true });
            tr.addEventListener('touchend', startBannerTimer, { passive: true });
        }
        startBannerTimer();
    }

    function setBannerDot(i) {
        const host = $('#bdots');
        if (!host) return;
        $$('.bdot', host).forEach((d, k) => d.classList.toggle('on', k === i));
    }

    function goBanner(i) {
        if (!state.bannerCount) return;
        const idx = (i + state.bannerCount) % state.bannerCount;
        const tr = $('#bannerTrack');
        if (!tr) return;
        const slide = tr.children[idx];
        if (!slide) return;
        state.bannerIdx = idx;
        tr.scrollTo({ left: slide.offsetLeft, behavior: REDUCED ? 'auto' : 'smooth' });
        setBannerDot(idx);
    }

    function startBannerTimer() {
        clearBannerTimer();
        if (REDUCED || state.bannerCount < 2) return;
        state.bannerTimer = setInterval(() => {
            if (state.sheet || state.tab !== 'menu' || document.hidden) return;
            goBanner(state.bannerIdx + 1);
        }, 5200);
    }

    function clearBannerTimer() {
        if (state.bannerTimer) { clearInterval(state.bannerTimer); state.bannerTimer = null; }
    }

    // ── Sheets ────────────────────────────────────
    function showSheet(name, html) {
        state.sheet = name;
        sheetEl.innerHTML = html;
        overlayEl.classList.add('open');
        overlayEl.setAttribute('aria-hidden', 'false');
        scrollEl.style.overflow = 'hidden';
        sheetEl.scrollTop = 0;
        clearBannerTimer();
        setTimeout(() => { try { sheetEl.focus({ preventScroll: true }); } catch (err) {} }, 30);
    }

    function closeSheet() {
        if (!state.sheet) return;
        state.sheet = null;
        state.detail = null;
        overlayEl.classList.remove('open');
        overlayEl.setAttribute('aria-hidden', 'true');
        scrollEl.style.overflow = '';
        setTimeout(() => { if (!state.sheet) sheetEl.innerHTML = ''; }, 280);
        startBannerTimer();
    }

    function sheetHead(title, sub) {
        return '<div class="sh-head"><div><h3 class="sh-title">' + esc(title) + '</h3>' + (sub ? '<p class="sh-sub">' + esc(sub) + '</p>' : '') + '</div>'
            + '<button type="button" class="icon-btn" data-action="close" aria-label="' + esc(t('close')) + '">' + icon('x', 18) + '</button></div>';
    }

    function openDetail(id) {
        const it = itemById(id);
        if (!it) return;
        const sized = !!(it.sizes && it.sizes.length);
        const pick = sized ? (it.sizes.find(s => qtyOfVariant(it.id, s.key) > 0) || it.sizes[0]).key : '';
        state.detail = { id: it.id, size: pick };
        showSheet('detail', detailHtml(it));
    }

    function detailHtml(it) {
        const sized = !!(it.sizes && it.sizes.length);
        const sel = state.detail && state.detail.size ? state.detail.size : (sized ? it.sizes[0].key : '');
        const price = unitPrice(it, sel);
        let h = '<div class="ds-hero">'
            + (it.image ? '<img src="' + esc(it.image) + '" alt="' + esc(it.name) + '">' : icon('dish', 56))
            + (it.best ? '<span class="ribbon">' + starIcon(9) + ' ' + esc(t('bestseller')) + '</span>' : '')
            + '<button type="button" class="ds-close" data-action="close" aria-label="' + esc(t('close')) + '">' + icon('x', 18) + '</button>'
            + '</div><div class="ds-body">';
        h += '<div class="ds-top"><span class="diet ' + (it.veg ? 'veg' : 'nonveg') + '"><i></i></span>'
            + '<h3 class="ds-title">' + esc(it.name) + '</h3></div>';
        h += '<div class="ds-price" id="dsPrice">' + esc(fmt(price)) + '</div>';
        if (it.desc) {
            h += '<div class="ds-sec"><p class="kicker">' + esc(t('about_dish')) + '</p><p class="ds-about">' + esc(it.desc) + '</p></div>';
        }
        if (it.portion && !sized) {
            h += '<div class="ds-sec"><p class="kicker">' + esc(t('serving_size')) + '</p><div class="chips"><span class="chip">' + esc(it.portion) + '</span></div></div>';
        }
        if (it.rec || it.best) {
            h += '<div class="dish-picks"><span class="chef">' + icon('spark', 12) + ' ' + esc(t('recommended_by_chef')) + '</span>'
                + (it.best ? '<span class="chef">' + starIcon(12) + ' ' + esc(t('bestseller')) + '</span>' : '') + '</div>';
        }
        if (sized) {
            h += '<div class="ds-sec"><p class="kicker">' + esc(t('choose_size')) + '</p><div class="size-list">';
            it.sizes.forEach(s => {
                const q = qtyOfVariant(it.id, s.key);
                h += '<button type="button" class="size-row' + (s.key === sel ? ' on' : '') + '" data-ds-size="' + esc(s.key) + '">'
                    + '<span class="sz-radio"></span>'
                    + '<span class="size-k">' + esc(s.key) + (q > 0 ? ' · ×' + q : '') + '</span>'
                    + '<span class="size-p">' + esc(fmt(s.price)) + '</span></button>';
            });
            h += '</div></div>';
        }
        h += '<div class="ds-foot" id="dsFoot">' + detailFootHtml(it, sel) + '</div>';
        h += '</div>';
        return h;
    }

    function detailFootHtml(it, size) {
        const qty = qtyOfVariant(it.id, size || '');
        const price = unitPrice(it, size || '');
        if (qty > 0) {
            return '<div class="stepper lg">'
                + '<button type="button" data-ds-act="dec" aria-label="-">−</button>'
                + '<span>' + qty + '</span>'
                + '<button type="button" data-ds-act="inc" aria-label="+">+</button>'
                + '</div><button type="button" class="btn" data-action="close">' + esc(t('done')) + ' · ' + esc(fmt(price * qty)) + '</button>';
        }
        return '<button type="button" class="btn" data-ds-act="add">' + esc(t('add_item')) + ' · ' + esc(fmt(price)) + '</button>';
    }

    function updateDetailFoot() {
        const foot = $('#dsFoot');
        if (!foot || !state.detail) return;
        const it = itemById(state.detail.id);
        if (!it) return;
        foot.innerHTML = detailFootHtml(it, state.detail.size || '');
    }

    function selectDetailSize(key) {
        if (!state.detail) return;
        const it = itemById(state.detail.id);
        if (!it || !it.sizes) return;
        const s = it.sizes.find(x => x.key === key);
        if (!s) return;
        state.detail.size = key;
        $$('[data-ds-size]', sheetEl).forEach(b => {
            const on = b.dataset.dsSize === key;
            b.classList.toggle('on', on);
            const k = $('.size-k', b);
            if (k) {
                const it2 = it;
                const sk = it2.sizes.find(x => x.key === b.dataset.dsSize);
                const q = qtyOfVariant(it2.id, b.dataset.dsSize);
                if (sk) k.textContent = sk.key + (q > 0 ? ' · ×' + q : '');
            }
        });
        const p = $('#dsPrice');
        if (p) p.textContent = fmt(s.price);
        updateDetailFoot();
    }

    function openSize(id) {
        const it = itemById(id);
        if (!it || !it.sizes || !it.sizes.length) return;
        let h = '<div class="sz-head"><span class="sz-thumb">'
            + (it.image ? '<img src="' + esc(it.image) + '" alt="">' : icon('dish', 24))
            + '</span><div class="sh-head-txt" style="flex:1;min-width:0"><h3 class="sz-title">' + esc(it.name) + '</h3><p class="sh-sub">' + esc(t('choose_size')) + '</p></div>'
            + '<button type="button" class="icon-btn" data-action="close" aria-label="' + esc(t('close')) + '">' + icon('x', 18) + '</button></div>'
            + '<div class="sh-body"><div class="size-list">';
        it.sizes.forEach(s => {
            const q = qtyOfVariant(it.id, s.key);
            h += '<button type="button" class="size-row" data-action="add-size" data-id="' + it.id + '" data-size="' + esc(s.key) + '">'
                + '<span class="size-k">' + esc(s.key) + (q > 0 ? ' · ' + esc(t('in_cart')) + ' ×' + q : '') + '</span>'
                + '<span class="size-p">' + esc(fmt(s.price)) + '</span><span class="sz-plus">+</span></button>';
        });
        h += '</div></div>';
        showSheet('size', h);
    }

    function openMenuSheet() {
        let h = sheetHead(t('menu')) + '<div class="ms-list">';
        (R.categories || []).forEach(c => {
            const items = R.items.filter(i => i.cat === c.id);
            if (!items.length) return;
            const first = items.find(i => i.image) || items[0];
            h += '<button type="button" class="ms-row" data-action="jump" data-jump="' + c.id + '">'
                + '<span class="ms-thumb">'
                + (first && first.image ? '<img src="' + esc(first.image) + '" alt="" loading="lazy" decoding="async">' : esc(String(c.name || '?').charAt(0).toUpperCase()))
                + '</span><span class="ms-txt"><b>' + esc(c.name) + '</b><small>' + items.length + ' ' + esc(items.length === 1 ? t('dish') : t('dishes')) + '</small></span>'
                + icon('chevron', 16) + '</button>';
        });
        h += '</div>';
        showSheet('menu', h);
    }

    function openReviewsSheet() {
        const rating = R.rating || { avg: 0, count: 0 };
        const list = R.reviews || [];
        let h = sheetHead(t('guest_reviews'), rating.count ? t('based_on_reviews', { count: rating.count }) : '') + '<div class="sh-body">';
        if (rating.count > 0) h += ratingSummaryHtml(rating);
        h += '<button type="button" class="btn soft sm" data-action="rate-now">' + starIcon(13) + ' ' + esc(t('write_review')) + '</button>';
        h += list.map(reviewItemHtml).join('') + '</div>';
        showSheet('reviews', h);
    }

    function jumpTo(catId) {
        closeSheet();
        state.q = '';
        state.veg = 'all';
        state.best = false;
        state.rec = false;
        updateSearchUi();
        renderFilters();
        renderExplore();
        renderRecommended();
        renderList();
        setTab('menu');
        setTimeout(() => {
            const el = document.getElementById('cat-' + catId);
            if (!el) return;
            const top = el.getBoundingClientRect().top - scrollEl.getBoundingClientRect().top + scrollEl.scrollTop - 64;
            scrollEl.scrollTo({ top: Math.max(0, top), behavior: REDUCED ? 'auto' : 'smooth' });
        }, 40);
    }

    // ── Dock, tabbar, search, tabs ────────────────
    function renderDock() {
        if (!dockEl) return;
        if (state.tab !== 'menu') { dockEl.innerHTML = ''; return; }
        const count = cartCount();
        const total = cartTotal();
        let h = '';
        if (count > 0) {
            h += '<button type="button" class="cartbar" data-action="tab" data-tab="cart">'
                + '<span class="cartbar-ic">' + icon('bag', 19) + '</span>'
                + '<span class="cartbar-txt"><small>' + count + ' ' + esc(count === 1 ? t('item') : t('items')) + '</small>'
                + '<b>' + esc(t('view_cart')) + ' · ' + esc(fmt(total)) + '</b></span>'
                + '<span class="cartbar-go">' + icon('chevron', 16) + '</span></button>';
        }
        h += '<button type="button" class="fab" data-action="open-menu" aria-label="' + esc(t('menu')) + '">' + icon('menu', 18) + ' ' + esc(t('menu')) + '</button>';
        dockEl.innerHTML = h;
    }

    function renderTabbar() {
        if (!tabbarEl) return;
        $$('.tab-btn', tabbarEl).forEach(b => {
            const active = b.dataset.tab === state.tab;
            b.classList.toggle('active', active);
            b.setAttribute('aria-current', active ? 'page' : 'false');
        });
        const badge = $('#tabBadge');
        if (badge) {
            const count = cartCount();
            badge.textContent = count > 99 ? '99+' : String(count);
            badge.hidden = count === 0;
        }
    }

    function updateSearchUi() {
        $$('.search').forEach(box => {
            const inp = $('input', box);
            if (inp && inp.value !== state.q) inp.value = state.q;
            box.classList.toggle('has-val', state.q !== '');
        });
    }

    function setSearch(value) {
        state.q = value || '';
        updateSearchUi();
        renderExplore();
        renderRecommended();
        renderList();
        updateSticky();
    }

    function updateSticky() {
        if (!stickyEl) return;
        const show = state.tab === 'menu' && (state.q.trim() !== '' || scrollEl.scrollTop > 240);
        stickyEl.classList.toggle('show', show);
    }

    function setTab(tab) {
        state.tab = tab;
        menuTab.hidden = tab !== 'menu';
        cartPage.hidden = tab !== 'cart';
        infoPage.hidden = tab !== 'info';
        if (tab === 'cart') renderCartPage();
        if (tab === 'info') renderInfoPage();
        scrollEl.scrollTop = 0;
        updateSticky();
        renderDock();
        renderTabbar();
        if (tab === 'menu') startBannerTimer(); else clearBannerTimer();
    }

    function setOrderType(type) {
        if (hasTable || enabledTypes.indexOf(type) === -1) return;
        state.orderType = type;
        $$('[data-action="ordertype"][data-type]').forEach(b => {
            const on = b.dataset.type === type;
            b.classList.toggle('active', on);
            b.classList.toggle('on', on);
            b.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        if (state.tab === 'cart') renderCartPage();
    }

    function orderTypeLabel(key) {
        const map = { dine_in: t('dine_in'), takeaway: t('takeaway'), delivery: t('delivery') };
        return map[key] || key;
    }

    // ── Cart page ─────────────────────────────────
    function pageHead(title, sub) {
        return '<div class="page-head"><button type="button" class="icon-btn" data-action="back-menu" aria-label="' + esc(t('back')) + '">' + icon('arrow', 18) + '</button>'
            + '<div class="page-head-txt"><h1 class="page-title">' + esc(title) + '</h1>' + (sub ? '<p class="page-sub">' + esc(sub) + '</p>' : '') + '</div></div>';
    }

    function renderCartPage() {
        const order = state.lastOrder;
        if (order) {
            const ch = R.channel === 'telegram' ? 'Telegram' : 'WhatsApp';
            let h = pageHead(t('your_order'), t('order_type') + ': ' + orderTypeLabel(order.order_type));
            h += '<div class="card done">'
                + '<div class="tick">' + icon('check', 34) + '</div>'
                + '<h2>' + esc(t('order_ready_send', { id: order.order_id })) + '</h2>'
                + '<p>' + esc(t('order_send_desc', { channel: ch, name: R.name })) + '</p>'
                + '<a class="btn channel" href="' + esc(order.url) + '" target="_blank" rel="noopener">' + icon('chat', 18) + ' ' + esc(t('send_via', { channel: ch })) + '</a>'
                + '<button type="button" class="btn ghost" data-action="back-menu">' + esc(t('back_to_menu')) + '</button>'
                + '</div>';
            cartPage.innerHTML = h;
            return;
        }

        const lines = cartLines();
        const count = cartCount();
        const total = cartTotal();
        const type = state.orderType;
        const isDelivery = type === 'delivery';
        let h = pageHead(t('your_order'), (count ? count + ' ' + (count === 1 ? t('item') : t('items')) + ' · ' : '') + orderTypeLabel(type) + (hasTable ? ' · ' + t('table') + ' ' + R.table : ''));

        if (!lines.length) {
            h += emptyHtml('bag', t('cart_empty'), t('cart_empty_sub'), '<button type="button" class="btn sm" data-action="back-menu">' + esc(t('browse_menu')) + '</button>');
            cartPage.innerHTML = h;
            return;
        }

        h += '<div class="card clines">';
        lines.forEach(l => {
            h += '<div class="cline">'
                + '<span class="cthumb">' + (l.item.image ? '<img src="' + esc(l.item.image) + '" alt="" loading="lazy" decoding="async">' : icon('dish', 24)) + '</span>'
                + '<div class="cinfo"><b>' + esc(l.item.name) + '</b>'
                + '<small>' + (l.size ? esc(l.size) + ' · ' : '') + esc(fmt(l.price)) + (l.qty > 1 ? ' × ' + l.qty : '') + '</small>'
                + '<span class="cprice">' + esc(fmt(l.total)) + '</span></div>'
                + '<div class="stepper"><button type="button" data-action="cart-dec" data-key="' + esc(l.key) + '" aria-label="-">−</button><span>' + l.qty + '</span><button type="button" data-action="cart-inc" data-key="' + esc(l.key) + '" aria-label="+">+</button></div>'
                + '</div>';
        });
        h += '</div>';

        if (!hasTable && enabledTypes.length > 1) {
            h += '<div class="card"><p class="card-title">' + esc(t('order_type')) + '</p><div class="seg">';
            enabledTypes.forEach(k => {
                const on = state.orderType === k;
                h += '<button type="button" class="' + (on ? 'on' : '') + '" data-action="ordertype" data-type="' + k + '" aria-pressed="' + (on ? 'true' : 'false') + '">' + icon(k, 15) + ' ' + esc(orderTypeLabel(k)) + '</button>';
            });
            h += '</div></div>';
        }

        h += '<div class="card"><p class="card-title">' + esc(t('your_name')) + '</p><div class="form-grid">'
            + '<div class="field"><label>' + esc(t('your_name')) + '</label><input class="input" type="text" maxlength="60" data-field="name" value="' + esc(state.form.name) + '" placeholder="' + esc(t('name_optional')) + '" autocomplete="name"></div>'
            + (isDelivery
                ? '<div class="field"><label>' + esc(t('delivery_address')) + ' <span class="req">*</span></label><input class="input" type="text" maxlength="180" data-field="address" value="' + esc(state.form.address) + '" placeholder="' + esc(t('address_placeholder')) + '" autocomplete="street-address"></div>'
                    + '<div class="field"><label>' + esc(t('phone')) + ' <span class="req">*</span></label><input class="input" type="tel" maxlength="30" data-field="phone" value="' + esc(state.form.phone) + '" placeholder="' + esc(t('phone_placeholder')) + '" autocomplete="tel"></div>'
                : '')
            + '<div class="field"><label>' + esc(t('order_note')) + ' <small>' + esc(t('optional')) + '</small></label><textarea class="input" rows="2" maxlength="300" data-field="note" placeholder="' + esc(t('note_placeholder')) + '">' + esc(state.form.note) + '</textarea></div>'
            + '</div></div>';

        h += '<div class="card"><div class="tot-row"><span>' + esc(t('order_summary')) + '</span><b>' + esc(fmt(total)) + '</b></div></div>';

        const ch = R.channel === 'telegram' ? 'Telegram' : 'WhatsApp';
        h += '<button type="button" class="btn channel" data-action="place-order"' + (state.placing ? ' disabled' : '') + '>' + icon('chat', 18) + ' ' + esc(state.placing ? t('sending') : t('send_order_via', { channel: ch })) + '</button>';
        h += '<p class="fine">' + esc(t('pay_at_counter')) + '</p>';
        cartPage.innerHTML = h;
    }

    // ── Place order ───────────────────────────────
    function placeOrder() {
        if (IS_EMBED) { alert('Preview only — ordering is disabled in preview.'); return; }
        if (state.placing) return;
        const lines = cartLines();
        if (!lines.length) { toast(t('cart_empty')); return; }
        const type = hasTable ? 'dine_in' : state.orderType;
        const isDelivery = type === 'delivery';
        if (isDelivery) {
            if (!state.form.address.trim()) { toast(t('delivery_required')); focusField('address'); return; }
            if (!state.form.phone.trim()) { toast(t('delivery_required')); focusField('phone'); return; }
        }
        state.placing = true;
        renderCartPage();

        const popup = window.open('', '_blank');
        const fd = new FormData();
        fd.append('action', 'create_order');
        fd.append('items', JSON.stringify(lines.map(l => ({ id: l.id, size: l.size || '', qty: l.qty }))));
        fd.append('order_type', type);
        if (hasTable) fd.append('table', String(R.table));
        fd.append('name', state.form.name.trim());
        fd.append('note', state.form.note.trim());
        if (isDelivery) {
            fd.append('address', state.form.address.trim());
            fd.append('phone', state.form.phone.trim());
        }

        fetch(window.location.pathname + window.location.search, { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(r => r.json())
            .then(d => {
                if (!d || !d.ok) throw new Error((d && d.error) || t('order_error'));
                const ch = d.source === 'telegram' ? 'Telegram' : 'WhatsApp';
                const label = orderTypeLabel(d.order_type) || d.order_type_label || '';
                let msg = '*' + t('new_order') + ' #' + d.order_id + '*\n';
                msg += t('order_type') + ': ' + label + '\n';
                if (d.table_number) msg += t('table') + ': ' + d.table_number + '\n';
                msg += '\n';
                lines.forEach(l => {
                    msg += '• ' + l.qty + ' × ' + l.item.name + (l.size ? ' (' + l.size + ')' : '') + ' — ' + fmt(l.total) + '\n';
                });
                msg += '\n' + t('total') + ': ' + (d.total_display || fmt(d.total)) + '\n';
                if (d.name) msg += t('your_name') + ': ' + d.name + '\n';
                if (isDelivery) {
                    if (state.form.address.trim()) msg += t('delivery_address') + ': ' + state.form.address.trim() + '\n';
                    if (d.phone) msg += t('phone') + ': ' + d.phone + '\n';
                }
                if (d.note) msg += t('order_note') + ': ' + d.note + '\n';
                msg += '\n' + t('thank_you');
                const url = (R.chatUrl || '') + '?text=' + encodeURIComponent(msg);

                state.lastOrder = { order_id: d.order_id, order_type: d.order_type, url: url, total: d.total };
                state.cart = {};
                state.form = { name: '', note: '', address: '', phone: '' };
                saveCart();
                state.placing = false;
                syncCartUI({ skipPage: true });
                renderCartPage();
                scrollEl.scrollTop = 0;
                if (popup) { try { popup.location.href = url; } catch (err) {} }
                else window.open(url, '_blank');
            })
            .catch(err => {
                state.placing = false;
                if (popup) { try { popup.close(); } catch (e) {} }
                renderCartPage();
                toast((err && err.message) || t('order_error'));
            });
    }

    function focusField(name) {
        const el = $('[data-field="' + name + '"]');
        if (el) { try { el.focus(); el.scrollIntoView({ block: 'center', behavior: REDUCED ? 'auto' : 'smooth' }); } catch (err) {} }
    }

    // ── Submit review ─────────────────────────────
    function submitReview() {
        if (IS_EMBED) { alert('Preview only — reviews are disabled in preview.'); return; }
        if (state.reviewBusy) return;
        if (state.ratingPick < 1) { toast(t('review_stars_required')); return; }
        state.reviewBusy = true;
        renderReviews();

        const fd = new FormData();
        fd.append('action', 'submit_review');
        fd.append('stars', String(state.ratingPick));
        fd.append('name', state.review.name.trim());
        fd.append('comment', state.review.comment.trim());
        if (hasTable) fd.append('table', String(R.table));

        fetch(window.location.pathname + window.location.search, { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(r => r.json())
            .then(d => {
                state.reviewBusy = false;
                if (!d || !d.ok) throw new Error((d && d.error) || t('order_error'));
                if (d.review) {
                    R.reviews = R.reviews || [];
                    R.reviews.unshift(d.review);
                }
                if (d.rating) R.rating = d.rating;
                state.reviewDone = true;
                state.ratingPick = 0;
                state.review = { name: '', comment: '' };
                renderReviews();
                renderChips();
                if (state.tab === 'info') renderInfoPage();
                toast(t('review_thanks_short'));
            })
            .catch(err => {
                state.reviewBusy = false;
                renderReviews();
                toast((err && err.message) || t('order_error'));
            });
    }

    // ── Info page ─────────────────────────────────
    function irow(iconName, label, valueHtml) {
        return '<div class="irow"><span class="iic">' + icon(iconName, 17) + '</span><div class="itxt"><small>' + esc(label) + '</small><b>' + valueHtml + '</b></div></div>';
    }

    function renderInfoPage() {
        if (!infoPage) return;
        const rating = R.rating || { avg: 0, count: 0 };
        const totalDishes = (R.items || []).length;
        let h = pageHead(t('more_info'), R.name);

        h += '<div class="info-hero">'
            + (R.logo ? '<div class="logo-tile xl"><img src="' + esc(R.logo) + '" alt="' + esc(R.name) + '"></div>' : '<div class="logo-tile xl"><span>' + esc(R.initial) + '</span></div>')
            + '<h2 class="info-name">' + esc(R.name) + '</h2>'
            + '<div class="info-meta">'
            + (R.placeLabel ? '<span class="info-pill">' + icon('pin', 12) + esc(R.placeLabel) + '</span>' : '')
            + (R.reviewsEnabled && rating.count > 0 ? '<button type="button" class="info-pill" data-action="open-reviews" style="font-family:inherit;cursor:pointer">' + starIcon(12) + Number(rating.avg).toFixed(1) + ' (' + rating.count + ')</button>' : '')
            + (hasTable ? '<span class="info-pill">' + icon('table', 12) + esc(t('table')) + ' ' + R.table + '</span>' : '')
            + '</div>'
            + (R.address ? '<p class="info-addr">' + icon('pin', 13) + '<span>' + esc(R.address) + '</span></p>' : '')
            + '</div>';

        const qaCount = (R.mapsUrl ? 1 : 0) + (R.chatUrl ? 1 : 0) + (R.phoneClean ? 1 : 0);
        if (qaCount) {
            h += '<div class="qa' + (qaCount === 2 ? ' two' : '') + '">';
            if (R.mapsUrl) h += '<a href="' + esc(R.mapsUrl) + '" target="_blank" rel="noopener"><span class="qa-ic">' + icon('directions', 19) + '</span>' + esc(t('directions')) + '</a>';
            if (R.chatUrl) h += '<a href="' + esc(R.chatUrl) + '" target="_blank" rel="noopener"><span class="qa-ic">' + icon('chat', 19) + '</span>' + esc(t('chat')) + '</a>';
            if (R.phoneClean) h += '<a href="tel:' + esc(R.phoneClean) + '"><span class="qa-ic">' + icon('phone', 19) + '</span>' + esc(t('call')) + '</a>';
            h += '</div>';
        }

        h += '<div class="card">';
        if (R.address) h += irow('pin', t('address'), esc(R.address));
        if (R.phoneRaw) h += irow('phone', t('phone'), '<a href="tel:' + esc(R.phoneClean) + '">' + esc(R.phoneRaw) + '</a>');
        if (R.channelLabel) h += irow('chat', t('orders_on'), esc(R.channelLabel));
        h += irow('dish', t('menu'), esc((R.categories || []).length + ' ' + t('categories') + ' · ' + totalDishes + ' ' + (totalDishes === 1 ? t('dish') : t('dishes'))));
        if (hasTable) h += irow('table', t('table'), esc(String(R.table)));
        h += '</div>';

        if (R.promo && R.promo.active && R.promo.text) {
            h += '<div class="promo-card"><span class="iic">' + starIcon(18) + '</span><div><span class="kicker">' + esc(t('special_offer')) + '</span><b>' + esc(R.promo.text) + '</b></div></div>';
        }

        if (R.reviewsEnabled) {
            h += '<div class="card rev-mini-card">';
            h += '<h3 class="rev-title">' + esc(t('guest_reviews')) + '</h3>'
                + '<p class="rate-q">' + esc(rating.count ? t('based_on_reviews', { count: rating.count }) : t('be_the_first')) + '</p>';
            if (rating.count > 0) {
                h += ratingSummaryHtml(rating);
                h += '<div class="rev-mini-btns"><button type="button" class="btn soft sm" data-action="open-reviews">' + esc(t('see_all_reviews')) + '</button>'
                    + '<button type="button" class="btn sm" data-action="rate-now">' + starIcon(13) + ' ' + esc(t('write_review')) + '</button></div>';
            } else {
                h += '<div class="rev-mini-btns"><button type="button" class="btn sm" data-action="rate-now">' + starIcon(13) + ' ' + esc(t('write_review')) + '</button></div>';
            }
            h += '</div>';
        }

        h += '<p class="fine" style="margin-top:18px">' + esc(t('powered_by')) + ' · DearMenu</p>';
        infoPage.innerHTML = h;
    }

    // ── Live menu refresh ─────────────────────────
    function setLoadState(kind, msg) {
        if (!loadEl) return;
        if (kind === 'hidden') { loadEl.classList.remove('show', 'bad'); loadEl.innerHTML = ''; return; }
        loadEl.classList.add('show');
        loadEl.classList.toggle('bad', kind === 'error');
        if (kind === 'loading') {
            loadEl.innerHTML = '<span class="spin"></span>' + esc(msg || t('loading'));
        } else {
            loadEl.innerHTML = '<span>' + esc(msg || t('load_error')) + '</span><button type="button" data-action="retry-load">' + esc(t('retry')) + '</button>';
        }
    }

    function adoptMenu(d) {
        const cats = Array.isArray(d.categories) ? d.categories : [];
        const rawItems = Array.isArray(d.items) ? d.items : [];
        const items = [];
        rawItems.forEach(it => {
            if (it.is_available === false || it.available === false) return;
            const id = Number(it.id);
            if (!id) return;
            const sizes = [];
            if (it.sizes && typeof it.sizes === 'object') {
                Object.keys(it.sizes).forEach(k => {
                    const s = it.sizes[k];
                    if (!s) return;
                    const price = Number(typeof s === 'object' ? s.price : s) || 0;
                    const avail = typeof s === 'object' ? (s.available !== false && s.available !== 0 && s.available !== '0') : true;
                    if (price > 0 && avail) sizes.push({ key: k, price: price });
                });
            }
            const veg = it.is_veg === true || it.is_veg === 1 || it.is_veg === '1' || it.veg === true;
            const best = it.is_bestseller === true || it.is_bestseller === 1 || it.is_bestseller === '1' || it.best === true;
            const rec = it.is_recommended === true || it.is_recommended === 1 || it.is_recommended === '1' || it.rec === true;
            items.push({
                id: id,
                cat: Number(it.category_id || it.cat || 0) || it.cat || 0,
                name: it.name || '',
                desc: it.description || it.desc || '',
                portion: it.portion_info || it.portion || '',
                price: Number(it.price) || 0,
                veg: veg,
                best: best,
                rec: rec,
                image: it.image_url || it.image || '',
                sizes: sizes
            });
        });
        R.categories = cats.map(c => ({ id: Number(c.id) || c.id, name: c.name || '', count: Number(c.count) || 0 }));
        R.items = items;
        R.signature = d.signature || R.signature;
        state.cart = loadCart();
        saveCart();
        rebuildCats();
    }

    function autoLoadMenu(force) {
        if (state.autoLoadInFlight) return;
        if (state.autoLoadDone && !force) return;
        state.autoLoadInFlight = true;
        setLoadState('loading', t('loading'));
        fetch(MENU_API + '?slug=' + encodeURIComponent(R.slug), { credentials: 'same-origin' })
            .then(r => r.json())
            .then(d => {
                state.autoLoadInFlight = false;
                if (!d || d.ok !== true || !Array.isArray(d.categories) || !Array.isArray(d.items)) throw new Error('bad');
                const sig = d.signature || '';
                if (force || (sig && sig !== R.signature)) {
                    adoptMenu(d);
                    state.autoLoadDone = true;
                    renderAll();
                    if (force || state.autoLoadDone) toast(t('menu_updated'));
                }
                setLoadState('hidden');
                state.autoLoadDone = true;
            })
            .catch(() => {
                state.autoLoadInFlight = false;
                setLoadState('error', t('load_error'));
            });
    }

    // ── Render all ────────────────────────────────
    function renderAll() {
        renderChips();
        renderFilters();
        renderExplore();
        renderRecommended();
        renderList();
        renderReviews();
        renderBanner();
        renderDock();
        renderTabbar();
        updateSearchUi();
        updateSticky();
    }

    function clearSearch(q) {
        state.q = '';
        updateSearchUi();
        renderExplore();
        renderRecommended();
        renderList();
        updateSticky();
        const el = $(q === 'search2' ? '#search2' : '#search');
        if (el) el.focus();
    }

    // ── Events ────────────────────────────────────
    document.addEventListener('click', e => {
        const dsSize = e.target.closest('[data-ds-size]');
        if (dsSize && state.sheet === 'detail') { selectDetailSize(dsSize.dataset.dsSize); return; }

        const dsAct = e.target.closest('[data-ds-act]');
        if (dsAct && state.detail) {
            const it = itemById(state.detail.id);
            if (it) {
                const size = state.detail.size || '';
                if (dsAct.dataset.dsAct === 'add') addVariant(it.id, size, 1);
                else if (dsAct.dataset.dsAct === 'inc') addVariant(it.id, size, 1, true);
                else if (dsAct.dataset.dsAct === 'dec') changeVariant(variantKey(it.id, size), -1);
            }
            return;
        }

        const el = e.target.closest('[data-action]');
        if (!el) {
            const dish = e.target.closest('.dish[data-dish-id]');
            if (dish && state.sheet !== 'detail') openDetail(dish.dataset.dishId);
            return;
        }
        const action = el.dataset.action;

        switch (action) {
            case 'add': addVariant(el.dataset.id, '', 1); break;
            case 'inc': incDish(el.dataset.id); break;
            case 'dec': decDish(el.dataset.id); break;
            case 'open-detail': if (state.sheet !== 'detail') openDetail(el.dataset.id); break;
            case 'open-size': openSize(el.dataset.id); break;
            case 'open-menu': openMenuSheet(); break;
            case 'open-reviews': openReviewsSheet(); break;
            case 'close': closeSheet(); break;
            case 'jump': jumpTo(el.dataset.jump); break;
            case 'filter': toggleFilter(el.dataset.filter); break;
            case 'banner': goBanner(Number(el.dataset.i) || 0); break;
            case 'tab': setTab(el.dataset.tab); break;
            case 'ordertype': setOrderType(el.dataset.type); break;
            case 'star': pickStar(el.dataset.star); break;
            case 'rate-now': rateNow(); break;
            case 'clear-search': {
                const box = el.closest('.search');
                const inp = box ? $('input', box) : null;
                clearSearch(inp ? inp.id : 'search');
                break;
            }
            case 'clear-filters': clearFilters(); break;
            case 'add-size':
                addVariant(el.dataset.id, el.dataset.size, 1);
                closeSheet();
                break;
            case 'cart-inc': changeVariant(el.dataset.key, 1); break;
            case 'cart-dec': changeVariant(el.dataset.key, -1); break;
            case 'place-order': placeOrder(); break;
            case 'submit-review': submitReview(); break;
            case 'retry-load': autoLoadMenu(true); break;
            case 'back-menu':
                state.lastOrder = null;
                setTab('menu');
                break;
            default: break;
        }
    });

    document.addEventListener('input', e => {
        const tgt = e.target;
        if (tgt.id === 'search' || tgt.id === 'search2') { setSearch(tgt.value); return; }
        if (tgt.dataset && tgt.dataset.rfield) {
            state.review[tgt.dataset.rfield] = tgt.value;
            return;
        }
        if (tgt.dataset && tgt.dataset.field) {
            state.form[tgt.dataset.field] = tgt.value;
        }
    });

    document.addEventListener('keydown', e => {
        if (e.key === 'Escape' && state.sheet) { closeSheet(); return; }
        if ((e.key === 'Enter' || e.key === ' ') && e.target.classList && e.target.classList.contains('b-spot')) {
            e.preventDefault();
            openDetail(e.target.dataset.id);
        }
    });

    scrollEl.addEventListener('scroll', updateSticky, { passive: true });

    // ── Init ──────────────────────────────────────
    rebuildCats();
    state.cart = loadCart();
    renderAll();
    setTab('menu');
    if (R.autoLoad) autoLoadMenu(false);
})();
</script>
</body>
</html>
