<?php

declare(strict_types=1);

namespace DearMenu\Core;

/**
 * Base Controller – All controllers extend this.
 *
 * Provides JSON response, view rendering, redirects, and 404 helper.
 */
abstract class Controller
{
    protected Database $db;
    protected View $view;

    public function __construct()
    {
        $this->db   = Database::getInstance();
        $this->view = new View();
    }

    // ── Response Helpers ─────────────────────────────

    /**
     * Render a view template with optional data.
     * @param array<string, mixed> $data
     */
    protected function render(string $template, array $data = []): void
    {
        $this->view->render($template, $data);
    }

    /**
     * Send a JSON response and terminate.
     * @param mixed $data
     */
    protected function json(mixed $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        exit;
    }

    /**
     * HTTP redirect (302 by default).
     */
    protected function redirect(string $url, int $status = 302): never
    {
        http_response_code($status);
        header('Location: ' . $url);
        exit;
    }

    /**
     * Send a 404 response.
     */
    protected function notFound(string $message = 'Not found'): never
    {
        http_response_code(404);
        if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
            $this->json(['error' => $message], 404);
        }
        $this->view->render('errors/404', ['message' => $message]);
        exit;
    }

    /**
     * Get the current authenticated user ID from session, or null.
     */
    protected function userId(): ?int
    {
        return isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
    }

    /**
     * Require authentication – redirect to login if not signed in.
     */
    protected function requireAuth(): int
    {
        $id = $this->userId();
        if ($id === null) {
            $this->redirect('/login');
        }
        return $id;
    }
}
