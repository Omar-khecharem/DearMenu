<?php declare(strict_types=1);

/**
 * DearMenu – QR Code Management
 * PHP 8.2 + PDO + Tailwind CSS 3.x + qrcode.js
 */

session_start();

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/locales.php';

// ── Auth gate ──────────────────────────────────────────
if (empty($_SESSION['user_id'])) {
    header('Location: /login');
    exit;
}

$db = Database::getInstance();

// ── Fetch restaurant ───────────────────────────────────
$restaurant = $db->fetchOne(
    'SELECT * FROM restaurants WHERE user_id = :uid LIMIT 1',
    ['uid' => (int)$_SESSION['user_id']]
);

if (!$restaurant) {
    $restaurant = [
        'id'              => 1,
        'name'            => 'Starbucks India',
        'slug'            => 'starbucks-india',
        'address'         => 'Phoenix Marketcity, Kurla, Mumbai',
        'place_type'      => 'cafe',
        'theme_color'     => 'wine',
        'country'         => 'India',
        'currency_code'   => 'INR',
        'currency_symbol' => dm_currency_symbol('INR'),
        'language'        => 'en',
    ];
}

// ── Fetch tables ────────────────────────────────────────
$tables = $db->fetchAll(
    'SELECT * FROM tables WHERE restaurant_id = :rid ORDER BY table_number ASC',
    ['rid' => $restaurant['id']]
);
$tableCount = count($tables);
if ($tableCount === 0) $tableCount = 8;

// ── Fetch stats ────────────────────────────────────────
$totalItems = (int)($db->fetchOne(
    'SELECT COUNT(*) AS cnt FROM menu_items WHERE restaurant_id = :rid',
    ['rid' => $restaurant['id']]
)['cnt'] ?? 0);
if ($totalItems === 0) $totalItems = 42;

$langCount = count(dm_languages());
$ordersCount = (int)($db->fetchOne(
    'SELECT COUNT(*) AS cnt FROM orders WHERE restaurant_id = :rid',
    ['rid' => $restaurant['id']]
)['cnt'] ?? 0);

// ── Theme color mapping ────────────────────────────────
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

// ── Handle POST (logo upload) ─────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $csrfToken = $_POST['_token'] ?? '';
    if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        http_response_code(419);
        echo json_encode(['ok' => false, 'err' => 'CSRF token mismatch']);
        exit;
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'upload_logo' && isset($_FILES['logo']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['logo'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg','jpeg','png','webp','gif'];
        if (in_array($ext, $allowed) && $file['size'] <= 2*1024*1024) {
            $dir = __DIR__ . '/uploads/logo/';
            if (!is_dir($dir)) mkdir($dir, 0755, true);
            $fname = 'logo_' . $restaurant['id'] . '_' . time() . '.' . $ext;
            move_uploaded_file($file['tmp_name'], $dir . $fname);
            $url = 'uploads/logo/' . $fname;
            $db->execute('UPDATE restaurants SET logo_url=:u WHERE id=:r', ['u' => $url, 'r' => $restaurant['id']]);
            echo json_encode(['ok' => true, 'url' => $url]);
        } else {
            echo json_encode(['ok' => false, 'err' => 'Invalid file format or size. Use JPG/PNG/WebP, max 2 MB.']);
        }
        exit;
    }

    echo json_encode(['ok' => false, 'err' => 'Invalid action.']);
    exit;
}

// ── Dynamic base URL (works on localhost + production) ──
$proto = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost:8000';
$baseUrl = $proto . '://' . $host . '/' . $restaurant['slug'];

