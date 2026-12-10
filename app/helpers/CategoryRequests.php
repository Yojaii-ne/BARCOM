<?php
/**
 * CategoryRequests — one place for all three kinds of dictionary change.
 *
 * A category request, a keyword suggestion and a confidentiality request are
 * different asks but the same process: an Admin files it, other Admins
 * comment, the Superadmin decides, and the decision is archived rather than
 * deleted. Three separate implementations would drift the first time one
 * changed, so the differences live in one table below and nowhere else.
 */
class CategoryRequests
{
    /**
     * Per kind: the request table, its comment table, the foreign key in that
     * comment table, and the column naming who filed it. Named rather than
     * guessed, because referencing a column that does not exist is a SQL
     * error, not an empty result.
     */
    private const KINDS = [
        'category' => [
            'table'    => 'category_requests',
            'comments' => 'category_request_comments',
            'fk'       => 'request_id',
            'author'   => 'requested_by',
        ],
        'keyword' => [
            'table'    => 'keyword_suggestions',
            'comments' => 'keyword_suggestion_comments',
            'fk'       => 'suggestion_id',
            'author'   => 'suggested_by',
        ],
        'confidentiality' => [
            'table'    => 'confidentiality_requests',
            'comments' => 'confidentiality_request_comments',
            'fk'       => 'request_id',
            'author'   => 'requested_by',
        ],
    ];

    public static function isKind(string $kind): bool
    {
        return isset(self::KINDS[$kind]);
    }

    private static function meta(string $kind): array
    {
        if (!isset(self::KINDS[$kind])) {
            throw new InvalidArgumentException("Unknown request kind: {$kind}");
        }
        return self::KINDS[$kind];
    }

    // ── Filing ────────────────────────────────────────────────────────────

    /** @return int|null the new id, or null when the input was unusable */
    public function file(string $kind, array $d): ?int
    {
        $reason = trim((string) ($d['reason'] ?? ''));
        if ($reason === '') {
            return null;
        }

        return match ($kind) {
            'category'        => $this->fileCategory($d, $reason),
            'keyword'         => $this->fileKeyword($d, $reason),
            'confidentiality' => (new ConfidentialityRequest())
                                     ->request((int) ($d['category_id'] ?? 0), $reason),
            default           => null,
        };
    }

    private function fileCategory(array $d, string $reason): ?int
    {
        $name = trim((string) ($d['name'] ?? ''));
        if ($name === '') return null;

        // Asking for a category that already exists is a mistake, not a request.
        if (Database::scalar("SELECT COUNT(*) FROM categories WHERE LOWER(name) = ?",
                             [mb_strtolower($name)])) {
            return null;
        }

        Database::run(
            "INSERT INTO category_requests (name, department, reason, requested_by, barangay_id)
             VALUES (?, ?, ?, ?, ?)",
            // department is NOT NULL, so a blank falls back to the office that
            // handles anything unassigned rather than failing the insert.
            [$name, trim((string) ($d['department'] ?? '')) ?: 'Office of the Barangay Secretary',
             $reason, Auth::id(), Auth::barangayId()]
        );
        $id = Database::lastId();

        // The proposed keywords travel with the request, so the Superadmin can
        // see what the category would actually catch.
        foreach (self::splitWords($d['keywords'] ?? '') as $word) {
            Database::run(
                "INSERT INTO category_request_keywords (request_id, tier, keyword, language)
                 VALUES (?, 'MEDIUM', ?, 'tl')",
                [$id, $word]
            );
        }

        AuditLogger::log('create', 'category_requests', $id, "Requested the category '{$name}'");
        return $id;
    }

    private function fileKeyword(array $d, string $reason): ?int
    {
        $categoryId = (int) ($d['category_id'] ?? 0);
        $words      = self::splitWords($d['keyword'] ?? '');
        $tier       = in_array($d['tier'] ?? '', ['HIGH','MEDIUM','LOW'], true) ? $d['tier'] : 'MEDIUM';

        if (!$categoryId || !$words) return null;

        // Stored as one suggestion however many words it names: they were
        // argued for together and should be decided together.
        Database::run(
            "INSERT INTO keyword_suggestions
                (category_id, tier, keyword, language, rationale, suggested_by, barangay_id)
             VALUES (?, ?, ?, 'tl', ?, ?, ?)",
            [$categoryId, $tier, implode(', ', $words), $reason, Auth::id(), Auth::barangayId()]
        );
        $id = Database::lastId();

        AuditLogger::log('create', 'keyword_suggestions', $id,
            "Suggested keywords for category {$categoryId}");
        return $id;
    }

