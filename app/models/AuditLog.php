<?php
class AuditLog extends Model
{
    protected string $table = 'audit_logs';

    public function search(array $filters = []): array
    {
        $sql = "SELECT al.*, CONCAT(u.first_name,' ',u.last_name) AS user_name,
                       u.role AS user_role, b.name AS barangay_name
                FROM audit_logs al
                LEFT JOIN users u     ON u.id = al.user_id
                LEFT JOIN barangays b ON b.id = al.barangay_id
                WHERE 1 = 1";
        $params = [];

        if (!empty($filters['action']))      { $sql .= " AND al.action = ?";      $params[] = $filters['action']; }
        if (!empty($filters['barangay_id'])) { $sql .= " AND al.barangay_id = ?"; $params[] = $filters['barangay_id']; }
        if (!empty($filters['date_from']))   { $sql .= " AND al.created_at >= ?"; $params[] = $filters['date_from'] . ' 00:00:00'; }
        if (!empty($filters['date_to']))     { $sql .= " AND al.created_at <= ?"; $params[] = $filters['date_to']   . ' 23:59:59'; }
        if (!empty($filters['search'])) {
            $sql .= " AND (al.description LIKE ? OR CONCAT(u.first_name,' ',u.last_name) LIKE ?)";
            $like = '%' . $filters['search'] . '%';
            array_push($params, $like, $like);
        }

        $sql .= " ORDER BY al.created_at DESC LIMIT 300";
        return Database::all($sql, $params);
    }
}