$activeNav = 'QR Code';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>DearMenu – QR Codes</title>
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <?php require __DIR__ . '/assets/skeleton_boot.php'; ?>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        html, body { height: 100%; overflow: hidden; }
        .nav-item.active { background: #F3F4F6; color: #111827; font-weight: 600; }
        #main-qr canvas, #main-qr img { image-rendering: pixelated; }
        #main-qr canvas, #main-qr img { transition: border-radius .3s ease; }
        .qr-logo-overlay { position:absolute; top:50%; left:50%; transform:translate(-50%,-50%); border-radius:6px; overflow:hidden; background:#fff; box-shadow:0 1px 4px rgba(0,0,0,.1); display:flex; align-items:center; justify-content:center; }
        .qr-logo-overlay img { width:100%; height:100%; object-fit:contain; }
        .toast { transform: translateY(100%); opacity: 0; transition: all .3s cubic-bezier(.4,0,.2,1); }
        .toast.show { transform: translateY(0); opacity: 1; }
        .sidebar-overlay{opacity:0;pointer-events:none;transition:opacity .3s}
        .sidebar-overlay.open{opacity:1;pointer-events:auto}
        .sidebar-mobile{transform:translateX(-100%);transition:transform .3s cubic-bezier(.4,0,.2,1)}
        .sidebar-mobile.open{transform:translateX(0)}
        .hide-scroll::-webkit-scrollbar{width:0} .hide-scroll{-ms-overflow-style:none;scrollbar-width:none}
        .qr-card { transition: all .2s ease; }
        .qr-card:hover { transform: translateY(-2px); box-shadow: 0 8px 25px rgba(0,0,0,.08); }
        .table-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(140px, 1fr)); gap: 1rem; }
        @media (max-width: 640px) { .table-grid { grid-template-columns: repeat(2, 1fr); } }
    </style>
