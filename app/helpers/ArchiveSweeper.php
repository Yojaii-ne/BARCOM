<?php
/**
 * ArchiveSweeper — files concluded cases away once they have gone quiet.
 *
 * Disposed and Archived are both terminal and differ in temperature. A case
 * that has just been approved is Disposed: finished, but recent enough that
 * somebody may still reopen it. After a period with nothing happening it is
 * filed away as Archived, where it stays indefinitely. Nothing is ever
 * deleted — a barangay complaint record is the only proof a dispute was
 * handled, and a system that destroys those on a timer cannot be defended.
 *
 * Two ways it runs, because XAMPP has no cron:
 *
 *   Lazily, when a staff page loads and the sweep is due. Cheap — one indexed
 *   count, and at most one sweep an hour however many people are logged in.
 *
 *   On demand, from the Superadmin's button. This is what makes the feature
 *   demonstrable: a thirty-day wait cannot be shown to anyone, so the
 *   threshold is configurable and the button proves the sweep works.
 */
class ArchiveSweeper
{
    /** How often the lazy sweep is allowed to run, in seconds. */
    private const THROTTLE = 3600;

    /**
     * Run the sweep if it is due.
     *
     * Called from page loads, so it must be quiet and cheap: it returns
     * straight away unless the throttle has expired, and swallows its own
     * errors rather than breaking the page somebody was trying to open.
     *
     * @return int how many cases were filed away
     */
    public static function runIfDue(): int
    {
        try {
            $config = new Configuration();
            $last   = (int) $config->get('system', 'archive_sweep_at', 0);
            if (time() - $last < self::THROTTLE) {
                return 0;
            }
            // Stamped before the work, not after: two requests arriving
            // together would otherwise both find the old timestamp and both
            // sweep.
            $config->set('system', 'archive_sweep_at', (string) time());

            return self::sweep(null, true);
        } catch (Throwable $e) {
            // A failed sweep must not take a page down with it. The cases it
            // would have moved are still there, and the next run gets them.
            if (defined('DEBUG') && DEBUG) {
                error_log('Archive sweep failed: ' . $e->getMessage());
            }
            return 0;
        }
    }

    /**
     * File away every Disposed case that has been inactive long enough.
     *
     * @param int|null $barangayId limit to one barangay, or null for all
     * @param bool     $automatic  whether this was the timer or a person
     * @return int how many cases were filed away
     */
    public static function sweep(?int $barangayId = null, bool $automatic = true): int
    {
        $days = Phase::archiveAfterDays();

        $sql = "SELECT id, tracking_no, barangay_id
                  FROM complaints
                 WHERE phase = 'Disposed'
                   AND COALESCE(stage_entered_at, updated_at, created_at)
                       < DATE_SUB(NOW(), INTERVAL ? DAY)";
        $params = [$days];

        if ($barangayId !== null) {
            $sql .= " AND barangay_id = ?";
            $params[] = $barangayId;
        }

        $due = Database::all($sql, $params);
        if (!$due) {
            return 0;
        }

        $model = new Complaint();

        foreach ($due as $case) {
            // The verdict the case was disposed under is what it keeps. The
            // sweep decides *when* a case is filed, never *what it was*.
            $sub = Database::scalar(
                "SELECT sub_status FROM complaints WHERE id = ?", [$case['id']]) ?: null;

            $headline = $automatic
                ? "Archived automatically after {$days} days of inactivity"
                : 'Archived by ' . self::actorName();

            $model->changePhase(
                (int) $case['id'], 'Archived', $sub,
                null, null, 'archive_sweep', null, null, $headline
            );

            // The automatic sweep has no author. It rides on a staff page
            // load, so `addUpdate` would otherwise stamp whoever happened to
            // be browsing at the time — making a colleague who did nothing
            // look, on the record, like the person who archived the case.
            if ($automatic) {
                Database::run(
                    "UPDATE complaint_updates SET actor_id = NULL WHERE id = ?",
                    [$model->lastUpdateId()]
                );
            }
        }

        AuditLogger::log('archive_sweep', 'complaints', null,
            count($due) . ' case(s) archived after ' . $days . ' days'
            . ($automatic ? ' (automatic)' : ' (manual)'));

        return count($due);
    }

    /**
     * How many cases the next sweep would take.
     *
     * Shown beside the Superadmin's button so pressing it is an informed
     * choice rather than a leap.
     */
    public static function dueCount(?int $barangayId = null): int
    {
        $sql = "SELECT COUNT(*) FROM complaints
                 WHERE phase = 'Disposed'
                   AND COALESCE(stage_entered_at, updated_at, created_at)
                       < DATE_SUB(NOW(), INTERVAL ? DAY)";
        $params = [Phase::archiveAfterDays()];

        if ($barangayId !== null) {
            $sql .= " AND barangay_id = ?";
            $params[] = $barangayId;
        }

        return (int) Database::scalar($sql, $params);
    }

    /**
     * The automatic sweep has no actor, so the timeline shows no name for it.
     * A manual one is somebody's decision and is attributed.
     */
    private static function actorName(): string
    {
        $u = Auth::user() ?? [];
        $name = trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? ''));
        return $name !== '' ? $name : 'the Superadmin';
    }
}
