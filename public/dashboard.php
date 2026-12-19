<?php declare(strict_types=1);

/**
 * DearMenu – Dashboard / Live Preview (Fixed Layout)
 * PHP 8.2 + PDO + Tailwind CSS 3.x + Vanilla JS
 */

session_start();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/locales.php';
require_once __DIR__ . '/config/schema.php';

if (empty($_SESSION['user_id'])) { header('Location: /login'); exit; }

$db = Database::getInstance();
dm_ensure_schema($db);
$restaurant = $db->fetchOne('SELECT * FROM restaurants WHERE user_id = :uid LIMIT 1', ['uid' => (int)$_SESSION['user_id']]);

if (!$restaurant) {
    $restaurant = [
        'id'=>1,'name'=>'Starbucks India','slug'=>'starbucks-india',
        'address'=>'Phoenix Marketcity, Kurla, Mumbai','place_type'=>'cafe',
        'theme_color'=>'wine','country'=>'India','currency_code'=>'INR',
        'currency_symbol'=>dm_currency_symbol('INR'),'language'=>'en','promo_active'=>1,
        'promo_text'=>'Buy any Grande beverage, get a Tall free - 4-6 PM',
    ];
}

$categories = $db->fetchAll('SELECT * FROM categories WHERE restaurant_id = :rid ORDER BY sort_order ASC, id ASC', ['rid' => $restaurant['id']]);
$allItems = $db->fetchAll('SELECT * FROM menu_items WHERE restaurant_id = :rid AND is_available = 1 ORDER BY category_id ASC, sort_order ASC, id ASC', ['rid' => $restaurant['id']]);

$itemsByCategory = [];
foreach ($allItems as $item) { $itemsByCategory[$item['category_id']][] = $item; }
$totalItems = count($allItems);
$ordersCount = (int)($db->fetchOne('SELECT COUNT(*) AS cnt FROM orders WHERE restaurant_id = :rid', ['rid' => $restaurant['id']])['cnt'] ?? 0);

$themeMap = ['forest'=>'#046A38','terracotta'=>'#C85A32','charcoal'=>'#2B2B2B','wine'=>'#722F37','ocean'=>'#1D5D9B','amber'=>'#C68B59'];
$themeHex = $themeMap[$restaurant['theme_color']] ?? '#722F37';

