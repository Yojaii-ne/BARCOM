<?php
/**
 * Autoloader — resolves a class name to a file the first time it is used.
 *
 * Without this, a class was only available if something had already
 * require'd it by hand. Controller::model() did that, but a model
 * instantiating another model directly (new User() inside Complaint) had
 * nothing to load it, so it died with "Class not found". Registering the
 * lookup here means any class in the four application folders resolves
 * wherever it is first referenced, and nothing has to be required by hand.
 *
 * Lookup order puts models first because they are by far the most
 * frequently resolved.
 */

spl_autoload_register(function (string $class): void {

    // Only handle our own un-namespaced classes.
    if (str_contains($class, '\\')) {
        return;
    }

    // Reject anything that is not a plain class name, so a crafted string can
    // never be used to reach outside these folders.
    if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $class)) {
        return;
    }

    static $dirs = null;
    if ($dirs === null) {
        $dirs = [
            APP_PATH . '/models/',
            APP_PATH . '/controllers/',
            APP_PATH . '/core/',
            APP_PATH . '/helpers/',
        ];
    }

    foreach ($dirs as $dir) {
        $file = $dir . $class . '.php';
        if (is_file($file)) {
            require_once $file;
            return;
        }
    }
});
