<?php
/**
 * WebPush — phone notifications, without any third-party service.
 *
 * Standard Web Push, written with PHP's own OpenSSL (no Composer packages):
 *   - VAPID (RFC 8292): every message is signed with BARCOM's own key pair,
 *     made automatically the first time and kept in `configurations`;
 *   - message encryption (RFC 8291, "aes128gcm"): only the person's phone can
 *     read the text — the push service in between (Google, Apple, Mozilla)
 *     carries it sealed.
 *
 * Every in-app alert (Notification::push) is also sent to the person's
 * phones. Sending happens after the page has been delivered, so an action is
 * never slowed down by it, and a push service that is down only costs the
 * phone copy — the alert itself is already saved.
 *
 * Confidential cases (VAWC) never put details on a lock screen: the phone
 * gets a generic "you have a case update" message instead.
 */
class WebPush
{
    private const TTL     = 86400;          // keep trying for a day
    private const TIMEOUT = 5;               // seconds per push service call

    private static array $queue = [];
    private static bool $hooked = false;
    private static ?array $keys = null;

    // ── Keys ───────────────────────────────────────────────────────────

    public static function supported(): bool
    {
        return function_exists('openssl_pkey_new') && function_exists('openssl_pkey_derive')
            && function_exists('hash_hkdf') && (function_exists('curl_init') || ini_get('allow_url_fopen'));
    }

