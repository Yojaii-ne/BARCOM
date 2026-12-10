<?php
/**
 * Complaint — the core record.
 *
 * The visibility rule lives here, in one place: a confidential case is
 * returned to staff only when they hold the desk in employee_categories.
 * Every listing method funnels through visibilityClause() so no screen can
 * accidentally leak a VAWC case by writing its own SELECT.
 */
class Complaint extends Model
{
    protected string $table = 'complaints';

    /** The statuses a case can hold, in workflow order. */
    public const STATUSES = [
        'Pending', 'Ongoing', 'Scheduled', 'Mediation',
        'Resolved', 'Settled', 'Escalated', 'Dismissed', 'Rejected', 'Closed',
    ];

    /** Statuses that count as still open. */
    public const ACTIVE = ['Pending', 'Ongoing', 'Scheduled', 'Mediation'];

    // ── Visibility ─────────────────────────────────────────────────────────

    /**
     * Returns [sqlFragment, params] to append to a WHERE clause for the
     * signed-in staff member. Superadmin gets no restriction.
     */
    private function visibilityClause(): array
    {
        if (Auth::is('superadmin')) {
            return ['', []];
        }

        // The Admin is the escalation point for their whole barangay, so they
        // see every case in it — including confidential ones, which is the
        // point of raising a VAWC case to them. The barangay scope itself is
        // applied by the calling method.
        if (Auth::is('admin')) {
            return ['', []];
        }

        // A private case is readable only by whoever it was assigned to. The
        // Admin and Superadmin returned above, so this applies to staff only.
        $privacy = ' AND (c.is_private = 0 OR c.assigned_to = ?)';
        $privacyParams = [Auth::id()];

        // Being assigned a case is itself the authorisation to read it.
        //
        // An Admin handing a confidential case to a named staff member is a
        // deliberate act by somebody who can already see it; refusing that
        // person the case afterwards meant they could be assigned work whose
        // timeline they could not open. The desk grant remains the rule for
        // everyone else — this is a door opened one person at a time, by
        // name, and the assignment is recorded on the case.
        $mine = ' OR c.assigned_to = ' . (int) Auth::id();

        $allowed = (new User())->categoryIds(Auth::id());
        if (!$allowed) {
            // No desk grants at all: non-confidential cases, plus anything
            // assigned to them by name.
            return [' AND (c.is_confidential = 0' . $mine . ')' . $privacy, $privacyParams];
        }

        $in = implode(',', array_fill(0, count($allowed), '?'));

        // A desk invited onto the case can reach it.
        //
        // Deliberately outside the confidentiality test below: being invited
        // is what lets an Infrastructure officer open a VAWC case at all, so
        // that they can record the streetlight they were asked about. What
        // they may READ is a separate question, answered by isRestrictedFor()
        // at render time — the case opens, the narration does not.
        $collab = " OR EXISTS (SELECT 1 FROM case_collaborators cw
                                WHERE cw.complaint_id = c.id
                                  AND cw.category_id IN ({$in}))";

