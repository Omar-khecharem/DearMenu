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

$slug  = trim(filter_input(INPUT_GET, 'slug', FILTER_SANITIZE_FULL_SPECIAL_CHARS) ?? '', '/');
$table = filter_input(INPUT_GET, 'table', FILTER_VALIDATE_INT);

if ($slug === '') {
    $slug = 'starbucks-india';
}

$db = Database::getInstance();

$restaurant = $db->fetchOne(
    'SELECT id, name, slug, address, phone_number, order_channel,
            currency_symbol, theme_color, promo_active, promo_text, place_type, logo_url
     FROM restaurants WHERE slug = :slug LIMIT 1',
    ['slug' => $slug]
);

if (!$restaurant) {
    http_response_code(404);
    echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Not Found</title></head><body style="display:flex;align-items:center;justify-content:center;height:100vh;font-family:system-ui;color:#888"><div style="text-align:center"><h1 style="font-size:48px;margin:0">404</h1><p>Restaurant not found</p></div></body></html>';
    exit;
}

$categories = $db->fetchAll(
    'SELECT id, name FROM categories WHERE restaurant_id = :rid ORDER BY sort_order ASC, id ASC',
    ['rid' => $restaurant['id']]
);

$items = $db->fetchAll(
    'SELECT id, category_id, name, portion_info, price, is_veg, is_available, image_url
     FROM menu_items WHERE restaurant_id = :rid AND is_available = 1 ORDER BY category_id ASC, sort_order ASC, id ASC',
    ['rid' => $restaurant['id']]
);

$grouped = [];
foreach ($items as $item) {
    $grouped[$item['category_id']][] = $item;
}

$themeMap = [
    'forest'     => '#046A38', 'terracotta' => '#C85A32', 'charcoal'   => '#2B2B2B',
    'wine'       => '#722F37', 'ocean'      => '#1D5D9B', 'amber'      => '#C68B59',
];
$theme = $themeMap[$restaurant['theme_color']] ?? '#722F37';
$sym   = $restaurant['currency_symbol'] ?? '₹';

// Theme gradient (darken for header)
$themeDark = $theme;
$themeLight = $theme . '15';

$placeLabels = [
    'cafe' => 'CAFE', 'restaurant' => 'RESTAURANT', 'hotel' => 'HOTEL',
    'bar' => 'BAR', 'ice_cream' => 'ICE CREAM', 'juice_corner' => 'JUICE CORNER',
];
$placeLabel = $placeLabels[$restaurant['place_type']] ?? 'RESTAURANT';

$phoneClean = preg_replace('/[^\d]/', '', $restaurant['phone_number']);
$channel    = $restaurant['order_channel'];
$whatsappLink = $channel === 'telegram'
    ? 'https://t.me/' . ltrim($phoneClean, '0')
    : 'https://wa.me/' . $phoneClean;

// Initial letter for logo
$initial = mb_strtoupper(mb_substr($restaurant['name'], 0, 1), 'UTF-8');
?>
<?php
$metaTitle = htmlspecialchars($restaurant['name'], ENT_QUOTES, 'UTF-8') . ' | Digital Menu – DearMenu';
$metaDescription = htmlspecialchars($restaurant['name'], ENT_QUOTES, 'UTF-8') . ' – Explore the full menu at ' . htmlspecialchars($restaurant['address'], ENT_QUOTES, 'UTF-8') . '. Browse dishes, prices & order directly via ' . ucfirst($channel) . '. Contactless QR menu by DearMenu.';
$ogImage = !empty($restaurant['logo_url']) ? htmlspecialchars($restaurant['logo_url'], ENT_QUOTES, 'UTF-8') : 'https://dearmenu.com/og-default.png';
$canonicalUrl = 'https://dearmenu.com/' . htmlspecialchars($restaurant['slug'], ENT_QUOTES, 'UTF-8');
$restaurantType = $restaurant['place_type'] ?? 'restaurant';
?>
<!DOCTYPE html>
<html lang="en" prefix="og: https://ogp.me/ns#">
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
    <meta property="og:locale" content="en_US">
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
            "addressCountry": "IN"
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
                                "priceCurrency" => "INR",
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
            <span class="text-[10px] tracking-[0.15em] uppercase font-semibold text-white/90"><?= $placeLabel ?></span>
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
            <p class="text-xs font-extrabold tracking-wide uppercase mb-0.5" style="color:<?= $theme ?>">Special Offer</p>
            <p class="text-[11px] font-medium text-gray-600 leading-snug">
                <?= htmlspecialchars($restaurant['promo_text'], ENT_QUOTES, 'UTF-8') ?>
            </p>
        </div>
    </div>
