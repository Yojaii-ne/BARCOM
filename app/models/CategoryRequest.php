<?php
/**
 * CategoryRequest — a proposal for a whole new category.
 *
 * The specification's multi-barangay flow:
 *
 *   an Admin proposes  ->  Admins of other barangays comment
 *                      ->  the Superadmin (CITO) approves
 *                      ->  the category rolls out to every barangay
 *
 * Approval creates the category and its keywords together, inside one
 * transaction: a category that exists with none of its proposed keywords
 * would silently route nothing, which is worse than not creating it at all.
 */
class CategoryRequest extends Model
{
    protected string $table = 'category_requests';

    /** Requests with their author, comment count and keyword count. */
    public function feed(string $status = 'pending'): array
    {
        $sql = "SELECT r.*,
                       CONCAT(u.first_name, ' ', u.last_name) AS requested_by_name,
                       u.position                             AS requested_by_position,
                       b.name                                 AS barangay_name,
                       (SELECT COUNT(*) FROM category_request_comments c WHERE c.request_id = r.id) AS comment_count,
                       (SELECT COUNT(*) FROM category_request_keywords k WHERE k.request_id = r.id) AS keyword_count
                FROM category_requests r
                JOIN users u      ON u.id = r.requested_by
                LEFT JOIN barangays b ON b.id = r.barangay_id";
        $params = [];

        if ($status !== 'all') {
            $sql .= " WHERE r.status = ?";
            $params[] = $status;
        }
        $sql .= " ORDER BY r.status = 'pending' DESC, r.created_at DESC LIMIT 100";

        return Database::all($sql, $params);
    }

    public function detail(int $id): ?array
    {
        $row = Database::one(
            "SELECT r.*,
                    CONCAT(u.first_name, ' ', u.last_name) AS requested_by_name,
                    b.name AS barangay_name
             FROM category_requests r
             JOIN users u ON u.id = r.requested_by
             LEFT JOIN barangays b ON b.id = r.barangay_id
             WHERE r.id = ?",
            [$id]
        );
        if (!$row) return null;

        $row['keywords'] = $this->keywords($id);
        $row['comments'] = $this->comments($id);
        return $row;
    }

    /** Proposed keywords, grouped by tier in severity order. */
    public function keywords(int $requestId): array
    {
        $rows = Database::all(
            "SELECT tier, keyword FROM category_request_keywords
             WHERE request_id = ?
             ORDER BY FIELD(tier,'HIGH','MEDIUM','LOW'), keyword",
            [$requestId]
        );

        $out = ['HIGH' => [], 'MEDIUM' => [], 'LOW' => []];
        foreach ($rows as $r) $out[$r['tier']][] = $r['keyword'];
        return $out;
    }

    public function comments(int $requestId): array
    {
        return Database::all(
            "SELECT c.*, CONCAT(u.first_name, ' ', u.last_name) AS author_name,
                    b.name AS barangay_name
             FROM category_request_comments c
             JOIN users u ON u.id = c.author_id
             LEFT JOIN barangays b ON b.id = c.barangay_id
             WHERE c.request_id = ?
             ORDER BY c.created_at ASC",
            [$requestId]
        );
    }

    /**
     * File a new proposal.
     *
     * $keywords arrives as ['HIGH' => 'a, b', 'MEDIUM' => '...'] — comma
     * separated, as the design's textarea collects it.
     */
    public function propose(array $d, array $keywords): int
    {
        $id = $this->create([
            'name'         => trim($d['name']),
            'department'   => trim($d['department']),
            'reason'       => trim($d['reason']),
            'requested_by' => Auth::id(),
            'barangay_id'  => Auth::barangayId(),
        ]);

        foreach ($keywords as $tier => $raw) {
            if (!in_array($tier, ['LOW','MEDIUM','HIGH'], true)) continue;
            foreach ($this->splitKeywords($raw) as $kw) {
                Database::run(
                    "INSERT IGNORE INTO category_request_keywords (request_id, tier, keyword, language)
                     VALUES (?, ?, ?, ?)",
                    [$id, $tier, $kw, $this->guessLanguage($kw)]
                );
            }
        }

        AuditLogger::log('create', 'category_requests', $id,
            "Proposed a new category: {$d['name']}");
        return $id;
    }

    /** "rambulan sa kanto, barilan" -> ['rambulan sa kanto', 'barilan'] */
    private function splitKeywords(string $raw): array
    {
        $parts = preg_split('/[,\n]+/', mb_strtolower($raw));
        $out = [];
        foreach ($parts as $p) {
            $p = trim($p);
            // Under three characters cannot match anything: the engine skips
            // them, so storing them would only mislead whoever reviews this.
            if (mb_strlen($p) >= 3) $out[$p] = true;
        }
        return array_keys($out);
    }

    private function guessLanguage(string $kw): string
    {
        if (preg_match('/\b(ng|sa|na|ang|nang)\b/u', $kw)) return 'taglish';
        return preg_match('/^[a-z\s\-]+$/', $kw) ? 'en' : 'tl';
    }

