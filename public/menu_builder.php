<?php declare(strict_types=1);

/**
 * DearMenu – Menu Builder (Responsive)
 * PHP 8.2 + PDO + Tailwind CSS 3.x
 */

session_start();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/locales.php';
require_once __DIR__ . '/config/default_menu.php';

function dm_menu_size_labels(): array
{
    return ['S' => 'Small', 'M' => 'Medium', 'L' => 'Large'];
}

function dm_ensure_builder_columns(Database $db): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    $columns = [
        'description' => 'ALTER TABLE menu_items ADD COLUMN description TEXT NULL AFTER portion_info',
        'sizes_json' => 'ALTER TABLE menu_items ADD COLUMN sizes_json LONGTEXT NULL AFTER image_url',
        'is_bestseller' => 'ALTER TABLE menu_items ADD COLUMN is_bestseller TINYINT(1) NOT NULL DEFAULT 0 AFTER sizes_json',
        'is_recommended' => 'ALTER TABLE menu_items ADD COLUMN is_recommended TINYINT(1) NOT NULL DEFAULT 0 AFTER is_bestseller',
    ];
    try {
        $existingCols = array_column($db->fetchAll('SHOW COLUMNS FROM menu_items'), 'Field');
        foreach ($columns as $column => $sql) {
            if (!in_array($column, $existingCols, true)) {
                $db->execute($sql);
            }
        }
    } catch (\Throwable $e) {
        error_log('Menu builder column check failed: ' . $e->getMessage());
    }
}

function dm_normalize_menu_sizes(mixed $raw): ?array
{
    if ($raw === null || $raw === '') return null;
    if (is_string($raw)) {
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) return null;
        $raw = $decoded;
    }
    if (!is_array($raw)) return null;
    $out = [];
    foreach (dm_menu_size_labels() as $key => $label) {
        $entry = $raw[$key] ?? null;
        if (!is_array($entry)) continue;
        $price = (float)($entry['price'] ?? 0);
        if ($price <= 0) continue;
        $out[$key] = [
            'price' => $price,
            'available' => !empty($entry['available']) ? 1 : 0,
        ];
    }
    return $out ?: null;
}

function dm_decode_menu_sizes(?string $raw): array
{
    if ($raw === null || $raw === '') return [];
    $decoded = json_decode($raw, true);
    return dm_normalize_menu_sizes(is_array($decoded) ? $decoded : null) ?? [];
}

