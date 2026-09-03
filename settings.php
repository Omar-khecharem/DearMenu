<?php declare(strict_types=1);

/**
 * DearMenu – Settings Panel
 * PHP 8.2 + PDO + Tailwind CSS 3.x
 */

session_start();

require_once __DIR__ . '/config/database.php';

// ── Auth gate ──────────────────────────────────────────
if (empty($_SESSION['user_email'])) {
    header('Location: login.php');
    exit;
}

$db = Database::getInstance();

// ── Fetch restaurant ───────────────────────────────────
$restaurant = $db->fetchOne(
    'SELECT * FROM restaurants WHERE user_id = :uid LIMIT 1',
    ['uid' => 1]
);

if (!$restaurant) {
    $restaurant = [
        'id'              => 1,
        'user_id'         => 1,
        'name'            => 'Starbucks India',
        'slug'            => 'starbucks-india',
        'address'         => 'Phoenix Marketcity, Kurla, Mumbai',
        'phone_number'    => '+91 98765 43210',
        'order_channel'   => 'whatsapp',
        'currency_code'   => 'INR',
        'currency_symbol' => '₹',
        'theme_color'     => 'wine',
        'promo_active'    => 1,
        'promo_text'      => 'Buy any Grande beverage, get a Tall free - 4-6 PM',
        'place_type'      => 'cafe',
        'language'        => 'en',
    ];
}

// ── Counts ─────────────────────────────────────────────
$itemCount = (int)($db->fetchOne(
    'SELECT COUNT(*) AS cnt FROM menu_items WHERE restaurant_id = :rid',
    ['rid' => $restaurant['id']]
)['cnt'] ?? 0);
if ($itemCount === 0) $itemCount = 42;

$catCount = (int)($db->fetchOne(
    'SELECT COUNT(*) AS cnt FROM categories WHERE restaurant_id = :rid',
    ['rid' => $restaurant['id']]
)['cnt'] ?? 0);
if ($catCount === 0) $catCount = 3;

// ── Handle POST ────────────────────────────────────────
$success = '';
$error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        $name         = trim($_POST['restaurant_name'] ?? '');
        $address      = trim($_POST['address'] ?? '');
        $phone        = trim($_POST['phone_number'] ?? '');
        $orderChannel = $_POST['order_channel'] ?? 'whatsapp';

        if ($name === '' || $address === '' || $phone === '') {
            $error = 'All fields are required.';
        } else {
            $db->query(
                'UPDATE restaurants SET name = :n, address = :a, phone_number = :p, order_channel = :oc WHERE id = :id',
                ['n' => $name, 'a' => $address, 'p' => $phone, 'oc' => $orderChannel, 'id' => $restaurant['id']]
            );
            $restaurant['name']         = $name;
            $restaurant['address']      = $address;
            $restaurant['phone_number'] = $phone;
            $restaurant['order_channel'] = $orderChannel;
            $success = 'Profile updated successfully.';
        }
    }

    if ($action === 'update_promo') {
        $active  = isset($_POST['promo_active']) ? 1 : 0;
        $text    = trim($_POST['promo_text'] ?? '');

        $db->query(
            'UPDATE restaurants SET promo_active = :pa, promo_text = :pt WHERE id = :id',
            ['pa' => $active, 'pt' => $text, 'id' => $restaurant['id']]
        );
        $restaurant['promo_active'] = $active;
        $restaurant['promo_text']   = $text;
        $success = 'Promotion updated.';
    }

    if ($action === 'update_currency') {
        $currencies = [
            'INR' => ['INR', '₹'], 'USD' => ['USD', '$'], 'GBP' => ['GBP', '£'],
            'AED' => ['AED', 'د.إ'], 'EUR' => ['EUR', '€'], 'CAD' => ['CAD', 'C$'],
            'AUD' => ['AUD', 'A$'], 'SGD' => ['SGD', 'S$'], 'JPY' => ['JPY', '¥'],
        ];
        $code = $_POST['currency'] ?? 'INR';
        if (isset($currencies[$code])) {
            $db->query(
                'UPDATE restaurants SET currency_code = :cc, currency_symbol = :cs WHERE id = :id',
                ['cc' => $currencies[$code][0], 'cs' => $currencies[$code][1], 'id' => $restaurant['id']]
            );
            $restaurant['currency_code']   = $currencies[$code][0];
            $restaurant['currency_symbol'] = $currencies[$code][1];
            $success = 'Currency updated.';
        }
    }

    if ($action === 'signout') {
        session_destroy();
        header('Location: login.php');
        exit;
    }
}