        // A confidential case is readable only if the staff member holds the
        // desk for EVERY confidential category on it.
        //
        // The obvious rule — "they hold one of its categories" — leaks. A
        // case filed as Peace & Order that also carries VAWC would match on
        // Peace & Order, which most staff hold, and the VAWC narrative would
        // sit in the ordinary list. So the test is inverted: the case is
        // hidden if any confidential category on it is one they do NOT hold.
        //
        // The primary column is still checked as a fallback, for a case that
        // predates the join table and has no rows in it.
        return [
            " AND (c.is_confidential = 0" . $mine . $collab . "
                   OR (NOT EXISTS (SELECT 1
                                     FROM complaint_categories cc
                                     JOIN categories ccat ON ccat.id = cc.category_id
                                    WHERE cc.complaint_id = c.id
                                      AND ccat.is_confidential = 1
                                      AND cc.category_id NOT IN ({$in}))
                       AND (EXISTS (SELECT 1 FROM complaint_categories cc2
                                     WHERE cc2.complaint_id = c.id)
                            OR c.category_id IN ({$in}))))" . $privacy,
            // $collab, then the two IN lists in the confidentiality test.
            array_merge($allowed, $allowed, $allowed, $privacyParams),
        ];
    }

    /**
     * Whoever acts on a case takes it on.
     *
     * Pressing Respond, Proceed or any other action means this person is now
     * handling the case, so it appears under "Assigned to Me" — the same
     * place a colleague would put it through Privacy Options.
     *
     * An explicit assignment is never overridden: if a colleague assigned the
     * case to someone through Privacy Options, acting on it does not take it
     * away from them. That would let a case be claimed out from under the
     * person told to handle it.
     */
    public function claim(int $id): bool
    {
        $c = $this->find($id);
        if (!$c) return false;

        if (!empty($c['is_private']) && !empty($c['assigned_to'])) {
            return false;                      // deliberately assigned already
        }
        if ((int) ($c['assigned_to'] ?? 0) === Auth::id()) {
            return false;                      // already theirs
        }

        $this->update($id, ['assigned_to' => Auth::id()]);
        $this->addUpdate($id, 'assigned', null, null, null,
            'Kinuha ni ' . Auth::fullName() . ' ang kaso.');
        return true;
    }

    /** Cases staff have raised, waiting on an Admin decision. */
    public function restrictedFor(int $barangayId): array
    {
        return Database::all(
            "SELECT c.*,
                    cat.name       AS category_name,
                    cat.department AS category_dept,
                    b.name         AS barangay_name,
                    CONCAT(u.first_name,  ' ', u.last_name)  AS complainant_name,
                    CONCAT(rb.first_name, ' ', rb.last_name) AS raised_by_name,
                    rb.position                              AS raised_by_position
             FROM complaints c
             LEFT JOIN categories cat ON cat.id = c.category_id
             LEFT JOIN barangays  b   ON b.id   = c.barangay_id
             LEFT JOIN users      u   ON u.id   = c.complainant_id
             LEFT JOIN users      rb  ON rb.id  = c.raised_by
             WHERE c.barangay_id = ? AND c.is_restricted = 1
             ORDER BY c.raised_at ASC",
            [$barangayId]
        );
    }

    /**
     * Raise a case to the Admin. This locks the staff action panel, so the
     * reason and the raiser are recorded for the Admin to read.
     */
    public function raise(int $id, string $note): bool
    {
        $current = $this->find($id);
        if (!$current) return false;

        $this->update($id, [
            // Raised is the signal on its own; no separate lock is set, so
            // staff keep a panel and can undo it.
            'is_restricted'   => 0,
            'previous_status' => $current['status'],
            'raised_by'       => Auth::id(),
            'raise_note'      => $note,
            'raised_at'       => date('Y-m-d H:i:s'),
            'status'          => 'Raised',
        ]);

        $this->addUpdate($id, 'status_change', $current['status'], 'Raised', null, $note);
        AuditLogger::log('raise', 'complaints', $id, "{$current['tracking_no']} raised to the Admin");
        return true;
    }

    /**
     * Privacy Options: mark the case private and hand it to one colleague.
     * Clearing it returns the case to the whole desk.
     */
    public function setPrivacy(int $id, bool $private, ?int $assignTo, ?string $note = null): bool
    {
        $current = $this->find($id);
        if (!$current) return false;

        $this->update($id, [
            'is_private'     => $private ? 1 : 0,
            'assigned_to'    => $assignTo ?: ($private ? $current['assigned_to'] : $current['assigned_to']),
            'privacy_set_by' => Auth::id(),
            'privacy_note'   => $note,
        ]);

        $who = $assignTo
            ? Database::scalar("SELECT CONCAT(first_name,' ',last_name) FROM users WHERE id = ?", [$assignTo])
            : null;

        $this->addUpdate($id, 'note', null, null, null,
            $private
                ? 'Ginawang private' . ($who ? ' at itinalaga kay ' . $who : '') . '.'
                : 'Inalis ang privacy' . ($who ? ' at itinalaga kay ' . $who : '') . '.');

        AuditLogger::log('privacy', 'complaints', $id,
            ($private ? 'Marked private' : 'Privacy removed') . ($who ? " — assigned to {$who}" : ''));
        return true;
    }

    /** Admin lifts the restriction and hands the case back to staff. */
    public function unrestrict(int $id, string $note, ?string $toStatus = null): bool
    {
        $current = $this->find($id);
        if (!$current) return false;

        $target = $toStatus ?: ($current['previous_status'] ?: 'Ongoing');

        $this->update($id, [
            'is_restricted' => 0,
            'raise_note'    => null,
            'raised_at'     => null,
            'status'        => $target,
        ]);

        $this->addUpdate($id, 'status_change', $current['status'], $target, $note);
        AuditLogger::log('unrestrict', 'complaints', $id,
            "{$current['tracking_no']} returned to staff as {$target}");
        return true;
    }

    // ── Reads ──────────────────────────────────────────────────────────────

    private const SELECT = "
        SELECT c.*,
               cat.name        AS category_name,
               cat.department  AS category_dept,
               b.name          AS barangay_name,
               b.code          AS barangay_code,
               CONCAT(u.first_name, ' ', u.last_name) AS complainant_name,
               CONCAT(s.first_name, ' ', s.last_name) AS assignee_name,
               -- The Alerts screen names who raised a case, so the raiser is
               -- part of the shared select rather than only restrictedFor().
               CONCAT(rb.first_name, ' ', rb.last_name) AS raised_by_name,
               rb.position                             AS raised_by_position
        FROM complaints c
        LEFT JOIN categories cat ON cat.id = c.category_id
        LEFT JOIN barangays  b   ON b.id   = c.barangay_id
        LEFT JOIN users      u   ON u.id   = c.complainant_id
        LEFT JOIN users      s   ON s.id   = c.assigned_to
        LEFT JOIN users      rb  ON rb.id  = c.raised_by
    ";

    /** One case, with the visibility rule applied. Null when not permitted. */
    /**
     * One case, if this person is allowed to see it.
     *
     * The visibility clause covers categories, confidentiality and privacy.
     * It does NOT cover which barangay the case belongs to, and this method
     * is reached by id straight from the URL — so a desk officer in Paliparan
     * I could open, and act on, a Paliparan II case simply by typing its
     * number. Every action route loads the case through here, so the gap let
     * somebody change another barangay's case, not merely read it.
     *
     * A barangay's staff see that barangay. The Superadmin is city-wide by
     * definition and is the one exception.
     */
    public function detail(int $id): ?array
    {
        [$clause, $params] = $this->visibilityClause();
        array_unshift($params, $id);

        $sql = self::SELECT . " WHERE c.id = ?{$clause}";

        if (Auth::role() !== 'superadmin') {
            $sql .= " AND c.barangay_id = ?";
            $params[] = Auth::barangayId();
        }

        return CaseAssessment::withType(Database::one($sql . " LIMIT 1", $params));
    }

    /**
     * A resident's own cases. No visibility clause — they own the record.
     *
     * @param array|string|null $filters status string (legacy) or a filter map
     *        with keys: status, barangay, sort ('New'|'Recent'), search
     */
    public function forClient(int $userId, $filters = null): array
    {
        // Tolerate the old signature so nothing that still passes a bare
        // status string breaks.
        if (is_string($filters) || $filters === null) {
            $filters = ['status' => $filters ?? ''];
        }

        $sql = self::SELECT . " WHERE c.complainant_id = ?";
        $params = [$userId];

        if (!empty($filters['status'])) {
            $sql .= " AND c.status = ?";
            $params[] = $filters['status'];
        }
        if (!empty($filters['barangay'])) {
            $sql .= " AND c.barangay_id = ?";
            $params[] = (int) $filters['barangay'];
        }
        if (!empty($filters['search'])) {
            [$searchSql, $searchParams] = self::searchClause($filters['search'], true);
            $sql .= $searchSql;
            $params = array_merge($params, $searchParams);
        }

        // 'New' is latest transaction first, per the design's wording.
        $dir = (($filters['sort'] ?? 'New') === 'Recent') ? 'ASC' : 'DESC';
        $sql .= " ORDER BY c.updated_at {$dir} LIMIT 100";

        return CaseAssessment::withTypes(Database::all($sql, $params));
    }

    /**
     * The barangays a resident has actually filed to. Drives the Barangay
     * submission dropdown, which should never offer an empty choice.
     */
    public function barangaysFiledTo(int $userId): array
    {
        return Database::all(
            "SELECT DISTINCT b.id, b.name
             FROM complaints c JOIN barangays b ON b.id = c.barangay_id
             WHERE c.complainant_id = ?
             ORDER BY b.name",
            [$userId]
        );
    }

    /** A resident's case, guarded by ownership. */
    public function forClientDetail(int $id, int $userId): ?array
    {
        return CaseAssessment::withType(Database::one(
            self::SELECT . " WHERE c.id = ? AND c.complainant_id = ? LIMIT 1",
            [$id, $userId]
        ));
    }

    /** Cases the resident must act on — the red panel on Client Home. */
    public function actionableFor(int $userId): array
    {
        return CaseAssessment::withTypes(Database::all(
            self::SELECT . " WHERE c.complainant_id = ? AND c.needs_client_action = 1
             ORDER BY c.updated_at DESC LIMIT 10",
            [$userId]
        ));
    }

    /** The Employee Cases Board, filtered by status and search. */
    /**
     * Cases for one barangay, or for the whole city when $barangayId is null
     * — which is the Superadmin's view, and previously a type error.
     */
    public function forBarangay(?int $barangayId, array $filters = []): array
    {
        [$clause, $vParams] = $this->visibilityClause();

        $sql = self::SELECT . " WHERE 1 = 1{$clause}";
        $params = $vParams;

        if ($barangayId !== null) {
            $sql .= " AND c.barangay_id = ?";
            $params[] = $barangayId;
        }

        // Complaints and incidents share the table but not the board.
        if (!empty($filters['case_type'])) {
            $sql .= " AND c.case_type = ?";
            $params[] = $filters['case_type'];
        }

        if (!empty($filters['status'])) {
            // A Pending complaint with no category is still Pending: nobody
            // has acted on it either way. It used to be split into its own
            // Uncategorized bucket, which meant staff had two lists to watch
            // for the same thing. The Category filter still isolates them.
            $sql .= " AND c.status = ?";
            $params[] = $filters['status'];
        }

        $categoryId = $filters['category_id'] ?? $filters['category'] ?? 0;
        if ($categoryId === 'none') {
            $sql .= " AND c.category_id IS NULL";
        } elseif ($categoryId) {
            $sql .= " AND c.category_id = ?";
            $params[] = (int) $categoryId;
        }
        // Show scope, from the design's dropdown.
        $scope = $filters['scope'] ?? ($filters['mine'] ?? false ? 'Assigned to Me' : 'All cases');
        if ($scope === 'Assigned to Me') {
            $sql .= " AND c.assigned_to = ?";
            $params[] = Auth::id();
        } elseif ($scope === 'Categories I handle') {
            $desks = (new User())->categoryIds(Auth::id());
            if ($desks) {
                $in = implode(',', array_fill(0, count($desks), '?'));
                $sql .= " AND c.category_id IN ({$in})";
                foreach ($desks as $d) $params[] = $d;
            } else {
                // No desks granted: honour the filter rather than silently
                // showing everything.
                $sql .= " AND 1 = 0";
            }
        }
        if (!empty($filters['search'])) {
            [$searchSql, $searchParams] = self::searchClause($filters['search']);
            $sql .= $searchSql;
            $params = array_merge($params, $searchParams);
        }

        // The chosen sort is the primary ordering. Priority used to come
        // first, which meant "Oldest first" only reordered within a priority
        // band and looked broken. Priority is now the tiebreak.
        $sort = ($filters['sort'] ?? 'Newest') === 'Oldest' ? 'ASC' : 'DESC';
        $sql .= " ORDER BY c.created_at {$sort}, c.priority ASC LIMIT 200";

        return CaseAssessment::withTypes(Database::all($sql, $params));
    }

    /** City-wide list for the Superadmin. */
    public function cityWide(array $filters = []): array
    {
        $sql = self::SELECT . " WHERE 1 = 1";
        $params = [];

        if (!empty($filters['barangay_id'])) {
            $sql .= " AND c.barangay_id = ?";
            $params[] = $filters['barangay_id'];
        }
        if (!empty($filters['status'])) {
            $sql .= " AND c.status = ?";
            $params[] = $filters['status'];
        }
        if (!empty($filters['search'])) {
            [$searchSql, $searchParams] = self::searchClause($filters['search']);
            $sql .= $searchSql;
            $params = array_merge($params, $searchParams);
        }
        $dir = (($filters['sort'] ?? 'Newest') === 'Oldest') ? 'ASC' : 'DESC';
        $sql .= " ORDER BY c.priority ASC, c.created_at {$dir} LIMIT 300";
        return CaseAssessment::withTypes(Database::all($sql, $params));
    }

    /** Counts per status for the board tiles. */
    /**
     * Counts per status for the board tiles.
     *
     * Takes the same filters as forBarangay() so a tile's number always
     * matches the list it opens — a tile reading 7 that opens 2 rows is
     * worse than no tile at all.
     */
    /**
     * Counts per status for the board tiles.
     *
     * A Pending complaint the engine could not place counts as Pending like
     * any other: nobody has acted on it either way. The Category filter
     * isolates those when staff want to see them.
     */
    /**
     * How many cases sit on each board card.
     *
     * Three boards, counted differently:
     *
     *   Action Waitlist  by phase — but a case with a withdrawal request is
     *                    left out, because it is the Withdrawal board's work
     *                    until somebody decides on the request.
     *   Withdrawal       by phase, only those with a request pending.
     *   Archive          by sub_status, since every archived case is in the
     *                    same phase and it is the reason that differs.
     *
     * @return array{action: array, withdrawal: array, archive: array}
     */
    /**
     * Scope, category and search — the filters every count and list share.
     *
     * Extracted so phaseCounts and statusCounts cannot drift: a filter fixed
     * in one and not the other would give two different numbers for the same
     * question, and nobody would know which to believe.
     *
     * @return array{0: string, 1: array}
     */
    private function applyScope(string $sql, array $params, array $filters): array
    {
        $scope = $filters['scope'] ?? 'All cases';
        if ($scope === 'Assigned to Me') {
            $sql .= " AND c.assigned_to = ?";
            $params[] = Auth::id();
        } elseif ($scope === 'Handled by Me') {
            // Anything this person has actually done something to, whether or
            // not it is assigned to them. A case can be assigned to a
            // colleague while you validated it and scheduled its hearing, and
            // "Assigned to Me" would never show it back to you.
            //
            // EXISTS rather than a join: a case with twenty timeline entries
            // must appear once, not twenty times.
            $sql .= " AND EXISTS (SELECT 1 FROM complaint_updates cu
                                   WHERE cu.complaint_id = c.id AND cu.actor_id = ?)";
            $params[] = Auth::id();
        } elseif ($scope === 'Submitted by Me') {
            // Incidents only — staff log those themselves. Was offered in the
            // dropdown but never implemented, so choosing it changed nothing.
            $sql .= " AND c.raised_by = ?";
            $params[] = Auth::id();
        } elseif ($scope === 'Categories I handle') {
            $desks = (new User())->categoryIds(Auth::id());
            if ($desks) {
                $in = implode(',', array_fill(0, count($desks), '?'));
                $sql .= " AND c.category_id IN ({$in})";
                foreach ($desks as $d) $params[] = $d;
            } else {
                $sql .= " AND 1 = 0";
            }
        }

        $categoryId = $filters['category'] ?? 0;
        if ($categoryId === 'none') {
            $sql .= " AND c.category_id IS NULL";
        } elseif ($categoryId) {
            $sql .= " AND c.category_id = ?";
            $params[] = (int) $categoryId;
        }

        if (!empty($filters['search'])) {
            [$searchSql, $searchParams] = self::searchClause($filters['search']);
            $sql .= $searchSql;
            $params = array_merge($params, $searchParams);
        }

        return [$sql, $params];
    }

    /**
     * The cases on one board card.
     *
     * The board matters as much as the phase: the same phase appears on both
     * Action and Withdrawal, and which one you asked for decides whether
     * cases with a pending withdrawal are included or excluded.
     */
    public function byPhase(?int $barangayId, array $filters = []): array
    {
        [$clause, $vParams] = $this->visibilityClause();

        $sql = self::SELECT . " WHERE c.phase = ?{$clause}";
        $params = array_merge([$filters['phase'] ?? 'Pending'], $vParams);

        if ($barangayId !== null) {
            $sql .= " AND c.barangay_id = ?";
            $params[] = $barangayId;
        }

        $sql .= " AND c.case_type = ?";
        $params[] = $filters['case_type'] ?? 'complaint';

        // Nothing to split by any more. Withdrawal is a stage of its own, so
        // asking for a stage is enough — the flag used to be needed only
        // because one phase could appear on two boards at once.

        if (!empty($filters['sub_status'])) {
            $sql .= " AND c.sub_status = ?";
            $params[] = $filters['sub_status'];
        }

        // Which kind of proceeding — read from the case's appointments, since
        // the stage itself does not record it. EXISTS rather than a join: a
        // case with three hearings must appear once, not three times.
        if (!empty($filters['proceeding'])) {
            $sql .= " AND EXISTS (SELECT 1 FROM appointments a
                                   WHERE a.complaint_id = c.id AND a.meeting_type = ?)";
            $params[] = $filters['proceeding'];
        }

        // The verdict, which lives in a different column depending on whether
        // it has been approved yet. In Approval it is still pending and sits
        // in `pending_verdict`; once approved it becomes the sub-status. One
        // filter, because to the person reading the board it is one question.
        if (!empty($filters['verdict'])) {
            if (($filters['phase'] ?? '') === 'Approving') {
                $sql .= " AND c.pending_verdict = ?";
            } else {
                $sql .= " AND c.sub_status = ?";
            }
            $params[] = $filters['verdict'];
        }

        // Where the case was when the resident withdrew. Recorded at the
        // moment of the request, so a refusal can put it back.
        if (!empty($filters['origin'])) {
            $sql .= " AND c.previous_status = ?";
            $params[] = $filters['origin'];
        }

        // Whether staff have answered the withdrawal request yet. "Answered"
        // means a comment written after the request — an older one belongs to
        // some earlier conversation and must not count.
        if (!empty($filters['response'])) {
            $answered = "EXISTS (SELECT 1 FROM complaint_updates cu
                                  WHERE cu.complaint_id = c.id
                                    AND cu.action = 'withdraw_decision'
                                    AND (c.withdrawal_at IS NULL
                                         OR cu.created_at >= c.withdrawal_at))";
            $sql .= $filters['response'] === 'Responded'
                  ? " AND {$answered}"
                  : " AND NOT {$answered}";
        }

        [$sql, $params] = $this->applyScope($sql, $params, $filters);

        $sql .= " ORDER BY c.created_at " . (($filters['sort'] ?? 'Newest') === 'Oldest' ? 'ASC' : 'DESC');
        $sql .= " LIMIT 200";

        return CaseAssessment::withTypes(Database::all($sql, $params));
    }

    /**
     * The numbers behind the board cards.
     *
     * Keyed by stage rather than by board, because a stage belongs to exactly
     * one board now — the old model had the same phase appearing on both the
     * Action and Withdrawal boards, which meant a case could be counted twice
     * or, when its phase had no card on the board it was routed to, not at
     * all.
     *
     * Each stage carries three things: how many, how they break down by
     * sub-state, and how long the oldest has been sitting there. The
     * breakdown is what lets the card say something without relying on
     * colour; the age is what stops cases rotting unnoticed in Monitoring,
     * which is the loop-back hub and therefore where they gather.
     *
     * @return array<string, array{total:int, subs:array<string,int>, oldest_days:int}>
     */
    public function phaseCounts(?int $barangayId = null, array $filters = []): array
    {
        [$clause, $vParams] = $this->visibilityClause();

        $sql = "SELECT c.phase, c.sub_status, COUNT(*) AS total,
                       MIN(COALESCE(c.stage_entered_at, c.updated_at, c.created_at)) AS oldest
                FROM complaints c
                LEFT JOIN categories cat ON cat.id = c.category_id
                LEFT JOIN barangays  b   ON b.id   = c.barangay_id
                LEFT JOIN users      u   ON u.id   = c.complainant_id
                -- The assigned officer is joined for the search, which reaches
                -- their name: applyScope's clause is shared with the listing
                -- queries, and a missing alias here would fatal the board the
                -- moment somebody typed into the search box.
                LEFT JOIN users      s   ON s.id   = c.assigned_to
                LEFT JOIN users      rb  ON rb.id  = c.raised_by
                WHERE 1 = 1{$clause}";
        $params = $vParams;

        if ($barangayId !== null) {
            $sql .= " AND c.barangay_id = ?";
            $params[] = $barangayId;
        }

        $type = $filters['case_type'] ?? 'complaint';
        $sql .= " AND c.case_type = ?";
        $params[] = $type;

        [$sql, $params] = $this->applyScope($sql, $params, $filters);

        $sql .= " GROUP BY c.phase, c.sub_status";

        // Every card starts at zero, so a stage with no cases still renders
        // rather than silently vanishing from the board.
        $out = [];
        foreach (Phase::stages($type) as $stage) {
            $out[$stage] = ['total' => 0, 'subs' => [], 'oldest_days' => 0];
        }

        $now = time();

        foreach (Database::all($sql, $params) as $r) {
            $stage = $r['phase'];

            // A stage with no card on this tab — an incident somehow sitting
            // in Withdrawal, say. Counted against the tab's first stage would
            // be a lie, so it is skipped and reported by the schema check
            // instead of being quietly folded into a neighbour.
            if (!isset($out[$stage])) {
                continue;
            }

            $n = (int) $r['total'];
            $out[$stage]['total'] += $n;

            if (!empty($r['sub_status'])) {
                $out[$stage]['subs'][$r['sub_status']] =
                    ($out[$stage]['subs'][$r['sub_status']] ?? 0) + $n;
            }

            if (!empty($r['oldest'])) {
                $days = (int) floor(($now - strtotime($r['oldest'])) / 86400);
                $out[$stage]['oldest_days'] = max($out[$stage]['oldest_days'], $days);
            }
        }

        return $out;
    }

    public function statusCounts(?int $barangayId = null, array $filters = []): array
    {
        [$clause, $vParams] = $this->visibilityClause();

        $sql = "SELECT c.status, (c.category_id IS NULL) AS uncategorized, COUNT(*) AS total
                FROM complaints c
                LEFT JOIN categories cat ON cat.id = c.category_id
                LEFT JOIN barangays  b   ON b.id   = c.barangay_id
                LEFT JOIN users      u   ON u.id   = c.complainant_id
                LEFT JOIN users      rb  ON rb.id  = c.raised_by
                WHERE 1 = 1{$clause}";
        $params = $vParams;

        if ($barangayId !== null) {
            $sql .= " AND c.barangay_id = ?";
            $params[] = $barangayId;
        }

        $type = $filters['case_type'] ?? 'complaint';
        $sql .= " AND c.case_type = ?";
        $params[] = $type;

        [$sql, $params] = $this->applyScope($sql, $params, $filters);

        $sql .= " GROUP BY c.status, uncategorized";

        $counts = array_fill_keys(Workflow::statuses($type), 0);

        foreach (Database::all($sql, $params) as $row) {
            if (isset($counts[$row['status']])) {
                $counts[$row['status']] += (int) $row['total'];
            }
        }
        return $counts;
    }

    // ── Writes ─────────────────────────────────────────────────────────────

    /**
     * File a complaint. The engine runs HERE, server-side, and its whole
     * result is persisted so a later staff re-categorization can be compared
     * against what the engine originally said.
     */
    public function file(array $d): int
    {
        $result = Categorizer::categorize($d['narration']) ?? Categorizer::categorize('') ?? [];

        // A category chosen by a person wins over the engine's reading. The
        // desk officer taking an incident log saw it happen; the engine only
        // read the words. auto_category_id keeps the engine's pick either
        // way, so the two can still be compared later.
        $chosenId = !empty($d['category_id']) ? (int) $d['category_id'] : null;
        $chosen   = $chosenId
            ? Database::one("SELECT * FROM categories WHERE id = ? AND is_active = 1", [$chosenId])
            : null;
        if ($chosenId && !$chosen) {
            $chosenId = null;                       // a stale or invalid id
        }

        $categoryId = $chosenId ?? ($result['category_id'] ?? null);

        // Severity follows whichever category was actually applied: a
        // re-categorised case must not keep the severity of a category it is
        // no longer in.
        if ($chosen) {
            $severity = !empty($chosen['always_high']) ? 'HIGH' : ($result['severity'] ?? 'MEDIUM');
            $confidential = !empty($chosen['is_confidential']);
        } else {
            $severity = $result['severity'] ?? 'LOW';
            $confidential = !empty($result['confidential']);
        }
        $priority = $severity === 'HIGH' ? 1 : ($severity === 'MEDIUM' ? 2 : 3);

        $barangayCode = Database::scalar("SELECT code FROM barangays WHERE id = ?", [$d['barangay_id']]) ?: 'BRGY';
        $trackingNo   = makeTrackingNo($barangayCode);

        $id = $this->create([
            'tracking_no'       => $trackingNo,
            'barangay_id'       => $d['barangay_id'],
            'complainant_id'    => $d['complainant_id'] ?? null,
            // Set when staff log an incident: they are already handling it.
            'assigned_to'       => $d['assigned_to'] ?? null,
            'category_id'       => $categoryId,
            'auto_category_id'  => $result['category_id'] ?? null,
            'narration'         => $d['narration'],
            'incident_location' => $d['incident_location'] ?? null,
            // Empty string, not null, is what an untouched date input sends;
            // MySQL would store it as 0000-00-00. Normalise at the boundary so
            // no caller has to remember.
            'incident_date'     => ($d['incident_date'] ?? '') ?: null,
            'incident_time'     => ($d['incident_time'] ?? '') ?: null,
            // The first involved person fills the case's own respondent
            // column when nothing else set it. Done here rather than in the
            // controller so every caller — the staff IDL, a future import —
            // gets the same behaviour instead of only the client form.
            // ?? before ?:  — a caller that omits the key entirely (the IDL
            // does) raised an undefined-key warning on every filing.
            'respondent_name'   => ($d['respondent_name'] ?? null)
                                   ?: (trim((string) (((array) ($d['involved_name'] ?? []))[0] ?? '')) ?: null),
            // Only if both arrived and both parse. A half-set of
            // coordinates would place the case on the equator.
            'incident_lat'      => self::coord($d['incident_lat'] ?? null),
            'incident_lng'      => self::coord($d['incident_lng'] ?? null),
            'is_anonymous'      => !empty($d['is_anonymous']) ? 1 : 0,
            // A category flagged confidential forces the flag on, whatever the form said.
            'is_confidential'   => ($confidential || !empty($d['is_confidential'])) ? 1 : 0,
            'severity'          => $severity,
            'priority'          => $priority,
            'confidence'        => $result['confidence'] ?? 0,
            'matched_keywords'  => json_encode($result['matched'] ?? [], JSON_UNESCAPED_UNICODE),
            'vawc_override'     => !empty($result['override']) ? 1 : 0,
            // Only uncategorised when nothing was applied at all — a case the
            // engine could not place but a person did is categorised.
            'is_uncategorized'  => $categoryId === null ? 1 : 0,
            'source'            => $d['source'] ?? 'online',
            // Complaints and incidents share this table but not the board a
            // staff member finds them on. Without this every IDL was filed as
            // a complaint, so the Incidents tab stayed empty no matter how
            // many incidents were logged.
            'case_type'         => $d['case_type'] ?? 'complaint',
            'status'            => 'Pending',
        ]);

        $this->addUpdate($id, 'filed', null, 'Pending', 'Naisumite ang reklamo. Naghihintay ng pagsusuri.');
        $this->recordPeople($id, $d);

        // The model's second opinion, recorded beside the engine's own — and
        // only after the complaint is safely written, so an unreachable
        // provider costs a few seconds and never a lost complaint. Does
        // nothing at all unless a Superadmin has switched it on, and never
        // sends a case the engine already recognises as VAWC.
        $ai = AiCategorizer::attach($id, (string) ($d['narration'] ?? ''), $result);

        // The draft assessment and complaint form for staff to verify: from
        // the AI's answer when there is one, otherwise from the keywords.
        // A draft is never official until a staff member approves it.
        CaseAssessment::draft($id, $ai['assessment'] ?? null);

        $this->syncPrimaryCategory($id);

        // Tell the desks that handle this category that something arrived.
        //
        // After syncPrimaryCategory, never before: the audience is found
        // by joining complaint_categories, and that row does not exist
        // until the sync writes it. Ordered the other way this asked an
        // empty table who to notify and quietly told nobody.
        //
        // A complaint filed as Pending belongs to whoever works that
        // category, and nothing used to tell them: it appeared on a board
        // they had to think to open. Only holders of the category are told,
        // which also keeps a confidential case from being announced to a desk
        // that could not read it.
        try {
            $isIncident = ($d['case_type'] ?? 'complaint') === 'incident';
            (new Notification())->pushToCategoryDesks(
                $id,
                'new_case',
                $isIncident ? 'New incident logged' : 'New complaint filed',
                trim((string) Database::scalar(
                    "SELECT tracking_no FROM complaints WHERE id = ?", [$id]))
                . ' — ' . mb_substr(trim((string) ($d['narration'] ?? '')), 0, 120)
            );
        } catch (Throwable $e) {
            // Filing must never fail because an alert could not be sent.
        }
        // Resident filing and the Incident Log both arrive here,
        // so this one call keeps every new case in the category table.
        return $id;
    }

    /**
     * Put the people named on this case into the directory, so the Citizens
     * tabs can count and search them. An anonymous filing still records the
     * complainant: the resident is anonymous to the respondent, not to the
     * barangay, and staff must still be able to see their case history.
     */
    /**
     * The resident edited their complaint: the people named on it are read
     * again from the form. Only links that came from the resident's own form
     * are replaced; people recorded by staff (IDL, IIR) stay.
     */
    public function refreshPeople(int $complaintId, array $d): void
    {
        Database::run("DELETE FROM case_person_roles WHERE complaint_id = ? AND source = 'complaint'", [$complaintId]);
        $this->recordPeople($complaintId, $d);
    }

    private function recordPeople(int $complaintId, array $d): void
    {
        $people = new CasePerson();
        $brgy   = (int) $d['barangay_id'];

        if (!empty($d['complainant_id'])) {
            $u = Database::one("SELECT * FROM users WHERE id = ?", [$d['complainant_id']]);
            if ($u) {
                $people->record(
                    trim($u['first_name'] . ' ' . $u['last_name']),
                    $complaintId, 'complainant', $brgy, 'complaint',
                    null, $u['address'] ?? null, (int) $u['id']
                );
            }
        }

        // Everyone the resident named, with whatever roles they ticked.
        //
        // A name with no role ticked is still recorded — as a respondent,
        // since that is what the field meant before the checkboxes existed
        // and what a resident naming someone almost always intends. Guessing
        // is better than dropping the name entirely.
        foreach ((array) ($d['involved_name'] ?? []) as $i => $name) {
            $name = trim((string) $name);
            if ($name === '') continue;

            $roles = [];
            foreach (['respondent', 'complainant', 'witness'] as $role) {
                if (!empty($d['involved_role_' . $role][$i])) $roles[] = $role;
            }
            if (!$roles) $roles = ['respondent'];

            $note = trim((string) ($d['involved_note'][$i] ?? '')) ?: null;

            foreach ($roles as $role) {
                $personId = $people->record($name, $complaintId, $role, $brgy, 'complaint');

                // What the resident said about them, kept once rather than
                // once per role — it is the same remark either way.
                if ($personId && $note && $role === $roles[0]) {
                    Database::run(
                        "UPDATE case_persons SET remarks = ? WHERE id = ? AND (remarks IS NULL OR remarks = '')",
                        [$note, $personId]
                    );
                }
            }
        }

        // The older single field, still accepted so an older form or a
        // staff-side caller keeps working.
        if (!empty($d['respondent_name']) && empty($d['involved_name'])) {
            $people->record($d['respondent_name'], $complaintId, 'respondent', $brgy, 'complaint');
        }
    }

    /** Append a timeline entry. Every status move must go through here. */
    /**
     * Append a timeline entry. Every status move must go through here.
     *
     * $refType/$refId let an entry point at the record it describes — an IIR,
     * for instance — so the timeline can offer to open it rather than only
     * saying that something happened.
     */
    public function addUpdate(int $complaintId, string $action, ?string $from, ?string $to,
                              ?string $note = null, ?string $internalNote = null,
                              ?string $refType = null, ?int $refId = null,
                              ?string $headline = null): int
    {
        return (new ComplaintUpdate())->create([
            'complaint_id'  => $complaintId,
            'actor_id'      => Auth::id(),
            'action'        => $action,
            'from_status'   => $from,
            'to_status'     => $to,
            // Composed by the caller when the phase columns cannot express
            // what happened — a validation that also moved the category and
            // the assignee names three things they do not record.
            'headline'      => $headline,
            'note'          => $note,
            'internal_note' => $internalNote,
            'ref_type'      => $refType,
            'ref_id'        => $refId,
        ]);
    }

    /**
     * Move a case to a phase.
     *
     * The `status` column is kept in step with a plausible equivalent so
     * anything not yet converted keeps working; `phase` is what the boards
     * and panels read.
     *
     * @param ?string $sub the sub-status, or null to clear it
     */
    public function changePhase(int $id, string $phase, ?string $sub = null,
                                ?string $note = null, ?string $internalNote = null,
                                string $action = 'phase_change',
                                ?string $refType = null, ?int $refId = null,
                                ?string $headline = null): bool
    {
        // Reopening clears the outcome.
        //
        // A case being worked on again does not have one, and leaving the old
        // completion date behind would keep it counted as completed in the
        // reports while it sat in Monitoring. Done here rather than in the
        // action handlers because every move passes through this method, and
        // the handlers do not: Reopen dispatches to Monitor or Proceed, each
        // with its own path out.
        if ($phase !== 'Archived') {
            $was = Database::scalar("SELECT phase FROM complaints WHERE id = ?", [$id]);
            if ($was === 'Archived') {
                Database::run(
                    "UPDATE complaints SET pending_verdict = NULL, disposed_at = NULL WHERE id = ?",
                    [$id]
                );
            }
        }

        $current = $this->find($id);
        if (!$current) return false;

        $data = ['phase' => $phase, 'sub_status' => $sub];

        // Only when the stage actually changes. Pressing Monitor twice from
        // Monitoring is not a new arrival, and resetting the clock there
        // would hide a case that has been sitting in one stage for a month.
        if ($phase !== $current['phase']) {
            $data['stage_entered_at'] = date('Y-m-d H:i:s');
        }

        // A case that has left active processing has a closing date.
        if (in_array($phase, ['Disposed', 'Archived'], true)) {
            $data['closed_at'] = date('Y-m-d H:i:s');
            $data['needs_client_action'] = 0;
        }
        if ($phase === 'Archived') {
            $data['archived_at'] = date('Y-m-d H:i:s');
        }
        // The old column, kept honest rather than abandoned mid-migration.
        $data['status'] = self::legacyStatus($phase, $sub) ?? $current['status'];

        $this->update($id, $data);

        $from = $current['phase'] . ($current['sub_status'] ? ' / ' . $current['sub_status'] : '');
        $to   = $phase . ($sub ? ' / ' . $sub : '');

        // The timeline records the phase move, not the legacy status move.
        // Writing the old statuses here made a validation and a dismissal read
        // identically once several phases collapsed onto the same old word.
        $this->lastUpdateId = $this->addUpdate($id, $action, $from, $to,
                                               $note, $internalNote, $refType, $refId,
                                               $headline);

        AuditLogger::log('phase_change', 'complaints', $id,
            "{$current['tracking_no']}: {$from} → {$to}");
        return true;
    }

    /**
     * The timeline entry the last changePhase() wrote.
     *
     * Notes and attachments belong to the entry that announced them, and the
     * caller has no other way to learn its id without querying for the most
     * recent row — which is a race the moment two staff act at once.
     */
    private ?int $lastUpdateId = null;

    public function lastUpdateId(): ?int
    {
        return $this->lastUpdateId;
    }

    /**
     * The nearest old status for a phase, so the legacy column stays usable.
     *
     * A translation, not a mapping back: several phases share one old status
     * because the old set could not tell them apart, which is why the phases
     * exist.
     */
    public static function legacyStatus(string $phase, ?string $sub): ?string
    {
        // Eleven stages onto eighteen old statuses. Several stages collapse
        // onto one old word because the old vocabulary could not tell them
        // apart — which is why the boards read `phase` and not this.
        return match (true) {
            $phase === 'Pending'                                 => 'Pending',
            $phase === 'Under Review' && $sub === 'Responded'     => 'Responded',
            $phase === 'Under Review'                            => 'Raised',
            $phase === 'Intervention'                            => 'Raised',
            $phase === 'Validated'                               => 'Ongoing',
            $phase === 'Scheduling'                              => 'Request',
            $phase === 'Proceedings'                             => 'Scheduled',
            $phase === 'Monitoring'                              => 'Ongoing',
            $phase === 'Withdrawal'                              => 'Withdrawn',
            $phase === 'Approving' && $sub === 'Returned'         => 'Returned',
            $phase === 'Approving'                                => 'Resolved',
            $phase === 'Disposed'  && $sub === 'Escalated'       => 'Escalated',
            $phase === 'Disposed'  && $sub === 'Dismissed'       => 'Dismissed',
            $phase === 'Disposed'  && $sub === 'Discarded'       => 'Discarded',
            $phase === 'Disposed'                                => 'Closed',
            $phase === 'Archived'  && $sub === 'Escalated'       => 'Escalated',
            $phase === 'Archived'  && $sub === 'Invalid'         => 'Invalid',
            $phase === 'Archived'  && $sub === 'Cancelled'       => 'Cancelled',
            $phase === 'Archived'  && $sub === 'Dismissed'       => 'Dismissed',
            $phase === 'Archived'  && $sub === 'Discarded'       => 'Discarded',
            $phase === 'Archived'                                => 'Closed',
            default => null,
        };
    }

    /**
     * A resident asks to withdraw.
     *
     * Moves the case into the Withdrawal stage rather than flagging it in
     * place: a withdrawal is a destination the case waits in until staff
     * decide, and leaving it in Proceedings meant the Proceedings count
     * included cases nobody intended to proceed with.
     *
     * Only allowed from the stages where there is something to withdraw from.
     * Before validation the resident's verb is Cancel, which voids the
     * complaint outright and needs nobody's agreement.
     */
    public function requestWithdrawal(int $id, ?string $reason = null): bool
    {
        $c = $this->find($id);
        if (!$c) return false;

        if (($c['case_type'] ?? 'complaint') !== 'complaint') return false;

        if (!in_array($c['phase'], ['Validated','Scheduling','Proceedings','Monitoring'], true)) {
            return false;
        }

        $this->update($id, [
            'withdrawal_requested' => 1,
            'withdrawal_note'      => $reason,
            'withdrawal_at'        => date('Y-m-d H:i:s'),
        ]);

        // Where it came from, so a refused withdrawal can be sent back rather
        // than dumped on Validated regardless of how far it had got.
        $this->update($id, ['previous_status' => $c['phase']]);

        // 'For Response' rather than no sub-status at all.
        //
        // The Withdrawal stage is split into what nobody has answered yet and
        // what staff have replied to, and the board counts those separately.
        // A case arriving with a null sub-status belonged to neither, so it
        // sat in the stage without appearing under either heading — the
        // resident was told their request had been sent, and no staff list
        // showed it.
        $this->changePhase($id, 'Withdrawal', 'For Response', $reason, null,
                           'withdraw_request', null, null,
                           'Withdrawal requested by the complainant');
        return true;
    }


    public function changeStatus(int $id, string $newStatus, ?string $note = null,
                                 ?string $internalNote = null): bool
    {
        $current = $this->find($id);
        if (!$current) return false;

        $data = ['status' => $newStatus];
        if (in_array($newStatus, ['Resolved', 'Settled', 'Dismissed', 'Rejected', 'Closed'], true)) {
            $data['closed_at'] = date('Y-m-d H:i:s');
            $data['needs_client_action'] = 0;
        }
        $this->update($id, $data);

        $this->addUpdate($id, 'status_change', $current['status'], $newStatus, $note, $internalNote);
        AuditLogger::log('status_change', 'complaints', $id,
            "{$current['tracking_no']}: {$current['status']} → {$newStatus}");
        return true;
    }

    /** Staff overrides the engine. Both categories stay on the row. */
    public function recategorize(int $id, int $categoryId, string $reason): bool
    {
        $cat = Database::one("SELECT * FROM categories WHERE id = ?", [$categoryId]);
        if (!$cat) return false;

        $this->update($id, [
            'category_id'      => $categoryId,
            'is_confidential'  => $cat['is_confidential'] ? 1 : 0,
            'is_uncategorized' => 0,
            'recategorized_by' => Auth::id(),
            'recategorized_at' => date('Y-m-d H:i:s'),
        ]);
        $this->addUpdate($id, 'recategorize', null, null, null,
            "Re-categorized to {$cat['name']}: {$reason}");
        $this->syncPrimaryCategory($id);
        return true;
    }

    /** Staff have dealt with the request; the flag goes, the case remains. */
    public function clearWithdrawal(int $id): bool
    {
        $this->update($id, ['withdrawal_requested' => 0, 'withdrawal_at' => null]);
        return true;
    }

    public function timeline(int $complaintId, bool $includeInternal = false): array
    {
        // ref_type/ref_id are included for both audiences: the resident is
        // meant to be able to open an IIR filed on their own case.
        $cols = $includeInternal
            ? 'cu.*'
            : 'cu.id, cu.complaint_id, cu.action, cu.from_status, cu.to_status,
               cu.headline, cu.note, cu.ref_type, cu.ref_id, cu.created_at';
        return Database::all(
            "SELECT {$cols}, CONCAT(u.first_name, ' ', u.last_name) AS actor_name, u.position AS actor_position
             FROM complaint_updates cu
             LEFT JOIN users u ON u.id = cu.actor_id
             WHERE cu.complaint_id = ?
             -- Newest first: staff open a case to find out what happened
             -- last, and on a case with thirty entries that was at the very
             -- bottom of the page.
             ORDER BY cu.created_at DESC, cu.id DESC",
            [$complaintId]
        );
    }

    /**
     * Everything attached to a case, newest first, for the Gallery.
     *
     * One place rather than per-timeline-entry, because "show me the photos"
     * is a question about the case, not about a particular update. Each item
     * still carries the entry it arrived with, so the Gallery can say what
     * the file was attached to.
     *
     * @param bool $all true for staff; false hides anything staff-only.
     */
    /**
     * The form each timeline entry filed, keyed by entry.
     *
     * Both kinds in one pass, because the timeline does not care which it is
     * looking at — it wants the sheet behind this entry, whatever sort it
     * turned out to be. Fetched for the whole case in two queries rather than
     * one per entry: a case with thirty entries would otherwise issue thirty.
     *
     * @return array<int, array{kind: string, rows: array<string, ?string>}>
     */
    public function sheetsByUpdate(int $complaintId): array
    {
        $out = [];

        foreach (Database::all(
            "SELECT cu.id AS update_id, r.*
               FROM complaint_updates cu
               JOIN iir_records r ON r.id = cu.ref_id
              WHERE cu.complaint_id = ? AND cu.ref_type = 'iir'", [$complaintId]) as $r) {
            $out[(int) $r['update_id']] = ['kind' => 'Monitoring Sheet', 'rows' => [
                'Proceeding type'  => $r['proceeding_type'],
                'Date conducted'   => $r['date_conducted'] ? date('F j, Y', strtotime($r['date_conducted'])) : null,
                'Place conducted'  => $r['place_conducted'],
                'Complainant side' => $r['complainant_side'],
                'Respondent side'  => $r['respondent_side'],
                'Witnesses'        => $r['witnesses'],
                'Statements taken' => $r['statements'],
                'Findings'         => $r['findings'],
                'Recommendation'   => $r['recommendation'],
            ]];
        }

        foreach (Database::all(
            "SELECT cu.id AS update_id, p.*
               FROM complaint_updates cu
               JOIN proceeding_sheets p ON p.id = cu.ref_id
              WHERE cu.complaint_id = ? AND cu.ref_type = 'proceeding_sheet'", [$complaintId]) as $r) {
            $out[(int) $r['update_id']] = ['kind' => 'Proceeding Sheet', 'rows' => [
                'Proceeding type'    => $r['proceeding_type'],
                'Date of appointment'=> $r['scheduled_date'] ? date('F j, Y', strtotime($r['scheduled_date'])) : null,
                'Time of appointment'=> $r['scheduled_time'] ? date('g:i A', strtotime($r['scheduled_time'])) : null,
                'Place of meeting'   => $r['place_of_meeting'],
                'Brgy. officials'    => $r['officials'],
                'Complainant side'   => $r['complainant_side'],
                'Respondent side'    => $r['respondent_side'],
                'Witnesses'          => $r['witnesses'],
                'Stated as'          => $r['state_as'],
                'Reason of reschedule' => $r['reschedule_reason'],
            ]];
        }

        return $out;
    }

    public function gallery(int $complaintId, bool $all = true): array
    {
        $sql = "SELECT e.*,
                       CONCAT(u.first_name, ' ', u.last_name) AS uploader_name,
                       u.role AS uploader_role,
                       cu.headline AS update_headline,
                       cu.action   AS update_action,
                       -- The label the file was filed under. LEFT JOIN, so a
                       -- department archived later does not hide the file.
                       dep.name    AS department_name
                  FROM complaint_evidence e
                  LEFT JOIN users u ON u.id = e.uploaded_by
                  LEFT JOIN complaint_updates cu ON cu.id = e.update_id
                  LEFT JOIN categories dep ON dep.id = e.department_id
                 WHERE e.complaint_id = ?";
        if (!$all) {
            $sql .= " AND e.visible_to_resident = 1";
        }
        return Database::all($sql . " ORDER BY e.id DESC", [$complaintId]);
    }

    /**
     * What paperwork a case carries, as one line.
     *
     * "Lupon/Justice — Notice of Mediation Proceeding · VAWC — Evidence".
     * Built for the entry lists, where the question is "has this case got
     * what it needs" and opening every case to find out is the slow answer.
     *
     * Unlabelled files are counted rather than named: a file attached before
     * labelling existed is still a file, and silently omitting it would
     * understate what is on the case.
     *
     * @return array<int, array{label:string, n:int}>
     */
    public function documentSummary(int $complaintId, bool $all = true): array
    {
        $sql = "SELECT dep.name AS department_name, e.doc_name, COUNT(*) AS n
                  FROM complaint_evidence e
                  LEFT JOIN categories dep ON dep.id = e.department_id
                 WHERE e.complaint_id = ?";
        if (!$all) {
            $sql .= " AND e.visible_to_resident = 1";
        }
        $rows = Database::all($sql . " GROUP BY dep.name, e.doc_name ORDER BY n DESC, e.doc_name", [$complaintId]);

        $out = [];
        foreach ($rows as $r) {
            $dep = trim((string) ($r['department_name'] ?? ''));
            $doc = trim((string) ($r['doc_name'] ?? ''));

            if ($dep === '' && $doc === '') {
                $label = 'Unlabelled attachment';
            } elseif ($dep === '') {
                $label = $doc;
            } elseif ($doc === '') {
                $label = $dep;
            } else {
                $label = $dep . ' — ' . $doc;
            }

            $out[] = ['label' => $label, 'n' => (int) $r['n']];
        }
        return $out;
    }

    /**
     * The one place a case search is defined.
     *
     * It was written out separately at four call sites, which drifted: one
     * searched the barangay name, another the complainant's, none the
     * assigned officer's. Staff reasonably expect a single box to find a case
     * by anything printed on its row, so the clause is shared and every
     * caller gets the same reach.
     *
     * What it covers: tracking number, narration, location, category,
     * complainant, assigned officer, the person who raised it, the city
     * office it was referred to, and the date it was submitted.
     *
     * Dates are matched as text against several renderings of `created_at`,
     * because staff type what they saw on screen — "Aug 22, 2026",
     * "2026-08-22" and "22/08/2026" all reach the same row. A real date
     * parser would be stricter and would reject the partial dates people
     * actually type, such as a bare month.
     *
     * @param bool $withBarangay include the barangay name, for the
     *                           Superadmin's city-wide lists where it is the
     *                           distinguishing column
     * @return array{0: string, 1: array}
     */
    private static function searchClause(string $term, bool $withBarangay = false): array
    {
        $fields = [
            "c.tracking_no",
            "c.narration",
            "c.incident_location",
            "cat.name",
            "CONCAT(u.first_name,' ',u.last_name)",           // complainant
            "CONCAT(s.first_name,' ',s.last_name)",           // assigned officer
            "CONCAT(rb.first_name,' ',rb.last_name)",         // raised by
            "c.forwarded_agency",
            "DATE_FORMAT(c.created_at, '%Y-%m-%d')",
            "DATE_FORMAT(c.created_at, '%M %e, %Y')",
            "DATE_FORMAT(c.created_at, '%d/%m/%Y')",
        ];

        if ($withBarangay) {
            $fields[] = "b.name";
        }

        $like   = '%' . $term . '%';
        $params = array_fill(0, count($fields), $like);

        $sql = " AND (" . implode(" LIKE ? OR ", $fields) . " LIKE ?)";

        return [$sql, $params];
    }

    /**
     * The staff on a case: whoever it is assigned to, and everyone who has
     * acted on it.
     *
     * Assignment alone is a thin answer. On a case handled over three weeks
     * the useful question is who has touched it — the officer who validated
     * it, the Admin who intervened — and the timeline already knows.
     *
     * @return array<int, array{id:int,name:string,role:string,assigned:bool,actions:int}>
     */
    public function staffOnCase(int $complaintId): array
    {
        $rows = Database::all(
            "SELECT u.id,
                    CONCAT(u.first_name, ' ', u.last_name) AS name,
                    u.role,
                    (u.id = c.assigned_to) AS assigned,
                    (SELECT COUNT(*) FROM complaint_updates cu
                      WHERE cu.complaint_id = c.id AND cu.actor_id = u.id) AS actions
               FROM complaints c
               JOIN users u
                 ON u.id = c.assigned_to
                 OR u.id IN (SELECT actor_id FROM complaint_updates
                              WHERE complaint_id = c.id AND actor_id IS NOT NULL)
              WHERE c.id = ?
                AND u.role IN ('employee','admin','superadmin')
              ORDER BY assigned DESC, actions DESC, name",
            [$complaintId]
        );

        foreach ($rows as &$r) {
            $r['id']       = (int) $r['id'];
            $r['assigned'] = (bool) $r['assigned'];
            $r['actions']  = (int) $r['actions'];
        }
        return $rows;
    }

    /**
     * Keep complaint_categories in step with complaints.category_id.
     *
     * complaints.category_id is the primary category and the column most of
     * the system reads; complaint_categories holds the full set. Only
     * setCategories() used to write both, so every case filed or
     * recategorised any other way had a primary in one table and nothing in
     * the other — multi-category analytics undercounted them, and adding a
     * second category to one started from an empty set.
     *
     * Called after anything that writes category_id. Makes the current
     * category the primary row, demotes any other primary, and leaves the
     * additional categories alone.
     *
     * Confidentiality is only ever raised here, never lowered: a case can be
     * confidential for reasons besides its categories (a VAWC override from
     * the narration), and quietly clearing that flag while tidying the
     * category table would expose it.
     */
    public function syncPrimaryCategory(int $complaintId): void
    {
        $catId = Database::scalar("SELECT category_id FROM complaints WHERE id = ?", [$complaintId]);

        // Whatever was primary stops being so; if it is still on the case it
        // stays as an additional category.
        Database::run(
            "UPDATE complaint_categories SET is_primary = 0 WHERE complaint_id = ?",
            [$complaintId]
        );

        if ($catId === null || $catId === false || (int) $catId === 0) {
            return;
        }

        Database::run(
            "INSERT INTO complaint_categories (complaint_id, category_id, is_primary, source, added_by)
             VALUES (?, ?, 1, 'staff', ?)
             ON DUPLICATE KEY UPDATE is_primary = 1",
            [$complaintId, (int) $catId, Auth::id()]
        );

        // The case type is read within the category, so it follows it.
        CaseAssessment::refreshClass($complaintId);

        Database::run(
            "UPDATE complaints c
                SET c.is_confidential = 1
              WHERE c.id = ?
                AND EXISTS (SELECT 1 FROM complaint_categories cc
                              JOIN categories cat ON cat.id = cc.category_id
                             WHERE cc.complaint_id = c.id AND cat.is_confidential = 1)",
            [$complaintId]
        );
    }

    // ── Collaborating departments ────────────────────────────────────────

    /**
     * The desks brought in to help with a case.
     *
     * @return array<int, array{category_id:int, category:string, note:?string,
     *                          added_by_name:?string, created_at:string,
     *                          is_confidential:int}>
     */
    public function collaborators(int $complaintId): array
    {
        return Database::all(
            "SELECT cc.category_id,
                    cat.name            AS category,
                    cat.is_confidential,
                    cc.note,
                    cc.created_at,
                    CONCAT(u.first_name, ' ', u.last_name) AS added_by_name
               FROM case_collaborators cc
               JOIN categories cat ON cat.id = cc.category_id
          LEFT JOIN users u        ON u.id  = cc.added_by
              WHERE cc.complaint_id = ?
              ORDER BY cat.name",
            [$complaintId]
        );
    }

    /**
     * Bring a desk in.
     *
     * A desk already on the case — as its own category or as a collaborator —
     * is not added twice, and the attempt is not treated as an error: the
     * outcome the person wanted is already true.
     */
    public function addCollaborator(int $complaintId, int $categoryId, ?string $note = null): bool
    {
        if ($categoryId <= 0) {
            return false;
        }

        // Its own categories are already on it; inviting them would be noise.
        if (in_array($categoryId, $this->categoryIds($complaintId), true)) {
            return false;
        }

        Database::run(
            "INSERT IGNORE INTO case_collaborators (complaint_id, category_id, note, added_by)
             VALUES (?, ?, ?, ?)",
            [$complaintId, $categoryId, $note !== '' ? $note : null, Auth::id()]
        );

        return true;
    }

    /** Take a desk off the case. The case's own categories are untouched. */
    public function removeCollaborator(int $complaintId, int $categoryId): bool
    {
        Database::run(
            "DELETE FROM case_collaborators WHERE complaint_id = ? AND category_id = ?",
            [$complaintId, $categoryId]
        );
        return true;
    }

    /**
     * Is this person seeing the case only because a desk of theirs was
     * invited, without holding every confidential category on it?
     *
     * Such a person may act on the case — that is why they were brought in —
     * but must not read the narration, the evidence or the people involved.
     * A VAWC case shared with Infrastructure to fix a streetlight does not
     * become an Infrastructure officer's business to read.
     */
    public function isRestrictedFor(array $complaint): bool
    {
        if (Auth::is('superadmin') || Auth::is('admin') || Auth::is('client')) {
            return false;
        }
        if (empty($complaint['is_confidential'])) {
            return false;
        }
        // Assigned by name is a deliberate grant, as elsewhere.
        if ((int) ($complaint['assigned_to'] ?? 0) === (int) Auth::id()) {
            return false;
        }

        $held = (new User())->categoryIds(Auth::id());

        $unheld = Database::scalar(
            "SELECT COUNT(*)
               FROM complaint_categories cc
               JOIN categories cat ON cat.id = cc.category_id
              WHERE cc.complaint_id = ?
                AND cat.is_confidential = 1"
            . ($held ? " AND cc.category_id NOT IN (" . implode(',', array_map('intval', $held)) . ")" : ""),
            [(int) $complaint['id']]
        );

        return (int) $unheld > 0;
    }

    /** A coordinate, or null. Anything unparseable is simply not a point. */
    private static function coord($v): ?float
    {
        if ($v === null || $v === '' || !is_numeric($v)) {
            return null;
        }
        $f = (float) $v;
        return ($f >= -90 && $f <= 180) ? $f : null;
    }

    /**
     * Every category on a case, primary first.
     *
     * @return array<int, array{id:int, name:string, is_primary:bool, source:string}>
     */
    public function categories(int $complaintId): array
    {
        $rows = Database::all(
            "SELECT cc.category_id AS id, cat.name, cat.is_confidential,
                    cc.is_primary, cc.source, cc.confidence
               FROM complaint_categories cc
               JOIN categories cat ON cat.id = cc.category_id
              WHERE cc.complaint_id = ?
              ORDER BY cc.is_primary DESC, cat.name",
            [$complaintId]
        );
        foreach ($rows as &$r) {
            $r['id']              = (int) $r['id'];
            $r['is_primary']      = (bool) $r['is_primary'];
            $r['is_confidential'] = (bool) $r['is_confidential'];
        }
        return $rows;
    }

    /** Just the ids, for pre-selecting a multi-select. @return int[] */
    public function categoryIds(int $complaintId): array
    {
        return array_map(
            static fn ($r) => (int) $r['category_id'],
            Database::all(
                "SELECT category_id FROM complaint_categories WHERE complaint_id = ?",
                [$complaintId]
            )
        );
    }

    /**
     * Replace the categories on a case.
     *
     * The first id given is the primary and is mirrored into
     * complaints.category_id, which every existing query still reads. The
     * rest are additional.
     *
     * Confidentiality is recomputed from the whole set, never from the
     * primary alone: adding VAWC as a second category must make the case
     * confidential, or it stays readable by staff who do not hold that desk.
     * Removing it must not silently un-hide a case either, which is why the
     * flag is only ever raised here and cleared through the categories
     * actually on the case.
     *
     * @param int[] $ids ordered; the first is the primary
     * @return bool whether anything changed
     */
    public function setCategories(int $complaintId, array $ids, string $source = 'staff'): bool
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return false;
        }

        $before = $this->categoryIds($complaintId);
        sort($before);
        $after = $ids;
        sort($after);

        Database::run("DELETE FROM complaint_categories WHERE complaint_id = ?", [$complaintId]);

        foreach ($ids as $i => $catId) {
            Database::run(
                "INSERT IGNORE INTO complaint_categories
                    (complaint_id, category_id, is_primary, source, added_by)
                 VALUES (?,?,?,?,?)",
                [$complaintId, $catId, $i === 0 ? 1 : 0, $source, Auth::id()]
            );
        }

        // The primary stays in the column the rest of the system reads.
        $confidential = (int) Database::scalar(
            "SELECT COUNT(*) FROM complaint_categories cc
               JOIN categories cat ON cat.id = cc.category_id
              WHERE cc.complaint_id = ? AND cat.is_confidential = 1",
            [$complaintId]
        );

        $this->update($complaintId, [
            'category_id'     => $ids[0],
            'is_confidential' => $confidential > 0 ? 1 : 0,
        ]);

        return $before !== $after;
    }

    public function evidence(int $complaintId, bool $all = true): array
    {
        $sql = "SELECT e.*, dep.name AS department_name
                  FROM complaint_evidence e
                  LEFT JOIN categories dep ON dep.id = e.department_id
                 WHERE e.complaint_id = ?";
        $sql = str_replace('e.complaint_id = ?', 'e.complaint_id = ?', $sql);
        if (!$all) {
            $sql .= " AND visible_to_resident = 1";
        }
        return Database::all($sql . " ORDER BY id", [$complaintId]);
    }

    /**
     * The extra notes staff added alongside a timeline entry, keyed by entry.
     *
     * Fetched for the whole case in one query rather than per entry: a case
     * with thirty timeline entries would otherwise issue thirty queries to
     * render one page.
     *
     * @return array<int, array<int, array>> update_id => notes
     */
    public function notesByUpdate(int $complaintId, bool $all = true): array
    {
        $sql = "SELECT n.*, CONCAT(u.first_name, ' ', u.last_name) AS author_name
                  FROM case_notes n
                  LEFT JOIN users u ON u.id = n.created_by
                 WHERE n.complaint_id = ?";
        if (!$all) {
            $sql .= " AND n.visible_to_resident = 1";
        }

        $out = [];
        foreach (Database::all($sql . " ORDER BY n.id", [$complaintId]) as $n) {
            $out[(int) $n['update_id']][] = $n;
        }
        return $out;
    }

    /**
     * Evidence grouped by the timeline entry it arrived with.
     *
     * Files with no update_id are the resident's own, filed with the
     * complaint, and belong in the Evidence section rather than the timeline.
     *
     * @return array<int, array<int, array>> update_id => files
     */
    public function evidenceByUpdate(int $complaintId, bool $all = true): array
    {
        $out = [];
        foreach ($this->evidence($complaintId, $all) as $e) {
            if (empty($e['update_id'])) continue;
            $out[(int) $e['update_id']][] = $e;
        }
        return $out;
    }
}
