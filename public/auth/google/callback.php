<?php declare(strict_types=1);
/**
 * Google OAuth – Callback
 * Validates the OAuth state and Google ID token, finds/creates the user and logs in.
 */

require_once __DIR__ . '/../../config/auth.php';
auth_session_start();
require_once __DIR__ . '/../../config/database.php';

$config = require __DIR__ . '/config.php';

$storedState = $_SESSION['google_state'] ?? null;
$storedExpected = (is_array($storedState) && isset($storedState['expected_email']) && is_string($storedState['expected_email']))
    ? auth_normalize_email($storedState['expected_email'])
    : '';

// ─── User cancelled / Google returned an error ────────
if (isset($_GET['error'])) {
    unset($_SESSION['google_state'], $_SESSION['google_expected_email'], $_SESSION['login_detected']);
    google_redirect_error('google_denied', auth_valid_email($storedExpected) ? $storedExpected : null);
}

// ─── Validate state ───────────────────────────────────
$stateParam = isset($_GET['state']) && is_string($_GET['state']) ? $_GET['state'] : '';
unset($_SESSION['google_state'], $_SESSION['google_expected_email'], $_SESSION['login_detected']);

if (
    !is_array($storedState)
    || empty($storedState['value'])
    || !is_string($storedState['value'])
    || $stateParam === ''
    || !hash_equals($storedState['value'], $stateParam)
    || (time() - (int)($storedState['created_at'] ?? 0)) > 600
) {
    google_redirect_error('invalid_state');
}

$expectedEmail = null;
if (isset($storedState['expected_email']) && is_string($storedState['expected_email'])) {
    $candidate = auth_normalize_email($storedState['expected_email']);
    if (auth_valid_email($candidate)) {
        $expectedEmail = $candidate;
    }
}

// ─── Authorization code ───────────────────────────────
$code = isset($_GET['code']) && is_string($_GET['code']) ? $_GET['code'] : '';
if ($code === '') {
    google_redirect_error('no_code', $expectedEmail);
}

if (!function_exists('curl_init')) {
    error_log('Google OAuth error: PHP cURL extension is not available.');
    google_redirect_error('curl_missing', $expectedEmail);
}

// ─── Exchange authorization code for tokens ───────────
$tokenResponse = google_http_request('https://oauth2.googleapis.com/token', [
    'code'          => $code,
    'client_id'     => $config['client_id'],
    'client_secret' => $config['client_secret'],
    'redirect_uri'  => $config['redirect_uri'],
    'grant_type'    => 'authorization_code',
]);

if (!$tokenResponse['ok'] || $tokenResponse['status'] !== 200) {
    error_log('Google token exchange failed: HTTP ' . $tokenResponse['status']);
    google_redirect_error('token_failed', $expectedEmail);
}

$tokenData = json_decode($tokenResponse['body'], true);
if (!is_array($tokenData) || empty($tokenData['id_token']) || !is_string($tokenData['id_token'])) {
    error_log('Google token exchange returned no id_token.');
    google_redirect_error('token_failed', $expectedEmail);
}

// ─── Validate the Google identity token ───────────────
$verification = google_verify_id_token($tokenData['id_token'], $config);
if (!$verification['ok']) {
    error_log('Google ID token verification failed: ' . $verification['error']);
    google_redirect_error($verification['error'], $expectedEmail);
}

$identity = $verification['claims'];
$googleId = $identity['google_id'];
$googleEmail = $identity['email'];

// The Google account must match the email entered in the first step (when provided).
if ($expectedEmail !== null && !hash_equals($expectedEmail, $googleEmail)) {
    google_redirect_error('email_mismatch', $expectedEmail);
}

