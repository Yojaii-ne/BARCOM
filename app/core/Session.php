<?php
/**
 * Session — session bootstrap, flash messages and CSRF.
 */
class Session
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
            session_start();
        }
    }

    public static function set(string $key, $value): void { $_SESSION[$key] = $value; }
    public static function get(string $key, $default = null) { return $_SESSION[$key] ?? $default; }
    public static function has(string $key): bool { return isset($_SESSION[$key]); }
    public static function forget(string $key): void { unset($_SESSION[$key]); }

    /**
     * Drop the current session and start a clean one.
     *
     * The fresh start matters: after session_destroy() any further write to
     * $_SESSION is discarded, so a "you have been logged out" flash written
     * by the caller would silently never appear. Starting a new, empty
     * session under a new id keeps the old session's data gone while giving
     * the caller somewhere to leave a message.
     */
    public static function destroy(): void
    {
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }

        session_destroy();

        // New id, empty contents — nothing carries over from the old session.
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        session_regenerate_id(true);
        $_SESSION = [];
    }

    // ── Flash messages: readable exactly once ──────────────────────────────

    public static function flash(string $key, string $message): void
    {
        $_SESSION['_flash'][$key] = $message;
    }

    public static function getFlash(string $key): ?string
    {
        if (!isset($_SESSION['_flash'][$key])) return null;
        $msg = $_SESSION['_flash'][$key];
        unset($_SESSION['_flash'][$key]);
        return $msg;
    }

    public static function hasFlash(string $key): bool
    {
        return isset($_SESSION['_flash'][$key]);
    }

    /** Keep submitted values so a failed form can be redrawn without retyping. */
    public static function flashInput(array $input): void
    {
        unset($input['password'], $input['confirm_password'], $input['csrf']);
        $_SESSION['_old'] = $input;
    }

    public static function old(string $key, string $default = '')
    {
        return $_SESSION['_old'][$key] ?? $default;
    }

    public static function clearOld(): void { unset($_SESSION['_old']); }

    // ── CSRF ──────────────────────────────────────────────────────────────

    public static function csrf(): string
    {
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf'];
    }

    public static function verifyCsrf(string $token): void
    {
        if (!hash_equals($_SESSION['_csrf'] ?? '', $token)) {
            http_response_code(419);
            die('Nag-expire ang session ninyo. Balik po kayo at subukan muli.');
        }
    }
}
