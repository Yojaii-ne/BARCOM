<?php
class Category extends Model
{
    protected string $table = 'categories';

    public function active(): array
    {
        return Database::all("SELECT * FROM categories WHERE is_active = 1 ORDER BY sort_order, name");
    }

    /** Categories with their keyword counts — the Categories screen. */
    public function withKeywordCounts(): array
    {
        return Database::all(
            "SELECT c.*,
                    SUM(k.tier = 'LOW')    AS low_count,
                    SUM(k.tier = 'MEDIUM') AS medium_count,
                    SUM(k.tier = 'HIGH')   AS high_count,
                    COUNT(k.id)            AS total_keywords
             FROM categories c
             LEFT JOIN category_keywords k ON k.category_id = c.id AND k.active = 1
             GROUP BY c.id
             ORDER BY c.sort_order, c.name"
        );
    }

    /**
     * Categories a given user may see in a filter dropdown.
     *
     * A confidential category (VAWC) is listed only for staff who hold that
     * desk. Leaving it in the dropdown for everyone else would announce that
     * such cases exist and let them be filtered for, which is the opposite of
     * confidential — so it is excluded from the list, not just from results.
     *
     * The Admin and Superadmin see every category, because raised
     * confidential cases land in the Admin's queue.
     */
    public function visibleTo(?int $userId, ?string $role = null): array
    {
        $role = $role ?? Auth::role();

        if (in_array($role, ['admin', 'superadmin'], true)) {
            return $this->active();
        }

        return Database::all(
            "SELECT c.* FROM categories c
             WHERE c.is_active = 1
               AND (c.is_confidential = 0
                    OR EXISTS (SELECT 1 FROM employee_categories ec
                               WHERE ec.category_id = c.id AND ec.user_id = ?))
             ORDER BY c.sort_order, c.name",
            [$userId]
        );
    }

    /** How many confidential categories this user cannot see. */
    public function hiddenCountFor(?int $userId, ?string $role = null): int
    {
        $role = $role ?? Auth::role();
        if (in_array($role, ['admin', 'superadmin'], true)) {
            return 0;
        }

        return (int) Database::scalar(
            "SELECT COUNT(*) FROM categories c
             WHERE c.is_active = 1 AND c.is_confidential = 1
               AND NOT EXISTS (SELECT 1 FROM employee_categories ec
                               WHERE ec.category_id = c.id AND ec.user_id = ?)",
            [$userId]
        );
    }

    /**
     * Keyword suggestions from every barangay, with their comments.
     *
     * Read-only for staff: they see what is being proposed and what other
     * barangays said about it, but only the Superadmin approves.
     */
    public function keywordSuggestions(int $limit = 30): array
    {
        $rows = Database::all(
            "SELECT ks.*, c.name AS category_name,
                    CONCAT(u.first_name, ' ', u.last_name) AS suggested_by_name,
                    u.position AS suggested_by_position,
                    b.name AS barangay_name,
                    (SELECT COUNT(*) FROM keyword_suggestion_comments kc
                      WHERE kc.suggestion_id = ks.id) AS comment_count
             FROM keyword_suggestions ks
             JOIN categories c     ON c.id = ks.category_id
             JOIN users u          ON u.id = ks.suggested_by
             LEFT JOIN barangays b ON b.id = ks.barangay_id
             ORDER BY ks.status = 'pending' DESC, ks.created_at DESC
             LIMIT " . (int) $limit
        );

        foreach ($rows as &$r) {
            $r['comments'] = Database::all(
                "SELECT kc.*, CONCAT(u.first_name, ' ', u.last_name) AS author_name,
                        u.position AS author_position, b.name AS barangay_name
                 FROM keyword_suggestion_comments kc
                 JOIN users u          ON u.id = kc.author_id
                 LEFT JOIN barangays b ON b.id = kc.barangay_id
                 WHERE kc.suggestion_id = ?
                 ORDER BY kc.created_at ASC",
                [$r['id']]
            );
        }
        return $rows;
    }