$placeLabels = ['cafe'=>'CAFE','restaurant'=>'RESTAURANT','hotel'=>'HOTEL','bar'=>'BAR','ice_cream'=>'ICE CREAM','juice_corner'=>'JUICE CORNER'];
$placeLabel = $placeLabels[$restaurant['place_type']] ?? 'RESTAURANT';
$sym = dm_restaurant_currency_symbol($restaurant);
$symPrefix = dm_currency_prefix($sym);
$activeNav = 'Live Preview';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>DearMenu – Dashboard</title>
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <?php require __DIR__ . '/assets/skeleton_boot.php'; ?>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        html, body { height: 100%; overflow: hidden; }
        .phone-screen::-webkit-scrollbar { width: 0; }
        .phone-screen { -ms-overflow-style: none; scrollbar-width: none; }
        .nav-item.active { background: #F3F4F6; color: #111827; font-weight: 600; }
        @keyframes badge-pop { 0%{transform:scale(1)} 50%{transform:scale(1.3)} 100%{transform:scale(1)} }
        .badge-pop { animation: badge-pop .3s ease; }
        .hide-scroll::-webkit-scrollbar{width:0} .hide-scroll{-ms-overflow-style:none;scrollbar-width:none}
        .sidebar-overlay{opacity:0;pointer-events:none;transition:opacity .3s}
        .sidebar-overlay.open{opacity:1;pointer-events:auto}
        .sidebar-mobile{transform:translateX(-100%);transition:transform .3s cubic-bezier(.4,0,.2,1)}
        .sidebar-mobile.open{transform:translateX(0)}

        /* Phone frame responsive */
        .phone-frame {
            --pw: min(280px, calc(100vw - 40px), calc(100dvh - 140px) * 0.5);
            --ph: min(560px, calc(100dvh - 100px));
            width: var(--pw);
            height: var(--ph);
            flex-shrink: 0;
        }
        /* Fallback for browsers without dvh */
        @supports not (height: 100dvh) {
            .phone-frame {
                --pw: min(280px, calc(100vw - 40px), calc(100vh - 140px) * 0.5);
                --ph: min(560px, calc(100vh - 100px));
            }
        }
        @media (max-width: 480px) {
            .phone-frame {
                --pw: min(260px, calc(100vw - 28px));
                --ph: calc(100dvh - 24px);
            }
            @supports not (height: 100dvh) {
                .phone-frame {
                    --ph: calc(100vh - 24px);
                }
            }
            .preview-area {
                padding: 12px 14px !important;
                margin: 0 !important;
                align-items: center !important;
            }
        }
        @media (max-width: 360px) {
            .phone-frame {
                --pw: calc(100vw - 24px);
                --ph: calc(100dvh - 24px);
            }
            @supports not (height: 100dvh) {
                .phone-frame {
                    --ph: calc(100vh - 24px);
                }
            }
            .preview-area {
                padding: 10px 12px !important;
            }
        }

        /* ═══ PHONE MENU ═══ */
        .ph-hero-grad { background: linear-gradient(165deg, <?= $themeHex ?> 0%, <?= $themeHex ?>bb 50%, <?= $themeHex ?>77 100%); }

        .ph-cat-pill { transition: all .2s; }
        .ph-cat-pill.active { background:<?= $themeHex ?>; color:#fff; box-shadow:0 2px 10px <?= $themeHex ?>40; }

        .ph-card {
            display: flex; flex-direction: row;
            background: #fff; border-radius: 14px; overflow: hidden;
            border: 1px solid rgba(0,0,0,.04);
            box-shadow: 0 1px 3px rgba(0,0,0,.025), 0 4px 14px rgba(0,0,0,.02);
            transition: transform .18s ease;
            -webkit-tap-highlight-color: transparent;
        }
        .ph-card:active { transform: scale(.985); }

        .ph-card-img {
            width: 80px; flex-shrink: 0; overflow: hidden; position: relative;
        }
        .ph-card-img img { width:100%; height:100%; object-fit:cover; display:block; }
        .ph-card-img::after {
            content:''; position:absolute; inset:0;
            background: linear-gradient(90deg, transparent 60%, rgba(0,0,0,.03) 100%);
            pointer-events:none;
        }
        .ph-card-img .no-photo {
            width:100%; height:100%;
            display:flex; align-items:center; justify-content:center;
            background: linear-gradient(145deg, #f5f5f5, #e8e8e8);
        }

        .ph-card-body { flex:1; min-width:0; padding:8px 9px 7px 10px; display:flex; flex-direction:column; }

        .ph-card-title {
            font-family:'DM Serif Display',Georgia,serif;
            font-size:11px; font-weight:400; color:#1a1a1a; line-height:1.2;
        }
        .ph-card-line { width:20px; height:1.5px; border-radius:2px; background:linear-gradient(90deg, <?= $themeHex ?>80, transparent); margin:3px 0 0; }
        .ph-card-sub { font-size:8px; color:#999; line-height:1.3; margin-top:3px;
            display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden; }

        .ph-best { display:inline-flex; align-items:center; gap:1px; padding:1.5px 4px; border-radius:999px; background:linear-gradient(135deg,#F59E0B,#F97316); color:#fff; font-family:'Inter',system-ui,sans-serif; font-size:5.5px; font-weight:800; letter-spacing:.03em; line-height:1.1; white-space:nowrap; box-shadow:0 2px 6px rgba(245,158,11,.35); flex-shrink:0; }
        .ph-sizes { display:inline-flex; align-items:center; gap:2px; margin-top:3px; }
        .ph-sizes.hidden { display:none !important; }
        .ph-size { display:inline-flex; align-items:center; justify-content:center; min-width:16px; height:14px; padding:0 4.5px; border-radius:999px; border:1px solid #EAE4DD; background:rgba(255,255,255,.78); color:#9A9087; font-family:'Inter',system-ui,sans-serif; font-size:6.5px; font-weight:800; letter-spacing:.02em; line-height:1; }
        .ph-size.active { background:<?= $themeHex ?>; border-color:<?= $themeHex ?>; color:#fff; box-shadow:0 1px 4px <?= $themeHex ?>38; }
        button.ph-size { cursor:pointer; -webkit-tap-highlight-color:transparent; transition:all .15s ease; }
        button.ph-size:active { transform:scale(.92); }

        .ph-card-foot { margin-top:auto; padding-top:5px; display:flex; align-items:flex-end; justify-content:space-between; gap:4px; }

        .ph-price { display:inline-flex; align-items:baseline; gap:1px; }
        .ph-price .sym { font-family:'Inter',system-ui,sans-serif; font-size:8px; font-weight:700; color:<?= $themeHex ?>; opacity:.6; }
        .ph-price .val { font-family:'Inter',system-ui,sans-serif; font-size:12px; font-weight:900; letter-spacing:-0.3px; color:<?= $themeHex ?>; }

        .ph-btn-add {
            display:inline-flex; align-items:center; gap:2px;
            padding:4px 8px 4px 6px; border-radius:7px;
            font-family:'Inter',system-ui,sans-serif;
            font-size:7px; font-weight:700; color:#fff; border:none; cursor:pointer;
            box-shadow:0 2px 8px <?= $themeHex ?>30;
            transition: transform .15s ease;
        }
        .ph-btn-add:active { transform:scale(.92); }
        .ph-btn-add svg { width:8px; height:8px; flex-shrink:0; }

        .ph-stepper { display:inline-flex; align-items:center; border-radius:7px; overflow:hidden;
            border:1.5px solid <?= $themeHex ?>20; background:<?= $themeHex ?>06; }
        .ph-stepper button { width:22px; height:22px; display:flex; align-items:center; justify-content:center;
            font-size:11px; font-weight:700; cursor:pointer; border:none; background:transparent; color:<?= $themeHex ?>; }
        .ph-stepper button:active { background:<?= $themeHex ?>12; }
        .ph-stepper .ph-qnum { min-width:22px; text-align:center; font-family:'Inter',system-ui,sans-serif;
            font-size:9px; font-weight:800; color:<?= $themeHex ?>;
            border-left:1px solid <?= $themeHex ?>15; border-right:1px solid <?= $themeHex ?>15; line-height:22px; }

        .ph-cat-hd { display:flex; align-items:center; gap:6px; padding:14px 10px 4px; }
        .ph-cat-bar { width:3px; height:13px; border-radius:3px; flex-shrink:0; }
        .ph-cat-hd h3 { font-family:'DM Serif Display',Georgia,serif; font-size:12px; font-weight:400; }
        .ph-cat-n { font-size:7px; font-weight:700; padding:2px 6px; border-radius:14px; }
        .ph-cat-line { height:1px; margin:2px 10px 0; background:linear-gradient(90deg,transparent,rgba(0,0,0,.05),transparent); }

        .ph-cart-float {
            position:absolute; bottom:0; left:0; right:0; z-index:20;
            background:rgba(17,17,17,.97); backdrop-filter:blur(16px);
            border-radius:0 0 30px 30px; padding:12px 14px; display:none;
            box-shadow:0 -4px 30px rgba(0,0,0,.4); border-top:1px solid rgba(255,255,255,.06);
        }
        .ph-cart-float.show { display:flex; align-items:center; gap:10px; }
    </style>
</head>
<body class="bg-gray-50" style="--theme:<?= $themeHex ?>">

<div class="flex h-screen">

    <!-- ═══════ SIDEBAR DESKTOP ═══════ -->
    <aside class="hidden lg:flex w-60 bg-white border-r border-gray-200 flex-shrink-0 flex flex-col h-screen">
        <div class="px-6 py-5 border-b border-gray-100 flex-shrink-0">
            <a href="/live-preview" class="flex items-center gap-2">
                <svg class="w-7 h-7 text-gray-900" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 2v7c0 1.1.9 2 2 2h4a2 2 0 0 0 2-2V2"/><path stroke-linecap="round" stroke-linejoin="round" d="M7 2v20"/><path stroke-linecap="round" stroke-linejoin="round" d="M21 15V2a5 5 0 0 0-5 5v6c0 1.1.9 2 2 2h3zm0 0v7"/></svg>
                <span class="text-xl font-bold text-gray-900 tracking-tight">DearMenu</span>
            </a>
        </div>
        <nav class="flex-1 px-3 py-4 space-y-1 overflow-y-auto">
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
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="<?= $item['icon'] ?>"/></svg>
                    <?= $item['label'] ?>
                    <?php if ($item['label'] === 'Orders'): ?>
                        <span id="orders-nav-count" class="ml-auto inline-flex min-w-[22px] items-center justify-center rounded-full bg-red-500 px-1.5 py-0.5 text-[10px] font-bold leading-none text-white" title="Total orders"><?= $ordersCount ?></span>
                    <?php elseif ($isActive): ?><span class="ml-auto w-1.5 h-1.5 rounded-full bg-gray-900"></span><?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>
        <div class="px-4 py-4 border-t border-gray-100 flex-shrink-0">
            <div class="flex items-center gap-3">
                <div class="w-8 h-8 rounded-full bg-gray-100 text-gray-700 flex items-center justify-center text-xs font-bold flex-shrink-0 overflow-hidden border border-gray-200">
                    <?php if (!empty($restaurant['logo_url'])): ?>
                        <img src="<?= htmlspecialchars($restaurant['logo_url'], ENT_QUOTES, 'UTF-8') ?>" alt="" class="w-full h-full object-cover">
                    <?php else: ?>
                        <?= strtoupper(substr($restaurant['name'],0,1)) ?>
                    <?php endif; ?>
                </div>
                <div class="min-w-0">
                    <p class="text-sm font-medium text-gray-900 truncate"><?= htmlspecialchars($restaurant['name'], ENT_QUOTES, 'UTF-8') ?></p>
                    <p class="text-xs text-gray-400 truncate"><?= $placeLabel ?> · <?= $totalItems ?> items</p>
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

    <!-- ═══════ MAIN ═══════ -->
    <main class="flex-1 flex flex-col h-screen overflow-hidden">

        <!-- Top bar (fixed height) -->
        <header class="bg-white border-b border-gray-200 px-3 sm:px-8 py-2 sm:py-4 flex items-center justify-between flex-shrink-0 h-12 sm:h-16">
            <div class="flex items-center gap-3">
                <button onclick="toggleSidebar()" class="lg:hidden p-2 -ml-2 rounded-lg hover:bg-gray-100">
                    <svg class="w-5 h-5 text-gray-700" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
                <div>
                    <h1 class="text-base sm:text-lg font-bold text-gray-900 leading-tight"><?= htmlspecialchars($restaurant['name'], ENT_QUOTES, 'UTF-8') ?></h1>
                    <p class="text-[11px] sm:text-xs text-gray-500"><?= $placeLabel ?> · <?= $totalItems ?> items</p>
                </div>
            </div>
            <div class="flex items-center gap-2 sm:gap-3">
                <a href="/<?= htmlspecialchars($restaurant['slug'] ?? 'demo', ENT_QUOTES, 'UTF-8') ?>" target="_blank" class="inline-flex items-center gap-1.5 sm:gap-2 rounded-lg border border-gray-300 px-3 sm:px-4 py-1.5 sm:py-2 text-xs sm:text-sm font-medium text-gray-700 hover:bg-gray-50 transition">
                    <svg class="w-3.5 h-3.5 sm:w-4 sm:h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M10 6H6a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                    <span class="hidden sm:inline">Open live menu</span>
                    <span class="sm:hidden">Live</span>
                </a>
                <span class="relative flex h-2.5 w-2.5">
                    <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-green-400 opacity-75"></span>
                    <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-green-500"></span>
                </span>
            </div>
        </header>

        <!-- Phone preview (fills remaining space, centered) -->
        <div class="preview-area flex-1 flex items-center justify-center bg-gray-50 overflow-hidden max-sm:items-stretch max-sm:justify-center">

            <!-- iPhone Frame (responsive) -->
            <div class="phone-frame relative flex-shrink-0" style="filter: drop-shadow(0 8px 30px rgba(0,0,0,0.15));">
                <div class="absolute inset-0 bg-black rounded-[38px] p-[8px] shadow-2xl border-[2.5px] border-gray-800">
                    <!-- Screen -->
                    <div class="phone-screen bg-[#FAF7F5] h-full rounded-[30px] overflow-y-auto relative hidden">

                        <!-- Hero -->
                        <div class="relative px-3 pt-8 pb-4" style="background:linear-gradient(165deg, <?= $themeHex ?> 0%, <?= $themeHex ?>bb 50%, <?= $themeHex ?>77 100%)">
                            <button id="cart-btn" class="absolute top-8 right-2 w-7 h-7 rounded-xl bg-white/15 backdrop-blur-sm flex items-center justify-center transition active:scale-90 border border-white/20 shadow-lg">
                                <svg class="w-3.5 h-3.5 text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/></svg>
                                <span id="cart-count" class="absolute -top-1 -right-1 min-w-[13px] h-[13px] rounded-full bg-white text-[7px] font-bold flex items-center justify-center hidden px-0.5" style="color:<?= $themeHex ?>">0</span>
                            </button>
                            <div class="inline-flex items-center gap-1 bg-white/15 backdrop-blur-sm rounded-full px-2 py-0.5 mb-2 border border-white/10">
                                <span class="w-1 h-1 rounded-full bg-green-400"></span>
                                <span class="text-[6px] tracking-[0.12em] uppercase font-semibold text-white/90"><?= $placeLabel ?></span>
                            </div>
                            <div class="flex items-center gap-2">
                                <div class="w-9 h-9 rounded-[12px] flex items-center justify-center flex-shrink-0 overflow-hidden">
                                    <?php if (!empty($restaurant['logo_url'])): ?>
                                        <img src="<?= htmlspecialchars($restaurant['logo_url'], ENT_QUOTES, 'UTF-8') ?>" alt="" class="w-full h-full object-contain">
                                    <?php else: ?>
                                        <span class="text-base font-serif text-white font-bold"><?= strtoupper(mb_substr($restaurant['name'],0,1,'UTF-8')) ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="min-w-0">
                                    <h2 class="text-[15px] font-serif text-white leading-[1.1] tracking-tight truncate"><?= htmlspecialchars($restaurant['name'], ENT_QUOTES, 'UTF-8') ?></h2>
                                    <div class="flex items-center gap-1 mt-0.5">
                                        <svg class="w-2 h-2 text-white/50 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M5.05 4.05a7 7 0 119.9 9.9L10 18.9l-4.95-4.95a7 7 0 010-9.9zM10 11a2 2 0 100-4 2 2 0 000 4z" clip-rule="evenodd"/></svg>
                                        <p class="text-[7px] text-white/50 truncate"><?= htmlspecialchars($restaurant['address'], ENT_QUOTES, 'UTF-8') ?></p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Wave -->
                        <svg class="relative -mt-[1px] w-full" viewBox="0 0 300 12" preserveAspectRatio="none" style="height:8px"><path d="M0,12 C60,3 240,12 300,12 L300,12 L0,12 Z" fill="#FAF7F5"/></svg>

                        <!-- Promo -->
                        <?php if (!empty($restaurant['promo_active']) && !empty($restaurant['promo_text'])): ?>
                            <div class="mx-2.5 mt-1.5 p-2 rounded-xl flex items-center gap-1.5 border" style="background:<?= $themeHex ?>08; border-color:<?= $themeHex ?>15">
                                <span class="flex-none text-[5px] font-extrabold px-1.5 py-0.5 rounded text-white uppercase" style="background:<?= $themeHex ?>">OFFER</span>
                                <p class="text-[6.5px] font-medium text-gray-600 leading-snug truncate"><?= htmlspecialchars($restaurant['promo_text'], ENT_QUOTES, 'UTF-8') ?></p>
                            </div>
                        <?php endif; ?>

                        <!-- Category pills -->
                        <?php if (!empty($categories)): ?>
                            <div class="flex gap-1 px-2.5 mt-2 overflow-x-auto hide-scroll pb-0.5">
                                <span class="ph-cat-pill active flex-none px-2.5 py-0.5 rounded-full text-[6px] font-bold" style="background:<?= $themeHex ?>; color:#fff">All</span>
                                <?php foreach ($categories as $cat): ?>
                                    <?php if (empty($itemsByCategory[$cat['id']])) continue; ?>
                                    <span class="ph-cat-pill flex-none px-2.5 py-0.5 rounded-full text-[6px] font-bold border" style="border-color:<?= $themeHex ?>25; color:<?= $themeHex ?>"><?= htmlspecialchars($cat['name'], ENT_QUOTES, 'UTF-8') ?></span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <!-- Menu -->
                        <div class="pb-20">
                            <?php if (!empty($categories)): ?>
                                <?php foreach ($categories as $cat): ?>
                                    <?php $catItems = $itemsByCategory[$cat['id']] ?? []; if (empty($catItems)) continue; ?>
                                    <div class="ph-cat-hd">
                                        <div class="ph-cat-bar" style="background:<?= $themeHex ?>"></div>
                                        <h3 style="color:<?= $themeHex ?>"><?= htmlspecialchars($cat['name'], ENT_QUOTES, 'UTF-8') ?></h3>
                                        <span class="ph-cat-n" style="background:<?= $themeHex ?>10; color:<?= $themeHex ?>"><?= count($catItems) ?></span>
                                    </div>
                                    <div class="ph-cat-line"></div>
                                    <div class="px-2.5 mt-1.5 space-y-1.5">
                                    <?php foreach ($catItems as $item): ?>
                                        <?php
                                        $hasImg = !empty($item['image_url']);
                                        $isBest = (int)($item['is_bestseller'] ?? 0) === 1;
                                        $szObj = [];
                                        if (!empty($item['sizes_json'])) {
                                            $decodedSizes = json_decode((string)$item['sizes_json'], true);
                                            if (is_array($decodedSizes)) {
                                                foreach (['S', 'M', 'L'] as $szK) {
                                                    $szEntry = $decodedSizes[$szK] ?? null;
                                                    if (is_array($szEntry) && !empty($szEntry['available']) && (float)($szEntry['price'] ?? 0) > 0) {
                                                        $szObj[$szK] = ['price' => (float)$szEntry['price'], 'available' => 1];
                                                    }
                                                }
                                            }
                                        }
                                        $szKeys = array_keys($szObj);
                                        $selectedSize = $szKeys[0] ?? '';
                                        $displayPrice = $selectedSize !== '' ? (float)$szObj[$selectedSize]['price'] : (float)$item['price'];
                                        ?>
                                        <div class="ph-card"
                                             data-id="<?= (int)$item['id'] ?>"
                                             data-name="<?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?>"
                                             data-price="<?= (float)$item['price'] ?>"
                                             data-item-sizes="<?= htmlspecialchars(json_encode((object)$szObj), ENT_QUOTES, 'UTF-8') ?>"
                                             data-selected-size="<?= htmlspecialchars($selectedSize, ENT_QUOTES, 'UTF-8') ?>">
                                            <div class="ph-card-img">
                                                <?php if ($hasImg): ?>
                                                    <img src="<?= htmlspecialchars($item['image_url'], ENT_QUOTES, 'UTF-8') ?>" alt="" loading="lazy">
                                                <?php else: ?>
                                                    <div class="no-photo">
                                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#d4d4d4" stroke-width="1.5"><path d="M18 8h1a4 4 0 010 8h-1M2 8h16v9a4 4 0 01-4 4H6a4 4 0 01-4-4V8z"/><line x1="6" y1="1" x2="6" y2="4"/><line x1="10" y1="1" x2="10" y2="4"/><line x1="14" y1="1" x2="14" y2="4"/></svg>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                            <div class="ph-card-body">
                                                <div>
                                                    <div class="flex items-start justify-between gap-1">
                                                        <p class="ph-card-title"><?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?></p>
                                                        <?php if ($isBest): ?><span class="ph-best">★ BESTSELLER</span><?php endif; ?>
                                                    </div>
                                                    <div class="ph-card-line"></div>
                                                    <?php $itemSub = trim((string)($item['description'] ?? '')) !== '' ? (string)$item['description'] : (string)($item['portion_info'] ?? ''); ?>
                                                    <?php if ($itemSub !== ''): ?>
                                                        <p class="ph-card-sub"><?= htmlspecialchars($itemSub, ENT_QUOTES, 'UTF-8') ?></p>
                                                    <?php endif; ?>
                                                    <?php if ($szKeys): ?>
                                                        <div class="ph-sizes" role="group" aria-label="Size">
                                                            <?php foreach ($szKeys as $sIdx => $szK): ?>
                                                                <button type="button" class="ph-size ph-size-btn<?= $sIdx === 0 ? ' active' : '' ?>"
                                                                        data-ph-size="<?= htmlspecialchars((string)$szK, ENT_QUOTES, 'UTF-8') ?>"
                                                                        data-price="<?= (float)$szObj[$szK]['price'] ?>">
                                                                    <?= htmlspecialchars((string)$szK, ENT_QUOTES, 'UTF-8') ?>
                                                                </button>
                                                            <?php endforeach; ?>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="ph-card-foot">
                                                    <div class="ph-price">
                                                        <span class="sym"><?= htmlspecialchars($sym, ENT_QUOTES, 'UTF-8') ?></span>
                                                        <span class="val"><?= number_format($displayPrice, 0) ?></span>
                                                    </div>
                                                    <div class="ph-action-wrap">
                                                        <button type="button" class="ph-btn-add" style="background:<?= $themeHex ?>">
                                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 01-8 0"/></svg>
                                                            Add
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="flex flex-col items-center justify-center py-12 text-center px-4">
                                    <div class="w-8 h-8 rounded-full bg-gray-100 flex items-center justify-center mb-2"><svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/></svg></div>
                                    <p class="text-[8px] font-medium text-gray-400">No items yet</p>
                                </div>
                            <?php endif; ?>
                        </div>

                    </div><!-- /screen -->

                    <!-- Live public menu (same interface as /{slug}) -->
                    <div class="relative h-full w-full rounded-[30px] overflow-hidden bg-[#fdfbf8]" id="previewWrap" data-preview-wrap>
                        <iframe src="/public_menu.php?slug=<?= rawurlencode((string)($restaurant['slug'] ?? '')) ?>&embed=1"
                                title="Live menu preview" loading="eager"
                                class="block w-full h-full border-0"></iframe>
                    </div>

                    <!-- Cart float (inside phone) -->
                    <div id="ph-cart-float" class="ph-cart-float">
                        <div class="w-9 h-9 rounded-xl flex items-center justify-center flex-shrink-0" style="background:<?= $themeHex ?>">
                            <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/></svg>
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="text-white text-[10px] font-bold leading-tight"><span id="ph-cart-n">0</span> item<span id="ph-cart-pl" class="hidden">s</span> in cart</p>
                            <p class="text-gray-400 text-[8px] mt-0.5">Total: <span id="ph-cart-total" class="font-extrabold text-white"><?= htmlspecialchars(dm_money(0, $restaurant), ENT_QUOTES, 'UTF-8') ?></span></p>
                        </div>
                        <div class="flex-shrink-0 px-3 py-1.5 rounded-lg text-white text-[8px] font-bold uppercase tracking-wider" style="background:<?= $themeHex ?>">
                            View Cart
                        </div>
                    </div>
            </div><!-- /iPhone frame wrapper -->

        </div><!-- /iPhone outer frame -->

        </div><!-- /preview area -->

    </main>

</div><!-- /flex layout -->

<script>
(() => {
    'use strict';
    const cart = {};
    const sym  = <?= json_encode($symPrefix) ?>;
    const theme = <?= json_encode($themeHex) ?>;
    const phoneEl = document.querySelector('.phone-screen');
    const phFloat = document.getElementById('ph-cart-float');
    const cartBtn = document.getElementById('cart-btn');
    const cartCount = document.getElementById('cart-count');
    const phCartN = document.getElementById('ph-cart-n');
    const phCartPl = document.getElementById('ph-cart-pl');
    const phCartTotal = document.getElementById('ph-cart-total');

    function phGetSizes(card) {
        try {
            const parsed = JSON.parse(card.dataset.itemSizes || '{}');
            return parsed && typeof parsed === 'object' ? parsed : {};
        } catch (err) {
            return {};
        }
    }
    function phSelectedSize(card) {
        return card.dataset.selectedSize || '';
    }
    function phSelectedPrice(card) {
        const size = phSelectedSize(card);
        if (size) {
            const entry = phGetSizes(card)[size];
            if (entry && Number(entry.price) > 0) return Number(entry.price);
        }
        const base = parseFloat(card.dataset.price);
        return isFinite(base) ? base : 0;
    }
    function phKey(id, size) {
        return size ? `${id}:${size}` : String(id);
    }
    function phAddButtonHtml() {
        return `<button type="button" class="ph-btn-add" style="background:${theme}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 01-8 0"/></svg> Add</button>`;
    }
    function phStepperHtml(qty) {
        return `<div class="ph-stepper"><button data-action="dec">&minus;</button><span class="ph-qnum">${qty}</span><button data-action="inc">+</button></div>`;
    }
    function phUpdateAction(card) {
        if (!card) return;
        const wrap = card.querySelector('.ph-action-wrap');
        if (!wrap) return;
        const key = phKey(card.dataset.id, phSelectedSize(card));
        const line = cart[key];
        wrap.innerHTML = line ? phStepperHtml(line.qty) : phAddButtonHtml();
    }

    // ── Size selection ────────────────────────────
    phoneEl.addEventListener('click', e => {
        const sizeBtn = e.target.closest('.ph-size-btn');
        if (!sizeBtn) return;
        const card = sizeBtn.closest('.ph-card');
        if (!card) return;
        const size = sizeBtn.dataset.phSize || '';
        const sizes = phGetSizes(card);
        if (!sizes[size]) return;
        card.dataset.selectedSize = size;
        card.querySelectorAll('.ph-size-btn').forEach(b => {
            b.classList.toggle('active', b.dataset.phSize === size);
        });
        const valEl = card.querySelector('.ph-price .val');
        if (valEl) valEl.textContent = phSelectedPrice(card).toFixed(0);
        phUpdateAction(card);
    });

    phoneEl.addEventListener('click', e => {
        const btn = e.target.closest('.ph-btn-add');
        if (!btn) return;
        const card = btn.closest('.ph-card');
        if (!card) return;
        const id = card.dataset.id, name = card.dataset.name;
        const size = phSelectedSize(card);
        const price = phSelectedPrice(card);
        const key = phKey(id, size);
        cart[key] ? cart[key].qty++ : (cart[key] = { name, price, size: size || null, qty: 1 });
        phUpdateAction(card);
        renderCart();
    });

    phoneEl.addEventListener('click', e => {
        const btn = e.target.closest('[data-action]');
        if (!btn) return;
        const action = btn.dataset.action;
        if (action !== 'inc' && action !== 'dec') return;
        const card = btn.closest('.ph-card');
        if (!card) return;
        const key = phKey(card.dataset.id, phSelectedSize(card));
        if (!cart[key]) return;
        if (action === 'inc') {
            cart[key].qty++;
        } else {
            cart[key].qty--;
            if (cart[key].qty <= 0) delete cart[key];
        }
        phUpdateAction(card);
        renderCart();
    });

    function renderCart() {
        const entries = Object.values(cart);
        const totalQty = entries.reduce((s,i) => s+i.qty, 0);
        const totalPrice = entries.reduce((s,i) => s+i.price*i.qty, 0);
        if (totalQty > 0) {
            cartCount.textContent = totalQty;
            cartCount.classList.remove('hidden');
            cartCount.classList.add('badge-pop');
            setTimeout(() => cartCount.classList.remove('badge-pop'), 300);
            phFloat.classList.add('show');
        } else {
            cartCount.classList.add('hidden');
            phFloat.classList.remove('show');
        }
        phCartN.textContent = totalQty;
        phCartPl.classList.toggle('hidden', totalQty === 1);
        phCartTotal.textContent = sym + totalPrice.toFixed(0);
    }

    cartBtn.addEventListener('click', () => { window.scrollTo({ top: 0, behavior: 'smooth' }); });
})();
</script>

<script>
(() => {
    function fitPreview() {
        document.querySelectorAll('[data-preview-wrap]').forEach(wrap => {
            const frame = wrap.querySelector('iframe');
            if (!frame) return;
            const w = wrap.clientWidth, h = wrap.clientHeight;
            if (!w || !h) return;
            const vw = 390, scale = w / vw;
            frame.style.width = vw + 'px';
            frame.style.height = Math.round(h / scale) + 'px';
            frame.style.transformOrigin = 'top left';
            frame.style.transform = 'scale(' + scale + ')';
        });
    }
    window.addEventListener('resize', fitPreview);
    window.addEventListener('load', fitPreview);
    document.addEventListener('DOMContentLoaded', fitPreview);
    fitPreview();
    setTimeout(fitPreview, 200);
})();
</script>
<script>
function toggleSidebar() {
    document.getElementById('sidebar-overlay').classList.toggle('open');
    document.getElementById('sidebar-mobile').classList.toggle('open');
}
</script>

</body>
</html>
