<?php
/**
 * FormProposal — a revised form a barangay wants adopted city-wide.
 *
 * Distinct from form_library, which holds what has already been published.
 * A proposal is still being argued about: other barangays comment on it and
 * the Superadmin decides. Keeping the two apart means the library never
 * contains a form nobody agreed to.
 */
class FormProposal extends Model
{
    protected string $table = 'form_proposals';

    public const TYPES = ['Intake', 'Mediation', 'Conciliation', 'Escalation', 'Resolution'];

    /**
     * Proposals of one type, newest or oldest first.
     *
     * Every barangay's are returned, not just the reader's: the point of the
     * screen is that a barangay sees what the others are proposing.
     */
    public function feed(?string $type = null, string $sort = 'Newest',
                         string $state = 'pending'): array
    {
        $sql = "SELECT p.*,
                       CONCAT(u.first_name, ' ', u.last_name) AS proposed_by_name,
                       u.position AS proposed_by_position,
                       b.name     AS barangay_name,
                       (SELECT COUNT(*) FROM form_proposal_comments c WHERE c.proposal_id = p.id) AS comment_count
                FROM form_proposals p
                JOIN users u          ON u.id = p.proposed_by
                LEFT JOIN barangays b ON b.id = p.barangay_id
                WHERE 1 = 1";
        $params = [];

        // 'archived' cuts across the rest: a request is pending, approved or
        // rejected, and separately either filed away or not.
        if ($state === 'archived') {
            $sql .= " AND p.is_archived = 1";
        } else {
            $sql .= " AND p.is_archived = 0";
            if (in_array($state, ['pending','approved','rejected'], true)) {
                $sql .= " AND p.status = ?";
                $params[] = $state;
            }
        }

        if ($type !== null && in_array($type, self::TYPES, true)) {
            $sql .= " AND p.form_type = ?";
            $params[] = $type;
        }

        // Pending first whichever way the list is sorted: a proposal waiting
        // on a decision is the reason to open this screen.
        $sql .= " ORDER BY p.status = 'pending' DESC, p.created_at "
              . ($sort === 'Oldest' ? 'ASC' : 'DESC')
              . " LIMIT 100";

        return Database::all($sql, $params);
    }

    /** How many proposals sit under each type, for the tab labels. */
    public function countsByType(): array
    {
        $counts = array_fill_keys(self::TYPES, 0);
        foreach (Database::all("SELECT form_type, COUNT(*) AS n FROM form_proposals GROUP BY form_type") as $r) {
            if (isset($counts[$r['form_type']])) {
                $counts[$r['form_type']] = (int) $r['n'];
            }
        }
        return $counts;
    }

    /**
     * Forms the Superadmin has approved, which every barangay may use.
     *
     * Read from form_library rather than from the proposals: the library is
     * what has actually been published, and a proposal marked approved but
     * never published would otherwise appear usable when it is not.
     */
    public function approved(?string $type = null, string $sort = 'Newest',
                             string $state = 'active'): array
    {
        // Archived forms are still readable: staff need to know a form was
        // withdrawn, not merely find it missing.
        $sql = "SELECT fl.*,
                       CONCAT(ab.first_name, ' ', ab.last_name) AS archived_by_name
                FROM form_library fl
                LEFT JOIN users ab ON ab.id = fl.archived_by
                WHERE fl.is_archived = ?";
        $params = [$state === 'archived' ? 1 : 0];

        if ($type !== null && in_array($type, self::TYPES, true)) {
            $sql .= " AND fl.form_type = ?";
            $params[] = $type;
        }
        $sql .= " ORDER BY fl.created_at " . ($sort === 'Oldest' ? 'ASC' : 'DESC') . " LIMIT 100";

        return Database::all($sql, $params);
    }

