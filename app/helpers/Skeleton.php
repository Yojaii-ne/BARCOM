<?php
/**
 * Skeleton — matching text that has had its vowels dropped.
 *
 * Older residents and anyone raised on SMS write "aswa ko bnugbog ako" rather
 * than "asawa ko binugbog ako". The keyword matcher looks for whole words and
 * finds nothing, so a serious complaint lands as Uncategorized.
 *
 * The saving grace is that this abbreviation is systematic, not random:
 * people drop vowels and keep consonants, in order. So reduce both the typed
 * word and the dictionary word to their consonants and compare those.
 *
 *     asawa  -> asw        aswa    -> asw     match
 *     bugbog -> bgbg       bnugbog -> bngbg   one edit apart
 *     basura -> bsr        bsura   -> bsr     match
 *
 * A leading vowel is kept, because dropping it loses more than it saves —
 * "asawa" and "sawa" are different words and their skeletons should be too.
 *
 * This runs entirely offline. That matters twice over: the barangay hall may
 * have no working connection, and it is what catches a vowel-dropped VAWC
 * complaint locally so that its text never has to be sent anywhere for a
 * second opinion.
 */
class Skeleton
{
    /** Words this short have skeletons too small to be distinctive. */
    private const MIN_WORD = 4;

    /**
     * Filipino prefixes, longest first.
     *
     * The keyword matcher already allows these on whole words, so the
     * skeleton has to as well — otherwise "tinapon" and "itapon" reduce to
     * different skeletons and a dictionary holding one misses the other.
     * Longest first so "nakaka" is tried before "na".
     */
    private const PREFIXES = [
        'nakaka', 'napaka', 'pinag', 'sina', 'pina', 'nag', 'mag', 'pag',
        'ipa', 'ka', 'ma', 'na', 'pa', 'in', 'um', 'i',
    ];

    /** Skeletons shorter than this collide constantly; require an exact hit. */
    private const MIN_SKELETON_FOR_FUZZY = 4;

    private static array $cache = [];

    /**
     * The consonant skeleton of a single word.
     *
     * Diacritics are folded first, so "niño" and "nino" agree.
     */
    public static function of(string $word): string
    {
        if (isset(self::$cache[$word])) {
            return self::$cache[$word];
        }

        $w = mb_strtolower(trim($word));

        // Folded from an explicit map rather than iconv's //TRANSLIT, which
        // depends on the system locale and on some builds turns "ñ" into "?"
        // or "n~" — either of which changes the skeleton and breaks the match.
        $w = strtr($w, [
            'á'=>'a','à'=>'a','â'=>'a','ä'=>'a','ã'=>'a',
            'é'=>'e','è'=>'e','ê'=>'e','ë'=>'e',
            'í'=>'i','ì'=>'i','î'=>'i','ï'=>'i',
            'ó'=>'o','ò'=>'o','ô'=>'o','ö'=>'o','õ'=>'o',
            'ú'=>'u','ù'=>'u','û'=>'u','ü'=>'u',
            'ñ'=>'n','ç'=>'c',
        ]);
        $w = preg_replace('/[^a-z]/', '', $w) ?? '';

        if ($w === '') {
            return self::$cache[$word] = '';
        }

        // Keep the first letter whatever it is; strip vowels from the rest.
        $head = $w[0];
        $tail = preg_replace('/[aeiou]/', '', substr($w, 1)) ?? '';

        return self::$cache[$word] = $head . $tail;
    }

    /**
     * Every skeleton a word could reasonably reduce to.
     *
     * The word itself, and the word with one prefix removed — "tinapon"
     * yields both "tnpn" and the root's "tpn", so it meets a dictionary
     * holding either "tapon" or "itapon".
     *
     * @return string[]
     */
    private static function forms(string $word): array
    {
        $w = mb_strtolower(trim($word));
        $out = [self::of($w)];

        foreach (self::PREFIXES as $prefix) {
            if (mb_strlen($w) > mb_strlen($prefix) + 2 && str_starts_with($w, $prefix)) {
                $out[] = self::of(mb_substr($w, mb_strlen($prefix)));
                break;                       // one prefix is enough
            }
        }

        // An infix: "t-in-apon", "b-um-ili". Filipino puts these after the
        // first consonant, so the skeleton of the word without them is worth
        // trying too.
        if (preg_match('/^([b-df-hj-np-tv-z])(in|um)(.+)$/u', $w, $m)) {
            $out[] = self::of($m[1] . $m[3]);
        }

        return array_values(array_unique(array_filter($out, fn($s) => $s !== '')));
    }

