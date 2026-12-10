<?php
/**
 * Categorizer — server-side port of categorize() from keywords.js.
 *
 * The prototype ran this in the browser so the resident could see a live
 * suggestion while typing. Here it is authoritative: the client may preview,
 * but the stored category_id and severity are this class's decision.
 *
 * THE DECISION ORDER MATTERS — DO NOT REORDER
 *   1. score every category   (weak/ambiguous words count 1, not their tier)
 *   2. drop categories that matched ONLY weak words
 *   3. VAWC override, but only on a distinct non-subject VAWC keyword
 *   4. always_high / auto_low / HIGH / MEDIUM / LOW
 *   5. inquiry phrasing demotes MEDIUM to LOW when nothing urgent matched
 *   6. no match at all -> Uncategorized, routed to Admin for manual review
 *
 * Severity, priority and the matched-keyword breakdown are STAFF-ONLY.
 * Never put them in a client-facing payload; use forClient() for that.
 */
class Categorizer
{
    public const WEIGHTS = ['VAWC' => 100, 'HIGH' => 10, 'MEDIUM' => 5, 'LOW' => 1];

    /** Filipino affixes, so "makalat" still matches the keyword "kalat". */
    private const PREFIX = '(?:ma|na|pa|ka|nag|mag|pag|nakaka|napaka|pina|sina|ipa|i)?';
    private const SUFFIX = '(?:ng|n|s|an|in|han|hin)?';

    private const INQUIRY = '/(magtatanong|nagtatanong|magtanong|tatanong|kung paano|paano po|pwede po bang|nagpapaalam|inquire|just asking|clarification lang|tanong lang)/u';

    /** Low-information words that appear in almost every narration. */
    private const WEAK = [
        'kapitbahay','neighbor','minor','maliit','simple','simpleng','small','small issue','maliit na issue',
        'report','request','inquiry','tanong','linaw','follow-up','feedback','suggestion','question','clarification',
        'information','registration','application','schedule','moderate','medium','frequent','repeated','recurring',
        'regular','routine','staff','employee','officer','attendant','complaint','reklamo','sira','damage','delay',
        'delayed','lacking','insufficient','paalala','reminder','concern','minor inconvenience','assistance request',
    ];

    /**
     * Whether the skeleton fallback is allowed.
     *
     * On by default. Turned off only to compare engines — the AI evaluation
     * needs a run with it disabled to show what the exact matcher alone can
     * do.
     */
    private static bool $fuzzy = true;

    private static ?array $dictionary = null;
    private static ?array $ambiguous  = null;
    private static array  $rxCache    = [];

    /** Turn the skeleton fallback on or off. Returns the previous setting. */
    public static function setFuzzy(bool $on): bool
    {
        $was = self::$fuzzy;
        self::$fuzzy = $on;
        return $was;
    }

    // ── Dictionary loading ─────────────────────────────────────────────────

    /**
     * Load categories and their keywords from the database, shaped the same
     * way the JS DICTIONARY was. Only active rows count.
     */
    private static function dictionary(): array
    {
        if (self::$dictionary !== null) {
            return self::$dictionary;
        }

        $cats = Database::all(
            "SELECT id, name, full_name, department, is_confidential, always_high, auto_low, allows_high
             FROM categories WHERE is_active = 1 ORDER BY sort_order, id"
        );

        $dict = [];
        foreach ($cats as $c) {
            $dict[$c['id']] = [
                'id'           => (int) $c['id'],
                'name'         => $c['name'],
                'full'         => $c['full_name'],
                'dept'         => $c['department'],
                'confidential' => (bool) $c['is_confidential'],
                'alwaysHigh'   => (bool) $c['always_high'],
                'autoLow'      => (bool) $c['auto_low'],
                'noHigh'       => !$c['allows_high'],
                'LOW' => [], 'MEDIUM' => [], 'HIGH' => [], 'subjects' => [],
            ];
        }

        $rows = Database::all(
            "SELECT category_id, tier, keyword, is_subject
             FROM category_keywords WHERE active = 1"
        );
        foreach ($rows as $r) {
            $cid = (int) $r['category_id'];
            if (!isset($dict[$cid])) continue;
            $dict[$cid][$r['tier']][] = $r['keyword'];
            if ($r['is_subject']) {
                $dict[$cid]['subjects'][] = $r['keyword'];
            }
        }

        self::$dictionary = array_values($dict);
        return self::$dictionary;
    }

