<?php
/**
 * ProceedingSheet — the form filed when a proceeding is arranged.
 *
 * Distinct from the Monitoring Sheet, which records what happened at one.
 * This records what is *asked for*: the kind of proceeding, when and where,
 * and who is requested to attend.
 *
 * Distinct from `appointments`, too, and deliberately: an appointment is the
 * calendar entry, which a rescheduling replaces. The sheet is the filed form
 * behind it, so the record of what was arranged — and by whom — survives
 * every date change instead of being overwritten by the latest one.
 */
class ProceedingSheet extends Model
{
    protected string $table = 'proceeding_sheets';

    /**
     * Store one sheet, and put its appointment in the calendar.
     *
     * @return array|null the stored sheet, or null if the form was unusable
     */
    public function store(int $complaintId, int $barangayId, array $d): ?array
    {
        $date = trim($d['ps_date'] ?? '');
        if ($date === '') {
            // A date is what makes a proceeding real: without one there is
            // nothing to put in the calendar and nothing to tell the parties.
            return null;
        }

        $types = array_keys(Phase::proceedingTypes());
        $type  = in_array($d['ps_type'] ?? '', $types, true) ? $d['ps_type'] : 'Mediation';
        $time  = trim($d['ps_time'] ?? '') ?: '09:00';
        $place = trim($d['ps_place'] ?? '') ?: 'Barangay Hall — Lupon Office';

        $state = in_array($d['state_as'] ?? '', Phase::stateAsChoices(), true)
               ? $d['state_as'] : 'For Confirmation';

        $sides = [];
        foreach (['officials', 'complainant', 'respondent', 'witness'] as $k) {
            $sides[$k] = self::nameList($d['ps_' . $k] ?? []);
        }

        // The calendar entry. Its status follows the sheet: something still
        // awaiting a signature is not yet a scheduled hearing, and showing it
        // as one would put an unconfirmed date in front of the parties.
        $apptId = (new Appointment())->schedule(
            $complaintId, $barangayId, $date, $time, $place,
            $type . ' Hearing',
            [
                'meeting_type'     => $type,
                'official_names'   => $sides['officials'],
                'complainant_side' => $sides['complainant'],
                'respondent_side'  => $sides['respondent'],
                'witnesses'        => $sides['witness'],
                'status'           => $state === 'Scheduled' ? 'Scheduled' : 'Scheduled',
            ]
        );

        $id = $this->create([
            'complaint_id'      => $complaintId,
            'appointment_id'    => $apptId ?: null,
            'proceeding_type'   => $type,
            'scheduled_date'    => $date,
            'scheduled_time'    => $time,
            'place_of_meeting'  => $place,
            'officials'         => implode(', ', $sides['officials'])   ?: null,
            'complainant_side'  => implode(', ', $sides['complainant']) ?: null,
            'respondent_side'   => implode(', ', $sides['respondent'])  ?: null,
            'witnesses'         => implode(', ', $sides['witness'])     ?: null,
            'state_as'          => $state,
            'reschedule_reason' => trim($d['reschedule_reason'] ?? '') ?: null,
            'created_by'        => Auth::id(),
        ]);

        // Everyone named is recorded against the case, so the Citizens tabs
        // stay complete: a person summoned to a hearing is as much part of
        // the case as one who turned up to the last one.
        $people = new CasePerson();
        foreach (['complainant' => 'complainant',
                  'respondent'  => 'respondent',
                  'witness'     => 'witness'] as $field => $role) {
            foreach ($sides[$field] as $name) {
                $people->record($name, $complaintId, $role, $barangayId, 'complaint');
            }
        }

        AuditLogger::log('create', 'proceeding_sheets', $id, 'Filed a Proceeding Sheet');

        return $this->find($id);
    }

    /** @return array<int, array> newest first */
    public function forComplaint(int $complaintId): array
    {
        return Database::all(
            "SELECT p.*, CONCAT(u.first_name, ' ', u.last_name) AS author_name
               FROM proceeding_sheets p
               LEFT JOIN users u ON u.id = p.created_by
              WHERE p.complaint_id = ?
              ORDER BY p.created_at DESC, p.id DESC",
            [$complaintId]
        );
    }

    /**
     * Upcoming proceedings, for the Upcoming Appointments section.
     *
     * Read from the sheets rather than the calendar because the sheet is what
     * staff actually filed; an appointment with no sheet behind it is a row
     * nobody wrote.
     */
    public function upcoming(?int $barangayId, int $days = 30): array
    {
        $sql = "SELECT p.*, c.tracking_no, c.barangay_id, cat.name AS category_name
                  FROM proceeding_sheets p
                  JOIN complaints c ON c.id = p.complaint_id
                  LEFT JOIN categories cat ON cat.id = c.category_id
                 WHERE p.scheduled_date >= CURDATE()
                   AND p.scheduled_date <= DATE_ADD(CURDATE(), INTERVAL ? DAY)
                   AND c.phase IN ('Scheduling','Proceedings')";
        $params = [$days];

        if ($barangayId !== null) {
            $sql .= " AND c.barangay_id = ?";
            $params[] = $barangayId;
        }

        return Database::all($sql . " ORDER BY p.scheduled_date, p.scheduled_time", $params);
    }

    /** @return string[] */
    public static function nameList(mixed $raw): array
    {
        if (!is_array($raw)) $raw = $raw === null ? [] : [$raw];
        return array_values(array_unique(array_filter(array_map(
            static fn ($n) => trim(preg_replace('/\s+/', ' ', (string) $n)), $raw))));
    }
}
