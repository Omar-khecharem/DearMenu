<?php declare(strict_types=1);

session_start();
require_once __DIR__ . '/config/database.php';

if (empty($_SESSION['user_id'])) {
    header('Location: /login');
    exit;
}

$db = Database::getInstance();

$restaurant = $db->fetchOne(
    'SELECT * FROM restaurants WHERE user_id = :uid LIMIT 1',
    ['uid' => (int)$_SESSION['user_id']]
);

if (!$restaurant) {
    $restaurant = [
        'id' => 1, 'name' => 'Starbucks India', 'slug' => 'starbucks-india',
        'address' => 'Phoenix Marketcity, Kurla, Mumbai', 'place_type' => 'cafe',
        'theme_color' => 'wine', 'currency_symbol' => '₹',
    ];
}

$rid = (int)$restaurant['id'];
$sym = $restaurant['currency_symbol'] ?? '₹';

$themeMap = [
    'forest' => '#046A38', 'terracotta' => '#C85A32', 'charcoal' => '#2B2B2B',
    'wine' => '#722F37', 'ocean' => '#1D5D9B', 'amber' => '#C68B59',
];
$themeHex = $themeMap[$restaurant['theme_color']] ?? '#722F37';

$placeLabels = [
    'cafe' => 'CAFE', 'restaurant' => 'RESTAURANT', 'hotel' => 'HOTEL',
    'bar' => 'BAR', 'ice_cream' => 'ICE CREAM', 'juice_corner' => 'JUICE CORNER',
];
$placeLabel = $placeLabels[$restaurant['place_type']] ?? 'RESTAURANT';

$totalItems = (int)($db->fetchOne(
    'SELECT COUNT(*) AS cnt FROM menu_items WHERE restaurant_id = :rid', ['rid' => $rid]
)['cnt'] ?? 0);

// ── Handle status update ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['action'])) {
    header('Content-Type: application/json');
    if ($_POST['action'] === 'update_status') {
        $orderId = (int)($_POST['order_id'] ?? 0);
        $status = $_POST['status'] ?? '';
        $allowed = ['pending','confirmed','preparing','ready','completed','cancelled'];
        if ($orderId > 0 && in_array($status, $allowed, true)) {
            $db->query('UPDATE orders SET status = :s WHERE id = :id AND restaurant_id = :rid',
                ['s' => $status, 'id' => $orderId, 'rid' => $rid]);
            echo json_encode(['ok' => true]);
        } else {
            http_response_code(400);
            echo json_encode(['ok' => false]);
        }
        exit;
    }
    if ($_POST['action'] === 'delete_order') {
        $orderId = (int)($_POST['order_id'] ?? 0);
        if ($orderId > 0) {
            $db->query('DELETE FROM orders WHERE id = :id AND restaurant_id = :rid',
                ['id' => $orderId, 'rid' => $rid]);
            echo json_encode(['ok' => true]);
        } else {
            http_response_code(400);
            echo json_encode(['ok' => false]);
        }
        exit;
    }
}

// ── Fetch orders ──
$orders = $db->fetchAll(
    'SELECT * FROM orders WHERE restaurant_id = :rid ORDER BY created_at DESC',
    ['rid' => $rid]
);

// ── Stats ──
$pendingCount = 0;
$completedCount = 0;
$totalRevenue = 0;
foreach ($orders as $o) {
    if ($o['status'] === 'pending') $pendingCount++;
    if ($o['status'] === 'completed') $completedCount++;
    if ($o['status'] !== 'cancelled') $totalRevenue += (float)$o['total'];
}

