<?php
/**
 * Global view helpers. Loaded before anything renders.
 */

/** Build an app URL: url('client/settings') -> /barcom/public/client/settings */
function url(string $path = ''): string
{
    // BASE_URL may or may not carry a trailing slash depending on how the
    // app was installed, so both sides are trimmed rather than one assumed.
    // Joining them blindly produced "/barcom/public//employee/cases", which
    // browsers follow but which looks broken in the address bar and breaks
    // any string comparison against a URL built the other way.
    $base = rtrim(BASE_URL, '/');
    $path = ltrim($path, '/');

    // Without mod_rewrite the server cannot route a clean path, so links go
    // through the front controller by name. The query string is kept separate
    // from the route, or it would arrive as part of the route itself.
    if (defined('PRETTY_URLS') && !PRETTY_URLS && $path !== '') {
        [$route, $query] = array_pad(explode('?', $path, 2), 2, null);
        return $base . '/index.php?url=' . $route . ($query !== null ? '&' . $query : '');
    }

    return $base . '/' . $path;
}

/**
 * Translate a string into the reader's language.
 *
 * The English wording is the key, so an untranslated string renders as
 * English rather than as a placeholder. Short name because it appears
 * thousands of times in the views and t('Cases') stays readable where
 * Lang::translate('Cases') would not.
 *
 * Usage:  <?= t('Cases') ?>            — plain
 *         <?= e(t('Cases')) ?>         — when the text could contain markup
 *         t('Showing :n cases', ['n' => 12])
 */
function t(string $english, array $vars = []): string
{
    return Lang::t($english, $vars);
}

/** The reader's language code: 'fil' or 'en'. */
function lang(): string
{
    return Lang::code();
}

/**
 * Normalise and check a Philippine mobile number.
 *
 * Returns the eleven digits, or null if what was given is not one. Anything
 * that is not a digit is dropped first, so "0917-123-4567" and
 * "0917 123 4567" are both accepted as the number they plainly are.
 *
 * One function for every form, because the rule lives in one place or it
 * drifts: the registration page checked this and the person record did not,
 * so the same number was refused on one screen and saved on another.
 */
function phMobile(?string $raw): ?string
{
    $digits = preg_replace('/\D/', '', (string) $raw);
    return preg_match('/^09\d{9}$/', $digits) ? $digits : null;
}

/** The message shown when a number is refused, so every form says the same thing. */
function phMobileError(?string $raw): string
{
    $digits = preg_replace('/\D/', '', (string) $raw);
    $n = strlen($digits);
    if ($n > 0 && strpos($digits, '09') !== 0) {
        return 'Ang contact number ay dapat magsimula sa 09.';
    }
    if ($n < 11) {
        return 'Kulang ang contact number — ' . $n . ' sa 11 digits.';
    }
    return 'Sobra ang contact number — ' . $n . ' sa 11 digits.';
}

/**
 * The action attribute for a GET form, plus the hidden field it needs.
 *
 * A GET form replaces the whole query string with its own fields. Where the
 * route travels IN the query string — index.php?url=employee/cases — that
 * wipes the route out, the router sees no path at all, and the search landed
 * the user back on the landing page.
 *
 * So the route is carried as a form field instead, where the browser will
 * submit it alongside everything else. With clean URLs the route is in the
 * path, nothing is lost, and no hidden field is emitted.
 *
 * Usage:
 *     <form method="get" action="<?= formAction('employee/cases') ?>">
 *       <?= routeField('employee/cases') ?>
 */
function formAction(string $path): string
{
    if (defined('PRETTY_URLS') && !PRETTY_URLS) {
        // The script itself; the route arrives as a field.
        return rtrim(BASE_URL, '/') . '/index.php';
    }
    return url($path);
}

/** The hidden field that carries the route through a GET form. */
function routeField(string $path): string
{
    if (defined('PRETTY_URLS') && !PRETTY_URLS) {
        return '<input type="hidden" name="url" value="' . e(ltrim($path, '/')) . '">';
    }
    return '';
}

/**
 * Asset URL: asset('css/ds.css')
 *
 * A ?v= stamp taken from the file's modification time is appended, so a
 * browser that has cached an older copy fetches the new one. Without this a
 * changed stylesheet or script keeps serving stale from cache — which looks
 * exactly like the new feature being broken.
 */
function asset(string $path): string
{
    $rel = ltrim($path, '/');
    $url = BASE_URL . '/' . $rel;

    $file = APP_ROOT . '/public/' . $rel;
    if (is_file($file)) {
        $url .= '?v=' . filemtime($file);
    }
    return $url;
}

/** Escape for HTML output. Every dynamic value in a view goes through this. */
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Hidden CSRF input for every form. */
function csrfField(): string
{
    return '<input type="hidden" name="csrf" value="' . e(Session::csrf()) . '">';
}

