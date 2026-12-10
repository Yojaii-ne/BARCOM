-- ===========================================================================
-- BARCOM · 12 — collaborating departments
--
-- Run after 11. Safe to run more than once.
--
-- A case often needs a second desk. A Peace & Order complaint about a
-- drinking session outside a house may need Social Welfare; a blocked canal
-- may need Infrastructure as well as Sanitation. Until now the only way to
-- involve another desk was to recategorise the case, which rewrote what the
-- case WAS in order to change who could see it.
--
-- Collaboration is deliberately NOT stored in complaint_categories. That
-- table says what a case is about, and it feeds the category counts, the
-- multi-category analysis and the confidentiality rule. Adding a desk there
-- to grant access would inflate every one of those figures — a case handled
-- by three desks would be reported as a three-category case, which it is not.
-- ===========================================================================

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS case_collaborators (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  complaint_id  INT NOT NULL,
  category_id   INT NOT NULL,
  -- Why the desk was brought in. Shown to the collaborating staff, so they
  -- know what is being asked of them rather than finding a case in their list
  -- with no explanation.
  note          VARCHAR(255) DEFAULT NULL,
  added_by      INT DEFAULT NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

  CONSTRAINT fk_collab_case FOREIGN KEY (complaint_id) REFERENCES complaints(id) ON DELETE CASCADE,
  CONSTRAINT fk_collab_cat  FOREIGN KEY (category_id)  REFERENCES categories(id) ON DELETE CASCADE,
  CONSTRAINT fk_collab_by   FOREIGN KEY (added_by)     REFERENCES users(id)      ON DELETE SET NULL,

  -- One row per desk per case; inviting the same desk twice is not an event.
  UNIQUE KEY uq_collab (complaint_id, category_id),
  INDEX idx_collab_cat (category_id)
) ENGINE=InnoDB;

-- The timeline records who was brought onto a case, so its action column
-- needs a name for it. Without this the INSERT is refused outright: the
-- collaboration is stored, its history is not, and the request dies between
-- the two.
--
-- The new values are APPENDED to whatever the column already holds, rather
-- than the list being rewritten. Rewriting it by hand truncates any value not
-- in the hardcoded list — an older database here carried 'withdraw_decision',
-- which a rewritten list quietly destroyed along with the rows using it.

SET @enum := (SELECT COLUMN_TYPE FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = DATABASE()
                 AND TABLE_NAME   = 'complaint_updates'
                 AND COLUMN_NAME  = 'action');

SET @additions := '';
SET @additions := IF(@enum LIKE "%'collaboration'%",      @additions, CONCAT(@additions, ",'collaboration'"));
SET @additions := IF(@enum LIKE "%'withdraw_request'%",   @additions, CONCAT(@additions, ",'withdraw_request'"));
SET @additions := IF(@enum LIKE "%'reschedule_request'%", @additions, CONCAT(@additions, ",'reschedule_request'"));

-- enum('a','b')  ->  enum('a','b',<additions>)
SET @sql := IF(@additions = '',
  'SELECT 1',
  CONCAT('ALTER TABLE complaint_updates MODIFY action ',
         LEFT(@enum, CHAR_LENGTH(@enum) - 1), @additions,
         ") NOT NULL DEFAULT 'note'"));

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SELECT '12 applied' AS status,
       (SELECT COUNT(*) FROM case_collaborators) AS collaborations;
