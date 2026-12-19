<?php declare(strict_types=1);
/**
 * DearMenu – POS (Point of Sale) – Staff Order Panel
 * PHP 8.2 + PDO + Tailwind CSS 3.x
 */
session_start();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/locales.php';
require_once __DIR__ . '/config/default_menu.php';

if (empty($_SESSION['user_id'])) { header('Location: /login'); exit; }

$db = Database::getInstance();
$restaurant = $db->fetchOne('SELECT * FROM restaurants WHERE user_id = :uid LIMIT 1', ['uid' => (int)$_SESSION['user_id']]);
if (!$restaurant) { header('Location: /register'); exit; }

$rid   = (int)$restaurant['id'];
try {
    dm_seed_default_menu_if_empty($db, $rid);
} catch (\Throwable $e) {
    error_log('Default menu seed failed: ' . $e->getMessage());
}
$sym   = dm_restaurant_currency_symbol($restaurant);
$symPrefix = dm_currency_prefix($sym);

$themeMap = ['forest'=>'#046A38','terracotta'=>'#C85A32','charcoal'=>'#2B2B2B','wine'=>'#722F37','ocean'=>'#1D5D9B','amber'=>'#C68B59'];
$themeHex = $themeMap[$restaurant['theme_color']] ?? '#722F37';

$placeLabels = ['cafe'=>'CAFE','restaurant'=>'RESTAURANT','hotel'=>'HOTEL','bar'=>'BAR','ice_cream'=>'ICE CREAM','juice_corner'=>'JUICE CORNER'];
$placeLabel  = $placeLabels[$restaurant['place_type']] ?? 'RESTAURANT';

$categories = $db->fetchAll('SELECT id, name FROM categories WHERE restaurant_id = :rid ORDER BY sort_order ASC, id ASC', ['rid'=>$rid]);
$items      = $db->fetchAll('SELECT id, category_id, name, portion_info, price, is_veg, is_available, image_url FROM menu_items WHERE restaurant_id = :rid AND is_available = 1 ORDER BY category_id ASC, sort_order ASC, id ASC', ['rid'=>$rid]);
$grouped    = [];
foreach ($items as $item) { $grouped[$item['category_id']][] = $item; }

$totalItems  = count($items);
$totalCats   = count($categories);

$tableRows = $db->fetchAll('SELECT table_number FROM tables WHERE restaurant_id = :rid ORDER BY table_number ASC', ['rid' => $rid]);
$tableNumbers = array_map(static fn(array $t): int => (int)$t['table_number'], $tableRows);
if (empty($tableNumbers)) { $tableNumbers = range(1, 10); }

$activeNav   = 'POS';
$ordersCount = (int)($db->fetchOne('SELECT COUNT(*) AS cnt FROM orders WHERE restaurant_id = :rid', ['rid' => $rid])['cnt'] ?? 0);

