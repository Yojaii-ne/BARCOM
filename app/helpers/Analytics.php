<?php
/**
 * Analytics — the exploration page.
 *
 * Reports and Analytics answer the same questions in different voices: one is
 * a document to file, the other a screen to poke at. They must never disagree
 * about a number, so the shared sections are not re-implemented here — they
 * come from Report, and this class adds only what exploration needs and a
 * printed report does not: comparison against the previous period, trends
 * over time, the multi-category matrix, and data-quality checks.
 *
 * The old version of this file scored cases against 'Forwarded', 'Raised' and
 * 'Closed' — statuses the system stopped using when it moved to the eleven
 * stages. Every figure it produced was therefore zero or wrong, which is a
 * worse failure than an empty page: a dashboard that shows a number is
 * believed.
 */
class Analytics
{
    public const PERIODS = ['Daily', 'Weekly', 'Monthly', 'Quarterly',
                            'Semestral', 'Annually', 'Custom'];

    /** Counts below this are suppressed wherever they could identify a person. */
    public const SUPPRESS_BELOW = 5;

    /** The window, using exactly the same rules the report uses. */
    public static function range(string $period, ?string $start = null, ?string $end = null): array
    {
        return Report::range($period, $start, $end);
    }

    /**
     * The window immediately before this one, of the same length.
     *
     * Same length, not the same calendar unit: comparing a 30-day window
     * against a 31-day month makes the shorter one look quieter for a reason
     * that has nothing to do with the barangay.
     */
    public static function previousRange(array $range): array
    {
        $days  = max(1, (int) $range['days']);
        $end   = (new DateTimeImmutable($range['start']))->modify('-1 day');
        $start = $end->modify('-' . ($days - 1) . ' days');

        return [
            'from'  => $start->format('Y-m-d') . ' 00:00:00',
            'to'    => $end->format('Y-m-d') . ' 23:59:59',
            'days'  => $days,
            'start' => $start->format('Y-m-d'),
            'end'   => $end->format('Y-m-d'),
            'label' => $start->format('M j') . ' – ' . $end->format('M j, Y'),
        ];
    }

    /**
     * Everything the page needs, for one set of filters.
     *
     * @param array $opts record_type, category, phase, outcome, agency, start, end
     */
    public static function build(string $period, ?int $barangayId, array $opts = []): array
    {
        $report = (new Report())->build($period, $barangayId, $opts);
        $range  = $report['range'];
        $prev   = self::previousRange($range);

        // The same figures over the preceding window, so each KPI can say
        // which way it moved. Built through the same method, so a change in
        // how something is counted changes both sides together.
        $before = (new Report())->build($period, $barangayId,
            array_merge($opts, ['start' => $prev['start'], 'end' => $prev['end']]));

        return [
            'range'       => $range,
            'previous'    => $prev,
            'scope'       => $report['scope'],
            'kpis'        => self::kpis($report, $before, $range, $barangayId, $opts),
            'phases'      => $report['phases'],
            'categories'  => self::categories($range, $barangayId, $opts),
            'case_types'  => $report['case_types'],
            'multi'       => self::multiCategory($range, $barangayId, $opts),
            'ai'          => $report['ai'],
            'proceedings' => $report['proceedings'],
            'disposition' => $report['disposition'],
            'escalation'  => $report['escalation'],
            'withdrawal'  => self::withdrawals($range, $barangayId, $opts),
            'archive'     => self::archive($range, $barangayId, $opts),
            'geographic'  => $report['geographic'],
            'trend'       => self::trend($range, $barangayId, $opts),
            'quality'     => self::dataQuality($range, $barangayId, $opts),
            'insights'    => $report['findings'],
        ];
    }

    // ── KPIs, with movement ───────────────────────────────────────────────