    /**
     * A keyword living in more than one category is weak evidence: it must
     * never outweigh a word unique to a single category.
     */
    private static function ambiguous(): array
    {
        if (self::$ambiguous !== null) {
            return self::$ambiguous;
        }
        $seen = [];
        $amb  = [];
        foreach (self::dictionary() as $c) {
            $all = array_unique(array_merge($c['LOW'], $c['MEDIUM'], $c['HIGH'], $c['subjects']));
            foreach ($all as $w) {
                if (isset($seen[$w])) $amb[$w] = true;
                $seen[$w] = true;
            }
        }
        self::$ambiguous = $amb;
        return $amb;
    }

    // ── Matching ───────────────────────────────────────────────────────────

    /**
     * Word-boundary match, not raw substring — otherwise "ina" and "anak"
     * match inside "sinabi" / "pananakit" and hijack the category.
     */
    private static function matcher(string $word): string
    {
        if (isset(self::$rxCache[$word])) {
            return self::$rxCache[$word];
        }
        $esc = preg_quote($word, '/');

        if (strpos($word, ' ') !== false) {
            // A phrase is matched as written; affixes attach to single roots.
            $body = $esc;
        } else {
            $body = self::PREFIX . $esc . self::SUFFIX;

            // Filipino infixes -in- and -um-, which sit INSIDE the root after
            // its first consonant: suntok -> sinuntok, bugbog -> binugbog,
            // tapon -> tinapon, kain -> kumain.
            //
            // Prefix and suffix stripping cannot reach these, because the root
            // is no longer contiguous — "sinuntok" does not contain the
            // letters "suntok" in order. That single gap meant a complaint
            // saying "sinuntok po ako" matched nothing at all, and a report of
            // being punched was filed as uncategorized.
            if (preg_match('/^([bckdfgjlmnpqrstvwxyz])(.+)$/iu', $word, $m)) {
                $infixed = preg_quote($m[1], '/') . '(?:in|um)' . preg_quote($m[2], '/');
                $body    = '(?:' . $body . '|' . self::PREFIX . $infixed . self::SUFFIX . ')';
            }
        }

        $rx = '/(^|[^\p{L}\p{N}])' . $body . '($|[^\p{L}\p{N}])/u';
        self::$rxCache[$word] = $rx;
        return $rx;
    }

    /**
     * Which of these words appear in the text.
     *
     * Two passes. The exact matcher first, because it is precise and cheap.
     * Only if it finds nothing at all does the consonant skeleton get a turn
     * — older residents and anyone raised on SMS write "aswa ko bnugbog ako",
     * which the exact matcher cannot see.
     *
     * The fallback is deliberately all-or-nothing rather than per-word: a
     * narration that already matched something is being read correctly, and
     * letting fuzzy matches join real ones there would only add noise to a
     * decision that was already sound.
     */
    private static function hits(string $text, array $words): array
    {
        $found = [];
        foreach ($words as $w) {
            if (mb_strlen($w) < 3) continue;
            if (preg_match(self::matcher($w), $text)) {
                $found[] = $w;
            }
        }

        if ($found || !self::$fuzzy) {
            return $found;
        }

        foreach ($words as $w) {
            if (mb_strlen($w) < 4) continue;      // too short to skeletonise
            if (Skeleton::textMatches($text, $w)) {
                $found[] = $w;
            }
        }
        return $found;
    }

    /**
     * "maliit na lubak" (LOW) already accounts for "lubak" (MEDIUM) — drop the
     * word the longer matched phrase contains, so the specific phrase decides.
     */
    private static function subsume(array $longer, array $shorter): array
    {
        return array_values(array_filter($shorter, function ($s) use ($longer) {
            foreach ($longer as $l) {
                if ($l !== $s && strpos($l, $s) !== false) return false;
            }
            return true;
        }));
    }

    private static function weigh(array $words, int $tierWeight): int
    {
        $amb   = self::ambiguous();
        $weak  = array_flip(self::WEAK);
        $total = 0;
        foreach ($words as $w) {
            $total += (isset($weak[$w]) || isset($amb[$w])) ? 1 : $tierWeight;
        }
        return $total;
    }

    /** A category built only from weak words is not evidence of anything. */
    private static function hasRealEvidence(array $s): bool
    {
        $weak = array_flip(self::WEAK);
        foreach (array_merge($s['high'], $s['medium'], $s['low']) as $w) {
            if (!isset($weak[$w])) return true;
        }
        return false;
    }