// ── AJAX: theme_color update ───────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_theme') {
    header('Content-Type: application/json');
    $color = $_POST['theme_color'] ?? '';
    $allowed = ['forest','terracotta','charcoal','wine','ocean','amber'];
    if (in_array($color, $allowed, true)) {
        $db->query('UPDATE restaurants SET theme_color = :tc WHERE id = :id', ['tc' => $color, 'id' => $restaurant['id']]);
        echo json_encode(['ok' => true, 'color' => $color]);
    } else {
        http_response_code(400);
        echo json_encode(['ok' => false]);
    }
    exit;
}

// ── Theme mapping ──────────────────────────────────────
$themeMap = [
    'forest'     => '#046A38', 'terracotta' => '#C85A32', 'charcoal'   => '#2B2B2B',
    'wine'       => '#722F37', 'ocean'      => '#1D5D9B', 'amber'      => '#C68B59',
];
$themeHex = $themeMap[$restaurant['theme_color']] ?? '#722F37';

$placeLabels = [
    'cafe' => 'CAFE', 'restaurant' => 'RESTAURANT', 'hotel' => 'HOTEL',
    'bar' => 'BAR', 'ice_cream' => 'ICE CREAM', 'juice_corner' => 'JUICE CORNER',
];
$placeLabel = $placeLabels[$restaurant['place_type']] ?? 'RESTAURANT';

