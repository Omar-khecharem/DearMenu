<?php declare(strict_types=1);

/**
 * DearMenu – QR Code Management
 * PHP 8.2 + PDO + Tailwind CSS 3.x + qrcode.js
 */

session_start();

require_once __DIR__ . '/config/database.php';

// ── Auth gate ──────────────────────────────────────────
if (empty($_SESSION['user_email'])) {
    header('Location: login.php');
    exit;
}

$db = Database::getInstance();

// ── Fetch restaurant (hardcoded user_id=1 for demo) ────
$restaurant = $db->fetchOne(
    'SELECT * FROM restaurants WHERE user_id = :uid LIMIT 1',
    ['uid' => 1]
);

if (!$restaurant) {
    $restaurant = [
        'id'              => 1,
        'name'            => 'Starbucks India',
        'slug'            => 'starbucks-india',
        'address'         => 'Phoenix Marketcity, Kurla, Mumbai',
        'place_type'      => 'cafe',
        'theme_color'     => 'wine',
        'currency_symbol' => '₹',
        'language'        => 'en',
    ];
}

// ── Fetch tables ────────────────────────────────────────
$tables = $db->fetchAll(
    'SELECT * FROM tables WHERE restaurant_id = :rid ORDER BY table_number ASC',
    ['rid' => $restaurant['id']]
);
$tableCount = count($tables);

// Fallback demo
if ($tableCount === 0) {
    $tableCount = 8;
}

// ── Fetch stats ────────────────────────────────────────
$totalItems = (int)($db->fetchOne(
    'SELECT COUNT(*) AS cnt FROM menu_items WHERE restaurant_id = :rid',
    ['rid' => $restaurant['id']]
)['cnt'] ?? 0);

if ($totalItems === 0) {
    $totalItems = 42;
}

// Languages count (distinct from menu items or fallback)
$langCount = (int)($db->fetchOne(
    'SELECT COUNT(DISTINCT language) AS cnt FROM restaurants WHERE id = :id',
    ['id' => $restaurant['id']]
)['cnt'] ?? 0);

if ($langCount === 0) {
    $langCount = 16;
}

// ── Theme color mapping ────────────────────────────────
$themeMap = [
    'forest'     => '#046A38',
    'terracotta' => '#C85A32',
    'charcoal'   => '#2B2B2B',
    'wine'       => '#722F37',
    'ocean'      => '#1D5D9B',
    'amber'      => '#C68B59',
];
$themeHex = $themeMap[$restaurant['theme_color']] ?? '#722F37';

// ── Place type label ───────────────────────────────────
$placeLabels = [
    'cafe'         => 'CAFE',
    'restaurant'   => 'RESTAURANT',
    'hotel'        => 'HOTEL',
    'bar'          => 'BAR',
    'ice_cream'    => 'ICE CREAM',
    'juice_corner' => 'JUICE CORNER',
];
$placeLabel = $placeLabels[$restaurant['place_type']] ?? 'RESTAURANT';

// ── Menu URL ───────────────────────────────────────────
$menuUrl = 'https://dearmenu.com/' . htmlspecialchars($restaurant['slug'], ENT_QUOTES, 'UTF-8');

