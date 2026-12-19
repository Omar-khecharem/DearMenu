<?php declare(strict_types=1);

/**
 * DearMenu – Settings Panel
 * PHP 8.2 + PDO + Tailwind CSS 3.x
 */

session_start();

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/locales.php';
require_once __DIR__ . '/config/schema.php';

// Generate CSRF token if not present
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ── Auth gate ──────────────────────────────────────────
if (empty($_SESSION['user_id'])) {
    header('Location: /login');
    exit;
}

// ── CSRF verification for POST requests ────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        // For AJAX requests, return JSON error
        if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')
            || !empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
            header('Content-Type: application/json');
            http_response_code(419);
            echo json_encode(['ok' => false, 'err' => 'CSRF token mismatch']);
            exit;
        }
        http_response_code(419);
        echo 'CSRF token validation failed.';
        exit;
    }
}

$db = Database::getInstance();
dm_ensure_schema($db);

// ── Fetch restaurant ───────────────────────────────────
$restaurant = $db->fetchOne(
    'SELECT * FROM restaurants WHERE user_id = :uid LIMIT 1',
    ['uid' => (int)$_SESSION['user_id']]
);

if (!$restaurant) {
    $restaurant = [
        'id'              => 1,
        'user_id'         => 1,
        'name'            => 'Starbucks India',
        'slug'            => 'starbucks-india',
        'address'         => 'Phoenix Marketcity, Kurla, Mumbai',
        'google_maps_url' => null,
        'phone_number'    => '+91 98765 43210',
        'order_channel'   => 'whatsapp',
        'country'         => 'India',
        'region'          => null,
        'currency_code'   => 'INR',
        'currency_symbol' => dm_currency_symbol('INR'),
        'theme_color'     => 'wine',
        'promo_active'    => 1,
        'promo_text'      => 'Buy any Grande beverage, get a Tall free - 4-6 PM',
        'auto_load'       => 1,
        'place_type'      => 'cafe',
        'language'        => 'en',
    ];
}

$autoLoad = isset($restaurant['auto_load']) ? ((int)$restaurant['auto_load'] === 1) : true;

// ── Counts ─────────────────────────────────────────────
$itemCount = (int)($db->fetchOne(
    'SELECT COUNT(*) AS cnt FROM menu_items WHERE restaurant_id = :rid',
    ['rid' => $restaurant['id']]
)['cnt'] ?? 0);
if ($itemCount === 0) $itemCount = 42;

$catCount = (int)($db->fetchOne(
    'SELECT COUNT(*) AS cnt FROM categories WHERE restaurant_id = :rid',
    ['rid' => $restaurant['id']]
)['cnt'] ?? 0);
if ($catCount === 0) $catCount = 3;

$ordersCount = (int)($db->fetchOne(
    'SELECT COUNT(*) AS cnt FROM orders WHERE restaurant_id = :rid',
    ['rid' => $restaurant['id']]
)['cnt'] ?? 0);

// ── Handle POST ────────────────────────────────────────
$success = '';
$error   = '';

// ── AJAX: logo upload (must be before main POST + HTML) ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'upload_logo') {
    header('Content-Type: application/json');
    if (isset($_FILES['logo']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['logo'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg','jpeg','png','webp','gif'];
        if (in_array($ext, $allowed) && $file['size'] <= 5*1024*1024) {
            $dir = __DIR__ . '/uploads/logo/';
            if (!is_dir($dir)) mkdir($dir, 0755, true);
            $fname = 'logo_' . $restaurant['id'] . '_' . time() . '.' . $ext;
            move_uploaded_file($file['tmp_name'], $dir . $fname);
            $url = 'uploads/logo/' . $fname;
            $db->query('UPDATE restaurants SET logo_url = :u WHERE id = :id', ['u' => $url, 'id' => $restaurant['id']]);
            echo json_encode(['ok' => true, 'url' => $url]);
        } else {
            echo json_encode(['ok' => false, 'err' => 'Invalid file type or too large (max 5MB)']);
        }
    } else {
        echo json_encode(['ok' => false, 'err' => 'No file uploaded']);
    }
    exit;
}

// ── AJAX: logo remove ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'remove_logo') {
    header('Content-Type: application/json');
    $db->query('UPDATE restaurants SET logo_url = NULL WHERE id = :id', ['id' => $restaurant['id']]);
    echo json_encode(['ok' => true]);
    exit;
}

