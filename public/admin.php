<?php declare(strict_types=1);

/**
 * DearMenu – Admin Panel
 * PHP 8.2 + PDO + Tailwind CSS 3.x
 */

session_start();
require_once __DIR__ . '/config/database.php';

// ── Admin auth ──────────────────────────────────────────
if (empty($_SESSION['admin_id'])) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'admin_login') {
        $email = trim($_POST['email'] ?? '');
        $pass  = $_POST['password'] ?? '';
        // Hardcoded admin credentials
        if ($email === 'admin@dearmenu.com' && $pass === 'Dm@dm1n2026!') {
            $_SESSION['admin_id'] = 1;
            $_SESSION['admin_email'] = $email;
            header('Location: /admin');
            exit;
        }
        $loginError = 'Invalid admin credentials.';
    }
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>DearMenu – Admin Login</title>
        <link rel="icon" type="image/svg+xml" href="/favicon.svg">
        <script src="https://cdn.tailwindcss.com"></script>
    </head>
    <body class="min-h-screen bg-gray-50 flex items-center justify-center px-4">
        <div class="w-full max-w-sm">
            <div class="text-center mb-8">
                <div class="w-14 h-14 rounded-2xl bg-gray-900 flex items-center justify-center mx-auto mb-4">
                    <svg class="w-8 h-8 text-white" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                </div>
                <h1 class="text-2xl font-bold text-gray-900">DearMenu Admin</h1>
                <p class="text-sm text-gray-500 mt-1">Sign in to the admin panel</p>
            </div>
            <?php if (!empty($loginError)): ?>
                <div class="mb-4 rounded-xl bg-red-50 border border-red-200 px-4 py-3 text-sm text-red-600 text-center">
                    <?= htmlspecialchars($loginError, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>
            <form method="POST" action="" class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6 space-y-4">
                <input type="hidden" name="action" value="admin_login">
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1.5">Email</label>
                    <input type="email" name="email" required
                           placeholder="admin@dearmenu.com"
                           class="w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-gray-900 focus:border-transparent">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1.5">Password</label>
                    <input type="password" name="password" required
                           placeholder="Enter password"
                           class="w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-gray-900 focus:border-transparent">
                </div>
                <button type="submit" class="w-full bg-gray-900 text-white text-sm font-semibold rounded-xl py-3 hover:bg-gray-800 transition">
                    Sign in
                </button>
            </form>
        </div>
    </body>
    </html>
    <?php
    exit;
}

$db = Database::getInstance();

// ── Handle AJAX actions ─────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';

    if ($action === 'delete_user') {
        $uid = (int)($_POST['user_id'] ?? 0);
        if ($uid > 0) {
            $db->query('DELETE FROM orders WHERE restaurant_id IN (SELECT id FROM restaurants WHERE user_id = :uid)', ['uid' => $uid]);
            $db->query('DELETE FROM menu_items WHERE restaurant_id IN (SELECT id FROM restaurants WHERE user_id = :uid)', ['uid' => $uid]);
            $db->query('DELETE FROM categories WHERE restaurant_id IN (SELECT id FROM restaurants WHERE user_id = :uid)', ['uid' => $uid]);
            $db->query('DELETE FROM tables WHERE restaurant_id IN (SELECT id FROM restaurants WHERE user_id = :uid)', ['uid' => $uid]);
            $db->query('DELETE FROM restaurants WHERE user_id = :uid', ['uid' => $uid]);
            $db->query('DELETE FROM users WHERE id = :uid', ['uid' => $uid]);
            echo json_encode(['ok' => true]);
        } else {
            http_response_code(400);
            echo json_encode(['ok' => false]);
        }
        exit;
    }

    if ($action === 'delete_restaurant') {
        $rid = (int)($_POST['restaurant_id'] ?? 0);
        if ($rid > 0) {
            $db->query('DELETE FROM orders WHERE restaurant_id = :rid', ['rid' => $rid]);
            $db->query('DELETE FROM menu_items WHERE restaurant_id = :rid', ['rid' => $rid]);
            $db->query('DELETE FROM categories WHERE restaurant_id = :rid', ['rid' => $rid]);
            $db->query('DELETE FROM tables WHERE restaurant_id = :rid', ['rid' => $rid]);
            $db->query('DELETE FROM restaurants WHERE id = :rid', ['rid' => $rid]);
            echo json_encode(['ok' => true]);
        } else {
            http_response_code(400);
            echo json_encode(['ok' => false]);
        }
        exit;
    }

    if ($action === 'admin_logout') {
        unset($_SESSION['admin_id'], $_SESSION['admin_email']);
        header('Location: /admin');
        exit;
    }

    http_response_code(400);
    echo json_encode(['ok' => false]);
    exit;
}

