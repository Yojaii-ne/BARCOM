<?php
/**
 * Archivable — retiring and restoring a thing, with the reason recorded.
 *
 * Categories, keywords, published forms and the four kinds of request all
 * need the same behaviour: stop showing it, keep the row, and say why. Written
 * once because the alternative is eight near-identical methods that drift
 * apart the first time one of them is corrected.
 *
 * Every kind names its own table and flag, because they disagree: categories
 * and keywords use a positive flag (`is_active`, `active`) while forms and
 * requests use a negative one (`is_archived`). Rather than migrate live data
 * to make them match, the map records which is which.
 */
class Archivable
{
    /**
     * kind => [table, flag column, is the flag positive?, label]
     *
     * A positive flag means 1 = visible; a negative one means 1 = archived.
     */
    private const KINDS = [
        'category'        => ['categories',               'is_active',   true,  'kategorya'],
        'keyword'         => ['category_keywords',        'active',      true,  'keyword'],
        'form'            => ['form_library',             'is_archived', false, 'form'],
        'category_req'    => ['category_requests',        'is_archived', false, 'hiling ng kategorya'],
        'keyword_req'     => ['keyword_suggestions',      'is_archived', false, 'mungkahing keyword'],
        'confid_req'      => ['confidentiality_requests', 'is_archived', false, 'hiling ng confidentiality'],
        'form_req'        => ['form_proposals',           'is_archived', false, 'hiling ng form'],
    ];

    public static function isKind(string $kind): bool
    {
        return isset(self::KINDS[$kind]);
    }

    public static function label(string $kind): string
    {
        return self::KINDS[$kind][3] ?? 'talaan';
    }

    /**
     * Archive or restore one row.
     *
     * A request may only be archived once it has been decided: archiving a
     * pending one would hide it from the person who has to answer it.
     *
     * @return array{ok: bool, error: ?string}
     */
    public static function set(string $kind, int $id, bool $archived, ?string $note = null): array
    {
        if (!isset(self::KINDS[$kind])) {
            return ['ok' => false, 'error' => 'Hindi kilalang uri.'];
        }
        [$table, $flag, $positive] = self::KINDS[$kind];

        $row = Database::one("SELECT * FROM {$table} WHERE id = ?", [$id]);
        if (!$row) {
            return ['ok' => false, 'error' => 'Hindi mahanap ang talaang ito.'];
        }
        if ($archived && ($row['status'] ?? null) === 'pending') {
            return ['ok' => false, 'error' => 'Pagpasyahan muna ito bago i-archive.'];
        }

        // A positive flag is cleared to archive; a negative one is set.
        $value = $positive ? ($archived ? 0 : 1) : ($archived ? 1 : 0);

        $sets   = ["{$flag} = ?"];
        $params = [$value];

        // Only some tables carry the reason columns; the requests keep just
        // the note, and column_exists is cheaper than remembering which.
        if (self::hasColumn($table, 'archive_note')) {
            $sets[]   = 'archive_note = ?';
            $params[] = $note !== null && trim($note) !== '' ? trim($note) : null;
        }
        if (self::hasColumn($table, 'archived_by')) {
            $sets[]   = 'archived_by = ?';
            $params[] = $archived ? Auth::id() : null;
            $sets[]   = 'archived_at = ' . ($archived ? 'NOW()' : 'NULL');
        }

        $params[] = $id;
        Database::run("UPDATE {$table} SET " . implode(', ', $sets) . " WHERE id = ?", $params);

        // Archiving a category takes its keywords with it: a live keyword
        // pointing at a retired category would still match complaints and
        // route them somewhere nobody is looking.
        if ($kind === 'category') {
            Database::run("UPDATE category_keywords SET active = ? WHERE category_id = ?",
                          [$archived ? 0 : 1, $id]);
        }

        AuditLogger::log($archived ? 'archive' : 'restore', $table, $id,
            ($archived ? 'Archived ' : 'Restored ') . self::label($kind)
            . ($note ? ' — ' . mb_substr(trim($note), 0, 120) : ''));

        return ['ok' => true, 'error' => null];
    }

    /** Cached per request: the same table is asked about repeatedly. */
    private static array $columns = [];

    private static function hasColumn(string $table, string $column): bool
    {
        if (!isset(self::$columns[$table])) {
            self::$columns[$table] = array_column(
                Database::all("SHOW COLUMNS FROM {$table}"), 'Field');
        }
        return in_array($column, self::$columns[$table], true);
    }
}
