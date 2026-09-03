<?php

declare(strict_types=1);

namespace DearMenu\Modules\Menu;

use DearMenu\Core\Database;

/**
 * Menu Repository – Data access for menu items and categories.
 */
final class MenuRepository
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Find restaurant by user ID.
     */
    public function findRestaurantByUserId(int $userId): ?array
    {
        return $this->db->fetchOne(
            'SELECT * FROM restaurants WHERE user_id = :uid LIMIT 1',
            ['uid' => $userId]
        );
    }

    /**
     * Get categories for a restaurant.
     */
    public function getCategories(int $restaurantId): array
    {
        return $this->db->fetchAll(
            'SELECT * FROM categories WHERE restaurant_id = :rid ORDER BY sort_order ASC',
            ['rid' => $restaurantId]
        );
    }

    /**
     * Get all items for a restaurant.
     */
    public function getItems(int $restaurantId): array
    {
        return $this->db->fetchAll(
            'SELECT mi.*, c.name AS category_name
             FROM menu_items mi
             JOIN categories c ON c.id = mi.category_id
             WHERE mi.restaurant_id = :rid
             ORDER BY c.sort_order ASC, mi.id ASC',
            ['rid' => $restaurantId]
        );
    }

    /**
     * Get items grouped by category_id.
     * @return array<int, list<array<string, mixed>>>
     */
    public function getItemsGroupedByCategory(int $restaurantId): array
    {
        $items = $this->db->fetchAll(
            'SELECT * FROM menu_items WHERE restaurant_id = :rid ORDER BY category_id ASC, id ASC',
            ['rid' => $restaurantId]
        );

        $grouped = [];
        foreach ($items as $item) {
            $grouped[(int)$item['category_id']][] = $item;
        }
        return $grouped;
    }

    /**
     * Get maximum sort_order for categories.
     */
    public function maxSortOrder(int $restaurantId): int
    {
        $row = $this->db->fetchOne(
            'SELECT COALESCE(MAX(sort_order), 0) AS max_sort FROM categories WHERE restaurant_id = :rid',
            ['rid' => $restaurantId]
        );
        return (int)($row['max_sort'] ?? 0);
    }

    /**
     * Create a new category.
     */
    public function createCategory(int $restaurantId, string $name, int $sortOrder): int
    {
        return (int)$this->db->insert(
            'INSERT INTO categories (restaurant_id, name, sort_order) VALUES (:rid, :name, :sort)',
            ['rid' => $restaurantId, 'name' => $name, 'sort' => $sortOrder]
        );
    }

    /**
     * Create a new menu item.
     */
    public function createItem(
        int $restaurantId,
        int $categoryId,
        string $name,
        string $portionInfo,
        float $price,
        bool $isVeg
    ): int {
        return (int)$this->db->insert(
            'INSERT INTO menu_items
             (category_id, restaurant_id, name, portion_info, price, is_veg, is_available)
             VALUES (:cid, :rid, :name, :portion, :price, :veg, 1)',
            [
                'cid'     => $categoryId,
                'rid'     => $restaurantId,
                'name'    => $name,
                'portion' => $portionInfo,
                'price'   => $price,
                'veg'     => $isVeg ? 1 : 0,
            ]
        );
    }

    /**
     * Update an existing menu item.
     */
    public function updateItem(int $itemId, int $restaurantId, array $data): bool
    {
        return $this->db->execute(
            'UPDATE menu_items
             SET name = :name, portion_info = :portion, price = :price,
                 is_veg = :veg, is_available = :avail
             WHERE id = :id AND restaurant_id = :rid',
            [
                'id'     => $itemId,
                'rid'    => $restaurantId,
                'name'   => $data['name'],
                'portion'=> $data['portion_info'],
                'price'  => $data['price'],
                'veg'    => $data['is_veg'],
                'avail'  => $data['is_available'],
            ]
        ) > 0;
    }

    /**
     * Delete a menu item (only if it belongs to the restaurant).
     */
    public function deleteItem(int $itemId, int $restaurantId): bool
    {
        return $this->db->execute(
            'DELETE FROM menu_items WHERE id = :id AND restaurant_id = :rid',
            ['id' => $itemId, 'rid' => $restaurantId]
        ) > 0;
    }

    /**
     * Reorder categories.
     * @param array<int, int> $order  [categoryId => sortOrder]
     */
    public function reorderCategories(int $restaurantId, array $order): void
    {
        foreach ($order as $categoryId => $sortOrder) {
            $this->db->execute(
                'UPDATE categories SET sort_order = :sort WHERE id = :id AND restaurant_id = :rid',
                ['sort' => (int)$sortOrder, 'id' => (int)$categoryId, 'rid' => $restaurantId]
            );
        }
    }
}