    /** Every word in one category, grouped by tier. For the detail page. */
    /**
     * Keyword suggestions, filtered by state.
     *
     * 'archived' cuts across the others: a request is pending, approved or
     * rejected, and separately either filed away or not.
     */
    public function keywordRequests(string $state = 'pending'): array
    {
        $sql = "SELECT ks.*, c.name AS category_name,
                       CONCAT(u.first_name, ' ', u.last_name) AS suggested_by_name,
                       u.position AS suggested_by_position,
                       b.name AS barangay_name,
                       (SELECT COUNT(*) FROM keyword_suggestion_comments kc
                         WHERE kc.suggestion_id = ks.id) AS comment_count
                FROM keyword_suggestions ks
                JOIN categories c     ON c.id = ks.category_id
                JOIN users u          ON u.id = ks.suggested_by
                LEFT JOIN barangays b ON b.id = ks.barangay_id
                WHERE 1 = 1";
        $params = [];

        if ($state === 'archived') {
            $sql .= " AND ks.is_archived = 1";
        } else {
            $sql .= " AND ks.is_archived = 0";
            if (in_array($state, ['pending','approved','rejected'], true)) {
                $sql .= " AND ks.status = ?";
                $params[] = $state;
            }
        }

        $sql .= " ORDER BY ks.status = 'pending' DESC, ks.created_at DESC LIMIT 60";

        $rows = Database::all($sql, $params);
        foreach ($rows as &$r) {
            $r['comments'] = Database::all(
                "SELECT kc.*, CONCAT(u.first_name, ' ', u.last_name) AS author_name,
                        b.name AS barangay_name
                 FROM keyword_suggestion_comments kc
                 JOIN users u          ON u.id = kc.author_id
                 LEFT JOIN barangays b ON b.id = kc.barangay_id
                 WHERE kc.suggestion_id = ?
                 ORDER BY kc.created_at ASC",
                [$r['id']]
            );
        }
        return $rows;
    }

    public function keywordsByTier(int $categoryId): array
    {
        $out = ['HIGH' => [], 'MEDIUM' => [], 'LOW' => []];
        foreach (Database::all(
            "SELECT tier, keyword, language FROM category_keywords
             WHERE category_id = ? ORDER BY FIELD(tier,'HIGH','MEDIUM','LOW'), keyword",
            [$categoryId]
        ) as $r) {
            $out[$r['tier']][] = $r;
        }
        return $out;
    }

    /**
     * The dictionary: categories with their keywords grouped by tier.
     *
     * $state is 'active' or 'archived'. Archived categories carry their
     * keywords with them, so asking for archived returns both the categories
     * that were retired and the keywords retired on their own.
     */
    public function dictionary(string $state = 'active'): array
    {
        $active = $state !== 'archived';

        $cats = Database::all(
            "SELECT c.*,
                    CONCAT(ab.first_name, ' ', ab.last_name) AS archived_by_name
             FROM categories c
             LEFT JOIN users ab ON ab.id = c.archived_by
             WHERE c.is_active = ?
             ORDER BY c.sort_order, c.name",
            [$active ? 1 : 0]
        );

        foreach ($cats as &$c) {
            $c['tiers'] = ['HIGH' => [], 'MEDIUM' => [], 'LOW' => []];
            foreach (Database::all(
                "SELECT k.*, CONCAT(ab.first_name, ' ', ab.last_name) AS archived_by_name
                 FROM category_keywords k
                 LEFT JOIN users ab ON ab.id = k.archived_by
                 WHERE k.category_id = ? AND k.active = ?
                 ORDER BY FIELD(k.tier,'HIGH','MEDIUM','LOW'), k.keyword",
                [$c['id'], $active ? 1 : 0]
            ) as $k) {
                $c['tiers'][$k['tier']][] = $k;
            }
            $c['keyword_total'] = array_sum(array_map('count', $c['tiers']));
        }
        unset($c);

        // An archived view with nothing retired in it is noise, so categories
        // that are live and have no retired keywords are dropped from it.
        if (!$active) {
            return $cats;
        }
        return $cats;
    }