// ── AJAX: theme_color update (must be before main POST + HTML) ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_theme') {
    header('Content-Type: application/json');
    $color = $_POST['theme_color'] ?? '';
    $allowed = ['forest','terracotta','charcoal','wine','ocean','amber'];
    if (in_array($color, $allowed, true)) {
        $db->query('UPDATE restaurants SET theme_color = :tc WHERE id = :id', ['tc' => $color, 'id' => $restaurant['id']]);
        echo json_encode(['ok' => true, 'color' => $color]);
    } else {
        http_response_code(400);
        echo json_encode(['ok' => false]);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        $name         = trim($_POST['restaurant_name'] ?? '');
        $address      = trim($_POST['address'] ?? '');
        $phone        = trim($_POST['phone_number'] ?? '');
        $orderChannel = $_POST['order_channel'] ?? 'whatsapp';

        if ($name === '' || $address === '' || $phone === '') {
            $error = 'All fields are required.';
        } else {
            $db->query(
                'UPDATE restaurants SET name = :n, address = :a, phone_number = :p, order_channel = :oc WHERE id = :id',
                ['n' => $name, 'a' => $address, 'p' => $phone, 'oc' => $orderChannel, 'id' => $restaurant['id']]
            );
            $restaurant['name']         = $name;
            $restaurant['address']      = $address;
            $restaurant['phone_number'] = $phone;
            $restaurant['order_channel'] = $orderChannel;
            $success = 'Profile updated successfully.';
        }
    }

    if ($action === 'update_google_maps') {
        $mapsLink = trim((string)($_POST['google_maps_url'] ?? ''));

        if ($mapsLink === '') {
            $error = 'Google Maps link is required.';
        } elseif (
            !filter_var($mapsLink, FILTER_VALIDATE_URL)
            || !preg_match('~^https?://([a-z0-9-]+\.)*(google\.[a-z.]+|goo\.gl)/~i', $mapsLink)
        ) {
            $error = 'Please paste a valid Google Maps link (e.g. https://maps.app.goo.gl/...).';
        } else {
            $db->query(
                'UPDATE restaurants SET google_maps_url = :u WHERE id = :id',
                ['u' => $mapsLink, 'id' => $restaurant['id']]
            );
            $restaurant['google_maps_url'] = $mapsLink;
            $success = 'Google Maps link updated.';
        }
    }

    if ($action === 'update_promo') {
        $active  = isset($_POST['promo_active']) ? 1 : 0;
        $text    = trim($_POST['promo_text'] ?? '');

        $db->query(
            'UPDATE restaurants SET promo_active = :pa, promo_text = :pt WHERE id = :id',
            ['pa' => $active, 'pt' => $text, 'id' => $restaurant['id']]
        );
        $restaurant['promo_active'] = $active;
        $restaurant['promo_text']   = $text;
        $success = 'Promotion updated.';
    }

    if ($action === 'update_auto_load') {
        $newAutoLoad = ((string)($_POST['auto_load'] ?? '0') === '1') ? 1 : 0;
        $db->query(
            'UPDATE restaurants SET auto_load = :al WHERE id = :id',
            ['al' => $newAutoLoad, 'id' => $restaurant['id']]
        );
        $restaurant['auto_load'] = $newAutoLoad;
        $autoLoad = ($newAutoLoad === 1);
        $success = $autoLoad ? 'Auto Load enabled.' : 'Auto Load disabled.';
    }

    if ($action === 'update_currency') {
        $currencies = dm_currencies();
        $code = strtoupper(trim((string)($_POST['currency'] ?? 'INR')));
        if (isset($currencies[$code])) {
            $db->query(
                'UPDATE restaurants SET currency_code = :cc, currency_symbol = :cs WHERE id = :id',
                ['cc' => $currencies[$code]['code'], 'cs' => $currencies[$code]['symbol'], 'id' => $restaurant['id']]
            );
            $restaurant['currency_code']   = $currencies[$code]['code'];
            $restaurant['currency_symbol'] = $currencies[$code]['symbol'];
            $success = 'Currency updated.';
        }
    }

    if ($action === 'update_locale') {
        $currencies = dm_currencies();
        $languages = dm_languages();
        $destKey = trim((string)($_POST['destination'] ?? 'keep'));
        $currencyCode = strtoupper(trim((string)($_POST['currency'] ?? '')));
        $languageCode = strtolower(trim((string)($_POST['language'] ?? '')));

        $newCountry = (string)($restaurant['country'] ?? 'India');
        $newRegion = $restaurant['region'] ?? null;
        $valid = true;

        if ($destKey !== 'keep') {
            $dest = dm_destination($destKey);
            if ($dest === null) {
                $valid = false;
                $error = 'Please select a valid country or destination.';
            } else {
                $newCountry = $dest['country'];
                $newRegion = $dest['region'];
            }
        }
        if (!isset($currencies[$currencyCode])) {
            $valid = false;
            $error = 'Please select a valid currency.';
        }
        if (!isset($languages[$languageCode])) {
            $valid = false;
            $error = 'Please select a valid menu language.';
        }

        if ($valid) {
            $db->query(
                'UPDATE restaurants
                 SET country = :country, region = :region, currency_code = :cc,
                     currency_symbol = :cs, language = :lang
                 WHERE id = :id',
                [
                    'country' => $newCountry,
                    'region'  => $newRegion,
                    'cc'      => $currencies[$currencyCode]['code'],
                    'cs'      => $currencies[$currencyCode]['symbol'],
                    'lang'    => $languageCode,
                    'id'      => $restaurant['id'],
                ]
            );
            $restaurant['country']         = $newCountry;
            $restaurant['region']          = $newRegion;
            $restaurant['currency_code']   = $currencies[$currencyCode]['code'];
            $restaurant['currency_symbol'] = $currencies[$currencyCode]['symbol'];
            $restaurant['language']        = $languageCode;
            $success = 'Location, currency and menu language updated.';
        }
    }

    if ($action === 'update_services') {
        $dineIn  = isset($_POST['service_dine_in']) ? 1 : 0;
        $take    = isset($_POST['service_takeaway']) ? 1 : 0;
        $deliver = isset($_POST['service_delivery']) ? 1 : 0;

        if ($dineIn + $take + $deliver === 0) {
            $error = 'Keep at least one order type enabled.';
        } else {
            $db->query(
                'UPDATE restaurants
                 SET service_dine_in = :di, service_takeaway = :tk, service_delivery = :dl
                 WHERE id = :id',
                ['di' => $dineIn, 'tk' => $take, 'dl' => $deliver, 'id' => $restaurant['id']]
            );
            $restaurant['service_dine_in']  = $dineIn;
            $restaurant['service_takeaway'] = $take;
            $restaurant['service_delivery'] = $deliver;
            $success = 'Order types updated.';
        }
    }

    if ($action === 'update_reviews') {
        $reviewsOn = ((string)($_POST['reviews_enabled'] ?? '0') === '1') ? 1 : 0;
        $db->query(
            'UPDATE restaurants SET reviews_enabled = :re WHERE id = :id',
            ['re' => $reviewsOn, 'id' => $restaurant['id']]
        );
        $restaurant['reviews_enabled'] = $reviewsOn;
        $success = $reviewsOn ? 'Guest reviews enabled.' : 'Guest reviews disabled.';
    }

    if ($action === 'save_ad') {
        $adId   = (int)($_POST['ad_id'] ?? 0);
        $title  = mb_substr(trim((string)($_POST['ad_title'] ?? '')), 0, 120, 'UTF-8');
        $body   = mb_substr(trim((string)($_POST['ad_body'] ?? '')), 0, 255, 'UTF-8');
        $image  = trim((string)($_POST['ad_image'] ?? ''));
        $link   = dm_safe_url((string)($_POST['ad_link'] ?? ''));
        $button = mb_substr(trim((string)($_POST['ad_button'] ?? '')), 0, 40, 'UTF-8');
        $active = isset($_POST['ad_active']) ? 1 : 0;

        if ($image !== '' && !preg_match('#^(https?://|/)#i', $image)) {
            $image = '';
        }
        if ($title === '' && $body === '' && $image === '') {
            $error = 'Add a title, text or image for the ad.';
        } elseif ($adId > 0) {
            $db->query(
                'UPDATE restaurant_ads
                 SET title = :t, body = :b, image_url = :img, link_url = :lk, button_text = :bt, is_active = :ac
                 WHERE id = :id AND restaurant_id = :rid',
                ['t' => $title, 'b' => $body, 'img' => $image, 'lk' => $link, 'bt' => $button, 'ac' => $active, 'id' => $adId, 'rid' => $restaurant['id']]
            );
            $success = 'Ad updated.';
        } else {
            $db->insert(
                'INSERT INTO restaurant_ads (restaurant_id, title, body, image_url, link_url, button_text, is_active)
                 VALUES (:rid, :t, :b, :img, :lk, :bt, :ac)',
                ['rid' => $restaurant['id'], 't' => $title, 'b' => $body, 'img' => $image, 'lk' => $link, 'bt' => $button, 'ac' => $active]
            );
            $success = 'Ad added.';
        }
    }

    if ($action === 'delete_ad') {
        $adId = (int)($_POST['ad_id'] ?? 0);
        if ($adId > 0) {
            $db->query(
                'DELETE FROM restaurant_ads WHERE id = :id AND restaurant_id = :rid',
                ['id' => $adId, 'rid' => $restaurant['id']]
            );
            $success = 'Ad removed.';
        }
    }

    if ($action === 'toggle_ad') {
        $adId = (int)($_POST['ad_id'] ?? 0);
        if ($adId > 0) {
            $db->query(
                'UPDATE restaurant_ads SET is_active = IF(is_active = 1, 0, 1)
                 WHERE id = :id AND restaurant_id = :rid',
                ['id' => $adId, 'rid' => $restaurant['id']]
            );
            $success = 'Ad visibility updated.';
        }
    }

    if ($action === 'signout') {
        session_destroy();
        header('Location: /login');
        exit;
    }
}

// ── Fetch ads for the Ads manager ──────────────────────
$adsList = [];
try {
    $adsList = $db->fetchAll(
        'SELECT id, title, body, image_url, link_url, button_text, is_active
         FROM restaurant_ads
         WHERE restaurant_id = :rid
         ORDER BY sort_order ASC, id ASC',
        ['rid' => $restaurant['id']]
    );
} catch (Throwable $e) {
    $adsList = [];
}

// ── Theme mapping ──────────────────────────────────────
$themeMap = [
    'forest'     => '#046A38', 'terracotta' => '#C85A32', 'charcoal'   => '#2B2B2B',
    'wine'       => '#722F37', 'ocean'      => '#1D5D9B', 'amber'      => '#C68B59',
];
$themeHex = $themeMap[$restaurant['theme_color']] ?? '#722F37';

$placeLabels = [
    'cafe' => 'CAFE', 'restaurant' => 'RESTAURANT', 'hotel' => 'HOTEL',
    'bar' => 'BAR', 'ice_cream' => 'ICE CREAM', 'juice_corner' => 'JUICE CORNER',
];
$placeLabel = $placeLabels[$restaurant['place_type']] ?? 'RESTAURANT';

$destinations = dm_destinations();
$currencies = dm_currencies();
$languages = dm_languages();
$currentCountry = (string)($restaurant['country'] ?? 'India');
$currentRegion = trim((string)($restaurant['region'] ?? ''));
$currentDestination = dm_destination_from_country_region($currentCountry, $currentRegion !== '' ? $currentRegion : null);
$currentDestKey = $currentDestination !== null ? $currentDestination['key'] : 'keep';
$currentDestLabel = $currentDestination !== null
    ? $currentDestination['label']
    : trim($currentCountry . ($currentRegion !== '' ? ', ' . $currentRegion : ''));
$currentCurrency = dm_restaurant_currency_code($restaurant);
$currentLanguage = dm_normalize_language((string)($restaurant['language'] ?? 'en'));

