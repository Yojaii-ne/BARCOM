<?php
class Appointment extends Model
{
    protected string $table = 'appointments';

    private const SELECT = "
        SELECT a.*, c.tracking_no, c.status AS case_status,
               cat.name AS category_name, b.name AS barangay_name
        FROM appointments a
        JOIN complaints c   ON c.id   = a.complaint_id
        LEFT JOIN categories cat ON cat.id = c.category_id
        JOIN barangays  b   ON b.id   = a.barangay_id
    ";

    /** A resident's appointments. */
    public function forClient(int $userId, bool $upcomingOnly = false): array
    {
        $sql = self::SELECT . " WHERE c.complainant_id = ?";
        if ($upcomingOnly) {
            $sql .= " AND a.scheduled_date >= CURDATE() AND a.status IN ('Scheduled','Rescheduled')";
        }
        $sql .= " ORDER BY a.scheduled_date ASC, a.scheduled_time ASC";
        return Database::all($sql, [$userId]);
    }

    public function nextForClient(int $userId): ?array
    {
        $rows = $this->forClient($userId, true);
        return $rows[0] ?? null;
    }

    /** Today's and upcoming hearings for a barangay. */
    public function forBarangay(int $barangayId, ?string $date = null): array
    {
        $sql = self::SELECT . " WHERE a.barangay_id = ?";
        $params = [$barangayId];
        if ($date) { $sql .= " AND a.scheduled_date = ?"; $params[] = $date; }
        else       { $sql .= " AND a.scheduled_date >= CURDATE()"; }
        $sql .= " ORDER BY a.scheduled_date, a.scheduled_time";
        return Database::all($sql, $params);
    }

    public function forComplaint(int $complaintId): array
    {
        return Database::all(
            "SELECT * FROM appointments WHERE complaint_id = ? ORDER BY scheduled_date DESC", [$complaintId]
        );
    }

    /** Schedule a hearing and move the case to Scheduled in one step. */
    /**
     * Book a hearing, with everything the people attending need to know.
     *
     * The timeline entry points back at the appointment so both staff and the
     * resident can open the full detail rather than only reading a sentence
     * about it. $d carries meeting_type, official_id and the three attendee
     * fields; all are optional so an older caller still works.
     */
    /**
     * Flatten an attendee or official field.
     *
     * One input per person now; older callers pass a single comma-separated
     * string. Both arrive here and leave as a clean, de-duplicated list.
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
                $out[mb_strtolower($name)] = $name;
            }
        }
        return array_values($out);
    }

    /**
     * A resident asks for a different date.
     *
     * Nothing moves: the hearing keeps its date and the case keeps its phase.
     * Only the sub-status changes, so the case surfaces on the Proceedings
     * board under Reschedule Requested where staff can Edit or Cancel it. A
     * request that rescheduled the hearing by itself would let a resident
     * move a hearing nobody had agreed to move — and would leave the other
     * party turning up on the original date.
     *
     * @return bool false when the appointment is not one that can be moved
     */
    /**
     * The appointment a reschedule request applies to.
     *
     * The most recent one that is still ahead of the parties. A case can
     * carry several over its life — each rescheduling files a new sheet — and
     * asking to move "the hearing" means the next one, not the first.
     */
    public function latestFor(int $complaintId): ?array
    {
        return Database::one(
            "SELECT * FROM appointments
              WHERE complaint_id = ?
                AND status IN ('Scheduled', 'Rescheduled', 'Reschedule Requested')
              ORDER BY scheduled_date DESC, scheduled_time DESC, id DESC
              LIMIT 1",
            [$complaintId]
        );
    }

    public function requestReschedule(int $id, string $reason, int $requestedBy): bool
    {
        $appt = $this->find($id);
        if (!$appt || !in_array($appt['status'], ['Scheduled','Rescheduled'], true)) {
            return false;
        }

        $this->update($id, [
            'status'                  => 'Reschedule Requested',
            'reschedule_note'         => $reason,
            'reschedule_requested_by' => $requestedBy,
            'reschedule_requested_at' => date('Y-m-d H:i:s'),
        ]);

        return true;
    }