    private static function kpis(array $now, array $was, array $range,
                                 ?int $b, array $o): array
    {
        $n = $now['summary'];
        $p = $was['summary'];

        $multiNow = self::multiCategory($range, $b, $o)['multi'];

        $rows = [
            ['key' => 'total',     'label' => 'Total cases',      'now' => $n['total'],     'was' => $p['total']],
            ['key' => 'validated', 'label' => 'Validated',        'now' => $n['validated'], 'was' => $p['validated']],
            ['key' => 'ongoing',   'label' => 'Ongoing',          'now' => $n['ongoing'],   'was' => $p['ongoing']],
            ['key' => 'resolved',  'label' => 'Resolved',         'now' => $n['resolved'],  'was' => $p['resolved']],
            ['key' => 'referred',  'label' => 'Referred',         'now' => $n['referred'],  'was' => $p['referred']],
            ['key' => 'withdrawn', 'label' => 'Withdrawn',        'now' => $n['withdrawn'], 'was' => $p['withdrawn']],
            ['key' => 'multi',     'label' => 'Multi-category',   'now' => $multiNow,       'was' => null],
        ];

        foreach ($rows as &$r) {
            $r['change'] = self::change($r['now'], $r['was']);
        }
        unset($r);

        $rate = static fn (int $part, int $whole): float
            => $whole > 0 ? round($part / $whole * 100, 1) : 0.0;

        return [
            'cards' => $rows,
            'rates' => [
                'validation' => $rate($n['validated'], $n['total']),
                'resolution' => $rate($n['resolved'],  $n['total']),
                'referral'   => $rate($n['referred'],  $n['total']),
                'multi'      => $rate($multiNow,       $n['total']),
                'ai'         => $now['ai']['acceptance'],
            ],
        ];
    }

    /**
     * Movement between two figures.
     *
     * Null when there is nothing to compare against, and null when the
     * previous window was empty — "up 100%" from zero reads as a surge when
     * it means one case followed none, and a dashboard that says so will be
     * quoted.
     */
    private static function change(int $now, ?int $was): ?array
    {
        if ($was === null || $was === 0) {
            return null;
        }
        $pct = round(($now - $was) / $was * 100, 1);
        return ['pct' => $pct, 'dir' => $pct > 0 ? 'up' : ($pct < 0 ? 'down' : 'flat'), 'was' => $was];
    }

    // ── Categories, counted honestly ──────────────────────────────────────

