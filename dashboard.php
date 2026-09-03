<?php declare(strict_types=1);

/**
 * DearMenu – Dashboard / Live Preview
 * PHP 8.2 + PDO + Tailwind CSS 3.x + Vanilla JS
 */

session_start();

require_once __DIR__ . '/config/database.php';

// ── Auth gate ──────────────────────────────────────────
if (empty($_SESSION['user_email'])) {
    header('Location: login.php');
    exit;
}

$db = Database::getInstance();

// ── Fetch restaurant (hardcoded user_id=1 for demo) ────
$restaurant = $db->fetchOne(
    'SELECT * FROM restaurants WHERE user_id = :uid LIMIT 1',
    ['uid' => 1]
);

if (!$restaurant) {
    // Fallback demo data when DB is empty
    $restaurant = [
        'id'              => 1,
        'name'            => 'Starbucks India',
        'slug'            => 'starbucks-india',
        'address'         => 'Phoenix Marketcity, Kurla, Mumbai',
        'place_type'      => 'cafe',
        'theme_color'     => 'wine',
        'currency_symbol' => '₹',
        'promo_active'    => 1,
        'promo_text'      => 'Buy any Grande beverage, get a Tall free · 4-6 PM',
    ];
}

// ── Fetch categories ──────────────────────────────────
$categories = $db->fetchAll(
    'SELECT * FROM categories WHERE restaurant_id = :rid ORDER BY sort_order ASC',
    ['rid' => $restaurant['id']]
);

// ── Fetch menu items grouped by category ──────────────
$allItems = $db->fetchAll(
    'SELECT * FROM menu_items WHERE restaurant_id = :rid AND is_available = 1 ORDER BY category_id ASC, id ASC',
    ['rid' => $restaurant['id']]
);

// Group items by category_id
$itemsByCategory = [];
foreach ($allItems as $item) {
    $itemsByCategory[$item['category_id']][] = $item;
}

$totalItems = count($allItems);

// ── Theme color mapping ────────────────────────────────
$themeMap = [
    'forest'     => '#046A38',
    'terracotta' => '#C85A32',
    'charcoal'   => '#2B2B2B',
    'wine'       => '#722F37',
    'ocean'      => '#1D5D9B',
    'amber'      => '#C68B59',
];
$themeHex = $themeMap[$restaurant['theme_color']] ?? '#722F37';

// Light variant (rough lighten ~85%)
$themeLight = $themeHex . '1A'; // 10% opacity fallback via hex alpha

// ── Place type label ───────────────────────────────────
$placeLabels = [
    'cafe'         => 'CAFE',
    'restaurant'   => 'RESTAURANT',
    'hotel'        => 'HOTEL',
    'bar'          => 'BAR',
    'ice_cream'    => 'ICE CREAM',
    'juice_corner' => 'JUICE CORNER',
];
$placeLabel = $placeLabels[$restaurant['place_type']] ?? 'RESTAURANT';

// ── Currency symbol ────────────────────────────────────
$sym = $restaurant['currency_symbol'] ?? '₹';

