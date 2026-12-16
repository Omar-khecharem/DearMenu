<?php

declare(strict_types=1);

/**
 * DearMenu – Authentication Helpers
 * Session, CSRF, email validation and login state helpers.
 */

function auth_is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);
}

function auth_session_start(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => auth_is_https(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        session_start();
    }
}

function auth_normalize_email(string $email): string
{
    return mb_strtolower(trim($email), 'UTF-8');
}

function auth_valid_email(string $email): bool
{
    return $email !== ''
        && mb_strlen($email) <= 254
        && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function auth_csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return (string)$_SESSION['csrf_token'];
}

function auth_csrf_verify(mixed $token): bool
{
    if (empty($_SESSION['csrf_token']) || !is_string($token) || $token === '') {
        return false;
    }

    return hash_equals((string)$_SESSION['csrf_token'], $token);
}

/**
 * Establish an authenticated session.
 * Regenerates the session id, rotates the CSRF token and clears
 * temporary registration / OAuth detection state.
 */
function auth_login_user(array $user): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        auth_session_start();
    }

    session_regenerate_id(true);

    $_SESSION['user_id']     = (int)$user['id'];
    $_SESSION['user_email']  = (string)$user['email'];
    $_SESSION['logged_in_at'] = time();
    $_SESSION['csrf_token']  = bin2hex(random_bytes(32));

    unset(
        $_SESSION['step1'],
        $_SESSION['step2'],
        $_SESSION['login_detected'],
        $_SESSION['google_expected_email'],
        $_SESSION['register_email'],
        $_SESSION['register_user_id'],
        $_SESSION['register_via_google']
    );
}

/**
 * Continue with an email address: sign existing accounts in directly,
 * or start registration for a new email. Returns the redirect location.
 */
function auth_continue_with_email(string $email): string
{
    require_once __DIR__ . '/database.php';
    $db = Database::getInstance();

    $user = $db->fetchOne(
        'SELECT id, email, google_id FROM users WHERE email = :e LIMIT 1',
        ['e' => $email]
    );

    unset(
        $_SESSION['login_detected'],
        $_SESSION['google_expected_email'],
        $_SESSION['step1'],
        $_SESSION['step2']
    );

    if (!$user) {
        unset(
            $_SESSION['user_id'],
            $_SESSION['user_email'],
            $_SESSION['logged_in_at'],
            $_SESSION['register_user_id'],
            $_SESSION['register_via_google']
        );
        $_SESSION['register_email'] = $email;
        return '/register/details';
    }

    $loginEmail = auth_normalize_email((string)$user['email']);
    $userId = (int)$user['id'];
    auth_login_user(['id' => $userId, 'email' => $loginEmail]);

    $hasRestaurant = $db->fetchOne(
        'SELECT id FROM restaurants WHERE user_id = :uid LIMIT 1',
        ['uid' => $userId]
    );

    if ($hasRestaurant) {
        return '/live-preview';
    }

    $_SESSION['register_email'] = $loginEmail;
    $_SESSION['register_user_id'] = $userId;
    $_SESSION['register_via_google'] = !empty($user['google_id']) ? 1 : 0;
    return '/register/details';
}