    /**
     * Keywords retired on their own, while their category stayed live.
     *
     * These would otherwise be invisible: the archived dictionary lists
     * archived categories, and a live category does not appear there.
     */
    /**
     * Retire or restore a category, recording who and why.
     *
     * Never deleted: a case filed last year under a category the barangay no
     * longer uses still has to say what it was filed under.
     */
    public function setArchived(int $id, bool $archived, ?string $note = null): bool
    {
        $c = $this->find($id);
        if (!$c) return false;

        Database::run(
            "UPDATE categories
                SET is_active = ?, archive_note = ?, archived_by = ?, archived_at = ?
              WHERE id = ?",
            [$archived ? 0 : 1, $note, $archived ? Auth::id() : null,
             $archived ? date('Y-m-d H:i:s') : null, $id]
        );

        AuditLogger::log($archived ? 'archive' : 'restore', 'categories', $id,
            ($archived ? 'Archived ' : 'Restored ') . $c['name'] . ($note ? ' — ' . $note : ''));
        return true;
    }

    /**
     * Retire or restore one keyword.
     *
     * An archived keyword stops matching new complaints but is not deleted —
     * the cases it already routed were routed for a reason, and that reason
     * should stay visible.
     */
    public function setKeywordArchived(int $keywordId, bool $archived, ?string $note = null): bool
    {
        $k = Database::one("SELECT * FROM category_keywords WHERE id = ?", [$keywordId]);
        if (!$k) return false;

        Database::run(
            "UPDATE category_keywords SET active = ?, archive_note = ? WHERE id = ?",
            [$archived ? 0 : 1, $note, $keywordId]
        );

        AuditLogger::log($archived ? 'archive' : 'restore', 'category_keywords', $keywordId,
            ($archived ? 'Archived ' : 'Restored ') . "'{$k['keyword']}'" . ($note ? ' — ' . $note : ''));
        return true;
    }

    public function archivedKeywordsOfLiveCategories(): array
    {
        $rows = Database::all(
            "SELECT k.*, c.name AS category_name, c.department,
                    CONCAT(ab.first_name, ' ', ab.last_name) AS archived_by_name
             FROM category_keywords k
             JOIN categories c ON c.id = k.category_id
             LEFT JOIN users ab ON ab.id = k.archived_by
             WHERE k.active = 0 AND c.is_active = 1
             ORDER BY c.sort_order, FIELD(k.tier,'HIGH','MEDIUM','LOW'), k.keyword"
        );

        $out = [];
        foreach ($rows as $k) {
            $out[$k['category_name']]['department'] = $k['department'];
            $out[$k['category_name']]['tiers'][$k['tier']][] = $k;
        }
        return $out;
    }

    /**
     * The three kinds of request, filtered by state.
     *
     * One method for all three because they differ only in which table they
     * read: writing three would mean fixing the same filter three times.
     */
    public function requests(string $kind, string $state = 'pending'): array
    {
        // The author column differs per table, so it is named rather than
        // guessed: referencing a column that does not exist is a SQL error,
        // not an empty result.
        $tables = [
            'category'        => ['category_requests',        'category_request_comments',        'request_id',    'requested_by'],
            'keyword'         => ['keyword_suggestions',      'keyword_suggestion_comments',      'suggestion_id', 'suggested_by'],
            'confidentiality' => ['confidentiality_requests', 'confidentiality_request_comments', 'request_id',    'requested_by'],
        ];
        if (!isset($tables[$kind])) return [];
        [$table, $commentTable, $fk, $authorCol] = $tables[$kind];

        $where = match ($state) {
            'approved' => "r.status = 'approved' AND r.is_archived = 0",
            'rejected' => "r.status = 'rejected' AND r.is_archived = 0",
            'archived' => "r.is_archived = 1",
            default    => "r.status = 'pending' AND r.is_archived = 0",
        };

        $extra = match ($kind) {
            'keyword'         => ", c.name AS category_name",
            'confidentiality' => ", c.name AS category_name, c.is_confidential AS currently_confidential",
            default           => "",
        };
        $join = $kind === 'category' ? "" : "JOIN categories c ON c.id = r.category_id";

        $rows = Database::all(
            "SELECT r.*{$extra},
                    CONCAT(u.first_name, ' ', u.last_name) AS requested_by_name,
                    u.position AS requested_by_position,
                    b.name AS barangay_name,
                    (SELECT COUNT(*) FROM {$commentTable} cc WHERE cc.{$fk} = r.id) AS comment_count
             FROM {$table} r
             {$join}
             JOIN users u          ON u.id = r.{$authorCol}
             LEFT JOIN barangays b ON b.id = r.barangay_id
             WHERE {$where}
             ORDER BY r.created_at DESC
             LIMIT 60"
        );

        foreach ($rows as &$r) {
            $r['comments'] = Database::all(
                "SELECT cc.*, CONCAT(u.first_name, ' ', u.last_name) AS author_name,
                        b.name AS barangay_name
                 FROM {$commentTable} cc
                 JOIN users u          ON u.id = cc.author_id
                 LEFT JOIN barangays b ON b.id = cc.barangay_id
                 WHERE cc.{$fk} = ?
                 ORDER BY cc.created_at ASC",
                [$r['id']]
            );
            if ($kind === 'category') {
                $r['keywords'] = (new CategoryRequest())->keywords((int) $r['id']);
            }
        }
        return $rows;
    }