$activeNav = 'Settings';
$baseURL   = 'https://DearMenu.app/' . $restaurant['slug'];
$mapsURL   = 'https://maps.google.com/?q=' . urlencode($restaurant['address']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DearMenu – Settings</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        .nav-item.active { background: #F3F4F6; color: #111827; font-weight: 600; }
        .theme-btn.active { ring-color: #111827; }
        .toggle-track { transition: background-color .2s; }
        .toast { transform: translateY(100%); opacity: 0; transition: all .3s cubic-bezier(.4,0,.2,1); }
        .toast.show { transform: translateY(0); opacity: 1; }
    </style>
</head>
<body class="bg-gray-50 flex min-h-screen">

    <!-- ══════════════════════════════════════════════════ -->
    <!-- SIDEBAR                                           -->
    <!-- ══════════════════════════════════════════════════ -->
    <aside class="w-64 bg-white border-r border-gray-200 min-h-screen flex-shrink-0 flex flex-col">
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
        <nav class="flex-1 px-3 py-4 space-y-1">
            <?php
            $navItems = [
                ['icon' => 'M4 6h16M4 12h16M4 18h7','label' => 'Menu Builder'],
                ['icon' => 'M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2M9 5a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2M9 5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2','label' => 'POS'],
                ['icon' => 'M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0z M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z','label' => 'Live Preview'],
                ['icon' => 'M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2M9 5a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2M9 5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01','label' => 'Orders'],
                ['icon' => 'M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 0 0 1-1V5a1 1 0 0 0-1-1H5a1 1 0 0 0-1 1v2a1 1 0 0 0 1 1zm12 0h2a1 1 0 0 0 1-1V5a1 1 0 0 0-1-1h-2a1 1 0 0 0-1 1v2a1 1 0 0 0 1 1zM5 20h2a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1H5a1 1 0 0 0-1 1v2a1 1 0 0 0 1 1z','label' => 'QR Code'],
                ['icon' => 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 0 0 2.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 0 0 1.066 2.573c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 0 0-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 0 0-2.573 1.066c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 0 0-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37.996.608 2.296.07 2.572-1.065z M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0z','label' => 'Settings'],
            ];
            foreach ($navItems as $item):
                $isActive = $item['label'] === $activeNav;
            ?>
                <a href="#" class="nav-item flex items-center gap-3 px-4 py-3 text-sm font-medium text-gray-700 rounded-lg hover:bg-gray-50 transition <?= $isActive ? 'active' : '' ?>">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="<?= $item['icon'] ?>"/>
                    </svg>
                    <?= $item['label'] ?>
                    <?php if ($isActive): ?>
                        <span class="ml-auto w-1.5 h-1.5 rounded-full bg-gray-900"></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>
        <div class="px-4 py-4 border-t border-gray-100">
            <div class="flex items-center gap-3">
                <div class="w-8 h-8 rounded-full bg-gray-900 text-white flex items-center justify-center text-xs font-bold">
                    <?= strtoupper(substr($restaurant['name'], 0, 1)) ?>
                </div>
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-medium text-gray-900 truncate"><?= htmlspecialchars($restaurant['name'], ENT_QUOTES, 'UTF-8') ?></p>
                    <p class="text-xs text-gray-400 truncate"><?= $placeLabel ?> · <?= $itemCount ?> items</p>
                </div>
            </div>
        </div>
    </aside>

    <!-- ══════════════════════════════════════════════════ -->
    <!-- MAIN CONTENT                                      -->
    <!-- ══════════════════════════════════════════════════ -->
    <main class="flex-1 overflow-y-auto">
        <!-- Header -->
        <div class="bg-white border-b border-gray-200 px-8 py-5">
            <h1 class="text-lg font-bold text-gray-900">Settings</h1>
            <p class="text-sm text-gray-500">Manage your restaurant profile and preferences.</p>
        </div>

        <!-- Toast -->
        <div id="toast" class="toast fixed bottom-6 left-1/2 -translate-x-1/2 z-50 bg-gray-900 text-white text-sm font-medium px-5 py-3 rounded-xl shadow-lg flex items-center gap-2 pointer-events-none">
            <svg class="w-4 h-4 text-green-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
            <span id="toast-msg">Saved!</span>
        </div>

        <?php if ($success): ?>
            <div class="mx-8 mt-4 rounded-lg bg-green-50 border border-green-200 px-4 py-3 text-sm text-green-700 flex items-center gap-2">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                <?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="mx-8 mt-4 rounded-lg bg-red-50 border border-red-200 px-4 py-3 text-sm text-red-700">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <div class="max-w-3xl mx-auto px-8 py-8 space-y-6">

            <!-- ═══════ CARD: Profile ═══════ -->
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
                <h2 class="text-sm font-bold text-gray-900 mb-5">Profile</h2>
                <form method="POST" action="">
                    <input type="hidden" name="action" value="update_profile">

                    <div class="space-y-4">
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1.5">Restaurant name</label>
                            <input type="text" name="restaurant_name"
                                   value="<?= htmlspecialchars($restaurant['name'], ENT_QUOTES, 'UTF-8') ?>"
                                   class="w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-gray-900 focus:border-transparent transition">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1.5">Address</label>
                            <input type="text" name="address"
                                   value="<?= htmlspecialchars($restaurant['address'], ENT_QUOTES, 'UTF-8') ?>"
                                   class="w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-gray-900 focus:border-transparent transition">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1.5">WhatsApp number</label>
                            <input type="tel" name="phone_number"
                                   value="<?= htmlspecialchars($restaurant['phone_number'], ENT_QUOTES, 'UTF-8') ?>"
                                   class="w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-gray-900 focus:border-transparent transition">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1.5">Order channel</label>
                            <div class="grid grid-cols-2 gap-3">
                                <button type="button" data-channel-btn="whatsapp"
                                        class="channel-btn flex items-center justify-center gap-2 rounded-xl border px-4 py-3 text-sm font-medium transition
                                               <?= $restaurant['order_channel'] === 'whatsapp' ? 'bg-[#22C55E] text-white border-[#22C55E]' : 'border-gray-300 text-gray-700 bg-white hover:bg-gray-50' ?>">
                                    <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 0 1 2.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0 0 12.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 0 0 5.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 0 0-3.48-8.413z"/></svg>
                                    WhatsApp
                                </button>
                                <button type="button" data-channel-btn="telegram"
                                        class="channel-btn flex items-center justify-center gap-2 rounded-xl border px-4 py-3 text-sm font-medium transition
                                               <?= $restaurant['order_channel'] === 'telegram' ? 'bg-[#22C55E] text-white border-[#22C55E]' : 'border-gray-300 text-gray-700 bg-white hover:bg-gray-50' ?>">
                                    <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M11.944 0A12 12 0 0 0 0 12a12 12 0 0 0 12 12 12 12 0 0 0 12-12A12 12 0 0 0 12 0a12 12 0 0 0-.056 0zm4.962 7.224c.1-.002.321.023.465.14a.506.506 0 0 1 .171.325c.016.093.036.306.02.472-.18 1.898-.962 6.502-1.36 8.627-.168.9-.499 1.201-.82 1.23-.696.065-1.225-.46-1.9-.902-1.056-.693-1.653-1.124-2.678-1.8-1.185-.78-.417-1.21.258-1.91.177-.184 3.247-2.977 3.307-3.23.007-.032.014-.15-.056-.212s-.174-.041-.249-.024c-.106.024-1.793 1.14-5.061 3.345-.479.33-.913.49-1.302.48-.428-.008-1.252-.241-1.865-.44-.752-.245-1.349-.374-1.297-.789.027-.216.325-.437.893-.663 3.498-1.524 5.83-2.529 6.998-3.014 3.332-1.386 4.025-1.627 4.476-1.635z"/></svg>
                                    Telegram
                                </button>
                            </div>
                            <input type="hidden" id="order_channel_input" name="order_channel"
                                   value="<?= htmlspecialchars($restaurant['order_channel'], ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                    </div>

                    <button type="submit" class="mt-5 bg-[#111827] text-white text-sm font-semibold rounded-xl px-6 py-2.5 hover:bg-gray-800 transition">
                        Save profile
                    </button>
                </form>
            </div>

            <!-- ═══════ CARD: Promotions & Ads ═══════ -->
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
                <h2 class="text-sm font-bold text-gray-900 mb-5">Promotions & Ads</h2>
                <form method="POST" action="">
                    <input type="hidden" name="action" value="update_promo">
                    <div class="flex items-center justify-between mb-4">
                        <span class="text-sm text-gray-700">Enable promotional banner</span>
                        <button type="button" id="promo-toggle"
                                class="relative inline-flex h-6 w-11 items-center rounded-full transition toggle-track
                                       <?= $restaurant['promo_active'] ? 'bg-[#22C55E]' : 'bg-gray-300' ?>">
                            <span class="inline-block h-4 w-4 transform rounded-full bg-white shadow transition
                                         <?= $restaurant['promo_active'] ? 'translate-x-6' : 'translate-x-1' ?>"></span>
                        </button>
                        <input type="hidden" id="promo_active_input" name="promo_active"
                               value="<?= $restaurant['promo_active'] ? '1' : '0' ?>">
                    </div>
                    <div id="promo-fields" class="<?= $restaurant['promo_active'] ? '' : 'hidden' ?>">
                        <label class="block text-xs font-semibold text-gray-700 mb-1.5">Promotion text</label>
                        <input type="text" name="promo_text"
                               value="<?= htmlspecialchars($restaurant['promo_text'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                               placeholder="e.g. Buy any Grande beverage, get a Tall free - 4-6 PM"
                               class="w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-gray-900 focus:border-transparent transition">
                    </div>
                    <button type="submit" class="mt-4 bg-[#111827] text-white text-sm font-semibold rounded-xl px-6 py-2.5 hover:bg-gray-800 transition">
                        Save promotion
                    </button>
                </form>
            </div>

            <!-- ═══════ CARD: Currency ═══════ -->
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
                <h2 class="text-sm font-bold text-gray-900 mb-5">Currency</h2>
                <form method="POST" action="">
                    <input type="hidden" name="action" value="update_currency">
                    <select name="currency"
                            class="w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-gray-900 focus:border-transparent transition">
                        <?php
                        $currencies = [
                            'INR' => 'Indian Rupee (₹)', 'USD' => 'US Dollar ($)', 'GBP' => 'British Pound (£)',
                            'AED' => 'UAE Dirham (د.إ)', 'EUR' => 'Euro (€)', 'CAD' => 'Canadian Dollar (C$)',
                            'AUD' => 'Australian Dollar (A$)', 'SGD' => 'Singapore Dollar (S$)', 'JPY' => 'Japanese Yen (¥)',
                        ];
                        foreach ($currencies as $code => $label):
                        ?>
                            <option value="<?= $code ?>" <?= $restaurant['currency_code'] === $code ? 'selected' : '' ?>><?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="mt-4 bg-[#111827] text-white text-sm font-semibold rounded-xl px-6 py-2.5 hover:bg-gray-800 transition">
                        Save currency
                    </button>
                </form>
            </div>

            <!-- ═══════ CARD: Menu color theme ═══════ -->
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
                <h2 class="text-sm font-bold text-gray-900 mb-1">Menu color theme</h2>
                <p class="text-xs text-gray-500 mb-5">Changes are applied instantly to your live menu.</p>

                <div class="grid grid-cols-6 gap-3" id="theme-grid">
                    <?php
                    $themes = [
                        'forest'     => ['#046A38','Forest'],
                        'terracotta' => ['#C85A32','Terracotta'],
                        'charcoal'   => ['#2B2B2B','Charcoal'],
                        'wine'       => ['#722F37','Wine'],
                        'ocean'      => ['#1D5D9B','Ocean'],
                        'amber'      => ['#C68B59','Amber'],
                    ];
                    foreach ($themes as $key => [$hex, $label]):
                    ?>
                        <button type="button" data-theme="<?= $key ?>"
                                class="theme-btn flex flex-col items-center gap-2 rounded-xl border-2 p-3 transition hover:shadow-md
                                       <?= $restaurant['theme_color'] === $key ? 'border-gray-900 shadow-md' : 'border-gray-200' ?>">
                            <div class="flex -space-x-1.5">
                                <span class="w-6 h-6 rounded-full border-2 border-white shadow-sm" style="background-color:<?= $hex ?>"></span>
                                <span class="w-6 h-6 rounded-full border-2 border-white shadow-sm bg-gray-100"></span>
                            </div>
                            <span class="text-[11px] font-medium text-gray-700"><?= $label ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- ═══════ CARD: Your menu link ═══════ -->
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
                <h2 class="text-sm font-bold text-gray-900 mb-5">Your menu link</h2>

                <div class="flex items-center gap-3 mb-4">
                    <div class="flex-1 bg-gray-50 border border-gray-200 rounded-xl px-4 py-2.5 text-sm text-gray-700 font-mono truncate">
                        <?= $baseURL ?>
                    </div>
                    <a href="<?= $baseURL ?>" target="_blank"
                       class="flex-none inline-flex items-center gap-1.5 border border-gray-300 rounded-xl px-4 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50 transition">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M10 6H6a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                        Open
                    </a>
                </div>

                <div class="flex items-center gap-3">
                    <div class="flex-1 bg-gray-50 border border-gray-200 rounded-xl px-4 py-2.5 text-sm text-gray-500 truncate">
                        <?= $mapsURL ?>
                    </div>
                    <a href="<?= $mapsURL ?>" target="_blank"
                       class="flex-none inline-flex items-center gap-1.5 border border-gray-300 rounded-xl px-4 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50 transition">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        Open
                    </a>
                </div>
            </div>

            <!-- ═══════ CARD: Menu items ═══════ -->
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">
                <h2 class="text-sm font-bold text-gray-900 mb-1">Menu items</h2>
                <p class="text-sm text-gray-500 mb-5"><?= $itemCount ?> items across <?= $catCount ?> categories</p>
                <a href="#" class="inline-flex items-center gap-2 bg-[#111827] text-white text-sm font-semibold rounded-xl px-6 py-2.5 hover:bg-gray-800 transition">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h7"/></svg>
                    Open menu builder
                </a>
            </div>

            <!-- ═══════ Sign out ═══════ -->
            <form method="POST" action="">
                <input type="hidden" name="action" value="signout">
                <button type="submit"
                        class="w-full border border-red-200 text-red-600 text-sm font-semibold rounded-xl py-3 hover:bg-red-50 transition">
                    Sign out
                </button>
            </form>

        </div>
    </main>

    <!-- ══════════════════════════════════════════════════ -->
    <!-- JAVASCRIPT                                        -->
    <!-- ══════════════════════════════════════════════════ -->
    <script>
    (() => {
        'use strict';

        // ── Channel toggle ────────────────────────────
        const channelInput = document.getElementById('order_channel_input');
        document.querySelectorAll('.channel-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const val = btn.dataset.channelBtn;
                channelInput.value = val;
                document.querySelectorAll('.channel-btn').forEach(b => {
                    b.classList.remove('bg-[#22C55E]','text-white','border-[#22C55E]');
                    b.classList.add('border-gray-300','text-gray-700');
                });
                btn.classList.add('bg-[#22C55E]','text-white','border-[#22C55E]');
                btn.classList.remove('border-gray-300','text-gray-700');
            });
        });

        // ── Promo toggle ──────────────────────────────
        const promoToggle = document.getElementById('promo-toggle');
        const promoInput  = document.getElementById('promo_active_input');
        const promoFields = document.getElementById('promo-fields');
        promoToggle.addEventListener('click', () => {
            const on = promoInput.value === '1';
            promoInput.value = on ? '0' : '1';
            promoToggle.classList.toggle('bg-[#22C55E]', !on);
            promoToggle.classList.toggle('bg-gray-300', on);
            promoToggle.querySelector('span').classList.toggle('translate-x-6', !on);
            promoToggle.querySelector('span').classList.toggle('translate-x-1', on);
            promoFields.classList.toggle('hidden', on);
        });

        // ── Theme color (AJAX) ────────────────────────
        const themeGrid = document.getElementById('theme-grid');
        themeGrid.addEventListener('click', e => {
            const btn = e.target.closest('[data-theme]');
            if (!btn) return;
            const color = btn.dataset.theme;

            fetch('', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'action=update_theme&theme_color=' + encodeURIComponent(color)
            })
            .then(r => r.json())
            .then(data => {
                if (data.ok) {
                    document.querySelectorAll('.theme-btn').forEach(b => {
                        b.classList.remove('border-gray-900','shadow-md');
                        b.classList.add('border-gray-200');
                    });
                    btn.classList.add('border-gray-900','shadow-md');
                    btn.classList.remove('border-gray-200');
                    showToast('Theme updated to ' + color.charAt(0).toUpperCase() + color.slice(1));
                }
            });
        });

        // ── Toast ─────────────────────────────────────
        let toastTimer;
        function showToast(msg) {
            clearTimeout(toastTimer);
            document.getElementById('toast-msg').textContent = msg;
            document.getElementById('toast').classList.add('show');
            toastTimer = setTimeout(() => document.getElementById('toast').classList.remove('show'), 2500);
        }

        // ── Sidebar nav ───────────────────────────────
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