    /**
     * Category occurrences, which are NOT case counts.
     *
     * A case carrying Peace & Order and Justice adds one to each. The totals
     * therefore exceed the number of cases, and the page says so wherever
     * these are drawn — an unlabelled bar chart summing to more than the
     * case count is read as more cases, not more categories.
     */
    private static function categories(array $range, ?int $b, array $o): array
    {
        [$w, $p] = self::where($range, $b, $o);

        $rows = Database::all(
            "SELECT cat.name AS category,
                    COUNT(*) AS occurrences,
                    SUM(cc.is_primary) AS as_primary
               FROM complaint_categories cc
               JOIN categories cat ON cat.id = cc.category_id
               JOIN complaints c ON c.id = cc.complaint_id{$w}
              GROUP BY cat.name
              ORDER BY occurrences DESC", $p);

        $cases = (int) Database::scalar("SELECT COUNT(*) FROM complaints c{$w}", $p);
        $total = 0;
        foreach ($rows as &$r) {
            $r['occurrences'] = (int) $r['occurrences'];
            $r['as_primary']  = (int) $r['as_primary'];
            $total += $r['occurrences'];
        }
        unset($r);

        foreach ($rows as &$r) {
            $r['share'] = $total ? round($r['occurrences'] / $total * 100, 1) : 0.0;
        }
        unset($r);

        return ['rows' => $rows, 'occurrences' => $total, 'cases' => $cases];
    }

    /**
     * Multi-category analysis, and the pairs that actually occur.
     *
     * The combinations are read from the data rather than assumed: which
     * concerns arrive together is the finding, and writing the expected pairs
     * into the code would produce a chart that agrees with itself.
     */
    private static function multiCategory(array $range, ?int $b, array $o): array
    {
        [$w, $p] = self::where($range, $b, $o);

        $counts = Database::all(
            "SELECT n, COUNT(*) AS cases_ FROM (
                SELECT cc.complaint_id, COUNT(*) AS n
                  FROM complaint_categories cc
                  JOIN complaints c ON c.id = cc.complaint_id{$w}
                 GROUP BY cc.complaint_id) x
              GROUP BY n ORDER BY n", $p);

        $single = 0; $multi = 0; $assoc = 0; $cases = 0;
        foreach ($counts as $r) {
            $n = (int) $r['n']; $k = (int) $r['cases_'];
            $cases += $k;
            $assoc += $n * $k;
            if ($n === 1) $single += $k; else $multi += $k;
        }

        // Pairs. Each unordered pair once: a < b, so Peace & Order + Justice
        // is not also counted as Justice + Peace & Order.
        $pairs = Database::all(
            "SELECT c1.name AS a, c2.name AS b, COUNT(*) AS cases_
               FROM complaint_categories x
               JOIN complaint_categories y
                 ON y.complaint_id = x.complaint_id AND y.category_id > x.category_id
               JOIN categories c1 ON c1.id = x.category_id
               JOIN categories c2 ON c2.id = y.category_id
               JOIN complaints c ON c.id = x.complaint_id{$w}
              GROUP BY c1.name, c2.name
              ORDER BY cases_ DESC
              LIMIT 10", $p);

        foreach ($pairs as &$r) {
            $r['cases_'] = (int) $r['cases_'];
        }
        unset($r);

        return [
            'cases'        => $cases,
            'single'       => $single,
            'multi'        => $multi,
            'associations' => $assoc,
            'rate'         => $cases ? round($multi / $cases * 100, 1) : 0.0,
            'avg'          => $cases ? round($assoc / $cases, 2) : 0.0,
            'pairs'        => $pairs,
        ];
    }

    // ── Withdrawals, by where they came from ──────────────────────────────

    private static function withdrawals(array $range, ?int $b, array $o): array
    {
        [$w, $p] = self::where($range, $b, $o);

        $byOrigin = [];
        foreach (Database::all(
            "SELECT COALESCE(c.previous_status,'Hindi naitala') AS origin, COUNT(*) AS n
               FROM complaints c{$w} AND c.phase = 'Withdrawal'
              GROUP BY origin ORDER BY n DESC", $p) as $r) {
            $byOrigin[$r['origin']] = (int) $r['n'];
        }

        return [
            'requests'  => (int) Database::scalar(
                "SELECT COUNT(*) FROM complaints c{$w} AND c.withdrawal_requested = 1", $p),
            'awaiting'  => (int) Database::scalar(
                "SELECT COUNT(*) FROM complaints c{$w}
                  AND c.phase = 'Withdrawal' AND c.sub_status = 'For Response'", $p),
            'answered'  => (int) Database::scalar(
                "SELECT COUNT(*) FROM complaints c{$w}
                  AND c.phase = 'Withdrawal' AND c.sub_status = 'Responded'", $p),
            // A withdrawal that was agreed ends as Dismissed, so that is what
            // "withdrawn" means once the decision has been made.
            'completed' => (int) Database::scalar(
                "SELECT COUNT(*) FROM complaints c{$w}
                  AND c.phase IN ('Disposed','Archived') AND c.sub_status = 'Dismissed'
                  AND c.withdrawal_requested = 1", $p),
            'by_origin' => $byOrigin,
        ];
    }

    // ── Archive terminations, kept apart from the active stages ───────────

    private static function archive(array $range, ?int $b, array $o): array
    {
        [$w, $p] = self::where($range, $b, $o);

        $out = [];
        foreach (Database::all(
            "SELECT COALESCE(c.sub_status,'—') AS outcome, COUNT(*) AS n
               FROM complaints c{$w} AND c.phase = 'Archived'
              GROUP BY outcome ORDER BY n DESC", $p) as $r) {
            $out[$r['outcome']] = (int) $r['n'];
        }
        return $out;
    }

    // ── Trend ─────────────────────────────────────────────────────────────

    /**
     * Cases over time, bucketed to suit the window.
     *
     * A year of daily points is unreadable and a week of monthly points is
     * one bar, so the bucket follows the span rather than being fixed.
     */
    private static function trend(array $range, ?int $b, array $o): array
    {
        $days = (int) $range['days'];
        [$fmt, $label] = $days <= 31  ? ['%Y-%m-%d', 'Araw']
                       : ($days <= 186 ? ['%x-W%v',   'Linggo']
                                       : ['%Y-%m',    'Buwan']);

        [$w, $p] = self::where($range, $b, $o);

        $rows = Database::all(
            "SELECT DATE_FORMAT(c.created_at, ?) AS bucket,
                    COUNT(*) AS total_,
                    SUM(c.case_type = 'complaint') AS complaints,
                    SUM(c.case_type = 'incident')  AS incidents,
                    SUM(c.phase IN ('Validated','Scheduling','Proceedings','Monitoring',
                                    'Approving','Disposed','Archived')) AS validated,
                    SUM(c.sub_status = 'Resolved'  AND c.phase IN ('Disposed','Archived')) AS resolved,
                    SUM(c.sub_status = 'Escalated' AND c.phase IN ('Disposed','Archived')) AS referred,
                    SUM(c.withdrawal_requested = 1) AS withdrawn
               FROM complaints c{$w}
              GROUP BY bucket ORDER BY bucket",
            array_merge([$fmt], $p));

        foreach ($rows as &$r) {
            foreach ($r as $k => $v) if ($k !== 'bucket') $r[$k] = (int) $v;
        }
        unset($r);

        return ['unit' => $label, 'points' => $rows];
    }

    // ── Data quality ──────────────────────────────────────────────────────

    /**
     * What the numbers above should be read with.
     *
     * Not a health score. Each line is a count of records that would distort
     * something on the page, so a reader can judge how much weight the rest
     * deserves.
     */
    private static function dataQuality(array $range, ?int $b, array $o): array
    {
        [$w, $p] = self::where($range, $b, $o);

        return [
            'updated'       => (string) Database::scalar(
                "SELECT MAX(updated_at) FROM complaints c{$w}", $p),
            'pending'       => (int) Database::scalar(
                "SELECT COUNT(*) FROM complaints c{$w} AND c.phase = 'Pending'", $p),
            'uncategorized' => (int) Database::scalar(
                "SELECT COUNT(*) FROM complaints c{$w} AND c.category_id IS NULL", $p),
            'no_location'   => (int) Database::scalar(
                "SELECT COUNT(*) FROM complaints c{$w}
                  AND (c.incident_location IS NULL OR c.incident_location = '')", $p),
            'corrections'   => (int) Database::scalar(
                "SELECT COUNT(*) FROM complaints c{$w} AND c.recategorized_at IS NOT NULL", $p),
            // Same barangay, same category, same day, more than one case: not
            // proof of a duplicate, but the shape one takes, and worth a look
            // before a total is quoted.
            'possible_dupes' => (int) Database::scalar(
                "SELECT COUNT(*) FROM (
                    SELECT c.barangay_id, c.category_id, DATE(c.created_at) AS d, COUNT(*) AS n
                      FROM complaints c{$w}
                     GROUP BY c.barangay_id, c.category_id, d
                    HAVING n > 1) x", $p),
        ];
    }

    // ── The scope every section shares ────────────────────────────────────

    /** Identical to the report's, so the two pages cannot disagree. */
    private static function where(array $range, ?int $barangayId, array $opts,
                                  string $dateCol = 'c.created_at'): array
    {
        $sql    = " WHERE {$dateCol} BETWEEN ? AND ?";
        $params = [$range['from'], $range['to']];

        if ($barangayId !== null) {
            $sql .= " AND c.barangay_id = ?";
            $params[] = $barangayId;
        }

        $type = $opts['record_type'] ?? 'both';
        if ($type === 'complaint' || $type === 'incident') {
            $sql .= " AND c.case_type = ?";
            $params[] = $type;
        }

        if (!empty($opts['category'])) {
            $sql .= " AND EXISTS (SELECT 1 FROM complaint_categories cc2
                                   WHERE cc2.complaint_id = c.id AND cc2.category_id = ?)";
            $params[] = (int) $opts['category'];
        }

        if (!empty($opts['phase'])) {
            $sql .= " AND c.phase = ?";
            $params[] = $opts['phase'];
        }

        if (!empty($opts['outcome'])) {
            $sql .= " AND c.sub_status = ?";
            $params[] = $opts['outcome'];
        }

        if (!empty($opts['agency'])) {
            $sql .= " AND c.forwarded_agency LIKE ?";
            $params[] = '%' . $opts['agency'] . '%';
        }

        return [$sql, $params];
    }

    /** A count small enough to identify somebody, or the count. */
    public static function safe(int $n): string
    {
        return $n > 0 && $n < self::SUPPRESS_BELOW ? '<5' : number_format($n);
    }

    /**
     * The barangay figures, with coordinates where they have been entered.
     *
     * Built from the same array the table below the map is drawn from, so the
     * two cannot disagree. A barangay with no coordinates comes back with
     * nulls and the map leaves it out, rather than placing it somewhere
     * plausible — a map asserts a location far more strongly than a table.
     */
    /**
     * The barangay figures, with coordinates and a category breakdown.
     *
     * Each point carries the categories reported there and the colour each
     * one is drawn in, so the map can be read without holding a legend in
     * your head. The dominant category colours the circle; the rest are in
     * the popup, because a single circle cannot honestly show nine numbers.
     *
     * Coordinates come from the barangay's own entry where one exists, and
     * otherwise from the average of its cases' pinned locations — real places
     * residents typed, never a guess. A barangay with neither stays off the
     * map.
     */
    public static function mapPoints(array $geographic, ?array $range = null): array
    {
        $coords = [];
        foreach (Database::all("SELECT name, latitude, longitude FROM barangays") as $b) {
            $coords[$b['name']] = $b;
        }

        foreach (Database::all(
            "SELECT b.name, AVG(c.incident_lat) AS lat, AVG(c.incident_lng) AS lng
               FROM complaints c
               JOIN barangays b ON b.id = c.barangay_id
              WHERE c.incident_lat IS NOT NULL AND c.incident_lng IS NOT NULL
              GROUP BY b.name") as $avg) {
            $have = $coords[$avg['name']] ?? null;
            if ($have === null || $have['latitude'] === null) {
                $coords[$avg['name']] = ['latitude' => $avg['lat'], 'longitude' => $avg['lng']];
            }
        }

        // What is reported where, and in what colour.
        //
        // Restricted to the same dates as the figures the circles are sized
        // by. Without this the circle would show the period's count while the
        // popup listed every case ever filed, and the two would contradict
        // each other on the same pin.
        $where  = '';
        $params = [];
        if ($range && !empty($range[0]) && !empty($range[1])) {
            $where  = ' WHERE c.created_at BETWEEN ? AND ? ';
            $params = [$range[0], $range[1]];
        }

        $breakdown = [];
        foreach (Database::all(
            "SELECT b.name AS barangay, cat.name AS category, cat.color, COUNT(*) AS n
               FROM complaints c
               JOIN barangays b ON b.id = c.barangay_id
               JOIN categories cat ON cat.id = c.category_id"
            . $where .
             " GROUP BY b.name, cat.name, cat.color
              ORDER BY n DESC", $params) as $r) {
            $breakdown[$r['barangay']][] = [
                'category' => $r['category'],
                'color'    => $r['color'] ?: '#64748b',
                'n'        => (int) $r['n'],
            ];
        }

        // Every registered barangay, not only those with cases in the
        // period. A barangay missing from the map reads as "no data"; a
        // barangay shown with zero reads as "nothing reported here", which is
        // the fact and is worth seeing.
        $named = array_column($geographic, 'barangay');
        foreach (array_keys($coords) as $b) {
            if (!in_array($b, $named, true)) {
                $geographic[] = ['barangay' => $b, 'cases' => 0];
            }
        }

        $out = [];
        foreach ($geographic as $g) {
            $c    = $coords[$g['barangay']] ?? null;
            $cats = $breakdown[$g['barangay']] ?? [];

            $out[] = [
                'name'       => $g['barangay'],
                'cases'      => (int) ($g['cases'] ?? 0),
                'latitude'   => $c && $c['latitude']  !== null ? (float) $c['latitude']  : null,
                'longitude'  => $c && $c['longitude'] !== null ? (float) $c['longitude'] : null,
                'categories' => $cats,
                // The most reported category colours the area. Ties go to
                // whichever the query returned first; either is truthful.
                // Grey where nothing has been reported: a colour would claim
                // a dominant category that does not exist.
                'color'      => $cats[0]['color'] ?? '#9aa3a0',
                'top'        => $cats[0]['category'] ?? null,
            ];
        }
        return $out;
    }

    /** Every category and its colour, for the map legend and the pickers. */
    public static function categoryColors(): array
    {
        return Database::all(
            "SELECT id, name, COALESCE(NULLIF(color,''), '#64748b') AS color
               FROM categories WHERE is_active = 1 ORDER BY name");
    }
}
