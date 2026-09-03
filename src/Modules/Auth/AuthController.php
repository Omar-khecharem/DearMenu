<?php

declare(strict_types=1);

namespace DearMenu\Modules\Auth;

use DearMenu\Core\Controller;
use DearMenu\Core\Database;
use DearMenu\Shared\Helpers\Security as Sec;

/**
 * Auth Controller – Login, Google OAuth.
 */
final class AuthController extends Controller
{
    private AuthService $auth;

    public function __construct()
    {
        parent::__construct();
        $this->auth = new AuthService();
    }

    /**
     * Show login form or handle login POST.
     */
    public function login(): void
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $email    = Sec::e($_POST['email'] ?? '');
            $password = $_POST['password'] ?? '';

            $user = $this->auth->attemptLogin($email, $password);

            if ($user) {
                $_SESSION['user_id']   = (int)$user['id'];
                $_SESSION['user_email'] = $user['email'];
                $this->redirect('/dashboard');
            }

            $this->render('auth/login', ['error' => 'Invalid email or password.']);
            return;
        }

        $this->render('auth/login', ['error' => null]);
    }

    /**
     * Redirect to Google OAuth consent screen.
     */
    public function googleRedirect(): void
    {
        $this->auth->redirectToGoogle();
    }

    /**
     * Handle Google OAuth callback.
     */
    public function googleCallback(): void
    {
        $user = $this->auth->handleGoogleCallback();

        if ($user) {
            $_SESSION['user_id']    = (int)$user['id'];
            $_SESSION['user_email'] = $user['email'];
            $this->redirect('/dashboard');
        }

        $this->redirect('/login');
    }
}
