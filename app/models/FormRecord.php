<?php
/**
 * FormRecord — the two statutory forms, IDL and IIR.
 * Kept in one model because the screens treat them as a pair.
 */
class FormRecord extends Model
{
    /** The case the last storeIdl() created, for the caller to navigate to. */
    private ?int $lastComplaintId = null;

    public function lastComplaintId(): ?int
    {
        return $this->lastComplaintId;
    }

    protected string $table = 'idl_records';

    /** Incident Log. Creates the complaint it points at. */
    public function storeIdl(array $d): int
    {
        $complaint = new Complaint();

        // The category id arrives from the browser, and the IDL row has a
        // foreign key on it — an unknown id would abort the whole insert
        // after the complaint had already been created, leaving a case with
        // no log. Checked once here, then reused for both rows.
        $categoryId = !empty($d['category_id']) ? (int) $d['category_id'] : null;
        if ($categoryId && !Database::scalar(
                "SELECT COUNT(*) FROM categories WHERE id = ? AND is_active = 1", [$categoryId])) {
            $categoryId = null;
        }
        $d['category_id'] = $categoryId;

        $complaintId = $complaint->file([
            'barangay_id'       => $d['barangay_id'],
            'complainant_id'    => $d['complainant_id'] ?? null,
            'narration'         => $d['narrative'],
            'incident_location' => $d['incident_location'] ?? null,
            'incident_date'     => $d['incident_date'],
            'incident_time'     => $d['incident_time'],
            'respondent_name'   => $d['involved_person'] ?? null,
            // What the desk officer confirmed or picked on the form.
            'category_id'       => $d['category_id'] ?? null,
            // The channel is how the report arrived; case_type is what it is.
            // A phoned-in incident is still an incident.
            'source'            => strtolower($d['channel'] ?? 'walk-in') === 'online'
                                   ? 'online' : 'walk-in',
            'case_type'         => 'incident',
            // The desk officer who took the report is handling it, so it
            // appears under "Assigned to Me" from the moment it is logged.
            'assigned_to'       => Auth::id(),
        ]);

        // Where the desk officer said the case already stands.
        //
        // Resolved through the stage model rather than written as a status
        // string: the old call set values like 'Ongoing' and 'Forwarded',
        // which no stage has answered to since the eleven-stage rebuild, so
        // every logged incident landed somewhere no board could show it.
        //
        // Anything unrecognised falls to Under Review — the earliest stage an
        // incident can hold — rather than being trusted and written through.
        $start = Phase::idlStatus((string) ($d['starting_status'] ?? ''))
              ?? Phase::idlStatus('Under Review');

        $complaint->changePhase(
            $complaintId, $start['to'], $start['sub'], null, null,
            'phase_change', null, null,
            'Logged on the Incident Log as ' . $start['to']
            . ($start['sub'] ? ' / ' . $start['sub'] : '')
        );

        $idlId = $this->create([
            'complaint_id'      => $complaintId,
            'barangay_id'       => $d['barangay_id'],
            'channel'           => $d['channel'],
            'category_id'       => $categoryId,
            'incident_date'     => $d['incident_date'],
            'incident_time'     => $d['incident_time'],
            'reporting_person'  => $d['reporting_person'] ?? null,
            'contact_no'        => $d['contact_no'] ?? null,
            'incident_location' => $d['incident_location'] ?? null,
            'involved_person'   => $d['involved_person'] ?? null,
            'narrative'         => $d['narrative'],
            'immediate_action'  => $d['immediate_action'] ?? null,
            'responders'        => $d['responders'] ?? null,
            'starting_status'   => $start['to'] . ($start['sub'] ? ' / ' . $start['sub'] : ''),
            'logged_by'         => Auth::id(),
        ]);

        // The two names on an IDL go into the Citizens directory.
        $people = new CasePerson();
        if (!empty($d['reporting_person'])) {
            $people->record($d['reporting_person'], $complaintId, 'complainant',
                            (int) $d['barangay_id'], 'idl', $d['contact_no'] ?? null);
        }
        if (!empty($d['involved_person'])) {
            $people->record($d['involved_person'], $complaintId, 'respondent',
                            (int) $d['barangay_id'], 'idl');
        }

        (new AttachmentStore())->save($complaintId,
            $_FILES['attachments'] ?? null, $_POST['attachment_names'] ?? '[]');

        AuditLogger::log('create', 'idl_records', $idlId, 'Logged an incident via IDL');

        // The case id, not the log id. The caller needs to send the staff
        // member to the incident that was just created, and an idl_records id
        // names a row nobody navigates to.
        $this->lastComplaintId = $complaintId;

        return $idlId;
    }

