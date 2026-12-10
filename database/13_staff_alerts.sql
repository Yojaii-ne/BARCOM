-- ===========================================================================
-- BARCOM · 13 — the rest of the staff alerts
--
-- Run after 12. Safe to run more than once.
--
-- Staff were told when a case was assigned to them, and when a resident asked
-- to withdraw or reschedule. They were not told when a case they had worked
-- on moved on, nor when something new arrived for a desk they hold — so the
-- only way to find out was to open the board and look.
--
-- Two new names are needed for those. They are APPENDED to whatever the
-- column already holds: rewriting an ENUM by hand destroys any value not in
-- the new list, which is how an older database here lost data earlier.
-- ===========================================================================

SET NAMES utf8mb4;

SET @enum := (SELECT COLUMN_TYPE FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = DATABASE()
                 AND TABLE_NAME   = 'notifications'
                 AND COLUMN_NAME  = 'type');

SET @additions := '';
SET @additions := IF(@enum LIKE "%'case_update'%", @additions, CONCAT(@additions, ",'case_update'"));
SET @additions := IF(@enum LIKE "%'new_case'%",    @additions, CONCAT(@additions, ",'new_case'"));

SET @sql := IF(@additions = '',
  'SELECT 1',
  CONCAT('ALTER TABLE notifications MODIFY type ',
         LEFT(@enum, CHAR_LENGTH(@enum) - 1), @additions,
         ") NOT NULL DEFAULT 'status'"));

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Two timeline verbs the code can write but the column refused.
--
-- 'intervene' is what the Admin's Intervene button records — so that button
-- has never been able to write its own history: the case moved and the
-- timeline entry was rejected, taking the request down with it. And
-- 'withdraw_decision' exists in older databases but not in newer ones, so a
-- staff member answering a withdrawal hit the same wall depending on which
-- database they were running.
--
-- Appended, for the reason given above.
SET @aenum := (SELECT COLUMN_TYPE FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME   = 'complaint_updates'
                  AND COLUMN_NAME  = 'action');

SET @aadd := '';
SET @aadd := IF(@aenum LIKE "%'intervene'%",         @aadd, CONCAT(@aadd, ",'intervene'"));
SET @aadd := IF(@aenum LIKE "%'withdraw_decision'%", @aadd, CONCAT(@aadd, ",'withdraw_decision'"));

SET @asql := IF(@aadd = '',
  'SELECT 1',
  CONCAT('ALTER TABLE complaint_updates MODIFY action ',
         LEFT(@aenum, CHAR_LENGTH(@aenum) - 1), @aadd,
         ") NOT NULL DEFAULT 'note'"));

PREPARE astmt FROM @asql;
EXECUTE astmt;
DEALLOCATE PREPARE astmt;

SELECT '13 applied' AS status,
       (SELECT COLUMN_TYPE FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notifications'
           AND COLUMN_NAME = 'type') AS type_column;
