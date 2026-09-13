<?php declare(strict_types=1);

/**
 * DearMenu – Login / Signup Page
 * PHP 8.2 + Tailwind CSS 3.x
 */

session_start();

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['_token'] ?? '';
    if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        $error = 'Invalid security token. Please try again.';
    } else {
        $email    = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($email === '' || $password === '') {
            $error = 'Please fill in all fields.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } else {
            require_once __DIR__ . '/config/database.php';
            $db = Database::getInstance();

            $user = $db->fetchOne(
                'SELECT id, email, password_hash FROM users WHERE email = :e LIMIT 1',
                ['e' => $email]
            );

            if ($user && password_verify($password, $user['password_hash'])) {
                $_SESSION['user_id']    = (int)$user['id'];
                $_SESSION['user_email'] = $user['email'];

                $hasRestaurant = $db->fetchOne(
                    'SELECT id FROM restaurants WHERE user_id = :uid LIMIT 1',
                    ['uid' => $user['id']]
                );

                if ($hasRestaurant) {
                    header('Location: /live-preview');
                } else {
                    header('Location: /register');
                }
                exit;
            } else {
                $error = 'Invalid email or password.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>DearMenu – Create your digital menu</title>
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', system-ui, sans-serif; }
        .input-field {
            width: 100%; border: 1.5px solid #e5e7eb; border-radius: 12px;
            padding: 12px 16px; font-size: 14px; outline: none;
            transition: border-color .15s, box-shadow .15s;
        }
        .input-field:focus { border-color: #111827; box-shadow: 0 0 0 3px rgba(17,24,39,.06); }
    </style>
</head>
<body class="min-h-screen bg-[#F9FAFB] flex flex-col items-center justify-center px-4">

    <!-- ── Card ─────────────────────────────────────── -->
    <div class="w-full max-w-md bg-white rounded-2xl shadow-sm p-8 sm:p-10">

        <!-- Logo -->
        <div class="flex justify-center mb-6">
            <div class="w-11 h-11 rounded-xl bg-gray-900 flex items-center justify-center">
                <svg class="w-5 h-5 text-white" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M3 2v7c0 1.1.9 2 2 2h4a2 2 0 002-2V2"/><path stroke-linecap="round" stroke-linejoin="round" d="M7 2v20"/><path stroke-linecap="round" stroke-linejoin="round" d="M21 15V2a5 5 0 00-5 5v6c0 1.1.9 2 2 2h3zm0 0v7"/></svg>
            </div>
        </div>

        <!-- Heading -->
        <h1 class="text-2xl font-extrabold text-gray-900 text-center tracking-tight">
            Create your digital menu
        </h1>
        <p class="mt-2.5 text-sm text-gray-500 text-center leading-relaxed">
            A beautiful, contactless menu for your restaurant — live in minutes.<br>
            No app, no printing.
        </p>

        <!-- Error message -->
        <?php if ($error): ?>
            <div class="mt-5 rounded-xl bg-red-50 border border-red-200 px-4 py-3 text-sm text-red-700 font-medium">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <!-- Google button -->
        <a href="/auth/google/redirect"
           class="mt-6 flex items-center justify-center gap-3 w-full border border-gray-300 rounded-xl py-3
                  text-sm font-semibold text-gray-700 bg-white hover:bg-gray-50 active:scale-[.98] transition-all">
            <svg class="w-5 h-5" viewBox="0 0 24 24">
                <path d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92a5.06 5.06 0 0 1-2.2 3.32v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.1z" fill="#4285F4"/>
                <path d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" fill="#34A853"/>
                <path d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z" fill="#FBBC05"/>
                <path d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z" fill="#EA4335"/>
            </svg>
            Continue with Google
        </a>

        <!-- Separator -->
        <div class="my-6 flex items-center gap-3">
            <span class="flex-1 h-px bg-gray-200"></span>
            <span class="text-xs font-medium text-gray-400">or</span>
            <span class="flex-1 h-px bg-gray-200"></span>
        </div>

        <!-- Email / Password form -->
        <form method="POST" action="">
            <input type="hidden" name="_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
            <label class="block text-xs font-semibold text-gray-700 mb-1.5" for="email">Email</label>
            <input id="email" name="email" type="email" required
                   value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>"
                   placeholder="you@example.com"
                   class="input-field">

            <label class="block text-xs font-semibold text-gray-700 mt-4 mb-1.5" for="password">Password</label>
            <input id="password" name="password" type="password" required
                   placeholder="••••••••"
                   class="input-field">

            <button type="submit"
                    class="mt-6 w-full bg-[#111827] text-white text-sm font-semibold rounded-xl py-3
                           hover:bg-gray-800 active:scale-[.98] transition-all">
                Continue with Email
            </button>
        </form>

        <!-- Sign-up link -->
        <p class="mt-5 text-center text-xs text-gray-500">
            Don't have an account?
            <a href="register_step1.php" class="font-semibold text-gray-900 hover:underline underline-offset-2">
                Sign up
            </a>
        </p>
    </div>

    <!-- ── Footer badge ─────────────────────────────── -->
    <p class="mt-6 text-xs text-gray-400 font-medium">
        12,000+ menus live · No card required
    </p>

</body>
</html>