    /**
     * Does this text contain something that abbreviates to the same skeleton?
     *
     * One edit of slack, and only on skeletons long enough to afford it —
     * "bnugbog" is a vowel-drop plus a stray letter, and refusing that would
     * miss most real typing.
     */
    public static function textMatches(string $text, string $keyword): bool
    {
        // Multi-word phrases are matched word for word, in order.
        if (strpos(trim($keyword), ' ') !== false) {
            return self::phraseMatches($text, $keyword);
        }

        if (mb_strlen($keyword) < self::MIN_WORD) {
            return false;
        }

        $targets = array_filter(self::forms($keyword), fn($t) => strlen($t) >= 2);
        if (!$targets) {
            return false;
        }

        foreach (self::tokens($text) as $token) {
            foreach (self::forms($token) as $sk) {
                if ($sk === '') continue;

                foreach ($targets as $target) {
                    if ($sk === $target) {
                        return true;
                    }
                    // Slack only on skeletons long enough to afford it: at
                    // three characters nearly everything is one edit from
                    // everything else.
                    if (strlen($target) >= self::MIN_SKELETON_FOR_FUZZY
                        && abs(strlen($sk) - strlen($target)) <= 1
                        && self::withinOneEdit($sk, $target)) {
                        return true;
                    }
                }
            }
        }
        return false;
    }

    /**
     * A phrase matches when its words appear in order, each within one edit.
     *
     * In order, because "basura sa kanto" and "kanto sa basura" are not the
     * same complaint, and a bag-of-words check would treat them alike.
     */
    private static function phraseMatches(string $text, string $phrase): bool
    {
        $wanted = array_values(array_filter(
            array_map([self::class, 'of'], preg_split('/\s+/', trim($phrase)) ?: []),
            fn($s) => $s !== ''
        ));
        if (!$wanted) return false;

        $tokens = array_map([self::class, 'of'], self::tokens($text));
        $i = 0;

        foreach ($tokens as $sk) {
            if ($sk === '') continue;
            if ($sk === $wanted[$i]
                || (strlen($wanted[$i]) >= self::MIN_SKELETON_FOR_FUZZY
                    && self::withinOneEdit($sk, $wanted[$i]))) {
                $i++;
                if ($i === count($wanted)) return true;
            } else {
                // Restart, but allow this token to begin a fresh run.
                $i = ($sk === $wanted[0]) ? 1 : 0;
            }
        }
        return false;
    }

    /** @return string[] */
    private static function tokens(string $text): array
    {
        $parts = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text)) ?: [];
        return array_values(array_filter($parts, fn($t) => $t !== ''));
    }

    /**
     * Levenshtein distance of at most one.
     *
     * Written out rather than calling levenshtein() so the early exit on a
     * length gap happens before any work — this runs across every keyword in
     * a dictionary of several hundred, for every complaint.
     */
    private static function withinOneEdit(string $a, string $b): bool
    {
        if ($a === $b) return true;

        $la = strlen($a);
        $lb = strlen($b);
        if (abs($la - $lb) > 1) return false;

        // Same length: exactly one substitution allowed.
        if ($la === $lb) {
            $diff = 0;
            for ($i = 0; $i < $la; $i++) {
                if ($a[$i] !== $b[$i] && ++$diff > 1) return false;
            }
            return $diff === 1;
        }

        // Differing by one: the shorter must be the longer with one removed.
        [$short, $long] = $la < $lb ? [$a, $b] : [$b, $a];
        $i = $j = 0;
        $skipped = false;

        while ($i < strlen($short) && $j < strlen($long)) {
            if ($short[$i] === $long[$j]) {
                $i++; $j++;
                continue;
            }
            if ($skipped) return false;
            $skipped = true;
            $j++;
        }
        return true;
    }
}
