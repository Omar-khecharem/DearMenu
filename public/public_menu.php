<?php declare(strict_types=1);

/**
 * DearMenu – Public Mobile Menu (Customer-Facing)
 * Premium Design · PHP 8.2 + PDO + Tailwind CSS 3.x + Vanilla JS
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

$slug  = trim(filter_input(INPUT_GET, 'slug', FILTER_SANITIZE_FULL_SPECIAL_CHARS) ?? '', '/');
$table = filter_input(INPUT_GET, 'table', FILTER_VALIDATE_INT);

if ($slug === '') {
    $slug = 'starbucks-india';
}

$db = Database::getInstance();

$restaurant = $db->fetchOne(
    'SELECT id, name, slug, address, phone_number, order_channel,
            country, region, currency_code, currency_symbol, language, theme_color, promo_active, promo_text, auto_load, place_type, logo_url
     FROM restaurants WHERE slug = :slug LIMIT 1',
    ['slug' => $slug]
);

if (!$restaurant) {
    http_response_code(404);
    echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Not Found</title></head><body style="display:flex;align-items:center;justify-content:center;height:100vh;font-family:system-ui;color:#888"><div style="text-align:center"><h1 style="font-size:48px;margin:0">404</h1><p>Restaurant not found</p></div></body></html>';
    exit;
}

$menuData = dm_public_menu_data($db, (int)$restaurant['id']);
$categories = $menuData['categories'];
$items = $menuData['items'];
$autoLoad = ((int)($restaurant['auto_load'] ?? 1) === 1);
$menuSignature = $menuData['signature'];

// ── Create order from public menu (WhatsApp / Telegram flow) ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_order') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');

    $rawItems = json_decode((string)($_POST['items'] ?? '[]'), true);
    if (!is_array($rawItems) || empty($rawItems)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'No items']);
        exit;
    }

    $menuById = [];
    foreach ($items as $mi) {
        $menuById[(int)$mi['id']] = $mi;
    }

    $quantities = [];
    foreach ($rawItems as $line) {
        if (!is_array($line)) continue;
        $itemId = (int)($line['id'] ?? 0);
        $qty = (int)($line['qty'] ?? 0);
        if ($itemId <= 0 || $qty <= 0 || !isset($menuById[$itemId])) continue;
        $quantities[$itemId] = min(99, ($quantities[$itemId] ?? 0) + $qty);
    }
    if (empty($quantities)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid items']);
        exit;
    }

    $orderItems = [];
    $total = 0.0;
    foreach ($quantities as $itemId => $qty) {
        $mi = $menuById[$itemId];
        $price = (float)$mi['price'];
        $orderItems[] = ['name' => (string)$mi['name'], 'price' => $price, 'qty' => $qty];
        $total += $price * $qty;
    }

    $postedTable = filter_input(INPUT_POST, 'table', FILTER_VALIDATE_INT);
    $tableNumber = ($postedTable !== null && $postedTable !== false && $postedTable > 0)
        ? (int)$postedTable
        : (($table !== null && $table !== false && $table > 0) ? (int)$table : null);
    $orderType = $tableNumber ? 'dine_in' : 'takeaway';
    $paymentMethod = 'cash';
    $channel = (string)($restaurant['order_channel'] ?? 'whatsapp');
    $source = $channel === 'telegram' ? 'telegram' : 'whatsapp';

    try {
        $db->query(
            'INSERT INTO orders (restaurant_id, table_number, order_type, payment_method, source, items, total, status)
             VALUES (:rid, :tn, :ot, :pm, :src, :items, :total, :status)',
            [
                'rid'    => (int)$restaurant['id'],
                'tn'     => $tableNumber,
                'ot'     => $orderType,
                'pm'     => $paymentMethod,
                'src'    => $source,
                'items'  => json_encode($orderItems, JSON_UNESCAPED_UNICODE),
                'total'  => round($total, 2),
                'status' => 'pending',
            ]
        );
        $orderId = (int)$db->lastInsertId();
        echo json_encode([
            'ok'             => true,
            'order_id'       => $orderId,
            'source'         => $source,
            'order_type'     => $orderType,
            'table_number'   => $tableNumber,
            'total'          => round($total, 2),
            'total_display'  => dm_money($total, $restaurant),
        ]);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Could not save order']);
    }
    exit;
}

$grouped = [];
foreach ($categories as $cat) {
    $grouped[$cat['id']] = $cat['items'];
}

$themeMap = [
    'forest'     => '#046A38', 'terracotta' => '#C85A32', 'charcoal'   => '#2B2B2B',
    'wine'       => '#722F37', 'ocean'      => '#1D5D9B', 'amber'      => '#C68B59',
];
$theme = $themeMap[$restaurant['theme_color']] ?? '#722F37';

$lang = dm_normalize_language(isset($restaurant['language']) ? (string)$restaurant['language'] : 'en');
$langMeta = dm_language_meta($lang);
$dir = $langMeta['dir'];
$ogLocale = $langMeta['locale'];
$t = static function (string $key, array $replace = []) use ($lang): string {
    return dm_t($lang, $key, $replace);
};

$sym = dm_restaurant_currency_symbol($restaurant);
$symPrefix = dm_currency_prefix($sym);
$currencyCode = dm_restaurant_currency_code($restaurant);
$countryCode = dm_country_iso((string)($restaurant['country'] ?? ''));

// Theme gradient (darken for header)
$themeDark = $theme;
$themeLight = $theme . '15';

$placeLabelKey = 'place_' . (string)($restaurant['place_type'] ?? 'restaurant');
$placeLabel = $t($placeLabelKey);
if ($placeLabel === $placeLabelKey) {
    $placeLabel = $t('place_restaurant');
}

$phoneClean = preg_replace('/[^\d]/', '', $restaurant['phone_number']);
$channel    = $restaurant['order_channel'];
$whatsappLink = $channel === 'telegram'
    ? 'https://t.me/' . ltrim($phoneClean, '0')
    : 'https://wa.me/' . $phoneClean;

// Initial letter for logo
$initial = mb_strtoupper(mb_substr($restaurant['name'], 0, 1), 'UTF-8');
?>
<?php
$metaTitle = htmlspecialchars($restaurant['name'], ENT_QUOTES, 'UTF-8') . ' | ' . htmlspecialchars($t('digital_menu'), ENT_QUOTES, 'UTF-8') . ' – DearMenu';
$metaDescription = htmlspecialchars($restaurant['name'], ENT_QUOTES, 'UTF-8') . ' – Explore the full menu at ' . htmlspecialchars($restaurant['address'], ENT_QUOTES, 'UTF-8') . '. Browse dishes, prices & order directly via ' . ucfirst($channel) . '. Contactless QR menu by DearMenu.';
$ogImage = !empty($restaurant['logo_url']) ? htmlspecialchars($restaurant['logo_url'], ENT_QUOTES, 'UTF-8') : 'https://dearmenu.com/og-default.png';
$canonicalUrl = 'https://dearmenu.com/' . htmlspecialchars($restaurant['slug'], ENT_QUOTES, 'UTF-8');
$restaurantType = $restaurant['place_type'] ?? 'restaurant';
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($lang, ENT_QUOTES, 'UTF-8') ?>" dir="<?= htmlspecialchars($dir, ENT_QUOTES, 'UTF-8') ?>" prefix="og: https://ogp.me/ns#">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">

    <!-- Primary SEO Meta Tags -->
    <title><?= $metaTitle ?></title>
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <meta name="description" content="<?= $metaDescription ?>">
    <meta name="keywords" content="<?= htmlspecialchars($restaurant['name'], ENT_QUOTES, 'UTF-8') ?>, menu, <?= $restaurantType ?>, food, order online, digital menu, QR code menu, DearMenu, <?= htmlspecialchars($restaurant['address'], ENT_QUOTES, 'UTF-8') ?>">
    <meta name="author" content="DearMenu">
    <meta name="robots" content="index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1">
    <link rel="canonical" href="<?= $canonicalUrl ?>">

    <!-- Open Graph / Facebook -->
    <meta property="og:type" content="restaurant">
    <meta property="og:url" content="<?= $canonicalUrl ?>">
    <meta property="og:title" content="<?= $metaTitle ?>">
    <meta property="og:description" content="<?= $metaDescription ?>">
    <meta property="og:image" content="<?= $ogImage ?>">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="<?= $metaTitle ?>">
    <meta property="og:site_name" content="DearMenu">
    <meta property="og:locale" content="<?= htmlspecialchars($ogLocale, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="restaurant:contact_phone" content="<?= htmlspecialchars($restaurant['phone_number'], ENT_QUOTES, 'UTF-8') ?>">
    <meta property="restaurant:street_address" content="<?= htmlspecialchars($restaurant['address'], ENT_QUOTES, 'UTF-8') ?>">

    <!-- Twitter Card -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= $metaTitle ?>">
    <meta name="twitter:description" content="<?= $metaDescription ?>">
    <meta name="twitter:image" content="<?= $ogImage ?>">
    <meta name="twitter:image:alt" content="<?= $metaTitle ?>">
    <meta name="twitter:site" content="@DearMenu">

    <!-- Mobile & PWA -->
    <meta name="theme-color" content="<?= $theme ?>">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="<?= $metaTitle ?>">
    <link rel="manifest" href="/manifest.json">

    <!-- Preconnect for Performance -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display&family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <!-- JSON-LD Structured Data: Restaurant + Menu -->
    <script type="application/ld+json">
    {
        "@context": "https://schema.org",
        "@type": "Restaurant",
        "name": <?= json_encode($restaurant['name']) ?>,
        "description": <?= json_encode(strip_tags($metaDescription)) ?>,
        "url": <?= json_encode($canonicalUrl) ?>,
        "telephone": <?= json_encode($restaurant['phone_number']) ?>,
        "address": {
            "@type": "PostalAddress",
            "streetAddress": <?= json_encode($restaurant['address']) ?>,
            "addressCountry": <?= json_encode($countryCode) ?>
        },
        "servesCuisine": <?= json_encode(ucfirst($restaurantType)) ?>,
        "hasMenu": {
            "@type": "Menu",
            "name": <?= json_encode($restaurant['name'] . ' Menu') ?>,
            "description": <?= json_encode('Full menu for ' . $restaurant['name']) ?>,
            "hasMenuSection": [
                <?php
                $menuSections = [];
                foreach ($categories as $cat) {
                    $catItems = $grouped[$cat['id']] ?? [];
                    if (empty($catItems)) continue;
                    $items = [];
                    foreach ($catItems as $item) {
                        $items[] = [
                            "@type" => "MenuItem",
                            "name" => $item['name'],
                            "description" => $item['portion_info'] ?? $item['name'],
                            "offers" => [
                                "@type" => "Offer",
                                "price" => $item['price'],
                                "priceCurrency" => $currencyCode,
                                "availability" => "https://schema.org/InStock"
                            ],
                            "image" => !empty($item['image_url']) ? $item['image_url'] : null
                        ];
                    }
                    $menuSections[] = [
                        "@type" => "MenuSection",
                        "name" => $cat['name'],
                        "hasMenuItem" => $items
                    ];
                }
                echo json_encode($menuSections, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                ?>
            ]
        }
    }
    </script>

    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        serif: ['"DM Serif Display"', 'Georgia', 'serif'],
                        sans:  ['"Inter"', 'system-ui', 'sans-serif'],
                    },
                    colors: {
                        brand: '<?= $theme ?>',
                    }
                }
            }
        }
    </script>
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        html { scroll-behavior: smooth; -webkit-tap-highlight-color: transparent; }
        body { overscroll-behavior: none; }
        .hide-scroll::-webkit-scrollbar { width: 0; }
        .hide-scroll { -ms-overflow-style: none; scrollbar-width: none; }

        .cart-float { transform: translateY(120%); transition: transform .4s cubic-bezier(.32,.72,0,1); }
        .cart-float.show { transform: translateY(0); }
        .cat-pill.active { background:<?= $theme ?>; color:#fff; box-shadow:0 3px 14px <?= $theme ?>40; }
        .hero-gradient { background: linear-gradient(165deg, <?= $theme ?> 0%, <?= $theme ?>bb 50%, <?= $theme ?>77 100%); }

        /* ═══ CARD ═══ */
        .mcard {
            display: flex; flex-direction: row;
            background: #fff;
            border-radius: 22px;
            overflow: hidden;
            border: 1px solid rgba(0,0,0,.04);
            box-shadow: 0 1px 2px rgba(0,0,0,.02), 0 4px 16px rgba(0,0,0,.028);
            transition: transform .2s ease, box-shadow .2s ease;
            -webkit-tap-highlight-color: transparent;
            position: relative;
        }
        .mcard:active { transform: scale(.98); box-shadow: 0 1px 4px rgba(0,0,0,.06); }

        /* Accent left line */
        /* ═══ IMAGE ═══ */
        .mcard-img {
            width: 150px; flex-shrink: 0;
            overflow: hidden; position: relative;
        }
        .mcard-img::after {
            content: ''; position: absolute; inset: 0;
            background: linear-gradient(90deg, transparent 60%, rgba(0,0,0,.04) 100%);
            pointer-events: none;
        }
        .mcard-img img {
            width: 100%; height: 100%; object-fit: cover;
            display: block;
        }
        .mcard-img .no-photo {
            width: 100%; height: 100%;
            display: flex; align-items: center; justify-content: center;
            background: linear-gradient(145deg, #f5f5f5 0%, #e8e8e8 100%);
        }

        /* ═══ BODY ═══ */
        .mcard-body {
            flex: 1; min-width: 0;
            padding: 18px 16px 16px 18px;
            display: flex; flex-direction: column;
        }

        .mcard-title {
            font-family: 'DM Serif Display', Georgia, serif;
            font-size: 18px; font-weight: 400; color: #1a1a1a;
            line-height: 1.22; letter-spacing: -0.1px;
        }

        /* Thin decorative line under title */
        .mcard-line {
            width: 32px; height: 2px; border-radius: 2px;
            background: linear-gradient(90deg, <?= $theme ?>80, transparent);
            margin: 8px 0 0;
        }

        .mcard-sub {
            font-size: 12.5px; color: #999; line-height: 1.4;
            margin-top: 8px;
            display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
        }

        /* ═══ FOOTER ═══ */
        .mcard-foot {
            margin-top: auto; padding-top: 14px;
            display: flex; align-items: flex-end; justify-content: space-between; gap: 10px;
        }

        /* ═══ PRICE ═══ */
        .mcard-price {
            display: inline-flex; align-items: baseline; gap: 2px;
        }
        .mcard-price .sym {
            font-family: 'Inter', system-ui, sans-serif;
            font-size: 13px; font-weight: 700; color: <?= $theme ?>;
            opacity: .6;
        }
        .mcard-price .val {
            font-family: 'Inter', system-ui, sans-serif;
            font-size: 22px; font-weight: 900; letter-spacing: -0.6px;
            color: <?= $theme ?>;
        }

        /* ═══ ADD BUTTON ═══ */
        .btn-add {
            display: inline-flex; align-items: center; gap: 6px;
            padding: 10px 22px 10px 16px;
            border-radius: 14px;
            font-family: 'Inter', system-ui, sans-serif;
            font-size: 13.5px; font-weight: 700;
            color: #fff; border: none; cursor: pointer;
            transition: all .2s ease;
            -webkit-tap-highlight-color: transparent;
            box-shadow: 0 4px 18px <?= $theme ?>35;
        }
        .btn-add:active { transform: scale(.92); filter: brightness(1.1); }
        .btn-add .bag-icon { width: 17px; height: 17px; flex-shrink: 0; }

        /* ═══ STEPPER ═══ */
        .qty-pill {
            display: inline-flex; align-items: center;
            border-radius: 14px; overflow: hidden;
            border: 2px solid <?= $theme ?>20;
            background: <?= $theme ?>06;
        }
        .qty-pill button {
            width: 38px; height: 38px;
            display: flex; align-items: center; justify-content: center;
            font-size: 20px; font-weight: 700; cursor: pointer;
            border: none; background: transparent; color: <?= $theme ?>;
            transition: background .15s;
            -webkit-tap-highlight-color: transparent;
        }
        .qty-pill button:active { background: <?= $theme ?>12; }
        .qty-pill .qnum {
            min-width: 40px; text-align: center;
            font-family: 'Inter', system-ui, sans-serif;
            font-size: 16px; font-weight: 800; color: <?= $theme ?>;
            border-left: 1px solid <?= $theme ?>15;
            border-right: 1px solid <?= $theme ?>15;
            line-height: 38px;
        }

        /* ═══ MOBILE OPTIMIZATIONS ═══ */
        @media (max-width: 480px) {
            .mcard-img { width: 110px; }
            .mcard { border-radius: 16px; }
            .mcard-body { padding: 12px 12px 10px 14px; }
            .mcard-title { font-size: 15px; }
            .mcard-price .val { font-size: 18px; }
            .mcard-price .sym { font-size: 11px; }

            .btn-add {
                padding: 7px 14px 7px 11px;
                border-radius: 10px;
                font-size: 11px; font-weight: 700;
                gap: 4px;
                box-shadow: 0 3px 12px <?= $theme ?>30;
            }
            .btn-add .bag-icon { width: 13px; height: 13px; }

            .qty-pill { border-radius: 10px; border-width: 1.5px; }
            .qty-pill button {
                width: 30px; height: 30px;
                font-size: 16px; font-weight: 700;
            }
            .qty-pill .qnum {
                min-width: 32px;
                font-size: 13px; font-weight: 800;
                line-height: 30px;
            }
        }

        /* ═══ Category ═══ */
        .cat-hd {
            display: flex; align-items: center; gap: 12px;
            padding: 30px 20px 10px;
        }
        .cat-hd-bar { width: 4px; height: 22px; border-radius: 4px; flex-shrink: 0; }
        .cat-hd h2 {
            font-family: 'DM Serif Display', Georgia, serif;
            font-size: 22px; font-weight: 400; letter-spacing: -0.2px;
        }
        .cat-hd .cat-n {
            font-size: 10px; font-weight: 700; padding: 3px 10px;
            border-radius: 20px; letter-spacing: 0.5px;
        }
        .cat-line {
            height: 1px; margin: 4px 20px 0;
            background: linear-gradient(90deg, transparent, rgba(0,0,0,.05), transparent);
        }

        @keyframes fadeUp {
            from { opacity:0; transform:translateY(14px); }
            to { opacity:1; transform:translateY(0); }
        }
        .anim-up { animation: fadeUp .45s cubic-bezier(.22,1,.36,1) forwards; opacity:0; }
    </style>
</head>
<body class="bg-[#FAF7F5] font-sans" style="--t:<?= $theme ?>">

<!-- ════════════════════════════════════════════════════════ -->
<!-- HERO HEADER                                              -->
<!-- ════════════════════════════════════════════════════════ -->
<header class="relative overflow-hidden">
    <div class="hero-gradient absolute inset-0"></div>
    <div class="absolute -top-28 -right-28 w-80 h-80 rounded-full opacity-[0.06]" style="background:radial-gradient(circle, #fff 0%, transparent 70%)"></div>
    <div class="absolute -bottom-20 -left-20 w-56 h-56 rounded-full opacity-[0.04]" style="background:radial-gradient(circle, #fff 0%, transparent 70%)"></div>

    <button id="cart-toggle"
            class="absolute top-5 right-4 z-30 w-12 h-12 rounded-2xl bg-white/15 backdrop-blur-xl
                   flex items-center justify-center transition active:scale-90 border border-white/20 shadow-lg">
        <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/>
        </svg>
        <span id="cart-badge"
              class="absolute -top-1.5 -right-1.5 min-w-[20px] h-[20px] rounded-full bg-white text-[10px]
                     font-extrabold flex items-center justify-center hidden px-1 shadow-lg"
              style="color:<?= $theme ?>"></span>
    </button>

    <div class="relative px-5 pt-12 pb-10">
        <div class="inline-flex items-center gap-1.5 bg-white/15 backdrop-blur-sm rounded-full px-3.5 py-1.5 mb-4 border border-white/10">
            <span class="w-1.5 h-1.5 rounded-full bg-green-400 animate-pulse"></span>
            <span class="text-[10px] tracking-[0.15em] uppercase font-semibold text-white/90"><?= htmlspecialchars($placeLabel, ENT_QUOTES, 'UTF-8') ?></span>
        </div>

        <div class="flex items-center gap-4">
            <div class="w-[68px] h-[68px] rounded-[22px] flex items-center justify-center flex-shrink-0 overflow-hidden">
                <?php if (!empty($restaurant['logo_url'])): ?>
                    <img src="<?= htmlspecialchars($restaurant['logo_url'], ENT_QUOTES, 'UTF-8') ?>" alt="" class="w-full h-full object-contain">
                <?php else: ?>
                    <span class="text-[28px] font-serif text-white font-bold"><?= $initial ?></span>
                <?php endif; ?>
            </div>
            <div class="min-w-0">
                <h1 class="text-[30px] font-serif text-white leading-[1.1] tracking-tight">
                    <?= htmlspecialchars($restaurant['name'], ENT_QUOTES, 'UTF-8') ?>
                </h1>
                <div class="flex items-center gap-1.5 mt-1.5">
                    <svg class="w-3 h-3 text-white/50 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M5.05 4.05a7 7 0 119.9 9.9L10 18.9l-4.95-4.95a7 7 0 010-9.9zM10 11a2 2 0 100-4 2 2 0 000 4z" clip-rule="evenodd"/>
                    </svg>
                    <p class="text-[11px] text-white/55 leading-snug truncate">
                        <?= htmlspecialchars($restaurant['address'], ENT_QUOTES, 'UTF-8') ?>
                    </p>
                </div>
            </div>
        </div>
    </div>

    <svg class="absolute -bottom-px left-0 right-0 w-full" viewBox="0 0 400 20" preserveAspectRatio="none" style="height:18px">
        <path d="M0,20 C100,6 300,20 400,20 L400,20 L0,20 Z" fill="#FAF7F5"/>
    </svg>
</header>

<!-- ════════════════════════════════════════════════════════ -->
<!-- PROMO BANNER                                             -->
<!-- ════════════════════════════════════════════════════════ -->
<?php if (!empty($restaurant['promo_active']) && !empty($restaurant['promo_text'])): ?>
    <div class="mx-4 mt-5 mb-1 relative overflow-hidden rounded-2xl p-4 flex items-center gap-3 border"
         style="background:<?= $theme ?>08; border-color:<?= $theme ?>18">
        <div class="absolute inset-0 opacity-5" style="background:repeating-linear-gradient(45deg, <?= $theme ?>, <?= $theme ?> 4px, transparent 4px, transparent 12px)"></div>
        <div class="relative flex-none">
            <span class="inline-flex items-center justify-center w-9 h-9 rounded-xl text-white text-[10px] font-extrabold uppercase tracking-wider"
                  style="background:<?= $theme ?>">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A2 2 0 013 12V7a4 4 0 014-4z"/>
                </svg>
            </span>
        </div>
        <div class="relative min-w-0">
            <p class="text-xs font-extrabold tracking-wide uppercase mb-0.5" style="color:<?= $theme ?>"><?= htmlspecialchars($t('special_offer'), ENT_QUOTES, 'UTF-8') ?></p>
            <p class="text-[11px] font-medium text-gray-600 leading-snug">
                <?= htmlspecialchars($restaurant['promo_text'], ENT_QUOTES, 'UTF-8') ?>
            </p>
        </div>
    </div>
<?php endif; ?>

<!-- ════════════════════════════════════════════════════════ -->
<!-- AUTO LOAD STATUS                                         -->
<!-- ════════════════════════════════════════════════════════ -->
<div id="menu-load-status"
     class="hidden mx-4 mt-3 rounded-2xl border px-4 py-2.5 text-xs font-semibold items-center gap-2"
     role="status" aria-live="polite" data-state="loading"
     style="background:<?= $theme ?>08; border-color:<?= $theme ?>25; color:<?= $theme ?>">
    <span id="menu-load-spinner" class="inline-block w-3.5 h-3.5 rounded-full border-2 border-current border-t-transparent animate-spin flex-none" aria-hidden="true"></span>
    <span id="menu-load-status-text" class="flex-1"></span>
    <button type="button" id="menu-load-retry"
            class="hidden underline underline-offset-2 font-bold flex-none">
        <?= htmlspecialchars($t('retry'), ENT_QUOTES, 'UTF-8') ?>
    </button>
</div>

<!-- ════════════════════════════════════════════════════════ -->
<!-- TABLE BADGE                                              -->
<!-- ════════════════════════════════════════════════════════ -->
<?php if ($table): ?>
    <div class="mx-4 mt-3 inline-flex items-center gap-2 bg-white rounded-2xl px-4 py-2.5 shadow-sm border border-gray-100">
        <div class="w-8 h-8 rounded-lg flex items-center justify-center" style="background:<?= $theme ?>10">
            <svg class="w-4 h-4" style="color:<?= $theme ?>" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4 5a1 1 0 011-1h14a1 1 0 011 1v2a1 1 0 01-1 1H5a1 1 0 01-1-1V5zM4 13a1 1 0 011-1h6a1 1 0 011 1v6a1 1 0 01-1 1H5a1 1 0 01-1-1v-6z"/>
            </svg>
        </div>
        <div>
            <span class="text-[10px] font-semibold text-gray-400 uppercase tracking-wider"><?= htmlspecialchars($t('your_table'), ENT_QUOTES, 'UTF-8') ?></span>
            <p class="text-sm font-bold text-gray-900 -mt-0.5"><?= htmlspecialchars($t('table'), ENT_QUOTES, 'UTF-8') ?> <?= $table ?></p>
        </div>
    </div>
<?php endif; ?>

<!-- ════════════════════════════════════════════════════════ -->
<!-- CATEGORY NAVIGATION PILLS                                 -->
<!-- ════════════════════════════════════════════════════════ -->
<?php if ((int)($menuData['visible_categories'] ?? 0) > 0): ?>
<div class="sticky top-0 z-20 bg-[#FAF7F5]/95 backdrop-blur-lg border-b border-gray-100">
    <div id="cat-nav" class="flex gap-2 px-4 py-3 overflow-x-auto hide-scroll">
        <button type="button" data-cat="all"
                class="cat-pill active flex-none px-4 py-2 rounded-full text-xs font-bold transition whitespace-nowrap border"
                style="border-color:<?= $theme ?>30">
            <?= htmlspecialchars($t('all'), ENT_QUOTES, 'UTF-8') ?>
        </button>
        <?php foreach ($categories as $cat): ?>
            <?php if (empty($grouped[$cat['id']])) continue; ?>
            <button type="button" data-cat="<?= $cat['id'] ?>"
                    class="cat-pill flex-none px-4 py-2 rounded-full text-xs font-bold transition whitespace-nowrap border"
                    style="border-color:<?= $theme ?>20; color:<?= $theme ?>">
                <?= htmlspecialchars($cat['name'], ENT_QUOTES, 'UTF-8') ?>
            </button>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- ════════════════════════════════════════════════════════ -->
<!-- MENU CONTENT                                             -->
<!-- ════════════════════════════════════════════════════════ -->
<main id="menu" class="pb-40"
      data-auto-load="<?= $autoLoad ? '1' : '0' ?>"
      data-menu-signature="<?= htmlspecialchars($menuSignature, ENT_QUOTES, 'UTF-8') ?>"
      data-total-items="<?= (int)$menuData['total_items'] ?>">
    <?php if ((int)($menuData['visible_categories'] ?? 0) > 0): ?>
        <?php foreach ($categories as $cat): ?>
            <?php $catItems = $grouped[$cat['id']] ?? []; ?>
            <?php if (empty($catItems)) continue; ?>

            <div data-cat-section="<?= $cat['id'] ?>">

                <!-- Category header -->
                <div class="cat-hd">
                    <div class="cat-hd-bar" style="background:<?= $theme ?>"></div>
                    <h2 style="color:<?= $theme ?>"><?= htmlspecialchars($cat['name'], ENT_QUOTES, 'UTF-8') ?></h2>
                    <span class="cat-n" style="background:<?= $theme ?>10; color:<?= $theme ?>">
                        <?= count($catItems) ?> <?= htmlspecialchars($t(count($catItems) === 1 ? 'item' : 'items'), ENT_QUOTES, 'UTF-8') ?>
                    </span>
                </div>
                <div class="cat-line"></div>

                <!-- Items -->
                <div class="px-4 mt-3 space-y-3">
                <?php foreach ($catItems as $item): ?>
                    <?php $hasImg = !empty($item['image_url']); ?>
                    <div class="mcard anim-up"
                         data-item-id="<?= (int)$item['id'] ?>"
                         data-item-name="<?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?>"
                         data-item-price="<?= (float)$item['price'] ?>"
                         data-item-cat="<?= $cat['id'] ?>">

                        <div class="mcard-img">
                            <?php if ($hasImg): ?>
                                <img src="<?= htmlspecialchars($item['image_url'], ENT_QUOTES, 'UTF-8') ?>"
                                     alt="<?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?>"
                                     loading="lazy" decoding="async">
                            <?php else: ?>
                                <div class="no-photo">
                                    <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#d4d4d4" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M18 8h1a4 4 0 010 8h-1M2 8h16v9a4 4 0 01-4 4H6a4 4 0 01-4-4V8z"/>
                                        <line x1="6" y1="1" x2="6" y2="4"/><line x1="10" y1="1" x2="10" y2="4"/><line x1="14" y1="1" x2="14" y2="4"/>
                                    </svg>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="mcard-body">
                            <div>
                                <h3 class="mcard-title"><?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?></h3>
                                <div class="mcard-line"></div>
                                <?php if (!empty($item['portion_info'])): ?>
                                    <p class="mcard-sub"><?= htmlspecialchars($item['portion_info'], ENT_QUOTES, 'UTF-8') ?></p>
                                <?php endif; ?>
                            </div>
                            <div class="mcard-foot">
                                <div class="mcard-price">
                                    <span class="sym"><?= htmlspecialchars($sym, ENT_QUOTES, 'UTF-8') ?></span>
                                    <span class="val"><?= number_format((float)$item['price'], 0) ?></span>
                                </div>
                                <div class="item-action">
                                    <button type="button" class="btn-add" data-action="add" style="background:<?= $theme ?>">
                                        <svg class="bag-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z"/>
                                            <line x1="3" y1="6" x2="21" y2="6"/>
                                            <path d="M16 10a4 4 0 01-8 0"/>
                                        </svg>
                                        <?= htmlspecialchars($t('add'), ENT_QUOTES, 'UTF-8') ?>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
                </div>

            </div>
        <?php endforeach; ?>
    <?php else: ?>
        <div class="flex flex-col items-center justify-center py-32 text-center px-6">
            <div class="w-20 h-20 rounded-3xl flex items-center justify-center mb-5" style="background:<?= $theme ?>10">
                <svg class="w-10 h-10" style="color:<?= $theme ?>40" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/>
                </svg>
            </div>
            <p class="text-base font-bold text-gray-400"><?= htmlspecialchars($t('menu_coming_soon'), ENT_QUOTES, 'UTF-8') ?></p>
            <p class="text-xs text-gray-300 mt-1"><?= htmlspecialchars($t('check_back_later'), ENT_QUOTES, 'UTF-8') ?></p>
        </div>
    <?php endif; ?>
</main>

<!-- ════════════════════════════════════════════════════════ -->
<!-- FLOATING CART BAR                                         -->
<!-- ════════════════════════════════════════════════════════ -->
<div id="cart-bar"
     class="cart-float fixed bottom-0 left-0 right-0 z-50 px-4 pb-4">
    <div class="bg-gray-900/95 backdrop-blur-xl rounded-2xl shadow-[0_-4px_30px_rgba(0,0,0,.25)] p-4 flex flex-col sm:flex-row items-stretch sm:items-center gap-3 sm:gap-4 max-w-lg mx-auto
                border border-white/5">
        <div class="flex-1 min-w-0">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl flex items-center justify-center shadow-lg flex-none"
                     style="background:<?= $theme ?>">
                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/>
                    </svg>
                </div>
                <div class="min-w-0">
                    <p class="text-white text-sm font-bold leading-tight">
                        <span id="cart-count">0</span> <span id="cart-item-label"><?= htmlspecialchars($t('items'), ENT_QUOTES, 'UTF-8') ?></span>
                    </p>
                    <p class="text-gray-400 text-[11px] mt-0.5 truncate">
                        <?= htmlspecialchars($t('total'), ENT_QUOTES, 'UTF-8') ?> <span id="cart-total" class="font-extrabold text-white"><?= htmlspecialchars($symPrefix, ENT_QUOTES, 'UTF-8') ?>0</span>
                    </p>
                </div>
            </div>
        </div>

        <button id="cart-order"
                class="w-full sm:w-auto flex-none text-white text-sm font-extrabold rounded-xl px-8 py-3.5 transition active:scale-95 shadow-lg"
                style="background:<?= $theme ?>; box-shadow:0 4px 20px <?= $theme ?>50">
            <?= htmlspecialchars($t('order'), ENT_QUOTES, 'UTF-8') ?>
            <svg class="w-4 h-4 inline-block ml-1 -mt-0.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M14 5l7 7m0 0l-7 7m7-7H3"/>
            </svg>
        </button>
    </div>
</div>

<!-- ════════════════════════════════════════════════════════ -->
<!-- ORDER CONFIRMATION MODAL                                  -->
<!-- ════════════════════════════════════════════════════════ -->
<div id="order-modal" class="fixed inset-0 z-[60] hidden">
    <div class="absolute inset-0 bg-black/50 backdrop-blur-sm"></div>
    <div class="absolute inset-x-4 bottom-4 top-1/3 bg-white rounded-3xl shadow-2xl p-6 flex flex-col">
        <div class="flex-1 flex flex-col items-center justify-center text-center">
            <div class="w-16 h-16 rounded-full flex items-center justify-center mb-4" style="background:<?= $theme ?>15">
                <svg class="w-8 h-8" style="color:<?= $theme ?>" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                </svg>
            </div>
            <h3 class="text-lg font-extrabold text-gray-900 mb-1"><?= htmlspecialchars($t('order_sent_title'), ENT_QUOTES, 'UTF-8') ?></h3>
            <p class="text-sm text-gray-500"><?= htmlspecialchars($t('order_sent_desc', ['channel' => ucfirst($channel)]), ENT_QUOTES, 'UTF-8') ?></p>
        </div>
        <button id="modal-close"
                class="w-full py-3.5 rounded-xl text-white text-sm font-extrabold transition active:scale-95"
                style="background:<?= $theme ?>">
            <?= htmlspecialchars($t('done'), ENT_QUOTES, 'UTF-8') ?>
        </button>
    </div>
</div>

<!-- ════════════════════════════════════════════════════════ -->
<!-- JAVASCRIPT                                               -->
<!-- ════════════════════════════════════════════════════════ -->
<script>
(() => {
    'use strict';

    const SYM       = <?= json_encode($symPrefix) ?>;
    const THEME     = <?= json_encode($theme) ?>;
    const REST_NAME = <?= json_encode($restaurant['name']) ?>;
    const PHONE     = <?= json_encode($phoneClean) ?>;
    const CHANNEL   = <?= json_encode($channel) ?>;
    const TABLE     = <?= json_encode($table) ?>;
    const WA_BASE   = <?= json_encode($whatsappLink) ?>;
    const T_ADD     = <?= json_encode($t('add')) ?>;
    const T_ITEM    = <?= json_encode($t('item')) ?>;
    const T_ITEMS   = <?= json_encode($t('items')) ?>;
    const T_TABLE   = <?= json_encode($t('table')) ?>;
    const T_THANKS  = <?= json_encode($t('thank_you')) ?>;
    const T_ALL     = <?= json_encode($t('all')) ?>;
    const T_MENU_SOON = <?= json_encode($t('menu_coming_soon')) ?>;
    const T_CHECK_BACK = <?= json_encode($t('check_back_later')) ?>;
    const T_LOADING = <?= json_encode($t('loading_menu')) ?>;
    const T_LOAD_ERROR = <?= json_encode($t('menu_load_error')) ?>;
    const MENU_SLUG = <?= json_encode((string)$restaurant['slug']) ?>;
    const AUTO_LOAD = <?= $autoLoad ? 'true' : 'false' ?>;
    const MENU_API  = '/api/menu';
    let currentSignature = <?= json_encode($menuSignature) ?>;
    let activeCat = 'all';
    let autoLoadInFlight = false;
    let autoLoadDone = false;

    const cart = {};

    // ── DOM refs ──────────────────────────────────
    const menuEl      = document.getElementById('menu');
    const cartBar     = document.getElementById('cart-bar');
    const cartBadge   = document.getElementById('cart-badge');
    const cartCount   = document.getElementById('cart-count');
    const cartItemLabel = document.getElementById('cart-item-label');
    const cartTotal   = document.getElementById('cart-total');
    const cartOrder   = document.getElementById('cart-order');
    const cartToggle  = document.getElementById('cart-toggle');
    const orderModal  = document.getElementById('order-modal');
    const modalClose  = document.getElementById('modal-close');
    const catNav      = document.getElementById('cat-nav');
    const loadStatus  = document.getElementById('menu-load-status');
    const loadStatusText = document.getElementById('menu-load-status-text');
    const loadSpinner = document.getElementById('menu-load-spinner');
    const loadRetry   = document.getElementById('menu-load-retry');

    // ── Category filter ───────────────────────────
    function applyCategoryFilter(catId) {
        activeCat = catId || 'all';

        menuEl.querySelectorAll('[data-cat-section]').forEach(sec => {
            sec.style.display = (activeCat === 'all' || sec.dataset.catSection === activeCat) ? '' : 'none';
        });

        if (catNav) {
            catNav.querySelectorAll('.cat-pill').forEach(p => {
                const on = p.dataset.cat === activeCat;
                p.classList.toggle('active', on);
                p.style.background = on ? THEME : 'transparent';
                p.style.color = on ? '#fff' : THEME;
            });
        }
    }

    if (catNav) {
        catNav.addEventListener('click', e => {
            const pill = e.target.closest('[data-cat]');
            if (!pill) return;

            applyCategoryFilter(pill.dataset.cat);

            if (pill.dataset.cat !== 'all') {
                const target = menuEl.querySelector(`[data-cat-section="${pill.dataset.cat}"]`);
                if (target) {
                    setTimeout(() => {
                        target.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    }, 50);
                }
            }
        });
    }

    // ── Add item ──────────────────────────────────
    menuEl.addEventListener('click', e => {
        const btn = e.target.closest('[data-action="add"]');
        if (!btn) return;

        const card = btn.closest('[data-item-id]');
        const id    = card.dataset.itemId;
        const name  = card.dataset.itemName;
        const price = parseFloat(card.dataset.itemPrice);

        if (cart[id]) {
            cart[id].qty++;
        } else {
            cart[id] = { id: Number(id), name, price, qty: 1 };
        }

        const wrap = btn.closest('.item-action') || btn.parentElement;
        wrap.innerHTML = buildStepper(cart[id].qty);
        renderCart();
    });

    // ── Quantity stepper ──────────────────────────
    menuEl.addEventListener('click', e => {
        const btn = e.target.closest('[data-action]');
        if (!btn) return;
        const action = btn.dataset.action;
        if (action === 'add') return;

        const card = btn.closest('[data-item-id]');
        const id = card.dataset.itemId;

        if (action === 'inc') {
            cart[id].qty++;
        } else if (action === 'dec') {
            cart[id].qty--;
            if (cart[id].qty <= 0) {
                delete cart[id];
                const wrap = card.querySelector('.item-action');
                if (wrap) {
                    wrap.innerHTML = `<button type="button" class="btn-add" data-action="add" style="background:${THEME}">
                        <svg class="bag-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 01-8 0"/></svg>
                        ${T_ADD}
                    </button>`;
                }
                renderCart();
                return;
            }
        }

        const numEl = card.querySelector('.qnum');
        if (numEl) numEl.textContent = cart[id].qty;
        renderCart();
    });

    function buildStepper(qty) {
        return `<div class="qty-pill">
            <button type="button" data-action="dec" style="color:${THEME}">&minus;</button>
            <span class="qnum">${qty}</span>
            <button type="button" data-action="inc" style="color:${THEME}">+</button>
        </div>`;
    }

    // ── Render cart ───────────────────────────────
    function renderCart() {
        const entries = Object.values(cart);
        const totalQty   = entries.reduce((s, i) => s + i.qty, 0);
        const totalPrice = entries.reduce((s, i) => s + i.price * i.qty, 0);

        if (totalQty > 0) {
            cartBadge.textContent = totalQty;
            cartBadge.classList.remove('hidden');
            cartBar.classList.add('show');
        } else {
            cartBadge.classList.add('hidden');
            cartBar.classList.remove('show');
        }

        cartCount.textContent = totalQty;
        cartItemLabel.textContent = totalQty === 1 ? T_ITEM : T_ITEMS;
        cartTotal.textContent = SYM + totalPrice.toFixed(0);
    }

    // ── Order via WhatsApp / Telegram ─────────────
    cartOrder.addEventListener('click', () => {
        const entries = Object.values(cart);
        if (entries.length === 0) return;

        const totalPrice = entries.reduce((s, i) => s + i.price * i.qty, 0);
        const waWindow = window.open('', '_blank');

        const fd = new FormData();
        fd.append('action', 'create_order');
        fd.append('items', JSON.stringify(entries.map(i => ({ id: i.id, qty: i.qty }))));
        if (TABLE) fd.append('table', String(TABLE));

        cartOrder.disabled = true;
        cartOrder.style.opacity = '0.7';

        fetch('', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(r => r.json())
            .then(d => {
                cartOrder.disabled = false;
                cartOrder.style.opacity = '';
                if (!d || !d.ok) {
                    if (waWindow) waWindow.close();
                    alert((d && d.error) ? d.error : 'Could not send order. Please try again.');
                    return;
                }

                let msg = `*${REST_NAME}*\n`;
                msg += `Order #${d.order_id}\n`;
                msg += TABLE ? `${T_TABLE} ${TABLE}\n` : '';
                msg += `_____________________\n\n`;
                entries.forEach(item => {
                    const total = (item.price * item.qty).toFixed(0);
                    msg += `${item.qty}x  ${item.name}   ${SYM}${total}\n`;
                });
                msg += `_____________________\n`;
                msg += `*Total: ${SYM}${totalPrice.toFixed(0)}*\n`;
                msg += `\n${T_THANKS}`;

                const waUrl = WA_BASE + '?text=' + encodeURIComponent(msg);

                Object.keys(cart).forEach(k => delete cart[k]);
                renderCart();

                if (waWindow) {
                    waWindow.location.href = waUrl;
                } else {
                    window.open(waUrl, '_blank');
                }

                // Show confirmation modal
                orderModal.classList.remove('hidden');
            })
            .catch(() => {
                cartOrder.disabled = false;
                cartOrder.style.opacity = '';
                if (waWindow) waWindow.close();
                alert('Could not send order. Please try again.');
            });
    });

    modalClose.addEventListener('click', () => {
        orderModal.classList.add('hidden');
    });

    // ── Scroll to top on cart icon click ──────────
    cartToggle.addEventListener('click', () => {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    });

    // ── Auto Load menu ────────────────────────────
    function escapeHtml(value) {
        return String(value == null ? '' : value).replace(/[&<>"']/g, ch => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[ch]));
    }

    function buildMenuItemCard(item) {
        const name = escapeHtml(item.name);
        const price = Number(item.price);
        const priceText = escapeHtml(item.price_display != null ? item.price_display : price.toFixed(0));
        const hasImg = item.image_url && String(item.image_url).trim() !== '';
        const imgHtml = hasImg
            ? `<img src="${escapeHtml(item.image_url)}" alt="${name}" loading="lazy" decoding="async">`
            : `<div class="no-photo"><svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#d4d4d4" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8h1a4 4 0 010 8h-1M2 8h16v9a4 4 0 01-4 4H6a4 4 0 01-4-4V8z"/><line x1="6" y1="1" x2="6" y2="4"/><line x1="10" y1="1" x2="10" y2="4"/><line x1="14" y1="1" x2="14" y2="4"/></svg></div>`;
        const portionHtml = item.portion_info ? `<p class="mcard-sub">${escapeHtml(item.portion_info)}</p>` : '';
        const inCart = cart[String(item.id)];
        const actionHtml = inCart
            ? buildStepper(inCart.qty)
            : `<button type="button" class="btn-add" data-action="add" style="background:${THEME}">
                    <svg class="bag-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 01-8 0"/></svg>
                    ${escapeHtml(T_ADD)}
                </button>`;

        return `<div class="mcard anim-up" data-item-id="${Number(item.id)}" data-item-name="${name}" data-item-price="${price}" data-item-cat="${Number(item.category_id)}">
            <div class="mcard-img">${imgHtml}</div>
            <div class="mcard-body">
                <div>
                    <h3 class="mcard-title">${name}</h3>
                    <div class="mcard-line"></div>
                    ${portionHtml}
                </div>
                <div class="mcard-foot">
                    <div class="mcard-price"><span class="sym">${escapeHtml(SYM)}</span><span class="val">${priceText}</span></div>
                    <div class="item-action">${actionHtml}</div>
                </div>
            </div>
        </div>`;
    }

    function renderMenuFromApi(data) {
        if (!menuEl || !data || !Array.isArray(data.categories)) return;

        const seen = {};
        const cats = [];
        data.categories.forEach(cat => {
            if (!cat || !Array.isArray(cat.items)) return;
            const items = [];
            cat.items.forEach(item => {
                if (!item || item.id == null || Number(item.is_available) === 0) return;
                const id = String(item.id);
                if (seen[id]) return;
                seen[id] = true;
                items.push(item);
            });
            if (items.length > 0) cats.push({ id: Number(cat.id), name: cat.name, items: items });
        });

        if (cats.length === 0) {
            menuEl.innerHTML = `<div class="flex flex-col items-center justify-center py-32 text-center px-6">
                <div class="w-20 h-20 rounded-3xl flex items-center justify-center mb-5" style="background:${THEME}10">
                    <svg class="w-10 h-10" style="color:${THEME}40" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/></svg>
                </div>
                <p class="text-base font-bold text-gray-400">${escapeHtml(T_MENU_SOON)}</p>
                <p class="text-xs text-gray-300 mt-1">${escapeHtml(T_CHECK_BACK)}</p>
            </div>`;
        } else {
            menuEl.innerHTML = cats.map(cat => {
                const count = cat.items.length;
                const countLabel = escapeHtml(count === 1 ? T_ITEM : T_ITEMS);
                return `<div data-cat-section="${cat.id}">
                    <div class="cat-hd">
                        <div class="cat-hd-bar" style="background:${THEME}"></div>
                        <h2 style="color:${THEME}">${escapeHtml(cat.name)}</h2>
                        <span class="cat-n" style="background:${THEME}10; color:${THEME}">${count} ${countLabel}</span>
                    </div>
                    <div class="cat-line"></div>
                    <div class="px-4 mt-3 space-y-3">${cat.items.map(buildMenuItemCard).join('')}</div>
                </div>`;
            }).join('');
        }

        if (catNav) {
            const navWrap = catNav.parentElement;
            if (cats.length === 0) {
                if (navWrap) navWrap.style.display = 'none';
            } else {
                if (navWrap) navWrap.style.display = '';
                const allBtn = `<button type="button" data-cat="all" class="cat-pill flex-none px-4 py-2 rounded-full text-xs font-bold transition whitespace-nowrap border" style="border-color:${THEME}30">${escapeHtml(T_ALL)}</button>`;
                const catBtns = cats.map(cat => `<button type="button" data-cat="${cat.id}" class="cat-pill flex-none px-4 py-2 rounded-full text-xs font-bold transition whitespace-nowrap border" style="border-color:${THEME}20; color:${THEME}">${escapeHtml(cat.name)}</button>`).join('');
                catNav.innerHTML = allBtn + catBtns;
                if (!catNav.querySelector(`[data-cat="${activeCat}"]`)) activeCat = 'all';
                applyCategoryFilter(activeCat);
            }
        }
    }

    function setMenuLoadState(state, message) {
        if (!loadStatus) return;
        if (state === 'hidden') {
            loadStatus.classList.add('hidden');
            loadStatus.style.display = '';
            return;
        }
        loadStatus.classList.remove('hidden');
        loadStatus.style.display = 'flex';
        loadStatus.dataset.state = state;
        if (loadStatusText) loadStatusText.textContent = message || '';
        if (loadSpinner) loadSpinner.style.display = state === 'loading' ? 'inline-block' : 'none';
        if (loadRetry) loadRetry.style.display = state === 'loading' ? 'none' : 'inline-block';
        if (state === 'loading') {
            loadStatus.style.background = THEME + '08';
            loadStatus.style.borderColor = THEME + '25';
            loadStatus.style.color = THEME;
        } else {
            loadStatus.style.background = '#FEF2F2';
            loadStatus.style.borderColor = '#FECACA';
            loadStatus.style.color = '#B91C1C';
        }
    }

    async function autoLoadMenu(force) {
        if (!AUTO_LOAD || autoLoadInFlight) return;
        if (autoLoadDone && !force) return;

        autoLoadInFlight = true;
        setMenuLoadState('loading', T_LOADING);

        try {
            const res = await fetch(MENU_API + '?slug=' + encodeURIComponent(MENU_SLUG), {
                method: 'GET',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const data = await res.json();
            if (!data || data.ok !== true || !Array.isArray(data.categories) || !Array.isArray(data.items)) {
                throw new Error('Invalid menu response');
            }

            const uniqueIds = {};
            data.items.forEach(it => {
                if (it && it.id != null && Number(it.is_available) !== 0) uniqueIds[String(it.id)] = true;
            });
            const domCount = menuEl.querySelectorAll('[data-item-id]').length;
            const needsRender = typeof data.signature !== 'string'
                || data.signature !== currentSignature
                || domCount !== Object.keys(uniqueIds).length;

            if (needsRender) {
                renderMenuFromApi(data);
                if (typeof data.signature === 'string') currentSignature = data.signature;
            }

            autoLoadDone = true;
            setMenuLoadState('hidden');
        } catch (err) {
            autoLoadDone = false;
            setMenuLoadState('error', T_LOAD_ERROR);
        } finally {
            autoLoadInFlight = false;
        }
    }

    if (loadRetry) {
        loadRetry.addEventListener('click', () => { autoLoadMenu(true); });
    }

    // ── Initial render ────────────────────────────
    renderCart();
    if (AUTO_LOAD) {
        autoLoadMenu(false);
    }

})();
</script>

</body>
</html>
