<?php
class Barangay extends Model
{
    protected string $table = 'barangays';

    public function active(): array
    {
        return Database::all("SELECT * FROM barangays WHERE is_active = 1 ORDER BY name");
    }

    /** The Superadmin Barangays screen: each barangay with its live totals. */
    /**
     * The barangays, with the figures the Overview needs.
     *
     * The administrator is fetched here rather than per row: three barangays
     * is three extra queries today and one per barangay forever after.
     */
    public function withStats(): array
    {
        return Database::all(
            "SELECT b.*,
                    adm.id                                     AS admin_id,
                    CONCAT(adm.first_name, ' ', adm.last_name) AS admin_name,
                    adm.email                                  AS admin_email,
                    (SELECT COUNT(*) FROM users u WHERE u.barangay_id = b.id AND u.role = 'client')   AS resident_count,
                    (SELECT COUNT(*) FROM users u WHERE u.barangay_id = b.id AND u.role = 'employee'
                       AND u.is_archived = 0)                                                          AS staff_count,
                    (SELECT COUNT(*) FROM complaints c WHERE c.barangay_id = b.id)                     AS case_count,
                    (SELECT COUNT(*) FROM complaints c WHERE c.barangay_id = b.id
                       AND c.status IN ('Pending','Ongoing','Scheduled','Mediation'))                  AS active_cases
             FROM barangays b
             -- The barangay's Admin, if it has one. LEFT JOIN because a new
             -- barangay has none, and that is the case Overview must show.
             LEFT JOIN users adm
                    ON adm.barangay_id = b.id AND adm.role = 'admin'
                   AND adm.is_archived = 0
             GROUP BY b.id
             ORDER BY b.name"
        );
    }
}
