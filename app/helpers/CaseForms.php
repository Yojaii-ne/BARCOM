<?php
/**
 * CaseForms — the official forms generated when staff press Submit.
 *
 *   Proceeding Sheet   Proceed, Reschedule, Edit (the Proceeding Sheet), and
 *                      Confirm on a Scheduling case
 *   Monitoring Sheet   Monitor
 *   Escalation Form    Complete, with "Escalated" chosen
 *   Resolution Form    Complete, with "Resolved" chosen
 *
 * What was entered is copied into the form at the moment of Submit, so the
 * printed form always says what was submitted, even if the case moves on.
 * Every form starts as a DRAFT and prints watermarked until an authorised
 * staff member approves it — it is supervised before it goes to the City.
 */
class CaseForms
{
    public const KINDS = [
        'proceeding' => 'Proceeding Sheet',
        'monitoring' => 'Monitoring Sheet',
        'escalation' => 'Escalation Form',
        'resolution' => 'Resolution Form',
    ];

    /** Called by CaseAction after a successful Submit. */
    public static function capture(array $complaint, string $action, string $kind,
                                   array $post, ?int $updateId): ?int
    {
        $id    = (int) $complaint['id'];
        $phase = (string) ($complaint['phase'] ?? '');
        $form  = null;
        $data  = [];

        if ($kind === 'proceed' || ($action === 'Confirm' && $phase === 'Scheduling')) {
            $ps = Database::one(
                "SELECT * FROM proceeding_sheets WHERE complaint_id = ? ORDER BY id DESC LIMIT 1", [$id]);
            if (!$ps) return null;
            $form = 'proceeding';
            $data = [
                'proceeding_type'   => $ps['proceeding_type'],
                'scheduled_date'    => $ps['scheduled_date'],
                'scheduled_time'    => $ps['scheduled_time'],
                'place'             => $ps['place_of_meeting'],
                'officials'         => $ps['officials'],
                'complainant_side'  => $ps['complainant_side'],
                'respondent_side'   => $ps['respondent_side'],
                'witnesses'         => $ps['witnesses'],
                'state_as'          => $action === 'Confirm' ? 'Confirmed' : $ps['state_as'],
                'reschedule_reason' => $ps['reschedule_reason'],
            ];
        } elseif ($kind === 'monitor') {
            $ms = Database::one(
                "SELECT * FROM iir_records WHERE complaint_id = ? ORDER BY id DESC LIMIT 1", [$id]);
            if (!$ms) return null;
            $form = 'monitoring';
            $data = [
                'proceeding_type'  => $ms['proceeding_type'],
                'date_conducted'   => $ms['date_conducted'],
                'place'            => $ms['place_conducted'],
                'complainant_side' => $ms['complainant_side'],
                'respondent_side'  => $ms['respondent_side'],
                'witnesses'        => $ms['witnesses'],
                'statements'       => $ms['statements'],
                'findings'         => $ms['findings'],
                'recommendation'   => $ms['recommendation'],
            ];
        } elseif ($action === 'Confirm' && $phase === 'Approving') {
            // Confirming the verdict on an Approving case. The verdict was
            // chosen earlier in Complete, so it is read from the case as it
            // stood before this Submit.
            $verdict = (string) ($complaint['pending_verdict'] ?? '');
            if ($verdict === '') {
                $verdict = match ($complaint['disposition_type'] ?? '') {
                    'Escalate' => 'Escalated', 'Resolve' => 'Resolved', default => '',
                };
            }
            if ($verdict === 'Escalated') {
                $parts = explode(' — ', (string) ($complaint['forwarded_agency'] ?? ''), 2);
                $form  = 'escalation';
                $data  = ['offices' => trim($parts[0]), 'contact' => trim($parts[1] ?? '')];
            } elseif ($verdict === 'Resolved') {
                $form = 'resolution';
            } else {
                return null;   // Discarded / Dismissed have no form
            }
            $data['state_as'] = 'Approved';
        } elseif ($kind === 'complete') {
            $verdict = (string) ($post['dispose_as'] ?? '');
            if ($verdict === 'Escalated') {
                $form = 'escalation';
                $data = [
                    'offices' => implode(', ', self::names($post['agency'] ?? [])),
                    'contact' => implode(', ', self::names($post['agency_staff'] ?? [])),
                ];
            } elseif ($verdict === 'Resolved') {
                $form = 'resolution';
            } else {
                return null;
            }
            $data['state_as'] = (string) ($post['state_as'] ?? 'For Approval');
        }

        if ($form === null) return null;

        $data += [
            'action'      => $action,
            'stage'       => trim($phase . (!empty($complaint['sub_status']) ? ' · ' . $complaint['sub_status'] : '')),
            'note'        => trim((string) ($post['note'] ?? '')),
            'prepared_by' => self::userName((int) Auth::id()),
            'position'    => (string) Database::scalar("SELECT position FROM users WHERE id = ?", [(int) Auth::id()]),
            'prepared_at' => date('Y-m-d H:i:s'),
        ];

        // Confirming without a note keeps the terms or reason written when
        // the verdict was first submitted, so the form is never left blank.
        if ($data['note'] === '' && $action === 'Confirm') {
            $prev = Database::scalar(
                "SELECT data FROM case_forms WHERE complaint_id = ? AND kind = ? ORDER BY id DESC LIMIT 1",
                [$id, $form]);
            $data['note'] = (string) ((json_decode((string) $prev, true) ?: [])['note'] ?? '');
        }

        Database::run(
            "INSERT INTO case_forms (complaint_id, update_id, kind, data, created_by) VALUES (?, ?, ?, ?, ?)",
            [$id, $updateId, $form, json_encode($data, JSON_UNESCAPED_UNICODE), Auth::id()]);
        return Database::lastId();
    }

