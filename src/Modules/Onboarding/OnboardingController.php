<?php

declare(strict_types=1);

namespace DearMenu\Modules\Onboarding;

use DearMenu\Core\Controller;
use DearMenu\Core\Database;
use DearMenu\Shared\Helpers\Security as Sec;

/**
 * Onboarding Controller – Step 1 & Step 2.
 */
final class OnboardingController extends Controller
{
    private OnboardingService $service;

    public function __construct()
    {
        parent::__construct();
        $this->service = new OnboardingService();
    }

    /**
     * Step 1: Basic restaurant info.
     */
    public function step1(): void
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $data = [
                'restaurant_name' => trim($_POST['restaurant_name'] ?? ''),
                'address'         => trim($_POST['address'] ?? ''),
                'country'         => $_POST['country'] ?? 'India',
                'currency'        => $_POST['currency'] ?? 'INR',
                'language'        => $_POST['language'] ?? 'en',
                'order_channel'   => $_POST['order_channel'] ?? 'whatsapp',
                'phone_number'    => trim($_POST['phone_number'] ?? ''),
            ];

            // Validate
            $errors = [];
            if ($data['restaurant_name'] === '') $errors[] = 'Restaurant name is required.';
            if ($data['address'] === '')         $errors[] = 'Address is required.';
            if ($data['phone_number'] === '')    $errors[] = 'Phone number is required.';

            if (!empty($errors)) {
                $this->render('onboarding/step1', ['errors' => $errors, 'values' => $data]);
                return;
            }

            $_SESSION['onboarding_step1'] = $data;
            $this->redirect('/register/step2');
            return;
        }

        // Restore previous values if navigating back
        $values = $_SESSION['onboarding_step1'] ?? [
            'restaurant_name' => '', 'address' => '', 'country' => 'India',
            'currency' => 'INR', 'language' => 'en', 'order_channel' => 'whatsapp',
            'phone_number' => '',
        ];

        $this->render('onboarding/step1', ['errors' => [], 'values' => $values]);
    }

    /**
     * Step 2: Place type, menu preference, theme color.
     */
    public function step2(): void
    {
        if (empty($_SESSION['onboarding_step1'])) {
            $this->redirect('/register');
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $data = [
                'place_type'      => $_POST['place_type'] ?? 'cafe',
                'menu_preference' => $_POST['menu_preference'] ?? 'both',
                'theme_color'     => $_POST['theme_color'] ?? 'wine',
            ];

            $step1 = $_SESSION['onboarding_step1'];

            $restaurantId = $this->service->completeRegistration($step1, $data);

            // Set session (user_id is returned via OnboardingService's user creation)
            $userId = $this->db->fetchOne(
                'SELECT id FROM users WHERE email = :e LIMIT 1',
                ['e' => $step1['email'] ?? '']
            );
            $_SESSION['user_id']    = $userId ? (int)$userId['id'] : 0;
            $_SESSION['user_email'] = $step1['email'] ?? '';

            unset($_SESSION['onboarding_step1']);
            $this->redirect('/dashboard');
            return;
        }

        $this->render('onboarding/step2', ['values' => $_SESSION['onboarding_step2'] ?? [
            'place_type'      => 'cafe',
            'menu_preference' => 'both',
            'theme_color'     => 'wine',
        ]]);
    }
}
