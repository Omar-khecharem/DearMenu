<?php

declare(strict_types=1);

namespace DearMenu\Modules\Auth;

use DearMenu\Core\Database;

/**
 * Auth Service – Business logic for authentication.
 */
final class AuthService
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Attempt to log in with email + password.
     * Returns user row or null.
     * @return array<string, mixed>|null
     */
    public function attemptLogin(string $email, string $password): ?array
    {
        $user = $this->db->fetchOne(
            'SELECT id, email, password_hash FROM users WHERE email = :email LIMIT 1',
            ['email' => $email]
        );

        if (!$user || !password_verify($password, $user['password_hash'])) {
            return null;
        }

        return $user;
    }

    /**
     * Create a new user account.
     */
    public function register(string $email, string $password): int
    {
        $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

        return (int)$this->db->insert(
            'INSERT INTO users (email, password_hash, created_at) VALUES (:e, :p, NOW())',
            ['e' => $email, 'p' => $hash]
        );
    }

    /**
     * Find or create a user from Google OAuth data.
     */
    public function findOrCreateGoogleUser(array $googleUser): array
    {
        $existing = $this->db->fetchOne(
            'SELECT * FROM users WHERE google_id = :gid LIMIT 1',
            ['gid' => $googleUser['id']]
        );

        if ($existing) {
            return $existing;
        }

        // Check by email
        $existing = $this->db->fetchOne(
            'SELECT * FROM users WHERE email = :email LIMIT 1',
            ['email' => $googleUser['email']]
        );

        if ($existing) {
            // Link Google ID
            $this->db->execute(
                'UPDATE users SET google_id = :gid WHERE id = :id',
                ['gid' => $googleUser['id'], 'id' => $existing['id']]
            );
            return $existing;
        }

        // Create new
        $id = $this->db->insert(
            'INSERT INTO users (email, password_hash, google_id, created_at) VALUES (:e, :p, :g, NOW())',
            [
                'e' => $googleUser['email'],
                'p' => password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT),
                'g' => $googleUser['id'],
            ]
        );

        return $this->db->fetchOne('SELECT * FROM users WHERE id = :id', ['id' => $id]);
    }

    /**
     * Build Google OAuth redirect URL.
     */
    public function redirectToGoogle(): never
    {
        $cfg = require dirname(__DIR__, 3) . '/config/app.php';
        $params = http_build_query([
            'client_id'     => $cfg['google']['client_id'],
            'redirect_uri'  => $cfg['google']['redirect_uri'],
            'response_type' => 'code',
            'scope'         => 'email profile',
            'access_type'   => 'offline',
        ]);

        header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . $params);
        exit;
    }

    /**
     * Exchange Google auth code for user info.
     */
    public function handleGoogleCallback(): ?array
    {
        $code = $_GET['code'] ?? '';
        if ($code === '') return null;

        $cfg = require dirname(__DIR__, 3) . '/config/app.php';

        // Exchange code for token
        $ch = curl_init('https://oauth2.googleapis.com/token');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POSTFIELDS     => http_build_query([
                'code'          => $code,
                'client_id'     => $cfg['google']['client_id'],
                'client_secret' => $cfg['google']['client_secret'],
                'redirect_uri'  => $cfg['google']['redirect_uri'],
                'grant_type'    => 'authorization_code',
            ]),
        ]);
        $tokenData = json_decode((string)curl_exec($ch), true);
        curl_close($ch);

        if (empty($tokenData['access_token'])) return null;

        // Fetch user info
        $ch = curl_init('https://www.googleapis.com/oauth2/v2/userinfo');
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Authorization: Bearer ' . $tokenData['access_token']]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        $googleUser = json_decode((string)curl_exec($ch), true);
        curl_close($ch);

        if (empty($googleUser['id']) || empty($googleUser['email'])) return null;

        return $this->findOrCreateGoogleUser($googleUser);
    }
}
