<?php declare(strict_types=1);

session_start();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/locales.php';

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
        'theme_color' => 'wine', 'country' => 'India', 'currency_code' => 'INR',
        'currency_symbol' => dm_currency_symbol('INR'), 'language' => 'en',
    ];
}

$rid = (int)$restaurant['id'];
$sym = dm_restaurant_currency_symbol($restaurant);
$symPrefix = dm_currency_prefix($sym);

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

$statusLabels = [
    'pending' => 'Pending', 'confirmed' => 'Confirmed', 'preparing' => 'Preparing',
    'ready' => 'Ready', 'completed' => 'Completed', 'cancelled' => 'Cancelled',
];
$orderTypeLabels = ['dine_in' => 'Dine-in', 'takeaway' => 'Takeaway', 'delivery' => 'Delivery'];
$paymentLabels = ['cash' => 'Cash', 'card' => 'Card', 'upi' => 'UPI'];

function dm_order_source_label(array $order): string {
    $map = ['pos' => 'POS', 'qr' => 'QR Menu', 'menu' => 'Online Menu', 'online' => 'Online', 'whatsapp' => 'WhatsApp', 'telegram' => 'Telegram', 'website' => 'Website'];
    $source = strtolower(trim((string)($order['source'] ?? 'pos')));
    if ($source === '') $source = 'pos';
    return $map[$source] ?? strtoupper($source);
}

function dm_order_date_label(string $datetime): array {
    $ts = strtotime($datetime) ?: time();
    $months = [1=>'janv.',2=>'févr.',3=>'mars',4=>'avr.',5=>'mai',6=>'juin',7=>'juil.',8=>'août',9=>'sept.',10=>'oct.',11=>'nov.',12=>'déc.'];
    return [date('j', $ts) . ' ' . $months[(int)date('n', $ts)], date('H:i', $ts)];
}

function dm_order_actions_html(int $orderId, string $status, string $themeHex): string {
    $cancelBtn = '<button type="button" onclick="updateOrder(' . $orderId . ',\'cancelled\',this)" class="py-3 rounded-xl text-sm font-bold bg-red-50 text-red-600 border border-red-200 hover:bg-red-100 active:scale-95 transition-all flex items-center justify-center gap-2"><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>Cancel</button>';
    if ($status === 'pending') {
        return '<div class="grid grid-cols-2 gap-2"><button type="button" onclick="updateOrder(' . $orderId . ',\'confirmed\',this)" class="py-3 rounded-xl text-sm font-bold bg-blue-600 text-white hover:bg-blue-700 active:scale-95 transition-all flex items-center justify-center gap-2"><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>Confirm</button>' . $cancelBtn . '</div>';
    }
    if ($status === 'confirmed') {
        return '<div class="space-y-2"><button type="button" onclick="updateOrder(' . $orderId . ',\'preparing\',this)" class="w-full py-3 rounded-xl text-sm font-bold text-white hover:opacity-90 active:scale-95 transition-all flex items-center justify-center gap-2" style="background:' . htmlspecialchars($themeHex, ENT_QUOTES, 'UTF-8') . '"><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>Start Preparing</button>' . $cancelBtn . '</div>';
    }
    if ($status === 'preparing') {
        return '<div class="space-y-2"><button type="button" onclick="updateOrder(' . $orderId . ',\'ready\',this)" class="w-full py-3 rounded-xl text-sm font-bold bg-green-600 text-white hover:bg-green-700 active:scale-95 transition-all flex items-center justify-center gap-2"><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>Mark Ready</button>' . $cancelBtn . '</div>';
    }
    if ($status === 'ready') {
        return '<div class="space-y-2"><button type="button" onclick="updateOrder(' . $orderId . ',\'completed\',this)" class="w-full py-3 rounded-xl text-sm font-bold bg-gray-900 text-white hover:bg-gray-800 active:scale-95 transition-all flex items-center justify-center gap-2"><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>Complete Order</button>' . $cancelBtn . '</div>';
    }
    $label = $status === 'cancelled' ? 'Cancelled' : 'Done';
    $labelClass = $status === 'cancelled' ? 'text-red-500' : 'text-gray-400';
    return '<div class="flex items-center justify-between"><span class="text-xs font-semibold ' . $labelClass . '">' . $label . '</span><button type="button" onclick="deleteOrder(' . $orderId . ',this)" class="px-4 py-2 rounded-lg text-xs font-bold text-gray-400 hover:text-red-500 hover:bg-red-50 active:scale-95 transition-all">Delete</button></div>';
}

