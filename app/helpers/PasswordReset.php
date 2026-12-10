<?php
/**
 * PasswordReset — a six-digit code, emailed, then a new password.
 *
 * Deliberately does not tell the caller whether an email exists. Someone who
 * can type addresses into a reset form and watch the wording change has a
 * free membership check on every resident of the barangay, and for a system
 * holding complaints that is a real disclosure — knowing that a particular
 * neighbour has an account here is itself information.
 *
 * So request() returns the same thing either way, and the difference is only
 * whether a message was actually sent.
 */
class PasswordReset
{
    /** Short enough to matter, long enough to fetch a phone. */
    public const TTL_MINUTES = 15;

    /** Wrong guesses before the code dies. Six digits is a million to one,
     *  but five tries and a fresh code costs an attacker nothing to repeat,
     *  so the send limit below is what actually holds the line. */
    public const MAX_ATTEMPTS = 5;

    /** Codes per account per hour, however many times the form is submitted. */
    public const MAX_SENDS_PER_HOUR = 3;

    /**
     * Send a code, if the address belongs to someone.
     *
     * @return array{sent: bool, reason: ?string} — 'sent' is for the log, not
     *         for the screen; the screen says the same thing regardless.
     */
    public function request(string $email): array
    {
        $email = strtolower(trim($email));

        $user = Database::one(
            "SELECT id, first_name, email, is_archived FROM users WHERE email = ?",
            [$email]
        );

        if (!$user) {
            return ['sent' => false, 'reason' => 'no such account'];
        }
        if ($user['is_archived']) {
            // An archived account cannot sign in, so a working code would be
            // a dead end at best and a way back in at worst.
            return ['sent' => false, 'reason' => 'archived account'];
        }

        $recent = (int) Database::scalar(
            "SELECT COUNT(*) FROM email_verifications
              WHERE user_id = ? AND purpose = 'reset'
                AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)",
            [$user['id']]
        );
        if ($recent >= self::MAX_SENDS_PER_HOUR) {
            return ['sent' => false, 'reason' => 'rate limited'];
        }

        // Any earlier code is spent the moment a new one is asked for, so two
        // live codes never exist at once.
        Database::run(
            "UPDATE email_verifications SET consumed_at = NOW()
              WHERE user_id = ? AND purpose = 'reset' AND consumed_at IS NULL",
            [$user['id']]
        );

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        Database::run(
            "INSERT INTO email_verifications
                (user_id, code_hash, purpose, expires_at)
             VALUES (?, ?, 'reset', DATE_ADD(NOW(), INTERVAL ? MINUTE))",
            [$user['id'], password_hash($code, PASSWORD_DEFAULT), self::TTL_MINUTES]
        );

        $this->send($user['email'], $user['first_name'] ?: 'kaibigan', $code);

        // The code is deliberately absent from the audit trail: a log that
        // contains it is a second copy of the thing being protected.
        AuditLogger::log('password_reset_requested', 'users', (int) $user['id'],
            'Requested a password reset code');

        return ['sent' => true, 'reason' => null];
    }

    /**
     * Check a code without using it up yet — step 2 of the forgot-password
     * modal. A wrong guess still counts against MAX_ATTEMPTS.
     *
     * @return array{ok: bool, error: ?string, user_id: ?int, row_id: ?int}
     */
    public function verify(string $email, string $code): array
    {
        $email = strtolower(trim($email));
        $code  = preg_replace('/\D/', '', $code);

        // One message for every failure that is not a plain wrong digit, so
        // the form cannot be used to work out which addresses are real.
        $generic = 'Hindi tama o wala nang bisa ang code. Humiling po ng bago.';
        $fail    = fn(string $msg) => ['ok' => false, 'error' => $msg, 'user_id' => null, 'row_id' => null];

        if (strlen($code) !== 6) {
            return $fail('Ilagay ang 6-digit code na ipinadala sa inyong email.');
        }

        $user = Database::one("SELECT id, is_archived FROM users WHERE email = ?", [$email]);
        if (!$user || $user['is_archived']) {
            return $fail($generic);
        }

        $row = Database::one(
            "SELECT * FROM email_verifications
              WHERE user_id = ? AND purpose = 'reset' AND consumed_at IS NULL
              ORDER BY id DESC LIMIT 1",
            [$user['id']]
        );

        if (!$row || strtotime($row['expires_at']) < time()
            || (int) $row['attempts'] >= self::MAX_ATTEMPTS) {
            return $fail($generic);
        }

        if (!password_verify($code, $row['code_hash'])) {
            Database::run(
                "UPDATE email_verifications SET attempts = attempts + 1 WHERE id = ?",
                [$row['id']]
            );
            $left = self::MAX_ATTEMPTS - ((int) $row['attempts'] + 1);
            return $fail($left > 0 ? "Mali ang code. {$left} pang subok ang natitira." : $generic);
        }

        return ['ok' => true, 'error' => null, 'user_id' => (int) $user['id'], 'row_id' => (int) $row['id']];
    }

    /**
     * Set the new password for a code that verify() already accepted — step 3.
     * The code row is re-checked here (still unused, still in time, same
     * account), so a verified session cannot outlive its code.
     *
     * @return array{ok: bool, error: ?string}
     */
    public function setPassword(int $userId, int $rowId, string $password): array
    {
        $row = Database::one(
            "SELECT * FROM email_verifications
              WHERE id = ? AND user_id = ? AND purpose = 'reset' AND consumed_at IS NULL",
            [$rowId, $userId]
        );
        if (!$row || strtotime($row['expires_at']) < time()) {
            return ['ok' => false, 'error' => 'Nag-expire na ang code. Humiling po ng bago.'];
        }

        // The password rules are the account's, not this flow's, so they live
        // in one place and cannot diverge between reset and change-password.
        $problem = Auth::passwordProblem($password);
        if ($problem !== null) {
            // The code stays usable: the code was right, the password was not.
            return ['ok' => false, 'error' => $problem];
        }

        Database::run(
            "UPDATE users
                SET password_hash = ?, password_expires_at = NULL, must_change_password = 0
              WHERE id = ?",
            [password_hash($password, PASSWORD_DEFAULT), $userId]
        );
        Database::run("UPDATE email_verifications SET consumed_at = NOW() WHERE id = ?", [$rowId]);

        AuditLogger::log('password_reset', 'users', $userId, 'Password reset with an emailed code');

        return ['ok' => true, 'error' => null];
    }

    /**
     * Check a code and set the new password in one go (the no-JavaScript
     * reset page).
     *
     * @return array{ok: bool, error: ?string}
     */
    public function complete(string $email, string $code, string $password): array
    {
        $v = $this->verify($email, $code);
        if (!$v['ok']) {
            return ['ok' => false, 'error' => $v['error']];
        }
        return $this->setPassword($v['user_id'], $v['row_id'], $password);
    }

    /** The message itself. */
    private function send(string $email, string $name, string $code): void
    {
        $body = "Kumusta {$name},\n\n"
              . "May humiling na palitan ang password ng inyong BARCOM account.\n\n"
              . "Inyong code: {$code}\n\n"
              . "May bisa ito sa loob ng " . self::TTL_MINUTES . " minuto.\n\n"
              . "Kung hindi kayo ang humiling nito, huwag pansinin ang mensaheng ito — "
              . "hindi mababago ang inyong password hangga't hindi nagagamit ang code.";

        Mailer::send($email, 'BARCOM — code para sa pagpapalit ng password', $body);
    }
}
