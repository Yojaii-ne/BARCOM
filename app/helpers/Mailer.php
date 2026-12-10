<?php
/**
 * Mailer — every message the system sends leaves through here.
 *
 * Three transports, tried in order of what is actually configured:
 *
 *   SMTP        when a host is set under Settings → Email. Spoken directly
 *               over a socket rather than through a library, because adding
 *               a dependency to a folder that gets copied into htdocs by hand
 *               is a liability the barangay would have to maintain.
 *   mail()      when no SMTP host is set. A default XAMPP install has no
 *               working sendmail, so this usually fails — which is fine,
 *               because it is recorded rather than silently lost.
 *   suppressed  when sending is switched off entirely. The message is still
 *               composed and logged, so the flow can be followed end to end
 *               on a machine with no internet.
 *
 * Every attempt is written to mail_log whichever path it took, so "was it
 * sent" is answerable after the fact instead of being a matter of belief.
 */
class Mailer
{
    /**
     * @return array{sent: bool, error: ?string}
     */
    /**
     * Can this system actually deliver a message right now?
     *
     * What decides whether sign-up verification is worth demanding: asking a
     * resident for a code that cannot be sent locks them out of their own
     * account.
     */
    public static function isConfigured(): bool
    {
        $config = new Configuration();

        if ($config->get('email', 'enabled', '1') === '0') {
            return false;
        }
        return trim((string) $config->get('email', 'smtp_host', '')) !== ''
            && trim((string) $config->get('email', 'smtp_user', '')) !== '';
    }

    public static function send(string $to, string $subject, string $body): array
    {
        $config = new Configuration();
        $from   = $config->get('email', 'from_address', 'no-reply@barcom.local');
        $host   = trim((string) $config->get('email', 'smtp_host', ''));
        $user   = trim((string) $config->get('email', 'smtp_user', ''));
        $enabled = $config->get('email', 'enabled', '1') !== '0';

        // A host with no account behind it is a default, not a configuration.
        // The seed ships smtp.gmail.com so the field is not blank, and
        // dialling that with no credentials would stall every invite for the
        // connect timeout before failing anyway.
        if ($user === '') {
            $host = '';
        }

        if (!$enabled) {
            self::log($to, $subject, $body, 'suppressed',
                      'Sending is switched off under Settings → Email.');
            return ['sent' => false, 'error' => null, 'suppressed' => true];
        }

        // PHPMailer when it is installed, the built-in socket client when it
        // is not. The same settings drive both, so a deployment without a
        // vendor folder still sends rather than silently doing nothing.
        [$sent, $error] = $host !== ''
            ? (self::hasPhpMailer()
                ? self::viaPhpMailer($config, $host, $from, $to, $subject, $body)
                : self::viaSmtp($config, $host, $from, $to, $subject, $body))
            : self::viaMailFunction($from, $to, $subject, $body);

        self::log($to, $subject, $body, $sent ? 'sent' : 'failed', $error);

        return ['sent' => $sent, 'error' => $sent ? null : $error, 'suppressed' => false];
    }

    /** Is the Composer package present? */
    private static function hasPhpMailer(): bool
    {
        if (class_exists(\PHPMailer\PHPMailer\PHPMailer::class)) {
            return true;
        }

        $autoload = APP_ROOT . '/vendor/autoload.php';
        if (is_file($autoload)) {
            require_once $autoload;
            return class_exists(\PHPMailer\PHPMailer\PHPMailer::class);
        }
        return false;
    }

    /**
     * Send through PHPMailer.
     *
     * Preferred where available: it handles the encodings, the header folding
     * and the provider quirks that a hand-rolled client gets subtly wrong —
     * a subject with a ñ in it, for one, which this system will have.
     *
     * @return array{0: bool, 1: ?string}
     */
    private static function viaPhpMailer(Configuration $config, string $host, string $from,
                                         string $to, string $subject, string $body): array
    {
        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);