// ── AJAX: Create order from POS ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_order') {
    header('Content-Type: application/json');
    $itemsJson = $_POST['items'] ?? '[]';
    $total = max(0, (float)($_POST['total'] ?? 0));
    $itemsData = json_decode($itemsJson, true);
    if (!is_array($itemsData) || empty($itemsData)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'No items']);
        exit;
    }

    $orderType = (string)($_POST['order_type'] ?? 'dine_in');
    if (!in_array($orderType, ['dine_in', 'takeaway', 'delivery'], true)) { $orderType = 'dine_in'; }
    $paymentMethod = (string)($_POST['payment_method'] ?? 'cash');
    if (!in_array($paymentMethod, ['cash', 'card', 'upi'], true)) { $paymentMethod = 'cash'; }
    $tableNumber = null;
    if ($orderType === 'dine_in') {
        $tableCandidate = (int)($_POST['table_number'] ?? 1);
        if ($tableCandidate > 0) { $tableNumber = $tableCandidate; }
    }

    $db->query(
        'INSERT INTO orders (restaurant_id, table_number, order_type, payment_method, source, items, total, status)
         VALUES (:rid, :tn, :ot, :pm, :src, :items, :total, :status)',
        [
            'rid'    => $rid,
            'tn'     => $tableNumber,
            'ot'     => $orderType,
            'pm'     => $paymentMethod,
            'src'    => 'pos',
            'items'  => $itemsJson,
            'total'  => $total,
            'status' => 'pending',
        ]
    );
    $orderId = $db->lastInsertId();
    echo json_encode([
        'ok'             => true,
        'order_id'       => (int)$orderId,
        'order_type'     => $orderType,
        'payment_method' => $paymentMethod,
        'table_number'   => $tableNumber,
    ]);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>DearMenu – POS</title>
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <?php require __DIR__ . '/assets/skeleton_boot.php'; ?>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = { theme: { extend: { fontFamily: { sans: ['"Inter"','system-ui','sans-serif'] } } } }
    </script>
    <style>
        *, *::before, *::after { box-sizing:border-box; margin:0; padding:0; }
        html,body { height:100%; overflow:hidden; font-family:'Inter',system-ui,sans-serif; }
        .hide-scroll::-webkit-scrollbar{width:0} .hide-scroll{-ms-overflow-style:none;scrollbar-width:none}
        .nav-item.active{background:#F3F4F6;color:#111827;font-weight:600}
        .sidebar-overlay{opacity:0;pointer-events:none;transition:opacity .3s}
        .sidebar-overlay.open{opacity:1;pointer-events:auto}
        .sidebar-mobile{transform:translateX(-100%);transition:transform .3s cubic-bezier(.4,0,.2,1)}
        .sidebar-mobile.open{transform:translateX(0)}
        .pos-item{transition:all .12s}
        .pos-item:active{transform:scale(.96)}
        .cart-drawer{transform:translateY(100%);transition:transform .3s cubic-bezier(.32,.72,0,1)}
        .cart-drawer.open{transform:translateY(0)}
    </style>
</head>
<body class="bg-gray-50">

<div id="pos-toast" class="fixed bottom-5 left-1/2 -translate-x-1/2 z-[80] hidden max-w-[90vw] rounded-xl bg-red-600 px-4 py-2.5 text-sm font-semibold text-white shadow-lg"></div>

<div class="flex h-screen">

    <!-- ═══ SIDEBAR DESKTOP ═══ -->
    <aside class="hidden lg:flex w-64 bg-white border-r border-gray-200 h-screen flex-shrink-0 flex-col">
        <div class="px-6 py-5 border-b border-gray-100 flex-shrink-0">
            <a href="/live-preview" class="flex items-center gap-2">
                <svg class="w-7 h-7 text-gray-900" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 2v7c0 1.1.9 2 2 2h4a2 2 0 0 0 2-2V2"/><path stroke-linecap="round" stroke-linejoin="round" d="M7 2v20"/><path stroke-linecap="round" stroke-linejoin="round" d="M21 15V2a5 5 0 0 0-5 5v6c0 1.1.9 2 2 2h3zm0 0v7"/></svg>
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
            foreach ($navItems as $item): $isActive = $item['label']==='POS'; ?>
                <a href="<?= $item['url'] ?>" class="nav-item flex items-center gap-3 px-4 py-3 text-sm font-medium text-gray-700 rounded-lg hover:bg-gray-50 transition <?= $isActive?'active':'' ?>">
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
                <div class="min-w-0"><p class="text-sm font-medium text-gray-900 truncate"><?= htmlspecialchars($restaurant['name'],ENT_QUOTES,'UTF-8') ?></p><p class="text-xs text-gray-400 truncate"><?= $placeLabel ?></p></div>
            </div>
        </div>
    </aside>

    <!-- ═══ SIDEBAR MOBILE ═══ -->
    <div id="sidebar-overlay" class="sidebar-overlay fixed inset-0 bg-black/40 z-40 lg:hidden" onclick="toggleSidebar()"></div>
    <aside id="sidebar-mobile" class="sidebar-mobile fixed top-0 left-0 w-72 h-full bg-white z-50 lg:hidden flex flex-col shadow-xl">
        <div class="px-6 py-5 border-b border-gray-100 flex items-center justify-between">
            <a href="/live-preview" class="flex items-center gap-2">
                <svg class="w-7 h-7 text-gray-900" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 2v7c0 1.1.9 2 2 2h4a2 2 0 0 0 2-2V2"/><path stroke-linecap="round" stroke-linejoin="round" d="M7 2v20"/><path stroke-linecap="round" stroke-linejoin="round" d="M21 15V2a5 5 0 0 0-5 5v6c0 1.1.9 2 2 2h3zm0 0v7"/></svg>
                <span class="text-xl font-bold text-gray-900">DearMenu</span>
            </a>
            <button onclick="toggleSidebar()" class="p-2 rounded-lg hover:bg-gray-100"><svg class="w-5 h-5 text-gray-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg></button>
        </div>
        <nav class="flex-1 px-3 py-4 space-y-1 overflow-y-auto hide-scroll">
            <?php foreach ($navItems as $item): $isActive = $item['label']==='POS'; ?>
                <a href="<?= $item['url'] ?>" class="nav-item flex items-center gap-3 px-4 py-3 text-sm font-medium text-gray-700 rounded-lg hover:bg-gray-50 transition <?= $isActive?'active':'' ?>">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="<?= $item['icon'] ?>"/></svg>
                    <?= $item['label'] ?>
                    <?php if ($item['label'] === 'Orders'): ?>
                        <span id="orders-nav-count-mobile" class="ml-auto inline-flex min-w-[22px] items-center justify-center rounded-full bg-red-500 px-1.5 py-0.5 text-[10px] font-bold leading-none text-white" title="Total orders"><?= $ordersCount ?></span>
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
                        <?= strtoupper(substr($restaurant['name'],0,1)) ?>
                    <?php endif; ?>
                </div>
                <div class="min-w-0"><p class="text-sm font-medium text-gray-900 truncate"><?= htmlspecialchars($restaurant['name'],ENT_QUOTES,'UTF-8') ?></p></div>
            </div>
        </div>
    </aside>

    <!-- ═══ MAIN ═══ -->
    <main class="flex-1 flex flex-col h-screen overflow-hidden">

        <!-- Header -->
        <header class="bg-white border-b border-gray-200 px-4 sm:px-6 lg:px-8 py-3 flex items-center justify-between flex-shrink-0 h-14 sm:h-16">
            <div class="flex items-center gap-3">
                <button onclick="toggleSidebar()" class="lg:hidden p-2 -ml-2 rounded-lg hover:bg-gray-100">
                    <svg class="w-5 h-5 text-gray-700" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
                <div>
                    <h1 class="text-base sm:text-lg font-bold text-gray-900">Point of Sale</h1>
                    <p class="text-[11px] sm:text-xs text-gray-500"><?= $placeLabel ?> · <?= $totalItems ?> items</p>
                </div>
            </div>
            <button id="pos-cart-toggle" class="relative p-2.5 rounded-xl bg-gray-100 hover:bg-gray-200 transition">
                <svg class="w-5 h-5 text-gray-700" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 1 0 0 4 2 2 0 0 0 0-4zm-8 2a2 2 0 1 0 0 4 2 2 0 0 0 0-4z"/></svg>
                <span id="pos-badge" class="absolute -top-1 -right-1 min-w-[18px] h-[18px] rounded-full bg-red-500 text-white text-[10px] font-bold flex items-center justify-center hidden px-1">0</span>
            </button>
        </header>

        <!-- Content: split view -->
        <div class="flex-1 flex overflow-hidden">

            <!-- LEFT: Menu Grid -->
            <div class="flex-1 flex flex-col overflow-hidden">

                <!-- Category filter -->
                <div class="bg-white border-b border-gray-100 px-4 sm:px-6 py-2.5 flex gap-2 overflow-x-auto hide-scroll flex-shrink-0">
                    <button data-pos-cat="all" class="pos-cat-pill flex-none px-4 py-2 rounded-full text-xs font-bold bg-gray-900 text-white transition">All</button>
                    <?php foreach ($categories as $cat): ?>
                        <?php if (empty($grouped[$cat['id']])) continue; ?>
                        <button data-pos-cat="<?= $cat['id'] ?>" class="pos-cat-pill flex-none px-4 py-2 rounded-full text-xs font-bold bg-gray-100 text-gray-600 hover:bg-gray-200 transition">
                            <?= htmlspecialchars($cat['name'], ENT_QUOTES, 'UTF-8') ?>
                        </button>
                    <?php endforeach; ?>
                </div>

                <!-- Items grid -->
                <div id="pos-items" class="flex-1 overflow-y-auto p-3 sm:p-4 lg:p-6">
                    <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 gap-2.5 sm:gap-3">
                        <?php foreach ($items as $item): ?>
                            <div class="pos-item bg-white rounded-2xl border border-gray-100 cursor-pointer hover:shadow-md hover:border-gray-200 transition-all flex flex-col overflow-hidden"
                                 data-pid="<?= $item['id'] ?>" data-pname="<?= htmlspecialchars($item['name'],ENT_QUOTES,'UTF-8') ?>" data-pprice="<?= (float)$item['price'] ?>" data-pveg="<?= $item['is_veg']?'1':'0' ?>" data-pcat="<?= $item['category_id'] ?>">
                                <?php if (!empty($item['image_url'])): ?>
                                    <div class="w-full aspect-square overflow-hidden bg-gray-50">
                                        <img src="<?= htmlspecialchars($item['image_url'],ENT_QUOTES,'UTF-8') ?>" alt="" class="w-full h-full object-cover" loading="lazy">
                                    </div>
                                <?php else: ?>
                                    <div class="w-full aspect-square overflow-hidden flex items-center justify-center bg-gradient-to-br from-gray-50 to-gray-100">
                                        <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#d4d4d4" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M18 8h1a4 4 0 010 8h-1M2 8h16v9a4 4 0 01-4 4H6a4 4 0 01-4-4V8z"/>
                                            <line x1="6" y1="1" x2="6" y2="4"/><line x1="10" y1="1" x2="10" y2="4"/><line x1="14" y1="1" x2="14" y2="4"/>
                                        </svg>
                                    </div>
                                <?php endif; ?>
                                <div class="p-2.5 sm:p-3 flex flex-col flex-1">
                                    <p class="text-xs sm:text-sm font-bold text-gray-900 leading-tight truncate mb-1"><?= htmlspecialchars($item['name'],ENT_QUOTES,'UTF-8') ?></p>
                                    <?php if (!empty($item['portion_info'])): ?>
                                        <p class="text-[10px] text-gray-400 mb-2 truncate"><?= htmlspecialchars($item['portion_info'],ENT_QUOTES,'UTF-8') ?></p>
                                    <?php endif; ?>
                                    <div class="mt-auto pt-1 flex items-center justify-between">
                                        <span class="text-sm sm:text-base font-extrabold" style="color:<?= $themeHex ?>"><?= htmlspecialchars(dm_money($item['price'], $restaurant), ENT_QUOTES, 'UTF-8') ?></span>
                                        <span class="w-7 h-7 sm:w-8 sm:h-8 rounded-lg flex items-center justify-center text-white text-lg font-bold transition" style="background:<?= $themeHex ?>;box-shadow:0 2px 8px <?= $themeHex ?>40">+</span>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- RIGHT: Order Panel (desktop) / Drawer (mobile) -->
            <!-- Desktop panel -->
            <div id="pos-desktop-panel" class="hidden lg:flex w-[380px] xl:w-[420px] bg-white border-l border-gray-200 flex-col h-full flex-shrink-0 overflow-hidden">
                <?php include __DIR__ . '/_pos_order_panel.php'; ?>
            </div>
        </div>
    </main>

    <!-- ═══ MOBILE CART DRAWER ═══ -->
    <div id="pos-mobile-drawer" class="cart-drawer fixed bottom-0 left-0 right-0 z-50 bg-white rounded-t-3xl shadow-2xl border-t border-gray-200 lg:hidden" style="max-height:75vh">
        <div class="p-4 pb-6">
            <div class="w-10 h-1 rounded-full bg-gray-300 mx-auto mb-4"></div>
            <?php include __DIR__ . '/_pos_order_panel.php'; ?>
        </div>
    </div>

</div>

<style>
    .veg{width:13px;height:13px;border:1.5px solid #22C55E;border-radius:3px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
    .veg i{width:6px;height:6px;background:#22C55E;border-radius:50%;display:block}
    .nonveg{width:13px;height:13px;border:1.5px solid #EF4444;border-radius:3px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
    .nonveg i{width:0;height:0;border-left:4px solid transparent;border-right:4px solid transparent;border-bottom:7px solid #EF4444;margin-top:-1px}
    .pos-item.pulse{animation:posPulse .3s ease}
    @keyframes posPulse{0%{transform:scale(1)}50%{transform:scale(.92)}100%{transform:scale(1)}}
    .order-line{animation:slideIn .2s ease}
    @keyframes slideIn{from{opacity:0;transform:translateY(-8px)}to{opacity:1;transform:translateY(0)}}
    .cart-drawer{transform:translateY(100%);transition:transform .3s cubic-bezier(.4,0,.2,1)}
    .cart-drawer.open{transform:translateY(0)}
    .hide-scroll::-webkit-scrollbar{width:0} .hide-scroll{-ms-overflow-style:none;scrollbar-width:none}
</style>

<script>
(() => {
    'use strict';
    const SYM = <?= json_encode($symPrefix) ?>;
    const THEME = <?= json_encode($themeHex) ?>;

    const tickets = {};
    const posItems = document.getElementById('pos-items');
    const badge = document.getElementById('pos-badge');
    const mobileDrawer = document.getElementById('pos-mobile-drawer');
    const ORDER_TYPE_LABELS = { dine_in: 'Dine-in', takeaway: 'Takeaway', delivery: 'Delivery' };
    const PAYMENT_LABELS = { cash: 'Cash', card: 'Card', upi: 'UPI' };
    let orderType = 'dine_in';
    let paymentMethod = 'cash';

    function escapeHtml(value) {
        return String(value == null ? '' : value).replace(/[&<>"']/g, ch => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[ch]));
    }

    function currentTable() {
        const select = document.querySelector('.pos-table-select');
        return select ? select.value : '1';
    }

    function ticketKey() {
        return orderType === 'dine_in' ? 'table:' + currentTable() : orderType;
    }

    function getTicket() {
        const key = ticketKey();
        if (!tickets[key]) tickets[key] = {};
        return tickets[key];
    }

    function showPosToast(message, isError = true) {
        const el = document.getElementById('pos-toast');
        if (!el) return;
        el.textContent = message;
        el.classList.toggle('bg-red-600', isError);
        el.classList.toggle('bg-green-600', !isError);
        el.classList.remove('hidden');
        clearTimeout(el._timer);
        el._timer = setTimeout(() => el.classList.add('hidden'), 3000);
    }

    function syncOrderTypeUI() {
        document.querySelectorAll('.pos-order-type').forEach(btn => {
            const active = btn.dataset.orderType === orderType;
            btn.classList.toggle('bg-white', active);
            btn.classList.toggle('text-gray-900', active);
            btn.classList.toggle('shadow-sm', active);
            btn.classList.toggle('text-gray-500', !active);
            btn.classList.toggle('hover:text-gray-700', !active);
            btn.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
        document.querySelectorAll('.pos-table-wrap').forEach(wrap => {
            wrap.classList.toggle('hidden', orderType !== 'dine_in');
        });
    }

    function syncPaymentUI() {
        document.querySelectorAll('.pos-payment-btn').forEach(btn => {
            const active = btn.dataset.payment === paymentMethod;
            btn.classList.toggle('border-gray-900', active);
            btn.classList.toggle('bg-gray-900', active);
            btn.classList.toggle('text-white', active);
            btn.classList.toggle('border-gray-200', !active);
            btn.classList.toggle('bg-white', !active);
            btn.classList.toggle('text-gray-600', !active);
            btn.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
    }

    // ── Add item ──────────────────────────────
    posItems.addEventListener('click', e => {
        const card = e.target.closest('[data-pid]');
        if (!card) return;
        const cart = getTicket();
        const id = card.dataset.pid, name = card.dataset.pname, price = parseFloat(card.dataset.pprice) || 0;
        if (cart[id]) { cart[id].qty++; } else { cart[id] = { id, name, price, qty: 1 }; }
        card.classList.add('pulse');
        setTimeout(() => card.classList.remove('pulse'), 300);
        renderOrder();
    });

    // ── Category filter ───────────────────────
    document.querySelectorAll('.pos-cat-pill').forEach(pill => {
        pill.addEventListener('click', () => {
            document.querySelectorAll('.pos-cat-pill').forEach(p => { p.classList.remove('bg-gray-900','text-white'); p.classList.add('bg-gray-100','text-gray-600'); });
            pill.classList.add('bg-gray-900','text-white');
            pill.classList.remove('bg-gray-100','text-gray-600');
            const cat = pill.dataset.posCat;
            posItems.querySelectorAll('[data-pid]').forEach(item => {
                item.style.display = (cat === 'all' || item.dataset.pcat === cat) ? '' : 'none';
            });
        });
    });

    // ── Render order ──────────────────────────
    function renderOrder() {
        const entries = Object.values(getTicket());
        const totalQty = entries.reduce((s,i) => s+i.qty, 0);
        const totalPrice = entries.reduce((s,i) => s+i.price*i.qty, 0);

        document.querySelectorAll('.pos-ticket-context').forEach(el => {
            const contextLabel = orderType === 'dine_in' ? 'Table ' + currentTable() : (ORDER_TYPE_LABELS[orderType] || 'POS');
            el.textContent = contextLabel + ' · POS order';
        });

        // Badge
        if (totalQty > 0) { badge.textContent = totalQty; badge.classList.remove('hidden'); }
        else { badge.classList.add('hidden'); }

        // Lines (both desktop & mobile)
        document.querySelectorAll('.pos-order-lines').forEach(lines => {
            if (entries.length === 0) {
                lines.innerHTML = '<div class="text-center py-10 text-gray-300"><svg class="w-12 h-12 mx-auto mb-2" fill="none" stroke="currentColor" stroke-width="1" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg><p class="text-sm font-semibold text-gray-400">Ticket is empty</p><p class="text-xs mt-1">Tap a menu item to add</p></div>';
            } else {
                lines.innerHTML = entries.map(i => `
                    <div class="order-line flex items-center gap-3 py-2.5 border-b border-gray-50 last:border-0" data-oid="${escapeHtml(i.id)}">
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-semibold text-gray-900 truncate">${escapeHtml(i.name)}</p>
                            <p class="text-xs text-gray-400">${SYM}${i.price.toFixed(0)} each</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <button type="button" data-odec="${escapeHtml(i.id)}" class="w-7 h-7 rounded-lg bg-gray-100 flex items-center justify-center text-gray-600 font-bold text-sm hover:bg-gray-200 transition">&minus;</button>
                            <span class="text-sm font-bold min-w-[20px] text-center">${i.qty}</span>
                            <button type="button" data-oinc="${escapeHtml(i.id)}" class="w-7 h-7 rounded-lg flex items-center justify-center text-white font-bold text-sm transition" style="background:${THEME}">+</button>
                        </div>
                        <span class="text-sm font-extrabold min-w-[50px] text-right" style="color:${THEME}">${SYM}${(i.price*i.qty).toFixed(0)}</span>
                    </div>
                `).join('');
            }
        });

        // Totals
        document.querySelectorAll('.pos-total-qty').forEach(el => el.textContent = totalQty);
        document.querySelectorAll('.pos-total-price').forEach(el => el.textContent = SYM + totalPrice.toFixed(0));

        // Order button enable/disable
        const hasItems = entries.length > 0;
        document.querySelectorAll('.pos-send-btn').forEach(btn => {
            btn.style.opacity = hasItems ? '1' : '0.5';
            btn.style.pointerEvents = hasItems ? 'auto' : 'none';
        });
    }

    // ── Order type / payment / table ──────────
    document.addEventListener('click', e => {
        const typeBtn = e.target.closest('.pos-order-type');
        if (typeBtn) {
            orderType = typeBtn.dataset.orderType || 'dine_in';
            syncOrderTypeUI();
            renderOrder();
            return;
        }
        const payBtn = e.target.closest('.pos-payment-btn');
        if (payBtn) {
            paymentMethod = payBtn.dataset.payment || 'cash';
            syncPaymentUI();
        }
    });

    document.addEventListener('change', e => {
        if (!e.target.classList.contains('pos-table-select')) return;
        document.querySelectorAll('.pos-table-select').forEach(sel => { sel.value = e.target.value; });
        renderOrder();
    });

    // ── Qty controls (event delegation) ──────
    document.addEventListener('click', e => {
        const inc = e.target.closest('[data-oinc]');
        const dec = e.target.closest('[data-odec]');
        if (!inc && !dec) return;
        const id = (inc || dec).dataset.oinc || (inc || dec).dataset.odec;
        const cart = getTicket();
        if (!cart[id]) return;
        if (inc) { cart[id].qty++; }
        else { cart[id].qty--; if (cart[id].qty <= 0) delete cart[id]; }
        renderOrder();
    });

    // ── Place order ───────────────────────────
    document.addEventListener('click', e => {
        const btn = e.target.closest('.pos-send-btn');
        if (!btn) return;
        const submitKey = ticketKey();
        const cart = tickets[submitKey] || (tickets[submitKey] = {});
        const entries = Object.values(cart);
        if (!entries.length) return;
        const total = entries.reduce((s,i) => s+i.price*i.qty, 0);
        const tableSelect = document.querySelector('.pos-table-select');
        const tableNumber = orderType === 'dine_in' && tableSelect ? tableSelect.value : '';
        const submitOrderType = orderType;

        document.querySelectorAll('.pos-send-btn').forEach(b => { b.disabled = true; });
        btn.style.opacity = '0.5';

        const fd = new FormData();
        fd.append('action', 'create_order');
        fd.append('items', JSON.stringify(entries.map(i => ({name:i.name, price:i.price, qty:i.qty}))));
        fd.append('total', total.toFixed(2));
        fd.append('order_type', submitOrderType);
        fd.append('payment_method', paymentMethod);
        fd.append('table_number', tableNumber);

        fetch('', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(d => {
                document.querySelectorAll('.pos-send-btn').forEach(b => { b.disabled = false; });
                if (!d.ok) {
                    showPosToast(d.error || 'Could not place order');
                    renderOrder();
                    return;
                }
                delete tickets[submitKey];
                renderOrder();
                if (mobileDrawer) mobileDrawer.classList.remove('open');
                document.querySelectorAll('#orders-nav-count, #orders-nav-count-mobile').forEach(el => {
                    el.textContent = String((parseInt(el.textContent, 10) || 0) + 1);
                });
                showPosToast('Order placed', false);
            })
            .catch(() => {
                document.querySelectorAll('.pos-send-btn').forEach(b => { b.disabled = false; });
                showPosToast('Could not place order');
                renderOrder();
            });
    });

    // ── Clear button ──────────────────────────
    document.addEventListener('click', e => {
        if (!e.target.closest('.pos-clear-btn')) return;
        delete tickets[ticketKey()];
        renderOrder();
    });

    // ── Mobile drawer toggle ──────────────────
    const posCartToggle = document.getElementById('pos-cart-toggle');
    if (posCartToggle) {
        posCartToggle.addEventListener('click', () => { mobileDrawer.classList.toggle('open'); });
    }

    // ── Init ──────────────────────────────────
    syncOrderTypeUI();
    syncPaymentUI();
    renderOrder();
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
