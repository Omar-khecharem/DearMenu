<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>DearMenu – 404</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-gray-50 flex items-center justify-center">
    <div class="text-center">
        <h1 class="text-6xl font-bold text-gray-900">404</h1>
        <p class="mt-2 text-gray-500"><?= e($message ?? 'Page not found') ?></p>
        <a href="/login" class="mt-6 inline-block bg-gray-900 text-white px-6 py-2 rounded-xl text-sm font-semibold hover:bg-gray-800">Go Home</a>
    </div>
</body>
</html>
