<?php declare(strict_types=1);
/**
 * Google OAuth – Redirect to Google
 */

require_once __DIR__ . '/../../config/auth.php';
auth_session_start();

$config = require __DIR__ . '/config.php';

if (empty($config['client_id']) || empty($config['client_secret']) || empty($config['redirect_uri'])) {
    header('Location: /login?error=oauth_not_configured');
    exit;
}

// Optional expected email (set by the email-first account detection step).
$expectedEmail = null;
if (!empty($_SESSION['google_expected_email']) && is_string($_SESSION['google_expected_email'])) {
    $candidate = auth_normalize_email($_SESSION['google_expected_email']);
    if (auth_valid_email($candidate)) {
        $expectedEmail = $candidate;
    }
}

// Generate state token to prevent CSRF and store it with an expiry.
$state = bin2hex(random_bytes(32));
$_SESSION['google_state'] = [
    'value'          => $state,
    'created_at'     => time(),
    'expected_email' => $expectedEmail,
];

$params = [
    'client_id'     => $config['client_id'],
    'redirect_uri'  => $config['redirect_uri'],
    'response_type' => 'code',
    'scope'         => 'openid email profile',
    'prompt'        => 'select_account',
    'state'         => $state,
];

if ($expectedEmail !== null) {
    $params['login_hint'] = $expectedEmail;
}

header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params));
exit;
