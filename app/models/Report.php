<?php
/**
 * Report — the four report kinds, built from real rows.
 *
 * Every figure is a SQL aggregate over the live tables. Nothing is simulated:
 * a category with no cases in the period simply does not appear, which is why
 * an empty report is a normal outcome rather than an error.
 *
 * Scope is a barangay id, or null for the whole city. The caller decides;
 * this class never inspects the session, so one method serves every role.
 */
class Report
{
    /**
     * One report, in sections — not four reports behind a dropdown.
     *
     * An administrator asking "how did last month go" wants the case volume,
     * the staff actions, the proceedings, the referrals and the findings in
     * one document they can print. Four separate reports made them generate,
     * read and staple four times, and nothing showed how the parts related.
     */
    public const SECTIONS = [
        'summary'     => 'Executive summary',
        'cases'       => 'Case summary',
        'phases'      => 'Action-phase performance',
        'staff'       => 'Staff action performance',
        'proceedings' => 'Proceedings & monitoring',
        'disposition' => 'Disposition & resolution',
        'escalation'  => 'Escalation & city office referral',
        'geographic'  => 'Geographic summary',
        'ai'          => 'AI categorisation',
        'case_types'  => 'Case types per category',
        'findings'    => 'Governance findings',
    ];

    public const PERIODS = ['Daily', 'Weekly', 'Monthly', 'Quarterly',
                            'Semestral', 'Annually', 'Custom'];

    /**
     * Counts below this are shown as "<5" in any breakdown fine-grained
     * enough to identify somebody. A single case in one category in one
     * barangay in one week is not an aggregate — it is a person.
     */
    public const SUPPRESS_BELOW = 5;

    /**
     * The stages a case is still being worked in.
     *
     * Approving belongs here. A case awaiting the Admin's decision is not an
     * outcome — somebody still has to act on it — and counting it among the
     * archived results would tell an administrator the work was finished
     * when it is in fact sitting on their own desk.
     */
    private const ACTIVE = ['Pending', 'Under Review', 'Intervention', 'Validated',
                            'Scheduling', 'Proceedings', 'Monitoring', 'Withdrawal',
                            'Approving'];

    /** The order cases move through, for the phase-performance section. */
    private const FLOW = ['Pending', 'Under Review', 'Intervention', 'Validated',
                          'Scheduling', 'Proceedings', 'Monitoring', 'Approving'];

    /** How long each period runs. */
    private const SPANS = [
        'Daily'     => 'P1D',
        'Weekly'    => 'P7D',
        'Monthly'   => 'P1M',
        'Quarterly' => 'P3M',
        'Semestral' => 'P6M',
        'Annually'  => 'P1Y',
        // Custom takes both dates as typed; the span is never consulted.
        'Custom'    => 'P1M',
    ];

    /**
     * The window a report covers.
     *
     * A start or an end may be given and the other worked out from the
     * period — Monthly with 1 January gives 1–31 January; an end alone gives
     * the month before it. Neither ends the window today. Both are honoured
     * as typed, since someone who filled in two dates meant them.
     */
    public static function range(string $period, ?string $start = null, ?string $end = null): array
    {
        $period = in_array($period, self::PERIODS, true) ? $period : 'Monthly';
        $span   = new DateInterval(self::SPANS[$period]);

        $startD = self::parse($start);
        $endD   = self::parse($end);

        if ($startD && $endD) {
            // Swapped dates are a slip, not a request for an empty report.
            if ($startD > $endD) [$startD, $endD] = [$endD, $startD];
        } elseif ($startD) {
            // Minus a day, so 1 Jan monthly ends 31 Jan rather than 1 Feb.
            $endD = $startD->add($span)->modify('-1 day');
        } elseif ($endD) {
            // Add the day first, then subtract: going the other way, one
            // month back from 31 March overflows to 3 March, because
            // February has no 31st. From 1 April it lands on 1 March.
            $startD = $endD->modify('+1 day')->sub($span);
        } else {
            $endD   = new DateTimeImmutable('today');
            $startD = $endD->modify('+1 day')->sub($span);
        }

        $sameDay = $startD->format('Y-m-d') === $endD->format('Y-m-d');

        return [
            'from'  => $startD->format('Y-m-d') . ' 00:00:00',
            'to'    => $endD->format('Y-m-d') . ' 23:59:59',
            'days'  => (int) $startD->diff($endD)->days + 1,
            'start' => $startD->format('Y-m-d'),
            'end'   => $endD->format('Y-m-d'),
            'label' => $sameDay
                ? $startD->format('F j, Y')
                : $startD->format('M j, Y') . ' – ' . $endD->format('M j, Y'),
        ];
    }