$totalItems = (int)($db->fetchOne(
    'SELECT COUNT(*) AS cnt FROM menu_items WHERE restaurant_id = :rid', ['rid' => $rid]
)['cnt'] ?? 0);

// ── Handle status update ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['action'])) {
    header('Content-Type: application/json');
    if ($_POST['action'] === 'update_status') {
        $orderId = (int)($_POST['order_id'] ?? 0);
        $status = (string)($_POST['status'] ?? '');
        $allowed = ['pending','confirmed','preparing','ready','completed','cancelled'];
        if ($orderId > 0 && in_array($status, $allowed, true)) {
            $db->query('UPDATE orders SET status = :s WHERE id = :id AND restaurant_id = :rid',
                ['s' => $status, 'id' => $orderId, 'rid' => $rid]);
            echo json_encode([
                'ok' => true,
                'status' => $status,
                'label' => $statusLabels[$status] ?? ucfirst($status),
                'actions_html' => dm_order_actions_html($orderId, $status, $themeHex),
            ]);
        } else {
            http_response_code(400);
            echo json_encode(['ok' => false]);
        }
        exit;
    }
    if ($_POST['action'] === 'poll_orders') {
        $afterId = max(0, (int)($_POST['after_id'] ?? 0));
        $newRows = $db->fetchAll(
            'SELECT id, total, status, created_at FROM orders WHERE restaurant_id = :rid AND id > :aid ORDER BY id ASC',
            ['rid' => $rid, 'aid' => $afterId]
        );
        echo json_encode(['ok' => true, 'orders' => $newRows]);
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
$statusCounts = ['pending'=>0,'confirmed'=>0,'preparing'=>0,'ready'=>0,'completed'=>0,'cancelled'=>0];
$totalRevenue = 0;
$maxOrderId = 0;
$newOrderId = (int)($_GET['new_order'] ?? 0);
$newOrderFound = false;
foreach ($orders as $o) {
    $st = (string)$o['status'];
    if (isset($statusCounts[$st])) $statusCounts[$st]++;
    if ($st !== 'cancelled') $totalRevenue += (float)$o['total'];
    $oid = (int)$o['id'];
    if ($oid > $maxOrderId) $maxOrderId = $oid;
    if ($newOrderId > 0 && $oid === $newOrderId) $newOrderFound = true;
}
$ordersCount = count($orders);
$pendingCount = $statusCounts['pending'];
$completedCount = $statusCounts['completed'];
$cancelledCount = $statusCounts['cancelled'];
$activeCount = $ordersCount - $cancelledCount;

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
    <?php require __DIR__ . '/assets/skeleton_boot.php'; ?>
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
        .order-card{transition:opacity .22s ease,transform .22s ease,box-shadow .2s ease}
        .order-card:hover{box-shadow:0 4px 16px rgba(0,0,0,.06)}
        .order-card.order-leaving{opacity:0;transform:translateX(24px) scale(.98);pointer-events:none}
        .order-filter{background:#F3F4F6;color:#4B5563;transition:background .15s ease,color .15s ease,box-shadow .15s ease}
        .order-filter:hover{filter:brightness(.97)}
        .order-filter.is-active{background:#111827;color:#fff;box-shadow:0 2px 8px rgba(17,24,39,.18)}
        .order-filter[data-filter="pending"]:not(.is-active){background:#FEF3C7;color:#92400E}
        .order-filter[data-filter="confirmed"]:not(.is-active){background:#DBEAFE;color:#1E40AF}
        .order-filter[data-filter="preparing"]:not(.is-active){background:#FFEDD5;color:#C2410C}
        .order-filter[data-filter="ready"]:not(.is-active){background:#DCFCE7;color:#15803D}
        .order-filter[data-filter="completed"]:not(.is-active){background:#F3F4F6;color:#4B5563}
        .order-filter[data-filter="cancelled"]:not(.is-active){background:#FEE2E2;color:#B91C1C}
        .status-badge{font-size:10px;font-weight:700;padding:3px 8px;border-radius:9999px;text-transform:uppercase;letter-spacing:.5px}
        .status-pending{background:#FEF3C7;color:#92400E}
        .status-confirmed{background:#DBEAFE;color:#1E40AF}
        .status-preparing{background:#FEF3C7;color:#92400E}
        .status-ready{background:#065F46;color:#FFFFFF}
        .status-completed{background:#F3F4F6;color:#6B7280}
        .status-cancelled{background:#FEE2E2;color:#991B1B}
        .order-card{animation:cardIn .3s ease}
        .order-card.is-new{border-color:#F87171;box-shadow:0 0 0 3px rgba(239,68,68,.18),0 10px 28px rgba(239,68,68,.12)}
        .new-order-notice{animation:newOrderPulse 1.4s ease-in-out infinite}
        @keyframes cardIn{from{opacity:0;transform:translateY(12px)}to{opacity:1;transform:translateY(0)}}
        @keyframes newOrderPulse{0%,100%{box-shadow:0 12px 32px rgba(220,38,38,.35)}50%{box-shadow:0 12px 44px rgba(220,38,38,.65)}}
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
                    <?php if ($item['label'] === 'Orders'): ?>
                        <span id="orders-nav-count-mobile" class="ml-auto inline-flex min-w-[22px] items-center justify-center rounded-full bg-red-500 px-1.5 py-0.5 text-[10px] font-bold leading-none text-white" title="Total orders"><?= $ordersCount ?></span>
                    <?php endif; ?>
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
                    <h1 class="text-base sm:text-lg font-bold text-gray-900 flex items-center gap-2">Orders <span id="orders-counter" class="inline-flex min-w-[24px] items-center justify-center rounded-full bg-red-500 px-2 py-0.5 text-[11px] font-bold leading-none text-white" title="Total orders"><?= $ordersCount ?></span></h1>
                    <p class="text-[11px] sm:text-xs text-gray-500"><?= htmlspecialchars($restaurant['name'], ENT_QUOTES, 'UTF-8') ?> · <?= count($orders) ?> orders</p>
                </div>
            </div>
        </div>

        <?php if ($newOrderFound): ?>
            <div id="new-order-notice" class="new-order-notice fixed top-4 left-1/2 -translate-x-1/2 z-[70] flex w-[calc(100%-2rem)] max-w-md items-start gap-3 rounded-2xl bg-red-600 px-4 py-3.5 text-white shadow-2xl" role="alert">
                <span class="mt-0.5 flex h-8 w-8 flex-none items-center justify-center rounded-full bg-white/20">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h11zm0 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                </span>
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-bold">New order #<?= $newOrderId ?> received</p>
                    <p class="mt-0.5 text-xs text-red-100">A new order is waiting in Orders. Please confirm it.</p>
                </div>
                <button type="button" onclick="dismissNewOrderNotice()" aria-label="Dismiss notification" class="flex-none rounded-lg p-1 text-red-100 hover:bg-white/15 hover:text-white transition">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
        <?php endif; ?>

        <!-- Scrollable content -->
        <div class="flex-1 overflow-y-auto">

            <!-- Stats -->
            <div class="px-4 sm:px-6 lg:px-8 py-5 grid grid-cols-2 sm:grid-cols-4 gap-3 sm:gap-4">
                <div class="bg-white rounded-2xl border border-gray-100 p-4 text-center shadow-sm">
                    <p class="text-2xl font-extrabold text-gray-900" data-stat="total"><?= $ordersCount ?></p>
                    <p class="text-[11px] text-gray-500 mt-0.5">Total orders</p>
                </div>
                <div class="bg-white rounded-2xl border border-gray-100 p-4 text-center shadow-sm">
                    <p class="text-2xl font-extrabold" style="color:<?= $themeHex ?>" data-stat="pending"><?= $pendingCount ?></p>
                    <p class="text-[11px] text-gray-500 mt-0.5">Pending</p>
                </div>
                <div class="bg-white rounded-2xl border border-gray-100 p-4 text-center shadow-sm">
                    <p class="text-2xl font-extrabold text-green-600" data-stat="completed"><?= $completedCount ?></p>
                    <p class="text-[11px] text-gray-500 mt-0.5">Completed</p>
                </div>
                <div class="bg-white rounded-2xl border border-gray-100 p-4 text-center shadow-sm">
                    <p class="text-2xl font-extrabold text-gray-900" data-stat="revenue"><?= htmlspecialchars(dm_money($totalRevenue, $restaurant), ENT_QUOTES, 'UTF-8') ?></p>
                    <p class="text-[11px] text-gray-500 mt-0.5">Revenue</p>
                </div>
            </div>

            <!-- Filter tabs -->
            <div class="px-4 sm:px-6 lg:px-8 mb-4">
                <div class="flex gap-1.5 sm:gap-2 overflow-x-auto hide-scroll pb-1 -mx-4 px-4 sm:mx-0 sm:px-0">
                    <button class="order-filter is-active px-3.5 sm:px-5 py-2 sm:py-2.5 rounded-full text-[11px] sm:text-xs font-bold whitespace-nowrap flex-shrink-0" data-filter="active">Active (<span data-filter-count="active"><?= $activeCount ?></span>)</button>
                    <button class="order-filter px-3.5 sm:px-5 py-2 sm:py-2.5 rounded-full text-[11px] sm:text-xs font-bold whitespace-nowrap flex-shrink-0" data-filter="pending">Pending (<span data-filter-count="pending"><?= $pendingCount ?></span>)</button>
                    <button class="order-filter px-3.5 sm:px-5 py-2 sm:py-2.5 rounded-full text-[11px] sm:text-xs font-bold whitespace-nowrap flex-shrink-0" data-filter="confirmed">Confirmed (<span data-filter-count="confirmed"><?= $statusCounts['confirmed'] ?></span>)</button>
                    <button class="order-filter px-3.5 sm:px-5 py-2 sm:py-2.5 rounded-full text-[11px] sm:text-xs font-bold whitespace-nowrap flex-shrink-0" data-filter="preparing">Preparing (<span data-filter-count="preparing"><?= $statusCounts['preparing'] ?></span>)</button>
                    <button class="order-filter px-3.5 sm:px-5 py-2 sm:py-2.5 rounded-full text-[11px] sm:text-xs font-bold whitespace-nowrap flex-shrink-0" data-filter="ready">Ready (<span data-filter-count="ready"><?= $statusCounts['ready'] ?></span>)</button>
                    <button class="order-filter px-3.5 sm:px-5 py-2 sm:py-2.5 rounded-full text-[11px] sm:text-xs font-bold whitespace-nowrap flex-shrink-0" data-filter="completed">Completed (<span data-filter-count="completed"><?= $completedCount ?></span>)</button>
                    <button class="order-filter px-3.5 sm:px-5 py-2 sm:py-2.5 rounded-full text-[11px] sm:text-xs font-bold whitespace-nowrap flex-shrink-0" data-filter="cancelled">Cancelled (<span data-filter-count="cancelled"><?= $cancelledCount ?></span>)</button>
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
                            [$date, $time] = dm_order_date_label((string)$order['created_at']);
                            $statusClass = (string)$order['status'];
                            $statusLabel = $statusLabels[$statusClass] ?? ucfirst($statusClass);
                            $orderType = (string)($order['order_type'] ?? 'dine_in');
                            $paymentMethod = (string)($order['payment_method'] ?? 'cash');
                            $sourceLabel = dm_order_source_label($order);
                            $isNewOrder = $newOrderFound && (int)$order['id'] === $newOrderId;
                        ?>
                            <div class="order-card bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden<?= $isNewOrder ? ' is-new' : '' ?>" data-status="<?= htmlspecialchars($statusClass, ENT_QUOTES, 'UTF-8') ?>" data-id="<?= (int)$order['id'] ?>" data-total="<?= htmlspecialchars((string)(float)$order['total'], ENT_QUOTES, 'UTF-8') ?>">
                                <!-- Top bar: ID + status + total -->
                                <div class="flex items-center justify-between gap-3 px-4 py-3 border-b border-gray-50">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="text-sm font-extrabold text-gray-900">#<?= (int)$order['id'] ?></span>
                                        <span class="status-badge status-<?= htmlspecialchars($statusClass, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8') ?></span>
                                    </div>
                                    <span class="text-base font-extrabold flex-none" style="color:<?= $themeHex ?>"><?= htmlspecialchars(dm_money($order['total'], $restaurant), ENT_QUOTES, 'UTF-8') ?></span>
                                </div>

                                <!-- Meta + items -->
                                <div class="px-4 py-3">
                                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1.5 mb-3 text-[11px] text-gray-500">
                                        <span class="inline-flex items-center gap-1 rounded-full bg-gray-100 px-2 py-0.5 text-[10px] font-bold text-gray-700">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17.25v1.007a3 3 0 01-.879 2.122L7.5 21h9l-.621-.621A3 3 0 0115 18.257V17.25m6-12V15a2.25 2.25 0 01-2.25 2.25H5.25A2.25 2.25 0 013 15V5.25A2.25 2.25 0 015.25 3h13.5A2.25 2.25 0 0121 5.25z"/></svg>
                                            Via <?= htmlspecialchars($sourceLabel, ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                        <span class="inline-flex items-center rounded-full bg-gray-50 px-2 py-0.5 font-semibold text-gray-600"><?= htmlspecialchars($orderTypeLabels[$orderType] ?? 'Dine-in', ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars($paymentLabels[$paymentMethod] ?? 'Cash', ENT_QUOTES, 'UTF-8') ?></span>
                                        <span class="inline-flex items-center gap-1 text-gray-400">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                            <?= htmlspecialchars($date . ', ' . $time, ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                        <?php if (!empty($order['table_number'])): ?>
                                            <span class="inline-flex items-center rounded-full bg-gray-50 px-2 py-0.5 font-semibold text-gray-600">Table <?= (int)$order['table_number'] ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="space-y-1.5">
                                        <?php foreach ($items as $item): ?>
                                            <div class="flex items-center justify-between">
                                                <span class="text-sm text-gray-700">
                                                    <span class="font-bold"><?= (int)($item['qty'] ?? 1) ?>x</span>
                                                    <?= htmlspecialchars($item['name'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                                                </span>
                                                <span class="text-sm font-bold text-gray-900"><?= htmlspecialchars(dm_money((float)($item['price'] ?? 0) * (int)($item['qty'] ?? 1), $restaurant), ENT_QUOTES, 'UTF-8') ?></span>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>

                                <!-- BIG action buttons -->
                                <div class="px-4 pb-4">
                                    <?= dm_order_actions_html((int)$order['id'], $statusClass, $themeHex) ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div id="filter-empty" class="flex-col items-center justify-center py-16 text-center" style="display:none">
                        <p class="text-sm font-bold text-gray-400">No orders in this filter</p>
                        <p id="filter-empty-sub" class="text-xs text-gray-300 mt-1"></p>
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

// ── Filter state & helpers ──
const VALID_FILTERS = ['active','pending','confirmed','preparing','ready','completed','cancelled'];
const STATUS_LABELS = {
    pending:   'Pending',
    confirmed: 'Confirmed',
    preparing: 'Preparing',
    ready:     'Ready',
    completed: 'Completed',
    cancelled: 'Cancelled',
};
const CURRENCY_PREFIX = <?= json_encode($symPrefix) ?>;
const urlFilter = new URLSearchParams(window.location.search).get('filter');
let activeFilter = VALID_FILTERS.includes(urlFilter) ? urlFilter : 'active';

function matchesFilter(card, filter) {
    const status = card.dataset.status || 'pending';
    return filter === 'active' ? status !== 'cancelled' : status === filter;
}

function computeCounts() {
    const counts = { total: 0, active: 0, pending: 0, confirmed: 0, preparing: 0, ready: 0, completed: 0, cancelled: 0 };
    document.querySelectorAll('.order-card').forEach(card => {
        const status = card.dataset.status || 'pending';
        counts.total++;
        if (status !== 'cancelled') counts.active++;
        if (Object.prototype.hasOwnProperty.call(counts, status)) counts[status]++;
    });
    return counts;
}

function updateCountsUI() {
    const counts = computeCounts();
    document.querySelectorAll('[data-filter-count]').forEach(el => {
        const key = el.dataset.filterCount;
        if (key in counts) el.textContent = String(counts[key]);
    });
    ['orders-nav-count', 'orders-nav-count-mobile', 'orders-counter'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.textContent = String(counts.total);
    });
    const totalEl = document.querySelector('[data-stat="total"]');
    const pendingEl = document.querySelector('[data-stat="pending"]');
    const completedEl = document.querySelector('[data-stat="completed"]');
    if (totalEl) totalEl.textContent = String(counts.total);
    if (pendingEl) pendingEl.textContent = String(counts.pending);
    if (completedEl) completedEl.textContent = String(counts.completed);
    let revenue = 0;
    document.querySelectorAll('.order-card').forEach(card => {
        if ((card.dataset.status || 'pending') !== 'cancelled') revenue += parseFloat(card.dataset.total || '0');
    });
    const revenueEl = document.querySelector('[data-stat="revenue"]');
    if (revenueEl) revenueEl.textContent = CURRENCY_PREFIX + Math.round(revenue).toLocaleString('en-US');
}

function applyFilter(filter, updateUrl = false) {
    if (!VALID_FILTERS.includes(filter)) filter = 'active';
    activeFilter = filter;
    document.querySelectorAll('.order-filter').forEach(btn => {
        btn.classList.toggle('is-active', btn.dataset.filter === filter);
    });
    const cards = Array.from(document.querySelectorAll('.order-card'));
    let visible = 0;
    cards.forEach(card => {
        const show = matchesFilter(card, filter);
        card.style.display = show ? '' : 'none';
        if (show) visible++;
    });
    const empty = document.getElementById('filter-empty');
    const emptySub = document.getElementById('filter-empty-sub');
    if (empty) {
        if (cards.length > 0 && visible === 0) {
            empty.style.display = 'flex';
            if (emptySub) emptySub.textContent = filter === 'active'
                ? 'Cancelled orders are available in the Cancelled tab.'
                : 'Try another filter above.';
        } else {
            empty.style.display = 'none';
        }
    }
    if (updateUrl) {
        const url = new URL(window.location.href);
        if (filter === 'active') url.searchParams.delete('filter');
        else url.searchParams.set('filter', filter);
        window.history.replaceState({}, '', url.pathname + url.search + url.hash);
    }
}

document.querySelectorAll('.order-filter').forEach(btn => {
    btn.addEventListener('click', () => { applyFilter(btn.dataset.filter, true); });
});

function updateOrder(id, newStatus, btn) {
    const card = btn.closest('.order-card');
    if (!card) return;
    btn.disabled = true;
    btn.style.opacity = '0.6';

    const fd = new FormData();
    fd.append('action', 'update_status');
    fd.append('order_id', id);
    fd.append('status', newStatus);

    fetch('', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (!d || !d.ok) {
                btn.disabled = false;
                btn.style.opacity = '1';
                return;
            }
            card.dataset.status = newStatus;
            const badge = card.querySelector('.status-badge');
            if (badge) {
                badge.className = 'status-badge status-' + newStatus;
                badge.textContent = STATUS_LABELS[newStatus] || newStatus;
            }
            const btnContainer = card.querySelector('.px-4.pb-4');
            if (btnContainer && typeof d.actions_html === 'string') {
                btnContainer.innerHTML = d.actions_html;
            }
            updateCountsUI();

            if (!matchesFilter(card, activeFilter)) {
                card.classList.add('order-leaving');
                setTimeout(() => {
                    card.classList.remove('order-leaving');
                    if (!matchesFilter(card, activeFilter)) card.style.display = 'none';
                    applyFilter(activeFilter);
                }, 220);
            }
        })
        .catch(() => {
            btn.disabled = false;
            btn.style.opacity = '1';
        });
}

function deleteOrder(id, btn) {
    if (!confirm('Delete this order?')) return;
    const card = btn.closest('.order-card');
    if (!card) return;
    const fd = new FormData();
    fd.append('action', 'delete_order');
    fd.append('order_id', id);
    fetch('', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d && d.ok) {
                card.classList.add('order-leaving');
                setTimeout(() => {
                    card.remove();
                    updateCountsUI();
                    applyFilter(activeFilter);
                }, 220);
            }
        });
}

applyFilter(activeFilter);

// ── New order notification + live poll ──
const ORDERS_MAX_ID = <?= (int)$maxOrderId ?>;
let lastSeenOrderId = ORDERS_MAX_ID;
let orderPollBusy = false;

function dismissNewOrderNotice() {
    const notice = document.getElementById('new-order-notice');
    if (notice) notice.remove();
    const card = document.querySelector('.order-card.is-new');
    if (card) card.classList.remove('is-new');
    const url = new URL(window.location.href);
    if (url.searchParams.has('new_order')) {
        url.searchParams.delete('new_order');
        window.history.replaceState({}, '', url.pathname + url.search + url.hash);
    }
}

async function pollNewOrders() {
    if (orderPollBusy || document.hidden) return;
    orderPollBusy = true;
    try {
        const fd = new FormData();
        fd.append('action', 'poll_orders');
        fd.append('after_id', String(lastSeenOrderId));
        const res = await fetch('', { method: 'POST', body: fd });
        const d = await res.json();
        if (d && d.ok && Array.isArray(d.orders) && d.orders.length) {
            const latest = d.orders[d.orders.length - 1];
            const latestId = Number(latest.id) || lastSeenOrderId;
            lastSeenOrderId = Math.max(lastSeenOrderId, latestId);
            const url = new URL(window.location.href);
            url.searchParams.set('new_order', String(latestId));
            window.location.href = url.toString();
            return;
        }
    } catch (err) {}
    orderPollBusy = false;
}

<?php if ($newOrderFound): ?>
setTimeout(() => {
    if (document.getElementById('new-order-notice')) dismissNewOrderNotice();
}, 20000);
<?php endif; ?>

setInterval(pollNewOrders, 5000);
document.addEventListener('visibilitychange', () => {
    if (!document.hidden) pollNewOrders();
});
</script>

</body>
</html>
