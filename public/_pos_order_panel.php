<?php declare(strict_types=1);
/**
 * POS Order Panel – included by pos.php (desktop + mobile drawer)
 */
$panelTables = $tableNumbers ?? range(1, 10);
?>
<div class="flex flex-col h-full">

    <!-- Header -->
    <div class="px-5 py-4 border-b border-gray-100 flex-shrink-0">
        <div class="flex items-center justify-between">
            <div>
                <h2 class="text-base font-bold text-gray-900">New ticket</h2>
                <p class="pos-ticket-context text-[11px] text-gray-400 mt-0.5">Table 1 · POS order</p>
            </div>
            <span class="pos-total-qty text-xs font-bold px-2.5 py-1 rounded-full bg-gray-100 text-gray-600">0</span>
        </div>

        <!-- Order type -->
        <div class="mt-3 grid grid-cols-3 gap-1 rounded-xl bg-gray-100 p-1" role="group" aria-label="Order type">
            <button type="button" class="pos-order-type rounded-lg px-2 py-1.5 text-[11px] font-bold transition bg-white text-gray-900 shadow-sm" data-order-type="dine_in" aria-pressed="true">Dine-in</button>
            <button type="button" class="pos-order-type rounded-lg px-2 py-1.5 text-[11px] font-bold transition text-gray-500 hover:text-gray-700" data-order-type="takeaway" aria-pressed="false">Takeaway</button>
            <button type="button" class="pos-order-type rounded-lg px-2 py-1.5 text-[11px] font-bold transition text-gray-500 hover:text-gray-700" data-order-type="delivery" aria-pressed="false">Delivery</button>
        </div>

        <!-- Table selector -->
        <div class="pos-table-wrap mt-3">
            <label class="block text-[10px] font-bold uppercase tracking-wide text-gray-400 mb-1">Table</label>
            <select class="pos-table-select w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs font-semibold text-gray-700 focus:outline-none focus:ring-2 focus:ring-gray-900 focus:border-transparent" aria-label="Table">
                <?php foreach ($panelTables as $tableNo): ?>
                    <option value="<?= (int)$tableNo ?>">Table <?= (int)$tableNo ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <!-- Order Lines -->
    <div class="flex-1 overflow-y-auto px-5 py-3 hide-scroll" style="min-height:0">
        <div class="pos-order-lines">
            <div class="text-center py-10 text-gray-300">
                <svg class="w-12 h-12 mx-auto mb-2" fill="none" stroke="currentColor" stroke-width="1" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                </svg>
                <p class="text-sm font-semibold text-gray-400">Ticket is empty</p>
                <p class="text-xs mt-1">Tap a menu item to add</p>
            </div>
        </div>
    </div>

    <!-- Payment + Total + Actions (always visible at bottom) -->
    <div class="border-t border-gray-100 px-5 py-4 flex-shrink-0 bg-white">
        <div class="mb-3">
            <p class="text-xs font-bold text-gray-700 mb-1.5">Payment</p>
            <div class="grid grid-cols-3 gap-1.5" role="group" aria-label="Payment method">
                <button type="button" class="pos-payment-btn rounded-xl border px-2 py-2 text-[11px] font-bold transition border-gray-900 bg-gray-900 text-white" data-payment="cash" aria-pressed="true">Cash</button>
                <button type="button" class="pos-payment-btn rounded-xl border px-2 py-2 text-[11px] font-bold transition border-gray-200 bg-white text-gray-600 hover:bg-gray-50" data-payment="card" aria-pressed="false">Card</button>
                <button type="button" class="pos-payment-btn rounded-xl border px-2 py-2 text-[11px] font-bold transition border-gray-200 bg-white text-gray-600 hover:bg-gray-50" data-payment="upi" aria-pressed="false">UPI</button>
            </div>
        </div>
        <div class="flex items-center justify-between mb-3">
            <span class="text-sm font-medium text-gray-500">Total</span>
            <span class="pos-total-price text-lg font-extrabold text-gray-900"><?= htmlspecialchars(dm_money(0, $restaurant ?? []), ENT_QUOTES, 'UTF-8') ?></span>
        </div>
        <div class="flex gap-2.5">
            <button type="button" class="pos-clear-btn px-4 py-3 rounded-xl border border-gray-200 text-gray-500 text-sm font-medium hover:bg-gray-50 transition">
                Clear
            </button>
            <button type="button" class="pos-send-btn flex-1 py-3 rounded-xl text-white text-sm font-bold transition active:scale-95 flex items-center justify-center gap-2" style="background:<?= $themeHex ?? '#722F37' ?>; opacity:0.5; pointer-events:none;">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                Place order
            </button>
        </div>
    </div>
</div>
