<?php
/**
 * Auth — who is signed in, and what they are allowed to reach.
 *
 * The session holds only the user id and role; the full row is fetched once
 * per request so a change made by an admin takes effect on the next click
 * rather than at the next login.
 */
class Auth
{
    /** The one place the minimum is stated. */
    /**
     * More than eight, not at least eight.
     *
     * Asked for as "more than 8", so nine is the shortest accepted. The four
     * requirements together are what matter: length alone lets "passwordpassword"
     * through, and symbols alone let "Aa1!" through.
     */
    public const MIN_PASSWORD_LENGTH = 9;

    private static ?array $user = null;

    /**
     * What is wrong with this password, if anything.
     *
     * One place, so the reset flow and the four change-password handlers
     * cannot drift apart — a rule enforced in one and not another is the kind
     * of gap nobody notices until it is exploited.
     *
     * @return string|null a message for the person, or null when it is fine
     */
    /**
     * Must a new resident confirm their email before reaching the dashboard?
     *
     * Follows the config constant, except on 'auto', where it follows whether
     * mail can actually be sent — see config/config.php.
     */
    public static function verificationRequired(): bool
    {
        if (REQUIRE_EMAIL_VERIFICATION === 'auto') {
            return Mailer::isConfigured();
        }
        return (bool) REQUIRE_EMAIL_VERIFICATION;
    }

    /**
     * Why a password is unacceptable, or null if it is fine.
     *
     * One place, called by registration, the reset link and all three change
     * screens, so the rule cannot hold on one path and not another.
     *
     * Everything missing is named in one message rather than one at a time:
     * being told "add a number", then "add a symbol", then "make it longer"
     * on three separate attempts is how people end up with Password1!.
     */
    public static function passwordProblem(string $password): ?string
    {
        if (trim($password) === '') {
            return 'Hindi maaaring puro puwang ang password.';
        }
        if (mb_strlen($password) > 200) {
            // Long inputs are hashed anyway, but there is no honest reason for
            // one this long and it makes a cheap denial-of-service.
            return 'Masyadong mahaba ang password.';
        }

        $missing = [];
        if (mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            $missing[] = 'hindi bababa sa ' . self::MIN_PASSWORD_LENGTH . ' karakter';
        }
        if (!preg_match('/\p{L}/u', $password)) {
            $missing[] = 'isang letra';
        }
        if (!preg_match('/\d/', $password)) {
            $missing[] = 'isang numero';
        }
        // Anything that is not a letter, a digit or a space. Defined by
        // exclusion so accented and non-Latin characters are not mistaken for
        // symbols, and a space alone does not count as one.
        if (!preg_match('/[^\p{L}\d\s]/u', $password)) {
            $missing[] = 'isang espesyal na karakter (halimbawa ! @ # $ %)';
        }

        if ($missing) {
            return 'Kailangan ng password ng ' . self::joinList($missing) . '.';
        }
        return null;
    }

    /** "a, b at c" — the Filipino list form, for one readable message. */
    private static function joinList(array $bits): string
    {
        if (count($bits) === 1) return $bits[0];
        $last = array_pop($bits);
        return implode(', ', $bits) . ' at ' . $last;
    }

    public static function attempt(string $email, string $password): bool
    {
        $row = Database::one(
            "SELECT * FROM users WHERE email = ? AND is_active = 1 AND is_archived = 0 LIMIT 1",
            [strtolower(trim($email))]
        );

        if (!$row || !password_verify($password, $row['password_hash'])) {
            return false;
        }

        // Second guard. AuthController redirects an unverified account to the
        // verify screen before reaching here; this makes sure no other caller
        // can hand out a session to one either. Both gates are governed by
        // the same switch, so the two can never disagree.
        if (Auth::verificationRequired() && $row['email_verified_at'] === null) {
            return false;
        }

        // A generated password stops working after its window. Enforced here
        // rather than only shown on screen, so an expired invitation cannot
        // be used however it is submitted.
        if (StaffInvite::isExpired($row)) {
            return false;
        }

        Session::set('user_id', (int) $row['id']);
        Session::set('role', $row['role']);
        session_regenerate_id(true);

        Database::run("UPDATE users SET last_login_at = NOW() WHERE id = ?", [$row['id']]);
        AuditLogger::log('login', 'users', (int) $row['id'], 'Signed in');

        self::$user = $row;
        return true;
    }

    /**
     * Drop the cached user row, so the next read comes from the database.
     *
     * Needed whenever something changes the row mid-request — a language
     * preference, say. Without it the page would go on rendering from the
     * copy read before the change.
     */
    public static function forget(): void
    {
        self::$user = null;
    }

    public static function logout(): void
    {
        if (self::check()) {
            AuditLogger::log('logout', 'users', self::id(), 'Signed out');
        }
        Session::destroy();
    }

