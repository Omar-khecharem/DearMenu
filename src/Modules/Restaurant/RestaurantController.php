<?php

declare(strict_types=1);

namespace DearMenu\Modules\Restaurant;

use DearMenu\Core\Controller;
use DearMenu\Shared\Helpers\Security as Sec;
use DearMenu\Shared\Middleware\AuthMiddleware;
use DearMenu\Shared\Middleware\CSRFMiddleware;

/**
 * Restaurant Controller – Dashboard, Settings.
 *
 * Handles HTTP request → service/repository → response.
 * No business logic here – only orchestration.
 */
final class RestaurantController extends Controller
{
    private RestaurantRepository $repo;

    public function __construct()
    {
        parent::__construct();
        $this->repo = new RestaurantRepository();
    }

    // ── Dashboard ────────────────────────────────────

    public function dashboard(): void
    {
        $userId = AuthMiddleware::handle();
        $restaurant = $this->repo->findByUserId($userId);

        if (!$restaurant) {
            $this->redirect('/register');
        }

        $model = RestaurantModel::fromArray($restaurant);
        $itemCount = $this->repo->countItems($model->id);

        $this->render('dashboard/index', [
            'restaurant' => $model,
            'itemCount'  => $itemCount,
            'activeNav'  => 'Live Preview',
        ]);
    }

    // ── Settings ─────────────────────────────────────

    public function settings(): void
    {
        $userId = AuthMiddleware::handle();
        $restaurant = $this->repo->findByUserId($userId);

        if (!$restaurant) {
            $this->redirect('/register');
        }

        $model = RestaurantModel::fromArray($restaurant);
        $itemCount  = $this->repo->countItems($model->id);
        $catCount   = $this->repo->countCategories($model->id);

        // Handle POST
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            CSRFMiddleware::verify();

            $action = $_POST['action'] ?? '';
            match ($action) {
                'update_profile' => $this->handleProfileUpdate($model),
                'update_promo'   => $this->handlePromoUpdate($model),
                'update_currency'=> $this->handleCurrencyUpdate($model),
                'signout'        => $this->handleSignout(),
                default          => null,
            };
        }

        $this->render('settings/index', [
            'restaurant' => $model,
            'itemCount'  => $itemCount,
            'catCount'   => $catCount,
            'activeNav'  => 'Settings',
            'success'    => Sec::get_flash('success'),
        ]);
    }

    // ── AJAX: Update Theme Color ─────────────────────

    public function updateTheme(): void
    {
        $userId = AuthMiddleware::handle();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['error' => 'Method not allowed'], 405);
        }

        CSRFMiddleware::verify();

        $restaurant = $this->repo->findByUserId($userId);
        if (!$restaurant) {
            $this->json(['error' => 'Not found'], 404);
        }

        $color = $_POST['theme_color'] ?? '';
        $ok = $this->repo->updateThemeColor((int)$restaurant['id'], $color);

        $this->json(['ok' => $ok, 'color' => $color]);
    }

    // ── Private Handlers ─────────────────────────────

    private function handleProfileUpdate(RestaurantModel $model): void
    {
        $name    = Sec::e($_POST['restaurant_name'] ?? '');
        $address = Sec::e($_POST['address'] ?? '');
        $phone   = Sec::e($_POST['phone_number'] ?? '');
        $channel = $_POST['order_channel'] ?? 'whatsapp';

        if ($name === '' || $address === '' || $phone === '') {
            Sec::flash('error', 'All fields are required.');
            $this->redirect('/settings');
        }

        $this->repo->updateSettings($model->id, [
            'name'          => $name,
            'address'       => $address,
            'phone_number'  => $phone,
            'order_channel' => $channel,
        ]);

        Sec::flash('success', 'Profile updated successfully.');
        $this->redirect('/settings');
    }

    private function handlePromoUpdate(RestaurantModel $model): void
    {
        $active = isset($_POST['promo_active']);
        $text   = Sec::e($_POST['promo_text'] ?? '');

        $this->repo->updatePromo($model->id, $active, $text);

        Sec::flash('success', 'Promotion updated.');
        $this->redirect('/settings');
    }

    private function handleCurrencyUpdate(RestaurantModel $model): void
    {
        $currencies = [
            'INR' => ['INR', '₹'], 'USD' => ['USD', '$'], 'GBP' => ['GBP', '£'],
            'AED' => ['AED', 'د.إ'], 'EUR' => ['EUR', '€'], 'CAD' => ['CAD', 'C$'],
            'AUD' => ['AUD', 'A$'], 'SGD' => ['SGD', 'S$'], 'JPY' => ['JPY', '¥'],
        ];

        $code = $_POST['currency'] ?? 'INR';
        if (isset($currencies[$code])) {
            $this->repo->updateCurrency($model->id, $currencies[$code][0], $currencies[$code][1]);
            Sec::flash('success', 'Currency updated.');
        }

        $this->redirect('/settings');
    }

    private function handleSignout(): never
    {
        session_destroy();
        $this->redirect('/login');
    }
}