    private static function parse(?string $d): ?DateTimeImmutable
    {
        $d = trim((string) $d);
        if ($d === '') return null;
        try {
            return new DateTimeImmutable($d);
        } catch (Exception) {
            return null;                        // a typed date that is not one
        }
    }

    /**
     * The whole report, in one pass.
     *
     * Sections are built from the same window and the same scope, so every
     * figure in the document is answering the same question. A section that
     * has nothing to say returns empty and the page omits it — an empty
     * period is a normal outcome, not an error.
     *
     * @param string   $period      Daily … Custom
     * @param int|null $barangayId  null for city-wide; the caller decides,
     *                              this class never inspects the session
     */
    public function build(string $period, ?int $barangayId, array $opts = []): array
    {
        $range = self::range($period, $opts['start'] ?? null, $opts['end'] ?? null);

        $report = [
            'range'       => $range,
            'scope'       => $this->scopeLabel($barangayId, $opts),
            'summary'     => $this->summary($range, $barangayId, $opts),
            'cases'       => $this->caseSummary($range, $barangayId, $opts),
            'phases'      => $this->phasePerformance($range, $barangayId, $opts),
            'staff'       => $this->staffActions($range, $barangayId, $opts),
            'proceedings' => $this->proceedings($range, $barangayId, $opts),
            'disposition' => $this->disposition($range, $barangayId, $opts),
            'escalation'  => $this->escalation($range, $barangayId, $opts),
            'geographic'  => $this->geographic($range, $barangayId, $opts),
            'ai'          => $this->aiSummary($range, $barangayId, $opts),
            'case_types'  => $this->caseTypes($range, $barangayId, $opts),
        ];

        // Findings read the sections rather than the database: a finding that
        // disagreed with the table above it would be worse than no finding.
        $report['findings'] = $this->findings($report);

        return $report;
    }

    /** What the report says it covers, for the cover page and the data notes. */
    private function scopeLabel(?int $barangayId, array $opts): array
    {
        $brgy = $barangayId === null
            ? 'All barangays (city-wide)'
            : (string) (Database::scalar("SELECT name FROM barangays WHERE id = ?", [$barangayId])
                        ?: 'Barangay');

        return [
            'barangay'    => $brgy,
            'record_type' => match ($opts['record_type'] ?? 'both') {
                'complaint' => 'Complaints only',
                'incident'  => 'Incidents only',
                default     => 'Complaints and incidents',
            },
            'category'    => !empty($opts['category'])
                ? (string) Database::scalar("SELECT name FROM categories WHERE id = ?",
                                            [(int) $opts['category']])
                : 'All categories',
            'generated_at' => date('F j, Y · g:i A'),
            'generated_by' => trim((Auth::user()['first_name'] ?? '') . ' '
                                 . (Auth::user()['last_name'] ?? '')) ?: 'System',
        ];
    }

    // ── Scope, applied identically to every section ───────────────────────

