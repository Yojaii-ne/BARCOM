<?php
/**
 * Project-root entry point.
 *
 * BARCOM is served from public/. Everything above it — app/, config/,
 * database/, vendor/ — is deliberately outside the document root's reach, so
 * the project root itself has nothing to serve.
 *
 * The .htaccess beside this file already rewrites /barcom/ into public/, but
 * that only works when Apache is reading .htaccess at all. Two XAMPP defaults
 * stop it: `AllowOverride None` on htdocs, which makes Apache ignore the file
 * entirely, and mod_rewrite being commented out. With either in force the
 * rewrite never happens, Apache looks for a directory index, finds none, and
 * answers "You don't have permission to access this resource" — a 403 that
 * reads like a permissions fault but is really a missing index.
 *
 * This file is that index. A plain PHP redirect needs no modules and no
 * override permission, so /barcom/ reaches the application whatever the
 * server is configured to allow.
 */

// Built from SCRIPT_NAME rather than hard-coded, so the project works at
// /barcom/, at /barcom-v2/, or at a vhost root without being edited.
$base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');

header('Location: ' . $base . '/public/', true, 302);

// A body, for the rare client that shows it instead of following the header.
echo '<!doctype html><meta charset="utf-8">'
   . '<title>BARCOM</title>'
   . '<p>Redirecting to <a href="' . htmlspecialchars($base . '/public/', ENT_QUOTES) . '">'
   . 'BARCOM</a>.</p>';
