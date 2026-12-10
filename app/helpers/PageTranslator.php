<?php
/**
 * PageTranslator — makes every page follow the EN | TG switch.
 *
 * Views were written over months in both languages: some text goes through
 * t(), much does not, and some is typed in Tagalog. Rather than touching every
 * line of ~150 views, the finished page is passed through here once, just
 * before it is sent, and each piece of interface text is swapped for the other
 * language when the dictionary has it:
 *
 *   English selected  -> config/lang/en.php   (Tagalog  -> English)
 *   Filipino selected -> config/lang/fil.php  (English  -> Filipino)
 *
 * Safety rules — the reason this cannot garble a page:
 *   - only WHOLE text nodes and whole attribute values are replaced, never a
 *     word inside a sentence; a node that is not exactly in the dictionary is
 *     left exactly as it was;
 *   - <script>, <style>, <textarea>, <pre>, <code> and anything marked
 *     translate="no" are never touched, so code, typed input and data stay
 *     byte-for-byte the same;
 *   - entries written with {x} (anything) or {n} (a number only) match a
 *     node whose varying part — a number, a name, a date — sits there, and
 *     carry that part across unchanged, in the same order.
 */
class PageTranslator
{
    private static array $maps = [];

    /** The dictionary for the language being shown. */
    private static function map(string $code): array
    {
        if (!isset(self::$maps[$code])) {
            $file = $code === 'en' ? 'en.php' : 'fil.php';
            $path = APP_ROOT . '/config/lang/' . $file;
            $raw  = is_file($path) ? (require $path) : [];
            $exact = [];
            $lower = [];      // case-insensitive fallback: "SAVE" finds "Save"
            $patterns = [];
            foreach ((array) $raw as $from => $to) {
                $from = self::norm((string) $from);
                if ($from === '') continue;
                if (str_contains($from, '{x}') || str_contains($from, '{n}')) {
                    $rx = '/^' . str_replace(['\{x\}', '\{n\}'], ['(.+?)', '(\d[\d,.]*)'],
                                             preg_quote($from, '/')) . '$/us';
                    $patterns[] = [$rx, (string) $to];
                } elseif ($from !== $to) {
                    // Exact case first: "Cases" and "cases" are different
                    // entries ("Mga Kaso" / "kaso").
                    $exact[$from] = (string) $to;
                    $lower[mb_strtolower($from)] ??= (string) $to;
                }
            }
            // Longest patterns first, so the most specific one wins.
            usort($patterns, fn($a, $b) => strlen($b[0]) <=> strlen($a[0]));
            self::$maps[$code] = ['exact' => $exact, 'lower' => $lower, 'patterns' => $patterns];
        }
        return self::$maps[$code];
    }

    private static function norm(string $s): string
    {
        return trim(preg_replace('/\s+/u', ' ', $s) ?? $s);
    }

    /** Translate one plain-text string (already decoded). Null if unknown. */
    public static function lookup(string $text, ?string $code = null, int $depth = 0): ?string
    {
        $code = $code ?? Lang::code();
        $key  = self::norm($text);
        if ($key === '' || !preg_match('/\p{L}{2,}/u', $key)) return null;
        $m = self::map($code);
        $hit = $m['exact'][$key] ?? $m['lower'][mb_strtolower($key)] ?? null;
        if ($hit !== null) return $hit;
        foreach ($m['patterns'] as [$rx, $to]) {
            if (preg_match($rx, $key, $g)) {
                // Each part caught by {x} is itself looked up — exactly, or
                // through a pattern one level down — so frames like
                // "← {x}" and "No name · {x}" need only one entry each.
                $i = 0;
                return preg_replace_callback('/\{[xn]\}/', function () use ($g, &$i, $code, $depth) {
                    $i++;
                    $part = $g[$i] ?? '';
                    if ($depth >= 2) return $part;
                    return self::lookup($part, $code, $depth + 1) ?? $part;
                }, $to);
            }
        }
        return null;
    }

