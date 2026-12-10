<?php
class User extends Model
{
    protected string $table = 'users';

    public function findByEmail(string $email): ?array
    {
        return Database::one("SELECT * FROM users WHERE email = ? LIMIT 1", [strtolower(trim($email))]);
    }

    public function emailExists(string $email): bool
    {
        return (int) Database::scalar("SELECT COUNT(*) FROM users WHERE email = ?", [strtolower(trim($email))]) > 0;
    }

    /** Register a resident. Password is hashed here so no caller can forget. */
    public function register(array $d): int
    {
        return $this->create([
            'role'          => 'client',
            'barangay_id'   => $d['barangay_id'] ?? null,
            'email'         => strtolower(trim($d['email'])),
            'password_hash' => password_hash($d['password'], PASSWORD_DEFAULT),
            'first_name'    => $d['first_name'],
            'middle_name'   => $d['middle_name'] ?? null,
            'last_name'     => $d['last_name'],
            'birthdate'     => $d['birthdate'] ?? null,
            'sex'           => $d['sex'] ?? null,
            'address'       => $d['address'] ?? null,
        ]);
    }

    public function updatePassword(int $id, string $plain): bool
    {
        return $this->update($id, ['password_hash' => password_hash($plain, PASSWORD_DEFAULT)]);
    }

    public function verifyPassword(int $id, string $plain): bool
    {
        $hash = Database::scalar("SELECT password_hash FROM users WHERE id = ?", [$id]);
        return $hash && password_verify($plain, $hash);
    }

    /**
     * Sort clause shared by the people screens, from the design's dropdown.
     * Whitelisted rather than interpolated, so the value can never reach SQL.
     */
    private function peopleOrder(string $sort): string
    {
        return match ($sort) {
            'Z-A'    => 'u.last_name DESC, u.first_name DESC',
            'Newest' => 'u.created_at DESC',
            'Oldest' => 'u.created_at ASC',
            default  => 'u.last_name ASC, u.first_name ASC',   // A-Z
        };
    }

    /**
     * Residents of one barangay — the Employee "Citizens" screen.
     *
     * @param array|string $filters search string (legacy) or a filter map
     *        with keys: search, sort, barangay
     */
    public function citizens(?int $barangayId, $filters = []): array
    {
        if (is_string($filters)) {
            $filters = ['search' => $filters];
        }

        $sql = "SELECT u.*, b.name AS barangay_name,
                       (SELECT COUNT(*) FROM complaints c WHERE c.complainant_id = u.id) AS complaint_count
                FROM users u
                LEFT JOIN barangays b ON b.id = u.barangay_id
                WHERE u.role = 'client'";
        $params = [];

        // Null means city-wide, which only the Superadmin passes.
        if ($barangayId !== null) {
            $sql .= " AND u.barangay_id = ?";
            $params[] = $barangayId;
        }

        // The Registered / Unverified / Verified sub-tabs each map onto one
        // real id_status, rather than one being "everything else". A rejected
        // ID sits with Unverified: the resident still has to act on it.
        $state = $filters['id_status'] ?? 'all';
        if ($state === 'verified') {
            $sql .= " AND u.id_status = 'verified'";
        } elseif ($state === 'pending') {
            $sql .= " AND u.id_status IN ('pending','rejected')";
        } elseif ($state === 'none') {
            $sql .= " AND u.id_status = 'none'";
        }

        if (!empty($filters['search'])) {
            $sql .= " AND (u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ?
                           OR u.address LIKE ?)";
            $like = '%' . $filters['search'] . '%';
            array_push($params, $like, $like, $like, $like);
        }

        // "Barangay in home address" — which barangay the resident lives in,
        // which is not always the barangay the case was filed to.
        if (!empty($filters['barangay'])) {
            $sql .= " AND u.barangay_id = ?";
            $params[] = (int) $filters['barangay'];
        }

