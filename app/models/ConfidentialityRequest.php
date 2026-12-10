<?php
/**
 * ConfidentialityRequest — asking for a category to be made confidential.
 *
 * is_confidential lives on the category, so it is city-wide: one barangay
 * flipping it would change what every other barangay's staff can open. That
 * makes it a request the Superadmin decides, not a setting an Admin toggles.
 */
class ConfidentialityRequest extends Model
{
    protected string $table = 'confidentiality_requests';

    /**
     * Every barangay's requests, pending first.
     *
     * Not scoped to the reader's barangay on purpose: the point of the screen
     * is that an Admin sees what the others are asking for, and can say so
     * before the Superadmin decides.
     */
    public function feed(int $limit = 30): array
    {
        $rows = Database::all(
            "SELECT r.*, c.name AS category_name, c.is_confidential AS currently_confidential,
                    CONCAT(u.first_name, ' ', u.last_name) AS requested_by_name,
                    u.position AS requested_by_position,
                    b.name AS barangay_name,
                    (SELECT COUNT(*) FROM confidentiality_request_comments cc
                      WHERE cc.request_id = r.id) AS comment_count
             FROM confidentiality_requests r
             JOIN categories c     ON c.id = r.category_id
             JOIN users u          ON u.id = r.requested_by
             LEFT JOIN barangays b ON b.id = r.barangay_id
             WHERE r.is_archived = 0
             ORDER BY r.status = 'pending' DESC, r.created_at DESC
             LIMIT " . (int) $limit
        );

        foreach ($rows as &$r) {
            $r['comments'] = $this->comments((int) $r['id']);
        }
        return $rows;
    }

    public function comments(int $requestId): array
    {
        return Database::all(
            "SELECT cc.*, CONCAT(u.first_name, ' ', u.last_name) AS author_name,
                    u.position AS author_position, b.name AS barangay_name
             FROM confidentiality_request_comments cc
             JOIN users u          ON u.id = cc.author_id
             LEFT JOIN barangays b ON b.id = cc.barangay_id
             WHERE cc.request_id = ?
             ORDER BY cc.created_at ASC",
            [$requestId]
        );
    }

    public function addComment(int $requestId, string $body): int
    {
        Database::run(
            "INSERT INTO confidentiality_request_comments (request_id, author_id, barangay_id, body)
             VALUES (?, ?, ?, ?)",
            [$requestId, Auth::id(), Auth::barangayId(), trim($body)]
        );
        return Database::lastId();
    }

    /**
     * Ask for a change. The direction is derived from the category's current
     * state rather than chosen: asking to make a confidential category
     * confidential is not a request anyone means to file.
     */
    public function request(int $categoryId, string $reason): ?int
    {
        $category = Database::one("SELECT * FROM categories WHERE id = ? AND is_active = 1", [$categoryId]);
        if (!$category || trim($reason) === '') {
            return null;
        }

        // One open request per category: a second would split the discussion
        // and leave the Superadmin two half-argued cases.
        $open = Database::scalar(
            "SELECT COUNT(*) FROM confidentiality_requests WHERE category_id = ? AND status = 'pending'",
            [$categoryId]
        );
        if ($open) {
            return null;
        }

        $id = $this->create([
            'category_id'  => $categoryId,
            'direction'    => $category['is_confidential'] ? 'remove' : 'make',
            'reason'       => trim($reason),
            'requested_by' => Auth::id(),
            'barangay_id'  => Auth::barangayId(),
        ]);

        AuditLogger::log('create', 'confidentiality_requests', $id,
            "Asked to change confidentiality on {$category['name']}");
        return $id;
    }

    /** Is there already an open request for this category? */
    public function hasOpen(int $categoryId): bool
    {
        return (bool) Database::scalar(
            "SELECT COUNT(*) FROM confidentiality_requests WHERE category_id = ? AND status = 'pending'",
            [$categoryId]
        );
    }

    /**
     * The Superadmin's decision. Approving applies the change, so a request
     * that is marked approved has actually taken effect rather than merely
     * being agreed to.
     */
    public function decide(int $id, bool $approve, ?string $note = null): bool
    {
        $r = $this->find($id);
        if (!$r || $r['status'] !== 'pending') {
            return false;
        }

        Database::run(
            "UPDATE confidentiality_requests
                SET status = ?, reviewed_by = ?, review_note = ?, reviewed_at = NOW()
              WHERE id = ?",
            [$approve ? 'approved' : 'rejected', Auth::id(), $note, $id]
        );

        if ($approve) {
            Database::run("UPDATE categories SET is_confidential = ? WHERE id = ?",
                          [$r['direction'] === 'make' ? 1 : 0, $r['category_id']]);

            // Existing cases follow the category: a case filed under a
            // category that has just become confidential should not stay
            // readable by every desk.
            Database::run("UPDATE complaints SET is_confidential = ? WHERE category_id = ?",
                          [$r['direction'] === 'make' ? 1 : 0, $r['category_id']]);
        }

        AuditLogger::log($approve ? 'approve_confidentiality' : 'reject_confidentiality',
            'confidentiality_requests', $id,
            ($approve ? 'Approved' : 'Rejected') . " a confidentiality change");
        return true;
    }
}
