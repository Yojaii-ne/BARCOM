-- ===========================================================================
-- BARCOM · 06 — alerts for staff
--
-- Run after 05. Safe to run more than once.
--
-- Residents were being notified; staff were not, because the events that
-- concern staff had no names in this column. A withdrawal request, a
-- reschedule request or a case being handed to somebody would have been
-- rejected outright by the ENUM, so the notification was never written and
-- nobody was told.
--
-- Widened rather than replaced: every existing value stays, so notifications
-- already sent keep their meaning.
-- ===========================================================================

SET NAMES utf8mb4;

ALTER TABLE notifications
  MODIFY type ENUM(
      'status',       -- the case moved stage
      'appointment',  -- a hearing was set or moved
      'note',         -- somebody wrote on the case
      'system',
      'bulletin',
      'approval',     -- a verdict is waiting on the Admin
      'withdrawal',   -- the resident asked to withdraw
      'reschedule',   -- the resident asked to move the date
      'assignment'    -- the case was handed to this person
  ) NOT NULL DEFAULT 'status';

SELECT '06 applied' AS status,
       (SELECT COUNT(*) FROM notifications) AS existing_notifications;