    /** How many published forms sit under each type, for the gallery tabs. */
    public function libraryCountsByType(string $state = 'active'): array
    {
        $counts = array_fill_keys(self::TYPES, 0);
        foreach (Database::all(
            "SELECT form_type, COUNT(*) AS n FROM form_library
             WHERE is_archived = ? GROUP BY form_type",
            [$state === 'archived' ? 1 : 0]
        ) as $r) {
            if (isset($counts[$r['form_type']])) $counts[$r['form_type']] = (int) $r['n'];
        }
        return $counts;
    }

    /**
     * Withdraw a published form, or bring it back.
     *
     * Not deleted: a case handled last month used this form, and the record of
     * which version was in force then has to survive.
     */
    public function setLibraryArchived(int $id, bool $archived, ?string $note = null): bool
    {
        $f = $this->library($id);
        if (!$f) return false;

        Database::run(
            "UPDATE form_library SET is_archived = ?, archive_note = ?, archived_by = ? WHERE id = ?",
            [$archived ? 1 : 0, $note, $archived ? Auth::id() : null, $id]
        );

        AuditLogger::log($archived ? 'archive' : 'restore', 'form_library', $id,
            ($archived ? 'Withdrew ' : 'Restored ') . $f['title'] . ($note ? ' — ' . $note : ''));
        return true;
    }

    /** One published form, for the download route. */
    public function library(int $id): ?array
    {
        return Database::one("SELECT * FROM form_library WHERE id = ?", [$id]);
    }

    public function comments(int $proposalId): array
    {
        return Database::all(
            "SELECT c.*, CONCAT(u.first_name, ' ', u.last_name) AS author_name,
                    u.position AS author_position, b.name AS barangay_name
             FROM form_proposal_comments c
             JOIN users u          ON u.id = c.author_id
             LEFT JOIN barangays b ON b.id = c.barangay_id
             WHERE c.proposal_id = ?
             ORDER BY c.created_at ASC",
            [$proposalId]
        );
    }

    public function addComment(int $proposalId, string $body): int
    {
        Database::run(
            "INSERT INTO form_proposal_comments (proposal_id, author_id, barangay_id, body)
             VALUES (?, ?, ?, ?)",
            [$proposalId, Auth::id(), Auth::barangayId(), trim($body)]
        );
        return Database::lastId();
    }

    public function propose(array $d): int
    {
        $id = $this->create([
            'title'       => trim($d['title']),
            'form_type'   => in_array($d['form_type'] ?? '', self::TYPES, true) ? $d['form_type'] : 'Intake',
            'description' => trim((string) ($d['description'] ?? '')) ?: null,
            'file_path'   => $d['file_path'] ?? null,
            'proposed_by' => Auth::id(),
            'barangay_id' => Auth::barangayId(),
        ]);

        AuditLogger::log('create', 'form_proposals', $id, "Proposed the form '{$d['title']}'");
        return $id;
    }

    /**
     * Approving publishes the proposal into the shared library, so a form
     * everyone agreed to is actually available to use rather than only
     * marked as agreed.
     */
    public function decide(int $id, bool $approve, ?string $note = null): bool
    {
        $p = $this->find($id);
        if (!$p || $p['status'] !== 'pending') return false;

        Database::run(
            "UPDATE form_proposals SET status = ?, reviewed_by = ?, review_note = ?, reviewed_at = NOW()
             WHERE id = ?",
            [$approve ? 'approved' : 'rejected', Auth::id(), $note, $id]
        );

        if ($approve) {
            Database::run(
                "INSERT INTO form_library (barangay_id, title, form_type, description, file_path, published_by)
                 VALUES (NULL, ?, ?, ?, ?, ?)",
                [$p['title'], $p['form_type'], $p['description'], $p['file_path'], Auth::id()]
            );
        }

        AuditLogger::log($approve ? 'approve_form' : 'reject_form', 'form_proposals', $id,
            ($approve ? 'Approved ' : 'Rejected ') . $p['title']);
        return true;
    }
}