// ── Active nav ─────────────────────────────────────────
$activeNav = 'QR Code';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DearMenu – QR Codes</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
    <style>
        .nav-item.active { background: #F3F4F6; color: #111827; font-weight: 600; }

        /* QR canvas sharp rendering */
        #main-qr canvas, #main-qr img { image-rendering: pixelated; }

        /* Table card QR */
        .table-qr canvas, .table-qr img { image-rendering: pixelated; }

        /* Toast notification */
        .toast {
            transform: translateY(100%);
            opacity: 0;
            transition: all .3s cubic-bezier(.4,0,.2,1);
        }
        .toast.show {
            transform: translateY(0);
            opacity: 1;
        }

        /* Frame style variants */
        .frame-rounded #main-qr { border-radius: 1rem; }
        .frame-square  #main-qr { border-radius: 0; }
        .frame-dot     #main-qr { border-radius: 50%; }
    </style>
</head>
<body class="bg-gray-50 flex min-h-screen" style="--theme:<?= $themeHex ?>">

    <!-- ══════════════════════════════════════════════════ -->
    <!-- SIDEBAR                                           -->
    <!-- ══════════════════════════════════════════════════ -->
    <aside class="w-64 bg-white border-r border-gray-200 min-h-screen flex-shrink-0 flex flex-col">

        <!-- Logo -->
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

        <!-- Nav items -->
        <nav class="flex-1 px-3 py-4 space-y-1">
            <?php
            $navItems = [
                ['icon' => 'M4 6h16M4 12h16M4 18h7',            'label' => 'Menu Builder'],
                ['icon' => 'M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2M9 5a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2M9 5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2', 'label' => 'POS'],
                ['icon' => 'M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0z M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z', 'label' => 'Live Preview'],
                ['icon' => 'M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2M9 5a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2M9 5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01', 'label' => 'Orders'],
                ['icon' => 'M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 0 0 1-1V5a1 1 0 0 0-1-1H5a1 1 0 0 0-1 1v2a1 1 0 0 0 1 1zm12 0h2a1 1 0 0 0 1-1V5a1 1 0 0 0-1-1h-2a1 1 0 0 0-1 1v2a1 1 0 0 0 1 1zM5 20h2a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1H5a1 1 0 0 0-1 1v2a1 1 0 0 0 1 1z', 'label' => 'QR Code'],
                ['icon' => 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 0 0 2.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 0 0 1.066 2.573c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 0 0-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 0 0-2.573 1.066c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 0 0-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37.996.608 2.296.07 2.572-1.065z M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0z', 'label' => 'Settings'],
            ];
            foreach ($navItems as $item):
                $isActive = $item['label'] === $activeNav;
            ?>
                <a href="#"
                   class="nav-item flex items-center gap-3 px-4 py-3 text-sm font-medium text-gray-700
                          rounded-lg hover:bg-gray-50 transition
                          <?= $isActive ? 'active' : '' ?>">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="1.5"
                         viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="<?= $item['icon'] ?>"/>
                    </svg>
                    <?= $item['label'] ?>
                    <?php if ($isActive): ?>
                        <span class="ml-auto w-1.5 h-1.5 rounded-full bg-gray-900"></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <!-- Sidebar footer -->
        <div class="px-4 py-4 border-t border-gray-100">
            <div class="flex items-center gap-3">
                <div class="w-8 h-8 rounded-full bg-gray-900 text-white flex items-center justify-center text-xs font-bold">
                    <?= strtoupper(substr($restaurant['name'], 0, 1)) ?>
                </div>
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-medium text-gray-900 truncate">
                        <?= htmlspecialchars($restaurant['name'], ENT_QUOTES, 'UTF-8') ?>
                    </p>
                    <p class="text-xs text-gray-400 truncate">
                        <?= $placeLabel ?> · <?= $totalItems ?> items
                    </p>
                </div>
            </div>
        </div>
    </aside>

    <!-- ══════════════════════════════════════════════════ -->
    <!-- MAIN CONTENT                                      -->
    <!-- ══════════════════════════════════════════════════ -->
    <main class="flex-1 overflow-y-auto">

        <!-- ── Page Header ─────────────────────────── -->
        <div class="bg-white border-b border-gray-200 px-8 py-5 flex items-center justify-between">
            <div>
                <h1 class="text-lg font-bold text-gray-900">
                    <?= htmlspecialchars($restaurant['name'], ENT_QUOTES, 'UTF-8') ?>
                </h1>
                <p class="text-sm text-gray-500">
                    <?= $placeLabel ?> · <?= $totalItems ?> items
                </p>
            </div>

            <div class="flex items-center gap-3">
                <!-- Download PNG -->
                <button id="btn-download"
                        class="inline-flex items-center gap-2 bg-[#111827] text-white text-sm font-semibold
                               rounded-lg px-4 py-2.5 hover:bg-gray-800 transition">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round"
                              d="M4 16v1a3 3 0 0 0 3 3h10a3 3 0 0 0 3-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                    </svg>
                    Download PNG
                </button>

                <!-- Copy link -->
                <button id="btn-copy"
                        class="inline-flex items-center gap-2 border border-gray-300 text-gray-700 text-sm font-medium
                               rounded-lg px-4 py-2.5 hover:bg-gray-50 transition">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round"
                              d="M13.828 10.172a4 4 0 0 0-5.656 0l-4 4a4 4 0 1 0 5.656 5.656l1.102-1.101m-.758-4.899a4 4 0 0 0 5.656 0l4-4a4 4 0 0 0-5.656-5.656l-1.1 1.1"/>
                    </svg>
                    Copy link
                </button>
            </div>
        </div>

        <!-- ── Two-Column Section ──────────────────── -->
        <div class="px-8 py-6 grid grid-cols-5 gap-6">

            <!-- LEFT COL – QR Preview (3/5) -->
            <div class="col-span-3">
                <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-8 flex flex-col items-center">

                    <!-- QR Code container -->
                    <div id="qr-frame" class="frame-rounded">
                        <div id="main-qr"
                             class="bg-white p-4 rounded-2xl shadow-inner border border-gray-50 inline-block">
                        </div>
                    </div>

                    <!-- Label -->
                    <h3 class="mt-5 text-sm font-bold text-gray-900">
                        <?= htmlspecialchars($restaurant['name'], ENT_QUOTES, 'UTF-8') ?>
                    </h3>
                    <p class="mt-0.5 text-xs text-gray-400">
                        <?= $menuUrl ?>
                    </p>
                </div>
            </div>

            <!-- RIGHT COL – Customize Panel (2/5) -->
            <div class="col-span-2 space-y-4">

                <!-- Customize card -->
                <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5">
                    <h3 class="text-sm font-bold text-gray-900 mb-4">Customize</h3>

                    <!-- Add restaurant logo -->
                    <div class="flex items-center justify-between py-3 border-b border-gray-50">
                        <span class="text-sm text-gray-700">Add restaurant logo</span>
                        <span class="inline-flex items-center gap-1 bg-gray-900 text-white text-[10px] font-bold
                                     px-2 py-0.5 rounded-full uppercase tracking-wider">
                            <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20">
                                <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/>
                            </svg>
                            Pro
                        </span>
                    </div>

                    <!-- Match menu color -->
                    <div class="flex items-center justify-between py-3 border-b border-gray-50">
                        <span class="text-sm text-gray-700">Match menu color</span>
                        <div class="flex items-center gap-2">
                            <span class="w-5 h-5 rounded-full border border-gray-200 shadow-inner"
                                  style="background-color:<?= $themeHex ?>"></span>
                            <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" stroke-width="2"
                                 viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                            </svg>
                        </div>
                    </div>

                    <!-- Frame style -->
                    <div class="flex items-center justify-between py-3">
                        <span class="text-sm text-gray-700">Frame style</span>
                        <div class="relative">
                            <select id="frame-style"
                                    class="appearance-none bg-gray-50 border border-gray-200 rounded-lg px-3 py-1.5
                                           text-sm text-gray-700 pr-8 focus:outline-none focus:ring-2
                                           focus:ring-gray-900 cursor-pointer">
                                <option value="rounded" selected>Rounded</option>
                                <option value="square">Square</option>
                                <option value="dot">Dot (Circle)</option>
                            </select>
                            <svg class="absolute right-2 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400 pointer-events-none"
                                 fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                            </svg>
                        </div>
                    </div>
                </div>

                <!-- Metrics cards -->
                <div class="grid grid-cols-2 gap-4">
                    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5 text-center">
                        <p class="text-2xl font-bold text-gray-900"><?= $totalItems ?></p>
                        <p class="text-xs text-gray-500 mt-1">menu items</p>
                    </div>
                    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-5 text-center">
                        <p class="text-2xl font-bold text-gray-900"><?= $langCount ?></p>
                        <p class="text-xs text-gray-500 mt-1">languages</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- ── Table QR Codes Section ──────────────── -->
        <div class="px-8 pb-10">
            <div class="bg-white rounded-2xl shadow-sm border border-gray-100 p-6">

                <!-- Section header -->
                <div class="mb-5">
                    <h2 class="text-base font-bold text-gray-900">Table QR codes</h2>
                    <p class="text-sm text-gray-500 mt-1 max-w-2xl leading-relaxed">
                        Each code opens the menu with the table number pre-filled, so orders arrive with the right table.
                    </p>
                </div>

                <!-- Table count control -->
                <div class="flex items-center gap-3 mb-6">
                    <button id="table-minus"
                            class="w-9 h-9 rounded-lg border border-gray-300 flex items-center justify-center
                                   text-gray-600 hover:bg-gray-50 transition text-lg font-medium">
                        &minus;
                    </button>
                    <span class="text-sm font-semibold text-gray-900 min-w-[5rem] text-center"
                          id="table-count-label">
                        <?= $tableCount ?> tables
                    </span>
                    <button id="table-plus"
                            class="w-9 h-9 rounded-lg border border-gray-300 flex items-center justify-center
                                   text-gray-600 hover:bg-gray-50 transition text-lg font-medium">
                        +
                    </button>
                </div>

                <!-- Table QR grid (scrollable horizontal) -->
                <div id="table-grid"
                     class="flex gap-4 overflow-x-auto pb-4"
                     style="scrollbar-width: thin;">
                    <!-- Populated by JS -->
                </div>
            </div>
        </div>

    </main>

    <!-- ── Toast ─────────────────────────────────────── -->
    <div id="toast"
         class="toast fixed bottom-6 left-1/2 -translate-x-1/2 z-50 bg-gray-900 text-white text-sm font-medium
                px-5 py-3 rounded-xl shadow-lg flex items-center gap-2 pointer-events-none">
        <svg class="w-4 h-4 text-green-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
        </svg>
        <span id="toast-msg">Link copied!</span>
    </div>

    <!-- ══════════════════════════════════════════════════ -->
    <!-- JAVASCRIPT                                        -->
    <!-- ══════════════════════════════════════════════════ -->
    <script>
    (() => {
        'use strict';

        // ── Config from PHP ───────────────────────────
        const SLUG      = <?= json_encode($restaurant['slug']) ?>;
        const NAME      = <?= json_encode($restaurant['name']) ?>;
        const THEME     = <?= json_encode($themeHex) ?>;
        const BASE_URL  = 'https://dearmenu.com/' + SLUG;
        const TOTAL     = <?= json_encode($tableCount) ?>;

        // ── State ─────────────────────────────────────
        let tableCount = TOTAL;

        // ── DOM refs ──────────────────────────────────
        const mainQrEl      = document.getElementById('main-qr');
        const frameStyle    = document.getElementById('frame-style');
        const qrFrame       = document.getElementById('qr-frame');
        const tableGrid     = document.getElementById('table-grid');
        const countLabel    = document.getElementById('table-count-label');
        const btnMinus      = document.getElementById('table-minus');
        const btnPlus       = document.getElementById('table-plus');
        const btnDownload   = document.getElementById('btn-download');
        const btnCopy       = document.getElementById('btn-copy');
        const toast         = document.getElementById('toast');
        const toastMsg      = document.getElementById('toast-msg');

        let mainQRInstance  = null;
        const tableQRMap    = {};   // { n: QRCode instance }

        // ── Generate main QR ──────────────────────────
        function renderMainQR() {
            mainQrEl.innerHTML = '';
            mainQRInstance = new QRCode(mainQrEl, {
                text:        BASE_URL,
                width:       220,
                height:      220,
                colorDark:   THEME,
                colorLight:  '#FFFFFF',
                correctLevel: QRCode.CorrectLevel.H,
            });
        }

        // ── Generate table QRs ────────────────────────
        function renderTableQRs() {
            tableGrid.innerHTML = '';

            for (let i = 1; i <= tableCount; i++) {
                // Card wrapper
                const card = document.createElement('div');
                card.className = 'flex-none w-40';

                // QR zone
                const qrWrap = document.createElement('div');
                qrWrap.className = 'table-qr bg-gray-50 rounded-xl p-3 flex items-center justify-center border border-gray-100';

                const qrInner = document.createElement('div');
                qrWrap.appendChild(qrInner);
                card.appendChild(qrWrap);

                // Label
                const label = document.createElement('p');
                label.className = 'text-xs font-semibold text-gray-900 mt-2 text-center';
                label.textContent = 'Table ' + i;
                card.appendChild(label);

                // Preview button
                const btn = document.createElement('button');
                btn.className = 'w-full text-xs py-1.5 border border-gray-200 rounded-lg hover:bg-gray-50 ' +
                                'text-gray-600 font-medium mt-2 transition';
                btn.textContent = 'Preview';
                btn.addEventListener('click', () => window.open(BASE_URL + '?table=' + i, '_blank'));
                card.appendChild(btn);

                tableGrid.appendChild(card);

                // Generate QR
                const qr = new QRCode(qrInner, {
                    text:        BASE_URL + '?table=' + i,
                    width:       120,
                    height:      120,
                    colorDark:   THEME,
                    colorLight:  '#FFFFFF',
                    correctLevel: QRCode.CorrectLevel.M,
                });
                tableQRMap[i] = qr;
            }
        }

        // ── Frame style toggle ────────────────────────
        frameStyle.addEventListener('change', () => {
            qrFrame.className = 'frame-' + frameStyle.value;
        });

        // ── Table count +/- ──────────────────────────
        btnMinus.addEventListener('click', () => {
            if (tableCount > 1) {
                tableCount--;
                countLabel.textContent = tableCount + ' tables';
                renderTableQRs();
            }
        });
        btnPlus.addEventListener('click', () => {
            if (tableCount < 50) {
                tableCount++;
                countLabel.textContent = tableCount + ' tables';
                renderTableQRs();
            }
        });

        // ── Download main QR as PNG ───────────────────
        btnDownload.addEventListener('click', () => {
            // Wait for QR render then grab the <canvas> or <img>
            setTimeout(() => {
                const canvas = mainQrEl.querySelector('canvas');
                const img    = mainQrEl.querySelector('img');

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

        // ── Copy link ─────────────────────────────────
        btnCopy.addEventListener('click', () => {
            navigator.clipboard.writeText(BASE_URL).then(() => {
                showToast('Link copied to clipboard!');
            }).catch(() => {
                // Fallback
                const tmp = document.createElement('textarea');
                tmp.value = BASE_URL;
                document.body.appendChild(tmp);
                tmp.select();
                document.execCommand('copy');
                document.body.removeChild(tmp);
                showToast('Link copied!');
            });
        });

        // ── Toast helper ──────────────────────────────
        let toastTimer;
        function showToast(msg) {
            clearTimeout(toastTimer);
            toastMsg.textContent = msg;
            toast.classList.add('show');
            toastTimer = setTimeout(() => toast.classList.remove('show'), 2500);
        }

        // ── Sidebar nav (client-side active) ──────────
        document.querySelectorAll('.nav-item').forEach(item => {
            item.addEventListener('click', e => {
                e.preventDefault();
                document.querySelectorAll('.nav-item').forEach(n => n.classList.remove('active'));
                item.classList.add('active');
            });
        });

        // ── Init ──────────────────────────────────────
        renderMainQR();
        renderTableQRs();

    })();
    </script>

</body>
</html>
