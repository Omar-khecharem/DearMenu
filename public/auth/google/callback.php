<?php
/**
 * Google OAuth – Callback
 * Handles the response from Google, creates/finds user, logs in
 */
session_start();

require_once __DIR__ . '/../../config/database.php';

$config = require __DIR__ . '/config.php';

// ─── Validate state ───────────────────────────────────
if (!isset($_GET['state']) || !isset($_SESSION['google_state']) || $_GET['state'] !== $_SESSION['google_state']) {
    header('Location: /login?error=invalid_state');
    exit;
}
unset($_SESSION['google_state']);

// ─── Check for errors ─────────────────────────────────
if (isset($_GET['error'])) {
    header('Location: /login?error=google_denied');
    exit;
}

// ─── Exchange authorization code for tokens ───────────
$code = $_GET['code'] ?? '';
if ($code === '') {
    header('Location: /login?error=no_code');
    exit;
}

$tokenResponse = requestToken($code, $config);

if (isset($tokenResponse['error'])) {
    header('Location: /login?error=token_failed');
    exit;
}

// ─── Get user info from Google ────────────────────────
$userInfo = requestUserInfo($tokenResponse['access_token']);

if (!isset($userInfo['email'])) {
    header('Location: /login?error=no_email');
    exit;
}

// ─── Find or create user in DB ────────────────────────
$db = Database::getInstance();

$existingUser = $db->fetchOne(
    'SELECT id, email FROM users WHERE email = :e LIMIT 1',
    ['e' => $userInfo['email']]
);

if ($existingUser) {
    $userId = (int)$existingUser['id'];
} else {
    // Create new user (no password needed for Google users)
    $db->execute(
        'INSERT INTO users (email, password_hash, created_at) VALUES (:e, :p, NOW())',
        [
            'e' => $userInfo['email'],
            'p' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
        ]
    );
    $userId = (int)$db->lastInsertId();
}

// ─── Log in ───────────────────────────────────────────
$_SESSION['user_id']    = $userId;
$_SESSION['user_email'] = $userInfo['email'];

// ─── Redirect to dashboard or register ────────────────
$hasRestaurant = $db->fetchOne(
    'SELECT id FROM restaurants WHERE user_id = :uid LIMIT 1',
    ['uid' => $userId]
);

if ($hasRestaurant) {
    header('Location: /live-preview');
} else {
    header('Location: /register');
}
exit;


// ─── Helper functions ─────────────────────────────────

function requestToken(string $code, array $config): array
{
    $ch = curl_init('https://oauth2.googleapis.com/token');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POSTFIELDS     => http_build_query([
            'code'          => $code,
            'client_id'     => $config['client_id'],
            'client_secret' => $config['client_secret'],
            'redirect_uri'  => $config['redirect_uri'],
            'grant_type'    => 'authorization_code',
        ]),
    ]);
    $response = curl_exec($ch);
    curl_close($ch);
    return json_decode($response, true) ?: [];
}

function requestUserInfo(string $accessToken): array
{
    $ch = curl_init('https://www.googleapis.com/oauth2/v2/userinfo');
    curl_setopt_array($ch, [
        CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $accessToken],
        CURLOPT_RETURNTRANSFER => true,
    ]);
    $response = curl_exec($ch);
    curl_close($ch);
    return json_decode($response, true) ?: [];
}