    public function keywords(int $categoryId, ?string $tier = null): array
    {
        $sql = "SELECT * FROM category_keywords WHERE category_id = ? AND active = 1";
        $params = [$categoryId];
        if ($tier) { $sql .= " AND tier = ?"; $params[] = $tier; }
        $sql .= " ORDER BY FIELD(tier,'HIGH','MEDIUM','LOW'), keyword";
        return Database::all($sql, $params);
    }

    /**
     * Superadmin only. Barangay staff must go through keyword_suggestions —
     * never write to category_keywords from a barangay screen.
     */
    public function addKeyword(int $categoryId, string $tier, string $keyword,
                               string $language = 'en', bool $isSubject = false): int
    {
        Database::run(
            "INSERT IGNORE INTO category_keywords
                (category_id, tier, keyword, language, is_subject, added_by, approved_by)
             VALUES (?, ?, ?, ?, ?, ?, ?)",
            [$categoryId, $tier, mb_strtolower(trim($keyword)), $language, $isSubject ? 1 : 0,
             Auth::id(), Auth::id()]
        );
        return Database::lastId();
    }

    public function pendingSuggestions(): array
    {
        return Database::all(
            "SELECT ks.*, c.name AS category_name, b.name AS barangay_name,
                    CONCAT(u.first_name,' ',u.last_name) AS suggested_by_name
             FROM keyword_suggestions ks
             JOIN categories c ON c.id = ks.category_id
             LEFT JOIN barangays b ON b.id = ks.barangay_id
             JOIN users u ON u.id = ks.suggested_by
             WHERE ks.status = 'pending'
             ORDER BY ks.created_at ASC"
        );
    }

    /** Promote a suggestion into the live dictionary. */
    public function approveSuggestion(int $suggestionId, ?string $note = null): bool
    {
        $s = Database::one("SELECT * FROM keyword_suggestions WHERE id = ? AND status = 'pending'", [$suggestionId]);
        if (!$s) return false;

        $this->addKeyword((int) $s['category_id'], $s['tier'], $s['keyword'], $s['language']);
        Database::run(
            "UPDATE keyword_suggestions SET status='approved', reviewed_by=?, review_note=?, reviewed_at=NOW() WHERE id=?",
            [Auth::id(), $note, $suggestionId]
        );
        AuditLogger::log('approve_keyword', 'keyword_suggestions', $suggestionId,
            "Approved keyword '{$s['keyword']}' ({$s['tier']})");
        return true;
    }

    public function rejectSuggestion(int $suggestionId, ?string $note = null): bool
    {
        Database::run(
            "UPDATE keyword_suggestions SET status='rejected', reviewed_by=?, review_note=?, reviewed_at=NOW()
             WHERE id=? AND status='pending'",
            [Auth::id(), $note, $suggestionId]
        );
        return true;
    }

    /**
     * Departments that could still be brought onto a case.
     *
     * Excludes the case's own categories and anyone already collaborating —
     * offering them would produce a choice that quietly does nothing.
     */
    public function available(int $complaintId): array
    {
        return Database::all(
            "SELECT c.id, c.name
               FROM categories c
              WHERE c.is_active = 1
                AND c.id NOT IN (SELECT cc.category_id FROM complaint_categories cc
                                  WHERE cc.complaint_id = ?)
                AND c.id NOT IN (SELECT cw.category_id FROM case_collaborators cw
                                  WHERE cw.complaint_id = ?)
              ORDER BY c.name",
            [$complaintId, $complaintId]
        );
    }
}