    public function addComment(int $requestId, string $body): int
    {
        Database::run(
            "INSERT INTO category_request_comments (request_id, author_id, barangay_id, body)
             VALUES (?, ?, ?, ?)",
            [$requestId, Auth::id(), Auth::barangayId(), trim($body)]
        );
        return Database::lastId();
    }

    /**
     * Approve: create the category and all its keywords, or nothing at all.
     *
     * @return array{ok: bool, error: ?string, category_id: ?int}
     */
    public function approve(int $id, array $flags, ?string $note = null): array
    {
        $req = $this->find($id);
        if (!$req || $req['status'] !== 'pending') {
            return ['ok' => false, 'error' => 'Wala nang nakabinbin na request na ito.', 'category_id' => null];
        }

        $name = trim($req['name']);
        if (Database::scalar("SELECT COUNT(*) FROM categories WHERE name = ?", [$name]) > 0) {
            return ['ok' => false,
                    'error' => "May kategoryang '{$name}' na. Palitan muna ang pangalan bago aprubahan.",
                    'category_id' => null];
        }

        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $sort = (int) Database::scalar("SELECT COALESCE(MAX(sort_order), 0) + 1 FROM categories");

            Database::run(
                "INSERT INTO categories
                    (name, full_name, department, description, is_confidential,
                     always_high, auto_low, allows_high, sort_order)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [$name, $name, trim($req['department']), trim($req['reason']),
                 !empty($flags['is_confidential']) ? 1 : 0,
                 !empty($flags['always_high'])     ? 1 : 0,
                 !empty($flags['auto_low'])        ? 1 : 0,
                 isset($flags['allows_high']) && !$flags['allows_high'] ? 0 : 1,
                 $sort]
            );
            $categoryId = Database::lastId();

            // Copy the proposed keywords across as live dictionary entries.
            $rows = Database::all(
                "SELECT tier, keyword, language FROM category_request_keywords WHERE request_id = ?",
                [$id]
            );
            foreach ($rows as $k) {
                Database::run(
                    "INSERT IGNORE INTO category_keywords
                        (category_id, tier, keyword, language, added_by, approved_by)
                     VALUES (?, ?, ?, ?, ?, ?)",
                    [$categoryId, $k['tier'], $k['keyword'], $k['language'],
                     $req['requested_by'], Auth::id()]
                );
            }

            Database::run(
                "UPDATE category_requests
                    SET status = 'approved', reviewed_by = ?, review_note = ?,
                        reviewed_at = NOW(), created_category_id = ?,
                        is_confidential = ?, always_high = ?, auto_low = ?, allows_high = ?
                  WHERE id = ?",
                [Auth::id(), $note, $categoryId,
                 !empty($flags['is_confidential']) ? 1 : 0,
                 !empty($flags['always_high'])     ? 1 : 0,
                 !empty($flags['auto_low'])        ? 1 : 0,
                 isset($flags['allows_high']) && !$flags['allows_high'] ? 0 : 1,
                 $id]
            );

            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            if (DEBUG) error_log('Category approval failed: ' . $e->getMessage());
            return ['ok' => false,
                    'error' => 'Hindi naitala ang kategorya. Walang nabago.',
                    'category_id' => null];
        }

        AuditLogger::log('approve_category', 'category_requests', $id,
            "Approved the category '{$name}' with " . count($rows) . ' keywords');

        // Tell the proposer, and everyone who took the trouble to comment.
        $this->notifyOutcome($id, $req, true, $note);

        return ['ok' => true, 'error' => null, 'category_id' => $categoryId];
    }

    public function reject(int $id, ?string $note = null): bool
    {
        $req = $this->find($id);
        if (!$req || $req['status'] !== 'pending') return false;

        Database::run(
            "UPDATE category_requests
                SET status = 'rejected', reviewed_by = ?, review_note = ?, reviewed_at = NOW()
              WHERE id = ?",
            [Auth::id(), $note, $id]
        );

        AuditLogger::log('reject_category', 'category_requests', $id,
            "Rejected the category request '{$req['name']}'");
        $this->notifyOutcome($id, $req, false, $note);
        return true;
    }

    /** Notify the proposer and each commenter, once each. */
    private function notifyOutcome(int $id, array $req, bool $approved, ?string $note): void
    {
        $recipients = [(int) $req['requested_by'] => true];
        foreach ($this->comments($id) as $c) {
            $recipients[(int) $c['author_id']] = true;
        }
        unset($recipients[Auth::id()]);   // no need to tell the decider

        $title = $approved
            ? "Na-approve ang kategoryang '{$req['name']}'"
            : "Hindi natanggap ang kategoryang '{$req['name']}'";
        $body = $note ?: ($approved
            ? 'Magagamit na ito sa buong lungsod.'
            : 'Walang naidagdag na kategorya.');

        $n = new Notification();
        foreach (array_keys($recipients) as $userId) {
            $n->push($userId, 'approval', $title, $body);
        }
    }

    public function pendingCount(): int
    {
        return (int) Database::scalar("SELECT COUNT(*) FROM category_requests WHERE status = 'pending'");
    }
}
