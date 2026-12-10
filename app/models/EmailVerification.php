<?php
/**
 * EmailVerification — issue and check the six-digit sign-up code.
 *
 * The code is hashed before storage, so the table never holds anything an
 * attacker could use directly. Three limits keep the endpoint from being
 * useful to guess against:
 *
 *   TTL_MINUTES      a code dies after ten minutes
 *   MAX_ATTEMPTS     five wrong guesses burn the code, forcing a resend
 *   RESEND_COOLDOWN  sixty seconds between sends
 *   MAX_SENDS        five codes per account, then support has to step in
 *
 * Six digits is a million possibilities; five guesses against a ten-minute
 * window is the part that makes that number mean something.
 */
class EmailVerification extends Model
{
    protected string $table = 'email_verifications';

    public const TTL_MINUTES    = 10;
    public const MAX_ATTEMPTS   = 5;
    public const RESEND_COOLDOWN = 60;   // seconds
    public const MAX_SENDS      = 5;

    /** The live, unconsumed code row for a user, if any. */
    public function pending(int $userId): ?array
    {
        return Database::one(
            "SELECT * FROM email_verifications
             WHERE user_id = ? AND purpose = 'signup' AND consumed_at IS NULL
             ORDER BY id DESC LIMIT 1",
            [$userId]
        );
    }

    /**
     * Create a code and email it.
     *
     * @return array{ok: bool, message: ?string, code: ?string}
     *         'code' is returned only so a DEBUG build can show it on screen
     *         when mail() fails; it is never returned once DEBUG is off.
     */
    public function issue(int $userId, string $email, string $firstName): array
    {
        $existing = $this->pending($userId);

        if ($existing) {
            $since = time() - strtotime($existing['last_sent_at']);
            if ($since < self::RESEND_COOLDOWN) {
                $wait = self::RESEND_COOLDOWN - $since;
                return ['ok' => false, 'message' => "Maghintay po ng {$wait} segundo bago mag-resend.", 'code' => null];
            }
            if ((int) $existing['sent_count'] >= self::MAX_SENDS) {
                return ['ok' => false,
                        'message' => 'Umabot na sa limitasyon ang pagpapadala. Makipag-ugnayan po sa barangay.',
                        'code' => null];
            }
        }

        // random_int is cryptographically secure; rand() would not be.
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $hash = password_hash($code, PASSWORD_DEFAULT);
        $expires = date('Y-m-d H:i:s', time() + self::TTL_MINUTES * 60);

        if ($existing) {
            // Reuse the row so sent_count keeps counting across resends.
            Database::run(
                "UPDATE email_verifications
                 SET code_hash = ?, expires_at = ?, attempts = 0,
                     sent_count = sent_count + 1, last_sent_at = NOW()
                 WHERE id = ?",
                [$hash, $expires, $existing['id']]
            );
        } else {
            $this->create([
                'user_id'    => $userId,
                'code_hash'  => $hash,
                'purpose'    => 'signup',
                'expires_at' => $expires,
            ]);
        }

        $result = Mailer::sendSignupCode($email, $firstName, $code);

        return [
            'ok'      => true,
            'message' => $result['sent'] ? null : $result['error'],
            // Only ever hand the code back for on-screen display in DEBUG.
            'code'    => (!$result['sent'] && DEBUG) ? $code : null,
        ];
    }

    /**
     * Check a submitted code.
     *
     * @return array{ok: bool, message: ?string}
     */
    public function verify(int $userId, string $submitted): array
    {
        $row = $this->pending($userId);
        if (!$row) {
            return ['ok' => false, 'message' => 'Walang aktibong code. Pindutin ang Resend.'];
        }

        if (strtotime($row['expires_at']) < time()) {
            return ['ok' => false, 'message' => 'Nag-expire na ang code. Pindutin ang Resend.'];
        }

        if ((int) $row['attempts'] >= self::MAX_ATTEMPTS) {
            return ['ok' => false, 'message' => 'Masyadong maraming maling subok. Pindutin ang Resend.'];
        }

        $submitted = preg_replace('/\D/', '', $submitted);

        if (!password_verify($submitted, $row['code_hash'])) {
            Database::run("UPDATE email_verifications SET attempts = attempts + 1 WHERE id = ?", [$row['id']]);
            $left = self::MAX_ATTEMPTS - ((int) $row['attempts'] + 1);
            return ['ok' => false,
                    'message' => $left > 0
                        ? "Mali ang code. {$left} subok na lang ang natitira."
                        : 'Mali ang code. Pindutin ang Resend para sa bago.'];
        }

        Database::run("UPDATE email_verifications SET consumed_at = NOW() WHERE id = ?", [$row['id']]);
        Database::run("UPDATE users SET email_verified_at = NOW() WHERE id = ?", [$userId]);

        return ['ok' => true, 'message' => null];
    }

    public function isVerified(int $userId): bool
    {
        return Database::scalar("SELECT email_verified_at FROM users WHERE id = ?", [$userId]) !== null;
    }
}
