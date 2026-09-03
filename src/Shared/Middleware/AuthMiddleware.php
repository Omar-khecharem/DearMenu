<?php

declare(strict_types=1);

namespace DearMenu\Shared\Middleware;

/**
 * Authentication Middleware.
 *
 * Checks that the user is logged in; redirects to login page otherwise.
 */
class AuthMiddleware
{
    /**
     * Run the auth check. Returns user ID or redirects.
     */
    public static function handle(): int
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;

        if ($userId === null) {
            header('Location: /login');
            exit;
        }

        return $userId;
    }

    /**
     * Optional auth: returns userId or null (does not redirect).
     */
    public static function optional(): ?int
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        return isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
    }
}
