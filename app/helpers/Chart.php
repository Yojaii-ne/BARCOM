<?php
/**
 * Chart — trendlines, bars and pies drawn as inline SVG.
 *
 * No charting library. A barangay hall's XAMPP box may have no internet at
 * all, and a report that silently loses its charts when the connection drops
 * is worse than one that never had them. SVG also prints, which matters for a
 * page whose main use is Print / Save as PDF.
 *
 * Every method returns a complete <svg> element sized by viewBox, so it
 * scales to whatever width the page gives it.
 */
class Chart
{
    /** The accent, and greys for everything else. Kept to the design system. */
    private const INK    = 'var(--color-text)';
    private const ACCENT = 'var(--color-accent)';
    private const MUTED  = 'color-mix(in srgb, var(--color-text) 45%, transparent)';
    private const GRID   = 'var(--color-divider)';

    /**
     * A line over time.
     *
     * @param array $points [['label' => 'Jan', 'value' => 12], …]
     */
    public static function trend(array $points, string $caption = ''): string
    {
        if (count($points) < 2) {
            return self::empty('Kulang pa ang datos para sa trendline.');
        }

        $w = 720; $h = 260;
        $padL = 44; $padR = 16; $padT = 18; $padB = 38;
        $plotW = $w - $padL - $padR;
        $plotH = $h - $padT - $padB;

        $values = array_map(fn($p) => (float) $p['value'], $points);
        $max    = max($values);
        // A flat run of zeros would divide by zero and draw nothing.
        $top    = $max > 0 ? $max : 1;

        $n = count($points);
        $x = fn(int $i) => $padL + ($n === 1 ? $plotW / 2 : $i * $plotW / ($n - 1));
        $y = fn(float $v) => $padT + $plotH - ($v / $top) * $plotH;

        $svg = self::open($w, $h);

        // Four gridlines and their labels.
        for ($g = 0; $g <= 4; $g++) {
            $val = $top * $g / 4;
            $gy  = $y($val);
            $svg .= sprintf(
                '<line x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f" stroke="%s" stroke-width="1"/>',
                $padL, $gy, $w - $padR, $gy, self::GRID);
            $svg .= sprintf(
                '<text x="%.1f" y="%.1f" text-anchor="end" font-size="10" fill="%s" '
                . 'font-family="ui-monospace,monospace">%s</text>',
                $padL - 7, $gy + 3, self::MUTED, self::num($val));
        }

        // The line itself.
        $d = '';
        foreach ($points as $i => $p) {
            $d .= ($i === 0 ? 'M' : 'L') . sprintf('%.1f %.1f ', $x($i), $y((float) $p['value']));
        }
        $svg .= sprintf('<path d="%s" fill="none" stroke="%s" stroke-width="2.5" '
                      . 'stroke-linejoin="round" stroke-linecap="round"/>', trim($d), self::ACCENT);

        // A dot and a label per point.
        foreach ($points as $i => $p) {
            $px = $x($i); $py = $y((float) $p['value']);
            $svg .= sprintf('<rect x="%.1f" y="%.1f" width="6" height="6" fill="%s"/>',
                            $px - 3, $py - 3, self::ACCENT);
            $svg .= sprintf('<text x="%.1f" y="%.1f" text-anchor="middle" font-size="10" fill="%s">%s</text>',
                            $px, $h - $padB + 16, self::MUTED, self::esc($p['label']));
            $svg .= sprintf('<text x="%.1f" y="%.1f" text-anchor="middle" font-size="10" fill="%s" '
                          . 'font-family="ui-monospace,monospace">%s</text>',
                            $px, $py - 9, self::INK, self::num((float) $p['value']));
        }

        return $svg . self::close($caption);
    }

    /**
     * Horizontal bars — horizontal because category names are long and would
     * otherwise have to be rotated to fit.
     */
    public static function bars(array $rows, string $caption = ''): string
    {
        $rows = array_values(array_filter($rows, fn($r) => (float) $r['value'] > 0));
        if (!$rows) {
            return self::empty('Walang datos para sa panahong ito.');
        }

        $rowH = 30;
        $w = 720;
        $h = count($rows) * $rowH + 20;
        $labelW = 190;
        $barMax = $w - $labelW - 60;
        $top = max(array_map(fn($r) => (float) $r['value'], $rows)) ?: 1;

        $svg = self::open($w, $h);
        foreach ($rows as $i => $r) {
            $by = 10 + $i * $rowH;
            $bw = ($r['value'] / $top) * $barMax;

            $svg .= sprintf('<text x="0" y="%.1f" font-size="12" fill="%s">%s</text>',
                            $by + 15, self::INK, self::esc(self::clip($r['label'], 28)));
            $svg .= sprintf('<rect x="%d" y="%.1f" width="%.1f" height="18" fill="%s"/>',
                            $labelW, $by + 3, max(2, $bw), self::ACCENT);
            $svg .= sprintf('<text x="%.1f" y="%.1f" font-size="11" fill="%s" '
                          . 'font-family="ui-monospace,monospace">%s</text>',
                            $labelW + max(2, $bw) + 7, $by + 16, self::MUTED, self::num((float) $r['value']));
        }
        return $svg . self::close($caption);
    }