        try {
            $mail->isSMTP();
            $mail->Host    = $host;
            $mail->Port    = (int) $config->get('email', 'smtp_port', '587') ?: 587;
            $mail->CharSet = \PHPMailer\PHPMailer\PHPMailer::CHARSET_UTF8;

            $user = trim((string) $config->get('email', 'smtp_user', ''));
            if ($user !== '') {
                $mail->SMTPAuth = true;
                $mail->Username = $user;
                $mail->Password = (string) $config->get('email', 'smtp_pass', '');
            }

            $secure = strtolower(trim((string) $config->get('email', 'smtp_secure', 'tls')));
            if ($secure === 'ssl' || $mail->Port === 465) {
                $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
            } elseif ($secure === 'none') {
                $mail->SMTPSecure = false;
                $mail->SMTPAutoTLS = false;
            } else {
                $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            }

            // Shared hosting is slow to answer; the default 300s would hang a
            // page load far longer than anyone will wait.
            $mail->Timeout = 20;

            $mail->setFrom($from, APP_NAME);
            $mail->addAddress($to);
            $mail->Subject = $subject;
            $mail->Body    = $body;
            $mail->isHTML(false);

            $mail->send();
            return [true, null];
        } catch (\Throwable $e) {
            // ErrorInfo says more than the exception message on SMTP failures.
            return [false, $mail->ErrorInfo ?: $e->getMessage()];
        }
    }

    /** PHP's mail(), which on a stock XAMPP has nothing behind it. */
    private static function viaMailFunction(string $from, string $to,
                                            string $subject, string $body): array
    {
        $headers = implode("\r\n", [
            'From: ' . APP_NAME . ' <' . $from . '>',
            'Reply-To: ' . $from,
            'Content-Type: text/plain; charset=UTF-8',
            'X-Mailer: BARCOM',
        ]);

        $error = null;
        $sent  = false;

        // mail() emits a warning rather than throwing when sendmail is absent.
        set_error_handler(function ($no, $str) use (&$error) {
            $error = $str;
            return true;
        });
        try {
            $sent = mail($to, $subject, $body, $headers);
        } catch (Throwable $e) {
            $error = $e->getMessage();
        } finally {
            restore_error_handler();
        }

        if (!$sent && $error === null) {
            $error = 'mail() returned false — no MTA configured.';
        }
        return [$sent, $error];
    }

    /**
     * Speak SMTP over a socket.
     *
     * Deliberately minimal: EHLO, optional STARTTLS, optional AUTH LOGIN,
     * then the message. Enough for the providers a barangay would actually
     * use, and small enough to read in one sitting.
     *
     * @return array{0: bool, 1: ?string}
     */
    private static function viaSmtp(Configuration $config, string $host, string $from,
                                    string $to, string $subject, string $body): array
    {
        $port = (int) $config->get('email', 'smtp_port', '587') ?: 587;
        $user = trim((string) $config->get('email', 'smtp_user', ''));
        $pass = (string) $config->get('email', 'smtp_pass', '');
        $secure = strtolower(trim((string) $config->get('email', 'smtp_secure', 'tls')));

        // Port 465 is TLS from the first byte; 587 negotiates with STARTTLS.
        $transport = $secure === 'ssl' || $port === 465 ? 'ssl://' : '';

        $socket = @stream_socket_client(
            $transport . $host . ':' . $port, $errNo, $errStr, 15,
            STREAM_CLIENT_CONNECT
        );
        if (!$socket) {
            return [false, "Cannot reach {$host}:{$port} — {$errStr}"];
        }
        stream_set_timeout($socket, 15);

        $error = null;
        $say = function (string $line, array $expect) use ($socket, &$error): bool {
            if ($error !== null) return false;
            if ($line !== '') fwrite($socket, $line . "\r\n");

            // A multi-line reply marks every line but the last with a dash.
            $reply = '';
            while (($read = fgets($socket, 2048)) !== false) {
                $reply .= $read;
                if (strlen($read) < 4 || $read[3] !== '-') break;
            }
            $code = (int) substr(trim($reply), 0, 3);
            if (!in_array($code, $expect, true)) {
                $error = 'SMTP said: ' . trim($reply);
                return false;
            }
            return true;
        };

        $helo = 'barcom.local';
        $ok = $say('', [220])
           && $say('EHLO ' . $helo, [250]);

        if ($ok && $transport === '' && $secure !== 'none') {
            // TLS was asked for, so its absence is a failure rather than
            // something to quietly work around. Carrying on unencrypted would
            // put the SMTP password on the wire in clear — the earlier
            // best-effort downgrade did exactly that. A barangay that really
            // has a plaintext relay on its own network sets Encryption to
            // "none" and says so deliberately.
            if (!$say('STARTTLS', [220])) {
                fclose($socket);
                return [false, 'The server does not offer STARTTLS. Set Encryption '
                             . 'to "none" only if this is a mail server on your own network.'];
            }
            if (!@stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                fclose($socket);
                return [false, 'TLS negotiation failed.'];
            }
            $ok = $say('EHLO ' . $helo, [250]);
        }

        if ($ok && $user !== '') {
            $ok = $say('AUTH LOGIN', [334])
               && $say(base64_encode($user), [334])
               && $say(base64_encode($pass), [235]);
        }

        if ($ok) {
            $message = 'From: ' . APP_NAME . ' <' . $from . ">\r\n"
                     . 'To: ' . $to . "\r\n"
                     . 'Subject: ' . $subject . "\r\n"
                     . "MIME-Version: 1.0\r\n"
                     . "Content-Type: text/plain; charset=UTF-8\r\n"
                     . "X-Mailer: BARCOM\r\n\r\n"
                     // A lone dot on its own line ends the message, so any
                     // line that starts with one is doubled.
                     . preg_replace('/^\./m', '..', str_replace("\n", "\r\n", $body));

            $ok = $say('MAIL FROM:<' . $from . '>', [250])
               && $say('RCPT TO:<' . $to . '>', [250, 251])
               && $say('DATA', [354])
               && $say($message . "\r\n.", [250]);
        }

        if ($ok) $say('QUIT', [221, 250]);
        fclose($socket);

        return [$ok && $error === null, $error];
    }

    private static function log(string $to, string $subject, string $body,
                                string $status, ?string $error): void
    {
        try {
            Database::run(
                "INSERT INTO mail_log (to_email, subject, body, status, error)
                 VALUES (?, ?, ?, ?, ?)",
                [$to, $subject, $body, $status, $error !== null ? substr($error, 0, 255) : null]
            );
        } catch (Throwable $e) {
            // Logging must never break the request it is recording.
            if (DEBUG) error_log('mail_log write failed: ' . $e->getMessage());
        }
    }

    /** The sign-up code email. Plain text, short, no links to phish. */
    /** The verify screen, as a full address, with the email filled in. */
    private static function verifyLink(string $email): ?string
    {
        $host = preg_replace('/[^A-Za-z0-9.:\-]/', '', (string) ($_SERVER['HTTP_HOST'] ?? ''));
        if ($host === '') return null;
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
              || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
              || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
        $path = url('verify');
        return ($https ? 'https' : 'http') . '://' . $host . $path
             . (str_contains($path, '?') ? '&' : '?') . 'email=' . rawurlencode($email);
    }

    public static function sendSignupCode(string $to, string $firstName, string $code): array
    {
        $subject = APP_NAME . ' — ang inyong verification code';
        $body = "Magandang araw, {$firstName}!\n\n"
              . "Ito ang inyong BARCOM verification code:\n\n"
              . "        {$code}\n\n"
              . "Mag-e-expire ito sa loob ng " . EmailVerification::TTL_MINUTES . " minuto.\n\n"
              . (($link = self::verifyLink($to)) ? "Ilagay ang code dito:\n{$link}\n\n" : '')
              . "Kung hindi kayo ang gumawa ng account na ito, huwag pansinin ang mensaheng ito.\n\n"
              . "— " . APP_NAME . " (" . APP_TAGLINE . ")\n";

        return self::send($to, $subject, $body);
    }
}
