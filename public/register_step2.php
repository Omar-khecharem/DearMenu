<?php declare(strict_types=1);

/**
 * DearMenu – Register Step 3 of 3: Set up your menu style
 * PHP 8.2 + Tailwind CSS 3.x
 */

require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/locales.php';
require_once __DIR__ . '/config/default_menu.php';
auth_session_start();
auth_csrf_token();

if (empty($_SESSION['step1']) || empty($_SESSION['step1']['email']) || empty($_SESSION['register_email'])) {
    header('Location: /register');
    exit;
}

$errors = [];
$values = [
    'place_type'      => 'cafe',
    'menu_preference' => 'both',
    'theme_color'     => 'wine',
    'combine_menus'   => '0',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfOk = auth_csrf_verify($_POST['_token'] ?? null);

    foreach ($values as $k => $v) {
        $values[$k] = trim((string)($_POST[$k] ?? $v));
    }
    $values['combine_menus'] = isset($_POST['combine_menus']) ? '1' : '0';

    $allowed_place  = ['cafe','restaurant','hotel','bar','ice_cream','juice_corner'];
    $allowed_menu   = ['pure_veg','non_veg','both'];
    $allowed_colors = ['forest','terracotta','charcoal','wine','ocean','amber'];

    if (!$csrfOk) {
        $errors[] = 'Invalid security token. Please try again.';
    } else {
        if (!in_array($values['place_type'], $allowed_place, true)) {
            $errors[] = 'Invalid place type.';
        }
        if (!in_array($values['menu_preference'], $allowed_menu, true)) {
            $errors[] = 'Invalid menu preference.';
        }
        if (!in_array($values['theme_color'], $allowed_colors, true)) {
            $errors[] = 'Invalid theme color.';
        }
    }

    if (empty($errors)) {
        $step1 = $_SESSION['step1'];
        $email = auth_normalize_email((string)$step1['email']);
        $existingUserId = (int)($step1['existing_user_id'] ?? 0);
        $passwordHash = (string)($step1['password_hash'] ?? '');

        if (!auth_valid_email($email)) {
            $errors[] = 'Your registration session expired. Please start again.';
        } else {
            require_once __DIR__ . '/config/database.php';

            try {
                $db = Database::getInstance();

                // ── Generate slug: shop-name + city (place name) ──
                $slug = mb_strtolower(trim((string)($step1['restaurant_name'] ?? 'my-restaurant')), 'UTF-8');
                $slug = preg_replace('/[^a-z0-9]+/', '-', (string)$slug);
                $slug = trim((string)$slug, '-');

                $addrParts = array_map('trim', explode(',', (string)($step1['address'] ?? '')));
                $placeSlug = '';
                $addrFiltered = array_filter($addrParts, fn($p) => $p !== '');
                if (count($addrFiltered) >= 2) {
                    $placeSlug = mb_strtolower((string)end($addrFiltered), 'UTF-8');
                    $placeSlug = preg_replace('/[^a-z0-9]+/', '-', $placeSlug);
                    $placeSlug = trim((string)$placeSlug, '-');
                }
                if ($placeSlug !== '' && $placeSlug !== $slug) {
                    $slug = $slug . '-' . $placeSlug;
                }
                if ($slug === '') {
                    $slug = 'restaurant-' . bin2hex(random_bytes(4));
                }

                $orig = $slug;
                $c = 1;
                while ($db->fetchOne('SELECT id FROM restaurants WHERE slug = :s', ['s' => $slug])) {
                    $slug = $orig . '-' . $c++;
                }

                $cur = dm_currency_pair((string)($step1['currency'] ?? 'INR'));
                $region = trim((string)($step1['region'] ?? ''));
                $region = $region !== '' ? $region : null;
                $language = dm_normalize_language((string)($step1['language'] ?? 'en'));

                $db->beginTransaction();

                $userId = 0;
                $loginEmail = $email;

                if ($existingUserId > 0) {
                    $user = $db->fetchOne(
                        'SELECT id, email FROM users WHERE id = :id LIMIT 1 FOR UPDATE',
                        ['id' => $existingUserId]
                    );

                    if (!$user) {
                        $db->rollBack();
                        $errors[] = 'Your account could not be found. Please start again.';
                    } else {
                        $existingRestaurant = $db->fetchOne(
                            'SELECT id FROM restaurants WHERE user_id = :uid LIMIT 1',
                            ['uid' => $existingUserId]
                        );

                        if ($existingRestaurant) {
                            $db->rollBack();
                            $loginEmail = (string)$user['email'];
                            if (empty($_SESSION['user_id'])) {
                                auth_login_user(['id' => (int)$user['id'], 'email' => $loginEmail]);
                            }
                            unset(
                                $_SESSION['register_email'],
                                $_SESSION['register_user_id'],
                                $_SESSION['register_via_google'],
                                $_SESSION['step1'],
                                $_SESSION['step2']
                            );
                            header('Location: /live-preview');
                            exit;
                        }

                        $userId = (int)$user['id'];
                        $loginEmail = (string)$user['email'];
                    }
                } else {
                    $duplicate = $db->fetchOne(
                        'SELECT id FROM users WHERE email = :e LIMIT 1 FOR UPDATE',
                        ['e' => $email]
                    );

                    if ($duplicate) {
                        $db->rollBack();
                        $errors[] = 'This email is already registered. Please log in with your existing account or use a different email address.';
                    } else {
                        $storedHash = $passwordHash !== ''
                            ? $passwordHash
                            : password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
                        $db->query(
                            'INSERT INTO users (email, password_hash, created_at) VALUES (:e, :p, NOW())',
                            ['e' => $email, 'p' => $storedHash]
                        );
                        $userId = (int)$db->lastInsertId();
                    }
                }

                if ($userId > 0) {
                    $db->query(
                        'INSERT INTO restaurants
                         (user_id, name, slug, address, country, region, currency_code, currency_symbol,
                          language, order_channel, phone_number, place_type, menu_preference,
                          theme_color, promo_active, created_at)
                         VALUES
                         (:uid, :name, :slug, :addr, :country, :region, :cc, :cs,
                          :lang, :oc, :phone, :pt, :mp, :tc, 1, NOW())',
                        [
                            'uid'    => $userId,
                            'name'   => $step1['restaurant_name'] ?? 'My Restaurant',
                            'slug'   => $slug,
                            'addr'   => $step1['address'] ?? '',
                            'country'=> $step1['country'] ?? 'India',
                            'region' => $region,
                            'cc'     => $cur[0],
                            'cs'     => $cur[1],
                            'lang'   => $language,
                            'oc'     => $step1['order_channel'] ?? 'whatsapp',
                            'phone'  => $step1['phone_number'] ?? '',
                            'pt'     => $values['place_type'],
                            'mp'     => $values['menu_preference'],
                            'tc'     => $values['theme_color'],
                        ]
                    );

                    $newRestaurantId = (int)$db->lastInsertId();
                    dm_seed_default_menu_if_empty($db, $newRestaurantId);

                    $_SESSION['step2'] = $values;
                    $db->commit();

                    auth_login_user(['id' => $userId, 'email' => $loginEmail]);
                    unset(
                        $_SESSION['register_email'],
                        $_SESSION['register_user_id'],
                        $_SESSION['register_via_google'],
                        $_SESSION['step1'],
                        $_SESSION['step2']
                    );

                    header('Location: /live-preview');
                    exit;
                }
            } catch (\Throwable $e) {
                if (isset($db) && $db->getPdo()->inTransaction()) {
                    $db->rollBack();
                }
                if ($e instanceof \PDOException && (string)$e->getCode() === '23000') {
                    $errors[] = 'This email is already registered. Please log in with your existing account or use a different email address.';
                } else {
                    error_log('Registration error: ' . $e->getMessage());
                    $errors[] = 'Something went wrong. Please try again.';
                }
            }
        }
    }
}

