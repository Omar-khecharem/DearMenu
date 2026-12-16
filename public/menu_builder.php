<?php declare(strict_types=1);

/**
 * DearMenu – Menu Builder (Responsive)
 * PHP 8.2 + PDO + Tailwind CSS 3.x
 */

session_start();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/locales.php';
require_once __DIR__ . '/config/default_menu.php';

if (empty($_SESSION['user_id'])) { header('Location: /login'); exit; }

// Generate CSRF token if not present
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$db = Database::getInstance();
$userId = (int)$_SESSION['user_id'];

$restaurant = $db->fetchOne('SELECT * FROM restaurants WHERE user_id = :uid LIMIT 1', ['uid' => $userId]);
if (!$restaurant) { header('Location: /register'); exit; }

$rid = (int)$restaurant['id'];
try {
    dm_seed_default_menu_if_empty($db, $rid);
} catch (\Throwable $e) {
    error_log('Default menu seed failed: ' . $e->getMessage());
}
$sym = dm_restaurant_currency_symbol($restaurant);
$symPrefix = dm_currency_prefix($sym);

$themeMap = [
    'forest'=>'#046A38','terracotta'=>'#C85A32','charcoal'=>'#2B2B2B',
    'wine'=>'#722F37','ocean'=>'#1D5D9B','amber'=>'#C68B59',
];
$themeHex = $themeMap[$restaurant['theme_color']] ?? '#722F37';

$placeLabels = [
    'cafe'=>'CAFE','restaurant'=>'RESTAURANT','hotel'=>'HOTEL',
    'bar'=>'BAR','ice_cream'=>'ICE CREAM','juice_corner'=>'JUICE CORNER',
];
$placeLabel = $placeLabels[$restaurant['place_type']] ?? 'RESTAURANT';

$success = '';
$error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Verify CSRF token for all POST requests
    $csrfToken = $_POST['_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        header('Content-Type: application/json');
        http_response_code(419);
        echo json_encode(['ok' => false, 'err' => 'CSRF token mismatch']);
        exit;
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'add_category') {
        header('Content-Type: application/json');
        $name = trim($_POST['category_name'] ?? '');
        if ($name !== '') {
            $maxSort = $db->fetchOne('SELECT COALESCE(MAX(sort_order),0)+1 AS next FROM categories WHERE restaurant_id=:r', ['r'=>$rid]);
            $newId = $db->insert('INSERT INTO categories (restaurant_id, name, sort_order) VALUES (:r,:n,:s)', [
                'r'=>$rid, 'n'=>htmlspecialchars($name, ENT_QUOTES, 'UTF-8'), 's'=>(int)$maxSort['next']
            ]);
            echo json_encode(['ok'=>true, 'id'=>(int)$newId, 'name'=>$name]);
        } else {
            echo json_encode(['ok'=>false, 'err'=>'Category name is required.']);
        }
        exit;
    }

    if ($action === 'delete_category') {
        header('Content-Type: application/json');
        $catId = (int)($_POST['category_id'] ?? 0);
        $db->execute('DELETE FROM menu_items WHERE category_id=:c AND restaurant_id=:r', ['c'=>$catId, 'r'=>$rid]);
        $db->execute('DELETE FROM categories WHERE id=:c AND restaurant_id=:r', ['c'=>$catId, 'r'=>$rid]);
        echo json_encode(['ok'=>true]);
        exit;
    }

    if ($action === 'add_item') {
        header('Content-Type: application/json');
        $catId   = (int)($_POST['item_category'] ?? 0);
        $name    = trim($_POST['item_name'] ?? '');
        $portion = trim($_POST['item_portion'] ?? '');
        $price   = (float)($_POST['item_price'] ?? 0);
        $isVeg   = isset($_POST['item_veg']) ? 1 : 0;

        if ($catId > 0 && $name !== '' && $price > 0) {
            $newId = $db->insert(
                'INSERT INTO menu_items (category_id, restaurant_id, name, portion_info, price, is_veg, is_available) VALUES (:c,:r,:n,:p,:pr,:v,1)',
                ['c'=>$catId, 'r'=>$rid, 'n'=>htmlspecialchars($name, ENT_QUOTES, 'UTF-8'),
                 'p'=>htmlspecialchars($portion, ENT_QUOTES, 'UTF-8'), 'pr'=>$price, 'v'=>$isVeg]
            );
            echo json_encode(['ok'=>true, 'id'=>$newId, 'category_id'=>$catId, 'name'=>$name, 'portion'=>$portion, 'price'=>$price, 'veg'=>$isVeg]);
        } else {
            echo json_encode(['ok'=>false, 'err'=>'Fill all item fields (category, name, price).']);
        }
        exit;
    }

    if ($action === 'toggle_available') {
        header('Content-Type: application/json');
        $itemId = (int)($_POST['item_id'] ?? 0);
        $db->execute('UPDATE menu_items SET is_available = NOT is_available WHERE id=:i AND restaurant_id=:r', ['i'=>$itemId, 'r'=>$rid]);
        $item = $db->fetchOne('SELECT is_available FROM menu_items WHERE id=:i AND restaurant_id=:r', ['i'=>$itemId, 'r'=>$rid]);
        echo json_encode(['ok'=>true, 'is_available'=>(int)($item['is_available'] ?? 0)]);
        exit;
    }

    if ($action === 'delete_item') {
        header('Content-Type: application/json');
        $itemId = (int)($_POST['item_id'] ?? 0);
        $db->execute('DELETE FROM menu_items WHERE id=:i AND restaurant_id=:r', ['i'=>$itemId, 'r'=>$rid]);
        echo json_encode(['ok'=>true]);
        exit;
    }

    if ($action === 'save_order') {
        header('Content-Type: application/json');
        $type = $_POST['type'] ?? '';
        $ids = $_POST['ids'] ?? '';

        if ($type === 'categories' && $ids !== '') {
            $idArr = array_map('intval', explode(',', $ids));
            foreach ($idArr as $idx => $catId) {
                if ($catId > 0) {
                    $db->execute('UPDATE categories SET sort_order=:s WHERE id=:c AND restaurant_id=:r', [
                        's' => $idx + 1, 'c' => $catId, 'r' => $rid
                    ]);
                }
            }
            echo json_encode(['ok' => true]);
        } elseif ($type === 'items' && $ids !== '') {
            $idArr = array_map('intval', explode(',', $ids));
            foreach ($idArr as $idx => $itemId) {
                if ($itemId > 0) {
                    $db->execute('UPDATE menu_items SET sort_order=:s WHERE id=:i AND restaurant_id=:r', [
                        's' => $idx + 1, 'i' => $itemId, 'r' => $rid
                    ]);
                }
            }
            echo json_encode(['ok' => true]);
        } elseif ($type === 'move_item') {
            $itemId = (int)($_POST['item_id'] ?? 0);
            $newCatId = (int)($_POST['new_category_id'] ?? 0);
            if ($itemId > 0 && $newCatId > 0) {
                $db->execute('UPDATE menu_items SET category_id=:c WHERE id=:i AND restaurant_id=:r', [
                    'c' => $newCatId, 'i' => $itemId, 'r' => $rid
                ]);
                echo json_encode(['ok' => true]);
            } else {
                echo json_encode(['ok' => false, 'err' => 'Invalid item or category.']);
            }
        } else {
            echo json_encode(['ok' => false, 'err' => 'Invalid parameters.']);
        }
        exit;
    }

    if ($action === 'upload_image') {
        header('Content-Type: application/json');
        $itemId = (int)($_POST['item_id'] ?? 0);
        if ($itemId > 0 && isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['image'];
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $allowed = ['jpg','jpeg','png','webp','gif'];
            if (in_array($ext, $allowed) && $file['size'] <= 5*1024*1024) {
                $dir = __DIR__ . '/uploads/menu/';
                if (!is_dir($dir)) mkdir($dir, 0755, true);
                $fname = 'item_' . $itemId . '_' . time() . '.' . $ext;
                move_uploaded_file($file['tmp_name'], $dir . $fname);
                $url = 'uploads/menu/' . $fname;
                $db->execute('UPDATE menu_items SET image_url=:u WHERE id=:i AND restaurant_id=:r', ['u'=>$url, 'i'=>$itemId, 'r'=>$rid]);
                echo json_encode(['ok'=>true, 'url'=>$url]);
            } else {
                echo json_encode(['ok'=>false, 'err'=>'Invalid file type or size (>5MB)']);
            }
        } else {
            echo json_encode(['ok'=>false, 'err'=>'No file uploaded']);
        }
        exit;
    }

    if ($action === 'rename_category') {
        header('Content-Type: application/json');
        $catId = (int)($_POST['category_id'] ?? 0);
        $name  = trim($_POST['name'] ?? '');
        if ($catId > 0 && $name !== '') {
            $db->execute('UPDATE categories SET name=:n WHERE id=:c AND restaurant_id=:r', [
                'n'=>htmlspecialchars($name, ENT_QUOTES, 'UTF-8'), 'c'=>$catId, 'r'=>$rid
            ]);
            echo json_encode(['ok'=>true]);
        } else {
            echo json_encode(['ok'=>false]);
        }
        exit;
    }

    if ($action === 'edit_item') {
        header('Content-Type: application/json');
        $itemId  = (int)($_POST['item_id'] ?? 0);
        $name    = trim($_POST['name'] ?? '');
        $portion = trim($_POST['portion_info'] ?? '');
        $price   = (float)($_POST['price'] ?? 0);
        $isVeg   = isset($_POST['is_veg']) ? 1 : 0;

        if ($itemId > 0 && $name !== '' && $price > 0) {
            $db->execute('UPDATE menu_items SET name=:n, portion_info=:p, price=:pr, is_veg=:v WHERE id=:i AND restaurant_id=:r', [
                'n'=>htmlspecialchars($name, ENT_QUOTES, 'UTF-8'),
                'p'=>htmlspecialchars($portion, ENT_QUOTES, 'UTF-8'),
                'pr'=>$price, 'v'=>$isVeg, 'i'=>$itemId, 'r'=>$rid
            ]);
            echo json_encode(['ok'=>true, 'name'=>$name, 'portion'=>$portion, 'price'=>$price, 'veg'=>$isVeg]);
        } else {
            echo json_encode(['ok'=>false]);
        }
        exit;
    }
}