    public static function check(): bool
    {
        return Session::has('user_id');
    }

    public static function id(): ?int
    {
        return Session::get('user_id');
    }

    public static function role(): ?string
    {
        // Read from the account, not from the session.
        //
        // The session's copy is written at login and never re-checked, so it
        // survives anything that changes afterwards: an admin demoted to
        // employee kept admin access until they happened to log out, and an
        // account archived or deactivated carried on working entirely.
        //
        // It also survives a database re-import, where the same id can belong
        // to a different person — which is how a stale tab ends up holding a
        // role that no longer matches the account it is signed in as.
        $u = self::user();
        if ($u === null) {
            return null;
        }

        // Kept in step so anything still reading the session directly sees
        // the truth too.
        if (($_SESSION['role'] ?? null) !== $u['role']) {
            Session::set('role', $u['role']);
        }

        return $u['role'];
    }

    /** The signed-in user's row, or null. Cached for the request. */
    public static function user(): ?array
    {
        if (!self::check()) return null;
        if (self::$user === null) {
            self::$user = Database::one(
                "SELECT * FROM users WHERE id = ? LIMIT 1", [self::id()]);

            if (!self::$user) {          // deleted mid-session
                Session::destroy();
                return null;
            }

            // Checked on every request, not only at login: an account
            // deactivated or archived while somebody is signed in used to go
            // on working until the tab was closed.
            //
            // Only an EXPLICIT deactivation counts. empty() treated a NULL
            // is_active — or a column an older database has not got — as
            // "deactivated", which signed a legitimate user out in the middle
            // of a request. The page then rendered with no user and no role,
            // which is how the navigation disappeared and the profile menu
            // was left hanging open.
            $inactive = array_key_exists('is_active', self::$user)
                     && self::$user['is_active'] !== null
                     && (int) self::$user['is_active'] === 0;
            $archived = array_key_exists('is_archived', self::$user)
                     && (int) self::$user['is_archived'] === 1;

            if ($inactive || $archived) {
                self::$user = null;
                Session::destroy();
                return null;
            }
        }
        return self::$user;
    }

    public static function barangayId(): ?int
    {
        $u = self::user();
        return $u && $u['barangay_id'] !== null ? (int) $u['barangay_id'] : null;
    }

    /**
     * The signed-in user's barangay, for the header. Cached for the request
     * so the layout does not re-query on every render, and kept here rather
     * than in the view so a view never touches the database.
     *
     * The cache is keyed by user id, not a bare flag: registration signs a
     * new account in part-way through a request, and a cache that ignored
     * that would show the previous user's barangay.
     */
    public static function barangayName(string $fallback = 'City-wide'): string
    {
        static $cache = [];

        $id = self::barangayId();
        if ($id === null) {
            return $fallback;
        }
        if (array_key_exists($id, $cache)) {
            return $cache[$id];
        }

        $found = Database::scalar("SELECT name FROM barangays WHERE id = ?", [$id]);
        return $cache[$id] = ($found ?: $fallback);
    }

    /** Initials for the header avatar, e.g. "JR". */
    public static function initials(): string
    {
        $u = self::user();
        if (!$u) return '';
        return mb_strtoupper(mb_substr($u['first_name'], 0, 1) . mb_substr($u['last_name'], 0, 1));
    }

    public static function firstName(): string
    {
        $u = self::user();
        return $u ? $u['first_name'] : '';
    }

    public static function fullName(): string
    {
        $u = self::user();
        if (!$u) return '';
        return trim($u['first_name'] . ' ' . $u['last_name']);
    }

    public static function is(string $role): bool
    {
        return self::role() === $role;
    }

    /** Where a role lands after login, and where a rejected route sends them. */
    public static function homeRoute(): string
    {
        return match (self::role()) {
            'client'     => 'client/home',
            'employee'   => 'employee/home',
            'admin'      => 'admin/home',
            'superadmin' => 'superadmin/home',
            default      => 'login',
        };
    }

    /**
     * Confidential categories (VAWC) are visible only to staff explicitly
     * granted the desk in employee_categories. Superadmin sees everything.
     */
    public static function canSeeConfidential(?int $categoryId = null): bool
    {
        // The Admin is the escalation point for raised cases, VAWC included,
        // so they read every desk in their own barangay.
        if (self::is('superadmin') || self::is('admin')) return true;
        if (!self::is('employee')) return false;

        if ($categoryId === null) {
            return (int) Database::scalar(
                "SELECT COUNT(*) FROM employee_categories ec
                 JOIN categories c ON c.id = ec.category_id
                 WHERE ec.user_id = ? AND c.is_confidential = 1",
                [self::id()]
            ) > 0;
        }

        return (int) Database::scalar(
            "SELECT COUNT(*) FROM employee_categories WHERE user_id = ? AND category_id = ?",
            [self::id(), $categoryId]
        ) > 0;
    }
}