/** Mark the active nav item so the current page is obvious. */
function isActive(string $route): bool
{
    $current = trim($_GET['url'] ?? DEFAULT_ROUTE, '/');
    return $current === $route || str_starts_with($current, $route . '/');
}

/**
 * Tracking number: PALIPARAN1-2026-000123
 *
 * The sequence is the highest number already issued for that barangay and
 * year, plus one — not a row count. A count breaks the moment numbering has a
 * gap: delete one case, or seed data that starts at 101, and the next count+1
 * lands on a number already taken, which the unique index then rejects.
 *
 * The retry covers two requests filing at the same instant. It is bounded, so
 * a genuinely stuck sequence surfaces as an error rather than looping.
 */
function makeTrackingNo(string $barangayCode): string
{
    $year   = date('Y');
    $prefix = strtoupper($barangayCode) . '-' . $year . '-';

    for ($attempt = 0; $attempt < 10; $attempt++) {
        // SUBSTRING past the prefix, so only this barangay's run is measured.
        $max = (int) Database::scalar(
            "SELECT COALESCE(MAX(CAST(SUBSTRING(tracking_no, ?) AS UNSIGNED)), 0)
             FROM complaints WHERE tracking_no LIKE ?",
            [strlen($prefix) + 1, $prefix . '%']
        );

        $candidate = $prefix . str_pad((string) ($max + 1 + $attempt), 6, '0', STR_PAD_LEFT);

        $taken = (int) Database::scalar(
            "SELECT COUNT(*) FROM complaints WHERE tracking_no = ?", [$candidate]
        );
        if ($taken === 0) {
            return $candidate;
        }
    }

    // Ten collisions in a row is not contention; it is something wrong.
    throw new RuntimeException('Could not allocate a tracking number for ' . $prefix);
}

/** "2 oras na nakalipas" style relative time for timelines and lists. */
function timeAgo(?string $datetime): string
{
    if (!$datetime) return '';
    $diff = time() - strtotime($datetime);
    $en   = Lang::code() === 'en';
    if ($diff < 60)     return $en ? 'Just now' : 'Ngayon lang';
    if ($diff < 3600)   { $n = (int) floor($diff / 60);    return $en ? $n . ' min ago' : $n . ' min ang nakalipas'; }
    if ($diff < 86400)  { $n = (int) floor($diff / 3600);  return $en ? $n . ($n === 1 ? ' hour ago' : ' hours ago') : $n . ' oras ang nakalipas'; }
    if ($diff < 604800) { $n = (int) floor($diff / 86400); return $en ? $n . ($n === 1 ? ' day ago' : ' days ago') : $n . ' araw ang nakalipas'; }
    return date('M j, Y', strtotime($datetime));
}

/**
 * Status pill colours, taken from the design files so a status looks the
 * same on every screen. Returns [background, foreground].
 */
function statusColors(string $status): array
{
    return match ($status) {
        'Pending'   => ['var(--color-neutral-200)', 'var(--color-neutral-800)'],
        'Ongoing'   => ['var(--color-accent-200)',  'var(--color-accent-800)'],
        'Scheduled' => ['var(--color-accent-300)',  'var(--color-accent-900)'],
        'Mediation' => ['var(--color-accent-300)',  'var(--color-accent-900)'],
        'Resolved',
        'Settled'   => ['var(--color-neutral-800)', 'var(--color-bg)'],
        'Escalated' => ['var(--color-accent)',      'var(--color-bg)'],
        'Dismissed',
        'Rejected'  => ['var(--color-neutral-300)', 'var(--color-neutral-700)'],
        'Closed'    => ['var(--color-neutral-700)', 'var(--color-bg)'],
        default     => ['var(--color-neutral-200)', 'var(--color-neutral-800)'],
    };
}

/** Severity is staff-only — never call this from a client view. */
function severityColors(string $severity): array
{
    return match ($severity) {
        'HIGH'   => ['var(--color-accent)',      'var(--color-bg)'],
        'MEDIUM' => ['var(--color-accent-200)',  'var(--color-accent-800)'],
        default  => ['var(--color-neutral-200)', 'var(--color-neutral-800)'],
    };
}

/** Today, written the way the Home screens show it. */
function todayLabel(): string
{
    if (Lang::code() === 'en') {
        return strtoupper(date('l, F j, Y'));
    }
    // Filipino day and month names, so the TG page does not open in English.
    $days   = ['Linggo', 'Lunes', 'Martes', 'Miyerkules', 'Huwebes', 'Biyernes', 'Sabado'];
    $months = ['Enero', 'Pebrero', 'Marso', 'Abril', 'Mayo', 'Hunyo', 'Hulyo',
               'Agosto', 'Setyembre', 'Oktubre', 'Nobyembre', 'Disyembre'];
    return mb_strtoupper($days[(int) date('w')] . ', ' . $months[(int) date('n') - 1]
                         . ' ' . date('j') . ', ' . date('Y'));
}