    /**
     * A pie, with its legend beside it.
     *
     * Slices are drawn darkest first so the largest share reads first, and
     * each carries its percentage in the legend — a pie without numbers
     * cannot be read accurately, only impressionistically.
     */
    public static function pie(array $rows, string $caption = ''): string
    {
        $rows = array_values(array_filter($rows, fn($r) => (float) $r['value'] > 0));
        $total = array_sum(array_map(fn($r) => (float) $r['value'], $rows));
        if (!$rows || $total <= 0) {
            return self::empty('Walang datos para sa panahong ito.');
        }

        $w = 720; $h = max(230, count($rows) * 22 + 30);
        $cx = 115; $cy = $h / 2; $r = 95;

        $svg = self::open($w, $h);
        $angle = -M_PI / 2;                       // start at twelve o'clock

        foreach ($rows as $i => $row) {
            $share = $row['value'] / $total;
            $sweep = $share * 2 * M_PI;
            $shade = 78 - ($i * 62 / max(1, count($rows)));   // dark to light

            $x1 = $cx + $r * cos($angle);
            $y1 = $cy + $r * sin($angle);
            $angle += $sweep;
            $x2 = $cx + $r * cos($angle);
            $y2 = $cy + $r * sin($angle);

            // A single slice covering everything cannot be drawn as an arc:
            // its start and end points coincide, so draw the circle instead.
            if (count($rows) === 1) {
                $svg .= sprintf('<circle cx="%d" cy="%.1f" r="%d" fill="%s"/>',
                                $cx, $cy, $r, self::shade($shade));
            } else {
                $svg .= sprintf(
                    '<path d="M %d %.1f L %.1f %.1f A %d %d 0 %d 1 %.1f %.1f Z" fill="%s"/>',
                    $cx, $cy, $x1, $y1, $r, $r, $sweep > M_PI ? 1 : 0, $x2, $y2,
                    self::shade($shade));
            }

            $ly = 26 + $i * 22;
            $svg .= sprintf('<rect x="248" y="%.1f" width="12" height="12" fill="%s"/>',
                            $ly - 10, self::shade($shade));
            $svg .= sprintf('<text x="268" y="%.1f" font-size="12" fill="%s">%s</text>',
                            $ly, self::INK, self::esc(self::clip($row['label'], 32)));
            $svg .= sprintf('<text x="%d" y="%.1f" font-size="11" fill="%s" text-anchor="end" '
                          . 'font-family="ui-monospace,monospace">%s · %s%%</text>',
                            $w, $ly, self::MUTED, self::num((float) $row['value']),
                            number_format($share * 100, 1));
        }
        return $svg . self::close($caption);
    }

    // ── Shared bits ───────────────────────────────────────────────────────

    private static function open(int $w, int $h): string
    {
        return sprintf(
            '<svg viewBox="0 0 %d %d" width="100%%" role="img" xmlns="http://www.w3.org/2000/svg" '
            . 'style="display:block;max-width:100%%;height:auto;font-family:inherit">',
            $w, $h);
    }

    private static function close(string $caption): string
    {
        $out = '</svg>';
        if ($caption !== '') {
            $out .= '<p style="margin:6px 0 0;font-size:12px;'
                  . 'color:color-mix(in srgb,var(--color-text) 60%,transparent)">'
                  . self::esc($caption) . '</p>';
        }
        return $out;
    }

    private static function empty(string $message): string
    {
        return '<p style="margin:0;padding:22px 0;font-size:13px;'
             . 'color:color-mix(in srgb,var(--color-text) 60%,transparent)">'
             . self::esc($message) . '</p>';
    }

    /** A grey at the given lightness, so slices stay within the palette. */
    private static function shade(float $pct): string
    {
        return sprintf('color-mix(in srgb, var(--color-accent) %d%%, var(--color-bg))',
                       max(12, min(100, (int) $pct)));
    }

    private static function num(float $v): string
    {
        return $v == (int) $v ? (string) (int) $v : number_format($v, 1);
    }

    private static function clip(string $s, int $len): string
    {
        return mb_strlen($s) > $len ? mb_substr($s, 0, $len - 1) . '…' : $s;
    }

    private static function esc(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    }
}