// ── Fetch stats ─────────────────────────────────────────
$totalUsers      = (int)($db->fetchOne('SELECT COUNT(*) AS cnt FROM users')['cnt'] ?? 0);
$totalRestaurants = (int)($db->fetchOne('SELECT COUNT(*) AS cnt FROM restaurants')['cnt'] ?? 0);
$totalOrders     = (int)($db->fetchOne('SELECT COUNT(*) AS cnt FROM orders')['cnt'] ?? 0);
$totalRevenue    = (float)($db->fetchOne('SELECT COALESCE(SUM(total), 0) AS total FROM orders WHERE status != "cancelled"')['total'] ?? 0);
$pendingOrders   = (int)($db->fetchOne('SELECT COUNT(*) AS cnt FROM orders WHERE status = "pending"')['cnt'] ?? 0);
$activeMenus     = (int)($db->fetchOne('SELECT COUNT(*) AS cnt FROM menu_items')['cnt'] ?? 0);

// ── Fetch data ──────────────────────────────────────────
$users = $db->fetchAll('SELECT u.*, COUNT(r.id) AS restaurant_count FROM users u LEFT JOIN restaurants r ON r.user_id = u.id GROUP BY u.id ORDER BY u.created_at DESC');

$restaurants = $db->fetchAll(
    'SELECT r.*, u.email AS owner_email,
            (SELECT COUNT(*) FROM menu_items mi WHERE mi.restaurant_id = r.id) AS item_count,
            (SELECT COUNT(*) FROM orders o WHERE o.restaurant_id = r.id) AS order_count
     FROM restaurants r
     LEFT JOIN users u ON u.id = r.user_id
     ORDER BY r.created_at DESC'
);

$recentOrders = $db->fetchAll(
    'SELECT o.*, r.name AS restaurant_name
     FROM orders o
     LEFT JOIN restaurants r ON r.id = o.restaurant_id
     ORDER BY o.created_at DESC
     LIMIT 20'
);