    /**
     * The window and the filters, as one WHERE clause.
     *
     * Every section calls this, which is what keeps the sections consistent
     * with each other — and, because the Analytics page calls the same
     * methods, consistent with Analytics too.
     */
    private function where(array $range, ?int $barangayId, array $opts,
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
            $sql .= " AND c.category_id = ?";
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

    // ── 2 · Executive summary ─────────────────────────────────────────────

    private function summary(array $range, ?int $b, array $o): array
    {
        [$w, $p] = $this->where($range, $b, $o);

        $row = Database::one(
            "SELECT COUNT(*) AS total,
                    SUM(c.case_type = 'complaint') AS complaints,
                    SUM(c.case_type = 'incident')  AS incidents,
                    SUM(c.phase IN ('Validated','Scheduling','Proceedings','Monitoring',
                                    'Approving','Disposed','Archived')) AS validated,
                    SUM(c.phase IN ('Pending','Under Review','Intervention','Validated',
                                    'Scheduling','Proceedings','Monitoring','Withdrawal')) AS ongoing,
                    SUM(c.sub_status = 'Resolved'  AND c.phase IN ('Disposed','Archived')) AS resolved,
                    SUM(c.sub_status = 'Escalated' AND c.phase IN ('Disposed','Archived')) AS referred,
                    SUM(c.phase = 'Withdrawal') AS withdrawn,
                    SUM(c.phase = 'Archived')   AS archived
               FROM complaints c{$w}", $p) ?: [];

        foreach ($row as $k => $v) $row[$k] = (int) $v;

        // Said plainly, and only what the numbers support. A sentence that
        // drew a conclusion would be the report arguing rather than reporting.
        $row['observation'] = $row['total'] === 0
            ? 'No complaints or incidents were recorded during the selected period.'
            : sprintf(
                'During the selected period, %d %s recorded, of which %d %s validated. '
                . '%d %s currently being worked on and %d %s reached the archive.',
                $row['total'], $row['total'] === 1 ? 'case was' : 'cases were',
                $row['validated'], $row['validated'] === 1 ? 'was' : 'were',
                $row['ongoing'], $row['ongoing'] === 1 ? 'case is' : 'cases are',
                $row['archived'], $row['archived'] === 1 ? 'case has' : 'cases have');

        return $row;
    }

    // ── 3 · Case summary ──────────────────────────────────────────────────

    private function caseSummary(array $range, ?int $b, array $o): array
    {
        [$w, $p] = $this->where($range, $b, $o);

        $rows = Database::all(
            "SELECT c.phase, COALESCE(c.sub_status,'—') AS sub, COUNT(*) AS n
               FROM complaints c{$w}
              GROUP BY c.phase, c.sub_status", $p);

        // Active stages and archived outcomes are kept apart deliberately: a
        // case in Monitoring and a case archived as Invalid are not the same
        // kind of number, and adding them produces a total nobody can use.
        $active = [];
        $ended  = [];
        foreach ($rows as $r) {
            $n = (int) $r['n'];
            if (in_array($r['phase'], self::ACTIVE, true)) {
                $active[$r['phase']] = ($active[$r['phase']] ?? 0) + $n;
            } else {
                $key = $r['phase'] . ($r['sub'] !== '—' ? ' · ' . $r['sub'] : '');
                $ended[$key] = ($ended[$key] ?? 0) + $n;
            }
        }
        ksort($ended);
        return ['active' => $active, 'ended' => $ended];
    }

    // ── 4 · Action-phase performance ──────────────────────────────────────

    /**
     * How cases moved, and where they are stuck.
     *
     * "Entered" counts arrivals recorded on the timeline within the window,
     * not cases created in it — a case filed in July and validated in August
     * entered Validated in August, and a report that missed it would tell the
     * reader August was quieter than it was.
     */
    private function phasePerformance(array $range, ?int $b, array $o): array
    {
        [$w, $p] = $this->where($range, $b, $o, 'cu.created_at');

        $entered = [];
        foreach (Database::all(
            "SELECT cu.to_status AS stage, COUNT(*) AS n
               FROM complaint_updates cu
               JOIN complaints c ON c.id = cu.complaint_id{$w}
                AND cu.to_status IS NOT NULL
              GROUP BY cu.to_status", $p) as $r) {
            // to_status carries 'Stage / Sub-status'; the stage is the part
            // this section reports on.
            $stage = trim(explode('/', $r['stage'])[0]);
            $entered[$stage] = ($entered[$stage] ?? 0) + (int) $r['n'];
        }

        [$w2, $p2] = $this->where($range, $b, $o);
        $remaining = [];
        foreach (Database::all(
            "SELECT c.phase, COUNT(*) AS n,
                    AVG(DATEDIFF(NOW(), COALESCE(c.stage_entered_at, c.created_at))) AS avg_days
               FROM complaints c{$w2}
              GROUP BY c.phase", $p2) as $r) {
            $remaining[$r['phase']] = ['n' => (int) $r['n'], 'avg_days' => round((float) $r['avg_days'], 1)];
        }

        $out = [];
        foreach (self::FLOW as $stage) {
            $in   = $entered[$stage] ?? 0;
            $left = $remaining[$stage]['n'] ?? 0;
            if ($in === 0 && $left === 0) continue;
            $out[] = [
                'stage'     => $stage,
                'entered'   => $in,
                // Processed is what moved on: arrivals less what is still
                // sitting there. Never negative — a case can be counted as
                // arriving in a window it has since left.
                'processed' => max(0, $in - $left),
                'remaining' => $left,
                'avg_days'  => $remaining[$stage]['avg_days'] ?? 0.0,
            ];
        }

        // Returned cases are their own signal: an approval sent back is work
        // that has to be redone, and it belongs in a bottleneck section.
        $returned = (int) Database::scalar(
            "SELECT COUNT(*) FROM complaint_updates cu
               JOIN complaints c ON c.id = cu.complaint_id{$w}
                AND cu.action = 'phase_change' AND cu.to_status LIKE '%Returned%'", $p);

        return ['flow' => $out, 'returned' => $returned];
    }

    // ── 5 · Staff action performance ──────────────────────────────────────

    /**
     * What each staff member did, not how many cases they closed.
     *
     * Counting resolutions rewards picking easy cases. A boundary dispute
     * needing three hearings and two site visits may end up referred rather
     * than resolved, and by a resolution count the officer who handled it
     * looks idle. So the action columns come first and the outcome columns
     * sit apart, and nothing here ranks anybody.
     */
    private function staffActions(array $range, ?int $b, array $o): array
    {
        [$w, $p] = $this->where($range, $b, $o, 'cu.created_at');

        $rows = Database::all(
            "SELECT cu.actor_id,
                    CONCAT(u.first_name,' ',u.last_name) AS staff,
                    u.role,
                    SUM(cu.action = 'validate')          AS validated,
                    SUM(cu.action = 'raise')             AS raised,
                    SUM(cu.action = 'intervene')         AS intervened,
                    SUM(cu.action = 'recategorize')      AS recategorized,
                    SUM(cu.action = 'proceed')           AS proceedings,
                    SUM(cu.action = 'monitor')           AS monitoring,
                    SUM(cu.action = 'withdraw_decision') AS withdrawals,
                    SUM(cu.action IN ('dispose','complete')) AS disposed,
                    SUM(cu.action = 'approve')           AS approved,
                    SUM(cu.action = 'undo' OR cu.action = 'redo') AS reworked,
                    COUNT(*)                             AS actions,
                    COUNT(DISTINCT cu.complaint_id)      AS cases_touched
               FROM complaint_updates cu
               JOIN complaints c ON c.id = cu.complaint_id
               JOIN users u ON u.id = cu.actor_id{$w}
                AND u.role IN ('employee','admin','superadmin')
              GROUP BY cu.actor_id, staff, u.role
              ORDER BY staff", $p);

        // Assignment is a standing fact about a case rather than an action on
        // the timeline, so it is counted separately.
        [$w2, $p2] = $this->where($range, $b, $o);
        $assigned = [];
        foreach (Database::all(
            "SELECT c.assigned_to AS id, COUNT(*) AS n FROM complaints c{$w2}
              AND c.assigned_to IS NOT NULL GROUP BY c.assigned_to", $p2) as $r) {
            $assigned[(int) $r['id']] = (int) $r['n'];
        }

        foreach ($rows as &$r) {
            foreach ($r as $k => $v) {
                if (!in_array($k, ['staff', 'role', 'actor_id'], true)) $r[$k] = (int) $v;
            }
            $r['assigned'] = $assigned[(int) $r['actor_id']] ?? 0;
        }
        unset($r);

        return $rows;
    }

    // ── 6 · Proceedings & monitoring ──────────────────────────────────────

    private function proceedings(array $range, ?int $b, array $o): array
    {
        [$w, $p] = $this->where($range, $b, $o, 'ps.created_at');

        $byType = [];
        foreach (Database::all(
            "SELECT ps.proceeding_type AS t, COUNT(*) AS n
               FROM proceeding_sheets ps
               JOIN complaints c ON c.id = ps.complaint_id{$w}
              GROUP BY ps.proceeding_type ORDER BY n DESC", $p) as $r) {
            $byType[$r['t']] = (int) $r['n'];
        }

        $total = array_sum($byType);

        $cases = (int) Database::scalar(
            "SELECT COUNT(DISTINCT ps.complaint_id)
               FROM proceeding_sheets ps
               JOIN complaints c ON c.id = ps.complaint_id{$w}", $p);

        $multi = (int) Database::scalar(
            "SELECT COUNT(*) FROM (
                SELECT ps.complaint_id
                  FROM proceeding_sheets ps
                  JOIN complaints c ON c.id = ps.complaint_id{$w}
                 GROUP BY ps.complaint_id HAVING COUNT(*) > 1) x", $p);

        [$wa, $pa] = $this->where($range, $b, $o, 'a.created_at');
        $reschedules = (int) Database::scalar(
            "SELECT COUNT(*) FROM appointments a
               JOIN complaints c ON c.id = a.complaint_id{$wa}
                AND a.status IN ('Reschedule Requested','Rescheduled')", $pa);

        // Monitoring, from the sheets that record it.
        [$wm, $pm] = $this->where($range, $b, $o, 'r.created_at');
        $monitoring = (int) Database::scalar(
            "SELECT COUNT(*) FROM iir_records r
               JOIN complaints c ON c.id = r.complaint_id{$wm}", $pm);

        [$w2, $p2] = $this->where($range, $b, $o);
        $inMonitoring = (int) Database::scalar(
            "SELECT COUNT(*) FROM complaints c{$w2} AND c.phase = 'Monitoring'", $p2);
        $readyToDispose = (int) Database::scalar(
            "SELECT COUNT(*) FROM complaints c{$w2} AND c.phase = 'Approving'", $p2);
        $avgMonitorDays = (float) Database::scalar(
            "SELECT AVG(DATEDIFF(NOW(), COALESCE(c.stage_entered_at, c.created_at)))
               FROM complaints c{$w2} AND c.phase = 'Monitoring'", $p2);

        return [
            'total'            => $total,
            'by_type'          => $byType,
            'cases'            => $cases,
            'multi'            => $multi,
            'avg_per_case'     => $cases ? round($total / $cases, 2) : 0.0,
            'reschedules'      => $reschedules,
            'monitoring_acts'  => $monitoring,
            'in_monitoring'    => $inMonitoring,
            'ready_to_dispose' => $readyToDispose,
            'avg_monitor_days' => round($avgMonitorDays, 1),
        ];
    }

    // ── 7 · Disposition & resolution ──────────────────────────────────────

    private function disposition(array $range, ?int $b, array $o): array
    {
        [$w, $p] = $this->where($range, $b, $o);

        $verdicts = [];
        foreach (Database::all(
            "SELECT c.sub_status AS v, c.phase, COUNT(*) AS n
               FROM complaints c{$w} AND c.phase IN ('Disposed','Archived')
                AND c.sub_status IS NOT NULL
              GROUP BY c.sub_status, c.phase", $p) as $r) {
            $verdicts[$r['v']][$r['phase']] = (int) $r['n'];
        }

        $total    = (int) Database::scalar("SELECT COUNT(*) FROM complaints c{$w}", $p);
        $resolved = (int) Database::scalar(
            "SELECT COUNT(*) FROM complaints c{$w}
              AND c.sub_status = 'Resolved' AND c.phase IN ('Disposed','Archived')", $p);

        // Time to resolution, from filing to the stage the verdict was
        // recorded in. Only cases that actually reached it are averaged —
        // including the unresolved would drag the figure toward the age of
        // the backlog rather than the length of the work.
        $avgDays = (float) Database::scalar(
            "SELECT AVG(DATEDIFF(COALESCE(c.disposed_at, c.closed_at, NOW()), c.created_at))
               FROM complaints c{$w}
              AND c.sub_status = 'Resolved' AND c.phase IN ('Disposed','Archived')", $p);

        $byCategory = Database::all(
            "SELECT COALESCE(cat.name,'Uncategorized') AS category,
                    COUNT(*) AS total_,
                    SUM(c.sub_status = 'Resolved' AND c.phase IN ('Disposed','Archived')) AS resolved
               FROM complaints c
               LEFT JOIN categories cat ON cat.id = c.category_id{$w}
              GROUP BY category ORDER BY total_ DESC", $p);

        foreach ($byCategory as &$r) {
            $r['total_']   = (int) $r['total_'];
            $r['resolved'] = (int) $r['resolved'];
            $r['rate']     = $r['total_'] ? round($r['resolved'] / $r['total_'] * 100, 1) : 0.0;
        }
        unset($r);

        return [
            'verdicts'    => $verdicts,
            'resolved'    => $resolved,
            'total'       => $total,
            'rate'        => $total ? round($resolved / $total * 100, 1) : 0.0,
            'avg_days'    => round($avgDays, 1),
            'by_category' => $byCategory,
        ];
    }

    // ── 8 · Escalation & city office referral ─────────────────────────────

    /**
     * Escalated and Referred are not the same thing, and the section says so.
     *
     * Escalated is the barangay deciding a case needs a higher office.
     * Referred is that decision approved and the case actually sent. A report
     * that merged them would claim work had left the barangay when it was
     * still sitting on somebody's desk awaiting approval.
     */
    private function escalation(array $range, ?int $b, array $o): array
    {
        [$w, $p] = $this->where($range, $b, $o);

        $awaiting = (int) Database::scalar(
            "SELECT COUNT(*) FROM complaints c{$w}
              AND c.phase = 'Approving' AND c.pending_verdict = 'Escalated'", $p);

        $referred = (int) Database::scalar(
            "SELECT COUNT(*) FROM complaints c{$w}
              AND c.phase IN ('Disposed','Archived') AND c.sub_status = 'Escalated'", $p);

        // One case can name several offices on one line, so the field is
        // split back apart — otherwise "City Health Office, City Legal
        // Office" would be reported as a single office nobody can act on.
        $offices = [];
        foreach (Database::all(
            "SELECT c.forwarded_agency AS agency, COALESCE(cat.name,'Uncategorized') AS category
               FROM complaints c
               LEFT JOIN categories cat ON cat.id = c.category_id{$w}
              AND c.forwarded_agency IS NOT NULL AND c.forwarded_agency <> ''
                AND c.phase IN ('Disposed','Archived') AND c.sub_status = 'Escalated'", $p) as $r) {
            // The contact, appended after an em dash when one was recorded,
            // is a person and never appears in a report.
            $line = explode('—', $r['agency'])[0];
            foreach (explode(',', $line) as $a) {
                $a = trim($a);
                if ($a === '') continue;
                $offices[$a]['n'] = ($offices[$a]['n'] ?? 0) + 1;
                $offices[$a]['cats'][$r['category']] = ($offices[$a]['cats'][$r['category']] ?? 0) + 1;
            }
        }

        $totalRefs = array_sum(array_column($offices, 'n'));
        $rows = [];
        foreach ($offices as $name => $d) {
            arsort($d['cats']);
            $rows[] = [
                'office'  => $name,
                'cases'   => $d['n'],
                'share'   => $totalRefs ? round($d['n'] / $totalRefs * 100, 1) : 0.0,
                'top'     => implode(', ', array_slice(array_keys($d['cats']), 0, 2)),
            ];
        }
        usort($rows, fn ($x, $y) => $y['cases'] <=> $x['cases']);

        return [
            'awaiting' => $awaiting,
            'referred' => $referred,
            'offices'  => $rows,
        ];
    }

    // ── 10 · Geographic summary ───────────────────────────────────────────

    /**
     * Where cases came from, at barangay level and no finer.
     *
     * Deliberately no coordinates, no addresses, no individual markers. A map
     * pin on a complaint is the complainant's house, and a report circulated
     * in a meeting should not be able to point at it.
     */
    private function geographic(array $range, ?int $b, array $o): array
    {
        [$w, $p] = $this->where($range, $b, $o);

        $rows = Database::all(
            "SELECT bg.name AS barangay, COUNT(*) AS total_,
                    SUM(c.phase IN ('Validated','Scheduling','Proceedings','Monitoring',
                                    'Approving','Disposed','Archived')) AS validated
               FROM complaints c
               JOIN barangays bg ON bg.id = c.barangay_id{$w}
              GROUP BY bg.name ORDER BY total_ DESC", $p);

        $grand = 0;
        foreach ($rows as &$r) {
            $r['total_']    = (int) $r['total_'];
            $r['validated'] = (int) $r['validated'];
            $grand += $r['total_'];
        }
        unset($r);

        foreach ($rows as &$r) {
            $r['share'] = $grand ? round($r['total_'] / $grand * 100, 1) : 0.0;
            // The top category for each barangay, suppressed when the count
            // is small enough to point at somebody.
            $top = Database::all(
                "SELECT COALESCE(cat.name,'Uncategorized') AS category, COUNT(*) AS n
                   FROM complaints c
                   LEFT JOIN categories cat ON cat.id = c.category_id
                   JOIN barangays bg ON bg.id = c.barangay_id{$w} AND bg.name = ?
                  GROUP BY category ORDER BY n DESC LIMIT 3",
                array_merge($p, [$r['barangay']]));
            $r['top'] = array_map(static fn ($t) => [
                'category' => $t['category'],
                'n'        => (int) $t['n'] < self::SUPPRESS_BELOW ? null : (int) $t['n'],
            ], $top);
        }
        unset($r);

        return $rows;
    }

    // ── Case types per category ───────────────────────────────────────────

    /**
     * How many cases of each case type, inside each category — "Barangay
     * Tanod: Theft 5, Physical Altercation 2". Counted on the case's own
     * (primary) category, so every case is counted exactly once and the
     * types of a category add up to its total. Every active type of a
     * category with cases is listed, at 0 when none came in, so the list
     * shows what did NOT happen too; cases whose type is not set yet are
     * counted on their own line rather than dropped.
     */
    private function caseTypes(array $range, ?int $b, array $o): array
    {
        [$w, $p] = $this->where($range, $b, $o);

        // Cases in range with no type yet get the one their keywords point
        // to first (as the case lists do), so the count reads the same data.
        CaseAssessment::withTypes(Database::all(
            "SELECT c.id, c.category_id, c.narration, c.case_class, c.form_status
               FROM complaints c{$w}
                AND (c.case_class IS NULL OR c.case_class = '')
                AND c.form_status IN ('none','draft') AND c.category_id IS NOT NULL", $p));

        // Grouped over a derived table, so the query is valid in every SQL
        // mode (ONLY_FULL_GROUP_BY included).
        $rows = Database::all(
            "SELECT x.category_id, x.category, x.department, x.case_type, COUNT(*) AS n
               FROM (SELECT c.category_id, cat.name AS category, cat.department,
                            NULLIF(TRIM(c.case_class), '') AS case_type
                       FROM complaints c
                       LEFT JOIN categories cat ON cat.id = c.category_id{$w}) x
              GROUP BY x.category_id, x.category, x.department, x.case_type", $p);

        $out = [];
        foreach ($rows as $r) {
            $cid = (int) $r['category_id'];
            if (!isset($out[$cid])) {
                $out[$cid] = ['category' => $r['category'] ?: 'Uncategorized',
                              'department' => (string) ($r['department'] ?? ''),
                              'total' => 0, 'types' => [], 'unset' => 0];
            }
            $n = (int) $r['n'];
            $out[$cid]['total'] += $n;
            if ($r['case_type'] === null) {
                $out[$cid]['unset'] += $n;
            } else {
                // Matched without regard to case, so "theft" typed by hand
                // joins "Theft" rather than becoming a second line.
                $key = mb_strtolower($r['case_type']);
                $out[$cid]['types'][$key]['name'] = $out[$cid]['types'][$key]['name'] ?? $r['case_type'];
                $out[$cid]['types'][$key]['n']    = ($out[$cid]['types'][$key]['n'] ?? 0) + $n;
            }
        }

        if ($out) {
            $ids = array_filter(array_keys($out));
            if ($ids) {
                foreach (Database::all(
                    "SELECT category_id, name FROM case_classes
                      WHERE is_active = 1 AND category_id IN (" . implode(',', array_map('intval', $ids)) . ")
                      ORDER BY sort_order, name") as $t) {
                    $key = mb_strtolower($t['name']);
                    $cid = (int) $t['category_id'];
                    if (isset($out[$cid]['types'][$key])) {
                        $out[$cid]['types'][$key]['name'] = $t['name'];
                    } else {
                        $out[$cid]['types'][$key] = ['name' => $t['name'], 'n' => 0];
                    }
                }
            }
        }

        foreach ($out as &$cat) {
            $types = array_values($cat['types']);
            usort($types, fn($x, $y) => [$y['n'], $x['name']] <=> [$x['n'], $y['name']]);
            $cat['types'] = $types;
        }
        unset($cat);
        uasort($out, fn($x, $y) => [$y['total'], $x['category']] <=> [$x['total'], $y['category']]);

        return array_values($out);
    }

    // ── 11 · AI categorisation ────────────────────────────────────────────

    /**
     * How often the machine was right, measured against what staff did next.
     *
     * "Accepted" means the category the case ended up with is the one that
     * was suggested. "Modified" means staff changed it. Both are read from
     * the case rather than from the AI log, because what matters is the
     * category the barangay is working to, not what the model returned.
     */
    private function aiSummary(array $range, ?int $b, array $o): array
    {
        [$w, $p] = $this->where($range, $b, $o);

        $row = Database::one(
            "SELECT COUNT(*) AS total_,
                    SUM(c.ai_category_id IS NOT NULL)   AS ai_classified,
                    SUM(c.auto_category_id IS NOT NULL) AS keyword_classified,
                    SUM(c.recategorized_at IS NOT NULL) AS corrected,
                    SUM(c.category_id IS NULL)          AS uncategorized,
                    AVG(c.ai_confidence)                AS avg_confidence
               FROM complaints c{$w}", $p) ?: [];

        $suggested = (int) Database::scalar(
            "SELECT COUNT(*) FROM complaints c{$w}
              AND COALESCE(c.ai_category_id, c.auto_category_id) IS NOT NULL", $p);

        $accepted = (int) Database::scalar(
            "SELECT COUNT(*) FROM complaints c{$w}
              AND c.category_id = COALESCE(c.ai_category_id, c.auto_category_id)", $p);

        return [
            'total'          => (int) ($row['total_'] ?? 0),
            'ai'             => (int) ($row['ai_classified'] ?? 0),
            'keyword'        => (int) ($row['keyword_classified'] ?? 0),
            'suggested'      => $suggested,
            'accepted'       => $accepted,
            'modified'       => max(0, $suggested - $accepted),
            'corrected'      => (int) ($row['corrected'] ?? 0),
            'uncategorized'  => (int) ($row['uncategorized'] ?? 0),
            'acceptance'     => $suggested ? round($accepted / $suggested * 100, 1) : 0.0,
            'avg_confidence' => round((float) ($row['avg_confidence'] ?? 0) * 100, 1),
        ];
    }

    // ── 12 · Governance findings ──────────────────────────────────────────

    /**
     * Descriptive, never prescriptive.
     *
     * Each finding restates something a table above already shows. The report
     * is evidence for a decision, not the decision — a line telling the
     * barangay what to do would be this class exceeding what the data says.
     */
    private function findings(array $r): array
    {
        $out = [];

        $cat = $r['disposition']['by_category'][0] ?? null;
        if ($cat && $cat['total_'] > 0) {
            $out[] = sprintf('The most frequent concern was %s, with %d %s (%s%% resolved).',
                $cat['category'], $cat['total_'], $cat['total_'] === 1 ? 'case' : 'cases', $cat['rate']);
        }

        // The stage holding the most cases the longest is where the queue is.
        $worst = null;
        foreach ($r['phases']['flow'] as $f) {
            if ($f['remaining'] > 0 && ($worst === null || $f['avg_days'] > $worst['avg_days'])) {
                $worst = $f;
            }
        }
        if ($worst) {
            $out[] = sprintf('Cases have waited longest at %s — %d remaining, averaging %s days in that stage.',
                $worst['stage'], $worst['remaining'], $worst['avg_days']);
        }

        if (($r['phases']['returned'] ?? 0) > 0) {
            $out[] = sprintf('%d %s returned to staff after review, indicating work that had to be revised.',
                $r['phases']['returned'], $r['phases']['returned'] === 1 ? 'case was' : 'cases were');
        }

        $office = $r['escalation']['offices'][0] ?? null;
        if ($office) {
            $out[] = sprintf('%s received the most referrals — %d of them (%s%%), mainly %s.',
                $office['office'], $office['cases'], $office['share'], $office['top']);
        }

        if (($r['escalation']['awaiting'] ?? 0) > 0) {
            $out[] = sprintf('%d escalated %s awaiting referral confirmation and %s not yet been sent.',
                $r['escalation']['awaiting'],
                $r['escalation']['awaiting'] === 1 ? 'case is' : 'cases are',
                $r['escalation']['awaiting'] === 1 ? 'has' : 'have');
        }

        if (($r['ai']['suggested'] ?? 0) > 0) {
            $out[] = sprintf('Automatic categorisation was accepted unchanged in %s%% of the %d cases it suggested a category for.',
                $r['ai']['acceptance'], $r['ai']['suggested']);
        }

        if (($r['proceedings']['multi'] ?? 0) > 0) {
            $out[] = sprintf('%d %s required more than one proceeding, averaging %s per case.',
                $r['proceedings']['multi'], $r['proceedings']['multi'] === 1 ? 'case' : 'cases',
                $r['proceedings']['avg_per_case']);
        }

        return $out;
    }

    /** The agencies cases have actually been sent to, for the filter. */
    public function agencies(?int $barangayId): array
    {
        $sql = "SELECT DISTINCT forwarded_agency FROM complaints
                 WHERE forwarded_agency IS NOT NULL AND forwarded_agency <> ''";
        $params = [];
        if ($barangayId !== null) {
            $sql .= " AND barangay_id = ?";
            $params[] = $barangayId;
        }

        $out = [];
        foreach (Database::all($sql . " ORDER BY forwarded_agency", $params) as $r) {
            foreach (explode(',', explode('—', $r['forwarded_agency'])[0]) as $a) {
                $a = trim($a);
                if ($a !== '') $out[$a] = true;
            }
        }
        ksort($out);
        return array_keys($out);
    }

    /**
     * Record that a report was generated.
     *
     * The filters, never the figures: storing the numbers would freeze them
     * against a database that legitimately changes as cases progress, and a
     * stored total that no longer matches the live one is worse than none.
     * Regenerating with these filters is what reproduces the report.
     */
    public function record(array $range, ?int $barangayId, array $opts, string $format = 'screen'): int
    {
        Database::run(
            "INSERT INTO report_runs
                (barangay_id, period_label, period_type, date_from, date_to,
                 record_type, filters, format, generated_by)
             VALUES (?,?,?,?,?,?,?,?,?)",
            [
                $barangayId,
                $range['label'],
                $opts['period'] ?? 'Monthly',
                $range['start'],
                $range['end'],
                in_array($opts['record_type'] ?? 'both', ['complaint','incident'], true)
                    ? $opts['record_type'] : 'both',
                json_encode(array_intersect_key($opts,
                    array_flip(['category','phase','outcome','agency','record_type','period']))),
                in_array($format, ['screen','pdf','print'], true) ? $format : 'screen',
                Auth::id(),
            ]
        );
        return Database::lastId();
    }

    /** Recent runs, for the history table. */
    public function history(?int $barangayId, int $limit = 15): array
    {
        $sql = "SELECT rr.*, bg.name AS barangay_name,
                       CONCAT(u.first_name,' ',u.last_name) AS generated_by_name
                  FROM report_runs rr
                  LEFT JOIN barangays bg ON bg.id = rr.barangay_id
                  LEFT JOIN users u ON u.id = rr.generated_by";
        $params = [];
        if ($barangayId !== null) {
            $sql .= " WHERE rr.barangay_id = ?";
            $params[] = $barangayId;
        }
        return Database::all($sql . " ORDER BY rr.generated_at DESC LIMIT " . (int) $limit, $params);
    }
}