    /**
     * Flatten an attendee field.
     *
     * The form now posts one input per person, but older callers pass a
     * single string with names separated by commas or newlines. Both arrive
     * here and leave as a clean list, so neither shape has to be special-
     * cased by the caller.
     *
     * @return string[]
     */
    private static function nameList($value): array
    {
        $raw = is_array($value) ? $value : preg_split('/[,;\n]+/u', (string) $value);

        $out = [];
        foreach ((array) $raw as $name) {
            $name = trim((string) $name);
            if ($name !== '' && mb_strlen($name) <= 160) {
                $out[mb_strtolower($name)] = $name;   // no duplicates
            }
        }
        return array_values($out);
    }

    /** Incident Investigation Report — the record of a hearing. */
    public function storeIir(array $d): int
    {
        // Stored as one readable line each; the individual names are recorded
        // separately against the case below.
        $sides = [];
        foreach (['complainant_side', 'respondent_side', 'witnesses'] as $f) {
            $sides[$f] = implode(', ', self::nameList($d[$f] ?? '')) ?: null;
        }

        Database::run(
            "INSERT INTO iir_records
                (complaint_id, proceeding_type, date_conducted, place_conducted,
                 complainant_side, respondent_side, witnesses, statements, findings,
                 recommendation, prepared_by, attested_by, created_by)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)",
            [
                $d['complaint_id'], $d['proceeding_type'], $d['date_conducted'],
                $d['place_conducted'] ?? null, $sides['complainant_side'],
                $sides['respondent_side'], $sides['witnesses'],
                $d['statements'] ?? null, $d['findings'] ?? null,
                $d['recommendation'] ?? null, $d['prepared_by'] ?? null,
                $d['attested_by'] ?? null, Auth::id(),
            ]
        );
        $id = Database::lastId();

        // The specification generates respondents from the IIR, so the names
        // on this form are recorded against the case as well.
        $brgy = Database::scalar("SELECT barangay_id FROM complaints WHERE id = ?", [$d['complaint_id']]);
        $people = new CasePerson();
        // All three sides, not only two: a complainant named on an IIR
        // belongs on the Complainants tab, and previously was dropped.
        foreach ([
            'complainant_side' => 'complainant',
            'respondent_side'  => 'respondent',
            'witnesses'        => 'witness',
        ] as $field => $role) {
            foreach (self::nameList($d[$field] ?? '') as $name) {
                $people->record($name, (int) $d['complaint_id'], $role,
                                $brgy !== false ? (int) $brgy : null, 'iir');
            }
        }

        // The report becomes a timeline entry that points back at it, so both
        // staff and the resident can open the full record rather than only
        // learning that a hearing happened.
        // A note the staff member chose to leave is what the resident reads;
        // without one the entry still records that the proceeding happened.
        $clientNote = trim((string) ($d['client_note'] ?? ''));
        (new Complaint())->addUpdate(
            (int) $d['complaint_id'], 'iir', null, null,
            $clientNote !== '' ? $clientNote
                : 'Naitala ang ' . mb_strtolower($d['proceeding_type'] ?? 'pagdinig') . ' noong '
                  . date('F j, Y', strtotime($d['date_conducted'] ?? 'today')) . '.',
            null, 'iir', $id
        );

