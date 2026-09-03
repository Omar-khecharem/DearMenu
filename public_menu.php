<?php declare(strict_types=1);

/**
 * DearMenu – Public Mobile Menu (Customer-Facing)
 * PHP 8.2 + PDO + Tailwind CSS 3.x + Vanilla JS
 *
 * URL: /{slug} or /{slug}?table={N}
 * Optimized for sub-second load: single DB connection, minimal queries, no session.
 */

require_once __DIR__ . '/config/database.php';

// ── Parse slug from URL (rewritten by .htaccess) ───────
$slug  = trim(filter_input(INPUT_GET, 'slug', FILTER_SANITIZE_FULL_SPECIAL_CHARS) ?? '', '/');
$table = filter_input(INPUT_GET, 'table', FILTER_VALIDATE_INT);

if ($slug === '') {
    http_response_code(404);
    exit('Menu not found.');
}

$db = Database::getInstance();

// ── Fetch restaurant ───────────────────────────────────
$restaurant = $db->fetchOne(
    'SELECT id, name, slug, address, phone_number, order_channel,
            currency_symbol, theme_color, promo_active, promo_text, place_type
     FROM restaurants WHERE slug = :slug LIMIT 1',
    ['slug' => $slug]
);

if (!$restaurant) {
    http_response_code(404);
    exit('Restaurant not found.');
}

// ── Fetch categories ────────────────────────────────────
$categories = $db->fetchAll(
    'SELECT id, name FROM categories WHERE restaurant_id = :rid ORDER BY sort_order ASC',
    ['rid' => $restaurant['id']]
);

// ── Fetch menu items ────────────────────────────────────
$items = $db->fetchAll(
    'SELECT id, category_id, name, portion_info, price, is_veg, is_available
     FROM menu_items WHERE restaurant_id = :rid AND is_available = 1 ORDER BY category_id ASC, id ASC',
    ['rid' => $restaurant['id']]
);

// Group items by category
$grouped = [];
foreach ($items as $item) {
    $grouped[$item['category_id']][] = $item;
}

