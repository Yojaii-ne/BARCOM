<?php
class Configuration extends Model
{
    protected string $table = 'configurations';

    public function group(string $group): array
    {
        $rows = Database::all("SELECT * FROM configurations WHERE config_group = ? ORDER BY config_key", [$group]);
        $map = [];
        foreach ($rows as $r) $map[$r['config_key']] = $r['config_value'];
        return $map;
    }

    public function get(string $group, string $key, $default = null)
    {
        $v = Database::scalar(
            "SELECT config_value FROM configurations WHERE config_group = ? AND config_key = ?", [$group, $key]
        );
        return $v === false || $v === null ? $default : $v;
    }

    public function set(string $group, string $key, $value): void
    {
        Database::run(
            "INSERT INTO configurations (config_group, config_key, config_value, updated_by)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE config_value = VALUES(config_value), updated_by = VALUES(updated_by)",
            [$group, $key, (string) $value, Auth::id()]
        );
    }
}
