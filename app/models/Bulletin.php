<?php
class Bulletin extends Model
{
    protected string $table = 'bulletin_posts';

    /**
     * Posts a resident sees: their own barangay's, plus every city-wide post.
     */
    /**
     * Posts a resident sees: their own barangay's, plus every city-wide post.
     *
     * $filters: search, barangay (an explicit choice from the dropdown, which
     * may differ from the resident's own barangay — the design lets them look
     * at any of them).
     */
    public function feed(?int $barangayId, bool $includeArchived = false, array $filters = []): array
    {
        $sql = "SELECT bp.*, b.name AS barangay_name,
                       CONCAT(u.first_name,' ',u.last_name) AS author_name,
                       u.position AS author_position
                FROM bulletin_posts bp
                LEFT JOIN barangays b ON b.id = bp.barangay_id
                JOIN users u ON u.id = bp.posted_by
                WHERE 1 = 1";
        $params = [];

        // An explicit pick from the dropdown wins over the reader's own
        // barangay; city-wide posts are always included either way.
        $scope = !empty($filters['barangay']) ? (int) $filters['barangay'] : $barangayId;
        if ($scope !== null) {
            $sql .= " AND (bp.barangay_id IS NULL OR bp.barangay_id = ?)";
            $params[] = $scope;
        }

        if (!$includeArchived) {
            $sql .= " AND bp.is_archived = 0";
        }

        if (!empty($filters['search'])) {
            $sql .= " AND (bp.title LIKE ? OR bp.body LIKE ? OR bp.post_type LIKE ?)";
            $like = '%' . $filters['search'] . '%';
            array_push($params, $like, $like, $like);
        }

        $sql .= " ORDER BY bp.is_pinned DESC, bp.created_at DESC LIMIT 100";
        return Database::all($sql, $params);
    }

    /**
     * Take a post down, or put it back.
     *
     * Archived rather than deleted: an announcement the barangay acted on is
     * part of the record of what residents were told and when.
     */
    public function setArchived(int $id, bool $archived): bool
    {
        $post = $this->find($id);
        if (!$post) return false;

        $this->update($id, ['is_archived' => $archived ? 1 : 0]);

        AuditLogger::log($archived ? 'archive' : 'restore', 'bulletin_posts', $id,
            ($archived ? 'Archived ' : 'Restored ') . $post['title']);
        return true;
    }

    public function publish(array $d): int
    {
        return $this->create([
            'barangay_id' => $d['barangay_id'] ?? null,
            'post_type'   => $d['post_type'] ?? 'Announcement',
            'title'       => $d['title'],
            'body'        => $d['body'],
            'image_path'  => $d['image_path'] ?? null,
            'is_pinned'   => !empty($d['is_pinned']) ? 1 : 0,
            'posted_by'   => Auth::id(),
        ]);
    }
}
