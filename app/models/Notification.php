<?php
class Notification extends Model
{
    protected string $table = 'notifications';

    public function forUser(int $userId, int $limit = 50): array
    {
        return Database::all(
            "SELECT n.*, c.tracking_no
             FROM notifications n
             LEFT JOIN complaints c ON c.id = n.complaint_id
             WHERE n.user_id = ?
             ORDER BY n.created_at DESC LIMIT {$limit}",
            [$userId]
        );
    }

    public function unreadCount(int $userId): int
    {
        return (int) Database::scalar(
            "SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0", [$userId]
        );
    }

    public function markAllRead(int $userId): void
    {
        Database::run(
            "UPDATE notifications SET is_read = 1, read_at = NOW() WHERE user_id = ? AND is_read = 0",
            [$userId]
        );
    }

    /**
     * Record an alert, and email it if the person asked for that.
     *
     * The in-app alert is written first and unconditionally: a mail server
     * that is down or misconfigured must not cost someone the notification
     * itself. Email is the copy, not the record.
     */
    /**
     * Tell the staff responsible for a case that something has happened.
     *
     * The assignee first, and the barangay's Admins always — they are the
     * ones who decide on a withdrawal or a reschedule, and on a case nobody
     * has been assigned to they are the only people who would otherwise
     * find out by chance.
     *
     * Confidential cases are respected: a staff member who cannot open the
     * case is not told it exists. A notification naming a VAWC case would
     * leak exactly what the confidentiality rule protects.
     *
     * @return int how many people were notified
     */
    public function pushToCaseStaff(int $complaintId, string $type,
                                    string $title, string $body): int
    {
        $case = Database::one(
            "SELECT id, barangay_id, assigned_to, is_confidential FROM complaints WHERE id = ?",
            [$complaintId]
        );
        if (!$case) {
            return 0;
        }

        // Admins and the Superadmin see every case in their barangay, so they
        // are always eligible. A staff member is eligible only if they hold
        // every confidential category on the case — the same test the case
        // list uses, so the two can never disagree.
        $people = Database::all(
            "SELECT u.id
               FROM users u
              WHERE u.barangay_id = ?
                AND u.is_active = 1 AND u.is_archived = 0
                AND (
                     u.role IN ('admin', 'superadmin')
                     OR (u.id = ? )
                     OR (u.role = 'employee'
                         AND NOT EXISTS (
                               SELECT 1 FROM complaint_categories cc
                                 JOIN categories cat ON cat.id = cc.category_id
                                WHERE cc.complaint_id = ?
                                  AND cat.is_confidential = 1
                                  AND cc.category_id NOT IN (
                                        SELECT ec.category_id FROM employee_categories ec
                                         WHERE ec.user_id = u.id)))
                    )",
            [$case['barangay_id'], (int) ($case['assigned_to'] ?? 0), $complaintId]
        );

        $sent = 0;
        foreach ($people as $p) {
            // Never notify the person who caused the event: they were there.
            if ((int) $p['id'] === (int) Auth::id()) {
                continue;
            }
            $this->push((int) $p['id'], $type, $title, $body, $complaintId);
            $sent++;
        }
        return $sent;
    }

    /**
     * Tell the staff already involved in a case that it has moved.
     *
     * "Involved" means: assigned to it, or has acted on it before, or works a
     * desk that was brought in to collaborate. That covers the cases you
     * cannot cover with assignment alone — a desk officer who validated a
     * complaint three weeks ago has no assignment on it, but is exactly the
     * person who wants to know it has been completed. It also reaches whoever
     * raised a case to the Admin, because raising it is an action.
     *
     * The person who caused the event is never told about their own action.
     * Confidentiality is respected: somebody who could not open the case is
     * not told it exists, because the alert names it.
     *
     * @return int how many people were told
     */
    public function pushToInvolved(int $complaintId, string $type,
                                   string $title, string $body): int
    {
        $case = Database::one(
            "SELECT id, barangay_id, assigned_to FROM complaints WHERE id = ?", [$complaintId]);
        if (!$case) {
            return 0;
        }

        $people = Database::all(
            "SELECT DISTINCT u.id
               FROM users u
              WHERE u.is_active = 1 AND u.is_archived = 0
                AND u.barangay_id = ?
                AND u.role IN ('employee','admin','superadmin')
                AND (
                      u.id = ?
                      OR u.id IN (SELECT cu.actor_id FROM complaint_updates cu
                                   WHERE cu.complaint_id = ? AND cu.actor_id IS NOT NULL)
                      OR EXISTS (SELECT 1 FROM case_collaborators cw
                                   JOIN employee_categories ec
                                     ON ec.category_id = cw.category_id AND ec.user_id = u.id
                                  WHERE cw.complaint_id = ?)
                    )
                -- Never name a confidential case to somebody who could not
                -- open it. An Admin sees everything in their barangay.
                AND (
                      u.role IN ('admin','superadmin')
                      OR u.id = ?
                      OR NOT EXISTS (
                            SELECT 1 FROM complaint_categories cc
                              JOIN categories cat ON cat.id = cc.category_id
                             WHERE cc.complaint_id = ?
                               AND cat.is_confidential = 1
                               AND cc.category_id NOT IN (
                                     SELECT ec2.category_id FROM employee_categories ec2
                                      WHERE ec2.user_id = u.id))
                    )",
            [$case['barangay_id'], (int) ($case['assigned_to'] ?? 0), $complaintId,
             $complaintId, (int) ($case['assigned_to'] ?? 0), $complaintId]
        );

        $sent = 0;
        foreach ($people as $p) {
            if ((int) $p['id'] === (int) Auth::id()) {
                continue;               // they did it; they know
            }
            $this->push((int) $p['id'], $type, $title, $body, $complaintId);
            $sent++;
        }
        return $sent;
    }