    // ── The engine ─────────────────────────────────────────────────────────

    /**
     * @return array|null Null when the narration is too short to judge.
     */
    public static function categorize(?string $narration): ?array
    {
        $text = mb_strtolower((string) $narration);
        if (mb_strlen(preg_replace('/\s/u', '', $text)) < 4) {
            return null;
        }

        // 1 — score every category.
        //
        // Scored twice when needed. The first pass is exact matching only.
        // The consonant-skeleton fallback runs afterwards, and ONLY if the
        // exact pass found nothing anywhere.
        //
        // It used to be decided per category, which is what made the whole
        // engine unreliable: a category with no exact hit reached for the
        // skeleton matcher even when other categories had matched properly,
        // so "kalsada, maraming lubak at delikado" produced fuzzy hits for
        // "rioting", "pagtalikod" and "drainage" — none of them in the text —
        // and VAWC won on its 100-per-keyword weight. A complaint about a
        // pothole was filed as a domestic abuse case, marked confidential,
        // and hidden from every staff member without that desk.
        //
        // The intent was always all-or-nothing. It is now enforced across the
        // whole narration rather than one category at a time.
        $scored = self::scoreAll($text, false);
        $usedFuzzy = false;
        if (!$scored && self::$fuzzy) {
            $scored = self::scoreAll($text, true);
            $usedFuzzy = (bool) $scored;
        }

        // 2 — drop categories that matched only weak words
        $scored = array_values(array_filter($scored, [self::class, 'hasRealEvidence']));

        if (!$scored) {
            return self::uncategorized();
        }

        return self::decide($text, $scored, $usedFuzzy);
    }

    /**
     * Score every category against the narration.
     *
     * @param bool $fuzzy allow the consonant-skeleton fallback
     */
    private static function scoreAll(string $text, bool $fuzzy): array
    {
        $was = self::$fuzzy;
        self::$fuzzy = $fuzzy;

        $scored = [];
        foreach (self::dictionary() as $cat) {
            $h = self::hits($text, $cat['HIGH']);
            $m = self::hits($text, $cat['MEDIUM']);
            $l = self::hits($text, $cat['LOW']);

            $all = array_merge($h, $m, $l);
            $h = self::subsume($all, $h);
            $m = self::subsume($all, $m);
            $l = self::subsume($all, $l);

            $matches = count($h) + count($m) + count($l);
            if ($matches === 0) continue;

            $perKeyword = (!empty($cat['confidential'])) ? self::WEIGHTS['VAWC'] : self::WEIGHTS['HIGH'];
            $score = self::weigh($h, $perKeyword)
                   + self::weigh($m, self::WEIGHTS['MEDIUM'])
                   + self::weigh($l, self::WEIGHTS['LOW']);

            $scored[] = [
                'cat' => $cat, 'high' => $h, 'medium' => $m, 'low' => $l,
                'score' => $score, 'matches' => $matches,
            ];
        }

        self::$fuzzy = $was;
        return $scored;
    }

