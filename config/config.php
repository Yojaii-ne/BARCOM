<?php
/**
 * BARCOM — application configuration.
 */

// ── Database ───────────────────────────────────────────────────────────────
define('DB_HOST', 'localhost');
define('DB_NAME', 'barcom');
define('DB_USER', 'root');
define('DB_PASS', '');    
define('DB_CHARSET', 'utf8mb4');


// ── Paths ──────────────────────────────────────────────────────────────────
$scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
define('BASE_URL', rtrim($scriptDir, '/'));

// define('PRETTY_URLS', true);

define('APP_ROOT',  dirname(__DIR__));
define('APP_PATH',  APP_ROOT . '/app');
define('VIEW_PATH', APP_PATH . '/views');
define('UPLOAD_PATH', APP_ROOT . '/public/uploads');

// ── App ────────────────────────────────────────────────────────────────────
define('APP_NAME', 'BARCOM');
define('APP_TAGLINE', 'Barangay Complaint Mgmt.');
define('DEFAULT_ROUTE', 'landing');

define('REQUIRE_EMAIL_VERIFICATION', false);

// Show errors while building. Set to false before deploying.
define('DEBUG', false);

if (DEBUG) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
}

date_default_timezone_set('Asia/Manila');