$categories = $db->fetchAll('SELECT * FROM categories WHERE restaurant_id=:r ORDER BY sort_order ASC, id ASC', ['r'=>$rid]);
$items      = $db->fetchAll('SELECT * FROM menu_items WHERE restaurant_id=:r ORDER BY category_id ASC, sort_order ASC, id ASC', ['r'=>$rid]);
$grouped    = [];
foreach ($items as $item) { $grouped[(int)$item['category_id']][] = $item; }

$totalItems  = count($items);
$totalCats   = count($categories);
$ordersCount = (int)($db->fetchOne('SELECT COUNT(*) AS cnt FROM orders WHERE restaurant_id = :rid', ['rid' => $rid])['cnt'] ?? 0);

$promo = null;
if (!empty($restaurant['promo_active']) && !empty($restaurant['promo_text'])) {
    $promo = $restaurant['promo_text'];
}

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
    <title>DearMenu – Menu Builder</title>
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.6/Sortable.min.js"></script>
    <style>
        *, *::before, *::after { box-sizing:border-box; margin:0; padding:0; }
        html, body { height:100%; }
        @media (min-width: 1024px) {
            html, body { overflow:hidden; }
        }
        .hide-scroll::-webkit-scrollbar{width:0} .hide-scroll{-ms-overflow-style:none;scrollbar-width:none}
        .nav-item.active{background:#F3F4F6;color:#111827;font-weight:600}
        .veg{width:14px;height:14px;border:1.5px solid #22C55E;border-radius:2px;display:inline-flex;align-items:center;justify-content:center}
        .veg i{width:6px;height:6px;background:#22C55E;border-radius:50%;display:block}
        .nonveg{width:14px;height:14px;border:1.5px solid #EF4444;border-radius:2px;display:inline-flex;align-items:center;justify-content:center}
        .nonveg i{width:0;height:0;border-left:4px solid transparent;border-right:4px solid transparent;border-bottom:7px solid #EF4444;display:block}
        .phone-screen::-webkit-scrollbar{width:0} .phone-screen{-ms-overflow-style:none;scrollbar-width:none}
        .toast{transform:translateY(100%);opacity:0;transition:all .3s cubic-bezier(.4,0,.2,1)}
        .toast.show{transform:translateY(0);opacity:1}
        .sidebar-overlay{opacity:0;pointer-events:none;transition:opacity .3s}
        .sidebar-overlay.open{opacity:1;pointer-events:auto}
        .sidebar-mobile{transform:translateX(-100%);transition:transform .3s cubic-bezier(.4,0,.2,1)}
        .sidebar-mobile.open{transform:translateX(0)}
        .preview-drawer{transform:translateX(100%);transition:transform .3s cubic-bezier(.4,0,.2,1)}
        .preview-drawer.open{transform:translateX(0)}

        /* ═══ DRAG & DROP ═══ */
        .drag-handle { cursor: grab; touch-action: none; }
        .drag-handle:active { cursor: grabbing; }
        .sortable-ghost { opacity: 0.4; background: #f3f4f6 !important; border: 2px dashed #d1d5db !important; border-radius: 16px; }
        .sortable-chosen { box-shadow: 0 8px 30px rgba(0,0,0,0.12) !important; transform: scale(1.01); z-index: 50; }
        .sortable-drag { opacity: 0.9 !important; }
        .cat-drag-ghost { opacity: 0.3; background: #f9fafb !important; border: 2px dashed #d1d5db !important; border-radius: 16px; }
        .item-drag-ghost { opacity: 0.3; background: #f9fafb !important; border: 1.5px dashed #d1d5db !important; }
        .drag-badge { position:absolute; top:50%; left:50%; transform:translate(-50%,-50%); background:rgba(17,24,39,0.85); color:#fff; font-size:10px; font-weight:700; padding:4px 10px; border-radius:8px; pointer-events:none; opacity:0; transition:opacity .2s; white-space:nowrap; }
        .sortable-drag .drag-badge { opacity:1; }

        /* ═══ PHONE FRAME ═══ */
        .phone-frame {
            --pw: min(280px, calc(100vw - 40px), calc(100dvh - 140px) * 0.5);
            --ph: min(560px, calc(100dvh - 100px));
            width: var(--pw); height: var(--ph); flex-shrink: 0;
        }
        @supports not (height: 100dvh) {
            .phone-frame { --pw: min(280px, calc(100vw - 40px), calc(100vh - 140px) * 0.5); --ph: min(560px, calc(100vh - 100px)); }
        }

        /* ═══ PHONE MENU (matching live-preview) ═══ */
        .ph-hero-grad { background: linear-gradient(165deg, <?= $themeHex ?> 0%, <?= $themeHex ?>bb 50%, <?= $themeHex ?>77 100%); }
        .ph-cat-pill { transition: all .2s; }
        .ph-cat-pill.active { background:<?= $themeHex ?>; color:#fff; box-shadow:0 2px 10px <?= $themeHex ?>40; }

        .ph-card { display:flex; flex-direction:row; background:#fff; border-radius:14px; overflow:hidden; border:1px solid rgba(0,0,0,.04); box-shadow:0 1px 3px rgba(0,0,0,.025),0 4px 14px rgba(0,0,0,.02); transition:transform .18s ease; -webkit-tap-highlight-color:transparent; }
        .ph-card:active { transform:scale(.985); }
        .ph-card-img { width:80px; flex-shrink:0; overflow:hidden; position:relative; }
        .ph-card-img img { width:100%; height:100%; object-fit:cover; display:block; }
        .ph-card-img::after { content:''; position:absolute; inset:0; background:linear-gradient(90deg,transparent 60%,rgba(0,0,0,.03) 100%); pointer-events:none; }
        .ph-card-img .no-photo { width:100%; height:100%; display:flex; align-items:center; justify-content:center; background:linear-gradient(145deg,#f5f5f5,#e8e8e8); }
        .ph-card-body { flex:1; min-width:0; padding:8px 9px 7px 10px; display:flex; flex-direction:column; }
        .ph-card-title { font-family:'DM Serif Display',Georgia,serif; font-size:11px; font-weight:400; color:#1a1a1a; line-height:1.2; }
        .ph-card-line { width:20px; height:1.5px; border-radius:2px; background:linear-gradient(90deg,<?= $themeHex ?>80,transparent); margin:3px 0 0; }
        .ph-card-sub { font-size:8px; color:#999; line-height:1.3; margin-top:3px; display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden; }
        .ph-card-foot { margin-top:auto; padding-top:5px; display:flex; align-items:flex-end; justify-content:space-between; gap:4px; }
        .ph-price { display:inline-flex; align-items:baseline; gap:1px; }
        .ph-price .sym { font-family:'Inter',system-ui,sans-serif; font-size:8px; font-weight:700; color:<?= $themeHex ?>; opacity:.6; }
        .ph-price .val { font-family:'Inter',system-ui,sans-serif; font-size:12px; font-weight:900; letter-spacing:-0.3px; color:<?= $themeHex ?>; }
        .ph-btn-add { display:inline-flex; align-items:center; gap:2px; padding:4px 8px 4px 6px; border-radius:7px; font-family:'Inter',system-ui,sans-serif; font-size:7px; font-weight:700; color:#fff; border:none; cursor:pointer; box-shadow:0 2px 8px <?= $themeHex ?>30; transition:transform .15s ease; }
        .ph-btn-add:active { transform:scale(.92); }
        .ph-btn-add svg { width:8px; height:8px; flex-shrink:0; }
        .ph-cat-hd { display:flex; align-items:center; gap:6px; padding:14px 10px 4px; }
        .ph-cat-bar { width:3px; height:13px; border-radius:3px; flex-shrink:0; }
        .ph-cat-hd h3 { font-family:'DM Serif Display',Georgia,serif; font-size:12px; font-weight:400; }
        .ph-cat-n { font-size:7px; font-weight:700; padding:2px 6px; border-radius:14px; }
        .ph-cat-line { height:1px; margin:2px 10px 0; background:linear-gradient(90deg,transparent,rgba(0,0,0,.05),transparent); }
    </style>
</head>
<body class="bg-gray-50" style="--t:<?= $themeHex ?>">

<div class="flex h-screen">

<!-- ═══ SIDEBAR DESKTOP ═══ -->
<aside class="hidden lg:flex w-60 bg-white border-r border-gray-200 h-screen flex-shrink-0 flex-col">
    <div class="px-5 py-4 border-b border-gray-100 flex-shrink-0">
        <a href="/live-preview" class="flex items-center gap-2">
            <svg class="w-7 h-7 text-gray-900" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 2v7c0 1.1.9 2 2 2h4a2 2 0 0 0 2-2V2"/><path stroke-linecap="round" stroke-linejoin="round" d="M7 2v20"/><path stroke-linecap="round" stroke-linejoin="round" d="M21 15V2a5 5 0 0 0-5 5v6c0 1.1.9 2 2 2h3zm0 0v7"/></svg>
            <span class="text-xl font-bold text-gray-900 tracking-tight">DearMenu</span>
        </a>
    </div>
    <nav class="flex-1 px-3 py-4 space-y-1 overflow-y-auto hide-scroll">
        <?php foreach ($navItems as $item): $isActive = $item['label']==='Menu Builder'; ?>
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
            <div class="min-w-0"><p class="text-sm font-medium text-gray-900 truncate"><?= htmlspecialchars($restaurant['name'],ENT_QUOTES,'UTF-8') ?></p><p class="text-[11px] text-gray-400"><?= $totalCats ?> cats · <?= $totalItems ?> items</p></div>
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
        <?php foreach ($navItems as $item): $isActive = $item['label']==='Menu Builder'; ?>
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
<main class="flex-1 flex flex-col h-screen lg:overflow-hidden overflow-auto">

    <!-- Header -->
    <header class="bg-white border-b border-gray-200 px-4 sm:px-6 lg:px-8 py-3 flex items-center justify-between flex-shrink-0 h-14 sm:h-16">
        <div class="flex items-center gap-3">
            <button onclick="toggleSidebar()" class="lg:hidden p-2 -ml-2 rounded-lg hover:bg-gray-100">
                <svg class="w-5 h-5 text-gray-700" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
            </button>
            <div>
                <h1 class="text-base sm:text-lg font-bold text-gray-900">Menu Builder</h1>
                <p class="text-[11px] sm:text-xs text-gray-500"><?= $totalCats ?> categories · <?= $totalItems ?> items</p>
            </div>
        </div>
        <div class="flex items-center gap-2 sm:gap-3">
            <!-- Toggle preview (mobile) -->
            <button onclick="togglePreview()" class="lg:hidden p-2 rounded-lg bg-gray-100 hover:bg-gray-200 transition">
                <svg class="w-5 h-5 text-gray-700" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0z M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
            </button>
            <button onclick="openModal('add-cat')" class="inline-flex items-center gap-1.5 sm:gap-2 bg-gray-900 text-white text-xs sm:text-sm font-semibold rounded-lg px-3 sm:px-4 py-2 sm:py-2.5 hover:bg-gray-800 transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                <span class="hidden sm:inline">Add Category</span><span class="sm:hidden">Add</span>
            </button>
        </div>
    </header>

    <!-- Toast -->
    <div id="toast" class="toast fixed bottom-6 left-1/2 -translate-x-1/2 z-[60] bg-gray-900 text-white text-sm font-medium px-5 py-3 rounded-xl shadow-lg flex items-center gap-2 pointer-events-none">
        <svg class="w-4 h-4 text-green-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
        <span id="toast-msg">Saved!</span>
    </div>

    <?php if ($success): ?><div class="mx-4 sm:mx-6 mt-3 rounded-lg bg-green-50 border border-green-200 px-4 py-3 text-sm text-green-700"><?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
    <?php if ($error): ?><div class="mx-4 sm:mx-6 mt-3 rounded-lg bg-red-50 border border-red-200 px-4 py-3 text-sm text-red-700"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>

    <!-- Content -->
    <div class="flex-1 flex lg:overflow-hidden overflow-auto">

        <!-- LEFT: Builder (full width on mobile, flexible on desktop) -->
        <div class="flex-1 flex flex-col lg:overflow-hidden overflow-auto min-w-0">

            <!-- Empty state -->
            <?php if (empty($categories)): ?>
                <div class="flex-1 flex flex-col items-center justify-center text-center px-6" id="empty-state">
                    <svg class="w-16 h-16 text-gray-300 mx-auto mb-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/></svg>
                    <p class="text-gray-500 font-medium">No categories yet</p>
                    <p class="text-sm text-gray-400 mt-1">Add your first category to start building.</p>
                    <button onclick="openModal('add-cat')" class="mt-4 bg-gray-900 text-white text-sm font-semibold rounded-lg px-5 py-2.5 hover:bg-gray-800 transition">Add Category</button>
                </div>
            <?php endif; ?>

            <!-- Categories list -->
            <div class="flex-1 overflow-y-auto px-4 sm:px-6 py-4 sm:py-6 space-y-4 sm:space-y-5 hide-scroll" id="builder-list">
                <?php foreach ($categories as $cat): ?>
                    <?php $catItems = $grouped[$cat['id']] ?? []; ?>
                    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden" data-cat-id="<?= $cat['id'] ?>">
                        <!-- Category Header -->
                        <div class="flex items-center justify-between px-4 sm:px-5 py-3 sm:py-4 border-b border-gray-50 bg-gray-50/50">
                            <div class="flex items-center gap-2 sm:gap-3 min-w-0">
                                <div class="drag-handle cat-drag-handle flex items-center justify-center w-6 h-6 rounded-md hover:bg-gray-200 transition text-gray-300 hover:text-gray-500" title="Drag to reorder">
                                    <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><circle cx="9" cy="5" r="1.5"/><circle cx="15" cy="5" r="1.5"/><circle cx="9" cy="12" r="1.5"/><circle cx="15" cy="12" r="1.5"/><circle cx="9" cy="19" r="1.5"/><circle cx="15" cy="19" r="1.5"/></svg>
                                </div>
                                <h3 class="font-bold text-gray-900 text-sm truncate" id="cat-name-<?= $cat['id'] ?>"><?= htmlspecialchars($cat['name'], ENT_QUOTES, 'UTF-8') ?></h3>
                                <span class="text-[10px] text-gray-400 bg-gray-100 px-2 py-0.5 rounded-full flex-none"><?= count($catItems) ?></span>
                                <button onclick="renameCategory(<?= $cat['id'] ?>, '<?= htmlspecialchars($cat['name'], ENT_QUOTES, 'UTF-8') ?>')" class="text-gray-400 hover:text-gray-600 transition flex-none" title="Rename">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                </button>
                            </div>
                            <div class="flex items-center gap-1.5 sm:gap-2 flex-none">
                                <button onclick="openAddItem(<?= $cat['id'] ?>)" class="inline-flex items-center gap-1 text-[11px] sm:text-xs font-semibold px-2.5 sm:px-3 py-1.5 rounded-lg border border-gray-200 hover:bg-gray-50 transition">
                                    <svg class="w-3 h-3 sm:w-3.5 sm:h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                                    <span class="hidden sm:inline">Add Item</span><span class="sm:hidden">Add</span>
                                </button>
                                <button onclick="deleteCategory(<?= $cat['id'] ?>)" class="text-gray-400 hover:text-red-500 transition p-1" title="Delete">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                    </button>
                            </div>
                        </div>

                        <!-- Items -->
                        <div class="divide-y divide-gray-50" id="items-list-<?= $cat['id'] ?>">
                            <?php if (empty($catItems)): ?>
                                <div class="px-4 sm:px-5 py-5 text-center text-sm text-gray-400" id="empty-cat-<?= $cat['id'] ?>">No items yet. Click "Add Item".</div>
                            <?php endif; ?>

                            <?php foreach ($catItems as $item): ?>
                                <div class="flex items-center justify-between px-4 sm:px-5 py-3 hover:bg-gray-50/50 transition group <?= !$item['is_available'] ? 'opacity-40' : '' ?>" id="item-row-<?= $item['id'] ?>">
                                    <div class="flex items-center gap-2 sm:gap-3 min-w-0 flex-1">
                                        <div class="drag-handle item-drag-handle flex items-center justify-center w-5 h-5 rounded hover:bg-gray-200 transition text-gray-300 hover:text-gray-500 flex-shrink-0" title="Drag to reorder">
                                            <svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 24 24"><circle cx="9" cy="5" r="1.5"/><circle cx="15" cy="5" r="1.5"/><circle cx="9" cy="12" r="1.5"/><circle cx="15" cy="12" r="1.5"/><circle cx="9" cy="19" r="1.5"/><circle cx="15" cy="19" r="1.5"/></svg>
                                        </div>
                                        <?php if (!empty($item['image_url'])): ?>
                                            <img src="<?= htmlspecialchars($item['image_url'], ENT_QUOTES, 'UTF-8') ?>" alt="" class="w-11 h-11 sm:w-12 sm:h-12 rounded-xl object-cover flex-shrink-0 border border-gray-100" loading="lazy">
                                        <?php else: ?>
                                            <?php if ($item['is_veg']): ?><div class="veg flex-shrink-0"><i></i></div><?php else: ?><div class="nonveg flex-shrink-0"><i></i></div><?php endif; ?>
                                        <?php endif; ?>
                                        <div class="min-w-0">
                                            <p class="text-xs sm:text-sm font-semibold text-gray-900 truncate" id="item-name-<?= $item['id'] ?>"><?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?></p>
                                            <p class="text-[10px] sm:text-xs text-gray-500 truncate" id="item-portion-<?= $item['id'] ?>"><?= htmlspecialchars($item['portion_info'] ?? '', ENT_QUOTES, 'UTF-8') ?></p>
                                        </div>
                                    </div>
                                    <div class="flex items-center gap-2 sm:gap-3 flex-none">
                                        <span class="text-xs sm:text-sm font-bold whitespace-nowrap" style="color:<?= $themeHex ?>" id="item-price-<?= $item['id'] ?>"><?= htmlspecialchars(dm_money($item['price'], $restaurant), ENT_QUOTES, 'UTF-8') ?></span>
                                        <button onclick="toggleAvail(<?= $item['id'] ?>,this)" class="w-8 h-[18px] sm:w-9 sm:h-5 rounded-full transition <?= $item['is_available'] ? 'bg-green-500' : 'bg-gray-300' ?>" title="<?= $item['is_available'] ? 'Available' : 'Unavailable' ?>">
                                            <span class="block w-3.5 h-3.5 sm:w-4 sm:h-4 rounded-full bg-white shadow-sm transition" style="transform:translateX(<?= $item['is_available'] ? '14px' : '2px' ?>)"></span>
                                        </button>
                                        <button onclick='openEditItem(ITEM_DATA[<?= $item['id'] ?>])' class="text-gray-400 hover:text-gray-700 transition opacity-0 group-hover:opacity-100" title="Edit">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                        </button>
                                        <button onclick="deleteItem(<?= $item['id'] ?>,<?= $item['category_id'] ?>)" class="text-gray-400 hover:text-red-500 transition opacity-0 group-hover:opacity-100" title="Delete">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                                        </button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- RIGHT: Live Preview Desktop (matching live-preview design) -->
        <div class="hidden lg:flex w-[320px] xl:w-[360px] bg-gray-100 border-l border-gray-200 items-center justify-center flex-shrink-0 h-screen overflow-hidden">
            <div class="phone-frame relative" style="filter:drop-shadow(0 8px 30px rgba(0,0,0,0.15))">
                <div class="absolute inset-0 bg-black rounded-[38px] p-[8px] shadow-2xl border-[2.5px] border-gray-800">
                    <div class="absolute top-2 left-1/2 -translate-x-1/2 w-[80px] h-[20px] bg-black rounded-full z-10"></div>
                    <div class="phone-screen bg-[#FAF7F5] h-full rounded-[30px] overflow-y-auto relative" id="preview-phone">
                        <div class="relative px-3 pt-8 pb-4 ph-hero-grad">
                            <div class="inline-flex items-center gap-1 bg-white/15 backdrop-blur-sm rounded-full px-2 py-0.5 mb-2 border border-white/10">
                                <span class="w-1 h-1 rounded-full bg-green-400"></span>
                                <span class="text-[6px] tracking-[0.12em] uppercase font-semibold text-white/90"><?= $placeLabel ?></span>
                            </div>
                            <div class="flex items-center gap-2">
                                <div class="w-9 h-9 rounded-[12px] flex items-center justify-center flex-shrink-0 overflow-hidden">
                                    <?php if (!empty($restaurant['logo_url'])): ?>
                                        <img src="<?= htmlspecialchars($restaurant['logo_url'], ENT_QUOTES, 'UTF-8') ?>" alt="" class="w-full h-full object-contain">
                                    <?php else: ?>
                                        <span class="text-base font-bold text-white" style="font-family:'DM Serif Display',Georgia,serif"><?= strtoupper(mb_substr($restaurant['name'],0,1,'UTF-8')) ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="min-w-0">
                                    <h2 class="text-[15px] font-bold text-white leading-[1.1] tracking-tight truncate" style="font-family:'DM Serif Display',Georgia,serif"><?= htmlspecialchars($restaurant['name'], ENT_QUOTES, 'UTF-8') ?></h2>
                                    <div class="flex items-center gap-1 mt-0.5">
                                        <svg class="w-2 h-2 text-white/50 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M5.05 4.05a7 7 0 119.9 9.9L10 18.9l-4.95-4.95a7 7 0 010-9.9zM10 11a2 2 0 100-4 2 2 0 000 4z" clip-rule="evenodd"/></svg>
                                        <p class="text-[7px] text-white/50 truncate"><?= htmlspecialchars($restaurant['address'], ENT_QUOTES, 'UTF-8') ?></p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <svg class="relative -mt-[1px] w-full" viewBox="0 0 300 12" preserveAspectRatio="none" style="height:8px"><path d="M0,12 C60,3 240,12 300,12 L300,12 L0,12 Z" fill="#FAF7F5"/></svg>
                        <?php if ($promo): ?>
                            <div class="mx-2.5 mt-1.5 p-2 rounded-xl flex items-center gap-1.5 border" style="background:<?= $themeHex ?>08; border-color:<?= $themeHex ?>15">
                                <span class="flex-none text-[5px] font-extrabold px-1.5 py-0.5 rounded text-white uppercase" style="background:<?= $themeHex ?>">OFFER</span>
                                <p class="text-[6.5px] font-medium text-gray-600 leading-snug truncate"><?= htmlspecialchars($promo, ENT_QUOTES, 'UTF-8') ?></p>
                            </div>
                        <?php endif; ?>
                        <div class="flex gap-1 px-2.5 mt-2 overflow-x-auto hide-scroll pb-0.5" id="ph-cats">
                            <span class="ph-cat-pill active flex-none px-2.5 py-0.5 rounded-full text-[6px] font-bold" style="background:<?= $themeHex ?>;color:#fff">All</span>
                            <?php foreach ($categories as $cat): ?>
                                <?php if (empty($grouped[$cat['id']])) continue; ?>
                                <span class="ph-cat-pill flex-none px-2.5 py-0.5 rounded-full text-[6px] font-bold border" style="border-color:<?= $themeHex ?>25;color:<?= $themeHex ?>"><?= htmlspecialchars($cat['name'], ENT_QUOTES, 'UTF-8') ?></span>
                            <?php endforeach; ?>
                        </div>
                        <div class="pb-20" id="preview-content">
                            <?php foreach ($categories as $cat): ?>
                                <?php $ci = $grouped[$cat['id']] ?? []; if (empty($ci)) continue; ?>
                                <div class="ph-cat-section" data-ph-cat="<?= $cat['id'] ?>">
                                    <div class="ph-cat-hd">
                                        <div class="ph-cat-bar" style="background:<?= $themeHex ?>"></div>
                                        <h3 style="color:<?= $themeHex ?>" id="ph-preview-cat-<?= $cat['id'] ?>"><?= htmlspecialchars($cat['name'], ENT_QUOTES, 'UTF-8') ?></h3>
                                        <span class="ph-cat-n" style="background:<?= $themeHex ?>10;color:<?= $themeHex ?>"><?= count($ci) ?></span>
                                    </div>
                                    <div class="ph-cat-line"></div>
                                    <div class="px-2.5 mt-1.5 space-y-1.5">
                                    <?php foreach ($ci as $it): ?>
                                        <div class="ph-card <?= !$it['is_available'] ? 'hidden' : '' ?>" id="ph-item-<?= $it['id'] ?>" data-ph-id="<?= $it['id'] ?>" data-id="<?= $it['id'] ?>" data-name="<?= htmlspecialchars($it['name'], ENT_QUOTES, 'UTF-8') ?>" data-price="<?= (float)$it['price'] ?>">
                                            <div class="ph-card-img">
                                                <?php if (!empty($it['image_url'])): ?>
                                                    <img src="<?= htmlspecialchars($it['image_url'], ENT_QUOTES, 'UTF-8') ?>" alt="" loading="lazy">
                                                <?php else: ?>
                                                    <div class="no-photo"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#d4d4d4" stroke-width="1.5"><path d="M18 8h1a4 4 0 010 8h-1M2 8h16v9a4 4 0 01-4 4H6a4 4 0 01-4-4V8z"/><line x1="6" y1="1" x2="6" y2="4"/><line x1="10" y1="1" x2="10" y2="4"/><line x1="14" y1="1" x2="14" y2="4"/></svg></div>
                                                <?php endif; ?>
                                            </div>
                                            <div class="ph-card-body">
                                                <div>
                                                    <p class="ph-card-title" id="ph-item-name-<?= $it['id'] ?>"><?= htmlspecialchars($it['name'], ENT_QUOTES, 'UTF-8') ?></p>
                                                    <div class="ph-card-line"></div>
                                                    <?php if (!empty($it['portion_info'])): ?>
                                                        <p class="ph-card-sub" id="ph-item-portion-<?= $it['id'] ?>"><?= htmlspecialchars($it['portion_info'], ENT_QUOTES, 'UTF-8') ?></p>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="ph-card-foot">
                                                    <div class="ph-price">
                                                        <span class="sym"><?= $sym ?></span>
                                                        <span class="val" id="ph-item-price-<?= $it['id'] ?>"><?= number_format((float)$it['price'], 0) ?></span>
                                                    </div>
                                                    <div class="ph-action-wrap">
                                                        <button type="button" class="ph-btn-add" style="background:<?= $themeHex ?>" onclick="openAddItem(<?= $cat['id'] ?>)">
                                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 4v16m8-8H4"/></svg>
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
                            <?php if (empty($categories)): ?>
                                <div class="text-center py-16 text-gray-400 text-[8px]">Preview appears here</div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>

<!-- ═══ MOBILE PREVIEW DRAWER ═══ -->
<div id="preview-overlay" class="sidebar-overlay fixed inset-0 bg-black/40 z-40 lg:hidden" onclick="togglePreview()"></div>
<div id="preview-drawer" class="preview-drawer fixed top-0 right-0 h-full w-full sm:w-[400px] bg-gray-100 z-50 lg:hidden flex items-center justify-center shadow-xl">
    <button onclick="togglePreview()" class="absolute top-4 right-4 z-10 p-2 rounded-full bg-white shadow-md"><svg class="w-5 h-5 text-gray-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg></button>
    <div class="relative flex-shrink-0" style="width:320px; height:min(600px, calc(100vh - 80px));">
        <div class="absolute inset-0 bg-black rounded-[42px] p-[11px] shadow-2xl border-[3px] border-gray-800">
            <div class="absolute top-0 left-1/2 -translate-x-1/2 w-[110px] h-[26px] bg-black rounded-b-2xl z-10"></div>
            <div class="phone-screen bg-[#FAF7F5] h-full rounded-[32px] overflow-y-auto relative" id="preview-phone-mobile">
                <div class="relative px-3 pt-8 pb-4 ph-hero-grad" style="background:linear-gradient(165deg, <?= $themeHex ?> 0%, <?= $themeHex ?>bb 50%, <?= $themeHex ?>77 100%)">
                    <div class="inline-flex items-center gap-1 bg-white/15 backdrop-blur-sm rounded-full px-2 py-0.5 mb-2 border border-white/10">
                        <span class="w-1 h-1 rounded-full bg-green-400"></span>
                        <span class="text-[6px] tracking-[0.12em] uppercase font-semibold text-white/90"><?= $placeLabel ?></span>
                    </div>
                    <div class="flex items-center gap-2">
                        <div class="w-9 h-9 rounded-[12px] flex items-center justify-center flex-shrink-0 overflow-hidden">
                            <?php if (!empty($restaurant['logo_url'])): ?>
                                <img src="<?= htmlspecialchars($restaurant['logo_url'], ENT_QUOTES, 'UTF-8') ?>" alt="" class="w-full h-full object-contain">
                            <?php else: ?>
                                <span class="text-base font-bold text-white" style="font-family:'DM Serif Display',Georgia,serif"><?= strtoupper(mb_substr($restaurant['name'],0,1,'UTF-8')) ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="min-w-0">
                            <h2 class="text-[15px] font-bold text-white leading-[1.1] tracking-tight truncate" style="font-family:'DM Serif Display',Georgia,serif"><?= htmlspecialchars($restaurant['name'], ENT_QUOTES, 'UTF-8') ?></h2>
                            <div class="flex items-center gap-1 mt-0.5">
                                <svg class="w-2 h-2 text-white/50 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M5.05 4.05a7 7 0 119.9 9.9L10 18.9l-4.95-4.95a7 7 0 010-9.9zM10 11a2 2 0 100-4 2 2 0 000 4z" clip-rule="evenodd"/></svg>
                                <p class="text-[7px] text-white/50 truncate"><?= htmlspecialchars($restaurant['address'], ENT_QUOTES, 'UTF-8') ?></p>
                            </div>
                        </div>
                    </div>
                </div>
                <svg class="relative -mt-[1px] w-full" viewBox="0 0 300 12" preserveAspectRatio="none" style="height:8px"><path d="M0,12 C60,3 240,12 300,12 L300,12 L0,12 Z" fill="#FAF7F5"/></svg>
                <?php if ($promo): ?>
                    <div class="mx-2.5 mt-1.5 p-2 rounded-xl flex items-center gap-1.5 border" style="background:<?= $themeHex ?>08; border-color:<?= $themeHex ?>15">
                        <span class="flex-none text-[5px] font-extrabold px-1.5 py-0.5 rounded text-white uppercase" style="background:<?= $themeHex ?>">OFFER</span>
                        <p class="text-[6.5px] font-medium text-gray-600 leading-snug truncate"><?= htmlspecialchars($promo, ENT_QUOTES, 'UTF-8') ?></p>
                    </div>
                <?php endif; ?>
                <div class="flex gap-1 px-2.5 mt-2 overflow-x-auto hide-scroll pb-0.5" id="ph-cats-m">
                    <span class="ph-cat-pill active flex-none px-2.5 py-0.5 rounded-full text-[6px] font-bold" style="background:<?= $themeHex ?>;color:#fff">All</span>
                    <?php foreach ($categories as $cat): ?>
                        <?php if (empty($grouped[$cat['id']])) continue; ?>
                        <span class="ph-cat-pill flex-none px-2.5 py-0.5 rounded-full text-[6px] font-bold border" style="border-color:<?= $themeHex ?>25;color:<?= $themeHex ?>"><?= htmlspecialchars($cat['name'], ENT_QUOTES, 'UTF-8') ?></span>
                    <?php endforeach; ?>
                </div>
                <div class="pb-20" id="preview-content-mobile">
                    <?php foreach ($categories as $cat): ?>
                        <?php $ci = $grouped[$cat['id']] ?? []; if (empty($ci)) continue; ?>
                        <div class="ph-cat-section" data-ph-cat="<?= $cat['id'] ?>">
                            <div class="ph-cat-hd">
                                <div class="ph-cat-bar" style="background:<?= $themeHex ?>"></div>
                                <h3 style="color:<?= $themeHex ?>" id="ph-preview-cat-m-<?= $cat['id'] ?>"><?= htmlspecialchars($cat['name'], ENT_QUOTES, 'UTF-8') ?></h3>
                                <span class="ph-cat-n" style="background:<?= $themeHex ?>10;color:<?= $themeHex ?>"><?= count($ci) ?></span>
                            </div>
                            <div class="ph-cat-line"></div>
                            <div class="px-2.5 mt-1.5 space-y-1.5">
                            <?php foreach ($ci as $it): ?>
                                <div class="ph-card <?= !$it['is_available'] ? 'hidden' : '' ?>" id="ph-item-m-<?= $it['id'] ?>" data-ph-id="<?= $it['id'] ?>" data-id="<?= $it['id'] ?>" data-name="<?= htmlspecialchars($it['name'], ENT_QUOTES, 'UTF-8') ?>" data-price="<?= (float)$it['price'] ?>">
                                    <div class="ph-card-img" style="width:90px;height:72px">
                                        <?php if (!empty($it['image_url'])): ?>
                                            <img src="<?= htmlspecialchars($it['image_url'], ENT_QUOTES, 'UTF-8') ?>" alt="" loading="lazy">
                                        <?php else: ?>
                                            <div class="no-photo"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#d4d4d4" stroke-width="1.5"><path d="M18 8h1a4 4 0 010 8h-1M2 8h16v9a4 4 0 01-4 4H6a4 4 0 01-4-4V8z"/><line x1="6" y1="1" x2="6" y2="4"/><line x1="10" y1="1" x2="10" y2="4"/><line x1="14" y1="1" x2="14" y2="4"/></svg></div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="ph-card-body" style="padding:10px 11px 9px 12px">
                                        <div>
                                            <p class="ph-card-title" style="font-size:13px" id="ph-item-name-m-<?= $it['id'] ?>"><?= htmlspecialchars($it['name'], ENT_QUOTES, 'UTF-8') ?></p>
                                            <div class="ph-card-line" style="width:24px"></div>
                                            <?php if (!empty($it['portion_info'])): ?>
                                                <p class="ph-card-sub" style="font-size:9px" id="ph-item-portion-m-<?= $it['id'] ?>"><?= htmlspecialchars($it['portion_info'], ENT_QUOTES, 'UTF-8') ?></p>
                                            <?php endif; ?>
                                        </div>
                                        <div class="ph-card-foot">
                                            <div class="ph-price" style="font-size:13px">
                                                <span class="sym"><?= $sym ?></span>
                                                <span class="val" id="ph-item-price-m-<?= $it['id'] ?>"><?= number_format((float)$it['price'], 0) ?></span>
                                            </div>
                                            <div class="ph-action-wrap">
                                                <button type="button" class="ph-btn-add" style="background:<?= $themeHex ?>;padding:5px 10px 5px 8px;font-size:8px" onclick="openAddItem(<?= $cat['id'] ?>)">
                                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 4v16m8-8H4"/></svg>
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
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ═══ MODALS ═══ -->

<!-- Add Category -->
<div id="modal-add-cat" class="hidden fixed inset-0 z-[60] flex items-center justify-center bg-black/40 p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md p-5 sm:p-6">
        <h3 class="text-base font-bold text-gray-900 mb-4">Add Category</h3>
        <form>
            <input type="hidden" name="action" value="add_category">
            <input type="text" name="category_name" placeholder="e.g. COFFEE, STARTERS, DESSERTS..." required class="w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-gray-900 focus:border-transparent">
            <div class="flex gap-3 mt-4">
                <button type="button" onclick="closeModal('add-cat')" class="flex-1 border border-gray-300 rounded-xl py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50 transition">Cancel</button>
                <button type="submit" class="flex-1 bg-gray-900 text-white rounded-xl py-2.5 text-sm font-semibold hover:bg-gray-800 transition">Add</button>
            </div>
        </form>
    </div>
</div>

<!-- Add Item -->
<div id="modal-add-item" class="hidden fixed inset-0 z-[60] flex items-center justify-center bg-black/40 p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md p-5 sm:p-6 max-h-[90vh] overflow-y-auto">
        <h3 class="text-base font-bold text-gray-900 mb-4">Add Menu Item</h3>
        <form method="POST" id="form-add-item" onsubmit="submitAddItem(event)">
            <input type="hidden" name="action" value="add_item">
            <input type="hidden" name="item_category" id="add-item-cat-id" value="">
            <label class="block text-xs font-semibold text-gray-700 mb-1.5">Category</label>
            <div id="add-item-cat-label" class="w-full rounded-xl bg-gray-50 border border-gray-200 px-4 py-2.5 text-sm text-gray-700 font-medium mb-3"></div>
            <label class="block text-xs font-semibold text-gray-700 mb-1.5">Item Name</label>
            <input type="text" name="item_name" required placeholder="e.g. Cappuccino" class="w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-gray-900 mb-3">
            <label class="block text-xs font-semibold text-gray-700 mb-1.5">Portion / Info</label>
            <input type="text" name="item_portion" placeholder="e.g. Medium · 120 kcal" class="w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-gray-900 mb-3">
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1.5">Price (<?= $sym ?>)</label>
                    <input type="number" name="item_price" step="0.01" min="0" required placeholder="0.00" class="w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-gray-900">
                </div>
                <div class="flex items-end pb-1">
                    <label class="flex items-center gap-2 cursor-pointer"><input type="checkbox" name="item_veg" value="1" checked class="w-4 h-4 rounded border-gray-300"><span class="text-sm text-gray-700">Veg</span></label>
                </div>
            </div>
            <div class="mt-3">
                <label class="block text-xs font-semibold text-gray-700 mb-1.5">Image (optional)</label>
                <div class="flex items-center gap-3">
                    <label class="flex-1 flex items-center justify-center gap-2 px-4 py-3 rounded-xl border-2 border-dashed border-gray-300 hover:border-gray-400 cursor-pointer transition" id="add-item-img-label">
                        <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.409a2.25 2.25 0 013.182 0l2.909 2.909M3.75 21h16.5a2.25 2.25 0 002.25-2.25V5.25A2.25 2.25 0 0020.25 3H3.75A2.25 2.25 0 001.5 5.25v13.5A2.25 2.25 0 003.75 21z"/></svg>
                        <span class="text-xs text-gray-500">Choose image</span>
                        <input type="file" name="item_image" accept="image/*" class="hidden" id="add-item-img-input" onchange="previewAddImage(this)">
                    </label>
                    <div id="add-item-img-preview" class="w-14 h-14 rounded-xl overflow-hidden border border-gray-200 flex-shrink-0 hidden">
                        <img src="" alt="" class="w-full h-full object-cover">
                    </div>
                </div>
            </div>
            <div class="flex gap-3 mt-5">
                <button type="button" onclick="closeModal('add-item')" class="flex-1 border border-gray-300 rounded-xl py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50 transition">Cancel</button>
                <button type="submit" class="flex-1 bg-gray-900 text-white rounded-xl py-2.5 text-sm font-semibold hover:bg-gray-800 transition">Add Item</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Item -->
<div id="modal-edit-item" class="hidden fixed inset-0 z-[60] flex items-center justify-center bg-black/40 p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md p-5 sm:p-6 max-h-[90vh] overflow-y-auto">
        <h3 class="text-base font-bold text-gray-900 mb-4">Edit Menu Item</h3>
        <form id="form-edit-item" onsubmit="submitEditItem(event)">
            <input type="hidden" name="action" value="edit_item">
            <input type="hidden" name="item_id" id="edit-item-id" value="">
            <label class="block text-xs font-semibold text-gray-700 mb-1.5">Item Name</label>
            <input type="text" name="name" id="edit-item-name" required class="w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-gray-900 mb-3">
            <label class="block text-xs font-semibold text-gray-700 mb-1.5">Portion / Info</label>
            <input type="text" name="portion_info" id="edit-item-portion" class="w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-gray-900 mb-3">
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1.5">Price (<?= $sym ?>)</label>
                    <input type="number" name="price" id="edit-item-price" step="0.01" min="0" required class="w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-gray-900">
                </div>
                <div class="flex items-end pb-1">
                    <label class="flex items-center gap-2 cursor-pointer"><input type="checkbox" name="is_veg" id="edit-item-veg" value="1" class="w-4 h-4 rounded border-gray-300"><span class="text-sm text-gray-700">Veg</span></label>
                </div>
            </div>
            <div class="mt-3">
                <label class="block text-xs font-semibold text-gray-700 mb-1.5">Image (optional)</label>
                <div class="flex items-center gap-3">
                    <label class="flex-1 flex items-center justify-center gap-2 px-4 py-3 rounded-xl border-2 border-dashed border-gray-300 hover:border-gray-400 cursor-pointer transition" id="edit-item-img-label">
                        <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.409a2.25 2.25 0 013.182 0l2.909 2.909M3.75 21h16.5a2.25 2.25 0 002.25-2.25V5.25A2.25 2.25 0 0020.25 3H3.75A2.25 2.25 0 001.5 5.25v13.5A2.25 2.25 0 003.75 21z"/></svg>
                        <span class="text-xs text-gray-500">Choose image</span>
                        <input type="file" name="item_image" accept="image/*" class="hidden" id="edit-item-img-input" onchange="previewEditImage(this)">
                    </label>
                    <div id="edit-item-img-preview" class="w-14 h-14 rounded-xl overflow-hidden border border-gray-200 flex-shrink-0 hidden">
                        <img src="" alt="" class="w-full h-full object-cover">
                    </div>
                </div>
            </div>
            <div class="flex gap-3 mt-5">
                <button type="button" onclick="closeModal('edit-item')" class="flex-1 border border-gray-300 rounded-xl py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50 transition">Cancel</button>
                <button type="submit" class="flex-1 bg-gray-900 text-white rounded-xl py-2.5 text-sm font-semibold hover:bg-gray-800 transition">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<!-- Rename Category -->
<div id="modal-rename-cat" class="hidden fixed inset-0 z-[60] flex items-center justify-center bg-black/40 p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md p-5 sm:p-6">
        <h3 class="text-base font-bold text-gray-900 mb-4">Rename Category</h3>
        <form onsubmit="submitRenameCategory(event)">
            <input type="hidden" id="rename-cat-id" value="">
            <input type="text" id="rename-cat-name" required class="w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-gray-900">
            <div class="flex gap-3 mt-4">
                <button type="button" onclick="closeModal('rename-cat')" class="flex-1 border border-gray-300 rounded-xl py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50 transition">Cancel</button>
                <button type="submit" class="flex-1 bg-gray-900 text-white rounded-xl py-2.5 text-sm font-semibold hover:bg-gray-800 transition">Rename</button>
            </div>
        </form>
    </div>
</div>

</div><!-- /flex layout -->

<script>
const THEME = <?= json_encode($themeHex) ?>;
const SYM   = <?= json_encode($symPrefix) ?>;
const CSRF_TOKEN = <?= json_encode($_SESSION['csrf_token'] ?? '') ?>;
const REST_NAME = <?= json_encode($restaurant['name']) ?>;
const PLACE_LABEL = <?= json_encode($placeLabel) ?>;
const LOGO_URL = <?= json_encode($restaurant['logo_url'] ?? '') ?>;
const ADDR = <?= json_encode($restaurant['address']) ?>;
const PROMO = <?= json_encode($promo) ?>;
const ITEM_DATA = {};
<?php foreach ($items as $it): ?>
ITEM_DATA[<?= (int)$it['id'] ?>] = <?= json_encode($it, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
<?php endforeach; ?>

function toggleSidebar() {
    document.getElementById('sidebar-overlay').classList.toggle('open');
    document.getElementById('sidebar-mobile').classList.toggle('open');
}
function togglePreview() {
    document.getElementById('preview-overlay').classList.toggle('open');
    document.getElementById('preview-drawer').classList.toggle('open');
}
function openModal(id)   { document.getElementById('modal-'+id).classList.remove('hidden'); }
function closeModal(id)  { document.getElementById('modal-'+id).classList.add('hidden'); }

let toastTimer;
function showToast(msg) {
    clearTimeout(toastTimer);
    document.getElementById('toast-msg').textContent = msg;
    document.getElementById('toast').classList.add('show');
    toastTimer = setTimeout(() => document.getElementById('toast').classList.remove('show'), 2500);
}

function showImgError(msg) {
    document.getElementById('img-error-msg').textContent = msg;
    document.getElementById('img-error-modal').classList.remove('hidden');
}

const IMG_ALLOWED = ['jpg','jpeg','png','webp','gif'];
const IMG_MAX = 5*1024*1024;
function validateImg(f) {
    if (!f) return null;
    const ext = f.name.split('.').pop().toLowerCase();
    if (!IMG_ALLOWED.includes(ext)) return 'Invalid format. Use JPG, PNG, WebP or GIF.';
    if (f.size > IMG_MAX) return 'File too large ('+(f.size/1048576).toFixed(1)+'MB). Max 5 MB.';
    return null;
}

function openAddItem(catId) {
    document.getElementById('add-item-cat-id').value = catId;
    const catName = document.getElementById('cat-name-'+catId);
    document.getElementById('add-item-cat-label').textContent = catName ? catName.textContent : 'Category';
    document.getElementById('add-item-img-input').value = '';
    const p = document.getElementById('add-item-img-preview');
    p.classList.add('hidden'); p.querySelector('img').src = '';
    openModal('add-item');
    setTimeout(() => { const nameInput = document.querySelector('#form-add-item input[name="item_name"]'); if(nameInput) nameInput.focus(); }, 100);
}

function previewAddImage(input) {
    const prev = document.getElementById('add-item-img-preview');
    if (input.files && input.files[0]) {
        const err = validateImg(input.files[0]);
        if (err) { input.value=''; showImgError(err); return; }
        const r = new FileReader();
        r.onload = e => { prev.querySelector('img').src=e.target.result; prev.classList.remove('hidden'); };
        r.readAsDataURL(input.files[0]);
    }
}
function previewEditImage(input) {
    const prev = document.getElementById('edit-item-img-preview');
    if (input.files && input.files[0]) {
        const err = validateImg(input.files[0]);
        if (err) { input.value=''; showImgError(err); return; }
        const r = new FileReader();
        r.onload = e => { prev.querySelector('img').src=e.target.result; prev.classList.remove('hidden'); };
        r.readAsDataURL(input.files[0]);
    }
}

async function uploadItemImage(itemId, file) {
    const err = validateImg(file);
    if (err) { showImgError(err); return {ok:false}; }
    const fd = new FormData();
    fd.append('action','upload_image'); fd.append('item_id',itemId); fd.append('image',file);
    fd.append('_token', CSRF_TOKEN);
    const r = await fetch('',{method:'POST',body:fd,credentials:'same-origin'});
    const d = await r.json();
    if (!d.ok) showImgError(d.err||'Upload failed.');
    return d;
}

// -- Helper: send POST and return JSON --
async function postAJAX(fd) {
    fd.append('_token', CSRF_TOKEN);
    const r = await fetch('',{method:'POST',body:fd,credentials:'same-origin'});
    return await r.json();
}

// ══════════════════════════════════════
//  PREVIEW HELPERS (desktop + mobile)
// ══════════════════════════════════════

function phItemCard(it, size) {
    const m = size === 'm';
    const pfx = m ? 'ph-item-m-' : 'ph-item-';
    const imgW = m ? 'width:90px;height:72px' : '';
    const bodyPad = m ? 'padding:10px 11px 9px 12px' : '';
    const titleSize = m ? 'font-size:13px' : '';
    const lineWidth = m ? 'width:24px' : '';
    const subSize = m ? 'font-size:9px' : '';
    const priceSize = m ? 'font-size:13px' : '';
    const btnStyle = m ? 'padding:5px 10px 5px 8px;font-size:8px' : '';
    const hasImg = it.image_url
        ? `<img src="${it.image_url}" alt="" loading="lazy">`
        : `<div class="no-photo"><svg width="${m?20:16}" height="${m?20:16}" viewBox="0 0 24 24" fill="none" stroke="#d4d4d4" stroke-width="1.5"><path d="M18 8h1a4 4 0 010 8h-1M2 8h16v9a4 4 0 01-4 4H6a4 4 0 01-4-4V8z"/><line x1="6" y1="1" x2="6" y2="4"/><line x1="10" y1="1" x2="10" y2="4"/><line x1="14" y1="1" x2="14" y2="4"/></svg></div>`;
    const portion = it.portion_info ? `<p class="ph-card-sub" style="${subSize}" id="${pfx}portion-${it.id}">${esc(it.portion_info)}</p>` : '';
    return `<div class="ph-card" id="${pfx}${it.id}" data-ph-id="${it.id}" data-id="${it.id}" data-name="${esc(it.name)}" data-price="${Number(it.price)}">
        <div class="ph-card-img" style="${imgW}">${hasImg}</div>
        <div class="ph-card-body" style="${bodyPad}">
            <div>
                <p class="ph-card-title" style="${titleSize}" id="${pfx}name-${it.id}">${esc(it.name)}</p>
                <div class="ph-card-line" style="${lineWidth}"></div>
                ${portion}
            </div>
            <div class="ph-card-foot">
                <div class="ph-price" style="${priceSize}"><span class="sym">${SYM}</span><span class="val" id="${pfx}price-${it.id}">${Number(it.price).toFixed(0)}</span></div>
                <div class="ph-action-wrap">
                    <button type="button" class="ph-btn-add" style="background:${THEME};${btnStyle}" onclick="openAddItem(${it.category_id})">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 4v16m8-8H4"/></svg>
                        Add
                    </button>
                </div>
            </div>
        </div>
    </div>`;
}

function esc(s) { const d=document.createElement('div'); d.textContent=s; return d.innerHTML; }

function insertPreviewItem(it) {
    ['','m-'].forEach((pfx,idx) => {
        const container = idx===0 ? document.getElementById('preview-content') : document.getElementById('preview-content-mobile');
        if (!container) return;
        let section = container.querySelector(`.ph-cat-section[data-ph-cat="${it.category_id}"]`);
        if (!section) {
            section = document.createElement('div');
            section.className = 'ph-cat-section';
            section.dataset.phCat = it.category_id;
            const cardDiv = document.createElement('div');
            cardDiv.className = 'px-2.5 mt-1.5 space-y-1.5';
            const hdr = `<div class="ph-cat-hd"><div class="ph-cat-bar" style="background:${THEME}"></div><h3 style="color:${THEME}" id="ph-preview-cat${pfx?'-'+pfx:''}${it.category_id}">${esc(it.name)}</h3><span class="ph-cat-n" style="background:${THEME}10;color:${THEME}">0</span></div><div class="ph-cat-line"></div>`;
            section.innerHTML = hdr;
            section.appendChild(cardDiv);
            container.appendChild(section);
        }
        const cardDiv = section.querySelector('.px-2\\.5') || section.querySelector('div[class*="px-2"]');
        if (!cardDiv) {
            const nd = document.createElement('div');
            nd.className = 'px-2.5 mt-1.5 space-y-1.5';
            section.appendChild(nd);
        }
        const target = section.querySelector('.px-2\\.5') || section.querySelector('div[class*="px-2"]') || section;
        const tmp = document.createElement('div');
        tmp.innerHTML = phItemCard(it, idx===0?'d':'m');
        const card = tmp.firstElementChild;
        target.appendChild(card);
        // Update count
        const countEl = section.querySelector('.ph-cat-n');
        if (countEl) countEl.textContent = target.querySelectorAll('.ph-card').length;
    });
}

function removePreviewItem(id) {
    document.querySelectorAll(`[data-ph-id="${id}"]`).forEach(el => el.remove());
    document.querySelectorAll('.ph-cat-section').forEach(sec => {
        if (sec.querySelectorAll('.ph-card').length === 0) sec.remove();
    });
}

function updatePreviewItem(id, data) {
    ['ph-item-','ph-item-m-'].forEach(pfx => {
        const el = document.getElementById(pfx+id);
        if (!el) return;
        if (data.name) { const n = el.querySelector('[id$="name-'+id+'"]'); if(n) n.textContent = data.name; }
        if (data.portion !== undefined) { const p = el.querySelector('[id$="portion-'+id+'"]'); if(p) p.textContent = data.portion || ''; }
        if (data.price) { const pr = el.querySelector('[id$="price-'+id+'"]'); if(pr) pr.textContent = SYM+Number(data.price).toFixed(0); }
        if (data.image_url) { const img = el.querySelector('img'); if(img) img.src=data.image_url; }
    });
}

// ══════════════════════════════════════
//  ADD CATEGORY
// ══════════════════════════════════════
document.querySelector('#modal-add-cat form').addEventListener('submit', async function(e) {
    e.preventDefault();
    const fd = new FormData(this);
    fd.set('action','add_category');
    const d = await postAJAX(fd);
    if (d.ok) {
        closeModal('add-cat');
        // Add to builder list
        const list = document.getElementById('builder-list');
        const empty = document.getElementById('empty-state');
        if (empty) empty.remove();
        list.insertAdjacentHTML('beforeend', newCatHTML(d));
        // Add to preview
        addPreviewCat(d);
        this.reset();
        showToast('Category added');
    }
});

function newCatHTML(d) {
    return `<div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden" data-cat-id="${d.id}" id="cat-block-${d.id}">
        <div class="flex items-center justify-between px-4 sm:px-5 py-3 sm:py-4 border-b border-gray-50 bg-gray-50/50">
            <div class="flex items-center gap-2 sm:gap-3 min-w-0">
                <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
                <h3 class="font-bold text-gray-900 text-sm truncate" id="cat-name-${d.id}">${esc(d.name)}</h3>
                <span class="text-[10px] text-gray-400 bg-gray-100 px-2 py-0.5 rounded-full flex-none">0</span>
                <button onclick="renameCategory(${d.id},'${esc(d.name)}')" class="text-gray-400 hover:text-gray-600 transition flex-none" title="Rename"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg></button>
            </div>
            <div class="flex items-center gap-1.5 sm:gap-2 flex-none">
                <button onclick="openAddItem(${d.id})" class="inline-flex items-center gap-1 text-[11px] sm:text-xs font-semibold px-2.5 sm:px-3 py-1.5 rounded-lg border border-gray-200 hover:bg-gray-50 transition"><svg class="w-3 h-3 sm:w-3.5 sm:h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg><span class="hidden sm:inline">Add Item</span><span class="sm:hidden">Add</span></button>
                <button onclick="deleteCategory(${d.id})" class="text-gray-400 hover:text-red-500 transition p-1" title="Delete"><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg></button>
            </div>
        </div>
        <div class="divide-y divide-gray-50" id="items-list-${d.id}"></div>
    </div>`;
}

function addPreviewCat(d) {
    // Add category pill to phone header
    const catsBar = document.getElementById('ph-cats');
    if (catsBar) {
        const pill = document.createElement('span');
        pill.className = 'ph-cat-pill flex-none px-2.5 py-0.5 rounded-full text-[6px] font-bold border';
        pill.style.borderColor = THEME + '25';
        pill.style.color = THEME;
        pill.textContent = d.name;
        pill.dataset.phPillCat = d.id;
        catsBar.appendChild(pill);
    }
    const catsBarM = document.getElementById('ph-cats-m');
    if (catsBarM) {
        const pill = document.createElement('span');
        pill.className = 'ph-cat-pill flex-none px-2.5 py-0.5 rounded-full text-[6px] font-bold border';
        pill.style.borderColor = THEME + '25';
        pill.style.color = THEME;
        pill.textContent = d.name;
        pill.dataset.phPillCat = d.id;
        catsBarM.appendChild(pill);
    }
    ['preview-content','preview-content-mobile'].forEach((cid,idx) => {
        const c = document.getElementById(cid);
        if (!c) return;
        const sec = document.createElement('div');
        sec.className = 'ph-cat-section';
        sec.dataset.phCat = d.id;
        const cardDiv = document.createElement('div');
        cardDiv.className = 'px-2.5 mt-1.5 space-y-1.5';
        sec.innerHTML = `<div class="ph-cat-hd"><div class="ph-cat-bar" style="background:${THEME}"></div><h3 style="color:${THEME}" id="ph-preview-cat${idx===1?'-m':''}-${d.id}">${esc(d.name)}</h3><span class="ph-cat-n" style="background:${THEME}10;color:${THEME}">0</span></div><div class="ph-cat-line"></div>`;
        sec.appendChild(cardDiv);
        c.appendChild(sec);
    });
}

// ══════════════════════════════════════
//  DELETE CATEGORY
// ══════════════════════════════════════
async function deleteCategory(catId) {
    if (!confirm('Delete this category and all its items?')) return;
    const fd = new FormData();
    fd.append('action','delete_category'); fd.append('category_id', catId);
    const d = await postAJAX(fd);
    if (d.ok) {
        const block = document.querySelector(`[data-cat-id="${catId}"]`);
        if (block) block.remove();
        document.querySelectorAll(`.ph-cat-section[data-ph-cat="${catId}"]`).forEach(el => el.remove());
        showToast('Category deleted');
    }
}

// ══════════════════════════════════════
//  ADD ITEM
// ══════════════════════════════════════
async function submitAddItem(e) {
    e.preventDefault();
    const form = document.getElementById('form-add-item');
    const fd = new FormData(form);
    const imgInput = document.getElementById('add-item-img-input');
    const file = imgInput.files[0];
    fd.set('item_category', document.getElementById('add-item-cat-id').value);
    const d = await postAJAX(fd);
    if (d.ok) {
        if (file) {
            const imgR = await uploadItemImage(d.id, file);
            if (imgR.ok) d.image_url = imgR.url;
        }
        // Add to item data map
        ITEM_DATA[d.id] = {id:d.id, category_id:Number(d.category_id), restaurant_id:0, name:d.name, portion_info:d.portion||'', price:Number(d.price), is_veg:d.veg, is_available:1, image_url:d.image_url||null};
        closeModal('add-item');
        // Add to builder list
        const list = document.getElementById('items-list-'+d.category_id);
        const emptyEl = document.getElementById('empty-cat-'+d.category_id);
        if (emptyEl) emptyEl.remove();
        if (list) list.insertAdjacentHTML('beforeend', newItemRowHTML(d));
        // Add to preview
        insertPreviewItem(d);
        // Update count badge
        updateCatCount(d.category_id, 1);
        form.reset();
        showToast('Item added');
    }
}

function newItemRowHTML(d) {
    const imgHtml = d.image_url ? `<img src="${esc(d.image_url)}" alt="" class="w-11 h-11 sm:w-12 sm:h-12 rounded-xl object-cover flex-shrink-0 border border-gray-100" loading="lazy">` :
        (d.veg ? '<div class="veg flex-shrink-0"><i></i></div>' : '<div class="nonveg flex-shrink-0"><i></i></div>');
    return `<div class="flex items-center justify-between px-4 sm:px-5 py-3 hover:bg-gray-50/50 transition group" id="item-row-${d.id}">
        <div class="flex items-center gap-2 sm:gap-3 min-w-0 flex-1">
            <div class="drag-handle item-drag-handle flex items-center justify-center w-5 h-5 rounded hover:bg-gray-200 transition text-gray-300 hover:text-gray-500 flex-shrink-0" title="Drag to reorder">
                <svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 24 24"><circle cx="9" cy="5" r="1.5"/><circle cx="15" cy="5" r="1.5"/><circle cx="9" cy="12" r="1.5"/><circle cx="15" cy="12" r="1.5"/><circle cx="9" cy="19" r="1.5"/><circle cx="15" cy="19" r="1.5"/></svg>
            </div>
            ${imgHtml}
            <div class="min-w-0">
                <p class="text-xs sm:text-sm font-semibold text-gray-900 truncate" id="item-name-${d.id}">${esc(d.name)}</p>
                <p class="text-[10px] sm:text-xs text-gray-500 truncate" id="item-portion-${d.id}">${esc(d.portion||'')}</p>
            </div>
        </div>
        <div class="flex items-center gap-2 sm:gap-3 flex-none">
            <span class="text-xs sm:text-sm font-bold whitespace-nowrap" style="color:${THEME}" id="item-price-${d.id}">${SYM}${Number(d.price).toFixed(0)}</span>
            <button onclick="toggleAvail(${d.id},this)" class="w-8 h-[18px] sm:w-9 sm:h-5 rounded-full bg-green-500 transition" title="Available"><span class="block w-3.5 h-3.5 sm:w-4 sm:h-4 rounded-full bg-white shadow-sm transition" style="transform:translateX(14px)"></span></button>
            <button onclick='openEditItem(ITEM_DATA[${d.id}])' class="text-gray-400 hover:text-gray-700 transition opacity-0 group-hover:opacity-100" title="Edit"><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg></button>
            <button onclick="deleteItem(${d.id},${d.category_id})" class="text-gray-400 hover:text-red-500 transition opacity-0 group-hover:opacity-100" title="Delete"><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg></button>
        </div>
    </div>`;
}

function updateCatCount(catId, delta) {
    const block = document.querySelector(`[data-cat-id="${catId}"]`);
    if (!block) return;
    const badge = block.querySelector('span.text-\\[10px\\]');
    if (badge) { const n = parseInt(badge.textContent)||0; badge.textContent = Math.max(0,n+delta); }
    // Update preview count
    ['ph-preview-cat-','ph-preview-cat-m-'].forEach(pfx => {
        const h = document.getElementById(pfx+catId);
        if (h && h.nextElementSibling) h.nextElementSibling.textContent = Math.max(0,(parseInt(h.nextElementSibling.textContent)||0)+delta);
    });
}

// ══════════════════════════════════════
//  EDIT ITEM
// ══════════════════════════════════════
function openEditItem(item) {
    document.getElementById('edit-item-id').value    = item.id;
    document.getElementById('edit-item-name').value  = item.name;
    document.getElementById('edit-item-portion').value = item.portion_info || '';
    document.getElementById('edit-item-price').value = item.price;
    document.getElementById('edit-item-veg').checked = parseInt(item.is_veg) === 1;
    const prev = document.getElementById('edit-item-img-preview');
    if (item.image_url) { prev.querySelector('img').src=item.image_url; prev.classList.remove('hidden'); }
    else { prev.classList.add('hidden'); prev.querySelector('img').src=''; }
    document.getElementById('edit-item-img-input').value = '';
    openModal('edit-item');
}

async function submitEditItem(e) {
    e.preventDefault();
    const form = document.getElementById('form-edit-item');
    const fd = new FormData(form);
    const imgInput = document.getElementById('edit-item-img-input');
    const file = imgInput.files[0];
    const d = await postAJAX(fd);
    if (d.ok) {
        const id = fd.get('item_id');
        // Update item data map
        if (ITEM_DATA[id]) {
            ITEM_DATA[id].name = d.name;
            ITEM_DATA[id].portion_info = d.portion;
            ITEM_DATA[id].price = Number(d.price);
            ITEM_DATA[id].is_veg = d.veg;
        }
        // Update builder row
        const n = document.getElementById('item-name-'+id); if(n) n.textContent = d.name;
        const p = document.getElementById('item-portion-'+id); if(p) p.textContent = d.portion;
        const pr = document.getElementById('item-price-'+id); if(pr) pr.textContent = SYM+Number(d.price).toFixed(0);
        if (file) {
            const imgR = await uploadItemImage(id, file);
            if (imgR.ok) {
                const rowImg = document.querySelector('#item-row-'+id+' img');
                if (rowImg) rowImg.src = imgR.url;
                else {
                    const vegEl = document.querySelector('#item-row-'+id+' .veg, #item-row-'+id+' .nonveg');
                    if (vegEl) { const img=document.createElement('img'); img.src=imgR.url; img.alt=''; img.className='w-11 h-11 sm:w-12 sm:h-12 rounded-xl object-cover flex-shrink-0 border border-gray-100'; img.loading='lazy'; vegEl.replaceWith(img); }
                }
                if (ITEM_DATA[id]) ITEM_DATA[id].image_url = imgR.url;
                d.image_url = imgR.url;
            }
        }
        // Update preview
        updatePreviewItem(id, {name:d.name, portion:d.portion, price:d.price, image_url:d.image_url});
        closeModal('edit-item');
        showToast('Item updated');
    }
}

// ══════════════════════════════════════
//  DELETE ITEM
// ══════════════════════════════════════
async function deleteItem(itemId, catId) {
    if (!confirm('Delete this item?')) return;
    const fd = new FormData();
    fd.append('action','delete_item'); fd.append('item_id', itemId);
    const d = await postAJAX(fd);
    if (d.ok) {
        const row = document.getElementById('item-row-'+itemId);
        if (row) row.remove();
        removePreviewItem(itemId);
        updateCatCount(catId, -1);
        delete ITEM_DATA[itemId];
        showToast('Item deleted');
    }
}

// ══════════════════════════════════════
//  TOGGLE AVAILABILITY
// ══════════════════════════════════════
async function toggleAvail(itemId, btn) {
    const fd = new FormData();
    fd.append('action','toggle_available'); fd.append('item_id', itemId);
    const d = await postAJAX(fd);
    if (d.ok) {
        const dot = btn.querySelector('span');
        if (d.is_available) {
            btn.classList.remove('bg-gray-300');
            btn.classList.add('bg-green-500');
            dot.style.transform = 'translateX(14px)';
            btn.title = 'Available';
        } else {
            btn.classList.remove('bg-green-500');
            btn.classList.add('bg-gray-300');
            dot.style.transform = 'translateX(2px)';
            btn.title = 'Unavailable';
        }
        const row = document.getElementById('item-row-' + itemId);
        if (row) row.classList.toggle('opacity-40', !d.is_available);
        ['ph-item-', 'ph-item-m-'].forEach(pfx => {
            const el = document.getElementById(pfx + itemId);
            if (el) el.classList.toggle('hidden', !d.is_available);
        });
    }
}

// ══════════════════════════════════════
//  RENAME CATEGORY
// ══════════════════════════════════════
function renameCategory(id, name) {
    document.getElementById('rename-cat-id').value = id;
    document.getElementById('rename-cat-name').value = name;
    openModal('rename-cat');
}

async function submitRenameCategory(e) {
    e.preventDefault();
    const id   = document.getElementById('rename-cat-id').value;
    const name = document.getElementById('rename-cat-name').value;
    const fd = new FormData();
    fd.append('action','rename_category'); fd.append('category_id',id); fd.append('name',name);
    const d = await postAJAX(fd);
    if (d.ok) {
        const cn = document.getElementById('cat-name-'+id); if(cn) cn.textContent = name;
        ['ph-preview-cat-','ph-preview-cat-m-'].forEach(pfx => { const h=document.getElementById(pfx+id); if(h) h.textContent=name; });
        closeModal('rename-cat');
        showToast('Category renamed');
    }
}

document.querySelectorAll('.nav-item').forEach(item => {
    item.addEventListener('click', () => {
        document.querySelectorAll('.nav-item').forEach(n => n.classList.remove('active'));
        item.classList.add('active');
    });
});
document.querySelectorAll('[id^="modal-"]').forEach(m => {
    m.addEventListener('click', e => { if (e.target === m) m.classList.add('hidden'); });
});

// ══════════════════════════════════════
//  DRAG & DROP (SortableJS)
// ══════════════════════════════════════
(function initDragDrop() {
    const builderList = document.getElementById('builder-list');
    if (!builderList) return;

    // ── Categories sortable ──
    Sortable.create(builderList, {
        handle: '.cat-drag-handle',
        animation: 200,
        ghostClass: 'cat-drag-ghost',
        chosenClass: 'sortable-chosen',
        dragClass: 'sortable-drag',
        easing: 'cubic-bezier(0.22, 1, 0.36, 1)',
        onEnd: function() {
            const catIds = [...builderList.querySelectorAll('[data-cat-id]')]
                .map(el => el.dataset.catId).join(',');
            postAJAX_order('categories', catIds);
            syncCategoryOrder();
        }
    });

    // ── Items sortable (per category) ──
    function initItemSortables() {
        builderList.querySelectorAll('[id^="items-list-"]').forEach(list => {
            if (list._sortable) return;
            list._sortable = Sortable.create(list, {
                group: 'menu-items',
                handle: '.item-drag-handle',
                animation: 180,
                ghostClass: 'item-drag-ghost',
                chosenClass: 'sortable-chosen',
                dragClass: 'sortable-drag',
                easing: 'cubic-bezier(0.22, 1, 0.36, 1)',
                onEnd: function(evt) {
                    const fromCatId = evt.from.id.replace('items-list-', '');
                    const toCatId = evt.to.id.replace('items-list-', '');
                    const itemId = evt.item.id.replace('item-row-', '');

                    // If moved to a different category
                    if (fromCatId !== toCatId) {
                        postAJAX(JSON.stringify({action:'move_item', item_id: itemId, new_category_id: toCatId}));
                        // Update category counts
                        updateCatCount(parseInt(fromCatId), -1);
                        updateCatCount(parseInt(toCatId), 1);
                        // Update ITEM_DATA
                        if (ITEM_DATA[itemId]) ITEM_DATA[itemId].category_id = parseInt(toCatId);
                    }

                    // Save new order for the target category
                    const itemIds = [...evt.to.querySelectorAll('[id^="item-row-"]')]
                        .map(el => el.id.replace('item-row-', '')).join(',');
                    postAJAX_order('items', itemIds);

                    // Also save order for source if different
                    if (fromCatId !== toCatId) {
                        const srcIds = [...evt.from.querySelectorAll('[id^="item-row-"]')]
                            .map(el => el.id.replace('item-row-', '')).join(',');
                        postAJAX_order('items', srcIds);
                    }
                }
            });
        });
    }

    initItemSortables();

    // Re-init after adding new categories/items
    const origAddCat = window._origAddCatHandler;
    const observer = new MutationObserver(() => {
        initItemSortables();
    });
    observer.observe(builderList, { childList: true, subtree: true });
})();

async function postAJAX_order(type, ids) {
    const fd = new FormData();
    fd.append('action', 'save_order');
    fd.append('type', type);
    fd.append('ids', ids);
    fd.append('_token', CSRF_TOKEN);
    try {
        await fetch('', { method: 'POST', body: fd, credentials: 'same-origin' });
    } catch(e) {}
}

function syncCategoryOrder() {
    // Sync category order in live preview
    const catOrder = [...document.querySelectorAll('#builder-list [data-cat-id]')]
        .map(el => parseInt(el.dataset.catId));
    ['preview-content', 'preview-content-mobile'].forEach(cid => {
        const container = document.getElementById(cid);
        if (!container) return;
        catOrder.forEach(catId => {
            const section = container.querySelector(`.ph-cat-section[data-ph-cat="${catId}"]`);
            if (section) container.appendChild(section);
        });
    });
}
</script>

<!-- ═══ IMAGE UPLOAD ERROR MODAL ═══ -->
<div id="img-error-modal" class="hidden fixed inset-0 z-[70] flex items-center justify-center bg-black/50 p-4" style="backdrop-filter:blur(4px)">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-sm overflow-hidden animate-in">
        <div class="p-6 text-center">
            <div class="w-14 h-14 rounded-full bg-red-50 flex items-center justify-center mx-auto mb-4">
                <svg class="w-7 h-7 text-red-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
            <h3 class="text-base font-bold text-gray-900 mb-1">Image Upload Failed</h3>
            <p id="img-error-msg" class="text-sm text-gray-500 mb-4"></p>
            <div class="bg-gray-50 rounded-xl p-3 mb-5 text-left">
                <p class="text-xs font-semibold text-gray-700 mb-2">Image requirements:</p>
                <ul class="space-y-1.5">
                    <li class="flex items-center gap-2 text-xs text-gray-600">
                        <svg class="w-3.5 h-3.5 text-green-500 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                        JPG, PNG, WebP or GIF
                    </li>
                    <li class="flex items-center gap-2 text-xs text-gray-600">
                        <svg class="w-3.5 h-3.5 text-green-500 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                        Max file size: 5 MB
                    </li>
                    <li class="flex items-center gap-2 text-xs text-gray-600">
                        <svg class="w-3.5 h-3.5 text-green-500 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                        Recommended: 800×800px square
                    </li>
                </ul>
            </div>
            <button onclick="document.getElementById('img-error-modal').classList.add('hidden')" class="w-full py-2.5 rounded-xl bg-gray-900 text-white text-sm font-bold hover:bg-gray-800 transition">Got it</button>
        </div>
    </div>
</div>
<style>
@keyframes fadeUp { from{opacity:0;transform:scale(.95) translateY(8px)} to{opacity:1;transform:scale(1) translateY(0)} }
#img-error-modal:not(.hidden) .animate-in { animation: fadeUp .25s ease-out; }
</style>

</body>
</html>