</head>
<body class="bg-gray-50" style="--theme:<?= $themeHex ?>">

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
                        <?= strtoupper(mb_substr($restaurant['name'], 0, 1, 'UTF-8')) ?>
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

    <!-- ═══ MAIN ═══ -->
    <main class="flex-1 flex flex-col h-screen overflow-hidden">

        <!-- Header -->
        <div class="bg-white border-b border-gray-200 px-4 sm:px-6 lg:px-8 py-3 sm:py-4 flex items-center justify-between flex-shrink-0 h-14 sm:h-16">
            <div class="flex items-center gap-3">
                <button onclick="toggleSidebar()" class="lg:hidden p-2 -ml-2 rounded-lg hover:bg-gray-100">
                    <svg class="w-5 h-5 text-gray-700" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
                <div>
                    <h1 class="text-base sm:text-lg font-bold text-gray-900">QR Codes</h1>
                    <p class="text-[11px] sm:text-xs text-gray-500"><?= htmlspecialchars($restaurant['name'], ENT_QUOTES, 'UTF-8') ?> · <?= $placeLabel ?></p>
                </div>
            </div>
            <div class="flex items-center gap-2 sm:gap-3">
                <button id="btn-download" class="inline-flex items-center gap-2 bg-gray-900 text-white text-xs sm:text-sm font-semibold rounded-lg px-3 sm:px-4 py-2 sm:py-2.5 hover:bg-gray-800 transition">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 0 0 3 3h10a3 3 0 0 0 3-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                    <span class="hidden sm:inline">Download PNG</span>
                </button>
                <button id="btn-copy" class="inline-flex items-center gap-2 border border-gray-300 text-gray-700 text-xs sm:text-sm font-medium rounded-lg px-3 sm:px-4 py-2 sm:py-2.5 hover:bg-gray-50 transition">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13.828 10.172a4 4 0 0 0-5.656 0l-4 4a4 4 0 1 0 5.656 5.656l1.102-1.101m-.758-4.899a4 4 0 0 0 5.656 0l4-4a4 4 0 0 0-5.656-5.656l-1.1 1.1"/></svg>
                    <span class="hidden sm:inline">Copy link</span>
                </button>
            </div>
        </div>

        <!-- Scrollable content -->
        <div class="flex-1 overflow-y-auto">

            <!-- ── Top Section: QR + Customize ── -->
            <div class="px-4 sm:px-6 lg:px-8 py-6 grid grid-cols-1 lg:grid-cols-5 gap-6">

                <!-- LEFT: QR Preview -->
                <div class="lg:col-span-3">
                    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6 sm:p-8 flex flex-col items-center">
                        <div id="main-qr" class="bg-white p-5 rounded-2xl shadow-[0_2px_12px_rgba(0,0,0,.04)] border border-gray-100 inline-block"></div>
                        <h3 class="mt-5 text-sm font-bold text-gray-900"><?= htmlspecialchars($restaurant['name'], ENT_QUOTES, 'UTF-8') ?></h3>
                        <p class="mt-1 text-xs text-gray-400 font-mono" id="qr-url-display"><?= $baseUrl ?></p>
                        <div class="flex items-center gap-2 mt-4">
                            <span class="px-3 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider" style="background:<?= $themeHex ?>12; color:<?= $themeHex ?>"><?= $placeLabel ?></span>
                            <span class="px-3 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider bg-gray-100 text-gray-600"><?= $totalItems ?> items</span>
                        </div>
                    </div>
                </div>

                <!-- RIGHT: Customize + Stats -->
                <div class="lg:col-span-2 space-y-4">
                    <!-- Customize -->
                    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
                        <h3 class="text-sm font-bold text-gray-900 mb-4">Customize</h3>

                        <div class="flex items-center justify-between py-3 border-b border-gray-50">
                            <span class="text-sm text-gray-700">Add restaurant logo</span>
                            <label class="inline-flex items-center gap-1.5 bg-gray-900 text-white text-[10px] font-bold px-2.5 py-1 rounded-full uppercase tracking-wider cursor-pointer hover:bg-gray-800 transition">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                                <span id="logo-btn-text">Add</span>
                                <input type="file" id="logo-input" accept="image/*" class="hidden" onchange="handleLogoUpload(this)">
                            </label>
                            <button id="logo-remove-btn" class="hidden text-[10px] text-red-500 font-semibold hover:text-red-600 transition" onclick="removeLogo()">Remove</button>
                        </div>

                        <div class="flex items-center justify-between py-3 border-b border-gray-50">
                            <span class="text-sm text-gray-700">Match menu color</span>
                            <div class="flex items-center gap-2">
                                <span class="w-5 h-5 rounded-full border border-gray-200 shadow-inner" style="background-color:<?= $themeHex ?>"></span>
                                <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                            </div>
                        </div>

                        <div class="flex items-center justify-between py-3">
                            <span class="text-sm text-gray-700">Frame style</span>
                            <div class="relative">
                                <select id="frame-style" class="appearance-none bg-gray-50 border border-gray-200 rounded-lg px-3 py-1.5 text-sm text-gray-700 pr-8 focus:outline-none focus:ring-2 focus:ring-gray-900 cursor-pointer">
                                    <option value="rounded" selected>Rounded</option>
                                    <option value="square">Square</option>
                                </select>
                                <svg class="absolute right-2 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400 pointer-events-none" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                            </div>
                        </div>
                    </div>

                    <!-- Stats -->
                    <div class="grid grid-cols-2 gap-4">
                        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5 text-center">
                            <div class="w-10 h-10 rounded-xl mx-auto mb-2 flex items-center justify-center" style="background:<?= $themeHex ?>10">
                                <svg class="w-5 h-5" style="color:<?= $themeHex ?>" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h7"/></svg>
                            </div>
                            <p class="text-2xl font-extrabold text-gray-900"><?= $totalItems ?></p>
                            <p class="text-[11px] text-gray-500 mt-0.5">menu items</p>
                        </div>
                        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5 text-center">
                            <div class="w-10 h-10 rounded-xl mx-auto mb-2 flex items-center justify-center" style="background:<?= $themeHex ?>10">
                                <svg class="w-5 h-5" style="color:<?= $themeHex ?>" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 5h12M9 3v2m1.048 9.5A18.022 18.022 0 016.412 9m6.088 9h7M11 21l5-10 5 10M12.751 5C11.783 10.77 8.07 15.61 3 18.129"/></svg>
                            </div>
                            <p class="text-2xl font-extrabold text-gray-900"><?= $langCount ?></p>
                            <p class="text-[11px] text-gray-500 mt-0.5">languages</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ── Table QR Codes ── -->
            <div class="px-4 sm:px-6 lg:px-8 pb-10">
                <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
                    <div class="flex items-center justify-between mb-5">
                        <div>
                            <h2 class="text-base font-bold text-gray-900">Table QR codes</h2>
                            <p class="text-sm text-gray-500 mt-1">Each opens the menu with the table number pre-filled.</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <button id="table-minus" class="w-8 h-8 rounded-lg border border-gray-300 flex items-center justify-center text-gray-600 hover:bg-gray-50 transition text-lg font-medium">&minus;</button>
                            <span class="text-sm font-bold text-gray-900 min-w-[4rem] text-center" id="table-count-label"><?= $tableCount ?> tables</span>
                            <button id="table-plus" class="w-8 h-8 rounded-lg border border-gray-300 flex items-center justify-center text-gray-600 hover:bg-gray-50 transition text-lg font-medium">+</button>
                        </div>
                    </div>

                    <!-- Grid (no x-axis scroll) -->
                    <div id="table-grid" class="table-grid"></div>
                </div>
            </div>

        </div><!-- /scrollable content -->
    </main>

    <!-- Toast -->
    <div id="toast" class="toast fixed bottom-6 left-1/2 -translate-x-1/2 z-50 bg-gray-900 text-white text-sm font-medium px-5 py-3 rounded-xl shadow-lg flex items-center gap-2 pointer-events-none">
        <svg class="w-4 h-4 text-green-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
        <span id="toast-msg">Link copied!</span>
    </div>

