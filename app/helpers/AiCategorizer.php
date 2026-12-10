<?php
/**
 * AiCategorizer — a second opinion on which category a complaint belongs to.
 *
 * Deliberately narrow in what it is allowed to do:
 *
 *   It suggests. It never decides. The stored category is still whatever the
 *   keyword engine chose or a staff member confirmed, and ai_category_id sits
 *   in its own column beside auto_category_id so the two can be compared.
 *
 *   It never sees a VAWC complaint. If the local engine — keywords plus the
 *   consonant skeleton — recognises the case as VAWC, nothing is sent. Under
 *   RA 9262 those records carry a confidentiality duty, and the cheapest way
 *   to honour it is for the text never to leave the building. This makes the
 *   local VAWC keyword list a privacy control, not merely a routing one.
 *
 *   It fails quietly. No internet at the barangay hall, an expired key, a
 *   spent quota — every one of these ends with the engine's own answer and a
 *   line in ai_log. A complaint is never blocked because a third party is
 *   unavailable.
 *
 * The prompt asks for one of the barangay's own categories by id. Nothing
 * else is accepted: an id that is not on the list is treated as no answer,
 * because a model inventing a category is a worse outcome than no suggestion.
 */
class AiCategorizer
{
    /** Where the request goes. */
    private const ENDPOINT = 'https://api.openai.com/v1/chat/completions';

    /**
     * Overridden only by the test suite.
     *
     * Without this the only way to exercise the request, the parsing and the
     * failure paths is to call OpenAI and pay for it, which in practice means
     * they never get exercised at all.
     */
    private static ?string $endpointOverride = null;

    public static function useEndpoint(?string $url): void
    {
        self::$endpointOverride = $url;
    }

    private static function endpoint(): string
    {
        if (self::$endpointOverride !== null) {
            return self::$endpointOverride;
        }
        // Settable without editing code: providers move their URLs, and a
        // barangay should not need a developer when that happens.
        $configured = trim((string) (new Configuration())->get('ai', 'endpoint', ''));
        return $configured !== '' ? $configured : self::ENDPOINT;
    }

    /** Longest narration sent. Beyond this the extra text rarely changes the
     *  category and only adds cost and exposure. */
    private const MAX_CHARS = 1200;