        $sql .= " ORDER BY " . $this->peopleOrder($filters['sort'] ?? 'A-Z') . " LIMIT 200";
        return Database::all($sql, $params);
    }

    /**
     * Every resident in the city — the Superadmin "City Citizens" screen.
     *
     * @param array|string $filters search string (legacy) or a filter map
     */
    public function cityCitizens($filters = []): array
    {
        if (is_string($filters)) {
            $filters = ['search' => $filters];
        }

        $sql = "SELECT u.*, b.name AS barangay_name,
                       (SELECT COUNT(*) FROM complaints c WHERE c.complainant_id = u.id) AS complaint_count
                FROM users u
                LEFT JOIN barangays b ON b.id = u.barangay_id
                WHERE u.role = 'client'";
        $params = [];

        if (!empty($filters['search'])) {
            $sql .= " AND (u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ?
                           OR u.address LIKE ?)";
            $like = '%' . $filters['search'] . '%';
            array_push($params, $like, $like, $like, $like);
        }
        if (!empty($filters['barangay'])) {
            $sql .= " AND u.barangay_id = ?";
            $params[] = (int) $filters['barangay'];
        }

        $sql .= " ORDER BY " . $this->peopleOrder($filters['sort'] ?? 'A-Z') . " LIMIT 300";
        return Database::all($sql, $params);
    }

    /** Staff of one barangay — the Employee "Employees" screen. */
    /**
     * Staff who may be assigned a particular case.
     *
     * Only those who can actually see it. Offering a name that cannot open
     * the case is worse than offering nothing: the Admin assigns it, the
     * assignment appears to work, and the staff member is handed a case that
     * is not in their list.
     *
     * The test is the one the visibility rule uses — they must hold the desk
     * for EVERY confidential category on the case. An ordinary case has no
     * confidential categories, so everyone qualifies.
     *
     * A VAWC case in a barangay where nobody holds the VAWC desk therefore
     * returns nobody, and the caller hides the control entirely. That is the
     * honest answer: the Admin handles those cases themselves until somebody
     * is granted the desk, at which point that person appears here.
     *
     * @return array<int, array> staff rows, assignable ones only
     */
    public function assignableFor(int $complaintId, int $barangayId): array
    {
        return Database::all(
            "SELECT u.*
               FROM users u
              WHERE u.role = 'employee'
                AND u.barangay_id = ?
                AND u.is_archived = 0
                AND u.is_active = 1
                AND NOT EXISTS (
                      SELECT 1
                        FROM complaint_categories cc
                        JOIN categories cat ON cat.id = cc.category_id
                       WHERE cc.complaint_id = ?
                         AND cat.is_confidential = 1
                         AND cc.category_id NOT IN (
                               SELECT ec.category_id FROM employee_categories ec
                                WHERE ec.user_id = u.id))
              ORDER BY u.first_name, u.last_name",
            [$barangayId, $complaintId]
        );
    }

    public function staff(int $barangayId, bool $includeArchived = false,
                          string $search = '', string $sort = 'A-Z'): array
    {
        $sql = "SELECT u.* FROM users u WHERE u.role = 'employee' AND u.barangay_id = ?";
        $params = [$barangayId];

        if (!$includeArchived) $sql .= " AND u.is_archived = 0";

        if ($search !== '') {
            // Also matches the desks they handle, per the design's placeholder.
            $sql .= " AND (u.first_name LIKE ? OR u.last_name LIKE ? OR u.position LIKE ?
                           OR u.employee_no LIKE ?
                           OR EXISTS (SELECT 1 FROM employee_categories ec
                                      JOIN categories c ON c.id = ec.category_id
                                      WHERE ec.user_id = u.id AND c.name LIKE ?))";
            $like = '%' . $search . '%';
            array_push($params, $like, $like, $like, $like, $like);
        }

        $sql .= " ORDER BY " . $this->peopleOrder($sort) . " LIMIT 200";
        return Database::all($sql, $params);
    }

    /**
     * Staff of one barangay, with the desks each holds. The desk names are
     * gathered here rather than queried per row, which would be one query per
     * staff member on a page that lists them all.
     */
    public function staffWithDesks(?int $barangayId, bool $archived = false): array
    {
        $sql = "SELECT u.*, b.name AS barangay_name,
                       (SELECT COUNT(*) FROM employee_categories ec WHERE ec.user_id = u.id) AS desk_count,
                       (SELECT GROUP_CONCAT(c.name ORDER BY c.sort_order SEPARATOR ', ')
                          FROM employee_categories ec
                          JOIN categories c ON c.id = ec.category_id
                         WHERE ec.user_id = u.id) AS desk_names,
                       (SELECT GROUP_CONCAT(ec.category_id ORDER BY ec.category_id SEPARATOR ',')
                          FROM employee_categories ec
                         WHERE ec.user_id = u.id) AS desk_ids
                FROM users u
                LEFT JOIN barangays b ON b.id = u.barangay_id
                WHERE u.role IN ('employee','admin') AND u.is_archived = ?";
        $params = [$archived ? 1 : 0];

        if ($barangayId !== null) {
            $sql .= " AND u.barangay_id = ?";
            $params[] = $barangayId;
        }
        $sql .= " ORDER BY u.role = 'admin' DESC, u.last_name, u.first_name";
        return Database::all($sql, $params);
    }

    /** One staff member, with their barangay. */
    public function staffProfile(int $id): ?array
    {
        return Database::one(
            "SELECT u.*, b.name AS barangay_name
             FROM users u LEFT JOIN barangays b ON b.id = u.barangay_id
             WHERE u.id = ? AND u.role IN ('employee','admin')",
            [$id]
        );
    }

    /** The categories one staff member may open. */
    public function desks(int $userId): array
    {
        return Database::all(
            "SELECT c.id, c.name, c.is_confidential
             FROM employee_categories ec
             JOIN categories c ON c.id = ec.category_id
             WHERE ec.user_id = ?
             ORDER BY c.sort_order, c.name",
            [$userId]
        );
    }

    /**
     * Barangay officials who may be asked to preside over a hearing.
     *
     * The Admin is the Barangay Secretary, and the Chairman is recorded as an
     * employee with that position, so both come from the same table — the
     * position is what distinguishes them, not the role.
     */
    /**
     * The administrators of one barangay.
     *
     * Used to alert somebody when staff ask for intervention. Archived
     * accounts are excluded: alerting a resigned administrator is the same as
     * alerting nobody, but looks like the request was delivered.
     *
     * @return array<int, array>
     */
    public function admins(int $barangayId): array
    {
        return Database::all(
            "SELECT id, first_name, last_name, email
               FROM users
              WHERE barangay_id = ? AND role = 'admin' AND is_archived = 0
              ORDER BY last_name, first_name",
            [$barangayId]
        );
    }

    public function officials(?int $barangayId): array
    {
        $sql = "SELECT id, first_name, last_name, position
                FROM users
                WHERE role IN ('admin','employee') AND is_archived = 0";
        $params = [];

        if ($barangayId !== null) {
            $sql .= " AND barangay_id = ?";
            $params[] = $barangayId;
        }
        // Those who preside first, then everyone else who could stand in.
        $sql .= " ORDER BY
                    CASE
                      WHEN position LIKE '%Chairman%'  THEN 1
                      WHEN position LIKE '%Secretary%' THEN 2
                      WHEN role = 'admin'              THEN 3
                      ELSE 4
                    END, last_name, first_name";
        return Database::all($sql, $params);
    }

    /**
     * Staff or administrators across the city, for the Superadmin's tabs.
     *
     * One query for both, because they differ only by role: writing two would
     * mean fixing every future change twice.
     */
    public function cityStaff(string $role, array $filters = []): array
    {
        $sql = "SELECT u.*, b.name AS barangay_name,
                       (SELECT COUNT(*) FROM employee_categories ec WHERE ec.user_id = u.id) AS desk_count,
                       (SELECT GROUP_CONCAT(c.name ORDER BY c.sort_order SEPARATOR ', ')
                          FROM employee_categories ec
                          JOIN categories c ON c.id = ec.category_id
                         WHERE ec.user_id = u.id) AS desk_names,
                       (SELECT GROUP_CONCAT(ec.category_id ORDER BY ec.category_id SEPARATOR ',')
                          FROM employee_categories ec
                         WHERE ec.user_id = u.id) AS desk_ids,
                       (SELECT COUNT(*) FROM complaints cp
                         WHERE cp.assigned_to = u.id AND cp.case_type = 'complaint') AS case_count,
                       (SELECT COUNT(*) FROM complaints cp
                         WHERE cp.assigned_to = u.id AND cp.case_type = 'incident') AS incident_count
                FROM users u
                LEFT JOIN barangays b ON b.id = u.barangay_id
                WHERE u.role = ?";
        $params = [$role];

        $sql .= " AND u.is_archived = ?";
        $params[] = ($filters['status'] ?? 'Active') === 'Archive' ? 1 : 0;

        if (!empty($filters['barangay'])) {
            $sql .= " AND u.barangay_id = ?";
            $params[] = (int) $filters['barangay'];
        }
        if (!empty($filters['search'])) {
            $sql .= " AND (CONCAT(u.first_name,' ',u.last_name) LIKE ?
                           OR u.email LIKE ? OR u.employee_no LIKE ? OR u.position LIKE ?)";
            $like = '%' . $filters['search'] . '%';
            array_push($params, $like, $like, $like, $like);
        }

        $sql .= " ORDER BY b.name, u.last_name, u.first_name";
        return Database::all($sql, $params);
    }

    public function contacts(int $userId): array
    {
        return Database::all("SELECT * FROM user_contacts WHERE user_id = ? ORDER BY is_primary DESC, id", [$userId]);
    }

    public function addContact(int $userId, string $number, string $label = 'Mobile'): int
    {
        $isFirst = (int) Database::scalar("SELECT COUNT(*) FROM user_contacts WHERE user_id = ?", [$userId]) === 0;
        Database::run(
            "INSERT INTO user_contacts (user_id, contact_no, label, is_primary) VALUES (?, ?, ?, ?)",
            [$userId, $number, $label, $isFirst ? 1 : 0]
        );
        return Database::lastId();
    }

    /** Desks a staff member may open. Drives the confidential-case filter. */
    /**
     * Give a staff member a desk.
     *
     * A desk is what lets somebody open a confidential case, so this is a
     * grant of access and not a label. Idempotent: granting a desk twice is
     * not an error, because the outcome the person wanted is already true.
     */
    public function addCategory(int $userId, int $categoryId): bool
    {
        if ($userId <= 0 || $categoryId <= 0) {
            return false;
        }

        Database::run(
            "INSERT IGNORE INTO employee_categories (user_id, category_id) VALUES (?, ?)",
            [$userId, $categoryId]
        );
        return true;
    }

    /**
     * Take a desk away.
     *
     * Cases already assigned to them by name stay assigned — removing a desk
     * withdraws the standing permission, it does not reach into work already
     * handed to a person. That is deliberate: a case left with nobody able to
     * see it is worse than one person keeping access they were given.
     */
    public function removeCategory(int $userId, int $categoryId): bool
    {
        Database::run(
            "DELETE FROM employee_categories WHERE user_id = ? AND category_id = ?",
            [$userId, $categoryId]
        );
        return true;
    }

    /** The desks this person does NOT hold, for the add control. */
    public function availableCategories(int $userId): array
    {
        return Database::all(
            "SELECT c.id, c.name, c.is_confidential
               FROM categories c
              WHERE c.is_active = 1
                AND c.id NOT IN (SELECT ec.category_id FROM employee_categories ec
                                  WHERE ec.user_id = ?)
              ORDER BY c.name",
            [$userId]
        );
    }

    public function categoryIds(int $userId): array
    {
        return array_map('intval', Database::run(
            "SELECT category_id FROM employee_categories WHERE user_id = ?", [$userId]
        )->fetchAll(PDO::FETCH_COLUMN));
    }
}
