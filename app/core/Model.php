<?php
/**
 * Model — base class. Subclasses set $table and inherit basic CRUD.
 * Anything beyond that is written as an explicit method on the subclass,
 * so the SQL a screen depends on is readable in one place.
 */
abstract class Model
{
    protected string $table = '';
    protected string $primaryKey = 'id';

    public function find(int $id): ?array
    {
        return Database::one(
            "SELECT * FROM {$this->table} WHERE {$this->primaryKey} = ? LIMIT 1",
            [$id]
        );
    }

    public function all(string $orderBy = 'id DESC', int $limit = 200): array
    {
        return Database::all("SELECT * FROM {$this->table} ORDER BY {$orderBy} LIMIT {$limit}");
    }

    /** Rows matching an equality map: ['status' => 'Pending', 'barangay_id' => 3]. */
    public function where(array $conditions, string $orderBy = 'id DESC', int $limit = 200): array
    {
        if (!$conditions) return $this->all($orderBy, $limit);

        $clauses = [];
        foreach (array_keys($conditions) as $col) {
            $clauses[] = "`{$col}` = ?";
        }
        $sql = "SELECT * FROM {$this->table} WHERE " . implode(' AND ', $clauses)
             . " ORDER BY {$orderBy} LIMIT {$limit}";
        return Database::all($sql, array_values($conditions));
    }

    public function firstWhere(array $conditions): ?array
    {
        $rows = $this->where($conditions, 'id DESC', 1);
        return $rows[0] ?? null;
    }

    /** Column types per table, read once per request. */
    private static array $columns = [];

    /**
     * Blank form values become NULL where the column cannot hold an empty
     * string: dates, numbers and choice (ENUM) columns that allow NULL. A
     * blank birthdate or "— Choose —" then saves as "not given" instead of
     * failing the whole save on a strict database.
     */
    protected function clean(array $data): array
    {
        if (!isset(self::$columns[$this->table])) {
            self::$columns[$this->table] = [];
            try {
                foreach (Database::all("SHOW COLUMNS FROM `{$this->table}`") as $c) {
                    self::$columns[$this->table][$c['Field']] = [
                        'type' => strtolower((string) $c['Type']),
                        'null' => strtoupper((string) $c['Null']) === 'YES',
                    ];
                }
            } catch (Throwable $e) {
                // Leave the data as it is.
            }
        }
        foreach ($data as $col => $val) {
            $info = self::$columns[$this->table][$col] ?? null;
            if ($info === null || !is_string($val) || trim($val) !== '') continue;
            $typed = preg_match('/^(date|datetime|timestamp|time|year|tinyint|smallint|mediumint|int|bigint|decimal|float|double|enum|set)\b/', $info['type']);
            if ($typed && $info['null']) {
                $data[$col] = null;
            }
        }
        return $data;
    }

    public function create(array $data): int
    {
        $data = $this->clean($data);
        $cols = array_keys($data);
        $placeholders = implode(', ', array_fill(0, count($cols), '?'));
        $colList = '`' . implode('`, `', $cols) . '`';
        Database::run(
            "INSERT INTO {$this->table} ({$colList}) VALUES ({$placeholders})",
            array_values($data)
        );
        return Database::lastId();
    }

    public function update(int $id, array $data): bool
    {
        if (!$data) return false;
        $data = $this->clean($data);
        $sets = [];
        foreach (array_keys($data) as $col) {
            $sets[] = "`{$col}` = ?";
        }
        $params = array_values($data);
        $params[] = $id;
        return Database::run(
            "UPDATE {$this->table} SET " . implode(', ', $sets) . " WHERE {$this->primaryKey} = ?",
            $params
        )->rowCount() >= 0;
    }

    public function delete(int $id): bool
    {
        return Database::run(
            "DELETE FROM {$this->table} WHERE {$this->primaryKey} = ?",
            [$id]
        )->rowCount() > 0;
    }

    public function count(array $conditions = []): int
    {
        if (!$conditions) {
            return (int) Database::scalar("SELECT COUNT(*) FROM {$this->table}");
        }
        $clauses = [];
        foreach (array_keys($conditions) as $col) {
            $clauses[] = "`{$col}` = ?";
        }
        return (int) Database::scalar(
            "SELECT COUNT(*) FROM {$this->table} WHERE " . implode(' AND ', $clauses),
            array_values($conditions)
        );
    }
}
