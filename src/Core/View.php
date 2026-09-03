<?php

declare(strict_types=1);

namespace DearMenu\Core;

/**
 * DearMenu – Template View Engine
 *
 * Minimal, secure, PSR-style renderer.
 * Uses native PHP with extract() for data injection.
 * All output is HTML-escaped by default via the e() helper.
 */
final class View
{
    private string $viewsPath;

    public function __construct()
    {
        $cfg = require dirname(__DIR__, 2) . '/config/app.php';
        $this->viewsPath = $cfg['paths']['views'];
    }

    /**
     * Render a template with data.
     *
     * Template paths use dot notation: "auth/login" → views/auth/login.php
     *
     * @param array<string, mixed> $data  Variables available inside the template.
     */
    public function render(string $template, array $data = []): void
    {
        $file = $this->viewsPath . '/' . str_replace('.', '/', $template) . '.php';

        if (!is_file($file)) {
            throw new \RuntimeException("Template not found: {$template}");
        }

        // Make data available as variables in the template scope
        extract($data, EXTR_SKIP);

        // Start output buffering to catch any template errors
        ob_start();
        try {
            require $file;
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        ob_end_flush();
    }

    /**
     * Render a template and return as string (for nesting).
     * @param array<string, mixed> $data
     */
    public function partial(string $template, array $data = []): string
    {
        $file = $this->viewsPath . '/' . str_replace('.', '/', $template) . '.php';

        if (!is_file($file)) {
            throw new \RuntimeException("Partial not found: {$template}");
        }

        extract($data, EXTR_SKIP);
        ob_start();
        require $file;
        return (string) ob_get_clean();
    }
}

// ── Global helper: HTML escape ────────────────────────

/**
 * HTML-escape a value (or entire array recursively).
 * Available in all templates as e($value).
 *
 * @param mixed $value
 * @return mixed
 */
function e(mixed $value): mixed
{
    if (is_string($value)) {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
    if (is_array($value)) {
        return array_map('e', $value);
    }
    return $value;
}