function dm_encode_menu_sizes(?array $sizes): ?string
{
    $normalized = dm_normalize_menu_sizes($sizes);
    if ($normalized === null) return null;
    return json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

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
dm_ensure_builder_columns($db);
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
        $desc    = trim((string)($_POST['item_description'] ?? ''));
        $meta    = dm_default_menu_item_meta($name);
        if ($portion === '') { $portion = $meta['portion']; }
        if ($desc === '')    { $desc = $meta['description']; }
        $price   = (float)($_POST['item_price'] ?? 0);
        $isVeg   = (isset($_POST['item_veg']) && (string)$_POST['item_veg'] !== '0') ? 1 : 0;
        $isBest  = isset($_POST['item_bestseller']) ? 1 : 0;
        $isRec   = isset($_POST['item_recommended']) ? 1 : 0;
        $sizesEnabled = ((string)($_POST['item_sizes_enabled'] ?? '1') !== '0') ? 1 : 0;
        $catOwned = $db->fetchOne('SELECT id FROM categories WHERE id=:c AND restaurant_id=:r', ['c'=>$catId, 'r'=>$rid]);

        if ($catOwned && $name !== '' && $price > 0) {
            $sizes = null;
            if ($sizesEnabled) {
                $sizes = [];
                foreach (['S','M','L'] as $k) {
                    $sizes[$k] = ['price' => $price, 'available' => 1];
                }
            }
            $newId = $db->insert(
                'INSERT INTO menu_items (category_id, restaurant_id, name, portion_info, description, price, is_veg, is_available, sizes_json, is_bestseller, is_recommended) VALUES (:c,:r,:n,:p,:d,:pr,:v,1,:sz,:b,:rec)',
                ['c'=>$catId, 'r'=>$rid, 'n'=>htmlspecialchars($name, ENT_QUOTES, 'UTF-8'),
                 'p'=>htmlspecialchars($portion, ENT_QUOTES, 'UTF-8'),
                 'd'=>$desc !== '' ? htmlspecialchars($desc, ENT_QUOTES, 'UTF-8') : null, 'pr'=>$price, 'v'=>$isVeg,
                 'sz'=>dm_encode_menu_sizes($sizes), 'b'=>$isBest, 'rec'=>$isRec]
            );
            echo json_encode(['ok'=>true, 'id'=>(int)$newId, 'category_id'=>$catId, 'name'=>$name, 'portion'=>$portion, 'description'=>$desc, 'price'=>$price, 'veg'=>$isVeg, 'is_bestseller'=>$isBest, 'is_recommended'=>$isRec, 'sizes'=>$sizes ?? []], JSON_UNESCAPED_UNICODE);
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

    if ($action === 'update_item_inline') {
        header('Content-Type: application/json');
        $itemId = (int)($_POST['item_id'] ?? 0);
        $item = $db->fetchOne('SELECT * FROM menu_items WHERE id=:i AND restaurant_id=:r', ['i'=>$itemId, 'r'=>$rid]);
        if (!$item) {
            echo json_encode(['ok'=>false, 'err'=>'Item not found.']);
            exit;
        }
        $sets = [];
        $params = ['i'=>$itemId, 'r'=>$rid];
        $resp = ['ok'=>true, 'id'=>$itemId];

        if (array_key_exists('name', $_POST)) {
            $name = trim((string)$_POST['name']);
            if ($name === '') { echo json_encode(['ok'=>false, 'err'=>'Item name is required.']); exit; }
            $sets[] = 'name=:n';
            $params['n'] = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
            $resp['name'] = $name;
        }
        if (array_key_exists('portion_info', $_POST)) {
            $portion = trim((string)$_POST['portion_info']);
            $sets[] = 'portion_info=:p';
            $params['p'] = htmlspecialchars($portion, ENT_QUOTES, 'UTF-8');
            $resp['portion'] = $portion;
        }
        if (array_key_exists('description', $_POST)) {
            $desc = trim((string)$_POST['description']);
            $sets[] = 'description=:d';
            $params['d'] = $desc !== '' ? htmlspecialchars($desc, ENT_QUOTES, 'UTF-8') : null;
            $resp['description'] = $desc;
        }
        if (array_key_exists('price', $_POST)) {
            $price = (float)$_POST['price'];
            if ($price <= 0) { echo json_encode(['ok'=>false, 'err'=>'Price must be greater than 0.']); exit; }
            $sets[] = 'price=:pr';
            $params['pr'] = $price;
            $resp['price'] = $price;
        }
        if (array_key_exists('is_veg', $_POST)) {
            $veg = !empty($_POST['is_veg']) ? 1 : 0;
            $sets[] = 'is_veg=:v';
            $params['v'] = $veg;
            $resp['veg'] = $veg;
        }
        if (array_key_exists('is_available', $_POST)) {
            $avail = !empty($_POST['is_available']) ? 1 : 0;
            $sets[] = 'is_available=:av';
            $params['av'] = $avail;
            $resp['is_available'] = $avail;
        }
        if (array_key_exists('is_bestseller', $_POST)) {
            $best = !empty($_POST['is_bestseller']) ? 1 : 0;
            $sets[] = 'is_bestseller=:b';
            $params['b'] = $best;
            $resp['is_bestseller'] = $best;
        }
        if (array_key_exists('is_recommended', $_POST)) {
            $rec = !empty($_POST['is_recommended']) ? 1 : 0;
            $sets[] = 'is_recommended=:rec';
            $params['rec'] = $rec;
            $resp['is_recommended'] = $rec;
        }
        if (array_key_exists('sizes_json', $_POST)) {
            $sizes = dm_normalize_menu_sizes($_POST['sizes_json']);
            $sets[] = 'sizes_json=:sz';
            $params['sz'] = dm_encode_menu_sizes($sizes);
            $resp['sizes'] = $sizes ?? [];
        }
        if (empty($sets)) {
            echo json_encode($resp);
            exit;
        }
        $db->execute('UPDATE menu_items SET ' . implode(', ', $sets) . ' WHERE id=:i AND restaurant_id=:r', $params);
        echo json_encode($resp, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'toggle_recommended') {
        header('Content-Type: application/json');
        $itemId = (int)($_POST['item_id'] ?? 0);
        $db->execute('UPDATE menu_items SET is_recommended = CASE WHEN is_recommended = 1 THEN 0 ELSE 1 END WHERE id=:i AND restaurant_id=:r', ['i'=>$itemId, 'r'=>$rid]);
        $item = $db->fetchOne('SELECT is_recommended FROM menu_items WHERE id=:i AND restaurant_id=:r', ['i'=>$itemId, 'r'=>$rid]);
        echo json_encode(['ok'=>true, 'is_recommended'=>(int)($item['is_recommended'] ?? 0)]);
        exit;
    }

    if ($action === 'toggle_veg') {
        header('Content-Type: application/json');
        $itemId = (int)($_POST['item_id'] ?? 0);
        $db->execute('UPDATE menu_items SET is_veg = CASE WHEN is_veg = 1 THEN 0 ELSE 1 END WHERE id=:i AND restaurant_id=:r', ['i'=>$itemId, 'r'=>$rid]);
        $item = $db->fetchOne('SELECT is_veg FROM menu_items WHERE id=:i AND restaurant_id=:r', ['i'=>$itemId, 'r'=>$rid]);
        echo json_encode(['ok'=>true, 'is_veg'=>(int)($item['is_veg'] ?? 0)]);
        exit;
    }

    if ($action === 'toggle_bestseller') {
        header('Content-Type: application/json');
        $itemId = (int)($_POST['item_id'] ?? 0);
        $db->execute('UPDATE menu_items SET is_bestseller = CASE WHEN is_bestseller = 1 THEN 0 ELSE 1 END WHERE id=:i AND restaurant_id=:r', ['i'=>$itemId, 'r'=>$rid]);
        $item = $db->fetchOne('SELECT is_bestseller FROM menu_items WHERE id=:i AND restaurant_id=:r', ['i'=>$itemId, 'r'=>$rid]);
        echo json_encode(['ok'=>true, 'is_bestseller'=>(int)($item['is_bestseller'] ?? 0)]);
        exit;
    }

    if ($action === 'apply_category_sizes') {
        header('Content-Type: application/json');
        $catId = (int)($_POST['category_id'] ?? 0);
        $cat = $db->fetchOne('SELECT id FROM categories WHERE id=:c AND restaurant_id=:r', ['c'=>$catId, 'r'=>$rid]);
        if (!$cat) {
            echo json_encode(['ok'=>false, 'err'=>'Category not found.']);
            exit;
        }
        $requested = array_values(array_filter(
            array_map('trim', explode(',', strtoupper((string)($_POST['sizes'] ?? '')))),
            fn($k) => in_array($k, ['S','M','L'], true)
        ));
        $catItems = $db->fetchAll('SELECT id, price, sizes_json FROM menu_items WHERE category_id=:c AND restaurant_id=:r', ['c'=>$catId, 'r'=>$rid]);
        $updated = [];
        foreach ($catItems as $ci) {
            $existing = dm_decode_menu_sizes($ci['sizes_json'] ?? null);
            $next = [];
            foreach ($requested as $key) {
                $price = (float)($existing[$key]['price'] ?? 0);
                if ($price <= 0) $price = (float)$ci['price'];
                if ($price <= 0) continue;
                $next[$key] = [
                    'price' => $price,
                    'available' => (int)($existing[$key]['available'] ?? 1),
                ];
            }
            $encoded = dm_encode_menu_sizes($next ?: null);
            $db->execute('UPDATE menu_items SET sizes_json=:sz WHERE id=:i AND restaurant_id=:r', ['sz'=>$encoded, 'i'=>(int)$ci['id'], 'r'=>$rid]);
            $updated[(int)$ci['id']] = $next;
        }
        echo json_encode(['ok'=>true, 'items'=>$updated], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'edit_item') {
        header('Content-Type: application/json');
        $itemId  = (int)($_POST['item_id'] ?? 0);
        $name    = trim($_POST['name'] ?? '');
        $portion = trim($_POST['portion_info'] ?? '');
        $desc    = trim((string)($_POST['description'] ?? ''));
        $price   = (float)($_POST['price'] ?? 0);
        $isVeg   = isset($_POST['is_veg']) ? 1 : 0;

        if ($itemId > 0 && $name !== '' && $price > 0) {
            $db->execute('UPDATE menu_items SET name=:n, portion_info=:p, description=:d, price=:pr, is_veg=:v WHERE id=:i AND restaurant_id=:r', [
                'n'=>htmlspecialchars($name, ENT_QUOTES, 'UTF-8'),
                'p'=>htmlspecialchars($portion, ENT_QUOTES, 'UTF-8'),
                'd'=>$desc !== '' ? htmlspecialchars($desc, ENT_QUOTES, 'UTF-8') : null,
                'pr'=>$price, 'v'=>$isVeg, 'i'=>$itemId, 'r'=>$rid
            ]);
            echo json_encode(['ok'=>true, 'name'=>$name, 'portion'=>$portion, 'description'=>$desc, 'price'=>$price, 'veg'=>$isVeg]);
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
    <?php require __DIR__ . '/assets/skeleton_boot.php'; ?>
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
        .ph-size-tag.hidden { display:none !important; }
        .ph-sizes { display:inline-flex; align-items:center; gap:2px; margin-top:3px; }
        .ph-sizes.hidden { display:none !important; }
        .ph-size { display:inline-flex; align-items:center; justify-content:center; min-width:16px; height:14px; padding:0 4.5px; border-radius:999px; border:1px solid #EAE4DD; background:rgba(255,255,255,.78); color:#9A9087; font-family:'Inter',system-ui,sans-serif; font-size:6.5px; font-weight:800; letter-spacing:.02em; line-height:1; }
        .ph-size.active { background:<?= $themeHex ?>; border-color:<?= $themeHex ?>; color:#fff; box-shadow:0 1px 4px <?= $themeHex ?>38; }
        .ph-sizes-m .ph-size { height:15px; min-width:17px; padding:0 5px; font-size:7px; }
        .ph-best { display:inline-flex; align-items:center; gap:1px; padding:1.5px 4px; border-radius:999px; background:linear-gradient(135deg,#F59E0B,#F97316); color:#fff; font-family:'Inter',system-ui,sans-serif; font-size:5.5px; font-weight:800; letter-spacing:.03em; line-height:1.1; white-space:nowrap; box-shadow:0 2px 6px rgba(245,158,11,.35); flex-shrink:0; }
        .ph-best.hidden { display:none !important; }

        /* ═══ INLINE BUILDER UI ═══ */
        .item-wrap { transition:background .18s ease; }
        .item-wrap:hover { background:linear-gradient(90deg, rgba(0,0,0,.018), transparent 72%); }
        .inline-name, .inline-portion { transition:border-color .15s, background .15s, box-shadow .15s; }
        .inline-name:focus, .inline-portion:focus { box-shadow:0 0 0 3px <?= $themeHex ?>1c; }
        .price-pill { transition:border-color .15s, background .15s, box-shadow .15s; }
        .price-pill:focus-within { border-color:<?= $themeHex ?>55; background:#fff; box-shadow:0 0 0 3px <?= $themeHex ?>1a; }
        .inline-price { -moz-appearance:textfield; appearance:textfield; }
        .inline-price::-webkit-outer-spin-button, .inline-price::-webkit-inner-spin-button { -webkit-appearance:none; margin:0; }
        .best-btn { display:inline-flex; align-items:center; gap:3px; height:24px; padding:0 7px; border-radius:8px; border:1.5px solid #E5E7EB; background:#fff; color:#9CA3AF; font-size:8.5px; font-weight:800; letter-spacing:.04em; white-space:nowrap; cursor:pointer; transition:all .18s ease; }
        .best-btn svg { width:11px; height:11px; flex-shrink:0; }
        .best-btn:hover { border-color:#FCD34D; background:#FFFBEB; color:#D97706; }
        .best-btn.active { border-color:#F59E0B; background:linear-gradient(135deg,#F59E0B,#F97316); color:#fff; box-shadow:0 3px 10px rgba(245,158,11,.35); }
        .rec-btn { display:inline-flex; align-items:center; gap:4px; height:24px; padding:0 7px; border-radius:8px; border:1.5px solid #E5E7EB; background:#fff; color:#9CA3AF; font-size:8.5px; font-weight:800; letter-spacing:.04em; white-space:nowrap; cursor:pointer; transition:all .18s ease; }
        .rec-btn svg { width:11px; height:11px; flex-shrink:0; }
        .rec-btn:hover { border-color:#FDE68A; background:#FFFBEB; color:#B45309; }
        .rec-btn.active { border-color:#D97706; background:linear-gradient(135deg,#F59E0B,#D97706); color:#fff; box-shadow:0 3px 10px rgba(217,119,6,.32); }
        @media (max-width: 720px) { .rec-btn .rec-lbl { display:none; } }
        .sizes-btn { display:inline-flex; align-items:center; justify-content:center; height:24px; padding:0 7px; border-radius:8px; border:1.5px solid #E5E7EB; background:#fff; color:#9CA3AF; font-size:9px; font-weight:800; letter-spacing:.02em; white-space:nowrap; cursor:pointer; transition:all .18s ease; }
        .sizes-btn:hover { border-color:#D1D5DB; background:#F9FAFB; color:#4B5563; }
        .sizes-btn.active { border-color:<?= $themeHex ?>; background:<?= $themeHex ?>; color:#fff; box-shadow:0 3px 10px <?= $themeHex ?>45; }
        .cat-sizes-select { height:28px; border-radius:8px; border:1.5px solid #E5E7EB; background:#fff; padding:0 24px 0 9px; font-size:10.5px; font-weight:700; color:#374151; outline:none; cursor:pointer; transition:all .18s ease; }
        .cat-sizes-select:hover { border-color:#D1D5DB; }
        .cat-sizes-select:focus { border-color:<?= $themeHex ?>; box-shadow:0 0 0 3px <?= $themeHex ?>1c; }
        .btn-theme { background:linear-gradient(135deg, <?= $themeHex ?>, <?= $themeHex ?>cc); box-shadow:0 3px 10px <?= $themeHex ?>35; transition:all .18s ease; }
        .btn-theme:hover { filter:brightness(1.08); transform:translateY(-1px); }
        .btn-theme:active { transform:translateY(0); }
        .item-sizes-panel { background:linear-gradient(180deg,#FAFAFF 0%, #F8FAFC 100%); }
        .size-card { display:flex; flex-direction:column; gap:7px; padding:9px 10px; border-radius:12px; border:1.5px solid #E5E7EB; background:#fff; transition:all .18s ease; }
        .size-card:focus-within { border-color:<?= $themeHex ?>55; box-shadow:0 4px 14px <?= $themeHex ?>16; }
        .size-pill { position:relative; display:inline-flex; cursor:pointer; user-select:none; }
        .size-pill input { position:absolute; opacity:0; pointer-events:none; }
        .size-pill span { display:inline-flex; align-items:center; gap:5px; height:24px; padding:0 9px; border-radius:999px; border:1.5px solid #E5E7EB; background:#F9FAFB; color:#6B7280; font-size:10px; font-weight:800; transition:all .18s ease; white-space:nowrap; }
        .size-pill span::before { content:''; width:7px; height:7px; border-radius:50%; background:#D1D5DB; transition:all .18s ease; }
        .size-pill input:checked + span { border-color:<?= $themeHex ?>; background:<?= $themeHex ?>; color:#fff; box-shadow:0 3px 9px <?= $themeHex ?>40; }
        .size-pill input:checked + span::before { background:#fff; }
        .size-price { display:flex; align-items:center; gap:2px; height:30px; padding:0 8px; border-radius:9px; border:1.5px solid #E5E7EB; background:#fff; transition:all .18s ease; }
        .size-price:focus-within { border-color:<?= $themeHex ?>; box-shadow:0 0 0 3px <?= $themeHex ?>18; }
        .size-price .cur { font-size:10px; font-weight:800; color:<?= $themeHex ?>; opacity:.75; }
        .size-price input { flex:1; min-width:0; width:100%; border:0; background:transparent; text-align:right; font-size:12px; font-weight:800; color:#111827; outline:none; -moz-appearance:textfield; appearance:textfield; }
        .size-price input::-webkit-outer-spin-button, .size-price input::-webkit-inner-spin-button { -webkit-appearance:none; margin:0; }
        .sz-switch { -webkit-appearance:none; appearance:none; width:30px; height:17px; border-radius:999px; background:#E5E7EB; position:relative; cursor:pointer; transition:background .2s ease; flex-shrink:0; border:none; outline:none; }
        .sz-switch::after { content:''; position:absolute; top:2px; left:2px; width:13px; height:13px; border-radius:50%; background:#fff; box-shadow:0 1px 3px rgba(0,0,0,.22); transition:transform .2s ease; }
        .sz-switch:checked { background:linear-gradient(135deg,#10B981,#059669); }
        .sz-switch:checked::after { transform:translateX(13px); }
        .sz-label { font-size:9px; font-weight:800; color:#9CA3AF; transition:color .2s ease; }
        .sz-switch:checked ~ .sz-label { color:#059669; }

        /* ═══ VEG / NON-VEG TOGGLE ═══ */
        .veg-btn { display:inline-flex; align-items:center; gap:5px; height:28px; padding:0 8px; border-radius:9px; border:1px solid #BBF7D0; background:#F0FDF4; color:#15803D; font-size:9px; font-weight:800; letter-spacing:.04em; transition:all .18s ease; cursor:pointer; white-space:nowrap; }
        .veg-btn:hover { transform:translateY(-1px); box-shadow:0 4px 10px -4px rgba(21,128,61,.35); }
        .veg-btn:active { transform:scale(.96); }
        .veg-dot { width:11px; height:11px; border:1.5px solid currentColor; border-radius:3px; display:inline-flex; align-items:center; justify-content:center; flex:none; }
        .veg-dot::after { content:''; width:5px; height:5px; border-radius:50%; background:currentColor; }
        .veg-btn.is-nonveg { border-color:#FECACA; background:#FEF2F2; color:#DC2626; }
        .veg-btn.is-nonveg:hover { box-shadow:0 4px 10px -4px rgba(220,38,38,.35); }
        .veg-btn.is-nonveg .veg-dot::after { width:0; height:0; border-radius:0; background:transparent; border-left:3px solid transparent; border-right:3px solid transparent; border-bottom:5px solid currentColor; }

        .veg-opt { display:inline-flex; align-items:center; gap:6px; border:1px solid transparent; background:transparent; color:#6B7280; cursor:pointer; }
        .veg-opt[data-veg="0"] .veg-dot::after { width:0; height:0; border-radius:0; background:transparent; border-left:3px solid transparent; border-right:3px solid transparent; border-bottom:5px solid currentColor; }
        .veg-opt:hover { color:#374151; }
        .veg-opt.active[data-veg="1"] { background:#DCFCE7; color:#15803D; border-color:#BBF7D0; box-shadow:0 2px 6px -2px rgba(21,128,61,.25); }
        .veg-opt.active[data-veg="0"] { background:#FEE2E2; color:#DC2626; border-color:#FECACA; box-shadow:0 2px 6px -2px rgba(220,38,38,.25); }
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
                        <?php
                            $catSizeSelected = 'S,M,L';
                            if (!empty($catItems)) {
                                $catSizeSets = [];
                                foreach ($catItems as $ci) {
                                    $catSizeSets[] = implode(',', array_keys(dm_decode_menu_sizes($ci['sizes_json'] ?? null)));
                                }
                                if (count(array_unique($catSizeSets)) === 1) $catSizeSelected = $catSizeSets[0];
                            }
                        ?>
                        <div class="flex flex-wrap items-center gap-2 px-4 sm:px-5 py-1.5 border-b border-gray-100 bg-gradient-to-r from-gray-50/80 to-white">
                            <span class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Sizes for whole category:</span>
                            <select id="cat-sizes-<?= $cat['id'] ?>" class="cat-sizes-select" onchange="saveCategorySizes(<?= $cat['id'] ?>)">
                                <option value="" <?= $catSizeSelected === '' ? 'selected' : '' ?>>Off</option>
                                <option value="S,M,L" <?= $catSizeSelected === 'S,M,L' ? 'selected' : '' ?>>All → S/M/L</option>
                                <option value="S,M" <?= $catSizeSelected === 'S,M' ? 'selected' : '' ?>>Small + Medium</option>
                                <option value="S,L" <?= $catSizeSelected === 'S,L' ? 'selected' : '' ?>>Small + Large</option>
                                <option value="M,L" <?= $catSizeSelected === 'M,L' ? 'selected' : '' ?>>Medium + Large</option>
                                <option value="S" <?= $catSizeSelected === 'S' ? 'selected' : '' ?>>Small only</option>
                                <option value="M" <?= $catSizeSelected === 'M' ? 'selected' : '' ?>>Medium only</option>
                                <option value="L" <?= $catSizeSelected === 'L' ? 'selected' : '' ?>>Large only</option>
                            </select>
                            <span class="text-[9px] font-semibold text-gray-300">Auto-saved</span>
                        </div>

                        <!-- Items -->
                        <div class="divide-y divide-gray-50" id="items-list-<?= $cat['id'] ?>">
                            <?php if (empty($catItems)): ?>
                                <div class="px-4 sm:px-5 py-5 text-center text-sm text-gray-400" id="empty-cat-<?= $cat['id'] ?>">No items yet. Click "Add Item".</div>
                            <?php endif; ?>

                            <?php foreach ($catItems as $item): ?>
                                <?php
                                    $itemSizes = dm_decode_menu_sizes($item['sizes_json'] ?? null);
                                    $itemIsBest = (int)($item['is_bestseller'] ?? 0) === 1;
                                    $itemPriceNum = (float)$item['price'];
                                ?>
                                <div class="item-wrap group <?= !$item['is_available'] ? 'opacity-40' : '' ?>" id="item-row-<?= $item['id'] ?>">
                                    <div class="flex items-center justify-between gap-2 px-4 sm:px-5 py-3 hover:bg-gray-50/50 transition">
                                        <div class="flex items-center gap-2 sm:gap-3 min-w-0 flex-1">
                                            <div class="drag-handle item-drag-handle flex items-center justify-center w-5 h-5 rounded hover:bg-gray-200 transition text-gray-300 hover:text-gray-500 flex-shrink-0" title="Drag to reorder">
                                                <svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 24 24"><circle cx="9" cy="5" r="1.5"/><circle cx="15" cy="5" r="1.5"/><circle cx="9" cy="12" r="1.5"/><circle cx="15" cy="12" r="1.5"/><circle cx="9" cy="19" r="1.5"/><circle cx="15" cy="19" r="1.5"/></svg>
                                            </div>
                                            <div class="item-thumb flex-shrink-0 cursor-pointer" onclick="document.getElementById('item-img-input-<?= $item['id'] ?>').click()" title="Change image">
                                                <?php if (!empty($item['image_url'])): ?>
                                                    <img src="<?= htmlspecialchars($item['image_url'], ENT_QUOTES, 'UTF-8') ?>" alt="" class="w-11 h-11 sm:w-12 sm:h-12 rounded-xl object-cover border border-gray-100" loading="lazy">
                                                <?php else: ?>
                                                    <div class="w-11 h-11 sm:w-12 sm:h-12 rounded-xl border border-dashed border-gray-200 flex items-center justify-center text-gray-300 hover:text-gray-500">
                                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.409a2.25 2.25 0 013.182 0l2.909 2.909M3.75 21h16.5a2.25 2.25 0 002.25-2.25V5.25A2.25 2.25 0 0020.25 3H3.75A2.25 2.25 0 001.5 5.25v13.5A2.25 2.25 0 003.75 21z"/></svg>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                            <input type="file" accept="image/*" class="hidden" id="item-img-input-<?= $item['id'] ?>" onchange="uploadRowImage(<?= $item['id'] ?>,this)">
                                            <div class="min-w-0 flex-1">
                                                <input type="text" value="<?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?>" id="item-name-<?= $item['id'] ?>" class="inline-name w-full min-w-0 rounded-md border border-transparent bg-transparent px-1 py-0.5 text-xs sm:text-sm font-semibold text-gray-900 hover:border-gray-200 focus:border-gray-400 focus:bg-white focus:outline-none" placeholder="Item name" onchange="saveItemField(<?= $item['id'] ?>,'name',this.value,this)" onkeydown="if(event.key==='Enter'){this.blur()}">
                                                <input type="text" value="<?= htmlspecialchars($item['portion_info'] ?? '', ENT_QUOTES, 'UTF-8') ?>" id="item-portion-<?= $item['id'] ?>" class="inline-portion w-full rounded-md border border-transparent bg-transparent px-1 py-0.5 text-[10px] sm:text-xs text-gray-500 hover:border-gray-200 focus:border-gray-400 focus:bg-white focus:outline-none" placeholder="Short · 5 kcal" onchange="saveItemField(<?= $item['id'] ?>,'portion_info',this.value,this)" onkeydown="if(event.key==='Enter'){this.blur()}">
                                                <input type="text" value="<?= htmlspecialchars($item['description'] ?? '', ENT_QUOTES, 'UTF-8') ?>" id="item-desc-<?= $item['id'] ?>" class="inline-portion w-full rounded-md border border-transparent bg-transparent px-1 py-0.5 text-[10px] sm:text-xs text-gray-400 hover:border-gray-200 focus:border-gray-400 focus:bg-white focus:outline-none" placeholder="Description (optional)" onchange="saveItemField(<?= $item['id'] ?>,'description',this.value,this)" onkeydown="if(event.key==='Enter'){this.blur()}">
                                            </div>
                                        </div>
                                        <div class="flex items-center gap-1.5 sm:gap-2 flex-none">
                                            <?php $itemVeg = (int)($item['is_veg'] ?? 1) === 1; ?>
                                            <button type="button" id="item-veg-<?= $item['id'] ?>" onclick="toggleVeg(<?= $item['id'] ?>,this)" class="veg-btn <?= $itemVeg ? 'is-veg' : 'is-nonveg' ?>" title="Toggle Veg / Non-veg" aria-label="Toggle Veg / Non-veg" aria-pressed="<?= $itemVeg ? 'true' : 'false' ?>">
                                                <span class="veg-dot"></span><span class="veg-txt"><?= $itemVeg ? 'VEG' : 'NON-VEG' ?></span>
                                            </button>
                                            <?php $itemRec = (int)($item['is_recommended'] ?? 0) === 1; ?>
                                            <button type="button" id="item-rec-<?= $item['id'] ?>" onclick="toggleRecommended(<?= $item['id'] ?>,this)" class="rec-btn <?= $itemRec ? 'active' : '' ?>" title="Recommended by the chef" aria-label="Recommended by the chef" aria-pressed="<?= $itemRec ? 'true' : 'false' ?>">
                                                <svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8L12 3z"/></svg><span class="rec-lbl">CHEF</span>
                                            </button>
                                            <button type="button" id="item-star-<?= $item['id'] ?>" onclick="toggleBestseller(<?= $item['id'] ?>,this)" class="best-btn <?= $itemIsBest ? 'active' : '' ?>" title="Mark as BESTSELLER" aria-label="Bestseller">
                                                <svg fill="currentColor" viewBox="0 0 20 20"><path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.286 3.958a1 1 0 00.95.69h4.162c.969 0 1.371 1.24.588 1.81l-3.368 2.446a1 1 0 00-.364 1.118l1.287 3.957c.3.922-.755 1.688-1.54 1.118l-3.368-2.446a1 1 0 00-1.176 0l-3.368 2.446c-.784.57-1.838-.196-1.539-1.118l1.287-3.957a1 1 0 00-.364-1.118L1.977 9.385c-.783-.57-.38-1.81.588-1.81h4.162a1 1 0 00.95-.69l1.286-3.958z"/></svg>
                                                <span>BESTSELLER</span>
                                            </button>
                                            <span class="price-pill inline-flex h-7 items-center gap-0.5 rounded-lg border border-gray-200 bg-white px-1.5">
                                                <span class="text-[10px] sm:text-[11px] font-bold" style="color:<?= $themeHex ?>"><?= htmlspecialchars($sym, ENT_QUOTES, 'UTF-8') ?></span>
                                                <input type="number" step="0.01" min="0" value="<?= $itemPriceNum == (int)$itemPriceNum ? (int)$itemPriceNum : $itemPriceNum ?>" id="item-price-<?= $item['id'] ?>" class="inline-price w-11 sm:w-14 rounded-md border-0 bg-transparent px-0.5 py-0.5 text-right text-xs font-bold focus:outline-none" style="color:<?= $themeHex ?>" onchange="saveItemField(<?= $item['id'] ?>,'price',this.value,this)" onkeydown="if(event.key==='Enter'){this.blur()}">
                                            </span>
                                            <button type="button" id="item-sizes-btn-<?= $item['id'] ?>" onclick="toggleSizesPanel(<?= $item['id'] ?>)" class="sizes-btn <?= $itemSizes ? 'active' : '' ?>" title="S/M/L sizes">S/M/L</button>
                                            <button onclick="toggleAvail(<?= $item['id'] ?>,this)" class="w-8 h-[18px] sm:w-9 sm:h-5 rounded-full transition <?= $item['is_available'] ? 'bg-emerald-500' : 'bg-gray-300' ?>" title="<?= $item['is_available'] ? 'Available' : 'Unavailable' ?>">
                                                <span class="block w-3.5 h-3.5 sm:w-4 sm:h-4 rounded-full bg-white shadow-sm transition" style="transform:translateX(<?= $item['is_available'] ? '14px' : '2px' ?>)"></span>
                                            </button>
                                            <button onclick="deleteItem(<?= $item['id'] ?>,<?= $item['category_id'] ?>)" class="text-gray-400 hover:text-rose-500 transition opacity-0 group-hover:opacity-100" title="Delete">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="item-sizes-panel hidden border-t border-gray-100 px-4 sm:px-5 py-3" id="item-sizes-panel-<?= $item['id'] ?>">
                                        <div class="mb-2.5 flex items-center justify-between gap-2">
                                            <span class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Item sizes</span>
                                            <span class="text-[9px] font-semibold text-gray-300">Auto-saved</span>
                                        </div>
                                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                            <?php foreach (dm_menu_size_labels() as $szKey => $szLabel): $szRow = $itemSizes[$szKey] ?? null; ?>
                                                <div class="size-card">
                                                    <div class="flex items-center justify-between gap-2">
                                                        <label class="size-pill">
                                                            <input type="checkbox" data-size-en="<?= $szKey ?>" <?= $szRow ? 'checked' : '' ?>>
                                                            <span><?= $szLabel ?></span>
                                                        </label>
                                                        <label class="inline-flex items-center gap-1.5 cursor-pointer select-none">
                                                            <input type="checkbox" data-size-av="<?= $szKey ?>" <?= $szRow && !empty($szRow['available']) ? 'checked' : '' ?> class="sz-switch">
                                                            <span class="sz-label">Available</span>
                                                        </label>
                                                    </div>
                                                    <label class="size-price">
                                                        <span class="cur"><?= htmlspecialchars($sym, ENT_QUOTES, 'UTF-8') ?></span>
                                                        <input type="number" step="0.01" min="0" data-size-price="<?= $szKey ?>" value="<?= $szRow ? (float)$szRow['price'] : $itemPriceNum ?>">
                                                    </label>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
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
                    <div class="phone-screen bg-[#FAF7F5] h-full rounded-[30px] overflow-y-auto relative hidden" id="preview-phone">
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
                                            <?php
                                            $itBest = !empty($it['is_bestseller']);
                                            $itSizes = dm_decode_menu_sizes($it['sizes_json'] ?? null);
                                            $itSizeAvail = array_filter($itSizes, fn($s) => !empty($s['available']) && (float)($s['price'] ?? 0) > 0);
                                            $itSizeKeys = array_keys($itSizeAvail);
                                            $itDisplayPrice = $itSizeKeys ? (float)$itSizeAvail[$itSizeKeys[0]]['price'] : (float)$it['price'];
                                            $itSizesHtml = '';
                                            foreach ($itSizeKeys as $si => $szK) {
                                                $itSizesHtml .= '<span class="ph-size' . ($si === 0 ? ' active' : '') . '">' . htmlspecialchars((string)$szK, ENT_QUOTES, 'UTF-8') . '</span>';
                                            }
                                            ?>
                                            <div class="ph-card-body">
                                                <div>
                                                    <div class="flex items-start justify-between gap-1">
                                                        <p class="ph-card-title" id="ph-item-name-<?= $it['id'] ?>"><?= htmlspecialchars($it['name'], ENT_QUOTES, 'UTF-8') ?></p>
                                                        <span class="ph-best <?= $itBest ? '' : 'hidden' ?>" id="ph-item-best-<?= $it['id'] ?>">★ BESTSELLER</span>
                                                    </div>
                                                    <div class="ph-card-line"></div>
                                                    <?php if (!empty($it['portion_info'])): ?>
                                                        <p class="ph-card-sub" id="ph-item-portion-<?= $it['id'] ?>"><?= htmlspecialchars($it['portion_info'], ENT_QUOTES, 'UTF-8') ?></p>
                                                    <?php endif; ?>
                                                    <span class="ph-sizes <?= $itSizeKeys ? '' : 'hidden' ?>" id="ph-item-sizes-<?= $it['id'] ?>"><?= $itSizesHtml ?></span>
                                                </div>
                                                <div class="ph-card-foot">
                                                    <div class="ph-price">
                                                        <span class="sym"><?= $sym ?></span>
                                                        <span class="val" id="ph-item-price-<?= $it['id'] ?>"><?= number_format($itDisplayPrice, 0) ?></span>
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
                    <div class="relative h-full w-full rounded-[30px] overflow-hidden bg-[#fdfbf8]" data-preview-wrap>
                        <iframe id="builderPreviewFrame"
                                src="/public_menu.php?slug=<?= rawurlencode((string)($restaurant['slug'] ?? '')) ?>&embed=1"
                                title="Live menu preview" loading="eager" onload="fitBuilderPreviewFrames()"
                                class="block w-full h-full border-0"></iframe>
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
            <div class="phone-screen bg-[#FAF7F5] h-full rounded-[32px] overflow-y-auto relative hidden" id="preview-phone-mobile">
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
                                    <?php
                                    $itBest = !empty($it['is_bestseller']);
                                    $itSizes = dm_decode_menu_sizes($it['sizes_json'] ?? null);
                                    $itSizeAvail = array_filter($itSizes, fn($s) => !empty($s['available']) && (float)($s['price'] ?? 0) > 0);
                                    $itSizeKeys = array_keys($itSizeAvail);
                                    $itDisplayPrice = $itSizeKeys ? (float)$itSizeAvail[$itSizeKeys[0]]['price'] : (float)$it['price'];
                                    $itSizesHtml = '';
                                    foreach ($itSizeKeys as $si => $szK) {
                                        $itSizesHtml .= '<span class="ph-size' . ($si === 0 ? ' active' : '') . '">' . htmlspecialchars((string)$szK, ENT_QUOTES, 'UTF-8') . '</span>';
                                    }
                                    ?>
                                    <div class="ph-card-body" style="padding:10px 11px 9px 12px">
                                        <div>
                                            <div class="flex items-start justify-between gap-1">
                                                <p class="ph-card-title" style="font-size:13px" id="ph-item-m-name-<?= $it['id'] ?>"><?= htmlspecialchars($it['name'], ENT_QUOTES, 'UTF-8') ?></p>
                                                <span class="ph-best <?= $itBest ? '' : 'hidden' ?>" id="ph-item-m-best-<?= $it['id'] ?>" style="font-size:6.5px">★ BESTSELLER</span>
                                            </div>
                                            <div class="ph-card-line" style="width:24px"></div>
                                            <?php if (!empty($it['portion_info'])): ?>
                                                <p class="ph-card-sub" style="font-size:9px" id="ph-item-m-portion-<?= $it['id'] ?>"><?= htmlspecialchars($it['portion_info'], ENT_QUOTES, 'UTF-8') ?></p>
                                            <?php endif; ?>
                                            <span class="ph-sizes ph-sizes-m <?= $itSizeKeys ? '' : 'hidden' ?>" id="ph-item-m-sizes-<?= $it['id'] ?>"><?= $itSizesHtml ?></span>
                                        </div>
                                        <div class="ph-card-foot">
                                            <div class="ph-price" style="font-size:13px">
                                                <span class="sym"><?= $sym ?></span>
                                                <span class="val" id="ph-item-m-price-<?= $it['id'] ?>"><?= number_format($itDisplayPrice, 0) ?></span>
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
            <div class="relative h-full w-full rounded-[32px] overflow-hidden bg-[#fdfbf8]" data-preview-wrap>
                <iframe id="builderPreviewFrameM"
                        src="/public_menu.php?slug=<?= rawurlencode((string)($restaurant['slug'] ?? '')) ?>&embed=1"
                        title="Live menu preview" loading="eager" onload="fitBuilderPreviewFrames()"
                        class="block w-full h-full border-0"></iframe>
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
            <label class="block text-xs font-semibold text-gray-700 mb-1.5">Description (optional)</label>
            <textarea name="item_description" rows="2" maxlength="500" placeholder="Short description shown on the menu" class="w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-gray-900 mb-3 resize-none"></textarea>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1.5">Price (<?= $sym ?>)</label>
                    <input type="number" name="item_price" step="0.01" min="0" required placeholder="0.00" class="w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-gray-900">
                </div>
                <div class="flex items-end pb-1">
                    <div class="w-full">
                        <label class="block text-xs font-semibold text-gray-700 mb-1.5">Diet</label>
                        <input type="hidden" name="item_veg" id="add-item-veg-input" value="1">
                        <div class="inline-flex w-full rounded-xl border border-gray-200 bg-gray-50 p-1 gap-1" id="add-veg-seg">
                            <button type="button" data-veg="1" class="veg-opt active flex-1 justify-center px-3 py-1.5 rounded-lg text-xs font-bold transition">
                                <span class="veg-dot"></span> Veg
                            </button>
                            <button type="button" data-veg="0" class="veg-opt flex-1 justify-center px-3 py-1.5 rounded-lg text-xs font-bold transition">
                                <span class="veg-dot"></span> Non-veg
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            <div class="mt-3 flex flex-wrap items-center gap-x-5 gap-y-2">
                <label class="flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" name="item_bestseller" value="1" class="w-4 h-4 rounded border-gray-300">
                    <span class="text-sm text-gray-700">★ Bestseller</span>
                </label>
                <label class="flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" name="item_recommended" value="1" class="w-4 h-4 rounded border-gray-300">
                    <span class="text-sm text-gray-700">Chef recommended</span>
                </label>
                <label class="flex items-center gap-2 cursor-pointer">
                    <input type="hidden" name="item_sizes_enabled" value="0">
                    <input type="checkbox" name="item_sizes_enabled" value="1" checked class="w-4 h-4 rounded border-gray-300">
                    <span class="text-sm text-gray-700">S/M/L sizes</span>
                </label>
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
const SLUG = <?= json_encode((string)($restaurant['slug'] ?? '')) ?>;
let _pvTimer = null;
function fitBuilderPreviewFrames() {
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
window.addEventListener('resize', fitBuilderPreviewFrames);
window.addEventListener('load', fitBuilderPreviewFrames);
function refreshBuilderPreview() {
    clearTimeout(_pvTimer);
    _pvTimer = setTimeout(() => {
        const base = '/public_menu.php?slug=' + encodeURIComponent(SLUG) + '&embed=1&t=' + Date.now();
        ['builderPreviewFrame', 'builderPreviewFrameM'].forEach(id => {
            const f = document.getElementById(id);
            if (f) f.src = base;
        });
        fitBuilderPreviewFrames();
    }, 300);
}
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
    setTimeout(fitBuilderPreviewFrames, 60);
}

document.addEventListener('click', function(e) {
    const opt = e.target.closest ? e.target.closest('#add-veg-seg .veg-opt') : null;
    if (!opt) return;
    const val = opt.dataset.veg === '1' ? '1' : '0';
    const inp = document.getElementById('add-item-veg-input');
    if (inp) inp.value = val;
    document.querySelectorAll('#add-veg-seg .veg-opt').forEach(b => b.classList.toggle('active', b === opt));
});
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
async function uploadItemImage(itemId, file) {
    const err = validateImg(file);
    if (err) { showImgError(err); return {ok:false}; }
    const fd = new FormData();
    fd.append('action','upload_image'); fd.append('item_id',itemId); fd.append('image',file);
    fd.append('_token', CSRF_TOKEN);
    const r = await fetch('',{method:'POST',body:fd,credentials:'same-origin'});
    const d = await r.json();
    if (!d.ok) showImgError(d.err||'Upload failed.');
    if (d.ok) refreshBuilderPreview();
    return d;
}

// -- Helper: send POST and return JSON --
async function postAJAX(fd) {
    fd.append('_token', CSRF_TOKEN);
    const r = await fetch('',{method:'POST',body:fd,credentials:'same-origin'});
    const d = await r.json();
    if (d && d.ok) refreshBuilderPreview();
    return d;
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
    const isBest = parseInt(it.is_bestseller || 0) === 1;
    const szObj = normalizeSizes(it.sizes || it.sizes_json);
    const szKeys = Object.keys(szObj).filter(k => szObj[k] && Number(szObj[k].available));
    const sizePills = szKeys.map((k, i) => `<span class="ph-size${i === 0 ? ' active' : ''}">${esc(k)}</span>`).join('');
    const sizeTag = `<span class="ph-sizes${m ? ' ph-sizes-m' : ''} ${szKeys.length ? '' : 'hidden'}" id="${pfx}sizes-${it.id}">${sizePills}</span>`;
    const displayPrice = szKeys.length ? Number(szObj[szKeys[0]].price) : Number(it.price);
    return `<div class="ph-card" id="${pfx}${it.id}" data-ph-id="${it.id}" data-id="${it.id}" data-name="${esc(it.name)}" data-price="${Number(it.price)}">
        <div class="ph-card-img" style="${imgW}">${hasImg}</div>
        <div class="ph-card-body" style="${bodyPad}">
            <div>
                <div class="flex items-start justify-between gap-1">
                    <p class="ph-card-title" style="${titleSize}" id="${pfx}name-${it.id}">${esc(it.name)}</p>
                    <span class="ph-best ${isBest ? '' : 'hidden'}" id="${pfx}best-${it.id}" style="${m?'font-size:6.5px':''}">★ BESTSELLER</span>
                </div>
                <div class="ph-card-line" style="${lineWidth}"></div>
                ${portion}
                ${sizeTag}
            </div>
            <div class="ph-card-foot">
                <div class="ph-price" style="${priceSize}"><span class="sym">${SYM}</span><span class="val" id="${pfx}price-${it.id}">${displayPrice.toFixed(0)}</span></div>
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

function normalizeSizes(raw) {
    if (!raw) return {};
    let obj = raw;
    if (typeof raw === 'string') {
        try { obj = JSON.parse(raw); } catch (e) { return {}; }
    }
    if (!obj || typeof obj !== 'object') return {};
    const out = {};
    ['S','M','L'].forEach(k => {
        const v = obj[k];
        if (!v || Number(v.price) <= 0) return;
        out[k] = { price: Number(v.price), available: Number(v.available) ? 1 : 0 };
    });
    return out;
}

function previewSizePillsHtml(keys) {
    return keys.map((k, i) => `<span class="ph-size${i === 0 ? ' active' : ''}">${esc(k)}</span>`).join('');
}

function updatePreviewSizesAndPrice(id, sizesRaw, basePrice) {
    const norm = normalizeSizes(sizesRaw);
    const availKeys = Object.keys(norm).filter(k => norm[k] && Number(norm[k].available));
    const shownPrice = availKeys.length ? Number(norm[availKeys[0]].price) : (Number(basePrice) || 0);
    const pills = previewSizePillsHtml(availKeys);
    ['ph-item-', 'ph-item-m-'].forEach(pfx => {
        const tag = document.getElementById(pfx + 'sizes-' + id);
        if (tag) {
            tag.innerHTML = pills;
            tag.classList.toggle('hidden', availKeys.length === 0);
        }
        const pr = document.getElementById(pfx + 'price-' + id);
        if (pr) pr.textContent = shownPrice.toFixed(0);
    });
}

function syncSizesUI(id) {
    const item = ITEM_DATA[id] || {};
    const sizes = normalizeSizes(item.sizes || item.sizes_json);
    const keys = Object.keys(sizes);
    const panel = document.getElementById('item-sizes-panel-' + id);
    if (panel) {
        panel.querySelectorAll('[data-size-en]').forEach(cb => {
            const k = cb.dataset.sizeEn;
            cb.checked = !!sizes[k];
            const priceEl = panel.querySelector('[data-size-price="' + k + '"]');
            const avEl = panel.querySelector('[data-size-av="' + k + '"]');
            if (priceEl) priceEl.value = sizes[k] ? sizes[k].price : (Number(item.price) || 0);
            if (avEl) avEl.checked = sizes[k] ? !!sizes[k].available : false;
        });
    }
    const btn = document.getElementById('item-sizes-btn-' + id);
    if (btn) btn.classList.toggle('active', keys.length > 0);
    updatePreviewSizesAndPrice(id, sizes, item.price);
}

async function toggleSizesPanel(id) {
    const panel = document.getElementById('item-sizes-panel-' + id);
    if (!panel) return;
    const item = ITEM_DATA[id] || {};
    const enabledBoxes = Array.prototype.slice.call(panel.querySelectorAll('[data-size-en]'));
    const currentlyEnabled = Object.keys(normalizeSizes(item.sizes || item.sizes_json)).length > 0
        || enabledBoxes.some(cb => cb.checked);
    const itemPrice = Number(item.price) || 0;

    if (currentlyEnabled) {
        enabledBoxes.forEach(cb => { cb.checked = false; });
        panel.querySelectorAll('[data-size-av]').forEach(av => { av.checked = false; });
        panel.classList.add('hidden');
        await saveItemSizes(id);
        showToast('Sizes disabled');
        return;
    }

    enabledBoxes.forEach(cb => {
        cb.checked = true;
        const k = cb.dataset.sizeEn;
        const priceEl = panel.querySelector('[data-size-price="' + k + '"]');
        const avEl = panel.querySelector('[data-size-av="' + k + '"]');
        if (priceEl && !(Number(priceEl.value) > 0)) priceEl.value = itemPrice > 0 ? itemPrice : 1;
        if (avEl) avEl.checked = true;
    });
    panel.classList.remove('hidden');
    await saveItemSizes(id);
    showToast('Sizes enabled');
}

async function saveItemField(id, field, value, inputEl) {
    const fd = new FormData();
    fd.append('action', 'update_item_inline');
    fd.append('item_id', id);
    fd.append(field, value);
    const d = await postAJAX(fd);
    if (!d.ok) {
        showToast(d.err || 'Update failed');
        if (inputEl && ITEM_DATA[id]) {
            if (field === 'name') inputEl.value = ITEM_DATA[id].name || '';
            if (field === 'portion_info') inputEl.value = ITEM_DATA[id].portion_info || '';
            if (field === 'price') inputEl.value = ITEM_DATA[id].price || 0;
        }
        return;
    }
    if (!ITEM_DATA[id]) ITEM_DATA[id] = {};
    if (field === 'name') {
        ITEM_DATA[id].name = d.name;
        updatePreviewItem(id, { name: d.name });
    } else if (field === 'portion_info') {
        ITEM_DATA[id].portion_info = d.portion;
        updatePreviewItem(id, { portion: d.portion });
    } else if (field === 'description') {
        ITEM_DATA[id].description = d.description || '';
        updatePreviewItem(id, { description: d.description || '' });
    } else if (field === 'price') {
        ITEM_DATA[id].price = Number(d.price);
        updatePreviewItem(id, { price: d.price });
    }
    if (inputEl) inputEl.blur();
    showToast('Saved');
}

async function saveItemSizes(id) {
    const panel = document.getElementById('item-sizes-panel-' + id);
    if (!panel) return;
    const payload = {};
    panel.querySelectorAll('[data-size-en]').forEach(cb => {
        const k = cb.dataset.sizeEn;
        if (!cb.checked) return;
        const priceEl = panel.querySelector('[data-size-price="' + k + '"]');
        const avEl = panel.querySelector('[data-size-av="' + k + '"]');
        const price = Number(priceEl ? priceEl.value : 0);
        if (price > 0) payload[k] = { price: price, available: avEl && avEl.checked ? 1 : 0 };
    });
    const fd = new FormData();
    fd.append('action', 'update_item_inline');
    fd.append('item_id', id);
    fd.append('sizes_json', Object.keys(payload).length ? JSON.stringify(payload) : '');
    const d = await postAJAX(fd);
    if (!d.ok) { showToast(d.err || 'Sizes update failed'); return; }
    if (!ITEM_DATA[id]) ITEM_DATA[id] = {};
    ITEM_DATA[id].sizes = d.sizes || {};
    ITEM_DATA[id].sizes_json = Object.keys(d.sizes || {}).length ? JSON.stringify(d.sizes) : '';
    syncSizesUI(id);
    showToast('Sizes saved');
}

async function saveCategorySizes(catId) {
    const sel = document.getElementById('cat-sizes-' + catId);
    const sizes = sel ? sel.value : '';
    const fd = new FormData();
    fd.append('action', 'apply_category_sizes');
    fd.append('category_id', catId);
    fd.append('sizes', sizes);
    const d = await postAJAX(fd);
    if (!d.ok) { showToast(d.err || 'Category sizes update failed'); return; }
    Object.keys(d.items || {}).forEach(id => {
        if (!ITEM_DATA[id]) ITEM_DATA[id] = {};
        ITEM_DATA[id].sizes = d.items[id] || {};
        ITEM_DATA[id].sizes_json = Object.keys(d.items[id] || {}).length ? JSON.stringify(d.items[id]) : '';
        syncSizesUI(id);
    });
    showToast('Category sizes saved');
}

const sizeSaveTimers = {};
document.addEventListener('change', function(e) {
    const panel = e.target.closest ? e.target.closest('.item-sizes-panel') : null;
    if (!panel) return;
    if (!e.target.matches('[data-size-en], [data-size-av]')) return;
    const id = parseInt((panel.id || '').replace('item-sizes-panel-', ''), 10);
    if (!id) return;
    if (e.target.matches('[data-size-en]') && e.target.checked) {
        const card = e.target.closest('.size-card');
        const av = card ? card.querySelector('[data-size-av]') : null;
        if (av && !av.checked) av.checked = true;
    }
    saveItemSizes(id);
});
document.addEventListener('input', function(e) {
    if (!e.target.matches || !e.target.matches('[data-size-price]')) return;
    const panel = e.target.closest('.item-sizes-panel');
    if (!panel) return;
    const id = parseInt((panel.id || '').replace('item-sizes-panel-', ''), 10);
    if (!id) return;
    clearTimeout(sizeSaveTimers[id]);
    sizeSaveTimers[id] = setTimeout(() => saveItemSizes(id), 500);
});

async function toggleBestseller(id, btn) {
    const fd = new FormData();
    fd.append('action', 'toggle_bestseller');
    fd.append('item_id', id);
    const d = await postAJAX(fd);
    if (!d.ok) { showToast(d.err || 'Update failed'); return; }
    const active = !!d.is_bestseller;
    if (!ITEM_DATA[id]) ITEM_DATA[id] = {};
    ITEM_DATA[id].is_bestseller = active ? 1 : 0;
    if (btn) btn.classList.toggle('active', active);
    ['ph-item-', 'ph-item-m-'].forEach(pfx => {
        const el = document.getElementById(pfx + 'best-' + id);
        if (el) el.classList.toggle('hidden', !active);
    });
    showToast(active ? 'Marked as BESTSELLER' : 'Removed from bestsellers');
}

async function toggleRecommended(id, btn) {
    const fd = new FormData();
    fd.append('action', 'toggle_recommended');
    fd.append('item_id', id);
    const d = await postAJAX(fd);
    if (!d.ok) { showToast(d.err || 'Update failed'); return; }
    const active = !!d.is_recommended;
    if (!ITEM_DATA[id]) ITEM_DATA[id] = {};
    ITEM_DATA[id].is_recommended = active ? 1 : 0;
    if (btn) {
        btn.classList.toggle('active', active);
        btn.setAttribute('aria-pressed', active ? 'true' : 'false');
    }
    showToast(active ? 'Recommended by the chef' : 'Removed from chef recommendations');
}

async function toggleVeg(id, btn) {
    const fd = new FormData();
    fd.append('action', 'toggle_veg');
    fd.append('item_id', id);
    const d = await postAJAX(fd);
    if (!d.ok) { showToast(d.err || 'Update failed'); return; }
    const isVeg = !!d.is_veg;
    if (!ITEM_DATA[id]) ITEM_DATA[id] = {};
    ITEM_DATA[id].is_veg = isVeg ? 1 : 0;
    if (btn) {
        btn.classList.toggle('is-veg', isVeg);
        btn.classList.toggle('is-nonveg', !isVeg);
        btn.setAttribute('aria-pressed', isVeg ? 'true' : 'false');
        const t = btn.querySelector('.veg-txt');
        if (t) t.textContent = isVeg ? 'VEG' : 'NON-VEG';
    }
    showToast(isVeg ? 'Marked as Veg' : 'Marked as Non-veg');
}

async function uploadRowImage(itemId, input) {
    const file = input.files && input.files[0];
    if (!file) return;
    const d = await uploadItemImage(itemId, file);
    input.value = '';
    if (!d.ok) return;
    if (!ITEM_DATA[itemId]) ITEM_DATA[itemId] = {};
    ITEM_DATA[itemId].image_url = d.url;
    const thumb = document.querySelector('#item-row-' + itemId + ' .item-thumb');
    if (thumb) {
        thumb.innerHTML = `<img src="${esc(d.url)}" alt="" class="w-11 h-11 sm:w-12 sm:h-12 rounded-xl object-cover border border-gray-100" loading="lazy">`;
    }
    updatePreviewItem(itemId, { image_url: d.url });
    showToast('Image updated');
}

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
        if (data.name !== undefined) { const n = el.querySelector('[id$="name-'+id+'"]'); if(n) n.textContent = data.name; }
        if (data.portion !== undefined) {
            let p = el.querySelector('[id$="portion-'+id+'"]');
            if (!p && data.portion) {
                p = document.createElement('p');
                p.className = 'ph-card-sub';
                p.id = pfx + 'portion-' + id;
                const line = el.querySelector('.ph-card-line');
                if (line) line.insertAdjacentElement('afterend', p);
            }
            if (p) {
                p.textContent = data.portion || '';
                p.classList.toggle('hidden', !data.portion);
            }
        }
        if (data.price !== undefined) {
            const item = ITEM_DATA[id] || {};
            const szNorm = normalizeSizes(item.sizes || item.sizes_json);
            const szAvail = Object.keys(szNorm).filter(k => szNorm[k] && Number(szNorm[k].available));
            const shownPrice = szAvail.length ? Number(szNorm[szAvail[0]].price) : Number(data.price);
            const pr = el.querySelector('[id$="price-'+id+'"]');
            if (pr) pr.textContent = shownPrice.toFixed(0);
        }
        if (data.image_url) {
            const img = el.querySelector('.ph-card-img img');
            if (img) img.src = data.image_url;
            else {
                const holder = el.querySelector('.ph-card-img');
                if (holder) holder.innerHTML = `<img src="${esc(data.image_url)}" alt="" loading="lazy">`;
            }
        }
        if (data.sizes !== undefined || data.sizes_json !== undefined) {
            const item = ITEM_DATA[id] || {};
            updatePreviewSizesAndPrice(id, data.sizes !== undefined ? data.sizes : data.sizes_json, item.price);
        }
        if (data.is_bestseller !== undefined) {
            const b = document.getElementById(pfx + 'best-' + id);
            if (b) b.classList.toggle('hidden', !Number(data.is_bestseller));
        }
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
        <div class="flex flex-wrap items-center gap-2 px-4 sm:px-5 py-1.5 border-b border-gray-100 bg-gradient-to-r from-gray-50/80 to-white">
            <span class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Sizes for whole category:</span>
            <select id="cat-sizes-${d.id}" class="cat-sizes-select" onchange="saveCategorySizes(${d.id})">
                <option value="">Off</option>
                <option value="S,M,L">All → S/M/L</option>
                <option value="S,M">Small + Medium</option>
                <option value="S,L">Small + Large</option>
                <option value="M,L">Medium + Large</option>
                <option value="S">Small only</option>
                <option value="M">Medium only</option>
                <option value="L">Large only</option>
            </select>
            <span class="text-[9px] font-semibold text-gray-300">Auto-saved</span>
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
        d.sizes = normalizeSizes(d.sizes);
        d.portion_info = d.portion || '';
        d.description = d.description || '';
        d.is_bestseller = Number(d.is_bestseller) ? 1 : 0;
        d.is_recommended = Number(d.is_recommended) ? 1 : 0;
        // Add to item data map
        ITEM_DATA[d.id] = {id:d.id, category_id:Number(d.category_id), restaurant_id:0, name:d.name, portion_info:d.portion||'', description:d.description||'', price:Number(d.price), is_veg:d.veg, is_available:1, image_url:d.image_url||null, is_bestseller:d.is_bestseller, is_recommended:d.is_recommended, sizes:d.sizes, sizes_json:Object.keys(d.sizes).length?JSON.stringify(d.sizes):''};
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
        const vegInp = document.getElementById('add-item-veg-input');
        if (vegInp) vegInp.value = '1';
        document.querySelectorAll('#add-veg-seg .veg-opt').forEach(b => b.classList.toggle('active', b.dataset.veg === '1'));
        showToast('Item added');
    }
}

function newItemRowHTML(d) {
    const sizesObj = normalizeSizes(d.sizes || d.sizes_json);
    const sizeKeys = Object.keys(sizesObj);
    const isBest = Number(d.is_bestseller) === 1;
    const priceNum = Number(d.price) || 0;
    const priceVal = priceNum === Math.floor(priceNum) ? priceNum : priceNum;
    const thumbHtml = d.image_url
        ? `<img src="${esc(d.image_url)}" alt="" class="w-11 h-11 sm:w-12 sm:h-12 rounded-xl object-cover border border-gray-100" loading="lazy">`
        : `<div class="w-11 h-11 sm:w-12 sm:h-12 rounded-xl border border-dashed border-gray-200 flex items-center justify-center text-gray-300 hover:text-gray-500"><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.409a2.25 2.25 0 013.182 0l2.909 2.909M3.75 21h16.5a2.25 2.25 0 002.25-2.25V5.25A2.25 2.25 0 0020.25 3H3.75A2.25 2.25 0 001.5 5.25v13.5A2.25 2.25 0 003.75 21z"/></svg></div>`;
    const sizeRows = [['S','Small'],['M','Medium'],['L','Large']].map(([k,label]) => {
        const sz = sizesObj[k];
        const val = sz ? sz.price : priceNum;
        return `<div class="size-card">
            <div class="flex items-center justify-between gap-2">
                <label class="size-pill">
                    <input type="checkbox" data-size-en="${k}" ${sz ? 'checked' : ''}>
                    <span>${label}</span>
                </label>
                <label class="inline-flex items-center gap-1.5 cursor-pointer select-none">
                    <input type="checkbox" data-size-av="${k}" ${sz && sz.available ? 'checked' : ''} class="sz-switch">
                    <span class="sz-label">Available</span>
                </label>
            </div>
            <label class="size-price">
                <span class="cur">${esc(SYM)}</span>
                <input type="number" step="0.01" min="0" data-size-price="${k}" value="${val}">
            </label>
        </div>`;
    }).join('');
    return `<div class="item-wrap group" id="item-row-${d.id}">
        <div class="flex items-center justify-between gap-2 px-4 sm:px-5 py-3">
            <div class="flex items-center gap-2 sm:gap-3 min-w-0 flex-1">
                <div class="drag-handle item-drag-handle flex items-center justify-center w-5 h-5 rounded hover:bg-gray-200 transition text-gray-300 hover:text-gray-500 flex-shrink-0" title="Drag to reorder">
                    <svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 24 24"><circle cx="9" cy="5" r="1.5"/><circle cx="15" cy="5" r="1.5"/><circle cx="9" cy="12" r="1.5"/><circle cx="15" cy="12" r="1.5"/><circle cx="9" cy="19" r="1.5"/><circle cx="15" cy="19" r="1.5"/></svg>
                </div>
                <div class="item-thumb flex-shrink-0 cursor-pointer" onclick="document.getElementById('item-img-input-${d.id}').click()" title="Change image">${thumbHtml}</div>
                <input type="file" accept="image/*" class="hidden" id="item-img-input-${d.id}" onchange="uploadRowImage(${d.id},this)">
                <div class="min-w-0 flex-1">
                    <input type="text" value="${esc(d.name)}" id="item-name-${d.id}" class="inline-name w-full min-w-0 rounded-md border border-transparent bg-transparent px-1 py-0.5 text-xs sm:text-sm font-semibold text-gray-900 hover:border-gray-200 focus:border-gray-400 focus:bg-white focus:outline-none" placeholder="Item name" onchange="saveItemField(${d.id},'name',this.value,this)" onkeydown="if(event.key==='Enter'){this.blur()}">
                    <input type="text" value="${esc(d.portion || '')}" id="item-portion-${d.id}" class="inline-portion w-full rounded-md border border-transparent bg-transparent px-1 py-0.5 text-[10px] sm:text-xs text-gray-500 hover:border-gray-200 focus:border-gray-400 focus:bg-white focus:outline-none" placeholder="Short · 5 kcal" onchange="saveItemField(${d.id},'portion_info',this.value,this)" onkeydown="if(event.key==='Enter'){this.blur()}">
                    <input type="text" value="${esc(d.description || '')}" id="item-desc-${d.id}" class="inline-portion w-full rounded-md border border-transparent bg-transparent px-1 py-0.5 text-[10px] sm:text-xs text-gray-400 hover:border-gray-200 focus:border-gray-400 focus:bg-white focus:outline-none" placeholder="Description (optional)" onchange="saveItemField(${d.id},'description',this.value,this)" onkeydown="if(event.key==='Enter'){this.blur()}">
                </div>
            </div>
            <div class="flex items-center gap-1.5 sm:gap-2 flex-none">
                <button type="button" id="item-veg-${d.id}" onclick="toggleVeg(${d.id},this)" class="veg-btn ${Number(d.veg) === 1 ? 'is-veg' : 'is-nonveg'}" title="Toggle Veg / Non-veg" aria-label="Toggle Veg / Non-veg" aria-pressed="${Number(d.veg) === 1 ? 'true' : 'false'}">
                    <span class="veg-dot"></span><span class="veg-txt">${Number(d.veg) === 1 ? 'VEG' : 'NON-VEG'}</span>
                </button>
                <button type="button" id="item-rec-${d.id}" onclick="toggleRecommended(${d.id},this)" class="rec-btn ${Number(d.is_recommended) === 1 ? 'active' : ''}" title="Recommended by the chef" aria-label="Recommended by the chef" aria-pressed="${Number(d.is_recommended) === 1 ? 'true' : 'false'}">
                    <svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8L12 3z"/></svg><span class="rec-lbl">CHEF</span>
                </button>
                <button type="button" id="item-star-${d.id}" onclick="toggleBestseller(${d.id},this)" class="best-btn ${isBest ? 'active' : ''}" title="Mark as BESTSELLER" aria-label="Bestseller">
                    <svg fill="currentColor" viewBox="0 0 20 20"><path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.286 3.958a1 1 0 00.95.69h4.162c.969 0 1.371 1.24.588 1.81l-3.368 2.446a1 1 0 00-.364 1.118l1.287 3.957c.3.922-.755 1.688-1.54 1.118l-3.368-2.446a1 1 0 00-1.176 0l-3.368 2.446c-.784.57-1.838-.196-1.539-1.118l1.287-3.957a1 1 0 00-.364-1.118L1.977 9.385c-.783-.57-.38-1.81.588-1.81h4.162a1 1 0 00.95-.69l1.286-3.958z"/></svg>
                    <span>BESTSELLER</span>
                </button>
                <span class="price-pill inline-flex h-7 items-center gap-0.5 rounded-lg border border-gray-200 bg-white px-1.5">
                    <span class="text-[10px] sm:text-[11px] font-bold" style="color:${THEME}">${esc(SYM)}</span>
                    <input type="number" step="0.01" min="0" value="${priceVal}" id="item-price-${d.id}" class="inline-price w-11 sm:w-14 rounded-md border-0 bg-transparent px-0.5 py-0.5 text-right text-xs font-bold focus:outline-none" style="color:${THEME}" onchange="saveItemField(${d.id},'price',this.value,this)" onkeydown="if(event.key==='Enter'){this.blur()}">
                </span>
                <button type="button" id="item-sizes-btn-${d.id}" onclick="toggleSizesPanel(${d.id})" class="sizes-btn ${sizeKeys.length ? 'active' : ''}" title="S/M/L sizes">S/M/L</button>
                <button onclick="toggleAvail(${d.id},this)" class="w-8 h-[18px] sm:w-9 sm:h-5 rounded-full bg-emerald-500 transition" title="Available"><span class="block w-3.5 h-3.5 sm:w-4 sm:h-4 rounded-full bg-white shadow-sm transition" style="transform:translateX(14px)"></span></button>
                <button onclick="deleteItem(${d.id},${d.category_id})" class="text-gray-400 hover:text-rose-500 transition opacity-0 group-hover:opacity-100" title="Delete"><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg></button>
            </div>
        </div>
        <div class="item-sizes-panel hidden border-t border-gray-100 px-4 sm:px-5 py-3" id="item-sizes-panel-${d.id}">
            <div class="mb-2.5 flex items-center justify-between gap-2">
                <span class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Item sizes</span>
                <span class="text-[9px] font-semibold text-gray-300">Auto-saved</span>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">${sizeRows}</div>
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
            btn.classList.add('bg-emerald-500');
            dot.style.transform = 'translateX(14px)';
            btn.title = 'Available';
        } else {
            btn.classList.remove('bg-emerald-500');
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
                        const mv = new FormData();
                        mv.append('action', 'move_item');
                        mv.append('item_id', itemId);
                        mv.append('new_category_id', toCatId);
                        postAJAX(mv);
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
    refreshBuilderPreview();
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
