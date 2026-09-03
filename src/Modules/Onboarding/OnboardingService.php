<?php

declare(strict_types=1);

namespace DearMenu\Modules\Onboarding;

use DearMenu\Core\Database;
use DearMenu\Shared\Helpers\Security as Sec;

/**
 * Onboarding Service – Registration business logic.
 */
final class OnboardingService
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Complete the 2-step registration process.
     *
     * Creates: user → restaurant → default categories → redirects to dashboard.
     *
     * @param array<string, mixed> $step1  Profile data.
     * @param array<string, mixed> $step2  Place/theme data.
     * @return int  The new restaurant ID.
     */
    public function completeRegistration(array $step1, array $step2): int
    {
        $this->db->beginTransaction();

        try {
            // 1. Create user
            $email = $step1['email'] ?? ('user_' . bin2hex(random_bytes(4)) . '@dearmenu.local');
            $passwordHash = password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT);

            $userId = (int)$this->db->insert(
                'INSERT INTO users (email, password_hash, created_at) VALUES (:e, :p, NOW())',
                ['e' => $email, 'p' => $passwordHash]
            );

            // 2. Generate slug
            $slug = $this->generateSlug($step1['restaurant_name']);

            // Currency mapping
            $currencies = [
                'INR' => ['INR', '₹'], 'USD' => ['USD', '$'], 'GBP' => ['GBP', '£'],
                'AED' => ['AED', 'د.إ'], 'EUR' => ['EUR', '€'],
            ];
            $currency = $currencies[$step1['currency']] ?? ['INR', '₹'];

            // 3. Create restaurant
            $restaurantId = (int)$this->db->insert(
                'INSERT INTO restaurants
                 (user_id, name, slug, address, country, currency_code, currency_symbol,
                  language, order_channel, phone_number, place_type, menu_preference,
                  theme_color, promo_active, created_at)
                 VALUES
                 (:uid, :name, :slug, :addr, :country, :cc, :cs,
                  :lang, :oc, :phone, :pt, :mp,
                  :tc, 1, NOW())',
                [
                    'uid'    => $userId,
                    'name'   => $step1['restaurant_name'],
                    'slug'   => $slug,
                    'addr'   => $step1['address'],
                    'country'=> $step1['country'],
                    'cc'     => $currency[0],
                    'cs'     => $currency[1],
                    'lang'   => $step1['language'],
                    'oc'     => $step1['order_channel'],
                    'phone'  => $step1['phone_number'],
                    'pt'     => $step2['place_type'],
                    'mp'     => $step2['menu_preference'],
                    'tc'     => $step2['theme_color'],
                ]
            );

            // 4. Create default categories
            $defaultCategories = match ($step2['place_type']) {
                'cafe'         => ['COFFEE', 'TEA', 'PASTRIES', 'SNACKS'],
                'restaurant'   => ['STARTERS', 'MAIN COURSE', 'DESSERTS', 'BEVERAGES'],
                'hotel'        => ['BREAKFAST', 'LUNCH', 'DINNER', 'BEVERAGES'],
                'bar'          => ['COCKTAILS', 'SPIRITS', 'BEER', 'SNACKS'],
                'ice_cream'    => ['SUNDAES', 'CONES', 'BARS', 'SHAKES'],
                'juice_corner' => ['JUICES', 'SMOOTHIES', 'SHAKES', 'COMBOS'],
                default        => ['MENU'],
            };

            foreach ($defaultCategories as $i => $catName) {
                $this->db->insert(
                    'INSERT INTO categories (restaurant_id, name, sort_order) VALUES (:rid, :name, :sort)',
                    ['rid' => $restaurantId, 'name' => $catName, 'sort' => $i + 1]
                );
            }

            $this->db->commit();
            return $restaurantId;

        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Generate a unique URL-safe slug from a restaurant name.
     */
    private function generateSlug(string $name): string
    {
        $slug = Sec::e($name);
        $slug = mb_strtolower(trim($slug), 'UTF-8');
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
        $slug = trim($slug, '-');

        // Ensure uniqueness
        $original = $slug;
        $counter  = 1;
        while ($this->db->fetchOne('SELECT id FROM restaurants WHERE slug = :s', ['s' => $slug])) {
            $slug = $original . '-' . $counter++;
        }

        return $slug;
    }
}
