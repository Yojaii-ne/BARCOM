<?php
/**
 * Controller — base class. Loads models, renders views inside a layout,
 * and guards routes by role.
 */
abstract class Controller
{
    /**
     * Instantiate a model by class name: $this->model('Complaint').
     * The autoloader resolves the file, so this is just a readable shorthand
     * with a clear error when the name is wrong.
     */
    protected function model(string $name): Model
    {
        if (!class_exists($name)) {
            throw new RuntimeException("Model not found: {$name}");
        }
        return new $name();
    }

    /**
     * Render a view inside a layout.
     *
     * @param string $view   Path under app/views, e.g. 'client/home'
     * @param array  $data   Variables extracted into the view's scope
     * @param string $layout Layout under app/views/layouts
     */
    protected function view(string $view, array $data = [], string $layout = 'app'): void
    {
        $file = VIEW_PATH . "/{$view}.php";
        if (!file_exists($file)) {
            throw new RuntimeException("View not found: {$view}");
        }

        extract($data, EXTR_SKIP);

        // Capture the view, then hand it to the layout as $content.
        ob_start();
        require $file;
        $content = ob_get_clean();

        $layoutFile = VIEW_PATH . "/layouts/{$layout}.php";
        if ($layout === 'none' || !file_exists($layoutFile)) {
            // Printed official forms ('none'): the toolbar follows the
            // switch, the sheet itself is marked translate="no" and keeps its
            // exact wording — the same form whoever prints it.
            echo PageTranslator::page($content);
            return;
        }
        // The whole page, layout included, follows the EN | TG switch.
        ob_start();
        require $layoutFile;
        echo PageTranslator::page((string) ob_get_clean());
    }

    protected function redirect(string $route): void
    {
        header('Location: ' . url($route));
        exit;
    }

    /** Send the visitor to login unless they are signed in. */
    protected function requireLogin(): void
    {
        if (!Auth::check()) {
            Session::flash('error', 'Mag-log in muna po kayo.');
            $this->redirect('login');
        }
    }

    /** Restrict a route to one or more roles. */
    protected function requireRole(string ...$roles): void
    {
        $this->requireLogin();
        if (!in_array(Auth::role(), $roles, true)) {
            Session::flash('error', 'Wala kayong access sa page na ito.');
            $this->redirect(Auth::homeRoute());
        }

        // XAMPP has no cron, so the archive sweep rides on staff page loads.
        // This is the narrowest place that catches all of them and none of
        // the resident's: it is throttled to once an hour however many people
        // are logged in, and swallows its own errors rather than taking down
        // the page somebody was trying to open.
        if (Auth::role() !== 'client' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
            ArchiveSweeper::runIfDue();
        }
    }

    /** Reject anything that is not a POST — used by every write action. */
    protected function requirePost(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            $this->redirect(Auth::homeRoute());
        }
        Session::verifyCsrf($_POST['csrf'] ?? '');
    }

    protected function json(array $payload, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        // Messages shown to people follow the EN | TG switch too.
        foreach (['message', 'error'] as $k) {
            if (isset($payload[$k]) && is_string($payload[$k])) {
                $payload[$k] = PageTranslator::text($payload[$k]);
            }
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }
}