    /**
     * Ask the model, if it is allowed and able to answer.
     *
     * @param  array  $engine  what Categorizer::categorize() returned
     * @return array{
     *     status: string, category_id: ?int, category: ?string,
     *     confidence: ?float, rationale: ?string, agreed: ?bool
     * }
     */
    public static function suggest(string $narration, array $engine, ?int $complaintId = null,
                                   bool $fresh = false): array
    {
        $started = microtime(true);
        $config  = new Configuration();
        $model   = trim((string) $config->get('ai', 'model', 'gpt-5.6-luna')) ?: 'gpt-5.6-luna';

        $none = fn(string $status, ?string $error = null) => self::record([
            'complaint_id' => $complaintId,
            'model'        => $model,
            'outcome'      => $status,
            'engine_category_id' => $engine['category_id'] ?? null,
            'error'        => $error,
            'ms'           => (int) ((microtime(true) - $started) * 1000),
        ]) + ['status' => $status, 'category_id' => null, 'category' => null,
              'confidence' => null, 'rationale' => null, 'agreed' => null,
              'assessment' => null];

        if ($config->get('ai', 'enabled', '0') !== '1') {
            return $none('disabled');
        }

        $key = trim((string) $config->get('ai', 'api_key', ''));
        if ($key === '') {
            return $none('disabled');
        }

        // The one thing that must never be sent.
        if (self::looksVawc($engine)) {
            return $none('skipped_vawc');
        }

        if (self::overMonthlyCap($config)) {
            return $none('disabled', 'Monthly cap reached');
        }

        $text = self::prepare($narration);
        if (mb_strlen($text) < 12) {
            return $none('disabled', 'Too short to classify');
        }

        $categories = self::categoryList();
        if (!$categories) {
            return $none('disabled', 'No categories to choose from');
        }

        // A repeat of a question already answered costs nothing to re-answer.
        // v2: the answer now carries the whole assessment, so replies cached
        // by the category-only prompt are not reused.
        $hash   = hash('sha256', 'v2|' . $text . '|' . implode(',', array_keys($categories)));
        $cached = Database::one(
            "SELECT * FROM ai_cache WHERE text_hash = ? AND model = ?", [$hash, $model]
        );

        // $fresh: the Superadmin's connection test must reach the provider,
        // or a stored answer would report a revoked key as working.
        if ($cached && !$fresh) {
            return self::finish($cached['category_id'], (float) $cached['confidence'],
                $cached['rationale'], $categories, $engine, $complaintId, $model,
                'cached', $started, (int) $cached['tokens_used'],
                json_decode((string) ($cached['payload'] ?? ''), true) ?: null);
        }

        $answer = self::ask($key, $model, $text, $categories,
                            (int) $config->get('ai', 'timeout', '8') ?: 8);

        if (!$answer['ok']) {
            return $none('failed', $answer['error']);
        }

        Database::run(
            "INSERT INTO ai_cache (text_hash, model, category_id, confidence, rationale, payload, tokens_used)
             VALUES (?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE category_id = VALUES(category_id)",
            [$hash, $model, $answer['category_id'], $answer['confidence'],
             $answer['rationale'],
             $answer['assessment'] ? json_encode($answer['assessment'], JSON_UNESCAPED_UNICODE) : null,
             $answer['tokens']]
        );

        return self::finish($answer['category_id'], $answer['confidence'], $answer['rationale'],
            $categories, $engine, $complaintId, $model, 'hit', $started, $answer['tokens'],
            $answer['assessment']);
    }

    /**
     * Ask about a case that already exists, and record the answer on it.
     *
     * Called after the complaint has been written, never before: a slow or
     * unreachable provider then costs a few seconds and nothing else. The
     * complaint is already safe on disk, and every failure path here ends in
     * the row being left exactly as the keyword engine set it.
     *
     * Only the ai_* columns are touched. The category the system acts on is
     * still category_id, which this never writes — the model suggests, staff
     * decide, and the two live in different columns precisely so the
     * analytics can compare them.
     */
    public static function attach(int $complaintId, string $narration, array $engine): array
    {
        try {
            $result = self::suggest($narration, $engine, $complaintId);
        } catch (Throwable $e) {
            // Never propagate: this runs inside filing.
            return ['status' => 'failed', 'category_id' => null, 'category' => null,
                    'confidence' => null, 'rationale' => null, 'agreed' => null,
                    'assessment' => null];
        }

        // 'disabled' means nobody asked for this; leave the row untouched so
        // the columns keep whatever a previous run recorded.
        if (($result['status'] ?? '') === 'disabled') {
            return $result;
        }

        // The column is an ENUM with its own smaller vocabulary, so the
        // outcome is translated rather than written through. An unmapped
        // value would be rejected outright or silently blanked, depending on
        // the server's strict mode — either way the row would be wrong.
        $status = match ($result['status'] ?? '') {
            'suggested', 'cached' => 'suggested',
            'skipped_vawc'        => 'skipped',
            default               => 'failed',   // failed, no_answer
        };

        try {
            Database::run(
                "UPDATE complaints
                    SET ai_category_id = ?, ai_confidence = ?, ai_rationale = ?,
                        ai_model = ?, ai_status = ?, ai_at = NOW()
                  WHERE id = ?",
                [
                    $result['category_id'],
                    $result['confidence'],
                    $result['rationale'],
                    trim((string) (new Configuration())->get('ai', 'model', '')) ?: null,
                    $status,
                    $complaintId,
                ]
            );
        } catch (Throwable $e) {
            // The suggestion is already in ai_log; losing the copy on the row
            // is not worth failing a filing over.
        }

        return $result;
    }

    /**
     * Has the local engine already called this VAWC?
     *
     * Checks the category's own confidentiality flag rather than its name, so
     * a second sensitive category added later is covered without anyone
     * having to remember this file.
     */
    private static function looksVawc(array $engine): bool
    {
        if (!empty($engine['confidential'])) {
            return true;
        }
        $id = $engine['category_id'] ?? null;
        if (!$id) {
            return false;
        }
        return (bool) Database::scalar(
            "SELECT is_confidential FROM categories WHERE id = ?", [$id]
        );
    }

    /**
     * Trim, cap, and remove the obvious identifiers.
     *
     * Not a guarantee of anonymity — a narration can identify someone without
     * naming them — but there is no reason to send a phone number or an email
     * address to a classifier that has no use for either.
     */
    private static function prepare(string $narration): string
    {
        $t = trim(preg_replace('/\s+/u', ' ', $narration) ?? '');

        $t = preg_replace('/\b09\d{9}\b/', '[numero]', $t) ?? $t;
        $t = preg_replace('/\b\+63\d{10}\b/', '[numero]', $t) ?? $t;
        $t = preg_replace('/[\w.+-]+@[\w.-]+\.\w+/', '[email]', $t) ?? $t;

        return mb_substr($t, 0, self::MAX_CHARS);
    }

    /** @return array<int, string> id => name */
    private static function categoryList(): array
    {
        $out = [];
        // Only the departments the barangay handles itself (migration 20).
        // Everything else is the City's, and the model answers 0 for it.
        try {
            $rows = Database::all(
                "SELECT id, name, department FROM categories
                  WHERE is_active = 1 AND is_confidential = 0 AND in_scope = 1
                  ORDER BY sort_order, name");
        } catch (Throwable $e) {
            $rows = Database::all(
                "SELECT id, name, department FROM categories
                  WHERE is_active = 1 AND is_confidential = 0
                  ORDER BY sort_order, name");
        }
        foreach ($rows as $c) {
            // Confidential categories are left off the list entirely: the
            // model is never asked to choose one, so it can never route a
            // case into somewhere its text should not have gone.
            $out[(int) $c['id']] = $c['name'] . ' — ' . $c['department'];
        }
        return $out;
    }

    /**
     * The call itself.
     *
     * @return array{ok: bool, category_id: ?int, confidence: ?float,
     *                rationale: ?string, tokens: ?int, error: ?string}
     */
    private static function ask(string $key, string $model, string $text,
                                array $categories, int $timeout): array
    {
        $classes = [];
        try {
            foreach (Database::all("SELECT category_id, name FROM case_classes WHERE is_active = 1
                                    ORDER BY sort_order, name") as $r) {
                $classes[(int) $r['category_id']][] = $r['name'];
            }
        } catch (Throwable $e) {
            // Before migration 20 there are no case types to offer.
        }

        $menu = '';
        foreach ($categories as $id => $label) {
            $menu .= "{$id}: {$label}";
            if (!empty($classes[$id])) {
                $menu .= "  (case types: " . implode('; ', $classes[$id]) . ")";
            }
            $menu .= "\n";
        }

        $system = "You assess barangay complaints in Dasmariñas, Cavite, Philippines.\n"
                . "The text is Tagalog, English or a mix, often informal and abbreviated.\n\n"
                . "1. Department: choose exactly one id from this list:\n{$menu}"
                . "Use 0 if the complaint belongs to none of them (it is then the City's).\n"
                . "2. case_class: the specific case, preferably one of that department's case types.\n"
                . "3. severity: Low, Moderate, High or Critical "
                . "(Critical = immediate danger to life or safety; High = violence, threats or loss of property; "
                . "Moderate = ongoing harm or dispute; Low = nuisance).\n"
                . "4. recommended_office: the barangay office or unit that should handle it, plus any that should assist.\n"
                . "5. fields: details stated in the text for the official complaint form. "
                . "Leave a field \"\" when the text does not say it; never guess names.\n\n"
                . "Reply with JSON only:\n"
                . "{\"category_id\": <id>, \"confidence\": <0-1>, \"reason\": \"<one short sentence, in Filipino>\", "
                . "\"case_class\": \"\", \"severity\": \"\", \"recommended_office\": \"\", "
                . "\"fields\": {\"respondent_name\": \"\", \"respondent_address\": \"\", \"witnesses\": \"\", "
                . "\"incident_date\": \"YYYY-MM-DD or empty\", \"incident_time\": \"HH:MM or empty\", "
                . "\"incident_location\": \"\", "
                . "\"statement\": \"<the facts as a clear, formal first-person statement in the complainant's language>\", "
                . "\"relief_sought\": \"<what the complainant is asking for>\"}}\n"
                . "Never invent a department id that is not listed.";

        $body = [
            'model'    => $model,
            'messages' => [
                ['role' => 'system', 'content' => $system],
                ['role' => 'user',   'content' => $text],
            ],
            'response_format' => ['type' => 'json_object'],
        ];

        // Reasoning models take a different shape of request.
        //
        // GPT-5 and later think before answering, and that thinking is billed
        // and counted against the output budget. Three things follow:
        //
        //   max_tokens is rejected; the parameter is max_completion_tokens.
        //   temperature is rejected unless it is 1.
        //   a small budget is spent entirely on reasoning and the reply comes
        //   back empty — which this class would report as an unreadable
        //   answer, giving no clue as to why.
        //
        // reasoning_effort 'none' is what keeps it cheap: picking one category
        // from a list does not need deliberation, and the budget then goes on
        // the answer instead of on thinking about it.
        if (self::isReasoningModel($model)) {
            $body['max_completion_tokens'] = 2000;
            $body['reasoning_effort']      = 'none';
        } else {
            // Deterministic: the same complaint should not get a different
            // category on a retry, and the cache assumes as much.
            $body['temperature'] = 0;
            $body['max_tokens']  = 900;
        }

        $payload = json_encode($body, JSON_UNESCAPED_UNICODE);

        [$raw, $code, $err] = self::post($payload, $key, $timeout);

        // One retry, without whatever the provider named as unsupported.
        //
        // Model families change which parameters they accept, and this system
        // will outlive the current list. Rather than guess forever, the
        // provider's own complaint is used: it names the parameter, and the
        // request goes again without it.
        if ($code === 400 && is_string($raw)) {
            $decoded = json_decode($raw, true);
            $param   = $decoded['error']['param'] ?? null;
            if ($param === null && preg_match("/[Uu]nsupported parameter: '([a-z_]+)'/", $raw, $m)) {
                $param = $m[1];
            }

            if ($param !== null && array_key_exists($param, $body)) {
                unset($body[$param]);
                // If the budget was the rejected parameter, it still needs one.
                if ($param === 'max_tokens' && !isset($body['max_completion_tokens'])) {
                    $body['max_completion_tokens'] = 2000;
                }
                [$raw, $code, $err] = self::post(
                    json_encode($body, JSON_UNESCAPED_UNICODE), $key, $timeout);
            }
        }

        if ($raw === false) {
            return self::failure($err ?: 'Connection failed');
        }
        if ($code !== 200) {
            $body = json_decode((string) $raw, true);
            return self::failure('HTTP ' . $code . ': '
                . ($body['error']['message'] ?? substr((string) $raw, 0, 120)));
        }

        $body    = json_decode((string) $raw, true);
        $content = $body['choices'][0]['message']['content'] ?? '';
        $parsed  = json_decode((string) $content, true);

        if (!is_array($parsed)) {
            return self::failure('Unreadable reply');
        }

        $id = (int) ($parsed['category_id'] ?? 0);

        // An id outside the list means the model invented one. Treated as no
        // answer rather than passed on — a wrong category with a confident
        // number beside it is worse than nothing.
        if ($id !== 0 && !isset($categories[$id])) {
            return self::failure('Model returned an unknown category id');
        }

        $confidence = (float) ($parsed['confidence'] ?? 0);
        $confidence = max(0.0, min(1.0, $confidence));

        return [
            'ok'          => true,
            'assessment'  => self::readAssessment($parsed, $id ?: null, $classes),
            'category_id' => $id ?: null,
            'confidence'  => $confidence,
            // 'reason' is what the prompt asks for; 'rationale' and
            // 'explanation' are what models commonly return instead. Taking
            // all three costs nothing and saves an empty panel.
            'rationale'   => mb_substr(trim((string) (
                                 $parsed['reason']
                                 ?? $parsed['rationale']
                                 ?? $parsed['explanation']
                                 ?? '')), 0, 400),
            'tokens'      => (int) ($body['usage']['total_tokens'] ?? 0),
            'error'       => null,
        ];
    }

    /**
     * Does this model think before it answers?
     *
     * Matched on the family prefix, not a list of names: models are released
     * far more often than this file will be edited, and a list would be out
     * of date within months. Anything past the GPT-4 generation is assumed to
     * reason — and where the assumption is wrong, the retry above corrects it
     * from the provider's own error.
     */
    private static function isReasoningModel(string $model): bool
    {
        // o1, o3, o4… and gpt-5, gpt-6 … gpt-10, whatever follows the number.
        return (bool) preg_match('/^(o\d|gpt-([5-9]|\d{2,}))/', strtolower(trim($model)));
    }

    /**
     * Send the request, by whichever means this PHP has.
     *
     * cURL where it exists, streams where it does not. A missing cURL
     * extension used to be a fatal error, and the place it surfaced was the
     * staff suggestion box on every keystroke — so a barangay whose PHP was
     * built without it would have had the filing form break, rather than
     * simply going without the second opinion.
     *
     * @return array{0: string|false, 1: int, 2: string}  body, HTTP code, error
     */
    private static function post(string $payload, string $key, int $timeout): array
    {
        $url     = self::endpoint();
        $headers = [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $key,
        ];

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $payload,
                CURLOPT_HTTPHEADER     => $headers,
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_CONNECTTIMEOUT => min(5, $timeout),
            ]);
            $raw  = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err  = curl_error($ch);
            curl_close($ch);
            return [$raw, $code, $err];
        }

        if (!ini_get('allow_url_fopen')) {
            return [false, 0, 'No cURL extension and allow_url_fopen is off'];
        }

        // ignore_errors so a 401 or 404 arrives as a body to read rather than
        // as no answer at all — the provider's message is the useful part.
        $context = stream_context_create(['http' => [
            'method'        => 'POST',
            'header'        => implode("\r\n", $headers),
            'content'       => $payload,
            'timeout'       => $timeout,
            'ignore_errors' => true,
        ]]);

        $raw  = @file_get_contents($url, false, $context);
        $code = 0;
        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
                $code = (int) $m[1];
            }
        }

