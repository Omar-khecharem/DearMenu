<?php

declare(strict_types=1);

namespace DearMenu\Core;

/**
 * DearMenu – Dynamic Router (SEO-friendly URLs)
 *
 * Maps URL patterns to Controller@method.
 * Supports parameterized routes: {slug}, {id}, {table}.
 *
 * Usage:
 *   $router = new Router();
 *   $router->get('/{slug}', [PublicMenuController::class, 'render']);
 *   $router->get('/{slug}/qr-codes', [QRCodeController::class, 'index']);
 *   $router->dispatch($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI']);
 */
final class Router
{
    /**
     * Registered routes grouped by HTTP method.
     * @var array<string, list<array{pattern: string, handler: string, regex: string}>>
     */
    private array $routes = [];

    /** Route currently matched (populated after dispatch). */
    private ?array $matched = null;

    /** Captured parameters from the URL. */
    private array $params = [];

    // ── Registration ─────────────────────────────────

    public function get(string $pattern, array $handler): self
    {
        return $this->addRoute('GET', $pattern, $handler);
    }

    public function post(string $pattern, array $handler): self
    {
        return $this->addRoute('POST', $pattern, $handler);
    }

    public function any(string $pattern, array $handler): self
    {
        return $this->addRoute('GET', $pattern, $handler)
                     ->addRoute('POST', $pattern, $handler);
    }

    private function addRoute(string $method, string $pattern, array $handler): self
    {
        $regex = $this->toRegex($pattern);
        $this->routes[$method][] = [
            'pattern' => $pattern,
            'handler' => $handler,
            'regex'   => $regex,
        ];
        return $this;
    }

    // ── Dispatch ─────────────────────────────────────

    /**
     * Match the incoming request against registered routes.
     *
     * @return array{controller: string, method: string}|null  Matched handler or null.
     */
    public function dispatch(string $method, string $uri): ?array
    {
        // Strip query string and trailing slash
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        $path = rtrim($path, '/') ?: '/';

        $method = strtoupper($method);

        foreach ($this->routes[$method] ?? [] as $route) {
            if (preg_match($route['regex'], $path, $matches)) {
                $this->matched = $route;
                $this->params  = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
                $this->params  = array_map(fn($v) => urldecode($v), $this->params);

                [$controllerClass, $methodName] = $route['handler'];
                return [
                    'controller' => $controllerClass,
                    'method'     => $methodName,
                ];
            }
        }

        return null;
    }

    // ── Parameter Access ─────────────────────────────

    /**
     * Get all captured route parameters.
     * @return array<string, string>
     */
    public function params(): array
    {
        return $this->params;
    }

    /**
     * Get a single parameter by name, or default.
     */
    public function param(string $key, string $default = ''): string
    {
        return $this->params[$key] ?? $default;
    }

    /**
     * Get a parameter as integer (or null).
     */
    public function intParam(string $key): ?int
    {
        $val = $this->params[$key] ?? null;
        return $val !== null ? (int)$val : null;
    }

    // ── Internal: Pattern → Regex ────────────────────

    /**
     * Convert a route pattern like "/{slug}/qr-codes" to a regex.
     * Named segments {name} become capture groups.
     */
    private function toRegex(string $pattern): string
    {
        // Escape literal dots (not already-escaped ones)
        $regex = preg_replace('/(?<!\\\\)\./', '\\.', $pattern);

        // Replace {param} with named capture group
        $regex = preg_replace('/\{([a-zA-Z_]+)\}/', '(?P<$1>[^/]+)', $regex);

        // Anchors
        return '#^' . $regex . '/?$#';
    }
}
