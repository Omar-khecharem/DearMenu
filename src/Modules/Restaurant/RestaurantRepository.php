<?php

declare(strict_types=1);

namespace DearMenu\Modules\Restaurant;

use DearMenu\Core\Database;
use DearMenu\Shared\Exceptions\NotFoundException;

/**
 * Restaurant Repository – Data access layer.
 *
 * All SQL queries live here. Controllers and Services never touch SQL directly.
 */
final class RestaurantRepository
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Find a restaurant by its SEO slug.
     * Returns the raw array (or null).
     * @return array<string, mixed>|null
     */
    public function findBySlug(string $slug): ?array
    {
        return $this->db->fetchOne(
            'SELECT * FROM restaurants WHERE slug = :slug LIMIT 1',
            ['slug' => $slug]
        );
    }

    /**
     * Find a restaurant by its ID.
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        return $this->db->fetchOne(
            'SELECT * FROM restaurants WHERE id = :id LIMIT 1',
            ['id' => $id]
        );
    }

    /**
     * Find the restaurant owned by a user.
     * @return array<string, mixed>|null
     */
    public function findByUserId(int $userId): ?array
    {
        return $this->db->fetchOne(
            'SELECT * FROM restaurants WHERE user_id = :uid LIMIT 1',
            ['uid' => $userId]
        );
    }

    /**
     * Update general profile settings.
     */
    public function updateSettings(int $id, array $data): bool
    {
        $fields = [];
        $params = ['id' => $id];

        $allowed = ['name', 'address', 'phone_number', 'order_channel', 'country',
                     'currency_code', 'currency_symbol', 'language', 'place_type',
                     'menu_preference'];

        foreach ($allowed as $field) {
            if (array_key_exists($field, $data)) {
                $fields[] = "{$field} = :{$field}";
                $params[$field] = $data[$field];
            }
        }

        if (empty($fields)) return false;

        $sql = 'UPDATE restaurants SET ' . implode(', ', $fields) . ' WHERE id = :id';
        return $this->db->execute($sql, $params) > 0;
    }

    /**
     * Update the theme color (called via AJAX from settings page).
     */
    public function updateThemeColor(int $id, string $themeColor): bool
    {
        $allowed = ['forest','terracotta','charcoal','wine','ocean','amber'];
        if (!in_array($themeColor, $allowed, true)) {
            return false;
        }

        return $this->db->execute(
            'UPDATE restaurants SET theme_color = :tc WHERE id = :id',
            ['tc' => $themeColor, 'id' => $id]
        ) > 0;
    }

    /**
     * Update promo settings.
     */
    public function updatePromo(int $id, bool $active, string $text): bool
    {
        return $this->db->execute(
            'UPDATE restaurants SET promo_active = :pa, promo_text = :pt WHERE id = :id',
            ['pa' => $active ? 1 : 0, 'pt' => $text, 'id' => $id]
        ) > 0;
    }

    /**
     * Update currency.
     */
    public function updateCurrency(int $id, string $code, string $symbol): bool
    {
        return $this->db->execute(
            'UPDATE restaurants SET currency_code = :cc, currency_symbol = :cs WHERE id = :id',
            ['cc' => $code, 'cs' => $symbol, 'id' => $id]
        ) > 0;
    }

    /**
     * Count menu items for a restaurant.
     */
    public function countItems(int $restaurantId): int
    {
        $row = $this->db->fetchOne(
            'SELECT COUNT(*) AS cnt FROM menu_items WHERE restaurant_id = :rid',
            ['rid' => $restaurantId]
        );
        return (int)($row['cnt'] ?? 0);
    }

    /**
     * Count categories for a restaurant.
     */
    public function countCategories(int $restaurantId): int
    {
        $row = $this->db->fetchOne(
            'SELECT COUNT(*) AS cnt FROM categories WHERE restaurant_id = :rid',
            ['rid' => $restaurantId]
        );
        return (int)($row['cnt'] ?? 0);
    }
}