<script>
(() => {
    'use strict';

    const SLUG      = <?= json_encode($restaurant['slug']) ?>;
    const NAME      = <?= json_encode($restaurant['name']) ?>;
    const THEME     = <?= json_encode($themeHex) ?>;
    const BASE_URL  = <?= json_encode($baseUrl) ?>;
    const TOTAL     = <?= json_encode($tableCount) ?>;
    const CSRF      = <?= json_encode($_SESSION['csrf_token'] ?? '') ?>;

    let tableCount = TOTAL;
    let currentLogoUrl = <?= json_encode($restaurant['logo_url'] ?? '') ?>;
    let currentFrame = 'rounded';

    const mainQrEl    = document.getElementById('main-qr');
    const frameStyle  = document.getElementById('frame-style');
    const tableGrid   = document.getElementById('table-grid');
    const countLabel  = document.getElementById('table-count-label');
    const btnMinus    = document.getElementById('table-minus');
    const btnPlus     = document.getElementById('table-plus');
    const btnDownload = document.getElementById('btn-download');
    const btnCopy     = document.getElementById('btn-copy');
    const toast       = document.getElementById('toast');
    const toastMsg    = document.getElementById('toast-msg');

    let mainQRInstance = null;
    const tableQRMap   = {};

    function applyFrameStyle(canvas, img, style) {
        const radius = style === 'rounded' ? '16px' : style === 'circle' ? '50%' : '0';
        if (canvas) canvas.style.borderRadius = radius;
        if (img) img.style.borderRadius = radius;
    }

    function renderMainQR() {
        mainQrEl.innerHTML = '';
        mainQRInstance = new QRCode(mainQrEl, {
            text: BASE_URL,
            width: 200,
            height: 200,
            colorDark: THEME,
            colorLight: '#FFFFFF',
            correctLevel: QRCode.CorrectLevel.H,
        });
        setTimeout(() => {
            const canvas = mainQrEl.querySelector('canvas');
            const img = mainQrEl.querySelector('img');
            applyFrameStyle(canvas, img, currentFrame);
            if (currentLogoUrl) addLogoOverlay();
        }, 100);
    }

    function addLogoOverlay() {
        const existing = mainQrEl.querySelector('.qr-logo-overlay');
        if (existing) existing.remove();
        if (!currentLogoUrl) return;
        const overlay = document.createElement('div');
        overlay.className = 'qr-logo-overlay';
        overlay.style.width = '44px';
        overlay.style.height = '44px';
        overlay.innerHTML = `<img src="${currentLogoUrl}" alt="Logo">`;
        mainQrEl.style.position = 'relative';
        mainQrEl.appendChild(overlay);
    }

    function renderTableQRs() {
        tableGrid.innerHTML = '';
        for (let i = 1; i <= tableCount; i++) {
            const card = document.createElement('div');
            card.className = 'qr-card bg-white rounded-xl border border-gray-100 p-3 flex flex-col items-center';

            const qrWrap = document.createElement('div');
            qrWrap.className = 'bg-gray-50 rounded-lg p-2 flex items-center justify-center w-full aspect-square';
            const qrInner = document.createElement('div');
            qrWrap.appendChild(qrInner);
            card.appendChild(qrWrap);

            const label = document.createElement('p');
            label.className = 'text-[11px] font-bold text-gray-900 mt-2';
            label.textContent = 'Table ' + i;
            card.appendChild(label);

            const btn = document.createElement('button');
            btn.className = 'w-full text-[10px] py-1.5 mt-1.5 rounded-lg font-semibold transition border';
            btn.style.color = THEME;
            btn.style.borderColor = THEME + '30';
            btn.textContent = 'Preview';
            btn.addEventListener('click', () => window.open(BASE_URL + '?table=' + i, '_blank'));
            card.appendChild(btn);

            tableGrid.appendChild(card);

            const qr = new QRCode(qrInner, {
                text: BASE_URL + '?table=' + i,
                width: 120,
                height: 120,
                colorDark: THEME,
                colorLight: '#FFFFFF',
                correctLevel: QRCode.CorrectLevel.M,
            });
            tableQRMap[i] = qr;
        }
    }

    // ── Frame style change ──
    frameStyle.addEventListener('change', () => {
        currentFrame = frameStyle.value;
        const canvas = mainQrEl.querySelector('canvas');
        const img = mainQrEl.querySelector('img');
        applyFrameStyle(canvas, img, currentFrame);
    });

    // ── Table count ──
    btnMinus.addEventListener('click', () => {
        if (tableCount > 1) { tableCount--; countLabel.textContent = tableCount + ' tables'; renderTableQRs(); }
    });
    btnPlus.addEventListener('click', () => {
        if (tableCount < 50) { tableCount++; countLabel.textContent = tableCount + ' tables'; renderTableQRs(); }
    });

    // ── Download ──
    btnDownload.addEventListener('click', () => {
        setTimeout(() => {
            const canvas = mainQrEl.querySelector('canvas');
            const img = mainQrEl.querySelector('img');
            if (canvas) {
                const link = document.createElement('a');
                link.download = SLUG + '-qr.png';
                link.href = canvas.toDataURL('image/png');
                link.click();
            } else if (img) {
                const link = document.createElement('a');
                link.download = SLUG + '-qr.png';
                link.href = img.src;
                link.click();
            }
            showToast('QR code downloaded!');
        }, 200);
    });

    // ── Copy link ──
    btnCopy.addEventListener('click', () => {
        navigator.clipboard.writeText(BASE_URL).then(() => {
            showToast('Link copied to clipboard!');
        }).catch(() => {
            const tmp = document.createElement('textarea');
            tmp.value = BASE_URL;
            document.body.appendChild(tmp);
            tmp.select();
            document.execCommand('copy');
            document.body.removeChild(tmp);
            showToast('Link copied!');
        });
    });

    let toastTimer;
    function showToast(msg) {
        clearTimeout(toastTimer);
        toastMsg.textContent = msg;
        toast.classList.add('show');
        toastTimer = setTimeout(() => toast.classList.remove('show'), 2500);
    }

    // ── Logo upload (global for onclick) ──
    window.handleLogoUpload = async function(input) {
        const file = input.files[0];
        if (!file) return;
        const allowed = ['jpg','jpeg','png','webp','gif'];
        const ext = file.name.split('.').pop().toLowerCase();
        if (!allowed.includes(ext)) { showToast('Invalid format. Use JPG, PNG or WebP.'); input.value=''; return; }
        if (file.size > 2*1024*1024) { showToast('File too large. Max 2 MB.'); input.value=''; return; }

        const fd = new FormData();
        fd.append('action', 'upload_logo');
        fd.append('logo', file);
        fd.append('_token', CSRF);

        try {
            const r = await fetch('', { method: 'POST', body: fd, credentials: 'same-origin' });
            const d = await r.json();
            if (d.ok) {
                currentLogoUrl = d.url;
                addLogoOverlay();
                document.getElementById('logo-btn-text').textContent = 'Change';
                document.getElementById('logo-remove-btn').classList.remove('hidden');
                showToast('Logo added to QR code!');
            } else {
                showToast(d.err || 'Upload failed.');
            }
        } catch(e) { showToast('Upload failed.'); }
        input.value = '';
    };

    window.removeLogo = function() {
        currentLogoUrl = '';
        const overlay = mainQrEl.querySelector('.qr-logo-overlay');
        if (overlay) overlay.remove();
        document.getElementById('logo-btn-text').textContent = 'Add';
        document.getElementById('logo-remove-btn').classList.add('hidden');
        showToast('Logo removed.');
    };

    renderMainQR();
    renderTableQRs();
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