<?php endif; ?>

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
            <span class="text-[10px] font-semibold text-gray-400 uppercase tracking-wider">Your Table</span>
            <p class="text-sm font-bold text-gray-900 -mt-0.5">Table <?= $table ?></p>
        </div>
    </div>
<?php endif; ?>

<!-- ════════════════════════════════════════════════════════ -->
<!-- CATEGORY NAVIGATION PILLS                                 -->
<!-- ════════════════════════════════════════════════════════ -->
<?php if (count($categories) > 0): ?>
<div class="sticky top-0 z-20 bg-[#FAF7F5]/95 backdrop-blur-lg border-b border-gray-100">
    <div id="cat-nav" class="flex gap-2 px-4 py-3 overflow-x-auto hide-scroll">
        <button data-cat="all"
                class="cat-pill active flex-none px-4 py-2 rounded-full text-xs font-bold transition whitespace-nowrap border"
                style="border-color:<?= $theme ?>30">
            All
        </button>
        <?php foreach ($categories as $cat): ?>
            <?php if (empty($grouped[$cat['id']])) continue; ?>
            <button data-cat="<?= $cat['id'] ?>"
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
<main id="menu" class="pb-40">
    <?php if (!empty($categories)): ?>
        <?php foreach ($categories as $cat): ?>
            <?php $catItems = $grouped[$cat['id']] ?? []; ?>
            <?php if (empty($catItems)) continue; ?>

            <div data-cat-section="<?= $cat['id'] ?>">

                <!-- Category header -->
                <div class="cat-hd">
                    <div class="cat-hd-bar" style="background:<?= $theme ?>"></div>
                    <h2 style="color:<?= $theme ?>"><?= htmlspecialchars($cat['name'], ENT_QUOTES, 'UTF-8') ?></h2>
                    <span class="cat-n" style="background:<?= $theme ?>10; color:<?= $theme ?>">
                        <?= count($catItems) ?> <?= count($catItems) === 1 ? 'item' : 'items' ?>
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
                                     loading="lazy">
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
                                    <span class="sym"><?= $sym ?></span>
                                    <span class="val"><?= number_format((float)$item['price'], 0) ?></span>
                                </div>
                                <div class="item-action">
                                    <button type="button" class="btn-add" data-action="add" style="background:<?= $theme ?>">
                                        <svg class="bag-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z"/>
                                            <line x1="3" y1="6" x2="21" y2="6"/>
                                            <path d="M16 10a4 4 0 01-8 0"/>
                                        </svg>
                                        Add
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
            <p class="text-base font-bold text-gray-400">Menu coming soon</p>
            <p class="text-xs text-gray-300 mt-1">Check back later</p>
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
                        <span id="cart-count">0</span> item<span id="cart-plural" class="hidden">s</span>
                    </p>
                    <p class="text-gray-400 text-[11px] mt-0.5 truncate">
                        Total: <span id="cart-total" class="font-extrabold text-white">₹0</span>
                    </p>
                </div>
            </div>
        </div>

        <button id="cart-order"
                class="w-full sm:w-auto flex-none text-white text-sm font-extrabold rounded-xl px-8 py-3.5 transition active:scale-95 shadow-lg"
                style="background:<?= $theme ?>; box-shadow:0 4px 20px <?= $theme ?>50">
            Order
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
            <h3 class="text-lg font-extrabold text-gray-900 mb-1">Order Sent!</h3>
            <p class="text-sm text-gray-500">Your order has been sent via <?= ucfirst($channel) ?>. We'll confirm shortly.</p>
        </div>
        <button id="modal-close"
                class="w-full py-3.5 rounded-xl text-white text-sm font-extrabold transition active:scale-95"
                style="background:<?= $theme ?>">
            Done
        </button>
    </div>
