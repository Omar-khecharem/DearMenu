<?php declare(strict_types=1);
/**
 * POS Order Panel – included by pos.php (desktop + mobile drawer)
 */
?>
<div class="flex flex-col h-full">

    <!-- Header -->
    <div class="px-5 py-4 border-b border-gray-100 flex-shrink-0">
        <div class="flex items-center justify-between">
            <h2 class="text-base font-bold text-gray-900">Current Order</h2>
            <span class="pos-total-qty text-xs font-bold px-2.5 py-1 rounded-full bg-gray-100 text-gray-600">0</span>
        </div>
    </div>

    <!-- Order Lines -->
    <div class="flex-1 overflow-y-auto px-5 py-3 hide-scroll" style="min-height:0">
        <div class="pos-order-lines">
            <div class="text-center py-12 text-gray-300">
                <svg class="w-12 h-12 mx-auto mb-2" fill="none" stroke="currentColor" stroke-width="1" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 1 0 0 4 2 2 0 0 0 0-4zm-8 2a2 2 0 1 0 0 4 2 2 0 0 0 0-4z"/>
                </svg>
                <p class="text-sm font-medium">No items yet</p>
                <p class="text-xs mt-1">Tap a menu item to add</p>
            </div>
        </div>
    </div>

    <!-- Total + Actions (always visible at bottom) -->
    <div class="border-t border-gray-100 px-5 py-4 flex-shrink-0 bg-white">
        <div class="flex items-center justify-between mb-3">
            <span class="text-sm font-medium text-gray-500">Total</span>
            <span class="pos-total-price text-lg font-extrabold text-gray-900">₹0</span>
        </div>
        <div class="flex gap-3">
            <button type="button" class="pos-send-btn flex-1 py-3 rounded-xl text-white text-sm font-bold transition active:scale-95 flex items-center justify-center gap-2" style="background:<?= $themeHex ?? '#722F37' ?>; opacity:0.5; pointer-events:none;">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
                Send Order
            </button>
            <button type="button" class="pos-clear-btn px-4 py-3 rounded-xl border border-gray-200 text-gray-500 text-sm font-medium hover:bg-gray-50 transition">
                Clear
            </button>
        </div>
    </div>
</div>
