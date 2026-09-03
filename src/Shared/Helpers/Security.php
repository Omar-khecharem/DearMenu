<?php

declare(strict_types=1);

namespace DearMenu\Shared\Helpers;

/**
 * Security helper functions.
 *
 * Available globally via require_once in index.php.
 */

/**
 * HTML-escape a value. Alias for htmlspecialchars.
 */
function e(mixed $value): string
{
    if ($value === null) return '';
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Generate a CSRF token and store it in session.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Output a hidden input with the CSRF token.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . csrf_token() . '">';
}

/**
 * Verify a CSRF token from POST data.
 */
function csrf_verify(?string $token = null): bool
{
    $token = $token ?? ($_POST['_token'] ?? '');
    return hash_equals(csrf_token(), $token);
}

/**
 * Generate a URL-safe slug from a string.
 */
function slugify(string $text): string
{
    $text = mb_strtolower(trim($text), 'UTF-8');
    $text = preg_replace('/[^a-z0-9]+/', '-', $text);
    $text = trim($text, '-');
    return $text ?: 'untitled';
}

/**
 * Check if the current request is AJAX.
 */
function is_ajax(): bool
{
    return !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
        && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
}

/**
 * Get the current authenticated user ID or null.
 */
function auth_id(): ?int
{
    return isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
}

/**
 * Require authentication – redirect to login if not signed in.
 */
function require_auth(): int
{
    $id = auth_id();
    if ($id === null) {
        header('Location: /login');
        exit;
    }
    return $id;
}

/**
 * Redirect to a URL and exit.
 */
function redirect(string $url, int $status = 302): never
{
    http_response_code($status);
    header('Location: ' . $url);
    exit;
}

/**
 * Set a flash message in session.
 */
function flash(string $type, string $message): void
{
    $_SESSION['flash'][$type] = $message;
}

/**
 * Get and clear a flash message.
 */
function get_flash(string $type): ?string
{
    $msg = $_SESSION['flash'][$type] ?? null;
    unset($_SESSION['flash'][$type]);
    return $msg;
}