    /**
     * Tell the desks that handle a newly filed case.
     *
     * A complaint arriving as Pending belongs to whoever works that category,
     * and until now nothing told them: it simply appeared on a board they had
     * to think to open. Only staff who hold the category are told, which also
     * keeps a confidential case from being announced to a desk that cannot
     * read it.
     */
    public function pushToCategoryDesks(int $complaintId, string $type,
                                        string $title, string $body): int
    {
        $case = Database::one(
            "SELECT id, barangay_id FROM complaints WHERE id = ?", [$complaintId]);
        if (!$case) {
            return 0;
        }

        $people = Database::all(
            "SELECT DISTINCT u.id
               FROM users u
               JOIN employee_categories ec ON ec.user_id = u.id
               JOIN complaint_categories cc ON cc.category_id = ec.category_id
              WHERE cc.complaint_id = ?
                AND u.barangay_id = ?
                AND u.role = 'employee'
                AND u.is_active = 1 AND u.is_archived = 0",
            [$complaintId, $case['barangay_id']]
        );

        $sent = 0;
        foreach ($people as $p) {
            if ((int) $p['id'] === (int) Auth::id()) {
                continue;
            }
            $this->push((int) $p['id'], $type, $title, $body, $complaintId);
            $sent++;
        }
        return $sent;
    }

    public function push(int $userId, string $type, string $title, string $body, ?int $complaintId = null): int
    {
        $id = $this->create([
            'user_id'      => $userId,
            'complaint_id' => $complaintId,
            'type'         => $type,
            'title'        => $title,
            'body'         => $body,
        ]);

        $this->emailIfWanted($userId, $title, $body, $complaintId);

        // And to their phones, if they turned phone notifications on. Sent
        // after the page is delivered, so this never slows the action down.
        WebPush::queueAlert($userId, $title, $body, $complaintId);

        return $id;
    }

    /**
     * Send the copy, when the account wants email and mail is configured.
     *
     * Failures are swallowed on purpose. This runs inside whatever action
     * caused the alert — filing a complaint, scheduling a hearing — and a
     * refused SMTP connection should not roll that back or show the resident
     * an error about something they did not ask for. Mailer logs the attempt
     * either way, so a silent failure is still a visible one afterwards.
     */
    private function emailIfWanted(int $userId, string $title, string $body, ?int $complaintId): void
    {
        if (!Mailer::isConfigured()) {
            return;
        }

        $user = Database::one(
            "SELECT email, first_name, notify_email, is_archived FROM users WHERE id = ?",
            [$userId]
        );

        if (!$user || $user['is_archived'] || !$user['notify_email'] || empty($user['email'])) {
            return;
        }

        $tracking = $complaintId
            ? (string) Database::scalar("SELECT tracking_no FROM complaints WHERE id = ?", [$complaintId])
            : '';

        $message = 'Kumusta ' . ($user['first_name'] ?: 'kaibigan') . ",\n\n"
                 . $title . "\n\n"
                 . $body . "\n\n"
                 . ($tracking !== '' ? "Tracking number: {$tracking}\n\n" : '')
                 . "Makikita rin ito sa inyong BARCOM account.\n\n"
                 . 'Ayaw na ng email na ganito? Patayin ang "Email notifications" sa Settings.';

        try {
            Mailer::send($user['email'], 'BARCOM — ' . $title, $message);
        } catch (Throwable $e) {
            // Already recorded in mail_log by Mailer; nothing useful to do here.
        }
    }
}
