<?php declare(strict_types=1);

/**
 * DearMenu – Register Step 1 of 2
 * PHP 8.2 + Tailwind CSS 3.x
 */

session_start();

// Generate CSRF token if not present
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];
$values = [
    'email'           => '',
    'password'        => '',
    'restaurant_name' => '',
    'address'         => '',
    'country'         => 'India',
    'currency'        => 'INR',
    'language'        => 'en',
    'order_channel'   => 'whatsapp',
    'phone_number'    => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($values as $k => $v) {
        $values[$k] = trim($_POST[$k] ?? $v);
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
    if ($values['email'] === '' || !filter_var($values['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'A valid email address is required.';
    }
    if (strlen($values['password']) < 8) {
        $errors[] = 'Password must be at least 8 characters.';
    }

    if (empty($errors)) {
        $_SESSION['step1'] = $values;
        header('Location: /register/step2');
        exit;
    }
}

$prev = $_SESSION['step1'] ?? null;
if ($prev) {
    foreach ($values as $k => $v) {
        $values[$k] = $prev[$k] ?? $v;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>DearMenu – Tell us about your place</title>
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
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
                <p class="text-xs font-semibold text-gray-900">Step 1 of 2</p>
                <a href="/login" class="text-xs text-gray-400 hover:text-gray-600 transition">Already have an account?</a>
            </div>
            <div class="w-full h-1 bg-gray-200 rounded-full overflow-hidden">
                <div class="h-full bg-gray-900 rounded-full transition-all duration-500" style="width:50%"></div>
            </div>
        </div>
    </div>

    <!-- ── Form ───────────────────────────────────── -->
    <form method="POST" action="" class="max-w-lg mx-auto px-5 pb-32">
        <input type="hidden" name="_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">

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
        <h1 class="mt-6 text-2xl font-bold text-gray-900">Tell us about your place</h1>
        <p class="mt-1 text-sm text-gray-500 leading-relaxed">
            This appears on your live menu. You can change it all later.
        </p>

        <!-- ── Email ─────────────────────────────── -->
        <label class="block mt-6 text-xs font-semibold text-gray-700 mb-1.5" for="email">
            Email address
        </label>
        <input id="email" name="email" type="email" required
               value="<?= htmlspecialchars($values['email'], ENT_QUOTES, 'UTF-8') ?>"
               placeholder="you@example.com"
               class="input-focus w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm
                      placeholder:text-gray-400 transition">

        <!-- ── Password ──────────────────────────── -->
        <label class="block mt-4 text-xs font-semibold text-gray-700 mb-1.5" for="password">
            Password
        </label>
        <input id="password" name="password" type="password" required minlength="8"
               value="<?= htmlspecialchars($values['password'], ENT_QUOTES, 'UTF-8') ?>"
               placeholder="Min. 8 characters"
               class="input-focus w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm
                      placeholder:text-gray-400 transition">

        <!-- ── Restaurant Name ─────────────────────── -->
        <label class="block mt-6 text-xs font-semibold text-gray-700 mb-1.5" for="restaurant_name">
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

        <!-- ── Country + Currency ───────────────────── -->
        <div class="mt-4 grid grid-cols-2 gap-3">
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1.5" for="country">Country</label>
                <select id="country" name="country"
                        class="input-focus w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm bg-white
                               transition">
                    <?php
                    $countries = ['India','United States','United Kingdom','UAE','Canada','Australia','Germany','France','Singapore','Japan'];
                    foreach ($countries as $c):
                    ?>
                        <option value="<?= $c ?>" <?= $values['country'] === $c ? 'selected' : '' ?>><?= $c ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-700 mb-1.5" for="currency">Currency</label>
                <select id="currency" name="currency"
                        class="input-focus w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm bg-white
                               transition">
                    <?php
                    $currencies = [
                        'INR' => 'Indian Rupee (₹)',
                        'USD' => 'US Dollar ($)',
                        'GBP' => 'British Pound (£)',
                        'AED' => 'UAE Dirham (د.إ)',
                        'CAD' => 'Canadian Dollar (C$)',
                        'AUD' => 'Australian Dollar (A$)',
                        'EUR' => 'Euro (€)',
                        'SGD' => 'Singapore Dollar (S$)',
                        'JPY' => 'Japanese Yen (¥)',
                    ];
                    foreach ($currencies as $code => $label):
                    ?>
                        <option value="<?= $code ?>" <?= $values['currency'] === $code ? 'selected' : '' ?>><?= $label ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <!-- ── Language ────────────────────────────── -->
        <label class="block mt-4 text-xs font-semibold text-gray-700 mb-1.5" for="language">
            Menu language
        </label>
        <select id="language" name="language"
                class="input-focus w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm bg-white
                       transition">
            <?php
            $languages = [
                'en' => 'English',
                'hi' => 'Hindi',
                'ar' => 'Arabic',
                'fr' => 'French',
                'de' => 'German',
                'es' => 'Spanish',
                'pt' => 'Portuguese',
                'ja' => 'Japanese',
            ];
            foreach ($languages as $code => $label):
            ?>
                <option value="<?= $code ?>" <?= $values['language'] === $code ? 'selected' : '' ?>><?= $label ?></option>
            <?php endforeach; ?>
        </select>
        <p class="mt-1 text-[11px] text-gray-400">Sets the default language guests see on your live menu. English is used unless changed.</p>

        <!-- ── Order channel ───────────────────────── -->
        <label class="block mt-5 text-xs font-semibold text-gray-700 mb-2">Order bookings via</label>
        <input type="hidden" id="order_channel" name="order_channel" value="<?= $values['order_channel'] ?>">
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
            <label class="block mt-4 text-xs font-semibold text-gray-700 mb-1.5" for="phone_number">
                WhatsApp number
            </label>
            <input id="phone_number" name="phone_number" type="tel"
                   value="<?= htmlspecialchars($values['phone_number'], ENT_QUOTES, 'UTF-8') ?>"
                   placeholder="+91 98765 43210"
                   class="input-focus w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm
                          placeholder:text-gray-400 transition">
            <p class="mt-1 text-[11px] text-gray-400">no verification needed</p>
        </div>

        <!-- ── Nav buttons ─────────────────────────── -->
        <div class="fixed bottom-0 left-0 right-0 bg-white/90 backdrop-blur-md border-t border-gray-100">
            <div class="max-w-lg mx-auto px-5 py-4 flex gap-3">
                <a href="/login"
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

    <script>
    document.addEventListener('DOMContentLoaded', () => {
        const channelBtns = document.querySelectorAll('[data-channel]');
        const phoneGroup  = document.getElementById('phone-group');
        const channelInput = document.getElementById('order_channel');

        function sync() {
            const active = document.querySelector('[data-channel].bg-\\[\\#22C55E\\]');
            const val = active?.dataset.channel ?? 'whatsapp';
            channelInput.value = val;
            phoneGroup.style.display = val === 'whatsapp' ? 'block' : 'none';
        }
        channelBtns.forEach(btn => {
            btn.addEventListener('click', () => {
                channelBtns.forEach(b => { b.classList.remove('bg-[#22C55E]','text-white','ring-2','ring-black'); b.classList.add('border-gray-300','text-gray-700','bg-white'); });
                btn.classList.add('bg-[#22C55E]','text-white','ring-2','ring-black');
                btn.classList.remove('border-gray-300','text-gray-700','bg-white');
                sync();
            });
        });
        sync();
    });
    </script>

</body>
</html>