    /** Comma-separated words, trimmed, de-duplicated, blanks dropped. */
    private static function splitWords(string $raw): array
    {
        $out = [];
        foreach (explode(',', $raw) as $w) {
            $w = trim($w);
            if ($w !== '' && mb_strlen($w) <= 120) $out[mb_strtolower($w)] = $w;
        }
        return array_values($out);
    }

    // ── Comments ──────────────────────────────────────────────────────────

    public function comment(string $kind, int $requestId, string $body): bool
    {
        $body = trim($body);
        if ($body === '') return false;

        $m = self::meta($kind);
        if (!Database::scalar("SELECT COUNT(*) FROM {$m['table']} WHERE id = ?", [$requestId])) {
            return false;
        }

        Database::run(
            "INSERT INTO {$m['comments']} ({$m['fk']}, author_id, barangay_id, body)
             VALUES (?, ?, ?, ?)",
            [$requestId, Auth::id(), Auth::barangayId(), $body]
        );
        return true;
    }

    // ── Decisions ─────────────────────────────────────────────────────────

    /**
     * Approve or reject. Approving applies the change, so an approved request
     * has actually taken effect rather than merely being agreed to.
     */
    public function decide(string $kind, int $id, bool $approve, ?string $note = null): bool
    {
        $m   = self::meta($kind);
        $row = Database::one("SELECT * FROM {$m['table']} WHERE id = ?", [$id]);

        if (!$row || $row['status'] !== 'pending') {
            return false;
        }

        if ($kind === 'confidentiality') {
            // Already knows how to apply itself, including to existing cases.
            return (new ConfidentialityRequest())->decide($id, $approve, $note);
        }

        Database::run(
            "UPDATE {$m['table']}
                SET status = ?, review_note = ?, reviewed_by = ?, reviewed_at = NOW()
              WHERE id = ?",
            [$approve ? 'approved' : 'rejected', $note, Auth::id(), $id]
        );

        if ($approve) {
            $kind === 'category' ? $this->applyCategory($row) : $this->applyKeyword($row);
        }

        AuditLogger::log($approve ? 'approve' : 'reject', $m['table'], $id,
            ($approve ? 'Approved ' : 'Rejected ') . $kind . ' request'
            . ($note ? ' — ' . $note : ''));
        return true;
    }

    /** An approved category joins the dictionary, with its proposed words. */
    private function applyCategory(array $row): void
    {
        $next = (int) Database::scalar("SELECT COALESCE(MAX(sort_order), 0) + 1 FROM categories");

        // full_name is NOT NULL and is what the categoriser reports; without
        // it the insert fails outright.
        Database::run(
            "INSERT INTO categories (name, full_name, department, description, sort_order, is_active)
             VALUES (?, ?, ?, ?, ?, 1)",
            [$row['name'], $row['name'], $row['department'] ?: 'Office of the Barangay Secretary',
             $row['reason'], $next]
        );
        $categoryId = Database::lastId();

        foreach (Database::all(
            "SELECT tier, keyword FROM category_request_keywords WHERE request_id = ?",
            [$row['id']]
        ) as $k) {
            Database::run(
                "INSERT IGNORE INTO category_keywords (category_id, tier, keyword, language, active)
                 VALUES (?, ?, ?, 'tl', 1)",
                [$categoryId, $k['tier'], $k['keyword']]
            );
        }

        Database::run("UPDATE category_requests SET created_category_id = ? WHERE id = ?",
                      [$categoryId, $row['id']]);
    }

    /**
     * An approved suggestion becomes live dictionary words.
     *
     * The suggestion may name several, comma-separated, so each becomes its
     * own row — the matcher works word by word.
     */
    private function applyKeyword(array $row): void
    {
        foreach (self::splitWords($row['keyword']) as $word) {
            Database::run(
                "INSERT IGNORE INTO category_keywords (category_id, tier, keyword, language, active)
                 VALUES (?, ?, ?, ?, 1)",
                [$row['category_id'], $row['tier'], $word, $row['language'] ?: 'tl']
            );
        }
    }

    /**
     * File a decided request away, or bring it back.
     *
     * Pending requests cannot be archived: hiding one would hide it from the
     * only person who can answer it.
     */
    public function setArchived(string $kind, int $id, bool $archived, ?string $note = null): bool
    {
        $m   = self::meta($kind);
        $row = Database::one("SELECT * FROM {$m['table']} WHERE id = ?", [$id]);

        if (!$row || ($archived && $row['status'] === 'pending')) {
            return false;
        }

        Database::run("UPDATE {$m['table']} SET is_archived = ?, archive_note = ? WHERE id = ?",
                      [$archived ? 1 : 0, $note, $id]);

        AuditLogger::log($archived ? 'archive' : 'restore', $m['table'], $id,
            ($archived ? 'Archived ' : 'Restored ') . $kind . ' request'
            . ($note ? ' — ' . $note : ''));
        return true;
    }
}