$activeNav = 'Settings';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost:8000';
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$baseURL   = $scheme . '://' . $host . '/' . $restaurant['slug'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>DearMenu – Settings</title>
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <?php require __DIR__ . '/assets/skeleton_boot.php'; ?>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        html, body { height: 100%; overflow: hidden; }
        .nav-item.active { background: #F3F4F6; color: #111827; font-weight: 600; }
        .theme-btn.active { ring-color: #111827; }
        .toggle-track { transition: background-color .2s; }
        .toast { transform: translateY(100%); opacity: 0; transition: all .3s cubic-bezier(.4,0,.2,1); }
        .toast.show { transform: translateY(0); opacity: 1; }
        .sidebar-overlay{opacity:0;pointer-events:none;transition:opacity .3s}
        .sidebar-overlay.open{opacity:1;pointer-events:auto}
        .sidebar-mobile{transform:translateX(-100%);transition:transform .3s cubic-bezier(.4,0,.2,1)}
        .sidebar-mobile.open{transform:translateX(0)}
        .hide-scroll::-webkit-scrollbar{width:0} .hide-scroll{-ms-overflow-style:none;scrollbar-width:none}
    </style>
</head>
<body class="bg-gray-50">

<div class="flex h-screen">

    <!-- ══════════════════════════════════════════════════ -->
    <!-- SIDEBAR DESKTOP                                    -->
    <!-- ══════════════════════════════════════════════════ -->
    <aside class="hidden lg:flex w-60 bg-white border-r border-gray-200 h-screen flex-shrink-0 flex-col">
        <div class="px-6 py-5 border-b border-gray-100 flex-shrink-0">
            <a href="/live-preview" class="flex items-center gap-2">
                <svg class="w-7 h-7 text-gray-900" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 2v7c0 1.1.9 2 2 2h4a2 2 0 0 0 2-2V2"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M7 2v20"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 15V2a5 5 0 0 0-5 5v6c0 1.1.9 2 2 2h3zm0 0v7"/>
                </svg>
                <span class="text-xl font-bold text-gray-900 tracking-tight">DearMenu</span>
            </a>
        </div>
        <nav class="flex-1 px-3 py-4 space-y-1 overflow-y-auto hide-scroll">
            <?php
            $navItems = [
                ['icon'=>'M4 6h16M4 12h16M4 18h7','label'=>'Menu Builder','url'=>'/menu-builder'],
                ['icon'=>'M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2M9 5a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2M9 5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2','label'=>'POS','url'=>'/pos'],
                ['icon'=>'M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2M9 5a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2M9 5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01','label'=>'Orders','url'=>'/orders'],
                ['icon'=>'M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0z M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z','label'=>'Live Preview','url'=>'/live-preview'],
                ['icon'=>'M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 0 0 1-1V5a1 1 0 0 0-1-1H5a1 1 0 0 0-1 1v2a1 1 0 0 0 1 1zm12 0h2a1 1 0 0 0 1-1V5a1 1 0 0 0-1-1h-2a1 1 0 0 0-1 1v2a1 1 0 0 0 1 1zM5 20h2a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1H5a1 1 0 0 0-1 1v2a1 1 0 0 0 1 1z','label'=>'QR Code','url'=>'/qr-codes'],
                ['icon'=>'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 0 0 2.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 0 0 1.066 2.573c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 0 0-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 0 0-2.573 1.066c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 0 0-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37.996.608 2.296.07 2.572-1.065z M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0z','label'=>'Settings','url'=>'/settings'],
            ];
            foreach ($navItems as $item):
                $isActive = $item['label'] === $activeNav;
            ?>
                <a href="<?= $item['url'] ?>" class="nav-item flex items-center gap-3 px-4 py-3 text-sm font-medium text-gray-700 rounded-lg hover:bg-gray-50 transition <?= $isActive ? 'active' : '' ?>">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="<?= $item['icon'] ?>"/>
                    </svg>
                    <?= $item['label'] ?>
                    <?php if ($item['label'] === 'Orders'): ?>
                        <span id="orders-nav-count" class="ml-auto inline-flex min-w-[22px] items-center justify-center rounded-full bg-red-500 px-1.5 py-0.5 text-[10px] font-bold leading-none text-white" title="Total orders"><?= $ordersCount ?></span>
                    <?php elseif ($isActive): ?>
                        <span class="ml-auto w-1.5 h-1.5 rounded-full bg-gray-900"></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>
        <div class="px-4 py-4 border-t border-gray-100 flex-shrink-0">
            <div class="flex items-center gap-3">
                <div class="w-8 h-8 rounded-full bg-gray-100 text-gray-700 flex items-center justify-center text-xs font-bold flex-shrink-0 overflow-hidden border border-gray-200">
                    <?php if (!empty($restaurant['logo_url'])): ?>
                        <img src="<?= htmlspecialchars($restaurant['logo_url'], ENT_QUOTES, 'UTF-8') ?>" alt="" class="w-full h-full object-cover">
                    <?php else: ?>
                        <?= strtoupper(substr($restaurant['name'], 0, 1)) ?>
                    <?php endif; ?>
                </div>
                <div class="min-w-0">
                    <p class="text-sm font-medium text-gray-900 truncate"><?= htmlspecialchars($restaurant['name'], ENT_QUOTES, 'UTF-8') ?></p>
                    <p class="text-xs text-gray-400 truncate"><?= $placeLabel ?> · <?= $itemCount ?> items</p>
                </div>
            </div>
        </div>
    </aside>

    <!-- ═══ SIDEBAR MOBILE ═══ -->
    <div id="sidebar-overlay" class="sidebar-overlay fixed inset-0 bg-black/40 z-40 lg:hidden" onclick="toggleSidebar()"></div>
    <aside id="sidebar-mobile" class="sidebar-mobile fixed top-0 left-0 w-72 h-full bg-white z-50 lg:hidden flex flex-col shadow-xl">
        <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between flex-shrink-0">
            <a href="/live-preview" class="flex items-center gap-2">
                <svg class="w-7 h-7 text-gray-900" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 2v7c0 1.1.9 2 2 2h4a2 2 0 0 0 2-2V2"/><path stroke-linecap="round" stroke-linejoin="round" d="M7 2v20"/><path stroke-linecap="round" stroke-linejoin="round" d="M21 15V2a5 5 0 0 0-5 5v6c0 1.1.9 2 2 2h3zm0 0v7"/></svg>
                <span class="text-xl font-bold text-gray-900">DearMenu</span>
            </a>
            <button onclick="toggleSidebar()" class="p-2 rounded-lg hover:bg-gray-100"><svg class="w-5 h-5 text-gray-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg></button>
        </div>
        <nav class="flex-1 px-3 py-4 space-y-1 overflow-y-auto hide-scroll">
            <?php foreach ($navItems as $item): $isActive = $item['label']===$activeNav; ?>
                <a href="<?= $item['url'] ?>" class="nav-item flex items-center gap-3 px-4 py-3 text-sm font-medium text-gray-700 rounded-lg hover:bg-gray-50 transition <?= $isActive?'active':'' ?>">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="<?= $item['icon'] ?>"/></svg>
                    <?= $item['label'] ?>
                    <?php if ($item['label'] === 'Orders'): ?>
                        <span id="orders-nav-count-mobile" class="ml-auto inline-flex min-w-[22px] items-center justify-center rounded-full bg-red-500 px-1.5 py-0.5 text-[10px] font-bold leading-none text-white" title="Total orders"><?= $ordersCount ?></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>
    </aside>

    <!-- ══════════════════════════════════════════════════ -->
    <!-- MAIN CONTENT                                      -->
    <!-- ══════════════════════════════════════════════════ -->
    <main class="flex-1 flex flex-col h-screen overflow-hidden">
        <!-- Header -->
        <div class="bg-white border-b border-gray-200 px-4 sm:px-6 lg:px-8 py-3 sm:py-4 flex items-center justify-between flex-shrink-0 h-14 sm:h-16">
            <div class="flex items-center gap-3">
                <button onclick="toggleSidebar()" class="lg:hidden p-2 -ml-2 rounded-lg hover:bg-gray-100">
                    <svg class="w-5 h-5 text-gray-700" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
                <div>
                    <h1 class="text-base sm:text-lg font-bold text-gray-900">Settings</h1>
                    <p class="text-[11px] sm:text-xs text-gray-500">Manage your restaurant profile and preferences.</p>
                </div>
            </div>
        </div>

        <!-- Scrollable content -->
        <div class="flex-1 overflow-y-auto">

        <!-- Toast -->
        <div id="toast" class="toast fixed bottom-6 left-1/2 -translate-x-1/2 z-50 bg-gray-900 text-white text-sm font-medium px-5 py-3 rounded-xl shadow-lg flex items-center gap-2 pointer-events-none">
            <svg class="w-4 h-4 text-green-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
            <span id="toast-msg">Saved!</span>
        </div>

        <?php if ($success): ?>
            <div class="mx-8 mt-4 rounded-lg bg-green-50 border border-green-200 px-4 py-3 text-sm text-green-700 flex items-center gap-2">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                <?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="mx-8 mt-4 rounded-lg bg-red-50 border border-red-200 px-4 py-3 text-sm text-red-700">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <div class="max-w-3xl mx-auto px-8 py-8 space-y-6">

            <!-- ═══════ CARD: Logo ═══════ -->
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
                <h2 class="text-sm font-bold text-gray-900 mb-1">Restaurant logo</h2>
                <p class="text-xs text-gray-500 mb-5">This appears on your menu header and QR code.</p>

                <div class="flex items-center gap-5">
                    <div class="relative group" id="logo-dropzone">
                        <div id="logo-preview" class="w-24 h-24 rounded-2xl overflow-hidden border-2 border-dashed border-gray-300 flex items-center justify-center bg-gray-50 transition hover:border-gray-400 cursor-pointer">
                            <?php if (!empty($restaurant['logo_url'])): ?>
                                <img src="<?= htmlspecialchars($restaurant['logo_url'], ENT_QUOTES, 'UTF-8') ?>" alt="Logo" class="w-full h-full object-cover">
                            <?php else: ?>
                                <div class="flex flex-col items-center gap-1">
                                    <svg class="w-8 h-8 text-gray-300" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.409a2.25 2.25 0 013.182 0l2.909 2.909M3.75 21h16.5a2.25 2.25 0 002.25-2.25V5.25A2.25 2.25 0 0020.25 3H3.75A2.25 2.25 0 001.5 5.25v13.5A2.25 2.25 0 003.75 21z"/></svg>
                                    <span class="text-[10px] text-gray-400 font-medium">Upload</span>
                                </div>
                            <?php endif; ?>
                        </div>
                        <input type="file" id="logo-input" accept="image/*" class="hidden">
                        <div id="logo-spinner" class="hidden absolute inset-0 bg-white/80 rounded-2xl flex items-center justify-center">
                            <svg class="w-6 h-6 animate-spin text-gray-600" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>
                        </div>
                    </div>

                    <div class="flex-1">
                        <p class="text-sm font-medium text-gray-700 mb-1">Recommended</p>
                        <ul class="text-xs text-gray-500 space-y-1">
                            <li class="flex items-center gap-1.5"><svg class="w-3.5 h-3.5 text-green-500 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg> Square image, at least 256×256px</li>
                            <li class="flex items-center gap-1.5"><svg class="w-3.5 h-3.5 text-green-500 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg> PNG or SVG with transparent background</li>
                            <li class="flex items-center gap-1.5"><svg class="w-3.5 h-3.5 text-green-500 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg> Max file size: 5MB</li>
                        </ul>
                        <button type="button" id="logo-upload-btn"
                                class="mt-3 inline-flex items-center gap-1.5 text-xs font-semibold px-4 py-2 rounded-lg bg-gray-100 text-gray-700 hover:bg-gray-200 transition">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                            Choose file
                        </button>
                        <?php if (!empty($restaurant['logo_url'])): ?>
                            <button type="button" id="logo-remove-btn"
                                    class="mt-3 ml-2 inline-flex items-center gap-1 text-xs font-semibold px-3 py-2 rounded-lg text-red-500 hover:bg-red-50 transition">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                                Remove
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- ═══════ CARD: Profile ═══════ -->
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
                <h2 class="text-sm font-bold text-gray-900 mb-5">Profile</h2>
                <form method="POST" action="">
                    <input type="hidden" name="_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="update_profile">

                    <div class="space-y-4">
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1.5">Restaurant name</label>
                            <input type="text" name="restaurant_name"
                                   value="<?= htmlspecialchars($restaurant['name'], ENT_QUOTES, 'UTF-8') ?>"
                                   class="w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-gray-900 focus:border-transparent transition">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1.5">Address</label>
                            <input type="text" name="address"
                                   value="<?= htmlspecialchars($restaurant['address'], ENT_QUOTES, 'UTF-8') ?>"
                                   class="w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-gray-900 focus:border-transparent transition">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1.5">WhatsApp number</label>
                            <input type="tel" name="phone_number"
                                   value="<?= htmlspecialchars($restaurant['phone_number'], ENT_QUOTES, 'UTF-8') ?>"
                                   class="w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-gray-900 focus:border-transparent transition">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1.5">Order channel</label>
                            <div class="grid grid-cols-2 gap-3">
                                <button type="button" data-channel-btn="whatsapp"
                                        class="channel-btn flex items-center justify-center gap-2 rounded-xl border px-4 py-3 text-sm font-medium transition
                                               <?= $restaurant['order_channel'] === 'whatsapp' ? 'bg-[#22C55E] text-white border-[#22C55E]' : 'border-gray-300 text-gray-700 bg-white hover:bg-gray-50' ?>">
                                    <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 0 1 2.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0 0 12.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 0 0 5.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 0 0-3.48-8.413z"/></svg>
                                    WhatsApp
                                </button>
                                <button type="button" data-channel-btn="telegram"
                                        class="channel-btn flex items-center justify-center gap-2 rounded-xl border px-4 py-3 text-sm font-medium transition
                                               <?= $restaurant['order_channel'] === 'telegram' ? 'bg-[#22C55E] text-white border-[#22C55E]' : 'border-gray-300 text-gray-700 bg-white hover:bg-gray-50' ?>">
                                    <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M11.944 0A12 12 0 0 0 0 12a12 12 0 0 0 12 12 12 12 0 0 0 12-12A12 12 0 0 0 12 0a12 12 0 0 0-.056 0zm4.962 7.224c.1-.002.321.023.465.14a.506.506 0 0 1 .171.325c.016.093.036.306.02.472-.18 1.898-.962 6.502-1.36 8.627-.168.9-.499 1.201-.82 1.23-.696.065-1.225-.46-1.9-.902-1.056-.693-1.653-1.124-2.678-1.8-1.185-.78-.417-1.21.258-1.91.177-.184 3.247-2.977 3.307-3.23.007-.032.014-.15-.056-.212s-.174-.041-.249-.024c-.106.024-1.793 1.14-5.061 3.345-.479.33-.913.49-1.302.48-.428-.008-1.252-.241-1.865-.44-.752-.245-1.349-.374-1.297-.789.027-.216.325-.437.893-.663 3.498-1.524 5.83-2.529 6.998-3.014 3.332-1.386 4.025-1.627 4.476-1.635z"/></svg>
                                    Telegram
                                </button>
                            </div>
                            <input type="hidden" id="order_channel_input" name="order_channel"
                                   value="<?= htmlspecialchars($restaurant['order_channel'], ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                    </div>

                    <button type="submit" class="mt-5 bg-[#111827] text-white text-sm font-semibold rounded-xl px-6 py-2.5 hover:bg-gray-800 transition">
                        Save profile
                    </button>
                </form>
            </div>

            <!-- ═══════ CARD: Promotions & Ads ═══════ -->
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
                <h2 class="text-sm font-bold text-gray-900 mb-5">Promotions & Ads</h2>
                <form method="POST" action="">
                    <input type="hidden" name="_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="update_promo">
                    <div class="flex items-center justify-between mb-4">
                        <span class="text-sm text-gray-700">Enable promotional banner</span>
                        <button type="button" id="promo-toggle"
                                class="relative inline-flex h-6 w-11 items-center rounded-full transition toggle-track
                                       <?= $restaurant['promo_active'] ? 'bg-[#22C55E]' : 'bg-gray-300' ?>">
                            <span class="inline-block h-4 w-4 transform rounded-full bg-white shadow transition
                                         <?= $restaurant['promo_active'] ? 'translate-x-6' : 'translate-x-1' ?>"></span>
                        </button>
                        <input type="hidden" id="promo_active_input" name="promo_active"
                               value="<?= $restaurant['promo_active'] ? '1' : '0' ?>">
                    </div>
                    <div id="promo-fields" class="<?= $restaurant['promo_active'] ? '' : 'hidden' ?>">
                        <label class="block text-xs font-semibold text-gray-700 mb-1.5">Promotion text</label>
                        <input type="text" name="promo_text"
                               value="<?= htmlspecialchars($restaurant['promo_text'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                               placeholder="e.g. Buy any Grande beverage, get a Tall free - 4-6 PM"
                               class="w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-gray-900 focus:border-transparent transition">
                    </div>
                    <button type="submit" class="mt-4 bg-[#111827] text-white text-sm font-semibold rounded-xl px-6 py-2.5 hover:bg-gray-800 transition">
                        Save promotion
                    </button>
                </form>
            </div>

            <!-- ═══════ CARD: Order types & reviews ═══════ -->
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
                <h2 class="text-sm font-bold text-gray-900 mb-1">Order types &amp; guest reviews</h2>
                <p class="text-xs text-gray-500 mb-5">Choose how customers can order from your public menu, and whether guests can leave reviews.</p>

                <form method="POST" action="">
                    <input type="hidden" name="_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="update_services">
                    <div class="space-y-3">
                        <label class="flex items-center justify-between gap-4 rounded-xl border border-gray-200 px-4 py-3 cursor-pointer">
                            <span>
                                <span class="block text-sm font-medium text-gray-800">Dine-in</span>
                                <span class="block text-[11px] text-gray-400">Guests at a table order to their table</span>
                            </span>
                            <input type="checkbox" name="service_dine_in" value="1" class="h-5 w-5 rounded border-gray-300" style="accent-color:#111827" <?= (int)($restaurant['service_dine_in'] ?? 1) === 1 ? 'checked' : '' ?>>
                        </label>
                        <label class="flex items-center justify-between gap-4 rounded-xl border border-gray-200 px-4 py-3 cursor-pointer">
                            <span>
                                <span class="block text-sm font-medium text-gray-800">Takeaway</span>
                                <span class="block text-[11px] text-gray-400">Pick up at the counter</span>
                            </span>
                            <input type="checkbox" name="service_takeaway" value="1" class="h-5 w-5 rounded border-gray-300" style="accent-color:#111827" <?= (int)($restaurant['service_takeaway'] ?? 1) === 1 ? 'checked' : '' ?>>
                        </label>
                        <label class="flex items-center justify-between gap-4 rounded-xl border border-gray-200 px-4 py-3 cursor-pointer">
                            <span>
                                <span class="block text-sm font-medium text-gray-800">Delivery</span>
                                <span class="block text-[11px] text-gray-400">Address and phone required at checkout</span>
                            </span>
                            <input type="checkbox" name="service_delivery" value="1" class="h-5 w-5 rounded border-gray-300" style="accent-color:#111827" <?= (int)($restaurant['service_delivery'] ?? 1) === 1 ? 'checked' : '' ?>>
                        </label>
                    </div>
                    <button type="submit" class="mt-4 bg-[#111827] text-white text-sm font-semibold rounded-xl px-6 py-2.5 hover:bg-gray-800 transition">
                        Save order types
                    </button>
                </form>

                <form method="POST" action="" class="mt-5 pt-5 border-t border-gray-100">
                    <input type="hidden" name="_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="update_reviews">
                    <div class="flex items-center justify-between gap-4">
                        <div>
                            <span class="text-sm font-medium text-gray-700">Guest reviews</span>
                            <p class="text-[11px] text-gray-400 mt-0.5">Show ratings and let guests submit a review from the menu</p>
                        </div>
                        <input type="hidden" name="reviews_enabled" value="0">
                        <input type="checkbox" name="reviews_enabled" value="1" class="h-5 w-5 rounded border-gray-300" style="accent-color:#111827" <?= (int)($restaurant['reviews_enabled'] ?? 1) === 1 ? 'checked' : '' ?>>
                    </div>
                    <button type="submit" class="mt-4 bg-[#111827] text-white text-sm font-semibold rounded-xl px-6 py-2.5 hover:bg-gray-800 transition">
                        Save reviews setting
                    </button>
                </form>
            </div>

            <!-- ═══════ CARD: Banner ads ═══════ -->
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
                <h2 class="text-sm font-bold text-gray-900 mb-1">Banner ads</h2>
                <p class="text-xs text-gray-500 mb-5">Promotional slides shown on your public menu. Add a title, text or image — no ad shown when this list is empty.</p>

                <?php if (empty($adsList)): ?>
                    <p class="text-sm text-gray-400 mb-5">No ads yet. Add your first one below.</p>
                <?php else: ?>
                    <div class="space-y-3 mb-6">
                        <?php foreach ($adsList as $ad): ?>
                            <div class="rounded-xl border border-gray-200 p-4">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="text-sm font-semibold text-gray-900 truncate"><?= htmlspecialchars($ad['title'] !== '' ? $ad['title'] : ($ad['body'] !== '' ? $ad['body'] : 'Image ad'), ENT_QUOTES, 'UTF-8') ?></p>
                                        <p class="text-[11px] text-gray-400 mt-0.5">
                                            <?= (int)$ad['is_active'] === 1 ? 'Visible' : 'Hidden' ?>
                                            <?= $ad['image_url'] !== '' ? ' · with image' : '' ?>
                                            <?= $ad['link_url'] !== '' ? ' · with link' : '' ?>
                                        </p>
                                    </div>
                                    <div class="flex items-center gap-2 flex-none">
                                        <form method="POST" action="">
                                            <input type="hidden" name="_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="action" value="toggle_ad">
                                            <input type="hidden" name="ad_id" value="<?= (int)$ad['id'] ?>">
                                            <button type="submit" class="text-[11px] font-semibold border border-gray-300 rounded-lg px-3 py-1.5 hover:bg-gray-50 transition">
                                                <?= (int)$ad['is_active'] === 1 ? 'Hide' : 'Show' ?>
                                            </button>
                                        </form>
                                        <form method="POST" action="" onsubmit="return confirm('Delete this ad?');">
                                            <input type="hidden" name="_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="action" value="delete_ad">
                                            <input type="hidden" name="ad_id" value="<?= (int)$ad['id'] ?>">
                                            <button type="submit" class="text-[11px] font-semibold border border-red-200 text-red-600 rounded-lg px-3 py-1.5 hover:bg-red-50 transition">Delete</button>
                                        </form>
                                    </div>
                                </div>
                                <details class="mt-3">
                                    <summary class="text-[11px] font-semibold text-gray-500 cursor-pointer select-none">Edit</summary>
                                    <form method="POST" action="" class="mt-3 space-y-2">
                                        <input type="hidden" name="_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="action" value="save_ad">
                                        <input type="hidden" name="ad_id" value="<?= (int)$ad['id'] ?>">
                                        <input type="text" name="ad_title" maxlength="120" value="<?= htmlspecialchars((string)$ad['title'], ENT_QUOTES, 'UTF-8') ?>" placeholder="Title" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-gray-900">
                                        <input type="text" name="ad_body" maxlength="255" value="<?= htmlspecialchars((string)$ad['body'], ENT_QUOTES, 'UTF-8') ?>" placeholder="Short text" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-gray-900">
                                        <input type="text" name="ad_image" maxlength="500" value="<?= htmlspecialchars((string)$ad['image_url'], ENT_QUOTES, 'UTF-8') ?>" placeholder="Image URL (/uploads/... or https://...)" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-gray-900">
                                        <div class="grid grid-cols-2 gap-2">
                                            <input type="text" name="ad_link" maxlength="500" value="<?= htmlspecialchars((string)$ad['link_url'], ENT_QUOTES, 'UTF-8') ?>" placeholder="Link URL (optional)" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-gray-900">
                                            <input type="text" name="ad_button" maxlength="40" value="<?= htmlspecialchars((string)$ad['button_text'], ENT_QUOTES, 'UTF-8') ?>" placeholder="Button label" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-gray-900">
                                        </div>
                                        <label class="flex items-center gap-2 text-xs text-gray-600">
                                            <input type="checkbox" name="ad_active" value="1" class="h-4 w-4 rounded border-gray-300" style="accent-color:#111827" <?= (int)$ad['is_active'] === 1 ? 'checked' : '' ?>>
                                            Visible on menu
                                        </label>
                                        <button type="submit" class="bg-[#111827] text-white text-xs font-semibold rounded-lg px-4 py-2 hover:bg-gray-800 transition">Save ad</button>
                                    </form>
                                </details>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <form method="POST" action="" class="rounded-xl border border-gray-200 p-4 space-y-2">
                    <input type="hidden" name="_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="save_ad">
                    <input type="hidden" name="ad_id" value="0">
                    <p class="text-xs font-semibold text-gray-700">Add a new ad</p>
                    <input type="text" name="ad_title" maxlength="120" placeholder="Title (e.g. Weekend brunch)" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-gray-900">
                    <input type="text" name="ad_body" maxlength="255" placeholder="Short text" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-gray-900">
                    <input type="text" name="ad_image" maxlength="500" placeholder="Image URL (/uploads/... or https://...)" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-gray-900">
                    <div class="grid grid-cols-2 gap-2">
                        <input type="text" name="ad_link" maxlength="500" placeholder="Link URL (optional)" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-gray-900">
                        <input type="text" name="ad_button" maxlength="40" placeholder="Button label" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-gray-900">
                    </div>
                    <label class="flex items-center gap-2 text-xs text-gray-600">
                        <input type="checkbox" name="ad_active" value="1" checked class="h-4 w-4 rounded border-gray-300" style="accent-color:#111827">
                        Visible on menu
                    </label>
                    <button type="submit" class="bg-[#111827] text-white text-sm font-semibold rounded-xl px-6 py-2.5 hover:bg-gray-800 transition">Add ad</button>
                </form>
            </div>

            <!-- ═══════ CARD: Auto Load ═══════ -->
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6" id="auto-load-card">
                <h2 class="text-sm font-bold text-gray-900 mb-1">Auto Load</h2>
                <p class="text-xs text-gray-500 mb-4">Automatically load all categories and available menu items when customers open your public menu. When off, the full menu still appears without auto-loading.</p>
                <form method="POST" action="">
                    <input type="hidden" name="_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="update_auto_load">
                    <div class="flex items-center justify-between gap-4">
                        <div>
                            <span class="text-sm font-medium text-gray-700">Enable Auto Load</span>
                            <p id="auto-load-state" class="text-xs text-gray-400 mt-0.5"><?= $autoLoad ? 'Enabled' : 'Disabled' ?></p>
                        </div>
                        <button type="button" id="auto-load-toggle" role="switch"
                                aria-checked="<?= $autoLoad ? 'true' : 'false' ?>" aria-label="Toggle Auto Load"
                                class="relative inline-flex h-6 w-11 flex-none items-center rounded-full transition <?= $autoLoad ? 'bg-[#22C55E]' : 'bg-gray-300' ?>">
                            <span class="inline-block h-4 w-4 transform rounded-full bg-white shadow transition <?= $autoLoad ? 'translate-x-6' : 'translate-x-1' ?>"></span>
                        </button>
                        <input type="hidden" id="auto_load_input" name="auto_load" value="<?= $autoLoad ? '1' : '0' ?>">
                    </div>
                    <button type="submit" class="mt-4 bg-[#111827] text-white text-sm font-semibold rounded-xl px-6 py-2.5 hover:bg-gray-800 transition">
                        Save Auto Load
                    </button>
                </form>
            </div>

            <!-- ═══════ CARD: Location, currency & menu language ═══════ -->
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
                <h2 class="text-sm font-bold text-gray-900 mb-1">Location, currency &amp; menu language</h2>
                <p class="text-xs text-gray-500 mb-5">Currency is suggested from your destination and can be changed manually. Menu language only applies to the customer-facing menu.</p>
                <form method="POST" action="">
                    <input type="hidden" name="_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="update_locale">

                    <div class="space-y-4">
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1.5" for="settings_destination_search">Country / destination</label>
                            <input type="hidden" id="settings_destination" name="destination" value="<?= htmlspecialchars($currentDestKey, ENT_QUOTES, 'UTF-8') ?>">
                            <div class="relative" id="settings-destination-picker">
                                <div class="relative">
                                    <svg class="w-4 h-4 text-gray-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 10.5a6.5 6.5 0 11-13 0 6.5 6.5 0 0113 0z"/>
                                    </svg>
                                    <input id="settings_destination_search" type="text" autocomplete="off" role="combobox"
                                           aria-expanded="false" aria-controls="settings_destination_options" aria-autocomplete="list"
                                           value="<?= htmlspecialchars($currentDestLabel, ENT_QUOTES, 'UTF-8') ?>"
                                           placeholder="Search country or destination..."
                                           class="w-full rounded-xl border border-gray-300 pl-10 pr-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-gray-900 focus:border-transparent transition">
                                </div>
                                <div id="settings_destination_options" role="listbox"
                                     class="hidden absolute z-20 mt-1 w-full max-h-64 overflow-y-auto rounded-xl border border-gray-200 bg-white shadow-lg py-1">
                                    <?php if ($currentDestination === null): ?>
                                        <button type="button" role="option"
                                                data-dest-key="keep"
                                                data-dest-label="<?= htmlspecialchars($currentDestLabel, ENT_QUOTES, 'UTF-8') ?>"
                                                data-dest-currency=""
                                                data-dest-search="<?= htmlspecialchars(strtolower($currentCountry . ' ' . $currentRegion . ' keep current'), ENT_QUOTES, 'UTF-8') ?>"
                                                aria-selected="true"
                                                class="dest-option w-full text-left px-4 py-2.5 text-sm hover:bg-gray-50 transition bg-gray-50">
                                            <span class="block font-medium text-gray-900">Keep current — <?= htmlspecialchars($currentDestLabel, ENT_QUOTES, 'UTF-8') ?></span>
                                            <span class="block text-[11px] text-gray-400">Keep your existing country and region</span>
                                        </button>
                                    <?php endif; ?>
                                    <?php foreach ($destinations as $key => $dest): ?>
                                        <?php
                                        $destSearch = strtolower(implode(' ', array_filter([
                                            $key, $dest['label'], $dest['country'], $dest['region'] ?? '',
                                            $dest['currency'], dm_currency_label($dest['currency']),
                                        ])));
                                        ?>
                                        <button type="button" role="option"
                                                data-dest-key="<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>"
                                                data-dest-label="<?= htmlspecialchars($dest['label'], ENT_QUOTES, 'UTF-8') ?>"
                                                data-dest-currency="<?= htmlspecialchars($dest['currency'], ENT_QUOTES, 'UTF-8') ?>"
                                                data-dest-search="<?= htmlspecialchars($destSearch, ENT_QUOTES, 'UTF-8') ?>"
                                                aria-selected="<?= $currentDestKey === $key ? 'true' : 'false' ?>"
                                                class="dest-option w-full text-left px-4 py-2.5 text-sm hover:bg-gray-50 transition
                                                       <?= $currentDestKey === $key ? 'bg-gray-50' : '' ?>">
                                            <span class="block font-medium text-gray-900"><?= htmlspecialchars($dest['label'], ENT_QUOTES, 'UTF-8') ?></span>
                                            <span class="block text-[11px] text-gray-400">
                                                <?= htmlspecialchars($dest['country'], ENT_QUOTES, 'UTF-8') ?>
                                                <?= !empty($dest['region']) ? '· ' . htmlspecialchars($dest['region'], ENT_QUOTES, 'UTF-8') : '' ?>
                                                · <?= htmlspecialchars($dest['currency'] . ' ' . dm_currency_symbol($dest['currency']), ENT_QUOTES, 'UTF-8') ?>
                                            </span>
                                        </button>
                                    <?php endforeach; ?>
                                    <p id="settings_destination_empty" class="hidden px-4 py-3 text-xs text-gray-400">No matching destination.</p>
                                </div>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1.5" for="settings_currency">Currency</label>
                                <select id="settings_currency" name="currency"
                                        class="w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-gray-900 focus:border-transparent transition">
                                    <?php foreach ($currencies as $code => $cur): ?>
                                        <option value="<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>" <?= $currentCurrency === $code ? 'selected' : '' ?>><?= htmlspecialchars($cur['name'] . ' (' . $cur['symbol'] . ')', ENT_QUOTES, 'UTF-8') ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1.5" for="settings_language">Menu language</label>
                                <select id="settings_language" name="language"
                                        class="w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-gray-900 focus:border-transparent transition">
                                    <?php foreach ($languages as $code => $lang): ?>
                                        <option value="<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>" title="<?= htmlspecialchars($lang['name'], ENT_QUOTES, 'UTF-8') ?>" <?= $currentLanguage === $code ? 'selected' : '' ?>><?= htmlspecialchars($lang['label'], ENT_QUOTES, 'UTF-8') ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <p class="text-[11px] text-gray-400">Your restaurant name and menu item names/descriptions are never translated.</p>
                    </div>

                    <button type="submit" class="mt-5 bg-[#111827] text-white text-sm font-semibold rounded-xl px-6 py-2.5 hover:bg-gray-800 transition">
                        Save regional settings
                    </button>
                </form>
            </div>

            <!-- ═══════ CARD: Menu color theme ═══════ -->
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
                <h2 class="text-sm font-bold text-gray-900 mb-1">Menu color theme</h2>
                <p class="text-xs text-gray-500 mb-5">Changes are applied instantly to your live menu.</p>

                <div class="grid grid-cols-6 gap-3" id="theme-grid">
                    <?php
                    $themes = [
                        'forest'     => ['#046A38','Forest'],
                        'terracotta' => ['#C85A32','Terracotta'],
                        'charcoal'   => ['#2B2B2B','Charcoal'],
                        'wine'       => ['#722F37','Wine'],
                        'ocean'      => ['#1D5D9B','Ocean'],
                        'amber'      => ['#C68B59','Amber'],
                    ];
                    $activeTheme = $restaurant['theme_color'];
                    ?>
                    <?php foreach ($themes as $key => $theme): ?>
                        <?php $hex = $theme[0]; $label = $theme[1]; ?>
                        <button type="button" data-theme="<?= $key ?>"
                                class="theme-btn flex flex-col items-center gap-2 rounded-xl border-2 p-3 transition hover:shadow-md
                                       <?= $activeTheme === $key ? 'border-gray-900 shadow-md' : 'border-gray-200' ?>">
                            <span class="w-8 h-8 rounded-full border-2 border-white shadow-sm" style="background-color:<?= $hex ?>"></span>
                            <span class="text-[11px] font-medium text-gray-700"><?= $label ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- ═══════ CARD: Your menu link ═══════ -->
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
                <h2 class="text-sm font-bold text-gray-900 mb-5">Your menu link</h2>

                <div class="flex items-center gap-2 mb-3">
                    <div class="flex-1 bg-gray-50 border border-gray-200 rounded-xl px-4 py-2.5 text-sm text-gray-700 font-mono truncate" id="menu-link-text">
                        <?= $baseURL ?>
                    </div>
                    <button type="button" onclick="copyMenuLink()"
                            class="flex-none inline-flex items-center gap-1.5 border border-gray-300 rounded-xl px-4 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50 transition" title="Copy link">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 5H6a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2v-1M8 5a2 2 0 002 2h2a2 2 0 002-2M8 5a2 2 0 012-2h2a2 2 0 012 2m0 0h2a2 2 0 012 2v3m2 4H10m0 0l3-3m-3 3l3 3"/></svg>
                        Copy
                    </button>
                    <a href="<?= $baseURL ?>" target="_blank"
                       class="flex-none inline-flex items-center gap-1.5 border border-gray-300 rounded-xl px-4 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50 transition">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                        Open
                    </a>
                </div>

                <form method="POST" action="" class="mt-4 pt-4 border-t border-gray-100">
                    <input type="hidden" name="_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="update_google_maps">
                    <label class="block text-xs font-semibold text-gray-700 mb-1.5" for="google_maps_url">Google Maps link <span class="text-red-500">*</span></label>
                    <p class="text-[11px] text-gray-400 mb-2">Paste your restaurant's Google Maps link. This field is required.</p>
                    <div class="flex flex-col sm:flex-row gap-2">
                        <input type="url" id="google_maps_url" name="google_maps_url" required
                               value="<?= htmlspecialchars((string)($restaurant['google_maps_url'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                               placeholder="https://maps.app.goo.gl/..."
                               class="flex-1 min-w-0 rounded-xl border border-gray-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-gray-900 focus:border-transparent transition">
                        <div class="flex gap-2 flex-none">
                            <button type="button" id="use-current-location"
                                    class="flex-1 sm:flex-none inline-flex items-center justify-center gap-1.5 border border-gray-300 bg-white text-gray-700 text-sm font-medium rounded-xl px-4 py-2.5 hover:bg-gray-50 active:scale-[.98] transition disabled:opacity-60 disabled:cursor-wait">
                                <svg id="geo-icon" class="w-4 h-4 flex-none" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 2v2m0 16v2M2 12h2m16 0h2M12 8a4 4 0 100 8 4 4 0 000-8zm0-4a8 8 0 100 16 8 8 0 000-16z"/></svg>
                                <svg id="geo-spinner" class="w-4 h-4 flex-none hidden animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"/><path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"/></svg>
                                <span id="geo-btn-label">Use current location</span>
                            </button>
                            <button type="submit" class="flex-1 sm:flex-none bg-[#111827] text-white text-sm font-semibold rounded-xl px-6 py-2.5 hover:bg-gray-800 active:scale-[.98] transition whitespace-nowrap">
                                Save link
                            </button>
                        </div>
                    </div>
                    <p id="geo-message" class="hidden text-xs mt-2"></p>
                </form>
            </div>

            <!-- ═══════ CARD: Menu items ═══════ -->
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
                <h2 class="text-sm font-bold text-gray-900 mb-1">Menu items</h2>
                <p class="text-sm text-gray-500 mb-5"><?= $itemCount ?> items across <?= $catCount ?> categories</p>
                <a href="/menu-builder" class="inline-flex items-center gap-2 bg-[#111827] text-white text-sm font-semibold rounded-xl px-6 py-2.5 hover:bg-gray-800 transition">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h7"/></svg>
                    Open menu builder
                </a>
            </div>

            <!-- ═══════ Sign out ═══════ -->
            <form method="POST" action="">
                <input type="hidden" name="_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="signout">
                <button type="submit"
                        class="w-full border border-red-200 text-red-600 text-sm font-semibold rounded-xl py-3 hover:bg-red-50 transition">
                    Sign out
                </button>
            </form>

        </div>
        </div><!-- /scrollable content -->
    </main>
    <script>
    var CSRF_TOKEN = <?= json_encode($_SESSION['csrf_token'] ?? '') ?>;
    (() => {
        'use strict';

        var toastTimer;
        function showToast(msg) {
            var el = document.getElementById('toast');
            var msgEl = document.getElementById('toast-msg');
            if (!el || !msgEl) return;
            clearTimeout(toastTimer);
            msgEl.textContent = msg;
            el.classList.add('show');
            toastTimer = setTimeout(function(){ el.classList.remove('show'); }, 2500);
        }

        /* ── Google Maps: use current location ── */
        var geoBtn    = document.getElementById('use-current-location');
        var geoInput  = document.getElementById('google_maps_url');
        var geoIcon   = document.getElementById('geo-icon');
        var geoSpin   = document.getElementById('geo-spinner');
        var geoLabel  = document.getElementById('geo-btn-label');
        var geoMsg    = document.getElementById('geo-message');
        if (geoBtn && geoInput) {
            var setGeoState = function (loading) {
                geoBtn.disabled = loading;
                if (geoIcon) geoIcon.classList.toggle('hidden', loading);
                if (geoSpin) geoSpin.classList.toggle('hidden', !loading);
                if (geoLabel) geoLabel.textContent = loading ? 'Locating…' : 'Use current location';
            };
            var setGeoMessage = function (text, isError) {
                if (!geoMsg) return;
                if (!text) { geoMsg.classList.add('hidden'); geoMsg.textContent = ''; return; }
                geoMsg.textContent = text;
                geoMsg.classList.remove('hidden');
                geoMsg.classList.toggle('text-red-500', !!isError);
                geoMsg.classList.toggle('text-green-600', !isError);
            };
            geoBtn.addEventListener('click', function () {
                setGeoMessage('', false);
                if (!('geolocation' in navigator)) {
                    setGeoMessage('Geolocation is not supported by this browser.', true);
                    return;
                }
                setGeoState(true);
                navigator.geolocation.getCurrentPosition(
                    function (pos) {
                        var lat = Number(pos.coords.latitude).toFixed(6);
                        var lng = Number(pos.coords.longitude).toFixed(6);
                        geoInput.value = 'https://www.google.com/maps?q=' + lat + ',' + lng;
                        geoInput.dispatchEvent(new Event('input', { bubbles: true }));
                        setGeoState(false);
                        setGeoMessage('Current location added. Click Save link to apply.', false);
                        showToast('Current location detected');
                    },
                    function (err) {
                        setGeoState(false);
                        var msg = 'Unable to get your current location.';
                        if (err && err.code === 1) msg = 'Location permission denied. Please allow location access and try again.';
                        else if (err && err.code === 2) msg = 'Current location unavailable. Please check your connection and try again.';
                        else if (err && err.code === 3) msg = 'Location request timed out. Please try again.';
                        setGeoMessage(msg, true);
                    },
                    { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 }
                );
            });
            geoInput.addEventListener('input', function () { setGeoMessage('', false); });
        }

        var channelInput = document.getElementById('order_channel_input');
        if (channelInput) {
            document.querySelectorAll('.channel-btn').forEach(function(btn) {
                btn.addEventListener('click', function() {
                    var val = btn.dataset.channelBtn;
                    channelInput.value = val;
                    document.querySelectorAll('.channel-btn').forEach(function(b) {
                        b.classList.remove('bg-[#22C55E]','text-white','border-[#22C55E]');
                        b.classList.add('border-gray-300','text-gray-700');
                    });
                    btn.classList.add('bg-[#22C55E]','text-white','border-[#22C55E]');
                    btn.classList.remove('border-gray-300','text-gray-700');
                });
            });
        }

        var promoToggle = document.getElementById('promo-toggle');
        var promoInput  = document.getElementById('promo_active_input');
        var promoFields = document.getElementById('promo-fields');
        if (promoToggle && promoInput && promoFields) {
            promoToggle.addEventListener('click', function() {
                var on = promoInput.value === '1';
                promoInput.value = on ? '0' : '1';
                promoToggle.classList.toggle('bg-[#22C55E]', !on);
                promoToggle.classList.toggle('bg-gray-300', on);
                promoToggle.querySelector('span').classList.toggle('translate-x-6', !on);
                promoToggle.querySelector('span').classList.toggle('translate-x-1', on);
                promoFields.classList.toggle('hidden', on);
            });
        }

        var autoLoadToggle = document.getElementById('auto-load-toggle');
        var autoLoadInput  = document.getElementById('auto_load_input');
        var autoLoadState  = document.getElementById('auto-load-state');
        if (autoLoadToggle && autoLoadInput) {
            autoLoadToggle.addEventListener('click', function() {
                var next = autoLoadInput.value !== '1';
                autoLoadInput.value = next ? '1' : '0';
                autoLoadToggle.setAttribute('aria-checked', next ? 'true' : 'false');
                autoLoadToggle.classList.toggle('bg-[#22C55E]', next);
                autoLoadToggle.classList.toggle('bg-gray-300', !next);
                var thumb = autoLoadToggle.querySelector('span');
                if (thumb) {
                    thumb.classList.toggle('translate-x-6', next);
                    thumb.classList.toggle('translate-x-1', !next);
                }
                if (autoLoadState) autoLoadState.textContent = next ? 'Enabled' : 'Disabled';
            });
        }

        /* ── Searchable destination selector + auto-suggested currency ── */
        var destPicker   = document.getElementById('settings-destination-picker');
        var destSearch   = document.getElementById('settings_destination_search');
        var destOptions  = document.getElementById('settings_destination_options');
        var destEmpty    = document.getElementById('settings_destination_empty');
        var destHidden   = document.getElementById('settings_destination');
        var currencySel  = document.getElementById('settings_currency');
        if (destPicker && destSearch && destOptions && destHidden && currencySel) {
            var destBtns = Array.prototype.slice.call(destOptions.querySelectorAll('.dest-option'));

            var filterDest = function(query) {
                var q = query.trim().toLowerCase();
                var visible = 0;
                destBtns.forEach(function(btn) {
                    var hay = (btn.dataset.destSearch || '').toLowerCase();
                    var show = q === '' || hay.indexOf(q) !== -1;
                    btn.classList.toggle('hidden', !show);
                    if (show) visible++;
                });
                if (destEmpty) destEmpty.classList.toggle('hidden', visible > 0);
            };

            var openDest = function() {
                destOptions.classList.remove('hidden');
                destSearch.setAttribute('aria-expanded', 'true');
            };
            var closeDest = function() {
                destOptions.classList.add('hidden');
                destSearch.setAttribute('aria-expanded', 'false');
            };
            var selectDest = function(btn) {
                destHidden.value = btn.dataset.destKey || 'keep';
                destSearch.value = btn.dataset.destLabel || '';
                destBtns.forEach(function(b) {
                    var active = b === btn;
                    b.classList.toggle('bg-gray-50', active);
                    b.setAttribute('aria-selected', active ? 'true' : 'false');
                });
                var suggested = btn.dataset.destCurrency || '';
                if (suggested && Array.prototype.some.call(currencySel.options, function(o) { return o.value === suggested; })) {
                    currencySel.value = suggested;
                }
                closeDest();
            };

            destSearch.addEventListener('focus', function() {
                filterDest('');
                openDest();
                destSearch.select();
            });
            destSearch.addEventListener('input', function() {
                filterDest(destSearch.value);
                openDest();
            });
            destSearch.addEventListener('keydown', function(e) {
                if (e.key === 'Escape') {
                    var selected = destOptions.querySelector('.dest-option[aria-selected="true"]');
                    if (selected) destSearch.value = selected.dataset.destLabel || destSearch.value;
                    closeDest();
                } else if (e.key === 'Enter') {
                    var selectedNow = destOptions.querySelector('.dest-option[aria-selected="true"]');
                    if (selectedNow && destSearch.value === selectedNow.dataset.destLabel) {
                        closeDest();
                        return;
                    }
                    var firstVisible = destBtns.filter(function(b) { return !b.classList.contains('hidden'); })[0];
                    if (firstVisible) {
                        e.preventDefault();
                        selectDest(firstVisible);
                    }
                }
            });
            destBtns.forEach(function(btn) {
                btn.addEventListener('click', function() { selectDest(btn); });
            });
            document.addEventListener('click', function(e) {
                if (!destPicker.contains(e.target)) closeDest();
            });
        }

        var themeGrid = document.getElementById('theme-grid');
        if (themeGrid) {
            themeGrid.addEventListener('click', function(e) {
                var btn = e.target.closest('[data-theme]');
                if (!btn) return;
                var color = btn.dataset.theme;

                document.querySelectorAll('.theme-btn').forEach(function(b) {
                    b.classList.remove('border-gray-900','shadow-md');
                    b.classList.add('border-gray-200');
                });
                btn.classList.add('border-gray-900','shadow-md');
                btn.classList.remove('border-gray-200');

                fetch('/settings', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: 'action=update_theme&theme_color=' + encodeURIComponent(color) + '&_token=' + encodeURIComponent(CSRF_TOKEN),
                    credentials: 'same-origin'
                })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    if (data.ok) {
                        showToast('Theme updated');
                    } else {
                        showToast('Failed to update');
                    }
                })
                .catch(function() {
                    showToast('Network error');
                });
            });
        }

    })();
    </script>

    <!-- Logo upload (standalone - not in IIFE) -->
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        var logoInput     = document.getElementById('logo-input');
        var logoPreview   = document.getElementById('logo-preview');
        var logoSpinner   = document.getElementById('logo-spinner');
        var logoUploadBtn = document.getElementById('logo-upload-btn');

        if (!logoInput || !logoPreview) return;

        var IMG_ALLOWED = ['jpg','jpeg','png','webp','gif'];
        var IMG_MAX_BYTES = 5 * 1024 * 1024;

        function validateLogoFile(file) {
            if (!file) return null;
            var ext = file.name.split('.').pop().toLowerCase();
            if (IMG_ALLOWED.indexOf(ext) === -1) return 'Invalid format. Please use JPG, PNG, WebP or GIF.';
            if (file.size > IMG_MAX_BYTES) return 'File is too large (' + (file.size / 1048576).toFixed(1) + 'MB). Maximum size is 5 MB.';
            return null;
        }

        function showImageError(msg) {
            document.getElementById('img-error-msg').textContent = msg;
            document.getElementById('img-error-modal').classList.remove('hidden');
        }

        function doUploadLogo(file) {
            if (!file) return;
            var valErr = validateLogoFile(file);
            if (valErr) { logoInput.value = ''; showImageError(valErr); return; }
            var fd = new FormData();
            fd.append('action', 'upload_logo');
            fd.append('logo', file);
            fd.append('_token', CSRF_TOKEN);
            if (logoSpinner) logoSpinner.classList.remove('hidden');
            fetch('/settings', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function(r) { return r.json(); })
                .then(function(d) {
                    if (logoSpinner) logoSpinner.classList.add('hidden');
                    if (d.ok) {
                        logoPreview.innerHTML = '<img src="' + d.url + '?t=' + Date.now() + '" alt="Logo" class="w-full h-full object-cover">';
                    } else {
                        logoInput.value = '';
                        showImageError(d.err || 'Upload failed. Please try a different image.');
                    }
                })
                .catch(function(err) {
                    if (logoSpinner) logoSpinner.classList.add('hidden');
                    logoInput.value = '';
                    showImageError('Network error. Please check your connection and try again.');
                });
        }

        if (logoUploadBtn) {
            logoUploadBtn.onclick = function(e) {
                e.preventDefault();
                e.stopPropagation();
                logoInput.click();
            };
        }

        logoPreview.onclick = function(e) {
            e.preventDefault();
            logoInput.click();
        };

        logoInput.onchange = function() {
            if (this.files && this.files[0]) doUploadLogo(this.files[0]);
        };

        // Drag & drop
        logoPreview.ondragover = function(e) { e.preventDefault(); logoPreview.classList.add('border-gray-400','bg-gray-100'); };
        logoPreview.ondragleave = function() { logoPreview.classList.remove('border-gray-400','bg-gray-100'); };
        logoPreview.ondrop = function(e) {
            e.preventDefault();
            logoPreview.classList.remove('border-gray-400','bg-gray-100');
            if (e.dataTransfer.files[0]) doUploadLogo(e.dataTransfer.files[0]);
        };

        // Remove logo
        var logoRemoveBtn = document.getElementById('logo-remove-btn');
        if (logoRemoveBtn) {
            logoRemoveBtn.onclick = function(e) {
                e.preventDefault();
                if (!confirm('Remove the restaurant logo?')) return;
                var fd = new FormData();
                fd.append('action', 'remove_logo');
                fd.append('_token', CSRF_TOKEN);
            fetch('/settings', { method: 'POST', body: fd, credentials: 'same-origin' })
                    .then(function(r) { return r.json(); })
                    .then(function(d) {
                        if (d.ok) {
                            logoPreview.innerHTML = '<div class="flex flex-col items-center gap-1"><svg class="w-8 h-8 text-gray-300" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.409a2.25 2.25 0 013.182 0l2.909 2.909M3.75 21h16.5a2.25 2.25 0 002.25-2.25V5.25A2.25 2.25 0 0020.25 3H3.75A2.25 2.25 0 001.5 5.25v13.5A2.25 2.25 0 003.75 21z"/></svg><span class="text-[10px] text-gray-400 font-medium">Upload</span></div>';
                            logoRemoveBtn.remove();
                            var toast = document.getElementById('toast');
                            document.getElementById('toast-msg').textContent = 'Logo removed';
                            toast.classList.add('show');
                            setTimeout(function() { toast.classList.remove('show'); }, 2500);
                        }
                    });
            };
        }
    });
    </script>

