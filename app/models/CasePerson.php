<?php
/**
 * CasePerson — the people named on cases.
 *
 * Complainants and respondents, whether or not they hold an account. The
 * point of the table is the count: before it existed the same neighbour named
 * on four cases was four unrelated strings in three different columns, so
 * "autocount of complaints connected" could not be answered.
 *
 * Names are matched on a normalised form, so "Juan  Dela Cruz" and
 * "juan dela cruz" are recognised as the same person. Matching is scoped to a
 * barangay: two people with the same name in different barangays stay
 * separate, which is the safer assumption for a record that can end up in a
 * hearing.
 */
class CasePerson extends Model
{
    protected string $table = 'case_persons';

    /**
     * Lower-case, strip punctuation, collapse spaces. Deliberately simple:
     * anything cleverer risks merging two different people, which is worse
     * than listing one person twice.
     */
    public static function normalize(string $name): string
    {
        $n = mb_strtolower(trim($name));
        $n = preg_replace('/[.,\'"()\[\]]/u', '', $n);
        $n = preg_replace('/\s+/u', ' ', $n);
        return trim($n);
    }

    /**
     * Find this person, or create them. Returns the person id, or null when
     * the name is too short to be a name at all.
     */
    public function resolve(string $fullName, ?int $barangayId,
                            ?string $contact = null, ?string $address = null,
                            ?int $userId = null): ?int
    {
        $fullName = trim($fullName);
        $norm = self::normalize($fullName);

        // Two characters cannot identify anyone; storing it would only add
        // noise to a screen meant for looking people up.
        if (mb_strlen($norm) < 3) {
            return null;
        }

        $existing = Database::one(
            "SELECT id FROM case_persons WHERE normalized = ? AND (barangay_id <=> ?) LIMIT 1",
            [$norm, $barangayId]
        );

        if ($existing) {
            // Fill in details we did not have before, without overwriting
            // anything already recorded.
            $sets = [];
            $params = [];
            foreach (['contact_no' => $contact, 'address' => $address, 'user_id' => $userId] as $col => $val) {
                if ($val !== null && $val !== '') {
                    $sets[] = "{$col} = COALESCE({$col}, ?)";
                    $params[] = $val;
                }
            }
            if ($sets) {
                $params[] = $existing['id'];
                Database::run("UPDATE case_persons SET " . implode(', ', $sets) . " WHERE id = ?", $params);
            }
            return (int) $existing['id'];
        }

        return $this->create([
            'user_id'     => $userId,
            'full_name'   => $fullName,
            'normalized'  => $norm,
            'contact_no'  => $contact ?: null,
            'address'     => $address ?: null,
            'barangay_id' => $barangayId,
        ]);
    }

    /** Attach a person to a case in a role. Safe to call twice. */
    /**
     * Link a person to a case in a role.
     *
     * The source is upgraded rather than ignored on a repeat. Filing an
     * incident log creates the case first, which records the involved person
     * with source 'complaint'; the log then records the same person again as
     * 'idl'. With INSERT IGNORE that second call was dropped and the row kept
     * the vaguer source, which then excluded it from the Citizens tabs.
     *
     * 'complaint' means only that a case exists. 'idl' and 'iir' mean a person
     * wrote the name on a form, which is the more specific fact, so it wins.
     */
    public function link(int $personId, int $complaintId, string $role, string $source = 'complaint'): void
    {
        Database::run(
            "INSERT INTO case_person_roles (person_id, complaint_id, role, source)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                 source = IF(VALUES(source) IN ('idl','iir'), VALUES(source), source)",
            [$personId, $complaintId, $role, $source]
        );
    }

    /** Resolve and link in one step — what the forms actually call. */
    public function record(string $fullName, int $complaintId, string $role,
                           ?int $barangayId, string $source = 'complaint',
                           ?string $contact = null, ?string $address = null,
                           ?int $userId = null): ?int
    {
        $id = $this->resolve($fullName, $barangayId, $contact, $address, $userId);
        if ($id === null) return null;

        $this->link($id, $complaintId, $role, $source);
        return $id;
    }

    /**
     * The directory, for one role.
     *
     * $filters: search, sort (A-Z | Z-A | Newest | Oldest), barangay.
     * $scopeBarangay restricts to one barangay for staff; null is city-wide.
     */
    public function directory(string $role, array $filters = [], ?int $scopeBarangay = null): array
    {
        $sql = "SELECT p.*,
                       b.name AS barangay_name,
                       COUNT(DISTINCT r.complaint_id) AS case_count,
                       MAX(c.created_at)              AS latest_case,
                       u.id                           AS account_id,
                       u.id_status                    AS account_status,
                       CONCAT(ed.first_name, ' ', ed.last_name) AS edited_by_name,
                       ed.position                    AS edited_by_position
                FROM case_persons p
                -- Only names taken down on a form. A resident who filed
                -- through their own account belongs on the Clients tab, which
                -- reads the account itself; listing them here as well would
                -- show the same person twice with two different records to
                -- edit.
                JOIN case_person_roles r ON r.person_id = p.id AND r.role = ?
                                        AND r.source IN ('idl','iir')
                JOIN complaints c        ON c.id = r.complaint_id
                LEFT JOIN barangays b    ON b.id = p.barangay_id
                LEFT JOIN users u        ON u.id  = p.user_id
                LEFT JOIN users ed       ON ed.id = p.updated_by
                WHERE p.is_archived = ?";
        // Archived people are kept out of the working list but not deleted.
        $params = [$role, !empty($filters['archived']) ? 1 : 0];

        // Staff see only their own barangay's cases.
        if ($scopeBarangay !== null) {
            $sql .= " AND c.barangay_id = ?";
            $params[] = $scopeBarangay;
        }
        if (!empty($filters['barangay'])) {
            $sql .= " AND p.barangay_id = ?";
            $params[] = (int) $filters['barangay'];
        }
        if (!empty($filters['search'])) {
            $sql .= " AND (p.full_name LIKE ? OR p.contact_no LIKE ? OR p.address LIKE ?)";
            $like = '%' . $filters['search'] . '%';
            array_push($params, $like, $like, $like);
        }

        $sql .= " GROUP BY p.id";
        $sql .= match ($filters['sort'] ?? 'A-Z') {
            'Z-A'    => " ORDER BY p.full_name DESC",
            'Newest' => " ORDER BY latest_case DESC",
            'Oldest' => " ORDER BY latest_case ASC",
            default  => " ORDER BY p.full_name ASC",
        };
        $sql .= " LIMIT 300";

        return Database::all($sql, $params);
    }

