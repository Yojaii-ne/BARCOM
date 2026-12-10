<?php
/**
 * Router — maps a clean URL to a controller action.
 *
 * Routes are declared as data in config/routes.php so the whole navigation
 * map of the system is readable on one screen. A route is:
 *
 *     'client/settings' => ['ClientController', 'settings', 'GET']
 *
 * Anything after the matched route becomes positional arguments, so
 * 'client/complaint/42' calls ClientController::complaint('42').
 */
class Router
{
    private array $routes;

    public function __construct(array $routes)
    {
        $this->routes = $routes;
    }

    /** Read the path from the query string set by .htaccess, or from PATH_INFO. */
    private function currentPath(): string
    {
        $path = $_GET['url'] ?? ($_SERVER['PATH_INFO'] ?? '');
        $path = trim((string) $path, '/');

        // A route may arrive with its own query string attached.
        //
        // Views build links as url('...') . '?tab=incidents', which is right
        // for a clean path but produces a second question mark once url()
        // has already wrapped the route in index.php?url=. PHP then hands the
        // whole tail over as the route — "cases/phase/pending?tab=complaints"
        // — which matches nothing, and every stat card redirected instead of
        // opening.
        //
        // Split here rather than in url(), because this catches it however
        // the link was assembled: any view that appends a query after the
        // fact is handled, now and later.
        if (str_contains($path, '?')) {
            [$path, $query] = explode('?', $path, 2);

            parse_str($query, $extra);
            // Anything genuinely in the query string wins, since it was not
            // ambiguous; only the recovered pairs are filled in behind it.
            $_GET = $extra + $_GET;
            $_REQUEST = $extra + $_REQUEST;

            $path = trim($path, '/');
        }

        return $path === '' ? DEFAULT_ROUTE : filter_var($path, FILTER_SANITIZE_URL);
    }

    public function dispatch(): void
    {
        $path   = $this->currentPath();
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $parts  = explode('/', $path);

        // Try the longest match first, so 'client/complaint/42' matches
        // 'client/complaint' before it ever considers 'client'.
        for ($i = count($parts); $i > 0; $i--) {
            $candidate = implode('/', array_slice($parts, 0, $i));

            if (!isset($this->routes[$candidate])) {
                continue;
            }

            [$controllerName, $action, $verb] = $this->routes[$candidate] + [2 => 'GET'];

            if ($verb !== 'ANY' && $verb !== $method) {
                continue;   // same path, different verb — keep looking
            }

            $args = array_slice($parts, $i);
            $this->invoke($controllerName, $action, $args);
            return;
        }

        $this->notFound($path);
    }

    private function invoke(string $controllerName, string $action, array $args): void
    {
        // The autoloader finds the file; class_exists triggers it and tells
        // us in one step whether the controller is really there.
        if (!class_exists($controllerName)) {
            $this->serverError("Controller not found: {$controllerName}");
            return;
        }

        $controller = new $controllerName();
        if (!method_exists($controller, $action)) {
            $this->serverError("Action missing: {$controllerName}::{$action}()");
            return;
        }

        call_user_func_array([$controller, $action], $args);
    }

    private function notFound(string $path): void
    {
        http_response_code(404);
        (new ErrorController())->notFound($path);
    }

    private function serverError(string $message): void
    {
        http_response_code(500);
        if (DEBUG) {
            echo '<pre style="font:14px monospace;padding:24px">Routing error: '
               . htmlspecialchars($message) . '</pre>';
            return;
        }
        (new ErrorController())->serverError();
    }
}
