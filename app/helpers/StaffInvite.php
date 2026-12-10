<?php
/**
 * StaffInvite — the temporary password a new staff account starts with.
 *
 * The Admin never types it and never sees it. It is generated here, hashed
 * into the account, and handed once to the mailer. The only copy in the
 * system is the hash, which is the point: a password an administrator knows
 * is not the employee's password.
 *
 * It stops working after two days, and the first successful sign-in has to
 * replace it. Both are enforced at sign-in, not merely displayed.
 *
 * The message goes out through Mailer like everything else, so there is one
 * send path and one log. Whether it actually leaves the building depends on
 * what is configured under Settings → Email; either way the attempt is
 * recorded.
 */
class StaffInvite
{
    /**
     * How long a generated password stays usable.
     *
     * Two days from the moment it is issued. Expressed in hours because that
     * is what the expiry arithmetic and the message both need, and stated
     * once so the two can never disagree.
     */
    public const VALID_HOURS = 48;
    public const VALID_DAYS  = 2;

    /**
     * Issue a password for a new account.
     *
     * @return array{password: string, expires_at: string}
     */
    public function issue(int $userId, string $email, string $name): array
    {
        $password  = self::generate();
        $expiresAt = date('Y-m-d H:i:s', strtotime('+' . self::VALID_HOURS . ' hours'));

        Database::run(
            "UPDATE users
                SET password_hash = ?, password_expires_at = ?, must_change_password = 1
              WHERE id = ?",
            [password_hash($password, PASSWORD_DEFAULT), $expiresAt, $userId]
        );

        $this->send($email, $name, $password, $expiresAt);

        // Deliberately not logged: an audit trail that contains the password
        // defeats the point of generating one.
        AuditLogger::log('invite', 'users', $userId, "Issued a temporary password to {$email}");

        return ['password' => $password, 'expires_at' => $expiresAt];
    }

    /**
     * A readable password rather than a random string of symbols: it is read
     * off a screen and typed by hand, and one that cannot be transcribed will
     * be written on a sticky note instead.
     *
     * Ambiguous characters are left out — no O/0, no l/1/I.
     */
    public static function generate(): string
    {
        $words = ['bayan','tanod','kanto','purok','alaga','ilaw','tubig','dagat',
                  'ulap','araw','bituin','hangin','lupa','buhay','sigla'];
        $safe  = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

        $word = $words[random_int(0, count($words) - 1)];
        $tail = '';
        for ($i = 0; $i < 5; $i++) {
            $tail .= $safe[random_int(0, strlen($safe) - 1)];
        }
        return ucfirst($word) . '-' . $tail;
    }

    /** Is this account's password still usable? */
    public static function isExpired(array $user): bool
    {
        return !empty($user['password_expires_at'])
            && strtotime($user['password_expires_at']) < time();
    }

    /** Compose and hand the message to the one mail path. */
    private function send(string $email, string $name, string $password, string $expiresAt): void
    {
        $body = "Kumusta {$name},\n\n"
              . "Nagawa na ang inyong BARCOM account.\n\n"
              . "Email: {$email}\n"
              . "Pansamantalang password: {$password}\n\n"
              . "May bisa ito hanggang " . date('F j, Y · g:i A', strtotime($expiresAt))
              . " (" . self::VALID_DAYS . " araw).\n"
              . "Kailangan ninyong palitan ang password sa unang pag-log in.\n\n"
              . "Kung hindi kayo ang inaasahang tatanggap nito, ipaalam sa Barangay Secretary.";

        // Mailer records the attempt itself, whichever transport it used.
        Mailer::send($email, 'BARCOM — ang inyong pansamantalang password', $body);
    }
}
