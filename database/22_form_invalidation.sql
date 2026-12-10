-- ===========================================================================
-- BARCOM · 22 — a complaint form can be Invalidated, with the reason kept
--
-- Run after 21. Safe to run more than once. Changes no existing data.
--
-- complaints.form_status gains 'invalidated' (appended — the existing values
-- none / draft / approved are kept exactly), and form_invalid_reason holds
-- the staff member's note explaining why.
-- ===========================================================================

SET NAMES utf8mb4;

SET @fenum := (SELECT COLUMN_TYPE FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME   = 'complaints'
                  AND COLUMN_NAME  = 'form_status');
SET @fadd := IF(@fenum LIKE "%'invalidated'%", '', ",'invalidated'");
SET @fsql := IF(@fadd = '', 'SELECT 1',
  CONCAT('ALTER TABLE complaints MODIFY form_status ',
         LEFT(@fenum, CHAR_LENGTH(@fenum) - 1), @fadd, ") NOT NULL DEFAULT 'none'"));
PREPARE fstmt FROM @fsql;
EXECUTE fstmt;
DEALLOCATE PREPARE fstmt;

-- Written for both MariaDB and MySQL 8 (MySQL has no ADD COLUMN IF NOT EXISTS).
SET @s := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'complaints' AND COLUMN_NAME = 'form_invalid_reason') = 0,
  'ALTER TABLE complaints ADD COLUMN form_invalid_reason VARCHAR(500) DEFAULT NULL AFTER form_approved_at', 'SELECT 1');
PREPARE s FROM @s; EXECUTE s; DEALLOCATE PREPARE s;


SELECT '22 applied' AS status,
       (SELECT COLUMN_TYPE FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'complaints'
           AND COLUMN_NAME = 'form_status') AS form_status_values;