// ── Active nav item ───────────────────────────────────
$activeNav = 'Live Preview';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DearMenu – Dashboard</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        /* Hide scrollbar on the phone frame */
        .phone-screen::-webkit-scrollbar { width: 0; }
        .phone-screen { -ms-overflow-style: none; scrollbar-width: none; }

        /* Veg icon */
        .veg-icon {
            width: 14px; height: 14px;
            border: 1.5px solid #22C55E;
            border-radius: 2px;
            display: flex; align-items: center; justify-content: center;
        }
        .veg-icon span {
            width: 6px; height: 6px;
            background: #22C55E; border-radius: 50%;
        }

        /* Non-veg icon */
        .nonveg-icon {
            width: 14px; height: 14px;
            border: 1.5px solid #EF4444;
            border-radius: 2px;
            display: flex; align-items: center; justify-content: center;
        }
        .nonveg-icon span {
            width: 0; height: 0;
            border-left: 4px solid transparent;
            border-right: 4px solid transparent;
            border-bottom: 7px solid #EF4444;
        }

        /* Add button hover */
        .add-btn:hover { background-color: var(--theme); color: #fff; border-color: var(--theme); }

        /* Sidebar active */
        .nav-item.active { background: #F3F4F6; color: #111827; font-weight: 600; }

        /* Pulse for cart badge */
        @keyframes badge-pop {
            0%   { transform: scale(1); }
            50%  { transform: scale(1.3); }
            100% { transform: scale(1); }
        }
        .badge-pop { animation: badge-pop .3s ease; }
    </style>
</head>
<body class="bg-gray-50 flex min-h-screen" style="--theme:<?= $themeHex ?>">

    <!-- ══════════════════════════════════════════════════ -->
    <!-- SIDEBAR                                           -->
    <!-- ══════════════════════════════════════════════════ -->
    <aside class="w-64 bg-white border-r border-gray-200 min-h-screen flex-shrink-0 flex flex-col">

        <!-- Logo -->
        <div class="px-6 py-5 border-b border-gray-100">
            <a href="#" class="flex items-center gap-2">
                <svg class="w-7 h-7 text-gray-900" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 2v7c0 1.1.9 2 2 2h4a2 2 0 0 0 2-2V2"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M7 2v20"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 15V2a5 5 0 0 0-5 5v6c0 1.1.9 2 2 2h3zm0 0v7"/>
                </svg>
                <span class="text-xl font-bold text-gray-900 tracking-tight">DearMenu</span>
            </a>
        </div>

        <!-- Nav items -->
        <nav class="flex-1 px-3 py-4 space-y-1">
            <?php
            $navItems = [
                ['icon' => 'M4 6h16M4 12h16M4 18h7',            'label' => 'Menu Builder'],
                ['icon' => 'M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2M9 5a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2M9 5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2', 'label' => 'POS'],
                ['icon' => 'M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0z M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z', 'label' => 'Live Preview'],
                ['icon' => 'M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2M9 5a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2M9 5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01', 'label' => 'Orders'],
                ['icon' => 'M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 0 0 1-1V5a1 1 0 0 0-1-1H5a1 1 0 0 0-1 1v2a1 1 0 0 0 1 1zm12 0h2a1 1 0 0 0 1-1V5a1 1 0 0 0-1-1h-2a1 1 0 0 0-1 1v2a1 1 0 0 0 1 1zM5 20h2a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1H5a1 1 0 0 0-1 1v2a1 1 0 0 0 1 1z', 'label' => 'QR Code'],
                ['icon' => 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 0 0 2.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 0 0 1.066 2.573c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 0 0-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 0 0-2.573 1.066c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 0 0-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 0 0-1.066-2.573c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 0 0 1.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0z', 'label' => 'Settings'],
            ];
            foreach ($navItems as $item):
                $isActive = $item['label'] === $activeNav;
            ?>
                <a href="#"
                   class="nav-item flex items-center gap-3 px-4 py-3 text-sm font-medium text-gray-700
                          rounded-lg hover:bg-gray-50 transition
                          <?= $isActive ? 'active' : '' ?>">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="1.5"
                         viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="<?= $item['icon'] ?>"/>
                    </svg>
                    <?= $item['label'] ?>
                    <?php if ($isActive): ?>
                        <span class="ml-auto w-1.5 h-1.5 rounded-full bg-gray-900"></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <!-- Sidebar footer -->
        <div class="px-4 py-4 border-t border-gray-100">
            <div class="flex items-center gap-3">
                <div class="w-8 h-8 rounded-full bg-gray-900 text-white flex items-center justify-center text-xs font-bold">
                    <?= strtoupper(substr($restaurant['name'], 0, 1)) ?>
                </div>
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-medium text-gray-900 truncate">
                        <?= htmlspecialchars($restaurant['name'], ENT_QUOTES, 'UTF-8') ?>
                    </p>
                    <p class="text-xs text-gray-400 truncate">
                        <?= $placeLabel ?> · <?= $totalItems ?> items
                    </p>
                </div>
            </div>
        </div>
    </aside>

    <!-- ══════════════════════════════════════════════════ -->
    <!-- MAIN CONTENT                                      -->
    <!-- ══════════════════════════════════════════════════ -->
    <main class="flex-1 flex flex-col">

        <!-- Top bar -->
        <header class="bg-white border-b border-gray-200 px-8 py-4 flex items-center justify-between">
            <div>
                <h1 class="text-lg font-bold text-gray-900">
                    <?= htmlspecialchars($restaurant['name'], ENT_QUOTES, 'UTF-8') ?>
                </h1>
                <p class="text-sm text-gray-500">
                    <?= $placeLabel ?> · <?= $totalItems ?> items
                </p>
            </div>
            <div class="flex items-center gap-3">
                <a href="public_menu.php?slug=<?= htmlspecialchars($restaurant['slug'] ?? 'demo', ENT_QUOTES, 'UTF-8') ?>"
                   target="_blank"
                   class="inline-flex items-center gap-2 rounded-lg border border-gray-300 px-4 py-2 text-sm
                          font-medium text-gray-700 hover:bg-gray-50 transition">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round"
                              d="M10 6H6a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-4M14 4h6m0 0v6m0-6L10 14"/>
                    </svg>
                    Open live menu
                </a>
                <span id="live-dot" class="relative flex h-2.5 w-2.5">
                    <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-green-400 opacity-75"></span>
                    <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-green-500"></span>
                </span>
            </div>
        </header>

        <!-- Phone preview area -->
        <div class="flex-1 flex items-center justify-center p-8">

            <!-- ── iPhone Frame ──────────────────────── -->
            <div class="relative w-[380px] h-[680px] bg-black rounded-[40px] p-3 shadow-2xl border-4 border-gray-800">

                <!-- Notch -->
                <div class="absolute top-0 left-1/2 -translate-x-1/2 w-32 h-7 bg-black rounded-b-2xl z-10"></div>

                <!-- Screen -->
                <div id="phone-screen"
                     class="phone-screen bg-[#FAF7F5] h-full rounded-[32px] overflow-y-auto relative">

                    <!-- ── Theme Header ─────────────────── -->
                    <div class="relative p-6 pb-8" style="background-color:<?= $themeHex ?>">

                        <!-- Cart button (top-right) -->
                        <button id="cart-btn"
                                class="absolute top-12 right-5 w-9 h-9 rounded-full bg-white/20 backdrop-blur-sm
                                       flex items-center justify-center transition hover:bg-white/30">
                            <svg class="w-4.5 h-4.5 text-white" fill="none" stroke="currentColor" stroke-width="2"
                                 viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                      d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 1 0 0 4 2 2 0 0 0 0-4zm-8 2a2 2 0 1 0 0 4 2 2 0 0 0 0-4z"/>
                            </svg>
                            <span id="cart-count"
                                  class="absolute -top-1 -right-1 w-4 h-4 rounded-full bg-white text-[10px]
                                         font-bold flex items-center justify-center hidden"
                                  style="color:<?= $themeHex ?>">
                                0
                            </span>
                        </button>

                        <!-- Place type -->
                        <p class="text-xs tracking-wider opacity-80 text-white uppercase font-medium">
                            <?= $placeLabel ?>
                        </p>

                        <!-- Restaurant name -->
                        <h2 class="text-2xl font-serif text-white mt-1 leading-tight">
                            <?= htmlspecialchars($restaurant['name'], ENT_QUOTES, 'UTF-8') ?>
                        </h2>

                        <!-- Address -->
                        <div class="flex items-start gap-1.5 mt-2">
                            <svg class="w-3.5 h-3.5 text-white/70 mt-0.5 flex-shrink-0" fill="currentColor"
                                 viewBox="0 0 20 20">
                                <path fill-rule="evenodd"
                                      d="M5.05 4.05a7 7 0 1 1 9.9 9.9L10 18.9l-4.95-4.95a7 7 0 0 1 0-9.9zM10 11a2 2 0 1 0 0-4 2 2 0 0 0 0 4z"
                                      clip-rule="evenodd"/>
                            </svg>
                            <p class="text-xs text-white/80 leading-snug">
                                <?= htmlspecialchars($restaurant['address'], ENT_QUOTES, 'UTF-8') ?>
                            </p>
                        </div>
                    </div>

                    <!-- ── Promo Banner ─────────────────── -->
                    <?php if (!empty($restaurant['promo_active']) && !empty($restaurant['promo_text'])): ?>
                        <div class="mx-4 mt-4 p-3 rounded-xl flex items-center gap-3"
                             style="background-color:<?= $themeHex ?>15">
                            <span class="flex-none text-[10px] font-bold px-2 py-1 rounded text-white uppercase"
                                  style="background-color:<?= $themeHex ?>">
                                OFFER
                            </span>
                            <p class="text-xs font-semibold text-gray-800 leading-snug">
                                <?= htmlspecialchars($restaurant['promo_text'], ENT_QUOTES, 'UTF-8') ?>
                            </p>
                        </div>
                    <?php endif; ?>

                    <!-- ── Menu Sections ────────────────── -->
                    <div class="pb-24">
                        <?php if (!empty($categories)): ?>
                            <?php foreach ($categories as $cat): ?>
                                <?php $catItems = $itemsByCategory[$cat['id']] ?? []; ?>
                                <?php if (empty($catItems)) continue; ?>

                                <!-- Section heading -->
                                <h3 class="text-xs font-bold tracking-wider uppercase mb-3 px-4 mt-5"
                                    style="color:<?= $themeHex ?>">
                                    <?= htmlspecialchars($cat['name'], ENT_QUOTES, 'UTF-8') ?>
                                </h3>

                                <!-- Items -->
                                <?php foreach ($catItems as $item): ?>
                                    <div class="mx-4 mb-3 p-3 rounded-xl border border-gray-100 bg-white
                                                flex justify-between items-center gap-3 transition
                                                hover:shadow-sm">
                                        <!-- Left: veg icon + name + details -->
                                        <div class="flex items-start gap-2.5 min-w-0">
                                            <?php if ($item['is_veg']): ?>
                                                <div class="veg-icon mt-0.5 flex-shrink-0"><span></span></div>
                                            <?php else: ?>
                                                <div class="nonveg-icon mt-0.5 flex-shrink-0"><span></span></div>
                                            <?php endif; ?>

                                            <div class="min-w-0">
                                                <p class="font-bold text-sm text-gray-900 leading-snug truncate">
                                                    <?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?>
                                                </p>
                                                <?php if (!empty($item['portion_info'])): ?>
                                                    <p class="text-xs text-gray-500 mt-0.5">
                                                        <?= htmlspecialchars($item['portion_info'], ENT_QUOTES, 'UTF-8') ?>
                                                    </p>
                                                <?php endif; ?>
                                                <p class="font-bold text-sm mt-1"
                                                   style="color:<?= $themeHex ?>">
                                                    <?= $sym ?><?= number_format((float)$item['price'], 0, '.', ',') ?>
                                                </p>
                                            </div>
                                        </div>

                                        <!-- Right: Add button -->
                                        <button type="button"
                                                class="add-btn flex-none px-4 py-1.5 rounded-lg text-xs font-bold
                                                       bg-white border transition"
                                                style="color:<?= $themeHex ?>; border-color:<?= $themeHex ?>"
                                                data-id="<?= (int)$item['id'] ?>"
                                                data-name="<?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?>"
                                                data-price="<?= (float)$item['price'] ?>"
                                                data-currency="<?= $sym ?>">
                                            Add
                                        </button>
                                    </div>
                                <?php endforeach; ?>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <!-- Empty state -->
                            <div class="flex flex-col items-center justify-center py-20 text-center px-6">
                                <div class="w-16 h-16 rounded-full bg-gray-100 flex items-center justify-center mb-4">
                                    <svg class="w-8 h-8 text-gray-400" fill="none" stroke="currentColor"
                                         stroke-width="1.5" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                              d="M12 6v6m0 0v6m0-6h6m-6 0H6"/>
                                    </svg>
                                </div>
                                <p class="text-sm font-medium text-gray-500">No menu items yet</p>
                                <p class="text-xs text-gray-400 mt-1">Add categories and items to see a live preview.</p>
                            </div>
                        <?php endif; ?>
                    </div>

                </div><!-- /phone-screen -->

            </div><!-- /iPhone frame -->

        </div><!-- /preview area -->

    </main>

    <!-- ══════════════════════════════════════════════════ -->
    <!-- CART DRAWER (mobile preview)                      -->
    <!-- ══════════════════════════════════════════════════ -->
    <div id="cart-drawer"
         class="hidden absolute bottom-3 left-3 right-3 z-20 rounded-b-[32px] shadow-2xl border border-gray-200"
         style="background: white; max-height: 55%;">
        <div class="p-4">
            <div class="flex items-center justify-between mb-3">
                <h4 class="text-sm font-bold text-gray-900">Your Order</h4>
                <button id="cart-close" class="text-gray-400 hover:text-gray-600 transition">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <div id="cart-items" class="space-y-2 max-h-48 overflow-y-auto"></div>
            <div class="border-t border-gray-100 mt-3 pt-3 flex items-center justify-between">
                <span class="text-sm font-medium text-gray-500">Total</span>
                <span id="cart-total" class="text-sm font-bold" style="color:<?= $themeHex ?>">₹0</span>
            </div>
            <button id="cart-checkout"
                    class="w-full mt-3 py-2.5 rounded-xl text-white text-sm font-bold transition opacity-50 cursor-not-allowed"
                    style="background-color:<?= $themeHex ?>" disabled>
                Place Order
            </button>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════════ -->
    <!-- JAVASCRIPT                                        -->
    <!-- ══════════════════════════════════════════════════ -->
    <script>
    (() => {
        'use strict';

        const cart    = {};          // { id: { name, price, qty } }
        const sym     = <?= json_encode($sym) ?>;
        const theme   = <?= json_encode($themeHex) ?>;
        const phoneEl = document.getElementById('phone-screen');

        // ── DOM refs ──────────────────────────────────
        const drawer    = document.getElementById('cart-drawer');
        const cartBtn   = document.getElementById('cart-btn');
        const cartClose = document.getElementById('cart-close');
        const cartCount = document.getElementById('cart-count');
        const cartItems = document.getElementById('cart-items');
        const cartTotal = document.getElementById('cart-total');
        const checkout  = document.getElementById('cart-checkout');

        // ── Add to cart ───────────────────────────────
        phoneEl.addEventListener('click', e => {
            const btn = e.target.closest('.add-btn');
            if (!btn) return;

            const id    = btn.dataset.id;
            const name  = btn.dataset.name;
            const price = parseFloat(btn.dataset.price);

            if (cart[id]) {
                cart[id].qty++;
            } else {
                cart[id] = { name, price, qty: 1 };
            }
            renderCart();

            // Micro-animation on button
            btn.textContent = 'Added';
            btn.classList.add('bg-green-500', 'text-white', 'border-green-500');
            setTimeout(() => {
                btn.textContent = 'Add';
                btn.classList.remove('bg-green-500', 'text-white', 'border-green-500');
            }, 600);
        });

        // ── Render cart ───────────────────────────────
        function renderCart() {
            const entries = Object.values(cart);
            const totalQty  = entries.reduce((s, i) => s + i.qty, 0);
            const totalPrice = entries.reduce((s, i) => s + i.price * i.qty, 0);

            // Badge
            if (totalQty > 0) {
                cartCount.textContent = totalQty;
                cartCount.classList.remove('hidden');
                cartCount.classList.add('badge-pop');
                setTimeout(() => cartCount.classList.remove('badge-pop'), 300);
                drawer.classList.remove('hidden');
                checkout.disabled = false;
                checkout.classList.remove('opacity-50', 'cursor-not-allowed');
            } else {
                cartCount.classList.add('hidden');
                drawer.classList.add('hidden');
                checkout.disabled = true;
                checkout.classList.add('opacity-50', 'cursor-not-allowed');
            }

            // Items list
            cartItems.innerHTML = entries.map(i => `
                <div class="flex items-center justify-between text-sm">
                    <div class="flex items-center gap-2 min-w-0">
                        <span class="w-5 h-5 rounded bg-gray-100 flex items-center justify-center text-[10px]
                                     font-bold text-gray-600 flex-shrink-0">${i.qty}</span>
                        <span class="truncate text-gray-800">${i.name}</span>
                    </div>
                    <span class="flex-none font-medium" style="color:${theme}">
                        ${sym}${(i.price * i.qty).toFixed(0)}
                    </span>
                </div>
            `).join('');

            cartTotal.textContent = sym + totalPrice.toFixed(0);
        }

        // ── Drawer toggle ─────────────────────────────
        cartBtn.addEventListener('click', () => {
            if (Object.keys(cart).length > 0) {
                drawer.classList.toggle('hidden');
            }
        });
        cartClose.addEventListener('click', () => drawer.classList.add('hidden'));

        // ── Checkout (demo) ───────────────────────────
        checkout.addEventListener('click', () => {
            alert('Order placed! (demo)\n\nTotal: ' + sym + Object.values(cart).reduce((s, i) => s + i.price * i.qty, 0).toFixed(0));
        });

        // ── Sidebar nav active state (client-side) ────
        document.querySelectorAll('.nav-item').forEach(item => {
            item.addEventListener('click', e => {
                e.preventDefault();
                document.querySelectorAll('.nav-item').forEach(n => n.classList.remove('active'));
                item.classList.add('active');
            });
        });

    })();
    </script>

</body>
</html>
