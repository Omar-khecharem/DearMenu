<?php

declare(strict_types=1);

namespace DearMenu\Modules\Restaurant;

/**
 * Restaurant Entity (Model).
 *
 * Typed PHP 8.2 properties representing the `restaurants` table row.
 * Immutable DTO – created from DB row, not mutated directly.
 */
final class RestaurantModel
{
    public function __construct(
        public readonly int      $id,
        public readonly int      $userId,
        public readonly string   $name,
        public readonly string   $slug,
        public readonly string   $address,
        public readonly string   $country,
        public readonly string   $currencyCode,
        public readonly string   $currencySymbol,
        public readonly string   $language,
        public readonly string   $orderChannel,
        public readonly string   $phoneNumber,
        public readonly string   $placeType,
        public readonly string   $menuPreference,
        public readonly string   $themeColor,
        public readonly bool     $promoActive,
        public readonly ?string  $promoText,
        public readonly string   $createdAt,
    ) {}

    /**
     * Hydrate from a database row.
     * @param array<string, mixed> $row
     */
    public static function fromArray(array $row): self
    {
        return new self(
            id:             (int)$row['id'],
            userId:         (int)$row['user_id'],
            name:           (string)$row['name'],
            slug:           (string)$row['slug'],
            address:        (string)$row['address'],
            country:        (string)($row['country'] ?? 'India'),
            currencyCode:   (string)($row['currency_code'] ?? 'INR'),
            currencySymbol: (string)($row['currency_symbol'] ?? '₹'),
            language:       (string)($row['language'] ?? 'en'),
            orderChannel:   (string)($row['order_channel'] ?? 'whatsapp'),
            phoneNumber:    (string)$row['phone_number'],
            placeType:      (string)$row['place_type'],
            menuPreference: (string)($row['menu_preference'] ?? 'both'),
            themeColor:     (string)($row['theme_color'] ?? 'wine'),
            promoActive:    (bool)$row['promo_active'],
            promoText:      $row['promo_text'] ?? null,
            createdAt:      (string)$row['created_at'],
        );
    }

    // ── Computed helpers ─────────────────────────────

    public function themeHex(): string
    {
        return match ($this->themeColor) {
            'forest'     => '#046A38',
            'terracotta' => '#C85A32',
            'charcoal'   => '#2B2B2B',
            'wine'       => '#722F37',
            'ocean'      => '#1D5D9B',
            'amber'      => '#C68B59',
            default      => '#722F37',
        };
    }

    public function placeLabel(): string
    {
        return match ($this->placeType) {
            'cafe'         => 'CAFE',
            'restaurant'   => 'RESTAURANT',
            'hotel'        => 'HOTEL',
            'bar'          => 'BAR',
            'ice_cream'    => 'ICE CREAM',
            'juice_corner' => 'JUICE CORNER',
            default        => 'RESTAURANT',
        };
    }

    public function publicUrl(): string
    {
        $cfg = require dirname(__DIR__, 3) . '/config/app.php';
        return $cfg['base_url'] . '/' . $this->slug;
    }

    public function mapsUrl(): string
    {
        return 'https://maps.google.com/?q=' . urlencode($this->address);
    }
}