    /** ['public' => base64url(65 bytes), 'private' => PEM], made on first use. */
    public static function keys(): ?array
    {
        if (self::$keys !== null) return self::$keys;
        if (!self::supported()) return null;

        $rows = Database::all("SELECT config_key, config_value FROM configurations
                                WHERE config_group = 'push' AND config_key IN ('vapid_public','vapid_private')");
        $cfg  = array_column($rows, 'config_value', 'config_key');
        if (!empty($cfg['vapid_public']) && !empty($cfg['vapid_private'])) {
            return self::$keys = ['public' => $cfg['vapid_public'], 'private' => $cfg['vapid_private']];
        }

        $pair = self::newKeyPair();
        if (!$pair) return null;
        foreach (['vapid_public' => $pair['public_b64'], 'vapid_private' => $pair['pem']] as $k => $v) {
            // INSERT IGNORE: two first visitors at once keep the same pair.
            Database::run("INSERT IGNORE INTO configurations (config_group, config_key, config_value)
                           VALUES ('push', ?, ?)", [$k, $v]);
        }
        $rows = Database::all("SELECT config_key, config_value FROM configurations
                                WHERE config_group = 'push' AND config_key IN ('vapid_public','vapid_private')");
        $cfg  = array_column($rows, 'config_value', 'config_key');
        return self::$keys = ['public' => $cfg['vapid_public'], 'private' => $cfg['vapid_private']];
    }

    public static function publicKey(): ?string
    {
        return self::keys()['public'] ?? null;
    }

    /** A P-256 key pair: PEM private key, raw uncompressed public key. */
    private static function newKeyPair(): ?array
    {
        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        if (!$key) return null;
        openssl_pkey_export($key, $pem);
        $d   = openssl_pkey_get_details($key);
        $raw = "\x04" . str_pad($d['ec']['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['ec']['y'], 32, "\0", STR_PAD_LEFT);
        return ['key' => $key, 'pem' => $pem, 'public_raw' => $raw, 'public_b64' => self::b64($raw)];
    }

    // ── Subscriptions ──────────────────────────────────────────────────

    /** Save (or move to this account) one browser's subscription. */
    public static function subscribe(int $userId, array $sub, ?string $userAgent = null): bool
    {
        $endpoint = trim((string) ($sub['endpoint'] ?? ''));
        $p256dh   = trim((string) ($sub['keys']['p256dh'] ?? ''));
        $auth     = trim((string) ($sub['keys']['auth'] ?? ''));
        // https only — except a local test push server on this machine.
        if (!preg_match('#^https://[^\s]{10,690}$#', $endpoint)
            && !preg_match('#^http://(127\.0\.0\.1|localhost)(:\d+)?/#', $endpoint)
            || strlen(self::unb64($p256dh)) !== 65 || strlen(self::unb64($auth)) < 16) {
            return false;
        }
        Database::run(
            "INSERT INTO push_subscriptions (user_id, endpoint, endpoint_hash, p256dh, auth, user_agent)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), p256dh = VALUES(p256dh),
                                     auth = VALUES(auth), user_agent = VALUES(user_agent), fail_count = 0",
            [$userId, $endpoint, hash('sha256', $endpoint), $p256dh, $auth,
             $userAgent !== null ? mb_substr($userAgent, 0, 255) : null]);
        return true;
    }

    public static function unsubscribe(int $userId, string $endpoint): void
    {
        Database::run("DELETE FROM push_subscriptions WHERE user_id = ? AND endpoint_hash = ?",
                      [$userId, hash('sha256', trim($endpoint))]);
    }

    public static function countFor(int $userId): int
    {
        return (int) Database::scalar("SELECT COUNT(*) FROM push_subscriptions WHERE user_id = ?", [$userId]);
    }

    // ── Sending ────────────────────────────────────────────────────────

    /**
     * Queue the phone copy of an in-app alert. Sent after the response has
     * gone out (see flush()), so it never slows the action down.
     */
    public static function queueAlert(int $userId, string $title, string $body, ?int $complaintId): void
    {
        try {
            if (!self::supported()
                || !Database::scalar("SELECT 1 FROM push_subscriptions WHERE user_id = ? LIMIT 1", [$userId])) {
                return;
            }
        } catch (Throwable $e) {
            return;                              // table not created yet (migration 23)
        }
        self::$queue[] = [$userId, $title, $body, $complaintId];
        if (!self::$hooked) {
            self::$hooked = true;
            register_shutdown_function([self::class, 'flush']);
        }
    }

    /** Runs at the end of the request, after the page is delivered. */
    public static function flush(): void
    {
        if (!self::$queue) return;
        // Hand the page to the browser first; the pushes follow.
        if (function_exists('litespeed_finish_request')) {
            @litespeed_finish_request();
        } elseif (function_exists('fastcgi_finish_request')) {
            @fastcgi_finish_request();
        }
        $queue = self::$queue;
        self::$queue = [];
        foreach ($queue as [$userId, $title, $body, $complaintId]) {
            try {
                self::sendAlert($userId, $title, $body, $complaintId);
            } catch (Throwable $e) {
                // The alert is already saved in BARCOM; only the phone copy is lost.
            }
        }
    }

    /**
     * Send one alert to every phone of one person, in their language, with a
     * link to the case. Returns how many phones accepted it.
     */
    public static function sendAlert(int $userId, string $title, string $body, ?int $complaintId): int
    {
        $user = Database::one("SELECT id, role, language, is_archived FROM users WHERE id = ?", [$userId]);
        if (!$user || $user['is_archived']) return 0;
        $lang = ($user['language'] ?? 'fil') === 'en' ? 'en' : 'fil';

        $case = $complaintId
            ? Database::one("SELECT id, tracking_no, is_confidential FROM complaints WHERE id = ?", [$complaintId])
            : null;

        if ($case && (int) $case['is_confidential'] === 1) {
            // Nothing about a confidential case on a lock screen.
            $title = 'BARCOM';
            $body  = $lang === 'en' ? 'There is a new update on one of your cases. Open BARCOM to see it.'
                                    : 'May bagong update sa isa ninyong kaso. Buksan ang BARCOM para makita ito.';
        } else {
            $title = PageTranslator::lookup($title, $lang) ?? $title;
            $body  = PageTranslator::lookup($body, $lang) ?? $body;
            if ($case && !str_contains($title . ' ' . $body, (string) $case['tracking_no'])) {
                $body = trim($body . ' · ' . $case['tracking_no'], ' ·');
            }
        }

        $route = match ($user['role']) {
            'client' => $case ? 'client/complaint/' . (int) $case['id'] : 'client/notifications',
            default  => $case ? $user['role'] . '/case/' . (int) $case['id'] : $user['role'] . '/alerts',
        };

        return self::sendToUser($userId, [
            'title' => mb_substr($title, 0, 120),
            'body'  => mb_substr($body, 0, 240),
            'url'   => self::absolute(url($route)),
            'tag'   => $case ? 'barcom-case-' . (int) $case['id'] : 'barcom',
        ]);
    }

    /** Send a payload to every phone of a person; returns how many accepted. */
    public static function sendToUser(int $userId, array $payload): int
    {
        $ok = 0;
        foreach (Database::all("SELECT * FROM push_subscriptions WHERE user_id = ?", [$userId]) as $sub) {
            $status = self::send($sub, $payload);
            if ($status >= 200 && $status < 300) {
                $ok++;
                Database::run("UPDATE push_subscriptions SET fail_count = 0, last_sent_at = NOW() WHERE id = ?", [$sub['id']]);
            } elseif ($status === 404 || $status === 410) {
                // The phone unsubscribed or the app was removed: forget it.
                Database::run("DELETE FROM push_subscriptions WHERE id = ?", [$sub['id']]);
            } else {
                Database::run("UPDATE push_subscriptions SET fail_count = fail_count + 1 WHERE id = ?", [$sub['id']]);
                Database::run("DELETE FROM push_subscriptions WHERE id = ? AND fail_count >= 10", [$sub['id']]);
            }
        }
        return $ok;
    }

    /** One encrypted, signed message to one subscription. Returns the HTTP status (0 = no answer). */
    public static function send(array $sub, array $payload): int
    {
        $keys = self::keys();
        if (!$keys) return 0;

        $endpoint = (string) $sub['endpoint'];
        $body     = self::encrypt(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                                  self::unb64($sub['p256dh']), self::unb64($sub['auth']));
        if ($body === null) return 0;

        $parts = parse_url($endpoint);
        $aud   = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        $jwt   = self::vapidJwt($aud, $keys['private']);
        if ($jwt === null) return 0;

        $headers = [
            'Authorization: vapid t=' . $jwt . ', k=' . $keys['public'],
            'Content-Encoding: aes128gcm',
            'Content-Type: application/octet-stream',
            'Content-Length: ' . strlen($body),
            'TTL: ' . self::TTL,
            'Urgency: normal',
        ];

        if (function_exists('curl_init')) {
            $ch = curl_init($endpoint);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $body,
                CURLOPT_HTTPHEADER     => $headers,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => self::TIMEOUT,
                CURLOPT_CONNECTTIMEOUT => self::TIMEOUT,
            ]);
            curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            return $status;
        }

        $ctx = stream_context_create(['http' => [
            'method' => 'POST', 'header' => implode("\r\n", $headers), 'content' => $body,
            'timeout' => self::TIMEOUT, 'ignore_errors' => true,
        ]]);
        @file_get_contents($endpoint, false, $ctx);
        $line = $http_response_header[0] ?? '';
        return preg_match('#\s(\d{3})\s#', $line . ' ', $m) ? (int) $m[1] : 0;
    }

    // ── Crypto ─────────────────────────────────────────────────────────

    /** RFC 8291 / RFC 8188 "aes128gcm" body for one subscription. */
    public static function encrypt(string $plain, string $uaPublic, string $authSecret): ?string
    {
        if (strlen($uaPublic) !== 65 || $uaPublic[0] !== "\x04") return null;

        $eph = self::newKeyPair();                                   // this message's own key pair
        if (!$eph) return null;
        $uaKey = openssl_pkey_get_public(self::rawToPem($uaPublic));
        if (!$uaKey) return null;
        $shared = openssl_pkey_derive($uaKey, $eph['key'], 32);
        if ($shared === false || strlen($shared) !== 32) return null;

        $ikm   = hash_hkdf('sha256', $shared, 32, "WebPush: info\0" . $uaPublic . $eph['public_raw'], $authSecret);
        $salt  = random_bytes(16);
        $cek   = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);

        $tag    = '';
        $cipher = openssl_encrypt($plain . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        if ($cipher === false) return null;

        return $salt . pack('N', 4096) . chr(65) . $eph['public_raw'] . $cipher . $tag;
    }

    /** VAPID: an ES256-signed JWT naming the push service and BARCOM. */
    public static function vapidJwt(string $audience, string $privatePem): ?string
    {
        $subject = 'mailto:no-reply@' . preg_replace('/^www\./', '', (string) ($_SERVER['HTTP_HOST'] ?? 'barcom.local'));
        $from    = (string) (Database::scalar("SELECT config_value FROM configurations
                                                WHERE config_group = 'email' AND config_key = 'from_address'") ?: '');
        if (filter_var($from, FILTER_VALIDATE_EMAIL)) $subject = 'mailto:' . $from;

        $head   = self::b64(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $claims = self::b64(json_encode(['aud' => $audience, 'exp' => time() + 12 * 3600, 'sub' => $subject],
                                        JSON_UNESCAPED_SLASHES));
        $data   = $head . '.' . $claims;
        $key    = openssl_pkey_get_private($privatePem);
        if (!$key || !openssl_sign($data, $der, $key, OPENSSL_ALGO_SHA256)) return null;
        $raw = self::derToRaw($der);
        return $raw === null ? null : $data . '.' . self::b64($raw);
    }

    /** OpenSSL gives ECDSA signatures as DER; JWT wants r||s, 32 bytes each. */
    private static function derToRaw(string $der): ?string
    {
        $pos = 0;
        if (ord($der[$pos++]) !== 0x30) return null;
        $len = ord($der[$pos++]);
        if ($len & 0x80) $pos += $len & 0x7f;
        $out = '';
        for ($i = 0; $i < 2; $i++) {
            if (ord($der[$pos++]) !== 0x02) return null;
            $n   = ord($der[$pos++]);
            $int = substr($der, $pos, $n);
            $pos += $n;
            $int = ltrim($int, "\0");
            if (strlen($int) > 32) return null;
            $out .= str_pad($int, 32, "\0", STR_PAD_LEFT);
        }
        return $out;
    }

    /** A raw P-256 public key as a PEM that OpenSSL can load. */
    private static function rawToPem(string $raw): string
    {
        $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $raw;
        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    // ── Small helpers ──────────────────────────────────────────────────

    public static function b64(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    public static function unb64(string $s): string
    {
        $s = strtr(trim($s), '-_', '+/');
        return (string) base64_decode($s . str_repeat('=', (4 - strlen($s) % 4) % 4), true);
    }

    /** https://host/path for a link inside the app. */
    public static function absolute(string $path): string
    {
        if (preg_match('#^https?://#', $path)) return $path;
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
              || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
        $host  = preg_replace('/[^A-Za-z0-9.:\-]/', '', (string) ($_SERVER['HTTP_HOST'] ?? ''));
        if ($host === '') return $path;
        return ($https ? 'https' : 'http') . '://' . $host . '/' . ltrim($path, '/');
    }
}
