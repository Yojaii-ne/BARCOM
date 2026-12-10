<?php
class Permission extends Model
{
    protected string $table = 'permissions';

    /** Pages the permission matrix covers, grouped as the design shows them. */
    public const PAGES = [
        'Cases'      => ['cases.board','cases.detail','cases.process','cases.recategorize','cases.close'],
        'Forms'      => ['forms.idl','forms.iir','forms.library'],
        'People'     => ['people.citizens','people.employees','people.verify_id'],
        'Dictionary' => ['dict.categories','dict.keywords','dict.approve'],
        'Comms'      => ['comms.bulletin','comms.alerts'],
        'System'     => ['system.barangays','system.audit','system.permissions','system.config','system.backup'],
    ];

    public function forRole(string $role): array
    {
        $rows = Database::all("SELECT * FROM permissions WHERE role = ?", [$role]);
        $map = [];
        foreach ($rows as $r) $map[$r['page_key']] = $r;
        return $map;
    }

    public function set(string $role, string $pageKey, array $flags): void
    {
        Database::run(
            "INSERT INTO permissions (role, page_key, can_view, can_create, can_edit, can_delete, is_default)
             VALUES (?, ?, ?, ?, ?, ?, 0)
             ON DUPLICATE KEY UPDATE
               can_view = VALUES(can_view), can_create = VALUES(can_create),
               can_edit = VALUES(can_edit), can_delete = VALUES(can_delete), is_default = 0",
            [$role, $pageKey,
             !empty($flags['view']) ? 1 : 0, !empty($flags['create']) ? 1 : 0,
             !empty($flags['edit']) ? 1 : 0, !empty($flags['delete']) ? 1 : 0]
        );
    }

    /** Wipe overrides so the seeded defaults apply again. */
    public function resetToDefaults(): void
    {
        Database::run("DELETE FROM permissions WHERE is_default = 0");
        AuditLogger::log('reset_permissions', 'permissions', null, 'Permissions reset to defaults');
    }

    public function can(string $role, string $pageKey, string $ability = 'view'): bool
    {
        if ($role === 'superadmin') return true;
        $col = 'can_' . $ability;
        return (int) Database::scalar(
            "SELECT {$col} FROM permissions WHERE role = ? AND page_key = ?", [$role, $pageKey]
        ) === 1;
    }
}