    /**
     * One person, with who last edited the record.
     *
     * Returns the row whether or not it is archived: an archived person still
     * has a page, or the cases naming them would point nowhere.
     */
    public function profile(int $id): ?array
    {
        return Database::one(
            "SELECT p.*, b.name AS barangay_name,
                    CONCAT(ed.first_name, ' ', ed.last_name) AS edited_by_name,
                    ed.position AS edited_by_position,
                    u.email AS account_email, u.id_status AS account_status
             FROM case_persons p
             LEFT JOIN barangays b ON b.id = p.barangay_id
             LEFT JOIN users ed    ON ed.id = p.updated_by
             LEFT JOIN users u     ON u.id  = p.user_id
             WHERE p.id = ?",
            [$id]
        );
    }

    /** Which roles this person has held, so the page can say so. */
    public function rolesOf(int $id): array
    {
        return array_column(
            Database::all(
                "SELECT DISTINCT role FROM case_person_roles WHERE person_id = ? ORDER BY role",
                [$id]
            ),
            'role'
        );
    }

    /**
     * Edit the demographic detail. The name is deliberately editable — staff
     * correct spellings taken down at a doorstep — but changing it also
     * updates the normalised form, or the person would stop matching on the
     * next case and appear twice.
     */
    /** Why the last save was refused, for the caller to show. */
    private ?string $lastError = null;

    public function lastError(): ?string
    {
        return $this->lastError;
    }

    public function saveProfile(int $id, array $d): bool
    {
        $this->lastError = null;

        $existing = $this->find($id);
        if (!$existing) {
            $this->lastError = 'Hindi mahanap ang talaan.';
            return false;
        }

        $name = trim((string) ($d['full_name'] ?? ''));
        if ($name === '' || mb_strlen(self::normalize($name)) < 3) {
            $this->lastError = 'Kailangan ng wastong pangalan.';
            return false;
        }

        // The contact number is optional, but if one is given it must be a
        // real Philippine mobile number. Stored as the bare eleven digits so
        // "0917-123-4567" and "09171234567" are one person, not two.
        $rawContact = trim((string) ($d['contact_no'] ?? ''));
        $contact    = null;
        if ($rawContact !== '') {
            $contact = phMobile($rawContact);
            if ($contact === null) {
                $this->lastError = phMobileError($rawContact);
                return false;
            }
        }

        $this->update($id, [
            'full_name'    => $name,
            'normalized'   => self::normalize($name),
            'contact_no'   => $contact,
            'address'      => trim((string) ($d['address'] ?? '')) ?: null,
            'barangay_id'  => !empty($d['barangay_id']) ? (int) $d['barangay_id'] : null,
            'birthdate'    => ($d['birthdate'] ?? '') ?: null,
            'sex'          => in_array($d['sex'] ?? '', ['Male','Female','Prefer not to say'], true)
                              ? $d['sex'] : null,
            'civil_status' => in_array($d['civil_status'] ?? '', ['Single','Married','Widowed','Separated'], true)
                              ? $d['civil_status'] : null,
            'occupation'   => trim((string) ($d['occupation'] ?? '')) ?: null,
            'remarks'      => trim((string) ($d['remarks'] ?? '')) ?: null,
            'updated_by'   => Auth::id(),
        ]);

        AuditLogger::log('update', 'case_persons', $id, "Updated the record for {$name}");
        return true;
    }

    /** Retire or restore a record. Nothing is deleted. */
    public function setArchived(int $id, bool $archived): bool
    {
        $person = $this->find($id);
        if (!$person) return false;

        $this->update($id, ['is_archived' => $archived ? 1 : 0, 'updated_by' => Auth::id()]);
        AuditLogger::log($archived ? 'archive' : 'restore', 'case_persons', $id,
            ($archived ? 'Archived ' : 'Restored ') . $person['full_name']);
        return true;
    }

    /** The cases one person is named on, for the detail panel. */
    public function cases(int $personId, ?int $scopeBarangay = null): array
    {
        $sql = "SELECT c.id, c.tracking_no, c.status, c.created_at,
                       r.role, r.source, cat.name AS category_name
                FROM case_person_roles r
                JOIN complaints c ON c.id = r.complaint_id
                LEFT JOIN categories cat ON cat.id = c.category_id
                WHERE r.person_id = ?";
        $params = [$personId];

        if ($scopeBarangay !== null) {
            $sql .= " AND c.barangay_id = ?";
            $params[] = $scopeBarangay;
        }
        $sql .= " ORDER BY c.created_at DESC LIMIT 50";

        return Database::all($sql, $params);
    }
}
