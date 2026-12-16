<?php declare(strict_types=1);

function dm_default_menu_categories(): array
{
    return [
        [
            'name' => 'Coffee',
            'items' => [
                ['name' => 'Solo Espresso', 'price' => 152, 'is_veg' => 1, 'image' => '/uploads/default-menu/solo-espresso.jpg'],
                ['name' => 'Doppio Espresso', 'price' => 167, 'is_veg' => 1, 'image' => '/uploads/default-menu/doppio-espresso.jpg'],
                ['name' => 'Cappuccino', 'price' => 226, 'is_veg' => 1, 'image' => '/uploads/default-menu/cappuccino.jpg'],
                ['name' => 'Latte', 'price' => 226, 'is_veg' => 1, 'image' => '/uploads/default-menu/latte.jpg'],
                ['name' => 'Caffe Americano', 'price' => 247, 'is_veg' => 1, 'image' => '/uploads/default-menu/caffe-americano.jpg'],
                ['name' => 'Caffe Latte', 'price' => 289, 'is_veg' => 1, 'image' => '/uploads/default-menu/caffe-latte.jpg'],
                ['name' => 'Caffe Mocha', 'price' => 337, 'is_veg' => 1, 'image' => '/uploads/default-menu/caffe-mocha.jpg'],
                ['name' => 'Flat White', 'price' => 289, 'is_veg' => 1, 'image' => '/uploads/default-menu/flat-white.jpg'],
                ['name' => 'Cortado', 'price' => 207, 'is_veg' => 1, 'image' => '/uploads/default-menu/cortado.jpg'],
                ['name' => 'Caramel Macchiato', 'price' => 362, 'is_veg' => 1, 'image' => '/uploads/default-menu/caramel-macchiato.jpg'],
                ['name' => 'White Chocolate Mocha', 'price' => 337, 'is_veg' => 1, 'image' => '/uploads/default-menu/white-chocolate-mocha.jpg'],
                ['name' => 'Chocolate Cappuccino', 'price' => 336, 'is_veg' => 1, 'image' => '/uploads/default-menu/chocolate-cappuccino.jpg'],
                ['name' => 'Vanilla Latte', 'price' => 320, 'is_veg' => 1, 'image' => '/uploads/default-menu/vanilla-latte.jpg'],
                ['name' => 'Velvet Vanilla Latte', 'price' => 157, 'is_veg' => 1, 'image' => '/uploads/default-menu/velvet-vanilla-latte.jpg'],
                ['name' => 'Hazelnut Caffe Latte', 'price' => 320, 'is_veg' => 1, 'image' => '/uploads/default-menu/hazelnut-caffe-latte.jpg'],
                ['name' => 'Blonde Almond Latte', 'price' => 347, 'is_veg' => 1, 'image' => '/uploads/default-menu/blonde-almond-latte.jpg'],
                ['name' => 'Honey Almond Flat White', 'price' => 409, 'is_veg' => 1, 'image' => '/uploads/default-menu/honey-almond-flat-white.jpg'],
                ['name' => 'Chocolate Cortado', 'price' => 310, 'is_veg' => 1, 'image' => '/uploads/default-menu/chocolate-cortado.jpg'],
                ['name' => 'Hazelnut Cortado', 'price' => 310, 'is_veg' => 1, 'image' => '/uploads/default-menu/hazelnut-cortado.jpg'],
                ['name' => 'Vanilla Cortado', 'price' => 310, 'is_veg' => 1, 'image' => '/uploads/default-menu/vanilla-cortado.jpg'],
                ['name' => 'Black Palm Jaggery Latte', 'price' => 357, 'is_veg' => 1, 'image' => '/uploads/default-menu/black-palm-jaggery-latte.jpg'],
                ['name' => 'Malabar Caramel Flat White', 'price' => 415, 'is_veg' => 1, 'image' => '/uploads/default-menu/malabar-caramel-flat-white.jpg'],
                ['name' => 'Short Hazelnut Flat White (Unsweetened)', 'price' => 352, 'is_veg' => 1, 'image' => '/uploads/default-menu/short-hazelnut-flat-white.jpg'],
                ['name' => 'Short Double Blonde Vanilla Cortado', 'price' => 389, 'is_veg' => 1, 'image' => '/uploads/default-menu/short-double-blonde-vanilla-cortado.jpg'],
                ['name' => 'Apricot Iced Shaken Espresso', 'price' => 415, 'is_veg' => 1, 'image' => '/uploads/default-menu/apricot-iced-shaken-espresso.jpg'],
                ['name' => 'Iced Caffe Americano', 'price' => 283, 'is_veg' => 1, 'image' => '/uploads/default-menu/iced-caffe-americano.jpg'],
                ['name' => 'Iced Caffe Latte', 'price' => 204, 'is_veg' => 1, 'image' => '/uploads/default-menu/iced-caffe-latte.jpg'],
                ['name' => 'Iced Caffe Mocha', 'price' => 273, 'is_veg' => 1, 'image' => '/uploads/default-menu/iced-caffe-mocha.jpg'],
                ['name' => 'Iced Cappuccino', 'price' => 204, 'is_veg' => 1, 'image' => '/uploads/default-menu/iced-cappuccino.jpg'],
                ['name' => 'Iced Chocolate Cappuccino', 'price' => 273, 'is_veg' => 1, 'image' => '/uploads/default-menu/iced-chocolate-cappuccino.jpg'],
                ['name' => 'Iced Caramel Macchiato', 'price' => 399, 'is_veg' => 1, 'image' => '/uploads/default-menu/iced-caramel-macchiato.jpg'],
                ['name' => 'Iced Velvet Vanilla Latte', 'price' => 393, 'is_veg' => 1, 'image' => '/uploads/default-menu/iced-velvet-vanilla-latte.jpg'],
                ['name' => 'Iced White Mocha', 'price' => 273, 'is_veg' => 1, 'image' => '/uploads/default-menu/iced-white-mocha.jpg'],
                ['name' => 'Iced Vanilla Latte', 'price' => 357, 'is_veg' => 1, 'image' => '/uploads/default-menu/iced-vanilla-latte.jpg'],
                ['name' => 'Tall Iced Caramel Latte (Unsweetened)', 'price' => 357, 'is_veg' => 1, 'image' => '/uploads/default-menu/tall-iced-caramel-latte.jpg'],
                ['name' => 'Tall Iced Vanilla Latte', 'price' => 157, 'is_veg' => 1, 'image' => '/uploads/default-menu/tall-iced-vanilla-latte.jpg'],
            ],
        ],
        [
            'name' => 'Pastries',
            'items' => [
                ['name' => 'Butter Croissant', 'price' => 160, 'is_veg' => 1, 'image' => '/uploads/default-menu/butter-croissant.jpg'],
                ['name' => 'Pain au Chocolat', 'price' => 190, 'is_veg' => 1, 'image' => '/uploads/default-menu/pain-au-chocolat.jpg'],
                ['name' => 'Blueberry Muffin', 'price' => 170, 'is_veg' => 1, 'image' => '/uploads/default-menu/blueberry-muffin.jpg'],
            ],
        ],
        [
            'name' => 'Light Bites',
            'items' => [
                ['name' => 'Avocado Toast', 'price' => 320, 'is_veg' => 1, 'image' => '/uploads/default-menu/avocado-toast.jpg'],
                ['name' => 'Chicken Panini', 'price' => 360, 'is_veg' => 0, 'image' => '/uploads/default-menu/chicken-panini.jpg'],
                ['name' => 'Veggie Wrap', 'price' => 280, 'is_veg' => 1, 'image' => '/uploads/default-menu/veggie-wrap.jpg'],
            ],
        ],
    ];
}