    public function schedule(int $complaintId, int $barangayId, string $date, string $time,
                             string $venue, string $title = 'Mediation Hearing',
                             array $d = []): int
    {
        // All seven, from the one place that defines them. The list used to
        // be spelled out here as three, so filing a Hearing or an Inspection
        // silently recorded it as a Mediation.
        $type = in_array($d['meeting_type'] ?? '', array_keys(Phase::proceedingTypes()), true)
              ? $d['meeting_type'] : 'Mediation';

        // The officials asked to preside, typed rather than picked: a hearing
        // can be chaired by someone who is not on the staff list, and refusing
        // to record that would make the form lie about who was there.
        $officialNames = self::nameList($d['official_names'] ?? $d['official_name'] ?? '');

        // Where a typed name does match staff of this barangay, the id is
        // stored too, so the profile link still works. A name that matches
        // nobody is kept as text rather than dropped.
        $officialId = null;
        foreach ($officialNames as $name) {
            $match = Database::scalar(
                "SELECT id FROM users
                  WHERE CONCAT(first_name, ' ', last_name) = ? AND barangay_id = ?
                    AND role IN ('admin','employee') AND is_archived = 0
                  LIMIT 1",
                [$name, $barangayId]
            );
            if ($match) { $officialId = (int) $match; break; }
        }

        // The older single id, still honoured for any caller that sends one.
        if ($officialId === null && !empty($d['official_id'])) {
            $candidate = (int) $d['official_id'];
            if (Database::scalar(
                    "SELECT COUNT(*) FROM users WHERE id = ? AND barangay_id = ?
                     AND role IN ('admin','employee') AND is_archived = 0",
                    [$candidate, $barangayId])) {
                $officialId = $candidate;
                $officialNames = $officialNames ?: [(string) Database::scalar(
                    "SELECT CONCAT(first_name,' ',last_name) FROM users WHERE id = ?", [$candidate])];
            }
        }

        $id = $this->create([
            'complaint_id'     => $complaintId,
            'barangay_id'      => $barangayId,
            'title'            => $title,
            'meeting_type'     => $type,
            'official_id'      => $officialId,
            'official_names'   => $officialNames ? implode(', ', $officialNames) : null,
            'complainant_side' => implode(', ', self::nameList($d['complainant_side'] ?? '')) ?: null,
            'respondent_side'  => implode(', ', self::nameList($d['respondent_side'] ?? '')) ?: null,
            'witnesses'        => implode(', ', self::nameList($d['witnesses'] ?? '')) ?: null,
            'scheduled_date'   => $date,
            'scheduled_time'   => $time,
            'venue'            => $venue,
            'created_by'       => Auth::id(),
        ]);

        $official = $officialNames ? implode(', ', $officialNames) : null;

        $note = 'Naka-schedule ang ' . mb_strtolower($type) . ' sa '
              . date('F j, Y', strtotime($date)) . ', ' . date('g:i A', strtotime($time))
              . ' sa ' . $venue . '.'
              . ($official ? ' Mamamahala: ' . $official . '.' : '');

        // Everyone named for the hearing is recorded against the case, so the
        // Citizens tabs show them the same way an IIR's attendees appear.
        $people = new CasePerson();
        foreach ([
            'complainant_side' => 'complainant',
            'respondent_side'  => 'respondent',
            'witnesses'        => 'witness',
        ] as $field => $role) {
            foreach (self::nameList($d[$field] ?? '') as $name) {
                $people->record($name, $complaintId, $role, $barangayId, 'iir');
            }
        }

        (new Complaint())->addUpdate($complaintId, 'schedule', null, 'Scheduled',
                                     $note, null, 'appointment', $id);
        (new Complaint())->changeStatus($complaintId, 'Scheduled', $note);

        return $id;
    }

    /** One appointment, with the case and the official named. */
    public function detail(int $id): ?array
    {
        return Database::one(
            "SELECT a.*, c.tracking_no, c.barangay_id AS case_barangay, c.complainant_id,
                    c.is_confidential, c.category_id, cat.name AS category_name,
                    CONCAT(o.first_name, ' ', o.last_name) AS official_name,
                    o.position AS official_position,
                    CONCAT(cb.first_name, ' ', cb.last_name) AS scheduled_by_name,
                    cb.position AS scheduled_by_position
             FROM appointments a
             JOIN complaints c        ON c.id = a.complaint_id
             LEFT JOIN categories cat ON cat.id = c.category_id
             LEFT JOIN users o        ON o.id = a.official_id
             LEFT JOIN users cb       ON cb.id = a.created_by
             WHERE a.id = ?",
            [$id]
        );
    }

    /**
     * Appointments to show in "Upcoming appointment".
     *
     * Two days ahead, not the whole diary: a hearing three weeks away is not
     * something anyone needs on their home page every morning.
     */
    public function upcoming(?int $barangayId, ?int $clientId = null, int $daysAhead = 2): array
    {
        $sql = "SELECT a.*, c.tracking_no, c.complainant_id,
                       cat.name AS category_name,
                       b.name AS barangay_name,
                       CONCAT(o.first_name, ' ', o.last_name) AS official_name,
                       o.position AS official_position,
                       CONCAT(cb.first_name, ' ', cb.last_name) AS scheduled_by_name
                FROM appointments a
                JOIN complaints c        ON c.id = a.complaint_id
                LEFT JOIN categories cat ON cat.id = c.category_id
                LEFT JOIN users o        ON o.id = a.official_id
                LEFT JOIN users cb       ON cb.id = a.created_by
                LEFT JOIN barangays b    ON b.id = a.barangay_id
                WHERE a.status IN ('Scheduled','Rescheduled')
                  AND a.scheduled_date BETWEEN CURDATE()
                      AND DATE_ADD(CURDATE(), INTERVAL ? DAY)";
        $params = [$daysAhead];

        if ($barangayId !== null) {
            $sql .= " AND a.barangay_id = ?";
            $params[] = $barangayId;
        }
        if ($clientId !== null) {
            // A resident sees only their own hearings.
            $sql .= " AND c.complainant_id = ?";
            $params[] = $clientId;
        }

        $sql .= " ORDER BY a.scheduled_date, a.scheduled_time";
        return Database::all($sql, $params);
    }
}
