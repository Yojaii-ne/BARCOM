<?php
/**
 * Heatmap — complaints by category, for the Bulletin.
 *
 * The design shipped a fixed sample array. This builds the same grid from
 * real rows, so the squares mean something: six categories down, seven
 * columns across, shaded by volume against the busiest cell.
 *
 * The columns change with the period, exactly as the design does it:
 *
 *   Monthly / Weekly   Mon…Sun, so a barangay can see which weekday is worst
 *   Daily              12a, 4a, 8a, 12p, 4p, 8p, 11p — four-hour blocks
 */
class Heatmap
{
    public const PERIODS = ['Monthly', 'Weekly', 'Daily'];

    /** Weekday columns, and the four-hour blocks the Daily view uses. */
    private const DAY_COLS  = ['Mon','Tue','Wed','Thu','Fri','Sat','Sun'];
    private const HOUR_COLS = ['12a','4a','8a','12p','4p','8p','11p'];

    /** The hour each Daily column starts at. */
    private const HOUR_STARTS = [0, 4, 8, 12, 16, 20, 23];

    /** How far back each period looks. */
    private static function since(string $period): string
    {
        $days = match ($period) {
            'Daily'  => 1,
            'Weekly' => 7,
            default  => 30,
        };
        return date('Y-m-d H:i:s', strtotime("-{$days} days"));
    }

    /**
     * Build the grid.
     *
     * @param string   $period      Monthly | Weekly | Daily
     * @param int|null $barangayId  null for every barangay
     * @return array{rows: array, cols: array, total: int, max: int}
     */
    public static function build(string $period, ?int $barangayId = null): array
    {
        if (!in_array($period, self::PERIODS, true)) {
            $period = 'Monthly';
        }

        $daily = $period === 'Daily';
        $cols  = $daily ? self::HOUR_COLS : self::DAY_COLS;

        // Bucket by weekday or by hour, depending on the period. WEEKDAY()
        // returns 0 for Monday, which lines up with the column order above.
        $bucket = $daily ? 'HOUR(c.created_at)' : 'WEEKDAY(c.created_at)';

        $sql = "SELECT COALESCE(cat.name, 'Uncategorized') AS category,
                       {$bucket} AS bucket,
                       COUNT(*)  AS n
                FROM complaints c
                LEFT JOIN categories cat ON cat.id = c.category_id
                WHERE c.created_at >= ?";
        $params = [self::since($period)];

        if ($barangayId !== null) {
            $sql .= " AND c.barangay_id = ?";
            $params[] = $barangayId;
        }
        $sql .= " GROUP BY category, bucket";

        $raw = Database::all($sql, $params);

        // Every active category, in its configured order. Deliberately not
        // capped: a limit here would drop rows silently, and the total under
        // the grid would then disagree with the cases actually filed. The
        // design showed six rows because that barangay ran six categories.
        $categories = Database::all(
            "SELECT name, department FROM categories WHERE is_active = 1
             ORDER BY sort_order, name"
        );

        $grid  = [];
        $total = 0;
        foreach ($categories as $cat) {
            $grid[$cat['name']] = array_fill(0, 7, 0);
        }

        // Cases with no category still happened, so they get their own row
        // rather than vanishing from the count.
        $uncategorized = 'Uncategorized';
        foreach ($raw as $r) {
            $name = $r['category'];
            if (!isset($grid[$name])) {
                // An archived category, or a case the engine could not place.
                if (!isset($grid[$uncategorized])) {
                    $grid[$uncategorized] = array_fill(0, 7, 0);
                }
                $name = $uncategorized;
            }

            $col = $daily
                ? self::hourColumn((int) $r['bucket'])
                : max(0, min(6, (int) $r['bucket']));

            $grid[$name][$col] += (int) $r['n'];
            $total += (int) $r['n'];
        }

        // Shade against the busiest single cell, so the scale adapts to the
        // barangay rather than assuming a volume.
        $max = 0;
        foreach ($grid as $cells) {
            foreach ($cells as $v) $max = max($max, $v);
        }

        $rows = [];
        foreach ($grid as $name => $cells) {
            $rows[] = [
                'name'  => $name,
                'short' => self::shortLabel($name),
                'cells' => array_map(
                    fn($v, $i) => [
                        'value' => $v,
                        'title' => self::shortLabel($name) . ' · ' . $cols[$i] . ' · ' . $v,
                        'bg'    => self::shade($v, $max),
                    ],
                    $cells,
                    array_keys($cells)
                ),
            ];
        }

        return ['rows' => $rows, 'cols' => $cols, 'total' => $total, 'max' => $max];
    }

    /** Which four-hour column an hour falls in. */
    private static function hourColumn(int $hour): int
    {
        $col = 0;
        foreach (self::HOUR_STARTS as $i => $start) {
            if ($hour >= $start) $col = $i;
        }
        return $col;
    }

    /**
     * The cell colour, using the design's own scale: an empty cell is a faint
     * neutral, anything else is the accent from 18% to 100%.
     */
    private static function shade(int $value, int $max): string
    {
        if ($value === 0 || $max === 0) {
            return 'color-mix(in srgb, var(--color-text) 7%, transparent)';
        }
        $pct = (int) round(18 + ($value / $max) * 82);
        return "color-mix(in srgb, var(--color-accent) {$pct}%, transparent)";
    }

    /** Keep the row label short enough for the 92px gutter. */
    private static function shortLabel(string $name): string
    {
        $map = [
            'Peace & Order'              => 'Peace & Order',
            'Justice'                    => 'Lupon',
            'VAWC'                       => 'VAWC',
            'Environmental Sanitation'   => 'Env. Sanitation',
            'Health Center'              => 'Health',
            'Infrastructure & Utilities' => 'Infrastructure',
            'Social Welfare'             => 'Social Welfare',
            'Youth & Sports'             => 'Youth & Sports',
            'Administrative'             => 'Administrative',
        ];
        $map += [
            'Peace and Order / Barangay Tanod'                  => 'Peace & Order',
            'Lupon / Katarungang Pambarangay'                   => 'Lupon',
            'VAW Desk / VAWC'                                   => 'VAWC',
            'Environmental Sanitation / Solid Waste Management' => 'Env. Sanitation',
            'Barangay Health / Health Center'                   => 'Health',
            'Barangay Social Welfare / Community Welfare'       => 'Social Welfare',
            'Barangay Secretary / Records'                      => 'Secretary',
        ];
        // Anything else: the part before " / " is the short form.
        return $map[$name] ?? explode(' / ', $name)[0];
    }
}
