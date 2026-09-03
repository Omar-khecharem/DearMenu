<?php declare(strict_types=1);

/**
 * DearMenu – Login / Signup Page
 * PHP 8.2 + Tailwind CSS 3.x
 */

session_start();

$error   = '';
$email   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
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

            // Check if restaurant exists
            $hasRestaurant = $db->fetchOne(
                'SELECT id FROM restaurants WHERE user_id = :uid LIMIT 1',
                ['uid' => $user['id']]
            );

            if ($hasRestaurant) {
                header('Location: dashboard.php');
            } else {
                header('Location: register_step1.php');
            }
            exit;
        } else {
            $error = 'Invalid email or password.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DearMenu – Create your digital menu</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-[#F9FAFB] flex flex-col items-center justify-center px-4">

    <!-- ── Card ─────────────────────────────────────── -->
    <div class="w-full max-w-md bg-white rounded-2xl shadow-sm p-8">

        <!-- Heading -->
        <h1 class="text-2xl font-bold text-gray-900 text-center">
            Create your digital menu
        </h1>
        <p class="mt-2 text-sm text-gray-500 text-center leading-relaxed">
            A beautiful, contactless menu for your restaurant — live in minutes.<br>
            No app, no printing.
        </p>

        <!-- Error message -->
        <?php if ($error): ?>
            <div class="mt-4 rounded-lg bg-red-50 border border-red-200 px-4 py-3 text-sm text-red-700">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <!-- Google button -->
        <a href="#"
           class="mt-6 flex items-center justify-center gap-3 w-full border border-gray-300 rounded-xl py-2.5
                  text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition">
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
            <span class="text-xs text-gray-400">or</span>
            <span class="flex-1 h-px bg-gray-200"></span>
        </div>

        <!-- Email / Password form -->
        <form method="POST" action="">
            <label class="block text-xs font-semibold text-gray-700 mb-1.5" for="email">Email</label>
            <input id="email" name="email" type="email" required
                   value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>"
                   placeholder="you@example.com"
                   class="w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm
                          focus:outline-none focus:ring-2 focus:ring-gray-900 focus:border-transparent
                          placeholder:text-gray-400 transition">

            <label class="block text-xs font-semibold text-gray-700 mt-4 mb-1.5" for="password">Password</label>
            <input id="password" name="password" type="password" required
                   placeholder="••••••••"
                   class="w-full rounded-xl border border-gray-300 px-4 py-2.5 text-sm
                          focus:outline-none focus:ring-2 focus:ring-gray-900 focus:border-transparent
                          placeholder:text-gray-400 transition">

            <button type="submit"
                    class="mt-6 w-full bg-[#111827] text-white text-sm font-semibold rounded-xl py-3
                           hover:bg-gray-800 active:scale-[0.98] transition-all">
                Continue with Email
            </button>
        </form>

        <!-- Sign-up link -->
        <p class="mt-4 text-center text-xs text-gray-500">
            Don't have an account?
            <a href="register_step1.php" class="font-semibold text-gray-900 underline underline-offset-2">
                Sign up
            </a>
        </p>
    </div>

    <!-- ── Footer badge ─────────────────────────────── -->
    <p class="mt-6 text-xs text-gray-400">
        12,000+ menus live · No card required
    </p>

</body>
</html>