<script>
function toggleSidebar() {
    document.getElementById('sidebar-overlay').classList.toggle('open');
    document.getElementById('sidebar-mobile').classList.toggle('open');
}
function copyMenuLink() {
    const text = document.getElementById('menu-link-text').textContent.trim();
    navigator.clipboard.writeText(text).then(() => {
        const toast = document.getElementById('toast');
        document.getElementById('toast-msg').textContent = 'Link copied!';
        toast.classList.add('show');
        setTimeout(() => toast.classList.remove('show'), 2500);
    }).catch(() => {
        const el = document.createElement('textarea');
        el.value = text;
        document.body.appendChild(el);
        el.select();
        document.execCommand('copy');
        document.body.removeChild(el);
    });
}
</script>

</div><!-- /flex wrapper -->

<!-- ═══ IMAGE UPLOAD ERROR MODAL ═══ -->
<div id="img-error-modal" class="hidden fixed inset-0 z-[70] flex items-center justify-center bg-black/50 p-4" style="backdrop-filter:blur(4px)">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-sm overflow-hidden animate-in">
        <div class="p-6 text-center">
            <div class="w-14 h-14 rounded-full bg-red-50 flex items-center justify-center mx-auto mb-4">
                <svg class="w-7 h-7 text-red-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
            <h3 class="text-base font-bold text-gray-900 mb-1">Image Upload Failed</h3>
            <p id="img-error-msg" class="text-sm text-gray-500 mb-4"></p>
            <div class="bg-gray-50 rounded-xl p-3 mb-5 text-left">
                <p class="text-xs font-semibold text-gray-700 mb-2">Logo requirements:</p>
                <ul class="space-y-1.5">
                    <li class="flex items-center gap-2 text-xs text-gray-600">
                        <svg class="w-3.5 h-3.5 text-green-500 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                        JPG, PNG, WebP or GIF
                    </li>
                    <li class="flex items-center gap-2 text-xs text-gray-600">
                        <svg class="w-3.5 h-3.5 text-green-500 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                        Max file size: 5 MB
                    </li>
                    <li class="flex items-center gap-2 text-xs text-gray-600">
                        <svg class="w-3.5 h-3.5 text-green-500 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                        Recommended: Square image, at least 256×256px
                    </li>
                </ul>
            </div>
            <button onclick="document.getElementById('img-error-modal').classList.add('hidden')" class="w-full py-2.5 rounded-xl bg-gray-900 text-white text-sm font-bold hover:bg-gray-800 transition">Got it</button>
        </div>
    </div>
</div>
<style>
@keyframes fadeUp { from{opacity:0;transform:scale(.95) translateY(8px)} to{opacity:1;transform:scale(1) translateY(0)} }
#img-error-modal:not(.hidden) .animate-in { animation: fadeUp .25s ease-out; }
</style>

</body>
</html>
