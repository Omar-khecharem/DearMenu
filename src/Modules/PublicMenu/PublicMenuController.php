<?php

declare(strict_types=1);

namespace DearMenu\Modules\PublicMenu;

use DearMenu\Core\Controller;
use DearMenu\Core\Database;
use DearMenu\Shared\Exceptions\NotFoundException;

/**
 * PublicMenu Controller – Customer-facing mobile menu.
 *
 * Ultra-fast: no session, minimal queries, direct render.
 * Reads {slug} and optional ?table={N} from the URL.
 */
final class PublicMenuController extends Controller
{
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Render the public menu for a restaurant.
     *
     * Route: GET /{slug}
     * Route: GET /{slug}?table={N}
     */
    public function render(): void
    {
        $slug  = trim($_GET['slug'] ?? '', '/');
        $table = isset($_GET['table']) ? (int)$_GET['table'] : null;

        if ($slug === '') {
            $this->notFound('Menu not found.');
        }

        // ── Fetch restaurant (minimal columns) ───────
        $restaurant = $this->db->fetchOne(
            'SELECT id, name, slug, address, phone_number, order_channel,
                    currency_symbol, theme_color, promo_active, promo_text, place_type
             FROM restaurants WHERE slug = :slug LIMIT 1',
            ['slug' => $slug]
        );

        if (!$restaurant) {
            $this->notFound('Restaurant not found.');
        }

        $rid = (int)$restaurant['id'];

        // ── Fetch categories ─────────────────────────
        $categories = $this->db->fetchAll(
            'SELECT id, name FROM categories WHERE restaurant_id = :rid ORDER BY sort_order ASC',
            ['rid' => $rid]
        );

        // ── Fetch menu items (single query) ──────────
        $items = $this->db->fetchAll(
            'SELECT id, category_id, name, portion_info, price, is_veg
             FROM menu_items
             WHERE restaurant_id = :rid AND is_available = 1
             ORDER BY category_id ASC, id ASC',
            ['rid' => $rid]
        );

        // Group items by category_id
        $grouped = [];
        foreach ($items as $item) {
            $grouped[$item['category_id']][] = $item;
        }

        // ── Compute theme and labels ─────────────────
        $themeMap = [
            'forest'     => '#046A38',
            'terracotta' => '#C85A32',
            'charcoal'   => '#2B2B2B',
            'wine'       => '#722F37',
            'ocean'      => '#1D5D9B',
            'amber'      => '#C68B59',
        ];
        $themeHex = $themeMap[$restaurant['theme_color']] ?? '#722F37';
        $sym = $restaurant['currency_symbol'] ?? '₹';

        $placeLabels = [
            'cafe'         => 'CAFE',
            'restaurant'   => 'RESTAURANT',
            'hotel'        => 'HOTEL',
            'bar'          => 'BAR',
            'ice_cream'    => 'ICE CREAM',
            'juice_corner' => 'JUICE CORNER',
        ];
        $placeLabel = $placeLabels[$restaurant['place_type']] ?? 'RESTAURANT';

        $phoneClean = preg_replace('/[^\d]/', '', $restaurant['phone_number']);
        $channel    = $restaurant['order_channel'];
        $whatsappLink = $channel === 'telegram'
            ? 'https://t.me/' . ltrim($phoneClean, '0')
            : 'https://wa.me/' . $phoneClean;

        // ── Render template ──────────────────────────
        $this->render('public/menu', [
            'restaurant'    => $restaurant,
            'categories'    => $categories,
            'grouped'       => $grouped,
            'theme'         => $themeHex,
            'sym'           => $sym,
            'placeLabel'    => $placeLabel,
            'table'         => $table,
            'phoneClean'    => $phoneClean,
            'channel'       => $channel,
            'whatsappLink'  => $whatsappLink,
        ]);
    }
}
