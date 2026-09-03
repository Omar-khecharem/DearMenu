<?php

declare(strict_types=1);

namespace DearMenu\Shared\Middleware;

/**
 * CSRF Protection Middleware.
 *
 * Validates tokens on all state-changing requests (POST, PUT, DELETE).
 */
class CSRFMiddleware
{
    /**
     * Verify the CSRF token for the current request.
     * Throws an exception or returns false on failure.
     */
    public static function verify(): bool
    {
        if ($_SERVER['REQUEST_METHOD'] === 'GET' || $_SERVER['REQUEST_METHOD'] === 'HEAD') {
            return true; // GET requests don't need CSRF validation
        }

        $token = $_POST['_token']
               ?? $_SERVER['HTTP_X_CSRF_TOKEN']
               ?? '';

        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $sessionToken = $_SESSION['csrf_token'] ?? '';

        if ($token === '' || $sessionToken === '' || !hash_equals($sessionToken, $token)) {
            http_response_code(419);
            if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'CSRF token mismatch']);
            } else {
                echo 'CSRF token validation failed.';
            }
            exit;
        }

        return true;
    }

    /**
     * Get the current CSRF token (generates one if missing).
     */
    public static function token(): string
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    /**
     * Output a hidden CSRF field for forms.
     */
    public static function field(): string
    {
        return '<input type="hidden" name="_token" value="' . self::token() . '">';
    }
}
