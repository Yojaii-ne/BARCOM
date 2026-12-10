<?php
/**
 * BARCOM — front controller.
 *
 * Every request enters here. Normally .htaccess rewrites the path into
 * ?url=, but the application does not depend on that: when mod_rewrite is
 * unavailable or .htaccess is not read, requests still arrive as
 * index.php?url=... and everything works.
 *
 * That independence is deliberate. Requiring mod_rewrite meant the site could
 * be refused outright by Apache — RewriteRule is forbidden where
 * FollowSymLinks is off, and Apache reports that as "Forbidden / You don't
 * have permission to access this resource", which reads as a file-permission
 * fault and sends people hunting in the wrong place. A missing module should
 * cost a tidy URL, not the whole system.
 */

require_once dirname(__DIR__) . '/config/config.php';

/**
 * Whether the server can route a clean path.
 *
 * Proven, not guessed. The obvious test — "the URL does not contain
 * index.php" — is wrong at the folder root: /barcom/public/ is served by
 * DirectoryIndex and contains no index.php either, so a server with no
 * rewrite at all looked as though it had one, and every link on the landing
 * page pointed somewhere the server could not route.
 *
 * mod_rewrite sets REDIRECT_URL when it rewrites, so its presence is proof.
 * Absent that proof the answer is no, which is always safe: index.php?url=
 * works whether or not rewriting is available, while a clean path does not.
 *
 * config.php may set PRETTY_URLS explicitly to override both.
 */
if (!defined('PRETTY_URLS')) {
    define('PRETTY_URLS', isset($_SERVER['REDIRECT_URL']));
}

// Composer's packages, when they have been installed. Optional on purpose:
// the system runs without a vendor folder — it falls back to its own SMTP
// client for mail rather than refusing to boot.
if (is_file(APP_ROOT . '/vendor/autoload.php')) {
    require_once APP_ROOT . '/vendor/autoload.php';
}

// The autoloader resolves everything else in app/, so nothing below this
// line needs a require. Order matters only for this one file.
require_once APP_PATH . '/core/Autoloader.php';

// Plain functions cannot be autoloaded, so this file is still explicit.
require_once APP_PATH . '/helpers/functions.php';

Session::start();

$routes = require APP_ROOT . '/config/routes.php';
(new Router($routes))->dispatch();
