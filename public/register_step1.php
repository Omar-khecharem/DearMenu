<?php declare(strict_types=1);

/**
 * DearMenu – Registration Step 2 of 3: Place details
 * PHP 8.2 + Tailwind CSS 3.x
 */

require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/locales.php';
auth_session_start();
auth_csrf_token();

$sessionEmail = isset($_SESSION['register_email']) ? auth_normalize_email((string)$_SESSION['register_email']) : '';
if (!auth_valid_email($sessionEmail)) {
    header('Location: /register');
    exit;
}

$email = $sessionEmail;
$viaGoogle = !empty($_SESSION['register_via_google']);
$existingUserId = isset($_SESSION['register_user_id']) ? (int)$_SESSION['register_user_id'] : 0;

if ($viaGoogle && $existingUserId <= 0) {
    unset($_SESSION['register_email'], $_SESSION['register_via_google']);
    header('Location: /register');
    exit;
}

// Existing account onboarding (Google or a logged-in user without a restaurant):
// make sure the account exists and does not already have a restaurant.
if ($existingUserId > 0) {
    try {
        require_once __DIR__ . '/config/database.php';
        $db = Database::getInstance();

        $user = $db->fetchOne(
            'SELECT id, email, google_id FROM users WHERE id = :id LIMIT 1',
            ['id' => $existingUserId]
        );

        if (!$user) {
            unset(
                $_SESSION['register_email'],
                $_SESSION['register_user_id'],
                $_SESSION['register_via_google'],
                $_SESSION['step1'],
                $_SESSION['step2']
            );
            header('Location: /register');
            exit;
        }

        $email = auth_normalize_email((string)$user['email']);
        $_SESSION['register_email'] = $email;
        $viaGoogle = !empty($user['google_id']);
        $_SESSION['register_via_google'] = $viaGoogle ? 1 : 0;

        $restaurant = $db->fetchOne(
            'SELECT id FROM restaurants WHERE user_id = :uid LIMIT 1',
            ['uid' => $existingUserId]
        );

        if ($restaurant) {
            if (empty($_SESSION['user_id'])) {
                auth_login_user(['id' => (int)$user['id'], 'email' => $email]);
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
    } catch (\Throwable $e) {
        error_log('Registration onboarding check error: ' . $e->getMessage());
    }
}

$errors = [];
$values = [
    'restaurant_name' => '',
    'address'         => '',
    'destination'     => 'india',
    'country'         => 'India',
    'region'          => '',
    'currency'        => 'INR',
    'language'        => 'en',
    'order_channel'   => 'whatsapp',
    'phone_number'    => '',
];

$destinations = dm_destinations();
$currencies = dm_currencies();
$languages = dm_languages();
$channels = ['whatsapp', 'telegram'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!auth_csrf_verify($_POST['_token'] ?? null)) {
        $errors[] = 'Invalid security token. Please try again.';
    } else {
        foreach ($values as $k => $v) {
            $values[$k] = trim((string)($_POST[$k] ?? $v));
        }

        if ($values['restaurant_name'] === '') {
            $errors[] = 'Restaurant name is required.';
        }
        if ($values['address'] === '') {
            $errors[] = 'Address is required.';
        }
        if ($values['phone_number'] === '') {
            $errors[] = 'Phone number is required.';
        }

        $destKey = trim((string)($_POST['destination'] ?? ''));
        $postedCountry = trim((string)($_POST['country'] ?? ''));
        $postedRegion = trim((string)($_POST['region'] ?? ''));
        $resolvedDestination = null;
        if ($destKey !== '') {
            $resolvedDestination = dm_destination($destKey);
            if ($resolvedDestination === null) {
                $errors[] = 'Please select a valid country or destination.';
            }
        } elseif ($postedCountry !== '') {
            $resolvedDestination = dm_destination_from_country_region($postedCountry, $postedRegion);
            if ($resolvedDestination === null) {
                $errors[] = 'Please select a valid country or destination.';
            }
        } else {
            $errors[] = 'Please select a valid country or destination.';
        }
        if ($resolvedDestination !== null) {
            $values['destination'] = $resolvedDestination['key'];
            $values['country'] = $resolvedDestination['country'];
            $values['region'] = (string)($resolvedDestination['region'] ?? '');
            if (!isset($_POST['currency']) || trim((string)$_POST['currency']) === '') {
                $values['currency'] = $resolvedDestination['currency'];
            }
        }

        if (!array_key_exists($values['currency'], $currencies)) {
            $errors[] = 'Please select a valid currency.';
        }
        if (!array_key_exists($values['language'], $languages)) {
            $errors[] = 'Please select a valid language.';
        }
        if (!in_array($values['order_channel'], $channels, true)) {
            $errors[] = 'Please select a valid order channel.';
        }

        if (empty($errors)) {
            $step1 = $values;
            $step1['email'] = $email;
            if ($existingUserId > 0) {
                $step1['existing_user_id'] = $existingUserId;
                $step1['via_google'] = $viaGoogle ? 1 : 0;
            }

            $_SESSION['step1'] = $step1;
            header('Location: /register/step2');
            exit;
        }
    }
} else {
    $prev = $_SESSION['step1'] ?? null;
    if (is_array($prev)) {
        foreach ($values as $k => $v) {
            if (isset($prev[$k]) && is_string($prev[$k])) {
                $values[$k] = $prev[$k];
            }
        }
    }
}

$selectedDestKey = isset($destinations[$values['destination']]) ? $values['destination'] : 'india';
$selectedDest = $destinations[$selectedDestKey];
$values['country'] = $selectedDest['country'];
$values['region'] = (string)($selectedDest['region'] ?? '');

$backUrl = $existingUserId > 0 ? '/login' : '/register';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>DearMenu – Tell us about your place</title>
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <?php require __DIR__ . '/assets/skeleton_boot.php'; ?>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        .input-focus { transition: border-color 0.15s, box-shadow 0.15s; }
        .input-focus:focus { border-color: #111827; box-shadow: 0 0 0 3px rgba(17,24,39,0.08); }
    </style>
</head>
<body class="min-h-screen bg-[#F9FAFB]">

    <!-- ── Progress Header ────────────────────────── -->
    <div class="sticky top-0 z-10 bg-white/80 backdrop-blur-md border-b border-gray-100">
        <div class="max-w-lg mx-auto px-5 pt-5 pb-3">
            <div class="flex items-center justify-between mb-2">
                <p class="text-xs font-semibold text-gray-900">Step 2 of 3</p>
                <a href="/login" class="text-xs text-gray-400 hover:text-gray-600 transition">
                    <?= $existingUserId > 0 ? 'Switch account' : 'Already have an account?' ?>
                </a>
            </div>
            <div class="w-full h-1 bg-gray-200 rounded-full overflow-hidden">
                <div class="h-full bg-gray-900 rounded-full transition-all duration-500" style="width:66%"></div>
            </div>
        </div>
    </div>

    <!-- ── Form card ──────────────────────────────── -->
    <div class="max-w-lg mx-auto px-4 sm:px-5 pt-5 pb-32">
    <form method="POST" action="" class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5 sm:p-7">
        <input type="hidden" name="_token" value="<?= htmlspecialchars(auth_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">

        <!-- Errors -->
        <?php if ($errors): ?>
            <div class="mb-5 rounded-xl bg-red-50 border border-red-200 px-4 py-3">
                <?php foreach ($errors as $e): ?>
                    <p class="text-sm text-red-600 flex items-start gap-2">
                        <svg class="w-4 h-4 mt-0.5 flex-none" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.28 7.22a.75.75 0 00-1.06 1.06L8.94 10l-1.72 1.72a.75.75 0 101.06 1.06L10 11.06l1.72 1.72a.75.75 0 101.06-1.06L11.06 10l1.72-1.72a.75.75 0 00-1.06-1.06L10 8.94 8.28 7.22z" clip-rule="evenodd"/></svg>
                        <?= htmlspecialchars($e, ENT_QUOTES, 'UTF-8') ?>
                    </p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- Heading -->
        <h1 class="text-2xl font-bold text-gray-900">Tell us about your place</h1>
        <p class="mt-1.5 text-sm text-gray-500 leading-relaxed">
            This appears on your live menu. You can change it all later.
        </p>

        <!-- ── Restaurant Name ─────────────────────── -->
        <label class="block mt-5 text-xs font-semibold text-gray-700 mb-1.5" for="restaurant_name">
            Restaurant name
        </label>
        <input id="restaurant_name" name="restaurant_name" type="text" required
               value="<?= htmlspecialchars($values['restaurant_name'], ENT_QUOTES, 'UTF-8') ?>"
               placeholder="e.g. Starbucks India"
               class="input-focus w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm
                      placeholder:text-gray-400 transition">

        <!-- ── Address ─────────────────────────────── -->
        <label class="block mt-4 text-xs font-semibold text-gray-700 mb-1.5" for="address">
            Address
        </label>
        <input id="address" name="address" type="text" required
               value="<?= htmlspecialchars($values['address'], ENT_QUOTES, 'UTF-8') ?>"
               placeholder="e.g. Phoenix Marketcity, Kurla, Mumbai"
               class="input-focus w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm
                      placeholder:text-gray-400 transition">

        <!-- ── Country + Currency side by side ─────── -->
        <div class="mt-5 grid grid-cols-2 gap-3 items-start">
            <div class="min-w-0">
                <label class="block text-[11px] font-semibold uppercase tracking-wide text-gray-500 mb-1.5" for="destination_search">
                    Country
                </label>
                <input type="hidden" id="destination" name="destination" value="<?= htmlspecialchars($selectedDestKey, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" id="country" name="country" value="<?= htmlspecialchars($values['country'], ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" id="region" name="region" value="<?= htmlspecialchars($values['region'], ENT_QUOTES, 'UTF-8') ?>">
                <div class="relative" id="destination-picker">
                    <div class="relative">
                        <svg class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 10.5a6.5 6.5 0 11-13 0 6.5 6.5 0 0113 0z"/>
                        </svg>
                        <input id="destination_search" type="text" autocomplete="off" role="combobox"
                               aria-expanded="false" aria-controls="destination_options" aria-autocomplete="list"
                               value="<?= htmlspecialchars($selectedDest['label'], ENT_QUOTES, 'UTF-8') ?>"
                               placeholder="Search country..."
                               class="input-focus w-full rounded-xl border border-gray-200 bg-gray-50/70 pl-9 pr-3 py-2.5 text-sm
                                      text-gray-900 placeholder:text-gray-400 transition">
                    </div>
                    <div id="destination_options" role="listbox"
                         class="hidden absolute z-20 mt-1.5 w-[20rem] max-w-[calc(100vw-2.5rem)] max-h-64 overflow-y-auto rounded-xl border border-gray-200 bg-white shadow-lg shadow-gray-900/5 py-1.5">
                        <?php foreach ($destinations as $key => $dest): ?>
                            <?php
                            $destSearch = strtolower(implode(' ', array_filter([
                                $key, $dest['label'], $dest['country'], $dest['region'] ?? '',
                                $dest['currency'], dm_currency_label($dest['currency']),
                            ])));
                            ?>
                            <button type="button" role="option"
                                    data-dest-key="<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>"
                                    data-dest-label="<?= htmlspecialchars($dest['label'], ENT_QUOTES, 'UTF-8') ?>"
                                    data-dest-country="<?= htmlspecialchars($dest['country'], ENT_QUOTES, 'UTF-8') ?>"
                                    data-dest-region="<?= htmlspecialchars((string)($dest['region'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                    data-dest-currency="<?= htmlspecialchars($dest['currency'], ENT_QUOTES, 'UTF-8') ?>"
                                    data-dest-search="<?= htmlspecialchars($destSearch, ENT_QUOTES, 'UTF-8') ?>"
                                    aria-selected="<?= $selectedDestKey === $key ? 'true' : 'false' ?>"
                                    class="dest-option w-full text-left px-3.5 py-2.5 text-sm hover:bg-gray-50 transition
                                           <?= $selectedDestKey === $key ? 'bg-gray-50' : '' ?>">
                                <span class="block font-medium text-gray-900"><?= htmlspecialchars($dest['label'], ENT_QUOTES, 'UTF-8') ?></span>
                                <span class="block text-[11px] text-gray-400">
                                    <?= htmlspecialchars($dest['country'], ENT_QUOTES, 'UTF-8') ?>
                                    <?= !empty($dest['region']) ? '· ' . htmlspecialchars($dest['region'], ENT_QUOTES, 'UTF-8') : '' ?>
                                    · <?= htmlspecialchars($dest['currency'] . ' ' . dm_currency_symbol($dest['currency']), ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            </button>
                        <?php endforeach; ?>
                        <p id="destination_empty" class="hidden px-3.5 py-3 text-xs text-gray-400">No matching destination.</p>
                    </div>
                </div>
            </div>
            <div class="min-w-0">
                <label class="block text-[11px] font-semibold uppercase tracking-wide text-gray-500 mb-1.5" for="currency">Currency</label>
                <div class="relative">
                    <select id="currency" name="currency"
                            class="input-focus appearance-none w-full rounded-xl border border-gray-200 bg-gray-50/70 pl-3 pr-8 py-2.5 text-sm
                                   text-gray-900 transition">
                        <?php foreach ($currencies as $code => $cur): ?>
                            <option value="<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>" <?= $values['currency'] === $code ? 'selected' : '' ?> title="<?= htmlspecialchars($cur['name'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($code . ' · ' . $cur['symbol'], ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                    <svg class="w-4 h-4 text-gray-400 absolute right-2.5 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/>
                    </svg>
                </div>
            </div>
        </div>
        <p class="mt-2 text-[11px] leading-relaxed text-gray-400">We suggest the local currency from your country — you can change it anytime.</p>

        <!-- ── Language ────────────────────────────── -->
        <label class="block mt-4 text-xs font-semibold text-gray-700 mb-1.5" for="language">
            Menu language
        </label>
        <select id="language" name="language"
                class="input-focus w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm bg-white
                       transition">
            <?php foreach ($languages as $code => $lang): ?>
                <option value="<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>" title="<?= htmlspecialchars($lang['name'], ENT_QUOTES, 'UTF-8') ?>" <?= $values['language'] === $code ? 'selected' : '' ?>><?= htmlspecialchars($lang['label'], ENT_QUOTES, 'UTF-8') ?></option>
            <?php endforeach; ?>
        </select>
        <p class="mt-1 text-[11px] text-gray-400">Sets the language of buttons and labels on your live menu. Your restaurant name and menu items stay exactly as you write them.</p>

        <!-- ── Order channel ───────────────────────── -->
        <label class="block mt-5 text-xs font-semibold text-gray-700 mb-2">Order bookings via</label>
        <input type="hidden" id="order_channel" name="order_channel" value="<?= htmlspecialchars($values['order_channel'], ENT_QUOTES, 'UTF-8') ?>">
        <div class="grid grid-cols-2 gap-3">
            <button type="button" data-channel="whatsapp"
                    class="flex items-center justify-center gap-2 rounded-xl border px-4 py-3 text-sm font-medium
                           transition
                           <?= $values['order_channel'] === 'whatsapp'
                               ? 'bg-[#22C55E] text-white ring-2 ring-black'
                               : 'border-gray-300 text-gray-700 bg-white hover:bg-gray-50' ?>">
                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24">
                    <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 0 1 2.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0 0 12.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 0 0 5.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 0 0-3.48-8.413z"/>
                </svg>
                WhatsApp
            </button>
            <button type="button" data-channel="telegram"
                    class="flex items-center justify-center gap-2 rounded-xl border px-4 py-3 text-sm font-medium
                           transition
                           <?= $values['order_channel'] === 'telegram'
                               ? 'bg-[#22C55E] text-white ring-2 ring-black'
                               : 'border-gray-300 text-gray-700 bg-white hover:bg-gray-50' ?>">
                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24">
                    <path d="M11.944 0A12 12 0 0 0 0 12a12 12 0 0 0 12 12 12 12 0 0 0 12-12A12 12 0 0 0 12 0a12 12 0 0 0-.056 0zm4.962 7.224c.1-.002.321.023.465.14a.506.506 0 0 1 .171.325c.016.093.036.306.02.472-.18 1.898-.962 6.502-1.36 8.627-.168.9-.499 1.201-.82 1.23-.696.065-1.225-.46-1.9-.902-1.056-.693-1.653-1.124-2.678-1.8-1.185-.78-.417-1.21.258-1.91.177-.184 3.247-2.977 3.307-3.23.007-.032.014-.15-.056-.212s-.174-.041-.249-.024c-.106.024-1.793 1.14-5.061 3.345-.479.33-.913.49-1.302.48-.428-.008-1.252-.241-1.865-.44-.752-.245-1.349-.374-1.297-.789.027-.216.325-.437.893-.663 3.498-1.524 5.83-2.529 6.998-3.014 3.332-1.386 4.025-1.627 4.476-1.635z"/>
                </svg>
                Telegram
            </button>
        </div>

        <!-- ── Phone number ────────────────────────── -->
        <div id="phone-group">
            <label id="phone-label" class="block mt-4 text-xs font-semibold text-gray-700 mb-1.5" for="phone_number">
                <?= $values['order_channel'] === 'telegram' ? 'Telegram number' : 'WhatsApp number' ?>
            </label>
            <input id="phone_number" name="phone_number" type="tel" required
                   value="<?= htmlspecialchars($values['phone_number'], ENT_QUOTES, 'UTF-8') ?>"
                   placeholder="+91 98765 43210"
                   class="input-focus w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm
                          placeholder:text-gray-400 transition">
            <p class="mt-1 text-[11px] text-gray-400">no verification needed</p>
        </div>

        <!-- ── Nav buttons ─────────────────────────── -->
        <div class="fixed bottom-0 left-0 right-0 bg-white/90 backdrop-blur-md border-t border-gray-100">
            <div class="max-w-lg mx-auto px-5 py-4 flex gap-3">
                <a href="<?= htmlspecialchars($backUrl, ENT_QUOTES, 'UTF-8') ?>"
                   class="flex-none rounded-xl border border-gray-300 px-5 py-3 text-sm font-medium
                          text-gray-700 hover:bg-gray-50 active:scale-[0.98] transition-all">
                    Back
                </a>
                <button type="submit"
                        class="flex-1 bg-[#111827] text-white text-sm font-semibold rounded-xl py-3
                               hover:bg-gray-800 active:scale-[0.98] transition-all">
                    Continue
                </button>
            </div>
        </div>
    </form>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', () => {
        /* ── Searchable destination selector + auto currency ── */
        const destPicker     = document.getElementById('destination-picker');
        const destSearch     = document.getElementById('destination_search');
        const destOptions    = document.getElementById('destination_options');
        const destEmpty      = document.getElementById('destination_empty');
        const destHidden     = document.getElementById('destination');
        const countryHidden  = document.getElementById('country');
        const regionHidden   = document.getElementById('region');
        const currencySelect = document.getElementById('currency');

        if (destPicker && destSearch && destOptions && destHidden && currencySelect) {
            const options = Array.from(destOptions.querySelectorAll('.dest-option'));

            const filterDestinations = (query) => {
                const q = query.trim().toLowerCase();
                let visible = 0;
                options.forEach(btn => {
                    const hay = (btn.dataset.destSearch || '').toLowerCase();
                    const show = q === '' || hay.includes(q);
                    btn.classList.toggle('hidden', !show);
                    if (show) visible++;
                });
                if (destEmpty) destEmpty.classList.toggle('hidden', visible > 0);
            };

            const openDestinations = () => {
                destOptions.classList.remove('hidden');
                destSearch.setAttribute('aria-expanded', 'true');
            };
            const closeDestinations = () => {
                destOptions.classList.add('hidden');
                destSearch.setAttribute('aria-expanded', 'false');
            };

            const selectDestination = (btn) => {
                destHidden.value = btn.dataset.destKey || '';
                if (countryHidden) countryHidden.value = btn.dataset.destCountry || '';
                if (regionHidden) regionHidden.value = btn.dataset.destRegion || '';
                destSearch.value = btn.dataset.destLabel || '';
                options.forEach(b => {
                    const active = b === btn;
                    b.classList.toggle('bg-gray-50', active);
                    b.setAttribute('aria-selected', active ? 'true' : 'false');
                });
                const suggested = btn.dataset.destCurrency || '';
                if (suggested && Array.from(currencySelect.options).some(o => o.value === suggested)) {
                    currencySelect.value = suggested;
                }
                closeDestinations();
            };

            destSearch.addEventListener('focus', () => {
                filterDestinations('');
                openDestinations();
                destSearch.select();
            });
            destSearch.addEventListener('input', () => {
                filterDestinations(destSearch.value);
                openDestinations();
            });
            destSearch.addEventListener('keydown', (e) => {
                if (e.key === 'Escape') {
                    destSearch.value = destOptions.querySelector('.dest-option[aria-selected="true"]')?.dataset.destLabel || destSearch.value;
                    closeDestinations();
                } else if (e.key === 'Enter') {
                    const firstVisible = options.find(b => !b.classList.contains('hidden'));
                    if (firstVisible) {
                        e.preventDefault();
                        selectDestination(firstVisible);
                    }
                }
            });
            options.forEach(btn => {
                btn.addEventListener('click', () => selectDestination(btn));
            });
            document.addEventListener('click', (e) => {
                if (!destPicker.contains(e.target)) closeDestinations();
            });
        }

        const channelBtns  = document.querySelectorAll('[data-channel]');
        const channelInput = document.getElementById('order_channel');
        const phoneLabel   = document.getElementById('phone-label');

        function paint() {
            const val = channelInput.value === 'telegram' ? 'telegram' : 'whatsapp';
            channelBtns.forEach(btn => {
                const active = btn.dataset.channel === val;
                btn.classList.toggle('bg-[#22C55E]', active);
                btn.classList.toggle('text-white', active);
                btn.classList.toggle('ring-2', active);
                btn.classList.toggle('ring-black', active);
                btn.classList.toggle('border-gray-300', !active);
                btn.classList.toggle('text-gray-700', !active);
                btn.classList.toggle('bg-white', !active);
            });
            if (phoneLabel) {
                phoneLabel.textContent = val === 'telegram' ? 'Telegram number' : 'WhatsApp number';
            }
        }

        channelBtns.forEach(btn => {
            btn.addEventListener('click', () => {
                channelInput.value = btn.dataset.channel;
                paint();
            });
        });

        paint();
    });
    </script>

</body>
</html>