    /** Pick a winner from the scored categories, and shape the result. */
    private static function decide(string $text, array $scored, bool $fuzzy = false): ?array
    {
        // 3 — VAWC override, but only on a distinct non-subject VAWC keyword.
        //     Words VAWC shares with another category ("harassment", "threat",
        //     "abuse"...) must not lock an ordinary complaint as confidential.
        $vawc = null;
        foreach ($scored as $s) {
            if (!empty($s['cat']['confidential'])) { $vawc = $s; break; }
        }

        $vawcTriggers = false;
        if ($vawc && $vawc['high']) {
            $elsewhere = [];
            foreach (self::dictionary() as $cc) {
                if (!empty($cc['confidential'])) continue;
                foreach (array_merge($cc['LOW'], $cc['MEDIUM'], $cc['HIGH']) as $w) {
                    $elsewhere[$w] = true;
                }
            }
            $subjects   = array_flip($vawc['cat']['subjects']);
            $allVawc    = array_merge($vawc['high'], $vawc['medium'], $vawc['low']);
            $hasSubject = (bool) array_filter($allVawc, fn($w) => isset($subjects[$w]));
            $hasHarm    = (bool) array_filter($vawc['high'], fn($w) => !isset($subjects[$w]));

            // A harm word together with a relationship word (asawa, live-in,
            // anak…) is VAWC even when the harm word is shared with Peace &
            // Order: "sinuntok ako ng asawa ko".
            if ($hasSubject && $hasHarm) {
                $vawcTriggers = true;
            }

            // A harm word only VAWC uses triggers on its own — but never from
            // the fuzzy fallback. A guessed spelling ("ninakaw" read as
            // "pananakit") used to mark theft complaints VAWC and confidential,
            // and kept them from ever reaching the AI.
            if (!$fuzzy) {
                foreach ($vawc['high'] as $w) {
                    if (!isset($elsewhere[$w]) && !isset($subjects[$w])) {
                        $vawcTriggers = true;
                        break;
                    }
                }
            }
        }

        // A non-triggering VAWC hit must not win on its 100-per-keyword weight.
        $ranked = $vawcTriggers
            ? $scored
            : array_values(array_filter($scored, fn($s) => empty($s['cat']['confidential'])));

        if (!$ranked) {
            return self::uncategorized();
        }

        usort($ranked, fn($a, $b) => ($b['score'] <=> $a['score']) ?: ($b['matches'] <=> $a['matches']));
        $win = $vawcTriggers ? $vawc : $ranked[0];

        // 4 — severity decision matrix
        if ($win['cat']['alwaysHigh']) {
            $severity = 'HIGH';
        } elseif ($win['cat']['autoLow'] && $win['low'] && !$win['high'] && !$win['medium']) {
            $severity = 'LOW';
        } elseif ($win['high'] && !$win['cat']['noHigh']) {
            $severity = 'HIGH';
        } elseif ($win['medium']) {
            $severity = 'MEDIUM';
        } else {
            $severity = 'LOW';
        }

        // 5 — a question with nothing urgent in it is an inquiry
        $inquiry = ($severity === 'MEDIUM')
            && !$win['cat']['alwaysHigh']
            && !$win['high']
            && preg_match(self::INQUIRY, $text);
        if ($inquiry) {
            $severity = 'LOW';
        }

        $matched    = array_merge($win['high'], $win['medium'], $win['low']);
        $denom      = count($matched) + 1;
        $confidence = min(95, (int) round((count($matched) / $denom) * 100));

        $breakdown = [];
        foreach ([['HIGH', !empty($win['cat']['confidential']) ? self::WEIGHTS['VAWC'] : self::WEIGHTS['HIGH'], $win['high']],
                  ['MEDIUM', self::WEIGHTS['MEDIUM'], $win['medium']],
                  ['LOW', self::WEIGHTS['LOW'], $win['low']]] as [$tier, $weight, $words]) {
            if ($words) {
                $breakdown[] = ['tier' => $tier, 'weight' => $weight, 'words' => $words];
            }
        }

        return [
            'category_id'    => $win['cat']['id'],
            'category'       => $win['cat']['name'],
            'fullName'       => $win['cat']['full'],
            'dept'           => $win['cat']['dept'],
            'severity'       => $severity,
            'confidence'     => $confidence,
            'score'          => $win['score'],
            'matched'        => array_slice($matched, 0, 6),
            'breakdown'      => $breakdown,
            'override'       => (bool) ($win['cat']['alwaysHigh'] && $vawcTriggers),
            'inquiry'        => (bool) $inquiry,
            'confidential'   => (bool) $win['cat']['confidential'],
            'priority'       => $severity === 'HIGH' ? 1 : ($severity === 'MEDIUM' ? 2 : 3),
            'uncategorized'  => false,
        ];
    }

    // 6 — nothing matched
    private static function uncategorized(): array
    {
        return [
            'category_id'   => null,
            'category'      => 'Uncategorized',
            'fullName'      => 'Uncategorized',
            'dept'          => 'Manual review by Staff',
            'severity'      => 'LOW',
            'confidence'    => 0,
            'score'         => 0,
            'matched'       => [],
            'breakdown'     => [],
            'override'      => false,
            'inquiry'       => false,
            'confidential'  => false,
            'priority'      => 3,
            'uncategorized' => true,
            'reason'        => 'Walang natukoy na keyword — ipapasa sa Admin para sa manual review.',
        ];
    }

    /**
     * Strip everything a resident must not see. Severity, priority, score and
     * the matched-keyword breakdown drive internal queueing only.
     */
    public static function forClient(?array $result): array
    {
        if ($result === null) {
            return ['category' => null, 'dept' => null];
        }
        return [
            'category' => $result['category'],
            'fullName' => $result['fullName'] ?? $result['category'],
            'dept'     => $result['dept'],
        ];
    }
}