// ── Theme colors ────────────────────────────────────────
$themeMap = [
    'forest'     => '#046A38', 'terracotta' => '#C85A32', 'charcoal'   => '#2B2B2B',
    'wine'       => '#722F37', 'ocean'      => '#1D5D9B', 'amber'      => '#C68B59',
];
$theme = $themeMap[$restaurant['theme_color']] ?? '#722F37';
$sym   = $restaurant['currency_symbol'] ?? '₹';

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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="theme-color" content="<?= $theme ?>">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <title><?= htmlspecialchars($restaurant['name'], ENT_QUOTES, 'UTF-8') ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        /* ── Scrollbar hidden ─────────────────────── */
        .hide-scroll::-webkit-scrollbar { width: 0; }
        .hide-scroll { -ms-overflow-style: none; scrollbar-width: none; }

        /* ── Veg / Non-veg icons ──────────────────── */
        .veg { width:14px; height:14px; border:1.5px solid #22C55E; border-radius:2px; display:flex; align-items:center; justify-content:center; flex-shrink:0; }
        .veg i { width:6px; height:6px; background:#22C55E; border-radius:50%; }
        .nonveg { width:14px; height:14px; border:1.5px solid #EF4444; border-radius:2px; display:flex; align-items:center; justify-content:center; flex-shrink:0; }
        .nonveg i { width:0; height:0; border-left:4px solid transparent; border-right:4px solid transparent; border-bottom:7px solid #EF4444; }

        /* ── Add button ───────────────────────────── */
        .add-btn { border-color: var(--t); color: var(--t); }
        .add-btn:hover, .add-btn:active { background: var(--t); color: #fff; }

        /* ── Cart bar ─────────────────────────────── */
        .cart-bar { transform: translateY(100%); transition: transform .3s cubic-bezier(.4,0,.2,1); }
        .cart-bar.visible { transform: translateY(0); }

        /* ── Quantity stepper ─────────────────────── */
        .qty-btn { width:28px; height:28px; border-radius:8px; display:flex; align-items:center; justify-content:center; font-weight:700; font-size:14px; transition: all .15s; }
        .qty-btn:active { transform:scale(.9); }

        /* ── Promo shimmer ────────────────────────── */
        @keyframes shimmer {
            0%   { background-position: -200% 0; }
            100% { background-position: 200% 0; }
        }

        /* ── Skeleton ─────────────────────────────── */
        .skeleton { background: linear-gradient(90deg, #f0f0f0 25%, #e0e0e0 50%, #f0f0f0 75%); background-size: 200% 100%; animation: shimmer 1.5s infinite; border-radius: 8px; }
    </style>
    <script>
        tailwind.config = {
            theme: {
                extend: { colors: { t: '<?= $theme ?>' } }
            }
        }
    </script>
</head>
<body class="bg-[#FAF7F5] min-h-screen font-sans" style="--t:<?= $theme ?>">

    <!-- ══════════════════════════════════════════════════ -->
    <!-- THEME HEADER                                       -->
    <!-- ══════════════════════════════════════════════════ -->
    <header class="relative" style="background-color:<?= $theme ?>">

        <!-- Cart icon (top right) -->
        <button id="cart-toggle"
                class="absolute top-5 right-4 z-30 w-10 h-10 rounded-full bg-white/20 backdrop-blur-sm
                       flex items-center justify-center transition hover:bg-white/30">
            <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round"
                      d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 1 0 0 4 2 2 0 0 0 0-4zm-8 2a2 2 0 1 0 0 4 2 2 0 0 0 0-4z"/>
            </svg>
            <span id="cart-badge"
                  class="absolute -top-1 -right-1 min-w-[18px] h-[18px] rounded-full bg-white text-[10px]
                         font-bold flex items-center justify-center hidden px-1"
                  style="color:<?= $theme ?>">
            </span>
        </button>

        <div class="px-5 pt-14 pb-8">
            <p class="text-xs tracking-widest opacity-80 text-white uppercase font-semibold">
                <?= $placeLabel ?>
            </p>
            <h1 class="text-[26px] font-serif text-white mt-1 leading-tight">
                <?= htmlspecialchars($restaurant['name'], ENT_QUOTES, 'UTF-8') ?>
            </h1>
            <div class="flex items-start gap-1.5 mt-2">
                <svg class="w-3.5 h-3.5 text-white/70 mt-0.5 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M5.05 4.05a7 7 0 1 1 9.9 9.9L10 18.9l-4.95-4.95a7 7 0 0 1 0-9.9zM10 11a2 2 0 1 0 0-4 2 2 0 0 0 0 4z" clip-rule="evenodd"/>
                </svg>
                <p class="text-xs text-white/80 leading-snug">
                    <?= htmlspecialchars($restaurant['address'], ENT_QUOTES, 'UTF-8') ?>
                </p>
            </div>
        </div>
    </header>

    <!-- ══════════════════════════════════════════════════ -->
    <!-- PROMO BANNER                                       -->
    <!-- ══════════════════════════════════════════════════ -->
    <?php if (!empty($restaurant['promo_active']) && !empty($restaurant['promo_text'])): ?>
        <div class="mx-4 mt-4 p-3.5 rounded-xl flex items-center gap-3" style="background-color:<?= $theme ?>12">
            <span class="flex-none text-[10px] font-bold px-2 py-1 rounded text-white uppercase"
                  style="background-color:<?= $theme ?>">
                OFFER
            </span>
            <p class="text-xs font-semibold text-gray-800 leading-snug">
                <?= htmlspecialchars($restaurant['promo_text'], ENT_QUOTES, 'UTF-8') ?>
            </p>
        </div>
    <?php endif; ?>

    <!-- ══════════════════════════════════════════════════ -->
    <!-- TABLE BADGE (if present)                           -->
    <!-- ══════════════════════════════════════════════════ -->
    <?php if ($table): ?>
        <div class="mx-4 mt-3 inline-flex items-center gap-1.5 bg-white rounded-full px-3 py-1.5 shadow-sm border border-gray-100">
            <svg class="w-3.5 h-3.5 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4 5a1 1 0 0 1 1-1h14a1 1 0 0 1 1 1v2a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V5zM4 13a1 1 0 0 1 1-1h6a1 1 0 0 1 1 1v6a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1v-6z"/>
            </svg>
            <span class="text-xs font-semibold text-gray-600">Table <?= $table ?></span>
        </div>
    <?php endif; ?>

    <!-- ══════════════════════════════════════════════════ -->
    <!-- MENU SECTIONS                                      -->
    <!-- ══════════════════════════════════════════════════ -->
    <main id="menu" class="pb-28">
        <?php if (!empty($categories)): ?>
            <?php foreach ($categories as $cat): ?>
                <?php $catItems = $grouped[$cat['id']] ?? []; ?>
                <?php if (empty($catItems)) continue; ?>

                <h2 class="text-xs font-bold tracking-wider uppercase mt-5 mb-3 px-4"
                    style="color:<?= $theme ?>">
                    <?= htmlspecialchars($cat['name'], ENT_QUOTES, 'UTF-8') ?>
                </h2>

                <?php foreach ($catItems as $item): ?>
                    <div class="mx-4 mb-2.5 p-3.5 rounded-xl border border-gray-100 bg-white
                                flex justify-between items-start gap-3 transition hover:shadow-sm"
                         data-item-id="<?= (int)$item['id'] ?>"
                         data-item-name="<?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?>"
                         data-item-price="<?= (float)$item['price'] ?>"
                         data-item-veg="<?= $item['is_veg'] ? '1' : '0' ?>">

                        <div class="flex items-start gap-2.5 min-w-0 flex-1">
                            <?php if ($item['is_veg']): ?>
                                <div class="veg mt-0.5"><i></i></div>
                            <?php else: ?>
                                <div class="nonveg mt-0.5"><i></i></div>
                            <?php endif; ?>

                            <div class="min-w-0">
                                <p class="font-bold text-[13px] text-gray-900 leading-snug">
                                    <?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?>
                                </p>
                                <?php if (!empty($item['portion_info'])): ?>
                                    <p class="text-[11px] text-gray-500 mt-0.5">
                                        <?= htmlspecialchars($item['portion_info'], ENT_QUOTES, 'UTF-8') ?>
                                    </p>
                                <?php endif; ?>
                                <p class="font-bold text-[13px] mt-1" style="color:<?= $theme ?>">
                                    <?= $sym ?><?= number_format((float)$item['price'], 0, '.', ',') ?>
                                </p>
                            </div>
                        </div>

                        <!-- Add / Quantity controls -->
                        <div class="flex-none">
                            <button type="button"
                                    class="add-btn rounded-lg border px-4 py-1.5 text-xs font-bold bg-white transition whitespace-nowrap"
                                    data-action="add">
                                Add
                            </button>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="flex flex-col items-center justify-center py-24 text-center px-6">
                <svg class="w-14 h-14 text-gray-300 mb-3" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/>
                </svg>
                <p class="text-sm font-medium text-gray-400">Menu coming soon</p>
            </div>
        <?php endif; ?>
    </main>

    <!-- ══════════════════════════════════════════════════ -->
    <!-- FLOATING CART BAR                                  -->
    <!-- ══════════════════════════════════════════════════ -->
    <div id="cart-bar"
         class="cart-bar fixed bottom-0 left-0 right-0 z-40 px-4 pb-safe">
        <div class="bg-gray-900 rounded-2xl shadow-2xl p-4 flex items-center gap-4">
            <div class="flex-1 min-w-0">
                <p class="text-white text-sm font-bold">
                    <span id="cart-count">0</span> item(s)
                </p>
                <p class="text-gray-400 text-xs mt-0.5">
                    Total: <span id="cart-total" class="font-bold text-white">₹0</span>
                </p>
            </div>
            <button id="cart-order"
                    class="flex-none text-white text-sm font-bold rounded-xl px-6 py-3 transition active:scale-95"
                    style="background-color:<?= $theme ?>">
                Order
            </button>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════════ -->
    <!-- JAVASCRIPT                                         -->
    <!-- ══════════════════════════════════════════════════ -->
    <script>
    (() => {
        'use strict';

        // ── Config from PHP ───────────────────────────
        const SYM       = <?= json_encode($sym) ?>;
        const THEME     = <?= json_encode($theme) ?>;
        const REST_NAME = <?= json_encode($restaurant['name']) ?>;
        const PHONE     = <?= json_encode($phoneClean) ?>;
        const CHANNEL   = <?= json_encode($channel) ?>;
        const TABLE     = <?= json_encode($table) ?>;
        const WA_BASE   = <?= json_encode($whatsappLink) ?>;

        // ── Cart state (in-memory, no localStorage needed) ──
        const cart = {};   // { id: { name, price, qty, veg } }

        // ── DOM refs ──────────────────────────────────
        const menuEl   = document.getElementById('menu');
        const cartBar  = document.getElementById('cart-bar');
        const cartBadge = document.getElementById('cart-badge');
        const cartCount = document.getElementById('cart-count');
        const cartTotal = document.getElementById('cart-total');
        const cartOrder = document.getElementById('cart-order');
        const cartToggle = document.getElementById('cart-toggle');

        // ── Add item ──────────────────────────────────
        menuEl.addEventListener('click', e => {
            const btn = e.target.closest('[data-action]');
            if (!btn) return;

            const card = btn.closest('[data-item-id]');
            const id    = card.dataset.itemId;
            const name  = card.dataset.itemName;
            const price = parseFloat(card.dataset.itemPrice);
            const veg   = card.dataset.itemVeg === '1';

            if (cart[id]) {
                cart[id].qty++;
            } else {
                cart[id] = { name, price, qty: 1, veg };
            }

            // Transform button to quantity stepper
            btn.outerHTML = buildStepperHTML(id, cart[id].qty);
            renderCart();
        });

        // ── Quantity stepper (event delegation) ───────
        menuEl.addEventListener('click', e => {
            const btn = e.target.closest('[data-action]');
            if (!btn) return;

            const action = btn.dataset.action;
            const id     = btn.closest('[data-item-id]').dataset.itemId;

            if (action === 'inc') {
                cart[id].qty++;
            } else if (action === 'dec') {
                cart[id].qty--;
                if (cart[id].qty <= 0) {
                    delete cart[id];
                    // Restore to Add button
                    const card = document.querySelector(`[data-item-id="${id}"]`);
                    const wrap = card.querySelector('.qty-stepper')?.parentElement;
                    if (wrap) {
                        wrap.innerHTML = `<button type="button" class="add-btn rounded-lg border px-4 py-1.5 text-xs font-bold bg-white transition whitespace-nowrap" data-action="add">Add</button>`;
                    }
                    renderCart();
                    return;
                }
            }

            // Update stepper display
            const card = document.querySelector(`[data-item-id="${id}"]`);
            const numEl = card.querySelector('.qty-num');
            if (numEl) numEl.textContent = cart[id].qty;

            renderCart();
        });

        // ── Build stepper HTML ────────────────────────
        function buildStepperHTML(id, qty) {
            return `
                <div class="qty-stepper flex items-center gap-2">
                    <button type="button" data-action="dec"
                            class="qty-btn text-white" style="background:${THEME}">
                        &minus;
                    </button>
                    <span class="qty-num text-sm font-bold min-w-[20px] text-center">${qty}</span>
                    <button type="button" data-action="inc"
                            class="qty-btn text-white" style="background:${THEME}">
                        +
                    </button>
                </div>`;
        }

        // ── Render cart bar ───────────────────────────
        function renderCart() {
            const entries = Object.values(cart);
            const totalQty   = entries.reduce((s, i) => s + i.qty, 0);
            const totalPrice = entries.reduce((s, i) => s + i.price * i.qty, 0);

            if (totalQty > 0) {
                cartBadge.textContent = totalQty;
                cartBadge.classList.remove('hidden');
                cartBar.classList.add('visible');
            } else {
                cartBadge.classList.add('hidden');
                cartBar.classList.remove('visible');
            }

            cartCount.textContent = totalQty;
            cartTotal.textContent = SYM + totalPrice.toFixed(0);
        }

        // ── Order → WhatsApp deep-link ────────────────
        cartOrder.addEventListener('click', () => {
            const entries = Object.values(cart);
            if (entries.length === 0) return;

            const totalPrice = entries.reduce((s, i) => s + i.price * i.qty, 0);

            // Build message
            let msg = `Bonjour *${REST_NAME}* !\n`;
            if (TABLE) {
                msg += `Commande pour la *Table ${TABLE}* :\n`;
            } else {
                msg += `Commande :\n`;
            }
            msg += '\n';

            entries.forEach(item => {
                const lineTotal = (item.price * item.qty).toFixed(0);
                msg += `• ${item.qty}x ${item.name} (${SYM}${lineTotal})\n`;
            });

            msg += `\n*Total : ${SYM}${totalPrice.toFixed(0)}*`;

            // Encode and open
            const encoded = encodeURIComponent(msg);
            const url = WA_BASE + '?text=' + encoded;
            window.open(url, '_blank');
        });

        // ── Scroll to top on cart icon click ──────────
        cartToggle.addEventListener('click', () => {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });

    })();
    </script>

</body>
</html>
