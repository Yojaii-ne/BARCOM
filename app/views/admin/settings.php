<?php
/**
 * Admin settings — identical to the employee screen apart from the route
 * prefix, so the employee view is rendered directly rather than copied.
 * $routePrefix lets the shared view build its own form actions.
 */
$routePrefix = 'admin';
require VIEW_PATH . '/employee/settings.php';