        return [$raw, $code, $raw === false ? 'Connection failed' : ''];
    }

    private static function failure(string $error): array
    {
        return ['ok' => false, 'category_id' => null, 'confidence' => null,
                'rationale' => null, 'tokens' => null, 'error' => $error,
                'assessment' => null];
    }

    /**
     * The assessment part of the reply, cleaned.
     *
     * Every value is a string and trimmed; a severity outside the four is
     * dropped; a case type matching a listed one is given its listed spelling;
     * a date or time that does not parse is left blank for staff to fill.
     */
    private static function readAssessment(array $p, ?int $categoryId, array $classes): array
    {
        $str = fn($v, int $n = 255) => mb_substr(trim(is_scalar($v) ? (string) $v : ''), 0, $n);

        $class = $str($p['case_class'] ?? '', 80);
        foreach ($classes[$categoryId] ?? [] as $known) {
            if (mb_strtolower($known) === mb_strtolower($class)) { $class = $known; break; }
        }

        $severity = ucfirst(strtolower($str($p['severity'] ?? '', 20)));
        if (!in_array($severity, ['Low', 'Moderate', 'High', 'Critical'], true)) {
            $severity = '';
        }

        $in = is_array($p['fields'] ?? null) ? $p['fields'] : [];
        $fields = [];
        foreach (['respondent_name', 'respondent_address', 'witnesses', 'incident_date',
                  'incident_time', 'incident_location', 'statement', 'relief_sought'] as $k) {
            $fields[$k] = $str($in[$k] ?? '', in_array($k, ['statement', 'relief_sought'], true) ? 5000 : 255);
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fields['incident_date'])
            || !strtotime($fields['incident_date'])) {
            $fields['incident_date'] = '';
        }
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $fields['incident_time'])) {
            $fields['incident_time'] = '';
        }

        return [
            'category_id'        => $categoryId,
            'case_class'         => $class,
            'severity'           => $severity,
            'recommended_office' => $str($p['recommended_office'] ?? '', 160),
            'fields'             => $fields,
        ];
    }

    /** Shape the answer, log it, and say whether it agreed with the engine. */
    private static function finish(?int $categoryId, ?float $confidence, ?string $rationale,
                                   array $categories, array $engine, ?int $complaintId,
                                   string $model, string $outcome, float $started,
                                   ?int $tokens, ?array $assessment = null): array
    {
        $min = (float) (new Configuration())->get('ai', 'min_confidence', '0.55');

        // Below the threshold the suggestion is dropped rather than shown.
        // A hesitant guess presented next to a confident engine answer would
        // be noise a staff member has to dismiss on every case.
        if ($categoryId !== null && $confidence !== null && $confidence < $min) {
            $categoryId = null;
        }

        $agreed = $categoryId !== null && !empty($engine['category_id'])
            ? ((int) $engine['category_id'] === $categoryId)
            : null;

        self::record([
            'complaint_id'       => $complaintId,
            'model'              => $model,
            'outcome'            => $outcome,
            'engine_category_id' => $engine['category_id'] ?? null,
            'ai_category_id'     => $categoryId,
            'agreed'             => $agreed === null ? null : (int) $agreed,
            'confidence'         => $confidence,
            'tokens_used'        => $tokens,
            'ms'                 => (int) ((microtime(true) - $started) * 1000),
        ]);

        return [
            'status'      => $categoryId === null ? 'no_answer' : 'suggested',
            'category_id' => $categoryId,
            'category'    => $categoryId !== null
                ? explode(' — ', $categories[$categoryId])[0] : null,
            'confidence'  => $confidence,
            'rationale'   => $rationale,
            'agreed'      => $agreed,
            'assessment'  => $assessment,
        ];
    }

    /** Stop before the bill does. */
    private static function overMonthlyCap(Configuration $config): bool
    {
        $cap = (int) $config->get('ai', 'monthly_cap', '2000');
        if ($cap <= 0) {
            return false;                       // 0 means no cap
        }

        $used = (int) Database::scalar(
            "SELECT COUNT(*) FROM ai_log
              WHERE outcome = 'hit'
                AND created_at >= DATE_FORMAT(NOW(), '%Y-%m-01')"
        );
        return $used >= $cap;
    }

    private static function record(array $row): array
    {
        Database::run(
            "INSERT INTO ai_log
                (complaint_id, model, outcome, engine_category_id, ai_category_id,
                 agreed, confidence, tokens_used, ms, error)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $row['complaint_id'] ?? null,
                $row['model'],
                $row['outcome'],
                $row['engine_category_id'] ?? null,
                $row['ai_category_id'] ?? null,
                $row['agreed'] ?? null,
                $row['confidence'] ?? null,
                $row['tokens_used'] ?? null,
                $row['ms'] ?? null,
                $row['error'] ?? null,
            ]
        );
        return [];
    }

    /**
     * How the model has been doing — for the evaluation and the Superadmin.
     */
    public static function stats(int $days = 30): array
    {
        $rows = Database::all(
            "SELECT outcome, COUNT(*) AS n, SUM(tokens_used) AS tokens, AVG(ms) AS ms
             FROM ai_log
             WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
             GROUP BY outcome",
            [$days]
        );

        $out = ['hit' => 0, 'cached' => 0, 'skipped_vawc' => 0, 'disabled' => 0, 'failed' => 0];
        $tokens = 0; $msTotal = 0; $msRows = 0;

        foreach ($rows as $r) {
            $out[$r['outcome']] = (int) $r['n'];
            $tokens += (int) $r['tokens'];
            if ($r['ms'] !== null) { $msTotal += (float) $r['ms'] * (int) $r['n']; $msRows += (int) $r['n']; }
        }

        $compared = (int) Database::scalar(
            "SELECT COUNT(*) FROM ai_log
              WHERE agreed IS NOT NULL AND created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)",
            [$days]
        );
        $agreed = (int) Database::scalar(
            "SELECT COUNT(*) FROM ai_log
              WHERE agreed = 1 AND created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)",
            [$days]
        );

        return [
            'days'      => $days,
            'outcomes'  => $out,
            'tokens'    => $tokens,
            'avg_ms'    => $msRows ? (int) round($msTotal / $msRows) : 0,
            'compared'  => $compared,
            'agreed'    => $agreed,
            'agreement' => $compared ? round($agreed / $compared * 100, 1) : null,
        ];
    }
}