// ── Tab ─────────────────────────────────────────────────
$tab = $_GET['tab'] ?? 'dashboard';
if (!in_array($tab, ['dashboard','users','restaurants','orders'])) $tab = 'dashboard';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>DearMenu – Admin Panel</title>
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
        .stat-card { transition: transform .2s, box-shadow .2s; }
        .stat-card:hover { transform: translateY(-2px); box-shadow: 0 8px 25px rgba(0,0,0,.06); }
        .data-row { transition: background .15s; }
        .data-row:hover { background: #F9FAFB; }
        @keyframes fadeIn { from{opacity:0;transform:translateY(8px)} to{opacity:1;transform:translateY(0)} }
        .fade-in { animation: fadeIn .3s ease; }
        .toast { transform: translateY(100%); opacity: 0; transition: all .3s cubic-bezier(.4,0,.2,1); }
        .toast.show { transform: translateY(0); opacity: 1; }
    </style>
</head>
<body class="bg-gray-50">

<div class="flex h-screen">

    <!-- ═══ SIDEBAR DESKTOP ═══ -->
    <aside class="hidden lg:flex w-60 bg-white border-r border-gray-200 h-screen flex-shrink-0 flex-col">
        <div class="px-6 py-5 border-b border-gray-100 flex-shrink-0">
            <a href="/admin" class="flex items-center gap-2.5">
                <div class="w-8 h-8 rounded-lg bg-gray-900 flex items-center justify-center flex-shrink-0">
                    <svg class="w-5 h-5 text-white" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                </div>
                <div>
                    <span class="text-lg font-bold text-gray-900 tracking-tight">DearMenu</span>
                    <span class="block text-[10px] font-bold text-gray-400 uppercase tracking-widest">Admin Panel</span>
                </div>
            </a>
        </div>
        <nav class="flex-1 px-3 py-4 space-y-1 overflow-y-auto hide-scroll">
            <?php
            $adminNav = [
                ['icon'=>'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6','label'=>'Dashboard','url'=>'/admin?tab=dashboard'],
                ['icon'=>'M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z','label'=>'Users','url'=>'/admin?tab=users'],
                ['icon'=>'M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4','label'=>'Restaurants','url'=>'/admin?tab=restaurants'],
                ['icon'=>'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01','label'=>'Orders','url'=>'/admin?tab=orders'],
            ];
            foreach ($adminNav as $item):
                $isActive = ($item['label'] === 'Dashboard' && $tab === 'dashboard')
                    || ($item['label'] === 'Users' && $tab === 'users')
                    || ($item['label'] === 'Restaurants' && $tab === 'restaurants')
                    || ($item['label'] === 'Orders' && $tab === 'orders');
            ?>
                <a href="<?= $item['url'] ?>" class="nav-item flex items-center gap-3 px-4 py-3 text-sm font-medium text-gray-700 rounded-lg hover:bg-gray-50 transition <?= $isActive ? 'active' : '' ?>">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="<?= $item['icon'] ?>"/></svg>
                    <?= $item['label'] ?>
                    <?php if ($isActive): ?><span class="ml-auto w-1.5 h-1.5 rounded-full bg-gray-900"></span><?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>
        <div class="px-4 py-4 border-t border-gray-100 flex-shrink-0">
            <div class="flex items-center gap-3">
                <div class="w-8 h-8 rounded-full bg-gray-900 text-white flex items-center justify-center text-xs font-bold flex-shrink-0">
                    A
                </div>
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-medium text-gray-900 truncate">Admin</p>
                    <p class="text-xs text-gray-400 truncate">admin@dearmenu.com</p>
                </div>
                <form method="POST" class="flex-none">
                    <input type="hidden" name="action" value="admin_logout">
                    <button type="submit" title="Sign out" class="p-2 rounded-lg hover:bg-gray-100 text-gray-400 hover:text-red-500 transition">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                    </button>
                </form>
            </div>
        </div>
    </aside>

    <!-- ═══ SIDEBAR MOBILE ═══ -->
    <div id="sidebar-overlay" class="sidebar-overlay fixed inset-0 bg-black/40 z-40 lg:hidden" onclick="toggleSidebar()"></div>
    <aside id="sidebar-mobile" class="sidebar-mobile fixed top-0 left-0 w-72 h-full bg-white z-50 lg:hidden flex flex-col shadow-xl">
        <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between flex-shrink-0">
            <a href="/admin" class="flex items-center gap-2">
                <div class="w-8 h-8 rounded-lg bg-gray-900 flex items-center justify-center">
                    <svg class="w-5 h-5 text-white" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                </div>
                <span class="text-lg font-bold text-gray-900">Admin</span>
            </a>
            <button onclick="toggleSidebar()" class="p-2 rounded-lg hover:bg-gray-100"><svg class="w-5 h-5 text-gray-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg></button>
        </div>
        <nav class="flex-1 px-3 py-4 space-y-1 overflow-y-auto hide-scroll">
            <?php foreach ($adminNav as $item):
                $isActive = ($item['label'] === 'Dashboard' && $tab === 'dashboard')
                    || ($item['label'] === 'Users' && $tab === 'users')
                    || ($item['label'] === 'Restaurants' && $tab === 'restaurants')
                    || ($item['label'] === 'Orders' && $tab === 'orders');
            ?>
                <a href="<?= $item['url'] ?>" class="nav-item flex items-center gap-3 px-4 py-3 text-sm font-medium text-gray-700 rounded-lg hover:bg-gray-50 transition <?= $isActive ? 'active' : '' ?>">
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
                    <h1 class="text-base sm:text-lg font-bold text-gray-900">
                        <?= $tab === 'dashboard' ? 'Dashboard' : ($tab === 'users' ? 'Users' : ($tab === 'restaurants' ? 'Restaurants' : 'Orders')) ?>
                    </h1>
                    <p class="text-[11px] sm:text-xs text-gray-500">DearMenu Admin Panel</p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <span class="relative flex h-2.5 w-2.5">
                    <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-green-400 opacity-75"></span>
                    <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-green-500"></span>
                </span>
                <span class="text-xs text-gray-500">System Online</span>
            </div>
        </div>

        <!-- Toast -->
        <div id="toast" class="toast fixed bottom-6 left-1/2 -translate-x-1/2 z-50 bg-gray-900 text-white text-sm font-medium px-5 py-3 rounded-xl shadow-lg flex items-center gap-2 pointer-events-none">
            <svg class="w-4 h-4 text-green-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
            <span id="toast-msg">Done!</span>
        </div>

        <!-- Scrollable content -->
        <div class="flex-1 overflow-y-auto">

        <?php if ($tab === 'dashboard'): ?>
        <!-- ═══════════ DASHBOARD ═══════════ -->
        <div class="fade-in px-4 sm:px-6 lg:px-8 py-6 space-y-6">

            <!-- Stats grid -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
                <div class="stat-card bg-white rounded-2xl border border-gray-100 p-5 shadow-sm">
                    <div class="flex items-center gap-3 mb-3">
                        <div class="w-10 h-10 rounded-xl bg-blue-50 flex items-center justify-center">
                            <svg class="w-5 h-5 text-blue-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                        </div>
                    </div>
                    <p class="text-3xl font-extrabold text-gray-900"><?= $totalUsers ?></p>
                    <p class="text-xs text-gray-500 mt-1">Total Users</p>
                </div>
                <div class="stat-card bg-white rounded-2xl border border-gray-100 p-5 shadow-sm">
                    <div class="flex items-center gap-3 mb-3">
                        <div class="w-10 h-10 rounded-xl bg-purple-50 flex items-center justify-center">
                            <svg class="w-5 h-5 text-purple-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                        </div>
                    </div>
                    <p class="text-3xl font-extrabold text-gray-900"><?= $totalRestaurants ?></p>
                    <p class="text-xs text-gray-500 mt-1">Restaurants</p>
                </div>
                <div class="stat-card bg-white rounded-2xl border border-gray-100 p-5 shadow-sm">
                    <div class="flex items-center gap-3 mb-3">
                        <div class="w-10 h-10 rounded-xl bg-amber-50 flex items-center justify-center">
                            <svg class="w-5 h-5 text-amber-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                        </div>
                    </div>
                    <p class="text-3xl font-extrabold text-gray-900"><?= $totalOrders ?></p>
                    <p class="text-xs text-gray-500 mt-1">Total Orders</p>
                    <?php if ($pendingOrders > 0): ?>
                        <p class="text-[11px] text-amber-600 font-semibold mt-1"><?= $pendingOrders ?> pending</p>
                    <?php endif; ?>
                </div>
                <div class="stat-card bg-white rounded-2xl border border-gray-100 p-5 shadow-sm">
                    <div class="flex items-center gap-3 mb-3">
                        <div class="w-10 h-10 rounded-xl bg-green-50 flex items-center justify-center">
                            <svg class="w-5 h-5 text-green-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        </div>
                    </div>
                    <p class="text-3xl font-extrabold text-gray-900">$<?= number_format($totalRevenue, 0) ?></p>
                    <p class="text-xs text-gray-500 mt-1">Total Revenue</p>
                </div>
            </div>

            <!-- Quick info -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <!-- Recent orders -->
                <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
                    <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
                        <h2 class="text-sm font-bold text-gray-900">Recent Orders</h2>
                        <a href="/admin?tab=orders" class="text-xs font-semibold text-gray-500 hover:text-gray-900 transition">View all</a>
                    </div>
                    <div class="divide-y divide-gray-50">
                        <?php if (empty($recentOrders)): ?>
                            <p class="px-5 py-6 text-sm text-gray-400 text-center">No orders yet</p>
                        <?php else: ?>
                            <?php foreach (array_slice($recentOrders, 0, 5) as $order): ?>
                                <div class="px-5 py-3 flex items-center justify-between">
                                    <div class="min-w-0">
                                        <p class="text-sm font-semibold text-gray-900">#<?= $order['id'] ?> <span class="font-normal text-gray-500">· <?= htmlspecialchars($order['restaurant_name'] ?? 'N/A', ENT_QUOTES, 'UTF-8') ?></span></p>
                                        <p class="text-xs text-gray-400 mt-0.5"><?= date('M d, g:i A', strtotime($order['created_at'])) ?></p>
                                    </div>
                                    <div class="flex items-center gap-3">
                                        <span class="status-badge status-<?= $order['status'] ?>"><?= $order['status'] ?></span>
                                        <span class="text-sm font-bold text-gray-900">$<?= number_format((float)$order['total'], 0) ?></span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Active restaurants -->
                <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
                    <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
                        <h2 class="text-sm font-bold text-gray-900">Active Restaurants</h2>
                        <a href="/admin?tab=restaurants" class="text-xs font-semibold text-gray-500 hover:text-gray-900 transition">View all</a>
                    </div>
                    <div class="divide-y divide-gray-50">
                        <?php if (empty($restaurants)): ?>
                            <p class="px-5 py-6 text-sm text-gray-400 text-center">No restaurants yet</p>
                        <?php else: ?>
                            <?php foreach (array_slice($restaurants, 0, 5) as $r): ?>
                                <div class="px-5 py-3 flex items-center gap-3">
                                    <div class="w-9 h-9 rounded-lg bg-gray-100 flex items-center justify-center text-sm font-bold text-gray-600 flex-shrink-0 overflow-hidden">
                                        <?php if (!empty($r['logo_url'])): ?>
                                            <img src="<?= htmlspecialchars($r['logo_url'], ENT_QUOTES, 'UTF-8') ?>" alt="" class="w-full h-full object-cover">
                                        <?php else: ?>
                                            <?= strtoupper(mb_substr($r['name'], 0, 1, 'UTF-8')) ?>
                                        <?php endif; ?>
                                    </div>
                                    <div class="min-w-0 flex-1">
                                        <p class="text-sm font-semibold text-gray-900 truncate"><?= htmlspecialchars($r['name'], ENT_QUOTES, 'UTF-8') ?></p>
                                        <p class="text-xs text-gray-400"><?= $r['item_count'] ?> items · <?= $r['order_count'] ?> orders</p>
                                    </div>
                                    <a href="/<?= htmlspecialchars($r['slug'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" class="flex-none text-xs text-gray-400 hover:text-gray-900 transition">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                                    </a>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- System info -->
            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
                <h2 class="text-sm font-bold text-gray-900 mb-4">System Info</h2>
                <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 text-sm">
                    <div>
                        <p class="text-gray-400 text-xs">PHP Version</p>
                        <p class="font-semibold text-gray-900"><?= phpversion() ?></p>
                    </div>
                    <div>
                        <p class="text-gray-400 text-xs">MySQL Version</p>
                        <p class="font-semibold text-gray-900"><?= $db->fetchOne('SELECT VERSION() AS v')['v'] ?? 'N/A' ?></p>
                    </div>
                    <div>
                        <p class="text-gray-400 text-xs">Menu Items</p>
                        <p class="font-semibold text-gray-900"><?= $activeMenus ?></p>
                    </div>
                    <div>
                        <p class="text-gray-400 text-xs">Server</p>
                        <p class="font-semibold text-gray-900"><?= php_uname('s') ?></p>
                    </div>
                </div>
            </div>
        </div>

        <?php elseif ($tab === 'users'): ?>
        <!-- ═══════════ USERS ═══════════ -->
        <div class="fade-in px-4 sm:px-6 lg:px-8 py-6">
            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
                <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
                    <div>
                        <h2 class="text-sm font-bold text-gray-900">All Users</h2>
                        <p class="text-xs text-gray-500 mt-0.5"><?= count($users) ?> registered users</p>
                    </div>
                </div>
                <?php if (empty($users)): ?>
                    <div class="px-5 py-12 text-center">
                        <p class="text-sm text-gray-400">No users found</p>
                    </div>
                <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="border-b border-gray-100 text-left">
                                    <th class="px-5 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wider">User</th>
                                    <th class="px-5 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wider hidden sm:table-cell">Restaurants</th>
                                    <th class="px-5 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wider hidden md:table-cell">Joined</th>
                                    <th class="px-5 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wider text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-50">
                                <?php foreach ($users as $u): ?>
                                    <tr class="data-row" data-user-id="<?= $u['id'] ?>">
                                        <td class="px-5 py-4">
                                            <div class="flex items-center gap-3">
                                                <div class="w-9 h-9 rounded-full bg-gray-100 flex items-center justify-center text-xs font-bold text-gray-600 flex-shrink-0">
                                                    <?= strtoupper(mb_substr($u['email'], 0, 1, 'UTF-8')) ?>
                                                </div>
                                                <div class="min-w-0">
                                                    <p class="font-semibold text-gray-900 truncate"><?= htmlspecialchars($u['email'], ENT_QUOTES, 'UTF-8') ?></p>
                                                    <p class="text-xs text-gray-400">ID: <?= $u['id'] ?></p>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-5 py-4 hidden sm:table-cell">
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-semibold bg-gray-100 text-gray-700">
                                                <?= $u['restaurant_count'] ?> restaurant<?= $u['restaurant_count'] != 1 ? 's' : '' ?>
                                            </span>
                                        </td>
                                        <td class="px-5 py-4 hidden md:table-cell">
                                            <span class="text-xs text-gray-500"><?= date('M d, Y', strtotime($u['created_at'])) ?></span>
                                        </td>
                                        <td class="px-5 py-4 text-right">
                                            <div class="flex items-center justify-end gap-1">
                                                <a href="/admin?tab=restaurants&search=<?= urlencode($u['email']) ?>"
                                                   class="p-2 rounded-lg text-gray-400 hover:text-blue-600 hover:bg-blue-50 transition" title="View restaurants">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                                </a>
                                                <?php if ($u['email'] !== 'admin@dearmenu.com'): ?>
                                                    <button onclick="deleteUser(<?= $u['id'] ?>, '<?= htmlspecialchars(addslashes($u['email']), ENT_QUOTES, 'UTF-8') ?>')"
                                                            class="p-2 rounded-lg text-gray-400 hover:text-red-600 hover:bg-red-50 transition" title="Delete user">
                                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                                    </button>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <?php elseif ($tab === 'restaurants'): ?>
        <!-- ═══════════ RESTAURANTS ═══════════ -->
        <div class="fade-in px-4 sm:px-6 lg:px-8 py-6">
            <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
                <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
                    <div>
                        <h2 class="text-sm font-bold text-gray-900">All Restaurants</h2>
                        <p class="text-xs text-gray-500 mt-0.5"><?= count($restaurants) ?> restaurants total</p>
                    </div>
                </div>
                <?php if (empty($restaurants)): ?>
                    <div class="px-5 py-12 text-center">
                        <p class="text-sm text-gray-400">No restaurants found</p>
                    </div>
                <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="border-b border-gray-100 text-left">
                                    <th class="px-5 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wider">Restaurant</th>
                                    <th class="px-5 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wider hidden sm:table-cell">Owner</th>
                                    <th class="px-5 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wider hidden md:table-cell">Items</th>
                                    <th class="px-5 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wider hidden md:table-cell">Orders</th>
                                    <th class="px-5 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wider hidden lg:table-cell">Created</th>
                                    <th class="px-5 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wider text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-50">
                                <?php foreach ($restaurants as $r): ?>
                                    <tr class="data-row" data-restaurant-id="<?= $r['id'] ?>">
                                        <td class="px-5 py-4">
                                            <div class="flex items-center gap-3">
                                                <div class="w-9 h-9 rounded-lg bg-gray-100 flex items-center justify-center text-sm font-bold text-gray-600 flex-shrink-0 overflow-hidden">
                                                    <?php if (!empty($r['logo_url'])): ?>
                                                        <img src="<?= htmlspecialchars($r['logo_url'], ENT_QUOTES, 'UTF-8') ?>" alt="" class="w-full h-full object-cover">
                                                    <?php else: ?>
                                                        <?= strtoupper(mb_substr($r['name'], 0, 1, 'UTF-8')) ?>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="min-w-0">
                                                    <p class="font-semibold text-gray-900 truncate"><?= htmlspecialchars($r['name'], ENT_QUOTES, 'UTF-8') ?></p>
                                                    <p class="text-xs text-gray-400 truncate">/<?= htmlspecialchars($r['slug'], ENT_QUOTES, 'UTF-8') ?></p>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-5 py-4 hidden sm:table-cell">
                                            <span class="text-xs text-gray-500"><?= htmlspecialchars($r['owner_email'] ?? 'N/A', ENT_QUOTES, 'UTF-8') ?></span>
                                        </td>
                                        <td class="px-5 py-4 hidden md:table-cell">
                                            <span class="text-sm font-semibold text-gray-900"><?= $r['item_count'] ?></span>
                                        </td>
                                        <td class="px-5 py-4 hidden md:table-cell">
                                            <span class="text-sm font-semibold text-gray-900"><?= $r['order_count'] ?></span>
                                        </td>
                                        <td class="px-5 py-4 hidden lg:table-cell">
                                            <span class="text-xs text-gray-500"><?= date('M d, Y', strtotime($r['created_at'])) ?></span>
                                        </td>
                                        <td class="px-5 py-4 text-right">
                                            <div class="flex items-center justify-end gap-1">
                                                <a href="/<?= htmlspecialchars($r['slug'], ENT_QUOTES, 'UTF-8') ?>" target="_blank"
                                                   class="p-2 rounded-lg text-gray-400 hover:text-blue-600 hover:bg-blue-50 transition" title="View live menu">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                                                </a>
                                                <button onclick="deleteRestaurant(<?= $r['id'] ?>, '<?= htmlspecialchars(addslashes($r['name']), ENT_QUOTES, 'UTF-8') ?>')"
                                                        class="p-2 rounded-lg text-gray-400 hover:text-red-600 hover:bg-red-50 transition" title="Delete restaurant">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <?php elseif ($tab === 'orders'): ?>
        <!-- ═══════════ ORDERS ═══════════ -->
        <div class="fade-in px-4 sm:px-6 lg:px-8 py-6 space-y-4">
            <!-- Status filter -->
            <div class="flex gap-1.5 overflow-x-auto hide-scroll pb-1">
                <?php
                $statusCounts = [];
                foreach ($recentOrders as $o) {
                    $s = $o['status'];
                    $statusCounts[$s] = ($statusCounts[$s] ?? 0) + 1;
                }
                $statuses = ['pending','confirmed','preparing','ready','completed','cancelled'];
                $statusColors = [
                    'pending'=>'bg-amber-100 text-amber-700','confirmed'=>'bg-blue-100 text-blue-700',
                    'preparing'=>'bg-orange-100 text-orange-700','ready'=>'bg-green-100 text-green-700',
                    'completed'=>'bg-gray-100 text-gray-600','cancelled'=>'bg-red-100 text-red-600',
                ];
                ?>
                <button class="order-tab active px-4 py-2 rounded-full text-xs font-bold bg-gray-900 text-white transition whitespace-nowrap" data-filter="all">All (<?= count($recentOrders) ?>)</button>
                <?php foreach ($statuses as $s): ?>
                    <button class="order-tab px-4 py-2 rounded-full text-xs font-bold <?= $statusColors[$s] ?> transition whitespace-nowrap" data-filter="<?= $s ?>"><?= ucfirst($s) ?> (<?= $statusCounts[$s] ?? 0 ?>)</button>
                <?php endforeach; ?>
            </div>

            <?php if (empty($recentOrders)): ?>
                <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-12 text-center">
                    <p class="text-sm text-gray-400">No orders found</p>
                </div>
            <?php else: ?>
                <div class="space-y-3" id="orders-list">
                    <?php foreach ($recentOrders as $order):
                        $items = json_decode($order['items'], true) ?? [];
                    ?>
                        <div class="order-card bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden fade-in" data-status="<?= $order['status'] ?>">
                            <div class="flex items-center justify-between px-5 py-3 border-b border-gray-50">
                                <div class="flex items-center gap-3">
                                    <span class="text-sm font-extrabold text-gray-900">#<?= $order['id'] ?></span>
                                    <span class="status-badge status-<?= $order['status'] ?>"><?= $order['status'] ?></span>
                                    <span class="text-xs text-gray-400 hidden sm:inline"><?= htmlspecialchars($order['restaurant_name'] ?? 'N/A', ENT_QUOTES, 'UTF-8') ?></span>
                                </div>
                                <span class="text-base font-extrabold text-gray-900">$<?= number_format((float)$order['total'], 0) ?></span>
                            </div>
                            <div class="px-5 py-3">
                                <div class="space-y-1">
                                    <?php foreach ($items as $item): ?>
                                        <div class="flex items-center justify-between text-sm">
                                            <span class="text-gray-700"><span class="font-bold"><?= (int)($item['qty'] ?? 1) ?>x</span> <?= htmlspecialchars($item['name'] ?? '', ENT_QUOTES, 'UTF-8') ?></span>
                                            <span class="font-semibold text-gray-900">$<?= number_format((float)($item['price'] ?? 0) * (int)($item['qty'] ?? 1), 0) ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <p class="text-[11px] text-gray-400 mt-2"><?= date('M d, g:i A', strtotime($order['created_at'])) ?><?= $order['table_number'] ? ' · Table '.$order['table_number'] : '' ?></p>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        </div><!-- /scrollable -->
    </main>
</div>

<style>
    .status-badge{font-size:10px;font-weight:700;padding:3px 8px;border-radius:9999px;text-transform:uppercase;letter-spacing:.5px}
    .status-pending{background:#FEF3C7;color:#92400E}
    .status-confirmed{background:#DBEAFE;color:#1E40AF}
    .status-preparing{background:#FEF3C7;color:#92400E}
    .status-ready{background:#065F46;color:#FFFFFF}
    .status-completed{background:#F3F4F6;color:#6B7280}
    .status-cancelled{background:#FEE2E2;color:#991B1B}
</style>

<script>
function toggleSidebar() {
    document.getElementById('sidebar-overlay').classList.toggle('open');
    document.getElementById('sidebar-mobile').classList.toggle('open');
}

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

// ── Delete user ──
function deleteUser(id, email) {
    if (!confirm('Delete user "' + email + '"?\n\nThis will permanently remove their account, restaurant, and all data.')) return;
    var fd = new FormData();
    fd.append('action', 'delete_user');
    fd.append('user_id', id);
    fetch('/admin', { method: 'POST', body: fd })
        .then(function(r) { return r.json(); })
        .then(function(d) {
            if (d.ok) {
                var row = document.querySelector('[data-user-id="' + id + '"]');
                if (row) { row.style.transition = 'all .3s'; row.style.opacity = '0'; setTimeout(function(){ row.remove(); }, 300); }
                showToast('User deleted');
            } else {
                showToast('Failed to delete user');
            }
        })
        .catch(function() { showToast('Network error'); });
}

// ── Delete restaurant ──
function deleteRestaurant(id, name) {
    if (!confirm('Delete restaurant "' + name + '"?\n\nThis will permanently remove the restaurant and all its data.')) return;
    var fd = new FormData();
    fd.append('action', 'delete_restaurant');
    fd.append('restaurant_id', id);
    fetch('/admin', { method: 'POST', body: fd })
        .then(function(r) { return r.json(); })
        .then(function(d) {
            if (d.ok) {
                var row = document.querySelector('[data-restaurant-id="' + id + '"]');
                if (row) { row.style.transition = 'all .3s'; row.style.opacity = '0'; setTimeout(function(){ row.remove(); }, 300); }
                showToast('Restaurant deleted');
            } else {
                showToast('Failed to delete restaurant');
            }
        })
        .catch(function() { showToast('Network error'); });
}

// ── Order filter tabs ──
document.querySelectorAll('.order-tab').forEach(function(btn) {
    btn.addEventListener('click', function() {
        document.querySelectorAll('.order-tab').forEach(function(b) {
            b.classList.remove('bg-gray-900', 'text-white');
            b.classList.add('bg-gray-100', 'text-gray-600');
        });
        btn.classList.add('bg-gray-900', 'text-white');
        btn.classList.remove('bg-gray-100', 'text-gray-600');
        var filter = btn.dataset.filter;
        document.querySelectorAll('.order-card').forEach(function(card) {
            card.style.display = (filter === 'all' || card.dataset.status === filter) ? '' : 'none';
        });
    });
});
</script>

</body>
</html>