</div>

<!-- ════════════════════════════════════════════════════════ -->
<!-- JAVASCRIPT                                               -->
<!-- ════════════════════════════════════════════════════════ -->
<script>
(() => {
    'use strict';

    const SYM       = <?= json_encode($sym) ?>;
    const THEME     = <?= json_encode($theme) ?>;
    const REST_NAME = <?= json_encode($restaurant['name']) ?>;
    const PHONE     = <?= json_encode($phoneClean) ?>;
    const CHANNEL   = <?= json_encode($channel) ?>;
    const TABLE     = <?= json_encode($table) ?>;
    const WA_BASE   = <?= json_encode($whatsappLink) ?>;

    const cart = {};

    // ── DOM refs ──────────────────────────────────
    const menuEl      = document.getElementById('menu');
    const cartBar     = document.getElementById('cart-bar');
    const cartBadge   = document.getElementById('cart-badge');
    const cartCount   = document.getElementById('cart-count');
    const cartPlural  = document.getElementById('cart-plural');
    const cartTotal   = document.getElementById('cart-total');
    const cartOrder   = document.getElementById('cart-order');
    const cartToggle  = document.getElementById('cart-toggle');
    const orderModal  = document.getElementById('order-modal');
    const modalClose  = document.getElementById('modal-close');
    const catNav      = document.getElementById('cat-nav');

    // ── Category filter ───────────────────────────
    if (catNav) {
        catNav.addEventListener('click', e => {
            const pill = e.target.closest('[data-cat]');
            if (!pill) return;

            // Active state
            catNav.querySelectorAll('.cat-pill').forEach(p => {
                p.classList.remove('active');
                p.style.background = 'transparent';
                p.style.color = THEME;
            });
            pill.classList.add('active');
            pill.style.background = THEME;
            pill.style.color = '#fff';

            const catId = pill.dataset.cat;

            // Show/hide items
            menuEl.querySelectorAll('[data-cat-section]').forEach(sec => {
                if (catId === 'all') {
                    sec.style.display = '';
                } else {
                    sec.style.display = sec.dataset.catSection === catId ? '' : 'none';
                }
            });

            // Scroll to first visible section
            if (catId !== 'all') {
                const target = menuEl.querySelector(`[data-cat-section="${catId}"]`);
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
            cart[id] = { name, price, qty: 1 };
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
                        Add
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
            cartPlural.classList.toggle('hidden', totalQty === 1);
        } else {
            cartBadge.classList.add('hidden');
            cartBar.classList.remove('show');
        }

        cartCount.textContent = totalQty;
        cartTotal.textContent = SYM + totalPrice.toFixed(0);
    }

    // ── Order via WhatsApp / Telegram ─────────────
    cartOrder.addEventListener('click', () => {
        const entries = Object.values(cart);
        if (entries.length === 0) return;

        const totalPrice = entries.reduce((s, i) => s + i.price * i.qty, 0);

        let msg = `*${REST_NAME}*\n`;
        msg += TABLE ? `Table ${TABLE}\n` : '';
        msg += `_____________________\n\n`;

        entries.forEach(item => {
            const total = (item.price * item.qty).toFixed(0);
            msg += `${item.qty}x  ${item.name}   ${SYM}${total}\n`;
        });

        msg += `_____________________\n`;
        msg += `*Total: ${SYM}${totalPrice.toFixed(0)}*\n`;
        msg += `\nMerci !`;

        const encoded = encodeURIComponent(msg);
        window.open(WA_BASE + '?text=' + encoded, '_blank');

        // Show confirmation modal
        orderModal.classList.remove('hidden');
    });

    modalClose.addEventListener('click', () => {
        orderModal.classList.add('hidden');
    });

    // ── Scroll to top on cart icon click ──────────
    cartToggle.addEventListener('click', () => {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    });

    // ── Initial render ────────────────────────────
    renderCart();

})();
</script>

</body>
</html>