try {
    $db = Database::getInstance();

    // 1. Look up by the stable Google account id.
    $user = $db->fetchOne(
        'SELECT id, email, google_id FROM users WHERE google_id = :gid LIMIT 1',
        ['gid' => $googleId]
    );

    if (!$user) {
        // 2. Email already belongs to another account: never auto-link accounts.
        $owner = $db->fetchOne(
            'SELECT id, google_id FROM users WHERE email = :e LIMIT 1',
            ['e' => $googleEmail]
        );

        if ($owner) {
            if (empty($owner['google_id'])) {
                google_redirect_error('google_account_exists', $googleEmail);
            }
            google_redirect_error('google_account_mismatch', $googleEmail);
        }

        // 3. Brand new Google user.
        try {
            $db->query(
                'INSERT INTO users (email, password_hash, google_id, created_at) VALUES (:e, :p, :g, NOW())',
                [
                    'e' => $googleEmail,
                    'p' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
                    'g' => $googleId,
                ]
            );
            $user = [
                'id'        => (int)$db->lastInsertId(),
                'email'     => $googleEmail,
                'google_id' => $googleId,
            ];
        } catch (\PDOException $e) {
            error_log('Google user insert error: ' . $e->getMessage());
            $user = $db->fetchOne(
                'SELECT id, email, google_id FROM users WHERE google_id = :gid LIMIT 1',
                ['gid' => $googleId]
            );
            if (!$user) {
                google_redirect_error('server_error', $googleEmail);
            }
        }
    }

    $userId = (int)$user['id'];
    $loginEmail = auth_normalize_email((string)$user['email']);

    $hasRestaurant = $db->fetchOne(
        'SELECT id FROM restaurants WHERE user_id = :uid LIMIT 1',
        ['uid' => $userId]
    );

    // ─── Log in ───────────────────────────────────────
    auth_login_user(['id' => $userId, 'email' => $loginEmail]);

    if ($hasRestaurant) {
        header('Location: /live-preview');
        exit;
    }

    // Google account without a restaurant yet: continue onboarding details step.
    $_SESSION['register_email'] = $loginEmail;
    $_SESSION['register_user_id'] = $userId;
    $_SESSION['register_via_google'] = 1;
    unset($_SESSION['step1'], $_SESSION['step2']);

    header('Location: /register/details');
    exit;
} catch (\Throwable $e) {
    error_log('Google OAuth callback error: ' . $e->getMessage());
    google_redirect_error('server_error', $googleEmail);
}


// ─── Helper functions ─────────────────────────────────

function google_redirect_error(string $code, ?string $email = null): never
{
    $params = ['error' => $code];
    if ($email !== null && auth_valid_email(auth_normalize_email($email))) {
        $params['email'] = auth_normalize_email($email);
    }
    header('Location: /login?' . http_build_query($params));
    exit;
}

/**
 * @return array{ok: bool, status: int, body: string}
 */
function google_http_request(string $url, ?array $postFields = null): array
{
    $ch = curl_init($url);
    if ($ch === false) {
        return ['ok' => false, 'status' => 0, 'body' => ''];
    }

    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => 25,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HTTPHEADER     => ['Accept: application/json'],
        CURLOPT_USERAGENT      => 'DearMenu/1.0',
    ];

    if ($postFields !== null) {
        $options[CURLOPT_POST] = true;
        $options[CURLOPT_POSTFIELDS] = http_build_query($postFields);
    }

    curl_setopt_array($ch, $options);

    $body = curl_exec($ch);
    $errno = curl_errno($ch);
    $error = curl_error($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($body === false || $errno !== 0) {
        error_log('Google HTTP request error: ' . $error);
        return ['ok' => false, 'status' => $status, 'body' => ''];
    }

    return ['ok' => true, 'status' => $status, 'body' => (string)$body];
}

/**
 * Validate Google's ID token through Google's tokeninfo endpoint and
 * check the claims that matter for authentication.
 *
 * @return array{ok: bool, error?: string, claims?: array{google_id: string, email: string, name: string}}
 */
function google_verify_id_token(string $idToken, array $config): array
{
    $response = google_http_request(
        'https://oauth2.googleapis.com/tokeninfo?' . http_build_query(['id_token' => $idToken])
    );

    if (!$response['ok'] || $response['status'] !== 200) {
        return ['ok' => false, 'error' => 'invalid_id_token'];
    }

    $claims = json_decode($response['body'], true);
    if (!is_array($claims)) {
        return ['ok' => false, 'error' => 'invalid_id_token'];
    }

    $aud = $claims['aud'] ?? '';
    $audOk = is_array($aud)
        ? in_array((string)$config['client_id'], $aud, true)
        : hash_equals((string)$config['client_id'], (string)$aud);
    if (!$audOk) {
        return ['ok' => false, 'error' => 'invalid_id_token'];
    }

    $issuer = (string)($claims['iss'] ?? '');
    if (!in_array($issuer, ['accounts.google.com', 'https://accounts.google.com'], true)) {
        return ['ok' => false, 'error' => 'invalid_id_token'];
    }

    if ((int)($claims['exp'] ?? 0) <= time()) {
        return ['ok' => false, 'error' => 'invalid_id_token'];
    }

    if (!filter_var($claims['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
        return ['ok' => false, 'error' => 'email_unverified'];
    }

    $googleId = isset($claims['sub']) && is_string($claims['sub']) ? $claims['sub'] : '';
    $email = isset($claims['email']) && is_string($claims['email']) ? auth_normalize_email($claims['email']) : '';

    if ($googleId === '' || !auth_valid_email($email)) {
        return ['ok' => false, 'error' => 'invalid_id_token'];
    }

    return [
        'ok' => true,
        'claims' => [
            'google_id' => $googleId,
            'email'     => $email,
            'name'      => isset($claims['name']) && is_string($claims['name']) ? $claims['name'] : '',
        ],
    ];
}