function dm_backfill_default_menu_images(Database $db, int $restaurantId): int
{
    if ($restaurantId <= 0) {
        return 0;
    }

    $images = [];
    foreach (dm_default_menu_categories() as $category) {
        foreach ($category['items'] as $item) {
            if (!empty($item['image'])) {
                $images[$item['name']] = $item['image'];
            }
        }
    }
    if (empty($images)) {
        return 0;
    }

    $placeholders = [];
    $params = ['rid' => $restaurantId];
    $i = 0;
    foreach (array_keys($images) as $name) {
        $ph = ':n' . $i++;
        $placeholders[] = $ph;
        $params[$ph] = $name;
    }

    $missing = $db->fetchAll(
        'SELECT id, name FROM menu_items
         WHERE restaurant_id = :rid
           AND (image_url IS NULL OR image_url = \'\')
           AND name IN (' . implode(',', $placeholders) . ')',
        $params
    );

    $updated = 0;
    foreach ($missing as $row) {
        $name = (string)$row['name'];
        if (!isset($images[$name])) {
            continue;
        }
        $updated += $db->execute(
            'UPDATE menu_items SET image_url = :img
             WHERE id = :id AND restaurant_id = :rid AND (image_url IS NULL OR image_url = \'\')',
            ['img' => $images[$name], 'id' => (int)$row['id'], 'rid' => $restaurantId]
        );
    }
    return $updated;
}

function dm_seed_default_menu_if_empty(Database $db, int $restaurantId): bool
{
    if ($restaurantId <= 0) {
        return false;
    }

    $pdo = $db->getPdo();
    $ownTransaction = !$pdo->inTransaction();
    if ($ownTransaction) {
        $db->beginTransaction();
    }

    try {
        $driver = (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $lockSql = $driver === 'sqlite'
            ? 'SELECT id FROM restaurants WHERE id = :rid LIMIT 1'
            : 'SELECT id FROM restaurants WHERE id = :rid LIMIT 1 FOR UPDATE';
        $restaurant = $db->fetchOne($lockSql, ['rid' => $restaurantId]);
        if (!$restaurant) {
            if ($ownTransaction) { $db->commit(); }
            return false;
        }

        $categoryCount = (int)($db->fetchOne(
            'SELECT COUNT(*) AS cnt FROM categories WHERE restaurant_id = :rid',
            ['rid' => $restaurantId]
        )['cnt'] ?? 0);
        $itemCount = (int)($db->fetchOne(
            'SELECT COUNT(*) AS cnt FROM menu_items WHERE restaurant_id = :rid',
            ['rid' => $restaurantId]
        )['cnt'] ?? 0);

        if ($categoryCount > 0 || $itemCount > 0) {
            dm_backfill_default_menu_images($db, $restaurantId);
            if ($ownTransaction) { $db->commit(); }
            return false;
        }

        $categorySort = 0;
        foreach (dm_default_menu_categories() as $category) {
            $categorySort++;
            $categoryId = (int)$db->insert(
                'INSERT INTO categories (restaurant_id, name, sort_order) VALUES (:rid, :name, :sort)',
                ['rid' => $restaurantId, 'name' => $category['name'], 'sort' => $categorySort]
            );

            $itemSort = 0;
            foreach ($category['items'] as $item) {
                $itemSort++;
                $db->insert(
                    'INSERT INTO menu_items
                     (category_id, restaurant_id, name, portion_info, price, is_veg, is_available, image_url, sort_order)
                     VALUES (:cid, :rid, :name, :portion, :price, :veg, 1, :image, :sort)',
                    [
                        'cid'     => $categoryId,
                        'rid'     => $restaurantId,
                        'name'    => $item['name'],
                        'portion' => '',
                        'price'   => number_format((float)$item['price'], 2, '.', ''),
                        'veg'     => (int)$item['is_veg'],
                        'image'   => (string)($item['image'] ?? ''),
                        'sort'    => $itemSort,
                    ]
                );
            }
        }

        dm_backfill_default_menu_images($db, $restaurantId);

        if ($ownTransaction) { $db->commit(); }
        return true;
    } catch (\Throwable $e) {
        if ($ownTransaction && $pdo->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}