    /** For JSON replies and other plain strings: translated, or as it was. */
    public static function text(string $text): string
    {
        return self::lookup($text) ?? $text;
    }

    /** Translate a whole rendered page. */
    public static function page(string $html): string
    {
        $code = Lang::code();
        $m = self::map($code);
        if (!$m['exact'] && !$m['patterns']) return $html;

        // Set aside what must never change, translate the rest, put it back.
        $kept = [];
        $keep = function (string $chunk) use (&$kept): string {
            $kept[] = $chunk;
            return "\x01" . (count($kept) - 1) . "\x01";
        };
        $html = self::protectNo($html, $keep);
        $html = preg_replace_callback('#<(script|style|textarea|pre|code)\b.*?</\1\s*>#is',
            fn($mm) => $keep($mm[0]), $html) ?? $html;

        $html = self::segment($html, $code);

        return preg_replace_callback('/\x01(\d+)\x01/', fn($mm) => $kept[(int) $mm[1]], $html) ?? $html;
    }

    /**
     * Whole elements marked translate="no", nested tags included: the
     * element runs to ITS closing tag, counted, not to the first one seen.
     */
    private static function protectNo(string $html, callable $keep): string
    {
        $out = '';
        $pos = 0;
        while (preg_match('/<([a-z][a-z0-9]*)\b[^>]*\btranslate="no"[^>]*>/i', $html, $m, PREG_OFFSET_CAPTURE, $pos)) {
            $start = $m[0][1];
            $tag   = strtolower($m[1][0]);
            $depth = 1;
            $i     = $start + strlen($m[0][0]);
            while ($depth > 0 && preg_match('#<(/?)' . $tag . '\b[^>]*>#i', $html, $t, PREG_OFFSET_CAPTURE, $i)) {
                $depth += $t[1][0] === '/' ? -1 : 1;
                $i = $t[0][1] + strlen($t[0][0]);
            }
            if ($depth > 0) break;                   // unclosed: leave the rest as it is
            $out .= substr($html, $pos, $start - $pos) . $keep(substr($html, $start, $i - $start));
            $pos  = $i;
        }
        return $out . substr($html, $pos);
    }

    private static function segment(string $html, string $code): string
    {
        // Text between tags.
        $html = preg_replace_callback('/>([^<>]*\p{L}[^<>]*)</u', function ($mm) use ($code) {
            $raw = $mm[1];
            $decoded = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $to = self::lookup($decoded, $code);
            if ($to === null) return $mm[0];
            // Keep the original surrounding whitespace so layout is unchanged.
            preg_match('/^\s*/u', $raw, $lead);
            preg_match('/\s*$/u', $raw, $trail);
            return '>' . $lead[0] . htmlspecialchars($to, ENT_QUOTES, 'UTF-8') . $trail[0] . '<';
        }, $html) ?? $html;

        // Labels people read inside tags.
        $html = preg_replace_callback(
            '/\b(placeholder|title|aria-label|alt|data-question|data-sub|data-yes|data-no|data-confirm|data-confirm-submit|data-hint|data-label|data-show|data-hide|data-other-label|data-choose-label|data-auto-label|data-lightbox-meta)="([^"]*)"/u',
            function ($mm) use ($code) {
                $decoded = html_entity_decode($mm[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $to = self::lookup($decoded, $code);
                return $to === null ? $mm[0]
                    : $mm[1] . '="' . htmlspecialchars($to, ENT_QUOTES, 'UTF-8') . '"';
            }, $html) ?? $html;

        // Button-style inputs show their value.
        $html = preg_replace_callback(
            '/(<input\b[^>]*\btype="(?:submit|button)"[^>]*\bvalue=")([^"]*)(")/iu',
            function ($mm) use ($code) {
                $to = self::lookup(html_entity_decode($mm[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'), $code);
                return $to === null ? $mm[0] : $mm[1] . htmlspecialchars($to, ENT_QUOTES, 'UTF-8') . $mm[3];
            }, $html) ?? $html;

        return $html;
    }
}