$activeNav = 'Orders';
$navItems = [
    ['icon'=>'M4 6h16M4 12h16M4 18h7','label'=>'Menu Builder','url'=>'/menu-builder'],
    ['icon'=>'M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2M9 5a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2M9 5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2','label'=>'POS','url'=>'/pos'],
    ['icon'=>'M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2M9 5a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2M9 5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01','label'=>'Orders','url'=>'/orders'],
    ['icon'=>'M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0z M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z','label'=>'Live Preview','url'=>'/live-preview'],
    ['icon'=>'M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 0 0 1-1V5a1 1 0 0 0-1-1H5a1 1 0 0 0-1 1v2a1 1 0 0 0 1 1zm12 0h2a1 1 0 0 0 1-1V5a1 1 0 0 0-1-1h-2a1 1 0 0 0-1 1v2a1 1 0 0 0 1 1zM5 20h2a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1H5a1 1 0 0 0-1 1v2a1 1 0 0 0 1 1z','label'=>'QR Code','url'=>'/qr-codes'],
    ['icon'=>'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 0 0 2.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 0 0 1.066 2.573c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 0 0-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 0 0-2.573 1.066c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 0 0-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37.996.608 2.296.07 2.572-1.065z M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0z','label'=>'Settings','url'=>'/settings'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>DearMenu – Orders</title>
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        html, body { height: 100%; overflow: hidden; }
        .nav-item.active { background: #F3F4F6; color: #111827; font-weight: 600; }
        .sidebar-overlay{opacity:0;pointer-events:none;transition:opacity .3s}
        .sidebar-overlay.open{opacity:1;pointer-events:auto}
        .sidebar-mobile{transform:translateX(-100%);transition:transform .3s cubic-bezier(.4,0,.2,1)}
        .sidebar-mobile.open{transform:translateX(0)}
        .hide-scroll::-webkit-scrollbar{width:0} .hide-scroll{-ms-overflow-style:none;scrollbar-width:none}
        .order-card{transition:all .2s ease}
        .order-card:hover{box-shadow:0 4px 16px rgba(0,0,0,.06)}
        .status-badge{font-size:10px;font-weight:700;padding:3px 8px;border-radius:9999px;text-transform:uppercase;letter-spacing:.5px}
        .status-pending{background:#FEF3C7;color:#92400E}
        .status-confirmed{background:#DBEAFE;color:#1E40AF}
        .status-preparing{background:#FEF3C7;color:#92400E}
        .status-ready{background:#065F46;color:#FFFFFF}
        .status-completed{background:#F3F4F6;color:#6B7280}
        .status-cancelled{background:#FEE2E2;color:#991B1B}
        .order-card{animation:cardIn .3s ease}
        @keyframes cardIn{from{opacity:0;transform:translateY(12px)}to{opacity:1;transform:translateY(0)}}
    </style>
</head>
<body class="bg-gray-50">

<div class="flex h-screen">

    <!-- ═══ SIDEBAR DESKTOP ═══ -->
    <aside class="hidden lg:flex w-60 bg-white border-r border-gray-200 h-screen flex-shrink-0 flex-col">
        <div class="px-6 py-5 border-b border-gray-100 flex-shrink-0">
            <a href="/live-preview" class="flex items-center gap-2">
                <svg class="w-7 h-7 text-gray-900" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 2v7c0 1.1.9 2 2 2h4a2 2 0 0 0 2-2V2"/><path stroke-linecap="round" stroke-linejoin="round" d="M7 2v20"/><path stroke-linecap="round" stroke-linejoin="round" d="M21 15V2a5 5 0 0 0-5 5v6c0 1.1.9 2 2 2h3zm0 0v7"/></svg>
                <span class="text-xl font-bold text-gray-900 tracking-tight">DearMenu</span>
            </a>
        </div>
        <nav class="flex-1 px-3 py-4 space-y-1 overflow-y-auto hide-scroll">
            <?php foreach ($navItems as $item): $isActive = $item['label'] === $activeNav; ?>
                <a href="<?= $item['url'] ?>" class="nav-item flex items-center gap-3 px-4 py-3 text-sm font-medium text-gray-700 rounded-lg hover:bg-gray-50 transition <?= $isActive ? 'active' : '' ?>">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="<?= $item['icon'] ?>"/></svg>
                    <?= $item['label'] ?>
                    <?php if ($isActive): ?><span class="ml-auto w-1.5 h-1.5 rounded-full bg-gray-900"></span><?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>
        <div class="px-4 py-4 border-t border-gray-100 flex-shrink-0">
            <div class="flex items-center gap-3">
                <div class="w-8 h-8 rounded-full bg-gray-100 text-gray-700 flex items-center justify-center text-xs font-bold flex-shrink-0 overflow-hidden border border-gray-200">
                    <?php if (!empty($restaurant['logo_url'])): ?>
                        <img src="<?= htmlspecialchars($restaurant['logo_url'], ENT_QUOTES, 'UTF-8') ?>" alt="" class="w-full h-full object-cover">
                    <?php else: ?>
                        <?= strtoupper(mb_substr($restaurant['name'],0,1,'UTF-8')) ?>
                    <?php endif; ?>
                </div>
                <div class="min-w-0">
                    <p class="text-sm font-medium text-gray-900 truncate"><?= htmlspecialchars($restaurant['name'],ENT_QUOTES,'UTF-8') ?></p>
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
                </a>
            <?php endforeach; ?>
        </nav>
    </aside>

    <!-- ═══ MAIN ═══ -->
    <main class="flex-1 flex flex-col h-screen overflow-hidden">
        <!-- Header -->
        <div class="bg-white border-b border-gray-200 px-4 sm:px-6 lg:px-8 py-3 sm:py-4 flex items-center justify-between flex-shrink-0 h-14 sm:h-16">
            <div class="flex items-center gap-3">
                <button onclick="toggleSidebar()" class="lg:hidden p-2 -ml-2 rounded-lg hover:bg-gray-100">
                    <svg class="w-5 h-5 text-gray-700" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
                <div>
                    <h1 class="text-base sm:text-lg font-bold text-gray-900">Orders</h1>
                    <p class="text-[11px] sm:text-xs text-gray-500"><?= htmlspecialchars($restaurant['name'], ENT_QUOTES, 'UTF-8') ?> · <?= count($orders) ?> orders</p>
                </div>
            </div>
        </div>

        <!-- Scrollable content -->
        <div class="flex-1 overflow-y-auto">

            <!-- Stats -->
            <div class="px-4 sm:px-6 lg:px-8 py-5 grid grid-cols-2 sm:grid-cols-4 gap-3 sm:gap-4">
                <div class="bg-white rounded-2xl border border-gray-100 p-4 text-center shadow-sm">
                    <p class="text-2xl font-extrabold text-gray-900"><?= count($orders) ?></p>
                    <p class="text-[11px] text-gray-500 mt-0.5">Total orders</p>
                </div>
                <div class="bg-white rounded-2xl border border-gray-100 p-4 text-center shadow-sm">
                    <p class="text-2xl font-extrabold" style="color:<?= $themeHex ?>"><?= $pendingCount ?></p>
                    <p class="text-[11px] text-gray-500 mt-0.5">Pending</p>
                </div>
                <div class="bg-white rounded-2xl border border-gray-100 p-4 text-center shadow-sm">
                    <p class="text-2xl font-extrabold text-green-600"><?= $completedCount ?></p>
                    <p class="text-[11px] text-gray-500 mt-0.5">Completed</p>
                </div>
                <div class="bg-white rounded-2xl border border-gray-100 p-4 text-center shadow-sm">
                    <p class="text-2xl font-extrabold text-gray-900"><?= $sym ?><?= number_format($totalRevenue, 0) ?></p>
                    <p class="text-[11px] text-gray-500 mt-0.5">Revenue</p>
                </div>
            </div>

            <!-- Filter tabs -->
            <div class="px-4 sm:px-6 lg:px-8 mb-4">
                <div class="flex gap-1.5 sm:gap-2 overflow-x-auto hide-scroll pb-1 -mx-4 px-4 sm:mx-0 sm:px-0">
                    <button class="order-filter active px-3.5 sm:px-5 py-2 sm:py-2.5 rounded-full text-[11px] sm:text-xs font-bold bg-gray-900 text-white transition whitespace-nowrap flex-shrink-0" data-filter="all">All (<?= count($orders) ?>)</button>
                    <button class="order-filter px-3.5 sm:px-5 py-2 sm:py-2.5 rounded-full text-[11px] sm:text-xs font-bold bg-amber-100 text-amber-700 hover:bg-amber-200 transition whitespace-nowrap flex-shrink-0" data-filter="pending">Pending (<?= $pendingCount ?>)</button>
                    <button class="order-filter px-3.5 sm:px-5 py-2 sm:py-2.5 rounded-full text-[11px] sm:text-xs font-bold bg-blue-100 text-blue-700 hover:bg-blue-200 transition whitespace-nowrap flex-shrink-0" data-filter="confirmed">Confirmed</button>
                    <button class="order-filter px-3.5 sm:px-5 py-2 sm:py-2.5 rounded-full text-[11px] sm:text-xs font-bold bg-orange-100 text-orange-700 hover:bg-orange-200 transition whitespace-nowrap flex-shrink-0" data-filter="preparing">Preparing</button>
                    <button class="order-filter px-3.5 sm:px-5 py-2 sm:py-2.5 rounded-full text-[11px] sm:text-xs font-bold bg-green-100 text-green-700 hover:bg-green-200 transition whitespace-nowrap flex-shrink-0" data-filter="ready">Ready</button>
                    <button class="order-filter px-3.5 sm:px-5 py-2 sm:py-2.5 rounded-full text-[11px] sm:text-xs font-bold bg-gray-100 text-gray-600 hover:bg-gray-200 transition whitespace-nowrap flex-shrink-0" data-filter="completed">Completed (<?= $completedCount ?>)</button>
                </div>
            </div>

            <!-- Orders list -->
            <div class="px-4 sm:px-6 lg:px-8 pb-10">
                <?php if (empty($orders)): ?>
                    <div class="flex flex-col items-center justify-center py-20 text-center">
                        <div class="w-16 h-16 rounded-2xl flex items-center justify-center mb-4" style="background:<?= $themeHex ?>10">
                            <svg class="w-8 h-8" style="color:<?= $themeHex ?>40" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                        </div>
                        <p class="text-sm font-bold text-gray-400">No orders yet</p>
                        <p class="text-xs text-gray-300 mt-1">Orders from POS and customers will appear here</p>
                    </div>
                <?php else: ?>
                    <div class="space-y-4" id="orders-list">
                        <?php foreach ($orders as $order):
                            $items = json_decode($order['items'], true) ?? [];
                            $time = date('g:i A', strtotime($order['created_at']));
                            $date = date('M d', strtotime($order['created_at']));
                            $statusClass = $order['status'];
                        ?>
                            <div class="order-card bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden" data-status="<?= $order['status'] ?>" data-id="<?= $order['id'] ?>">
                                <!-- Top bar: ID + status + total -->
                                <div class="flex items-center justify-between px-4 py-3 border-b border-gray-50">
                                    <div class="flex items-center gap-3">
                                        <span class="text-sm font-extrabold text-gray-900">#<?= $order['id'] ?></span>
                                        <span class="status-badge status-<?= $statusClass ?>"><?= $order['status'] ?></span>
                                    </div>
                                    <span class="text-base font-extrabold" style="color:<?= $themeHex ?>"><?= $sym ?><?= number_format((float)$order['total'], 0) ?></span>
                                </div>

                                <!-- Items -->
                                <div class="px-4 py-3">
                                    <div class="space-y-1.5">
                                        <?php foreach ($items as $item): ?>
                                            <div class="flex items-center justify-between">
                                                <span class="text-sm text-gray-700">
                                                    <span class="font-bold"><?= (int)($item['qty'] ?? 1) ?>x</span>
                                                    <?= htmlspecialchars($item['name'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                                                </span>
                                                <span class="text-sm font-bold text-gray-900"><?= $sym ?><?= number_format((float)($item['price'] ?? 0) * (int)($item['qty'] ?? 1), 0) ?></span>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                    <p class="text-[11px] text-gray-400 mt-2"><?= $date ?> · <?= $time ?><?= $order['table_number'] ? ' · Table '.$order['table_number'] : '' ?></p>
                                </div>

                                <!-- BIG action buttons -->
                                <div class="px-4 pb-4">
                                    <?php if ($order['status'] === 'pending'): ?>
                                        <div class="grid grid-cols-2 gap-2">
                                            <button onclick="updateOrder(<?= $order['id'] ?>,'confirmed',this)" class="py-3 rounded-xl text-sm font-bold bg-blue-600 text-white hover:bg-blue-700 active:scale-95 transition-all flex items-center justify-center gap-2">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                                Confirm
                                            </button>
                                            <button onclick="updateOrder(<?= $order['id'] ?>,'cancelled',this)" class="py-3 rounded-xl text-sm font-bold bg-red-50 text-red-600 border border-red-200 hover:bg-red-100 active:scale-95 transition-all flex items-center justify-center gap-2">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                                                Cancel
                                            </button>
                                        </div>
                                    <?php elseif ($order['status'] === 'confirmed'): ?>
                                        <button onclick="updateOrder(<?= $order['id'] ?>,'preparing',this)" class="w-full py-3 rounded-xl text-sm font-bold text-white hover:opacity-90 active:scale-95 transition-all flex items-center justify-center gap-2" style="background:<?= $themeHex ?>">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                            Start Preparing
                                        </button>
                                    <?php elseif ($order['status'] === 'preparing'): ?>
                                        <button onclick="updateOrder(<?= $order['id'] ?>,'ready',this)" class="w-full py-3 rounded-xl text-sm font-bold bg-green-600 text-white hover:bg-green-700 active:scale-95 transition-all flex items-center justify-center gap-2">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                            Mark Ready
                                        </button>
                                    <?php elseif ($order['status'] === 'ready'): ?>
                                        <button onclick="updateOrder(<?= $order['id'] ?>,'completed',this)" class="w-full py-3 rounded-xl text-sm font-bold bg-gray-900 text-white hover:bg-gray-800 active:scale-95 transition-all flex items-center justify-center gap-2">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                            Complete Order
                                        </button>
                                    <?php else: ?>
                                        <div class="flex items-center justify-between">
                                            <span class="text-xs text-gray-400">Done</span>
                                            <button onclick="deleteOrder(<?= $order['id'] ?>,this)" class="px-4 py-2 rounded-lg text-xs font-bold text-gray-400 hover:text-red-500 hover:bg-red-50 active:scale-95 transition-all">Delete</button>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>
</div>

<script>
function toggleSidebar() {
    document.getElementById('sidebar-overlay').classList.toggle('open');
    document.getElementById('sidebar-mobile').classList.toggle('open');
}

// ── Filter tabs ──
document.querySelectorAll('.order-filter').forEach(btn => {
    btn.addEventListener('click', () => {
        document.querySelectorAll('.order-filter').forEach(b => { b.classList.remove('bg-gray-900','text-white'); b.classList.add('bg-gray-100','text-gray-600'); });
        btn.classList.add('bg-gray-900','text-white');
        btn.classList.remove('bg-gray-100','text-gray-600');
        const filter = btn.dataset.filter;
        document.querySelectorAll('.order-card').forEach(card => {
            card.style.display = (filter === 'all' || card.dataset.status === filter) ? '' : 'none';
        });
    });
});

// ── Status workflow map ──
const NEXT_STATUS = {
    pending:   'confirmed',
    confirmed: 'preparing',
    preparing: 'ready',
    ready:     'completed',
};
const STATUS_LABELS = {
    confirmed: 'Confirmed',
    preparing: 'Preparing',
    ready:     'Ready',
    completed: 'Completed',
    cancelled: 'Cancelled',
};
const STATUS_COLORS = {
    confirmed: 'bg-blue-600',
    preparing: '',
    ready:     'bg-green-600',
    completed: 'bg-gray-900',
};

function updateOrder(id, newStatus, btn) {
    const card = btn.closest('.order-card');
    btn.disabled = true;
    btn.style.opacity = '0.5';

    const fd = new FormData();
    fd.append('action', 'update_status');
    fd.append('order_id', id);
    fd.append('status', newStatus);

    fetch('', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (!d.ok) return;
            // Update status badge instantly
            card.dataset.status = newStatus;
            const badge = card.querySelector('.status-badge');
            badge.className = 'status-badge status-' + newStatus;
            badge.textContent = STATUS_LABELS[newStatus] || newStatus;

            // Replace action buttons instantly
            const btnContainer = card.querySelector('.px-4.pb-4');
            const themeColor = '<?= $themeHex ?>';
            const sym = <?= json_encode($sym) ?>;

            if (newStatus === 'completed') {
                btnContainer.innerHTML = '<div class="flex items-center justify-between"><span class="text-xs text-gray-400">Done</span><button onclick="deleteOrder(' + id + ',this)" class="px-4 py-2 rounded-lg text-xs font-bold text-gray-400 hover:text-red-500 hover:bg-red-50 active:scale-95 transition-all">Delete</button></div>';
            } else if (NEXT_STATUS[newStatus]) {
                const next = NEXT_STATUS[newStatus];
                const allClasses = 'w-full py-3 rounded-xl text-sm font-bold text-white hover:opacity-90 active:scale-95 transition-all flex items-center justify-center gap-2 ' + (STATUS_COLORS[next] || '');
                const bgStyle = next === 'preparing' ? 'background:' + themeColor : '';
                btnContainer.innerHTML = '<button onclick="updateOrder(' + id + ',\'' + next + '\',this)" class="' + allClasses + '" style="' + bgStyle + '"><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>' + STATUS_LABELS[next] + '</button>';
            }
        });
}

function deleteOrder(id, btn) {
    if (!confirm('Delete this order?')) return;
    const card = btn.closest('.order-card');
    const fd = new FormData();
    fd.append('action', 'delete_order');
    fd.append('order_id', id);
    fetch('', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.ok) {
                card.style.transition = 'all .3s ease';
                card.style.opacity = '0';
                card.style.transform = 'translateX(50px)';
                setTimeout(() => card.remove(), 300);
            }
        });
}
</script>

</body>
</html>