$step1 = $_SESSION['step1'] ?? [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>DearMenu – Set up your menu style</title>
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        .input-focus { transition: border-color 0.15s, box-shadow 0.15s; }
        .input-focus:focus { border-color: #111827; box-shadow: 0 0 0 3px rgba(17,24,39,0.08); }
        .place-card.selected  { border-color: #111827 !important; border-width: 2px; background: #F9FAFB; }
        .color-card.selected  { border-color: #111827 !important; border-width: 2px; background: #F9FAFB; }
        .pref-btn.selected    { border-color: #111827 !important; background: #F9FAFB; }
        @keyframes dm-loader-slide {
            0%   { transform: translateX(-120%); }
            100% { transform: translateX(260%); }
        }
        .dm-loader-bar { animation: dm-loader-slide 1.4s ease-in-out infinite; }
    </style>
</head>
<body class="min-h-screen bg-[#F9FAFB]">

    <!-- ── Progress Header ────────────────────────── -->
    <div class="sticky top-0 z-10 bg-white/80 backdrop-blur-md border-b border-gray-100">
        <div class="max-w-lg mx-auto px-5 pt-5 pb-3">
            <div class="flex items-center justify-between mb-2">
                <p class="text-xs font-semibold text-gray-900">Step 3 of 3</p>
                <a href="/register/details" class="text-xs text-gray-400 hover:text-gray-600 transition flex items-center gap-1">
                    <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5L8.25 12l7.5-7.5"/></svg>
                    Back
                </a>
            </div>
            <div class="w-full h-1 bg-gray-200 rounded-full overflow-hidden">
                <div class="h-full bg-gray-900 rounded-full transition-all duration-500" style="width:100%"></div>
            </div>
        </div>
    </div>

    <!-- ── Form ───────────────────────────────────── -->
    <form method="POST" action="" class="max-w-lg mx-auto px-5 pb-32">
        <input type="hidden" name="_token" value="<?= htmlspecialchars(auth_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">

        <!-- Errors -->
        <?php if ($errors): ?>
            <div class="mt-4 rounded-xl bg-red-50 border border-red-200 px-4 py-3">
                <?php foreach ($errors as $e): ?>
                    <p class="text-sm text-red-600 flex items-start gap-2">
                        <svg class="w-4 h-4 mt-0.5 flex-none" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.28 7.22a.75.75 0 00-1.06 1.06L8.94 10l-1.72 1.72a.75.75 0 101.06 1.06L10 11.06l1.72 1.72a.75.75 0 101.06-1.06L11.06 10l1.72-1.72a.75.75 0 00-1.06-1.06L10 8.94 8.28 7.22z" clip-rule="evenodd"/></svg>
                        <?= htmlspecialchars($e, ENT_QUOTES, 'UTF-8') ?>
                    </p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- Heading -->
        <h1 class="mt-6 text-2xl font-bold text-gray-900">Set up your menu style</h1>
        <p class="mt-1 text-sm text-gray-500 leading-relaxed">
            We'll load starter items based on your choices.
        </p>

        <!-- ═══════════════════════════════════════════ -->
        <!-- SECTION 1 – Place Type                      -->
        <!-- ═══════════════════════════════════════════ -->
        <h2 class="mt-6 text-lg font-bold text-gray-900">What type of place is it?</h2>

        <div class="mt-4 grid grid-cols-3 gap-3">
            <!-- Café -->
            <button type="button" data-place="cafe"
                    class="place-card flex flex-col items-center gap-2 rounded-xl border border-gray-200 p-4
                           hover:border-gray-400 transition
                           <?= $values['place_type'] === 'cafe' ? 'selected' : '' ?>">
                <svg class="w-7 h-7 text-gray-600" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M18 8h1a4 4 0 0 1 0 8h-1M2 8h16v9a4 4 0 0 1-4 4H6a4 4 0 0 1-4-4V8z"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 1v3M10 1v3M14 1v3"/>
                </svg>
                <span class="text-xs font-medium text-gray-700">Café</span>
            </button>

            <!-- Restaurant -->
            <button type="button" data-place="restaurant"
                    class="place-card flex flex-col items-center gap-2 rounded-xl border border-gray-200 p-4
                           hover:border-gray-400 transition
                           <?= $values['place_type'] === 'restaurant' ? 'selected' : '' ?>">
                <svg class="w-7 h-7 text-gray-600" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 2v7c0 1.1.9 2 2 2h4a2 2 0 0 0 2-2V2M7 2v20M21 15V2a5 5 0 0 0-5 5v6c0 1.1.9 2 2 2h3zm0 0v7"/>
                </svg>
                <span class="text-xs font-medium text-gray-700">Restaurant</span>
            </button>

            <!-- Hotel -->
            <button type="button" data-place="hotel"
                    class="place-card flex flex-col items-center gap-2 rounded-xl border border-gray-200 p-4
                           hover:border-gray-400 transition
                           <?= $values['place_type'] === 'hotel' ? 'selected' : '' ?>">
                <svg class="w-7 h-7 text-gray-600" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 21V7a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v14M9 21V11h6v10M3 11h18"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 7v.01M15 7v.01"/>
                </svg>
                <span class="text-xs font-medium text-gray-700">Hotel</span>
            </button>

            <!-- Bar -->
            <button type="button" data-place="bar"
                    class="place-card flex flex-col items-center gap-2 rounded-xl border border-gray-200 p-4
                           hover:border-gray-400 transition
                           <?= $values['place_type'] === 'bar' ? 'selected' : '' ?>">
                <svg class="w-7 h-7 text-gray-600" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 2h8l-4 9v8M5 22h14M12 11v4"/>
                </svg>
                <span class="text-xs font-medium text-gray-700">Bar</span>
            </button>

            <!-- Ice Cream -->
            <button type="button" data-place="ice_cream"
                    class="place-card flex flex-col items-center gap-2 rounded-xl border border-gray-200 p-4
                           hover:border-gray-400 transition
                           <?= $values['place_type'] === 'ice_cream' ? 'selected' : '' ?>">
                <svg class="w-7 h-7 text-gray-600" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 2c1.5 2 2.5 3 2.5 5a2.5 2.5 0 0 1-5 0c0-2 1-3 2.5-5z"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 7h8l-2 13a2 2 0 0 1-2 2h-0a2 2 0 0 1-2-2L8 7z"/>
                </svg>
                <span class="text-xs font-medium text-gray-700">Ice Cream</span>
            </button>

            <!-- Juice Corner -->
            <button type="button" data-place="juice_corner"
                    class="place-card flex flex-col items-center gap-2 rounded-xl border border-gray-200 p-4
                           hover:border-gray-400 transition
                           <?= $values['place_type'] === 'juice_corner' ? 'selected' : '' ?>">
                <svg class="w-7 h-7 text-gray-600" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 2h8l-1 14H9L8 2zM9 16h6v2a2 2 0 0 1-2 2h-2a2 2 0 0 1-2-2v-2z"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v4M10 8h4"/>
                </svg>
                <span class="text-xs font-medium text-gray-700">Juice Corner</span>
            </button>
        </div>

        <input type="hidden" id="place_type" name="place_type" value="<?= htmlspecialchars($values['place_type'], ENT_QUOTES, 'UTF-8') ?>">

        <!-- ═══════════════════════════════════════════ -->
        <!-- SECTION 2 – Menu Preference                 -->
        <!-- ═══════════════════════════════════════════ -->
        <h2 class="mt-8 text-lg font-bold text-gray-900">Menu preference</h2>

        <div class="mt-4 grid grid-cols-3 gap-3">
            <!-- Pure Veg -->
            <button type="button" data-pref="pure_veg"
                    class="pref-btn flex items-center justify-center gap-2 rounded-xl border border-gray-200
                           px-3 py-3 text-sm font-medium transition
                           <?= $values['menu_preference'] === 'pure_veg' ? 'selected bg-gray-50' : '' ?>">
                <span class="w-3 h-3 rounded-sm bg-green-500 inline-block"></span>
                Pure Veg
            </button>

            <!-- Non-Veg -->
            <button type="button" data-pref="non_veg"
                    class="pref-btn flex items-center justify-center gap-2 rounded-xl border border-gray-200
                           px-3 py-3 text-sm font-medium transition
                           <?= $values['menu_preference'] === 'non_veg' ? 'selected bg-gray-50' : '' ?>">
                <span class="inline-block w-0 h-0 border-l-[6px] border-l-transparent border-r-[6px] border-r-transparent
                             border-b-[10px] border-b-red-500"></span>
                Non-Veg
            </button>

            <!-- Both -->
            <button type="button" data-pref="both"
                    class="pref-btn flex items-center justify-center gap-2 rounded-xl border border-gray-200
                           px-3 py-3 text-sm font-medium transition
                           <?= $values['menu_preference'] === 'both' ? 'selected bg-gray-50' : '' ?>">
                <span class="flex gap-0.5">
                    <span class="w-2.5 h-2.5 rounded-sm bg-green-500 inline-block"></span>
                    <span class="inline-block w-0 h-0 border-l-[5px] border-l-transparent border-r-[5px] border-r-transparent
                                 border-b-[8px] border-b-red-500"></span>
                </span>
                Both
            </button>
        </div>

        <input type="hidden" id="menu_preference" name="menu_preference"
               value="<?= htmlspecialchars($values['menu_preference'], ENT_QUOTES, 'UTF-8') ?>">

        <!-- ═══════════════════════════════════════════ -->
        <!-- SECTION 3 – Theme Color                     -->
        <!-- ═══════════════════════════════════════════ -->
        <h2 class="mt-8 text-lg font-bold text-gray-900">Choose your menu color</h2>

        <div class="mt-4 grid grid-cols-3 gap-3">
            <?php
            $themes = [
                'forest'     => ['primary' => '#046A38', 'light' => '#D1FAE5', 'label' => 'Forest'],
                'terracotta' => ['primary' => '#C85A32', 'light' => '#FEE2E2', 'label' => 'Terracotta'],
                'charcoal'   => ['primary' => '#2B2B2B', 'light' => '#E5E7EB', 'label' => 'Charcoal'],
                'wine'       => ['primary' => '#722F37', 'light' => '#FDE8E8', 'label' => 'Wine'],
                'ocean'      => ['primary' => '#1D5D9B', 'light' => '#DBEAFE', 'label' => 'Ocean'],
                'amber'      => ['primary' => '#C68B59', 'light' => '#FEF3C7', 'label' => 'Amber'],
            ];
            foreach ($themes as $key => $t):
            ?>
                <button type="button" data-color="<?= $key ?>"
                        class="color-card flex flex-col items-center gap-2 rounded-xl border border-gray-200 p-4
                               hover:border-gray-400 transition
                               <?= $values['theme_color'] === $key ? 'selected' : '' ?>">
                    <div class="flex -space-x-1.5">
                        <span class="w-6 h-6 rounded-full border-2 border-white shadow-sm"
                              style="background-color:<?= $t['primary'] ?>"></span>
                        <span class="w-6 h-6 rounded-full border-2 border-white shadow-sm"
                              style="background-color:<?= $t['light'] ?>"></span>
                    </div>
                    <span class="text-xs font-medium text-gray-700"><?= $t['label'] ?></span>
                </button>
            <?php endforeach; ?>
        </div>

        <input type="hidden" id="theme_color" name="theme_color"
               value="<?= htmlspecialchars($values['theme_color'], ENT_QUOTES, 'UTF-8') ?>">

        <!-- ═══════════════════════════════════════════ -->
        <!-- SECTION 4 – Combine menus checkbox           -->
        <!-- ═══════════════════════════════════════════ -->
        <label class="mt-6 flex items-start gap-3 cursor-pointer group">
            <input type="checkbox" name="combine_menus" value="1"
                   <?= $values['combine_menus'] === '1' ? 'checked' : '' ?>
                   class="mt-0.5 w-4 h-4 rounded border-gray-300 text-gray-900 focus:ring-gray-900 transition">
            <span class="text-sm text-gray-600 leading-snug group-hover:text-gray-900 transition">
                Combine all menus into one — Load starter items from Café, Restaurant, Hotel & Bar together.
            </span>
        </label>

        <!-- ── Submit (fixed at bottom) ────────────── -->
        <div class="fixed bottom-0 left-0 right-0 bg-white/90 backdrop-blur-md border-t border-gray-100">
            <div class="max-w-lg mx-auto px-5 py-4 flex gap-3">
                <a href="/register/details"
                   class="flex-none rounded-xl border border-gray-300 px-5 py-3 text-sm font-medium
                          text-gray-700 hover:bg-gray-50 active:scale-[0.98] transition-all">
                    Back
                </a>
                <button type="submit"
                        class="flex-1 bg-[#111827] text-white text-sm font-semibold rounded-xl py-3
                               hover:bg-gray-800 active:scale-[0.98] transition-all">
                    Build my menu
                </button>
            </div>
        </div>
    </form>

    <div id="building-loader" class="fixed inset-0 z-50 hidden items-center justify-center bg-[#F9FAFB]/90 backdrop-blur-sm px-5" role="status" aria-live="polite" aria-hidden="true">
        <div class="w-full max-w-sm rounded-2xl bg-white border border-gray-100 shadow-xl shadow-gray-900/5 px-7 py-9 text-center">
            <div class="relative mx-auto h-14 w-14">
                <div class="absolute inset-0 rounded-full border-4 border-gray-100"></div>
                <div class="absolute inset-0 rounded-full border-4 border-transparent border-t-[#111827] animate-spin"></div>
                <div class="absolute inset-0 flex items-center justify-center">
                    <svg class="w-5 h-5 text-gray-900" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 2v7c0 1.1.9 2 2 2h4a2 2 0 002-2V2M7 2v20M21 15V2a5 5 0 00-5 5v6c0 1.1.9 2 2 2h3zm0 0v7"/>
                    </svg>
                </div>
            </div>
            <h2 class="mt-5 text-lg font-bold text-gray-900">Building your menu</h2>
            <p class="mt-1 text-sm text-gray-500">Almost ready…</p>
            <div class="mt-5 h-1.5 w-full overflow-hidden rounded-full bg-gray-100">
                <div class="dm-loader-bar h-full w-1/2 rounded-full bg-gray-900"></div>
            </div>
        </div>
    </div>

    <!-- ── Interactive JS ─────────────────────────── -->
    <script>
    document.addEventListener('DOMContentLoaded', () => {

        const buildForm = document.querySelector('form[method="POST"]');
        const buildingLoader = document.getElementById('building-loader');
        if (buildForm && buildingLoader) {
            buildForm.addEventListener('submit', () => {
                if (!buildForm.checkValidity()) return;
                buildingLoader.classList.remove('hidden');
                buildingLoader.classList.add('flex');
                buildingLoader.setAttribute('aria-hidden', 'false');
                document.body.classList.add('overflow-hidden');
                const submitBtn = buildForm.querySelector('button[type="submit"]');
                if (submitBtn) {
                    submitBtn.disabled = true;
                    submitBtn.classList.add('opacity-75', 'cursor-wait');
                }
            });
        }
        window.addEventListener('pageshow', () => {
            if (!buildingLoader) return;
            buildingLoader.classList.add('hidden');
            buildingLoader.classList.remove('flex');
            buildingLoader.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('overflow-hidden');
            const submitBtn = buildForm ? buildForm.querySelector('button[type="submit"]') : null;
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.classList.remove('opacity-75', 'cursor-wait');
            }
        });

        /* ── Place type cards ────────────────────── */
        const placeInput  = document.getElementById('place_type');
        document.querySelectorAll('[data-place]').forEach(btn => {
            btn.addEventListener('click', () => {
                document.querySelectorAll('.place-card').forEach(c => c.classList.remove('selected'));
                btn.classList.add('selected');
                placeInput.value = btn.dataset.place;
            });
        });

        /* ── Menu preference buttons ─────────────── */
        const prefInput = document.getElementById('menu_preference');
        document.querySelectorAll('[data-pref]').forEach(btn => {
            btn.addEventListener('click', () => {
                document.querySelectorAll('.pref-btn').forEach(b => b.classList.remove('selected'));
                btn.classList.add('selected');
                prefInput.value = btn.dataset.pref;
            });
        });

        /* ── Theme color cards ───────────────────── */
        const colorInput = document.getElementById('theme_color');
        document.querySelectorAll('[data-color]').forEach(btn => {
            btn.addEventListener('click', () => {
                document.querySelectorAll('.color-card').forEach(c => c.classList.remove('selected'));
                btn.classList.add('selected');
                colorInput.value = btn.dataset.color;
            });
        });
    });
    </script>

</body>
</html>
