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
                    dm_seed_default_menu_if_empty(
                        $db,
                        $newRestaurantId,
                        (string)$values['place_type'],
                        (string)$values['menu_preference'],
                        $values['combine_menus'] === '1'
                    );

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
    <?php require __DIR__ . '/assets/skeleton_boot.php'; ?>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        .input-focus { transition: border-color 0.15s, box-shadow 0.15s; }
        .input-focus:focus { border-color: #111827; box-shadow: 0 0 0 3px rgba(17,24,39,0.08); }
        .place-card { transition: border-color .2s ease, background .2s ease, transform .2s cubic-bezier(.22,1,.36,1), box-shadow .2s ease; }
        .place-card:active, .pref-btn:active, .color-card:active { transform: scale(.97); }
        .place-card.selected  { border-color: #111827 !important; border-width: 2px; background: #F9FAFB; box-shadow: 0 10px 24px -14px rgba(17,24,39,.45); }
        .color-card { transition: border-color .2s ease, background .2s ease, transform .2s cubic-bezier(.22,1,.36,1), box-shadow .2s ease; }
        .color-card.selected  { border-color: #111827 !important; border-width: 2px; background: #F9FAFB; box-shadow: 0 10px 24px -14px rgba(17,24,39,.45); }
        .pref-btn { position: relative; overflow: hidden; transition: border-color .2s ease, background .2s ease, transform .2s cubic-bezier(.22,1,.36,1), box-shadow .2s ease, opacity .2s ease; }
        .pref-btn::after {
            content: ''; position: absolute; inset: 0; border-radius: inherit; pointer-events: none;
            background: radial-gradient(circle at 30% 20%, rgba(17,24,39,.07), transparent 60%);
            opacity: 0; transition: opacity .25s ease;
        }
        .pref-btn.selected { border-color: #111827 !important; border-width: 2px; background: #F9FAFB; box-shadow: 0 10px 24px -14px rgba(17,24,39,.45); }
        .pref-btn.selected::after { opacity: 1; }
        .pref-btn.is-disabled { opacity: .38; cursor: not-allowed; }
        .pref-btn .pref-check {
            position: absolute; top: 6px; right: 6px; width: 14px; height: 14px; border-radius: 999px;
            background: #111827; color: #fff; display: flex; align-items: center; justify-content: center;
            transform: scale(0); opacity: 0; transition: transform .25s cubic-bezier(.34,1.56,.64,1), opacity .2s ease;
        }
        .pref-btn.selected .pref-check { transform: scale(1); opacity: 1; }
        .pref-check svg { width: 8px; height: 8px; }

                /* Minimal build loader */
        .dm-loader { background: #fff; }
        .dm-loader-inner { width: 100%; max-width: 330px; text-align: center; padding: 8px 0; animation: dmIn .35s ease both; }
        @keyframes dmIn { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
        .dm-loader-eyebrow { margin: 0 0 8px; font-size: 9px; font-weight: 700; letter-spacing: .22em; text-transform: uppercase; color: #9CA3AF; }
        .dm-loader-mark { width: 54px; margin: 0 auto 22px; display: flex; flex-direction: column; align-items: flex-start; gap: 6px; }
        .dm-loader-mark span { display: block; height: 2px; width: 100%; border-radius: 99px; background: #111827; transform-origin: left center; animation: dmLine 1.35s ease-in-out infinite; }
        .dm-loader-mark span:nth-child(2) { width: 68%; animation-delay: .16s; }
        .dm-loader-mark span:nth-child(3) { width: 42%; animation-delay: .32s; }
        @keyframes dmLine { 0%, 100% { transform: scaleX(.28); opacity: .28; } 50% { transform: scaleX(1); opacity: 1; } }
        .dm-loader-check { display: none; width: 44px; height: 44px; margin: 0 auto 20px; border: 2px solid #111827; border-radius: 50%; align-items: center; justify-content: center; color: #111827; animation: dmPop .35s cubic-bezier(.34,1.56,.64,1) both; }
        @keyframes dmPop { from { transform: scale(.75); opacity: 0; } to { transform: scale(1); opacity: 1; } }
        .dm-loader-title { margin: 0; font-size: 20px; font-weight: 800; letter-spacing: -.02em; color: #111827; }
        .dm-loader-stage { margin: 8px 0 0; min-height: 20px; font-size: 13px; color: #6B7280; transition: opacity .2s ease, transform .2s ease; }
        .dm-loader-stage.is-swapping { opacity: 0; transform: translateY(4px); }
        .dm-loader-progress { margin-top: 24px; height: 2px; border-radius: 99px; background: #E5E7EB; overflow: hidden; }
        .dm-loader-fill { display: block; height: 100%; width: 0%; background: #111827; transition: width .55s cubic-bezier(.22,1,.36,1); }
        .dm-loader-meta { display: flex; align-items: center; justify-content: space-between; margin-top: 10px; font-size: 10px; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; color: #9CA3AF; }
        .dm-loader-pct { color: #111827; font-variant-numeric: tabular-nums; }
        .dm-loader-close { display: none; margin: 20px auto 0; padding: 9px 16px; border: 1px solid #111827; border-radius: 10px; background: #fff; color: #111827; font-size: 12px; font-weight: 700; cursor: pointer; }
        .dm-loader-close:hover { background: #111827; color: #fff; }
        .dmx-ready .dm-loader-mark { display: none; }
        .dmx-ready .dm-loader-check { display: flex; }
        .dmx-ready .dm-loader-fill { width: 100% !important; }
        .dmx-error .dm-loader-mark span { animation-play-state: paused; opacity: .25; }
        .dmx-error .dm-loader-close { display: inline-flex; align-items: center; justify-content: center; }
        .dmx-error .dm-loader-fill { background: #9CA3AF; }
        @media (prefers-reduced-motion: reduce) {
            .dm-loader-mark span, .dm-loader-inner, .dm-loader-check { animation: none !important; }
            .dm-loader-fill, .dm-loader-stage, .pref-btn, .place-card, .color-card { transition-duration: .01ms !important; }
        }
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

        <div id="build-error" class="hidden mt-4 rounded-xl bg-red-50 border border-red-200 px-4 py-3 text-sm text-red-600" role="alert"></div>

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
                           px-3 py-3.5 text-sm font-semibold
                           <?= $values['menu_preference'] === 'pure_veg' ? 'selected bg-gray-50' : '' ?>">
                <span class="w-3 h-3 rounded-sm bg-green-500 inline-block flex-none"></span>
                <span class="truncate">Pure Veg</span>
                <span class="pref-check"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 13l4 4L19 7"/></svg></span>
            </button>

            <!-- Non-Veg -->
            <button type="button" data-pref="non_veg"
                    class="pref-btn flex items-center justify-center gap-2 rounded-xl border border-gray-200
                           px-3 py-3.5 text-sm font-semibold
                           <?= $values['menu_preference'] === 'non_veg' ? 'selected bg-gray-50' : '' ?>">
                <span class="inline-block w-0 h-0 border-l-[6px] border-l-transparent border-r-[6px] border-r-transparent
                             border-b-[10px] border-b-red-500 flex-none"></span>
                <span class="truncate">Non-Veg</span>
                <span class="pref-check"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 13l4 4L19 7"/></svg></span>
            </button>

            <!-- Both -->
            <button type="button" data-pref="both"
                    class="pref-btn flex items-center justify-center gap-2 rounded-xl border border-gray-200
                           px-3 py-3.5 text-sm font-semibold
                           <?= $values['menu_preference'] === 'both' ? 'selected bg-gray-50' : '' ?>">
                <span class="flex gap-0.5 flex-none">
                    <span class="w-2.5 h-2.5 rounded-sm bg-green-500 inline-block"></span>
                    <span class="inline-block w-0 h-0 border-l-[5px] border-l-transparent border-r-[5px] border-r-transparent
                                 border-b-[8px] border-b-red-500"></span>
                </span>
                <span class="truncate">Both</span>
                <span class="pref-check"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 13l4 4L19 7"/></svg></span>
            </button>
        </div>

        <input type="hidden" id="menu_preference" name="menu_preference"
               value="<?= htmlspecialchars($values['menu_preference'], ENT_QUOTES, 'UTF-8') ?>">
        <p class="mt-2 text-xs text-gray-400" id="pref-hint">Choose the starter menu style that fits your kitchen.</p>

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

    <div id="building-loader" class="dm-loader fixed inset-0 z-50 hidden items-center justify-center px-6" role="status" aria-live="polite" aria-hidden="true">
        <div class="dm-loader-inner">
            <div class="dm-loader-mark" aria-hidden="true"><span></span><span></span><span></span></div>
            <div class="dm-loader-check" aria-hidden="true">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 13l4 4L19 7"/></svg>
            </div>
            <p class="dm-loader-eyebrow">DearMenu</p>
            <h2 class="dm-loader-title" id="dmx-title">Building your menu</h2>
            <p class="dm-loader-stage" id="dmx-stage">Setting the table…</p>
            <div class="dm-loader-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" id="dmx-progress">
                <span class="dm-loader-fill" id="dmx-bar"></span>
            </div>
            <div class="dm-loader-meta">
                <span class="dm-loader-pct" id="dmx-pct">0%</span>
                <span>Please wait</span>
            </div>
            <button type="button" id="dmx-close" class="dm-loader-close">Back to edit</button>
        </div>
    </div>

<!-- ── Interactive JS ─────────────────────────── -->
    <script>
    document.addEventListener('DOMContentLoaded', () => {
        const buildForm = document.querySelector('form[method="POST"]');
        const buildingLoader = document.getElementById('building-loader');
        const buildError = document.getElementById('build-error');

        /* ── Place type cards ─────────────────────── */
        const placeInput = document.getElementById('place_type');
        const combineInput = document.querySelector('input[name="combine_menus"]');
        const prefInput = document.getElementById('menu_preference');
        const prefHint = document.getElementById('pref-hint');
        const prefButtons = Array.from(document.querySelectorAll('[data-pref]'));
        const prefHints = {
            pure_veg: 'Pure Veg — only veg dishes are loaded as your starters.',
            non_veg: 'Non-Veg — your menu features non-veg dishes (falls back to all if none exist).',
            both: 'Both — veg and non-veg dishes are loaded together.'
        };
        const prefCounts = {
            cafe: { pure_veg: 41, non_veg: 7, both: 48 },
            restaurant: { pure_veg: 15, non_veg: 13, both: 28 },
            hotel: { pure_veg: 15, non_veg: 11, both: 26 },
            bar: { pure_veg: 15, non_veg: 12, both: 27 },
            ice_cream: { pure_veg: 14, non_veg: 4, both: 18 },
            juice_corner: { pure_veg: 13, non_veg: 4, both: 17 }
        };

        function updatePrefHint() {
            if (!prefHint) return;
            let text = prefHints[prefInput.value] || prefHints.both;
            const counts = prefCounts[placeInput ? placeInput.value : 'cafe'];
            if (counts && counts[prefInput.value]) {
                text += ' About ' + counts[prefInput.value] + ' starter items.';
            }
            prefHint.textContent = text;
        }

        function selectPref(value) {
            const target = prefButtons.find(b => b.dataset.pref === value);
            if (!target) return;
            prefButtons.forEach(b => {
                const on = b === target;
                b.classList.toggle('selected', on);
                b.setAttribute('aria-pressed', on ? 'true' : 'false');
            });
            prefInput.value = value;
            updatePrefHint();
        }

        document.querySelectorAll('[data-place]').forEach(btn => {
            btn.addEventListener('click', () => {
                document.querySelectorAll('.place-card').forEach(c => c.classList.remove('selected'));
                btn.classList.add('selected');
                placeInput.value = btn.dataset.place;
                updatePrefHint();
            });
        });

        prefButtons.forEach(btn => {
            btn.addEventListener('click', () => {
                selectPref(btn.dataset.pref);
            });
        });
        updatePrefHint();

        /* ── Theme color cards ────────────────────── */
        const colorInput = document.getElementById('theme_color');
        document.querySelectorAll('[data-color]').forEach(btn => {
            btn.addEventListener('click', () => {
                document.querySelectorAll('.color-card').forEach(c => c.classList.remove('selected'));
                btn.classList.add('selected');
                colorInput.value = btn.dataset.color;
            });
        });

        /* ── Premium build loader ─────────────────── */
        const dmxTitle = document.getElementById('dmx-title');
        const dmxStage = document.getElementById('dmx-stage');
        const dmxBar = document.getElementById('dmx-bar');
        const dmxPct = document.getElementById('dmx-pct');
        const dmxProgress = document.getElementById('dmx-progress');
        const dmxSteps = Array.from(document.querySelectorAll('.dmx-step'));
        const dmxClose = document.getElementById('dmx-close');
        const stageList = [
            { pct: 8,  text: 'Setting the table…' },
            { pct: 30, text: 'Preparing your kitchen…' },
            { pct: 54, text: 'Plating categories & dishes…' },
            { pct: 76, text: 'Polishing your menu design…' },
            { pct: 90, text: 'Almost ready…' }
        ];
        let loaderActive = false;
        let stageTimers = [];
        let creepTimer = null;
        let currentPct = 0;

        function setLoaderPct(value) {
            currentPct = Math.max(0, Math.min(100, value));
            if (dmxBar) dmxBar.style.width = currentPct.toFixed(1) + '%';
            if (dmxPct) dmxPct.textContent = Math.round(currentPct) + '%';
            if (dmxProgress) dmxProgress.setAttribute('aria-valuenow', String(Math.round(currentPct)));
        }

        function swapStageText(text) {
            if (!dmxStage || dmxStage.textContent === text) return;
            dmxStage.classList.add('is-swapping');
            setTimeout(() => {
                dmxStage.textContent = text;
                dmxStage.classList.remove('is-swapping');
            }, 170);
        }

        function markStep(stageIndex) {
            const stepIndex = Math.min(dmxSteps.length - 1, Math.max(0, Math.round(stageIndex * (dmxSteps.length - 1) / (stageList.length - 1))));
            dmxSteps.forEach((el, idx) => {
                el.classList.toggle('is-done', idx < stepIndex);
                el.classList.toggle('is-active', idx === stepIndex);
            });
        }

        function stopLoaderTimers() {
            stageTimers.forEach(clearTimeout);
            stageTimers = [];
            if (creepTimer) clearInterval(creepTimer);
            creepTimer = null;
            loaderActive = false;
        }

        function resetWorkspace() {
            if (dmxStage) { dmxStage.textContent = stageList[0].text; dmxStage.classList.remove('is-swapping'); }
            dmxSteps.forEach(el => el.classList.remove('is-done', 'is-active'));
            setLoaderPct(0);
        }

        function showLoader() {
            if (!buildingLoader) return;
            stopLoaderTimers();
            loaderActive = true;
            buildingLoader.classList.remove('hidden', 'dmx-ready', 'dmx-error');
            buildingLoader.classList.add('flex');
            buildingLoader.setAttribute('aria-hidden', 'false');
            document.body.classList.add('overflow-hidden');
            if (buildError) buildError.classList.add('hidden');
            if (dmxTitle) dmxTitle.textContent = 'Building your menu';
            resetWorkspace();
            setLoaderPct(stageList[0].pct);
            markStep(0);
            const delays = [520, 1080, 1700, 2350];
            stageList.slice(1).forEach((stage, idx) => {
                stageTimers.push(setTimeout(() => {
                    if (!loaderActive) return;
                    setLoaderPct(stage.pct);
                    swapStageText(stage.text);
                    markStep(idx + 1);
                }, delays[idx] || (idx + 1) * 600));
            });
            creepTimer = setInterval(() => {
                if (!loaderActive) return;
                if (currentPct < 92) {
                    const next = currentPct + Math.max(0.25, (93 - currentPct) * 0.035);
                    setLoaderPct(Math.min(92.5, next));
                }
            }, 140);
        }

        function closeLoader() {
            if (!buildingLoader) return;
            stopLoaderTimers();
            buildingLoader.classList.add('hidden');
            buildingLoader.classList.remove('flex', 'dmx-ready', 'dmx-error');
            buildingLoader.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('overflow-hidden');
        }

        function finishSuccess(url) {
            stopLoaderTimers();
            dmxSteps.forEach(el => { el.classList.remove('is-active'); el.classList.add('is-done'); });
            setLoaderPct(100);
            if (dmxTitle) dmxTitle.textContent = 'Your menu is ready';
            if (dmxStage) { dmxStage.textContent = 'Opening your live preview…'; }
            if (buildingLoader) buildingLoader.classList.add('dmx-ready');
            setTimeout(() => { window.location.href = url; }, 1050);
        }

        function finishError(message) {
            stopLoaderTimers();
            if (dmxTitle) dmxTitle.textContent = 'Could not build the menu';
            if (dmxStage) dmxStage.textContent = message || 'Please try again.';
            if (buildingLoader) buildingLoader.classList.add('dmx-error');
            if (buildError) {
                buildError.textContent = message || 'Something went wrong. Please try again.';
                buildError.classList.remove('hidden');
                buildError.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
            if (buildForm) {
                buildForm.dataset.busy = '0';
                const submitBtn = buildForm.querySelector('button[type="submit"]');
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.classList.remove('opacity-75', 'cursor-wait');
                }
            }
        }

        if (dmxClose) dmxClose.addEventListener('click', closeLoader);

        if (buildForm && buildingLoader && window.fetch && window.FormData) {
            buildForm.addEventListener('submit', (e) => {
                if (buildForm.dataset.busy === '1') { e.preventDefault(); return; }
                if (!buildForm.checkValidity()) return;
                e.preventDefault();
                buildForm.dataset.busy = '1';
                const submitBtn = buildForm.querySelector('button[type="submit"]');
                if (submitBtn) {
                    submitBtn.disabled = true;
                    submitBtn.classList.add('opacity-75', 'cursor-wait');
                }
                showLoader();
                const body = new FormData(buildForm);
                fetch(buildForm.getAttribute('action') || window.location.href, {
                    method: 'POST',
                    body,
                    credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                }).then(async (res) => {
                    const html = await res.text();
                    let finalUrl;
                    try { finalUrl = new URL(res.url || window.location.href, window.location.href); }
                    catch (_) { finalUrl = new URL(window.location.href); }
                    const changedPage = finalUrl.pathname !== window.location.pathname;
                    if (res.ok && changedPage) {
                        finishSuccess(finalUrl.href);
                        return;
                    }
                    let msg = '';
                    try {
                        const doc = new DOMParser().parseFromString(html, 'text/html');
                        const box = doc.querySelector('.bg-red-50');
                        msg = box ? (box.textContent || '').replace(/\s+/g, ' ').trim() : '';
                    } catch (_) {}
                    finishError(msg || 'Something went wrong. Please try again.');
                }).catch(() => {
                    finishError('Connection lost. Check your network and try again.');
                });
            });
        }

        window.addEventListener('pageshow', () => {
            stopLoaderTimers();
            if (buildingLoader) {
                buildingLoader.classList.add('hidden');
                buildingLoader.classList.remove('flex', 'dmx-ready', 'dmx-error');
                buildingLoader.setAttribute('aria-hidden', 'true');
            }
            document.body.classList.remove('overflow-hidden');
            if (buildForm) {
                buildForm.dataset.busy = '0';
                const submitBtn = buildForm.querySelector('button[type="submit"]');
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.classList.remove('opacity-75', 'cursor-wait');
                }
            }
        });
    });
    </script>

</body>
</html>
