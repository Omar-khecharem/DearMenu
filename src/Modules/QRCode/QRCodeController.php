<?php

declare(strict_types=1);

namespace DearMenu\Modules\QRCode;

use DearMenu\Core\Controller;
use DearMenu\Core\Database;
use DearMenu\Modules\Restaurant\RestaurantModel;
use DearMenu\Shared\Middleware\AuthMiddleware;

/**
 * QR Code Controller – QR management page.
 */
final class QRCodeController extends Controller
{
    private QRCodeService $qrService;

    public function __construct()
    {
        parent::__construct();
        $this->qrService = new QRCodeService();
    }

    /**
     * Show QR codes for the user's restaurant.
     */
    public function index(): void
    {
        $userId = AuthMiddleware::handle();

        $restaurant = $this->db->fetchOne(
            'SELECT * FROM restaurants WHERE user_id = :uid LIMIT 1',
            ['uid' => $userId]
        );

        if (!$restaurant) {
            $this->redirect('/register');
        }

        $model = RestaurantModel::fromArray($restaurant);

        // Count tables
        $tableRow = $this->db->fetchOne(
            'SELECT COUNT(*) AS cnt FROM tables WHERE restaurant_id = :rid',
            ['rid' => $model->id]
        );
        $tableCount = max(1, (int)($tableRow['cnt'] ?? 8));

        $itemCount = $this->db->fetchOne(
            'SELECT COUNT(*) AS cnt FROM menu_items WHERE restaurant_id = :rid',
            ['rid' => $model->id]
        );

        $langCount = $this->db->fetchOne(
            'SELECT COUNT(DISTINCT language) AS cnt FROM restaurants WHERE id = :id',
            ['id' => $model->id]
        );

        $themeHex = $model->themeHex();
        $qrColor  = $this->qrService->stripHash($themeHex);

        $this->render('qrcode/index', [
            'restaurant' => $model,
            'tableCount' => $tableCount,
            'itemCount'  => (int)($itemCount['cnt'] ?? 42),
            'langCount'  => (int)($langCount['cnt'] ?? 16),
            'themeHex'   => $themeHex,
            'qrColor'    => $qrColor,
            'activeNav'  => 'QR Code',
            'qrService'  => $this->qrService,
        ]);
    }

    /**
     * Show QR codes for a specific restaurant (public/admin view).
     */
    public function restaurantQr(): void
    {
        $slug = $_GET['slug'] ?? '';

        $restaurant = $this->db->fetchOne(
            'SELECT * FROM restaurants WHERE slug = :slug LIMIT 1',
            ['slug' => $slug]
        );

        if (!$restaurant) {
            $this->notFound('Restaurant not found.');
        }

        $model = RestaurantModel::fromArray($restaurant);

        $tableRow = $this->db->fetchOne(
            'SELECT COUNT(*) AS cnt FROM tables WHERE restaurant_id = :rid',
            ['rid' => $model->id]
        );
        $tableCount = max(1, (int)($tableRow['cnt'] ?? 8));

        $itemCount = $this->db->fetchOne(
            'SELECT COUNT(*) AS cnt FROM menu_items WHERE restaurant_id = :rid',
            ['rid' => $model->id]
        );

        $langCount = $this->db->fetchOne(
            'SELECT COUNT(DISTINCT language) AS cnt FROM restaurants WHERE id = :id',
            ['id' => $model->id]
        );

        $themeHex = $model->themeHex();
        $qrColor  = $this->qrService->stripHash($themeHex);

        $this->render('qrcode/index', [
            'restaurant' => $model,
            'tableCount' => $tableCount,
            'itemCount'  => (int)($itemCount['cnt'] ?? 42),
            'langCount'  => (int)($langCount['cnt'] ?? 16),
            'themeHex'   => $themeHex,
            'qrColor'    => $qrColor,
            'activeNav'  => 'QR Code',
            'qrService'  => $this->qrService,
        ]);
    }
}