    /** @return array<int, array> newest first, data decoded */
    public static function forCase(int $complaintId): array
    {
        $rows = Database::all(
            "SELECT f.*, CONCAT(a.first_name, ' ', a.last_name) AS approver_name, a.position AS approver_position
               FROM case_forms f LEFT JOIN users a ON a.id = f.approved_by
              WHERE f.complaint_id = ? ORDER BY f.id DESC", [$complaintId]);
        foreach ($rows as &$r) {
            $r['data'] = json_decode((string) $r['data'], true) ?: [];
        }
        return $rows;
    }

    public static function find(int $formId): ?array
    {
        $r = Database::one(
            "SELECT f.*, CONCAT(a.first_name, ' ', a.last_name) AS approver_name, a.position AS approver_position
               FROM case_forms f LEFT JOIN users a ON a.id = f.approved_by WHERE f.id = ?", [$formId]);
        if ($r) $r['data'] = json_decode((string) $r['data'], true) ?: [];
        return $r ?: null;
    }

    public static function approve(array $form): void
    {
        Database::run(
            "UPDATE case_forms SET status = 'approved', approved_by = ?, approved_at = NOW()
              WHERE id = ? AND status = 'draft'", [Auth::id(), (int) $form['id']]);
        (new Complaint())->addUpdate((int) $form['complaint_id'], 'assessment', null, null, null,
            self::KINDS[$form['kind']] . ' approved — now official.', null, null,
            self::KINDS[$form['kind']] . ' approved');
    }

    public static function reopen(array $form): void
    {
        Database::run(
            "UPDATE case_forms SET status = 'draft', approved_by = NULL, approved_at = NULL WHERE id = ?",
            [(int) $form['id']]);
        (new Complaint())->addUpdate((int) $form['complaint_id'], 'assessment', null, null, null,
            self::KINDS[$form['kind']] . ' returned to draft.', null, null,
            self::KINDS[$form['kind']] . ' reopened');
    }

    private static function names(mixed $raw): array
    {
        if (!is_array($raw)) $raw = [$raw];
        return array_values(array_unique(array_filter(array_map(
            static fn($n) => trim(preg_replace('/\s+/', ' ', (string) $n)), $raw))));
    }

    private static function userName(int $id): string
    {
        return $id ? (string) Database::scalar(
            "SELECT CONCAT(first_name, ' ', last_name) FROM users WHERE id = ?", [$id]) : '';
    }

    // ── For the Entry List overview ───────────────────────────────────────

    /**
     * Newest generated forms on these cases, with what the label needs.
     * @param int[] $caseIds  the cases on the list (already permission-filtered)
     */
    public static function recentFor(array $caseIds, int $limit = 6): array
    {
        $caseIds = array_values(array_filter(array_map('intval', $caseIds)));
        if (!$caseIds) return [];
        $in = implode(',', array_fill(0, count($caseIds), '?'));
        $rows = Database::all(
            "SELECT f.id, f.complaint_id, f.kind, f.status, f.data, f.created_at,
                    c.tracking_no, cat.name AS category_name
               FROM case_forms f
               JOIN complaints c ON c.id = f.complaint_id
               LEFT JOIN categories cat ON cat.id = c.category_id
              WHERE f.complaint_id IN ($in)
              ORDER BY f.id DESC LIMIT " . max(1, $limit), $caseIds);
        foreach ($rows as &$r) {
            $r['data']  = json_decode((string) $r['data'], true) ?: [];
            $r['label'] = self::label($r);
        }
        return $rows;
    }

    /** The newest form per case: complaint_id => row. */
    public static function latestPerCase(array $caseIds): array
    {
        $caseIds = array_values(array_filter(array_map('intval', $caseIds)));
        if (!$caseIds) return [];
        $in = implode(',', array_fill(0, count($caseIds), '?'));
        $out = [];
        foreach (Database::all(
            "SELECT f.id, f.complaint_id, f.kind, f.status, f.data, cat.name AS category_name
               FROM case_forms f
               JOIN (SELECT complaint_id, MAX(id) AS id FROM case_forms
                      WHERE complaint_id IN ($in) GROUP BY complaint_id) last ON last.id = f.id
               JOIN complaints c ON c.id = f.complaint_id
               LEFT JOIN categories cat ON cat.id = c.category_id", $caseIds) as $r) {
            $r['data']  = json_decode((string) $r['data'], true) ?: [];
            $r['label'] = self::label($r);
            $out[(int) $r['complaint_id']] = $r;
        }
        return $out;
    }

    /**
     * "Lupon – Mediation – Proceeding Sheet": department, type of
     * proceeding (sheets only), form.
     */
    public static function label(array $r): string
    {
        $dept  = trim(explode(' / ', (string) ($r['category_name'] ?? ''))[0]) ?: 'Uncategorized';
        $parts = [$dept];
        if (!empty($r['data']['proceeding_type']) && in_array($r['kind'], ['proceeding', 'monitoring'], true)) {
            $parts[] = $r['data']['proceeding_type'];
        }
        $parts[] = self::KINDS[$r['kind']] ?? $r['kind'];
        return implode(' – ', $parts);
    }
}