        // Files attached alongside the report.
        (new AttachmentStore())->save((int) $d['complaint_id'],
            $_FILES['attachments'] ?? null, $_POST['attachment_names'] ?? '[]');

        // Filing a report is active work on the case, so it moves to Ongoing
        // exactly as pressing Proceed would. A closed case is left alone: a
        // report written up afterwards should not reopen it.
        $case = (new Complaint())->find((int) $d['complaint_id']);
        if ($case && !Workflow::isTerminal($case['status'],
                ($case['case_type'] ?? 'complaint') === 'incident'
                    ? Workflow::INCIDENT : Workflow::COMPLAINT)
                  && $case['status'] !== 'Ongoing') {
            (new Complaint())->changeStatus((int) $d['complaint_id'], 'Ongoing',
                $clientNote !== '' ? $clientNote : null);
        }

        AuditLogger::log('create', 'iir_records', $id, 'Filed an Incident Investigation Report');
        return $id;
    }

    /**
     * The Monitoring Form, as submitted from inside the Monitor dialog.
     *
     * The same record as `storeIir()` writes — the form formerly called an
     * Investigation & Inquiry Report is now called a Monitoring Form, and one
     * document does not need two tables. What differs is everything around
     * the insert: `storeIir()` was written for a standalone page, so it makes
     * its own timeline entry, saves its own attachments and moves the case to
     * Ongoing. Called from the Monitor dialog all three would be wrong —
     * CaseAction has already made one timeline entry for the whole submission,
     * the files belong to that entry, and the phase is its decision.
     *
     * @return int|null the new id, or null if the form was not usable
     */
    public function storeMonitoringSheet(int $complaintId, array $d): ?int
    {
        $date = trim($d['ms_date'] ?? '');
        if ($date === '') {
            // No date means the form was opened and abandoned. Storing it
            // would put an undated entry on the resident's timeline.
            return null;
        }

        $types = array_keys(Phase::proceedingTypes());
        $type  = in_array($d['ms_type'] ?? '', $types, true)
               ? $d['ms_type'] : 'Mediation';

        $sides = [];
        foreach (['complainant' => 'complainant_side',
                  'respondent'  => 'respondent_side',
                  'witness'     => 'witnesses'] as $field => $col) {
            $sides[$col] = implode(', ', self::nameList($d['ms_' . $field] ?? '')) ?: null;
        }

        Database::run(
            "INSERT INTO iir_records
                (complaint_id, appointment_id, proceeding_type, date_conducted,
                 place_conducted, complainant_side, respondent_side, witnesses,
                 statements, findings, recommendation, created_by)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?)",
            [
                $complaintId,
                (int) ($d['ms_appointment_id'] ?? 0) ?: null,
                $type,
                $date,
                trim($d['ms_place'] ?? '') ?: null,
                $sides['complainant_side'], $sides['respondent_side'], $sides['witnesses'],
                trim($d['ms_statements'] ?? '') ?: null,
                trim($d['ms_findings'] ?? '') ?: null,
                trim($d['ms_recommendation'] ?? '') ?: null,
                Auth::id(),
            ]
        );
        $id = Database::lastId();

        // Everyone named is recorded against the case, exactly as the
        // standalone form does, so the Citizens tabs stay complete. A person
        // who attended a monitoring visit is as much part of the case as one
        // who attended the hearing before it.
        $case     = Database::one(
            "SELECT barangay_id, case_type FROM complaints WHERE id = ?", [$complaintId]) ?: [];
        $brgy     = $case['barangay_id'] ?? null;
        $caseType = $case['case_type'] ?? 'complaint';
        $people = new CasePerson();
        // On a complaint, the complainant side is NOT recorded to Citizens.
        //
        // A complaint already has its complainant on file from the moment it
        // was filed. The names typed on a monitoring sheet are whoever turned
        // up on the day — a relative, a neighbour standing in — and recording
        // them created duplicate citizen records for people who never filed
        // anything. An incident has no complainant on file, so there the
        // names are the only record there is and they are kept.
        $isComplaint = ($caseType ?? '') === 'complaint';

        $roles = ['respondent' => 'respondent', 'witness' => 'witness'];
        if (!$isComplaint) {
            $roles = ['complainant' => 'complainant'] + $roles;
        }

        foreach ($roles as $field => $role) {
            foreach (self::nameList($d['ms_' . $field] ?? '') as $name) {
                $people->record($name, $complaintId, $role,
                                $brgy !== false ? (int) $brgy : null, 'iir');
            }
        }

        AuditLogger::log('create', 'iir_records', $id, 'Filed a Monitoring Form');
        return $id;
    }

    public function idlFor(int $complaintId): ?array
    {
        return Database::one("SELECT * FROM idl_records WHERE complaint_id = ? LIMIT 1", [$complaintId]);
    }

    /**
     * One report, with the case it belongs to. The complaint id is returned
     * alongside so the caller can check the reader is allowed that case —
     * this method deliberately does not decide access itself.
     */
    public function findIir(int $id): ?array
    {
        return Database::one(
            "SELECT r.*, c.tracking_no, c.barangay_id, c.complainant_id,
                    c.is_confidential, c.is_private, c.assigned_to, c.category_id,
                    cat.name AS category_name
             FROM iir_records r
             JOIN complaints c ON c.id = r.complaint_id
             LEFT JOIN categories cat ON cat.id = c.category_id
             WHERE r.id = ?",
            [$id]
        );
    }

    /**
     * Reports already filed on cases, for the Forms page.
     *
     * An IIR's proceeding type maps onto the Forms tabs: a Mediation report
     * belongs under Mediation. Investigation, Interrogation and Hearing have
     * no tab of their own, so they sit under Intake, which is where the
     * intake record of a case lives.
     */
    public function submittedForms(?int $barangayId, string $formType, string $sort = 'Newest'): array
    {
        $map = [
            'Mediation'    => ['Mediation'],
            'Conciliation' => ['Conciliation'],
            'Escalation'   => ['Arbitration'],
            'Resolution'   => ['Hearing'],
            'Intake'       => ['Investigation', 'Interrogation'],
        ];
        $types = $map[$formType] ?? [];
        if (!$types) return [];

        $in  = implode(',', array_fill(0, count($types), '?'));
        $sql = "SELECT r.id, r.proceeding_type, r.date_conducted, r.created_at,
                       CONCAT('INT-', DATE_FORMAT(r.created_at, '%Y'), '-',
                              LPAD(r.id, 3, '0'))       AS reference,
                       CONCAT(r.proceeding_type, ' — ',
                              COALESCE(cat.name, 'Uncategorized')) AS title,
                       c.tracking_no,
                       r.prepared_by                     AS author_name
                FROM iir_records r
                JOIN complaints c      ON c.id = r.complaint_id
                LEFT JOIN categories cat ON cat.id = c.category_id
                WHERE r.proceeding_type IN ({$in})";
        $params = $types;

        if ($barangayId !== null) {
            $sql .= " AND c.barangay_id = ?";
            $params[] = $barangayId;
        }

        $sql .= " ORDER BY r.created_at " . ($sort === 'Oldest' ? 'ASC' : 'DESC') . " LIMIT 50";
        return Database::all($sql, $params);
    }

    public function iirFor(int $complaintId): array
    {
        return Database::all("SELECT * FROM iir_records WHERE complaint_id = ? ORDER BY date_conducted DESC", [$complaintId]);
    }

    /** The downloadable blank-form library. */
    public function library(?int $barangayId, bool $includeArchived = false): array
    {
        $sql = "SELECT * FROM form_library WHERE (barangay_id IS NULL" . ($barangayId ? " OR barangay_id = ?" : "") . ")";
        $params = $barangayId ? [$barangayId] : [];
        if (!$includeArchived) $sql .= " AND is_archived = 0";
        $sql .= " ORDER BY title";
        return Database::all($sql, $params);
    }
}
