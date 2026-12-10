<?php
/**
 * Lang — the language a person reads the system in.
 *
 * English is the source of truth: every t() call passes the English wording,
 * and the Filipino file maps it across. That way a string with no translation
 * yet still renders as readable English rather than as a key like
 * "cases.board.title", and adding a translation later changes nothing in the
 * views.
 *
 * The choice belongs to the person, not the browser or the device. It is kept
 * on their user row, so a resident who picks Filipino gets Filipino on the
 * hall's computer as well as their own phone. Signed-out visitors have no row
 * to keep it on, so theirs lives in a cookie for the landing page and the
 * public analytics.
 */
class Lang
{
    /** The languages offered, and what each is called in itself. */
    public const LANGUAGES = [
        'fil' => 'Filipino',
        'en'  => 'English',
    ];

    public const DEFAULT = 'fil';

    /** The cookie a signed-out visitor's choice lives in. */
    private const COOKIE = 'barcom_lang';

    private static ?string $code = null;
    private static ?array  $catalogue = null;

    /**
     * Which language to render in.
     *
     * Resolved once per request and remembered, because this is called for
     * every string on the page and each call would otherwise hit the session
     * and the database.
     */
    public static function code(): string
    {
        if (self::$code !== null) {
            return self::$code;
        }

        // The signed-in person's own setting comes first: it is the one they
        // chose deliberately, and it should follow them between devices.
        if (Auth::check()) {
            // ?? null covers a row read before the column existed.
            $user = Auth::user();
            $set  = $user['language'] ?? null;
            if ($set !== null && isset(self::LANGUAGES[$set])) {
                return self::$code = $set;
            }
        }

        $cookie = $_COOKIE[self::COOKIE] ?? null;
        if ($cookie !== null && isset(self::LANGUAGES[$cookie])) {
            return self::$code = $cookie;
        }

        return self::$code = self::DEFAULT;
    }

    /**
     * Record a choice.
     *
     * Written to the user's row when there is one, and to a cookie either way
     * — so a resident who sets Filipino before logging in does not watch the
     * page flip back to English at the moment they sign in.
     */
    public static function set(string $code): bool
    {
        if (!isset(self::LANGUAGES[$code])) {
            return false;
        }

        // The column may not be there.
        //
        // Migration 11 adds it, and somebody applying a code delta without
        // running the migration would otherwise get a fatal error the moment
        // they touched the language control — the one place a missing column
        // is guaranteed to be hit. A preference is not worth a broken page:
        // the cookie below still works, so the choice takes effect for this
        // browser and simply does not follow them to another device.
        if (Auth::check()) {
            try {
                Database::run("UPDATE users SET language = ? WHERE id = ?", [$code, Auth::id()]);
                Auth::forget();   // so the next read of the row sees the new value
            } catch (Throwable $e) {
                // Nothing to do but carry on with the cookie.
            }
        }

        // A year: long enough to be useful, short enough not to be permanent.
        setcookie(self::COOKIE, $code, [
            'expires'  => time() + 31536000,
            'path'     => rtrim(parse_url(BASE_URL, PHP_URL_PATH) ?: '/', '/') ?: '/',
            'samesite' => 'Lax',
        ]);
        $_COOKIE[self::COOKIE] = $code;

        self::$code = $code;
        self::$catalogue = null;
        return true;
    }

    /**
     * Translate one string.
     *
     * The English wording is the key. An untranslated string returns itself,
     * which is the whole point: the page stays readable while a translation
     * is still missing, instead of showing a placeholder to a resident.
     *
     * @param array<string,string|int> $vars replaced as :name in the string
     */
    public static function t(string $english, array $vars = []): string
    {
        $out = self::catalogue()[$english] ?? $english;

        foreach ($vars as $k => $v) {
            $out = str_replace(':' . $k, (string) $v, $out);
        }

        return $out;
    }

    /** Is this string translated yet? Used by the coverage check, not by views. */
    public static function has(string $english): bool
    {
        return isset(self::catalogue()[$english]);
    }

    /** Everything known in the current language. */
    public static function catalogue(): array
    {
        if (self::$catalogue !== null) {
            return self::$catalogue;
        }

        // English needs no file: the keys ARE the English.
        if (self::code() === 'en') {
            return self::$catalogue = [];
        }

        $file = APP_ROOT . '/config/lang/' . self::code() . '.php';

        // A missing or broken catalogue must not take the page down with it.
        // Untranslated English is a poor result; a blank screen is worse.
        if (!is_file($file)) {
            return self::$catalogue = [];
        }

        $loaded = require $file;
        return self::$catalogue = is_array($loaded) ? $loaded : [];
    }

    /** Forget what was resolved — after a change, or in tests. */
    public static function reset(): void
    {
        self::$code = null;
        self::$catalogue = null;
    }
}
