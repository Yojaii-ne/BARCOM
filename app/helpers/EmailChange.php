<?php
/**
 * EmailChange — move a signed-in account to a new email address.
 *
 * The same shape as the forgot-password flow:
 *
 *   1 · current email + new email + confirm new email → a 6-digit code is
 *       sent to the NEW address (proving the person owns it);
 *   2 · the code is entered → the account's email is changed, and a notice
 *       goes to the OLD address so an unexpected change does not go unseen.
 *
 * The code lives in email_verifications (purpose 'email_change'); the new
 * address waits in the session, tied to that one code row, so the address
 * that gets saved is always the one the code was sent to.
 */
class EmailChange
{
    public const TTL_MINUTES        = 15;
    public const MAX_ATTEMPTS       = 5;
    public const MAX_SENDS_PER_HOUR = 3;

    private const SESSION = 'email_change';

    /** The reader's language, for messages written here. */
    private static function m(string $tl, string $en): string
    {
        return Lang::code() === 'en' ? $en : $tl;
    }

    /**
     * Step 1. Checks the three fields and sends the code to the new address.
     *
     * @return array{ok: bool, error?: string, field?: string, message?: string}
     */
    public static function request(array $user, string $current, string $new, string $confirm): array
    {
        $current = strtolower(trim($current));
        $new     = strtolower(trim($new));
        $confirm = strtolower(trim($confirm));
        $fail    = fn(string $field, string $tl, string $en) =>
                   ['ok' => false, 'field' => $field, 'error' => self::m($tl, $en)];

        if ($current === '' || $current !== strtolower((string) $user['email'])) {
            return $fail('current', 'Hindi tugma sa email ng inyong account ang inilagay na kasalukuyang email.',
                                    'That is not the email of your account.');
        }
        if (!filter_var($new, FILTER_VALIDATE_EMAIL) || strlen($new) > 160) {
            return $fail('new', 'Hindi wasto ang bagong email address.', 'The new email address is not valid.');
        }
        if ($new === $current) {
            return $fail('new', 'Pareho ito sa kasalukuyang email. Maglagay ng ibang email.',
                                'That is your current email. Enter a different one.');
        }
        if ($confirm !== $new) {
            return $fail('confirm', 'Hindi magkatugma ang bagong email at ang kumpirmasyon.',
                                    'The new email and its confirmation do not match.');
        }
        if (Database::scalar("SELECT id FROM users WHERE email = ? AND id <> ?", [$new, (int) $user['id']])) {
            return $fail('new', 'May ibang account na gumagamit ng email na ito.',
                                'Another account already uses this email.');
        }

        $recent = (int) Database::scalar(
            "SELECT COUNT(*) FROM email_verifications
              WHERE user_id = ? AND purpose = 'email_change'
                AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)", [(int) $user['id']]);
        if ($recent >= self::MAX_SENDS_PER_HOUR) {
            return $fail('', 'Masyadong maraming code na ang hiningi sa loob ng isang oras. Subukan muli mamaya.',
                             'Too many codes were requested within an hour. Please try again later.');
        }

        // One live code at a time.
        Database::run(
            "UPDATE email_verifications SET consumed_at = NOW()
              WHERE user_id = ? AND purpose = 'email_change' AND consumed_at IS NULL", [(int) $user['id']]);

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Database::run(
            "INSERT INTO email_verifications (user_id, code_hash, purpose, expires_at)
             VALUES (?, ?, 'email_change', DATE_ADD(NOW(), INTERVAL ? MINUTE))",
            [(int) $user['id'], password_hash($code, PASSWORD_DEFAULT), self::TTL_MINUTES]);
        $rowId = (int) Database::lastId();

        $name = $user['first_name'] ?: 'kaibigan';
        $sent = Mailer::send($new, APP_NAME . ' — code para sa pagpapalit ng email',
              "Kumusta {$name},\n\n"
            . "May humiling na gamitin ang email na ito para sa inyong BARCOM account.\n\n"
            . "Inyong code: {$code}\n\n"
            . "May bisa ito sa loob ng " . self::TTL_MINUTES . " minuto.\n\n"
            . "Kung hindi kayo ang humiling nito, huwag pansinin ang mensaheng ito.\n\n"
            . "— " . APP_NAME . "\n");
        if (empty($sent['sent']) && empty($sent['suppressed'])) {
            Database::run("UPDATE email_verifications SET consumed_at = NOW() WHERE id = ?", [$rowId]);
            return $fail('', 'Hindi naipadala ang code. Subukan po muli.', 'The code could not be sent. Please try again.');
        }

        Session::set(self::SESSION, ['row_id' => $rowId, 'email' => $new, 'at' => time()]);
        AuditLogger::log('email_change_requested', 'users', (int) $user['id'],
            'Requested an email change code');

        return ['ok' => true, 'message' => self::m(
            'Nagpadala kami ng 6-digit code sa ' . $new . '. Tingnan din po ang spam folder.',
            'We sent a 6-digit code to ' . $new . '. Please also check the spam folder.')];
    }

    /**
     * Step 2. A correct code changes the email.
     *
     * @return array{ok: bool, error?: string, restart?: bool, email?: string, message?: string}
     */
    public static function confirm(array $user, string $code): array
    {
        $code    = preg_replace('/\D/', '', $code);
        $pending = Session::get(self::SESSION);
        $restart = fn(string $tl, string $en) => ['ok' => false, 'restart' => true, 'error' => self::m($tl, $en)];

        if (!is_array($pending) || empty($pending['row_id'])) {
            return $restart('Walang nakabinbing pagpapalit ng email. Magsimula po muli.',
                            'There is no email change waiting. Please start again.');
        }
        if (strlen($code) !== 6) {
            return ['ok' => false, 'error' => self::m('Ilagay ang 6-digit code na ipinadala sa bagong email.',
                                                      'Enter the 6-digit code sent to the new email.')];
        }

        $row = Database::one(
            "SELECT * FROM email_verifications
              WHERE id = ? AND user_id = ? AND purpose = 'email_change' AND consumed_at IS NULL",
            [(int) $pending['row_id'], (int) $user['id']]);
        if (!$row || strtotime($row['expires_at']) < time() || (int) $row['attempts'] >= self::MAX_ATTEMPTS) {
            Session::forget(self::SESSION);
            return $restart('Nag-expire o wala nang bisa ang code. Humiling po ng bago.',
                            'The code has expired or is no longer valid. Please request a new one.');
        }

        if (!password_verify($code, $row['code_hash'])) {
            Database::run("UPDATE email_verifications SET attempts = attempts + 1 WHERE id = ?", [$row['id']]);
            $left = self::MAX_ATTEMPTS - ((int) $row['attempts'] + 1);
            if ($left <= 0) {
                Session::forget(self::SESSION);
                return $restart('Masyadong maraming maling subok. Humiling po ng bagong code.',
                                'Too many wrong attempts. Please request a new code.');
            }
            return ['ok' => false, 'error' => self::m("Mali ang code. {$left} pang subok ang natitira.",
                                                      "Wrong code. {$left} attempt(s) left.")];
        }

        $new = (string) $pending['email'];
        // Checked again: the address may have been taken since the code went out.
        if (Database::scalar("SELECT id FROM users WHERE email = ? AND id <> ?", [$new, (int) $user['id']])) {
            Session::forget(self::SESSION);
            return $restart('May ibang account na gumagamit ng email na ito.', 'Another account already uses this email.');
        }

        $old = (string) $user['email'];
        Database::run("UPDATE users SET email = ?, email_verified_at = NOW() WHERE id = ?", [$new, (int) $user['id']]);
        Database::run("UPDATE email_verifications SET consumed_at = NOW() WHERE id = ?", [$row['id']]);
        Session::forget(self::SESSION);
        AuditLogger::log('email_changed', 'users', (int) $user['id'], 'Email changed with an emailed code');

        // The old address hears about it, so a change nobody asked for is noticed.
        Mailer::send($old, APP_NAME . ' — napalitan ang email ng inyong account',
              "Kumusta " . ($user['first_name'] ?: 'kaibigan') . ",\n\n"
            . "Napalitan na ang email ng inyong BARCOM account. Ang bagong email ay: {$new}\n\n"
            . "Kung hindi kayo ang gumawa nito, makipag-ugnayan agad sa inyong barangay hall.\n\n"
            . "— " . APP_NAME . "\n");

        return ['ok' => true, 'email' => $new, 'message' => self::m(
            'Napalitan na ang email ng inyong account. Gamitin ang ' . $new . ' sa susunod na pag-log in.',
            'Your account email has been changed. Use ' . $new . ' the next time you log in.')];
    }
}
