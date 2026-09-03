<?php

declare(strict_types=1);

namespace DearMenu\Modules\Menu;

use DearMenu\Core\Controller;
use DearMenu\Shared\Middleware\AuthMiddleware;
use DearMenu\Shared\Middleware\CSRFMiddleware;
use DearMenu\Shared\Helpers\Security as Sec;

/**
 * Menu Controller – Menu Builder & Categories.
 */
final class MenuController extends Controller
{
    private MenuRepository $repo;

    public function __construct()
    {
        parent::__construct();
        $this->repo = new MenuRepository();
    }

    /**
     * Display the menu builder.
     */
    public function index(): void
    {
        $userId = AuthMiddleware::handle();
        $restaurant = $this->repo->findRestaurantByUserId($userId);

        if (!$restaurant) {
            $this->redirect('/register');
        }

        $rid = (int)$restaurant['id'];

        $categories = $this->repo->getCategories($rid);
        $items      = $this->repo->getItems($rid);
        $grouped    = $this->repo->getItemsGroupedByCategory($rid);

        // Handle POST actions
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            CSRFMiddleware::verify();
            $action = $_POST['action'] ?? '';

            match ($action) {
                'add_category'    => $this->addCategory($rid),
                'add_item'        => $this->addItem($rid),
                'update_item'     => $this->updateItem($rid),
                'delete_item'     => $this->deleteItem($rid),
                'reorder'         => $this->reorder($rid),
                default           => null,
            };
        }

        $this->render('dashboard/menu-builder', [
            'restaurant' => $restaurant,
            'categories' => $categories,
            'items'      => $items,
            'grouped'    => $grouped,
            'activeNav'  => 'Menu Builder',
        ]);
    }

    private function addCategory(int $rid): void
    {
        $name = Sec::e($_POST['name'] ?? '');
        if ($name !== '') {
            $maxSort = $this->repo->maxSortOrder($rid);
            $this->repo->createCategory($rid, $name, $maxSort + 1);
        }
        $this->redirect('/menu-builder');
    }

    private function addItem(int $rid): void
    {
        $categoryId = (int)($_POST['category_id'] ?? 0);
        $name       = Sec::e($_POST['name'] ?? '');
        $portion    = Sec::e($_POST['portion_info'] ?? '');
        $price      = (float)($_POST['price'] ?? 0);
        $isVeg      = isset($_POST['is_veg']);

        if ($name !== '' && $categoryId > 0 && $price > 0) {
            $this->repo->createItem($rid, $categoryId, $name, $portion, $price, $isVeg);
        }
        $this->redirect('/menu-builder');
    }

    private function updateItem(int $rid): void
    {
        $itemId = (int)($_POST['item_id'] ?? 0);
        $this->repo->updateItem($itemId, $rid, [
            'name'         => Sec::e($_POST['name'] ?? ''),
            'portion_info' => Sec::e($_POST['portion_info'] ?? ''),
            'price'        => (float)($_POST['price'] ?? 0),
            'is_veg'       => isset($_POST['is_veg']) ? 1 : 0,
            'is_available' => isset($_POST['is_available']) ? 1 : 0,
        ]);
        $this->redirect('/menu-builder');
    }

    private function deleteItem(int $rid): void
    {
        $itemId = (int)($_POST['item_id'] ?? 0);
        $this->repo->deleteItem($itemId, $rid);
        $this->redirect('/menu-builder');
    }

    private function reorder(int $rid): void
    {
        $order = $_POST['order'] ?? [];
        if (is_array($order)) {
            $this->repo->reorderCategories($rid, $order);
        }
        $this->json(['ok' => true]);
    }
}
