-- ===========================================================================
-- BARCOM · 04 — upgrade an existing database to the current build
--
-- For a database that was imported before the current build and is now
-- missing tables or columns the code expects — the symptom being a fatal
-- like:
--
--   Base table or view not found: 1146 Table 'barcom.proceeding_sheets'
--   doesn't exist
--
-- This keeps every case you already have. It only adds what is missing.
--
-- HOW TO RUN
--   phpMyAdmin -> select your `barcom` database -> Import -> this file -> Go
--   or:  mysql -u root barcom < database/04_upgrade_to_current.sql
--
-- Every change is guarded, so running it twice is safe and running it on an
-- already-current database does nothing. Take a backup first anyway: it
-- rewrites the `phase` column, and a backup costs a minute.
--
-- If you would rather start clean and do not need your test data, ignore this
-- file and re-import 01_structure, 02_reference_data and 03_demo_data
-- instead. That is the shorter path.
-- ===========================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------------
-- 1 · Columns the current code writes
--
-- These come first because the stage migration below writes into them:
-- mapping a Disposition case to Approving records the verdict it was
-- carrying, and that column has to exist before it can be set.
--
-- Each is added only if absent. MariaDB has no ADD COLUMN IF NOT EXISTS in
-- every version this may land on, so the column is checked first.
-- ---------------------------------------------------------------------------

-- Column and index are guarded separately. Dropping a column does not drop a
-- composite index it belonged to — the index survives on its remaining
-- columns — so a database that lost the column may still hold the name.
SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='complaints' AND COLUMN_NAME='stage_entered_at')=0,
 'ALTER TABLE complaints ADD COLUMN stage_entered_at DATETIME DEFAULT NULL AFTER sub_status', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS
   WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='complaints'
     AND INDEX_NAME='idx_cp_stage_entered')=0,
 'ALTER TABLE complaints ADD INDEX idx_cp_stage_entered (phase, stage_entered_at)', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='complaints' AND COLUMN_NAME='disposition_type')=0,
 'ALTER TABLE complaints
    ADD COLUMN disposition_type ENUM(''Resolve'',''Escalate'',''Discard'') DEFAULT NULL,
    ADD COLUMN disposed_at DATETIME DEFAULT NULL', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='complaints' AND COLUMN_NAME='pending_verdict')=0,
 'ALTER TABLE complaints ADD COLUMN pending_verdict
    ENUM(''Resolved'',''Escalated'',''Dismissed'',''Discarded'') DEFAULT NULL', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='complaints' AND COLUMN_NAME='reopen_count')=0,
 'ALTER TABLE complaints
    ADD COLUMN reopen_count INT NOT NULL DEFAULT 0,
    ADD COLUMN archived_at DATETIME DEFAULT NULL', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

UPDATE complaints SET stage_entered_at = COALESCE(stage_entered_at, updated_at, created_at)
 WHERE stage_entered_at IS NULL;

-- ---------------------------------------------------------------------------
-- 2 · The eleven stages
--
-- Widened to hold the old names and the new ones at once, so no existing row
-- becomes invalid halfway through, then narrowed once nothing holds an old
-- one. A database already on the eleven stages passes through untouched.
-- ---------------------------------------------------------------------------

ALTER TABLE complaints
  MODIFY phase ENUM('Pending','Under Review','Intervention','Validated',
                    'Scheduling','Proceedings','Monitoring','Withdrawal',
                    'Approving','Disposed','Archived',
                    -- the names this build replaced
                    'Approval','Disposition','Archive')
         NOT NULL DEFAULT 'Pending';

UPDATE complaints SET phase = 'Approving' WHERE phase = 'Approval';

UPDATE complaints
   SET pending_verdict = CASE sub_status
         WHEN 'Escalated' THEN 'Escalated'
         ELSE 'Resolved' END,
       phase = 'Approving', sub_status = 'For Approval'
 WHERE phase = 'Disposition';

UPDATE complaints SET phase='Archived', sub_status='Resolved'  WHERE phase='Archive' AND sub_status='Closed';
UPDATE complaints SET phase='Archived', sub_status='Escalated' WHERE phase='Archive' AND sub_status='Referred';
UPDATE complaints SET phase='Archived'                         WHERE phase='Archive';

ALTER TABLE complaints
  MODIFY phase ENUM('Pending','Under Review','Intervention','Validated',
                    'Scheduling','Proceedings','Monitoring','Withdrawal',
                    'Approving','Disposed','Archived')
         NOT NULL DEFAULT 'Pending';

-- The timeline records stage moves as text, so old entries still name the old
-- stage. Rewritten so a case's history reads in one vocabulary rather than
-- changing word halfway down the page. 'For Approval' is a sub-status and is
-- deliberately left alone.
UPDATE complaint_updates SET from_status = REPLACE(from_status,'Approval','Approving')
 WHERE from_status LIKE '%Approval%' AND from_status NOT LIKE '%For Approval%';
UPDATE complaint_updates SET to_status = REPLACE(to_status,'Approval','Approving')
 WHERE to_status LIKE '%Approval%' AND to_status NOT LIKE '%For Approval%';

-- ---------------------------------------------------------------------------
-- 3 · The Proceeding Sheet — the table the fatal was about
--
-- What is arranged for a proceeding: the kind, when, where, and who is asked
-- to attend. Kept apart from `appointments` because an appointment is the
-- calendar entry, which a rescheduling replaces, while the sheet is the filed
-- form behind it — so the record of what was arranged survives every date
-- change instead of being overwritten by the latest one.
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS proceeding_sheets (
  id                INT AUTO_INCREMENT PRIMARY KEY,
  complaint_id      INT NOT NULL,
  appointment_id    INT DEFAULT NULL,
  proceeding_type   ENUM('Investigation','Respondent Interview','Inspection',
                         'Mediation','Conciliation','Arbitration','Hearing')
                    NOT NULL DEFAULT 'Mediation',
  scheduled_date    DATE NOT NULL,
  scheduled_time    TIME DEFAULT NULL,
  place_of_meeting  VARCHAR(255) DEFAULT NULL,
  officials         TEXT,
  complainant_side  TEXT,
  respondent_side   TEXT,
  witnesses         TEXT,
  state_as          ENUM('For Confirmation','Scheduled') NOT NULL DEFAULT 'For Confirmation',
  reschedule_reason TEXT,
  created_by        INT DEFAULT NULL,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_ps_cp   FOREIGN KEY (complaint_id)   REFERENCES complaints(id)   ON DELETE CASCADE,
  CONSTRAINT fk_ps_appt FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE SET NULL,
  CONSTRAINT fk_ps_by   FOREIGN KEY (created_by)     REFERENCES users(id)        ON DELETE SET NULL,
  INDEX idx_ps_cp (complaint_id, created_at),
  INDEX idx_ps_date (scheduled_date)
) ENGINE=InnoDB;

-- Notes staff add alongside a timeline entry, each with its own audience.
CREATE TABLE IF NOT EXISTS case_notes (
  id                  INT AUTO_INCREMENT PRIMARY KEY,
  complaint_id        INT NOT NULL,
  update_id           INT DEFAULT NULL,
  body                TEXT NOT NULL,
  visible_to_resident TINYINT(1) NOT NULL DEFAULT 1,
  created_by          INT DEFAULT NULL,
  created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_note_cp     FOREIGN KEY (complaint_id) REFERENCES complaints(id)        ON DELETE CASCADE,
  CONSTRAINT fk_note_update FOREIGN KEY (update_id)    REFERENCES complaint_updates(id) ON DELETE SET NULL,
  CONSTRAINT fk_note_by     FOREIGN KEY (created_by)   REFERENCES users(id)             ON DELETE SET NULL,
  INDEX idx_note_cp (complaint_id, created_at),
  INDEX idx_note_update (update_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------------
-- 4 · Evidence knows its audience and the entry it arrived with
-- ---------------------------------------------------------------------------

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='complaint_evidence' AND COLUMN_NAME='visible_to_resident')=0,
 'ALTER TABLE complaint_evidence ADD COLUMN visible_to_resident TINYINT(1) NOT NULL DEFAULT 1', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='complaint_evidence' AND COLUMN_NAME='update_id')=0,
 'ALTER TABLE complaint_evidence ADD COLUMN update_id INT DEFAULT NULL', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS
   WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='complaint_evidence'
     AND INDEX_NAME='idx_ev_update')=0,
 'ALTER TABLE complaint_evidence ADD INDEX idx_ev_update (update_id)', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- ---------------------------------------------------------------------------
-- 5 · Appointments and reports
-- ---------------------------------------------------------------------------

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='appointments' AND COLUMN_NAME='reschedule_requested_by')=0,
 'ALTER TABLE appointments
    ADD COLUMN reschedule_requested_by INT DEFAULT NULL,
    ADD COLUMN reschedule_requested_at DATETIME DEFAULT NULL', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

ALTER TABLE appointments
  MODIFY meeting_type ENUM('Investigation','Respondent Interview','Inspection',
                           'Mediation','Conciliation','Arbitration','Hearing')
         NOT NULL DEFAULT 'Mediation',
  MODIFY status ENUM('Scheduled','Reschedule Requested','Rescheduled',
                     'Completed','No-show','Cancelled')
         NOT NULL DEFAULT 'Scheduled';

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='iir_records' AND COLUMN_NAME='appointment_id')=0,
 'ALTER TABLE iir_records ADD COLUMN appointment_id INT DEFAULT NULL', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- Deleting a staff account must not delete the case records they wrote.
SET @sql = IF((SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS
   WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='iir_records'
     AND CONSTRAINT_NAME='fk_iir_by' AND DELETE_RULE<>'SET NULL')=1,
 'ALTER TABLE iir_records DROP FOREIGN KEY fk_iir_by', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

ALTER TABLE iir_records MODIFY created_by INT DEFAULT NULL;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS
   WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='iir_records'
     AND CONSTRAINT_NAME='fk_iir_by')=0,
 'ALTER TABLE iir_records ADD CONSTRAINT fk_iir_by FOREIGN KEY (created_by)
    REFERENCES users(id) ON DELETE SET NULL', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- ---------------------------------------------------------------------------
-- 6 · What the timeline can record
--
-- `to_status` holds a stage and its sub-status together — "Proceedings /
-- Reschedule Requested" is thirty-four characters, and VARCHAR(30) truncated
-- it, which killed the write outright.
-- ---------------------------------------------------------------------------

ALTER TABLE complaint_updates
  MODIFY from_status VARCHAR(64) DEFAULT NULL,
  MODIFY to_status   VARCHAR(64) DEFAULT NULL;

SET @sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='complaint_updates' AND COLUMN_NAME='headline')=0,
 'ALTER TABLE complaint_updates ADD COLUMN headline VARCHAR(255) DEFAULT NULL AFTER to_status', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

ALTER TABLE complaint_updates
  MODIFY action ENUM('filed','assigned','status_change','note','schedule','reschedule',
                     'forward','resolve','dismiss','reject','close','recategorize',
                     'evidence','iir','idl',
                     'phase_change','validate','proceed','monitor','dispose',
                     'withdraw_request','withdraw_decision',
                     'intervene','reschedule_request',
                     'approve','reopen','archive_sweep',
                     'raise','undo','redo','complete','edit') NOT NULL,
  MODIFY ref_type ENUM('iir','idl','evidence','appointment','proceeding_sheet') DEFAULT NULL;

-- ---------------------------------------------------------------------------
-- 7 · Sub-statuses must belong to the stage that defines them
-- ---------------------------------------------------------------------------

UPDATE complaints
   SET sub_status = CASE
         WHEN EXISTS (SELECT 1 FROM complaint_updates cu
                       WHERE cu.complaint_id = complaints.id
                         AND cu.action = 'withdraw_decision') THEN 'Responded'
         ELSE 'For Response' END
 WHERE phase = 'Withdrawal'
   AND (sub_status IS NULL OR sub_status NOT IN ('For Response','Responded'));

UPDATE complaints SET sub_status = NULL
 WHERE (phase IN ('Pending','Validated','Monitoring'))
    OR (phase = 'Under Review' AND sub_status NOT IN ('Responded'))
    OR (phase = 'Intervention' AND sub_status NOT IN ('For Intervention','Intervened'))
    OR (phase = 'Scheduling'   AND sub_status NOT IN ('For Confirmation','Reschedule Requested'))
    OR (phase = 'Proceedings'  AND sub_status NOT IN ('Scheduled'))
    OR (phase = 'Withdrawal'   AND sub_status NOT IN ('For Response','Responded'))
    OR (phase = 'Approving'    AND sub_status NOT IN ('For Approval','Returned'))
    OR (phase = 'Disposed'     AND sub_status NOT IN ('Resolved','Escalated','Dismissed','Discarded'))
    OR (phase = 'Archived'     AND sub_status NOT IN ('Resolved','Escalated','Dismissed','Discarded',
                                                      'Invalid','Cancelled'));

UPDATE complaints SET sub_status='Scheduled'        WHERE phase='Proceedings'  AND sub_status IS NULL;
UPDATE complaints SET sub_status='For Approval'     WHERE phase='Approving'    AND sub_status IS NULL;
UPDATE complaints SET sub_status='For Intervention' WHERE phase='Intervention' AND sub_status IS NULL;
UPDATE complaints SET sub_status='For Response'     WHERE phase='Withdrawal'   AND sub_status IS NULL;

-- A case in Approving is approving something, so it needs a verdict to show.
UPDATE complaints SET pending_verdict='Resolved'
 WHERE phase='Approving' AND pending_verdict IS NULL;

-- Incidents never sit in the two stages only complaints reach.
UPDATE complaints SET phase='Validated', sub_status=NULL
 WHERE case_type='incident' AND phase IN ('Pending','Withdrawal');

-- ---------------------------------------------------------------------------
-- 8 · Reports and multi-category
--
-- Added after the sections above so the tables they reference already exist.
-- Both guarded, so a database that already has them passes through untouched.
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS report_runs (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  barangay_id    INT DEFAULT NULL,
  period_label   VARCHAR(80)  NOT NULL,
  period_type    VARCHAR(20)  NOT NULL,
  date_from      DATE NOT NULL,
  date_to        DATE NOT NULL,
  record_type    ENUM('complaint','incident','both') NOT NULL DEFAULT 'both',
  filters        TEXT,
  format         ENUM('screen','pdf','print') NOT NULL DEFAULT 'screen',
  generated_by   INT DEFAULT NULL,
  generated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_rr_brgy FOREIGN KEY (barangay_id)  REFERENCES barangays(id) ON DELETE SET NULL,
  CONSTRAINT fk_rr_by   FOREIGN KEY (generated_by) REFERENCES users(id)     ON DELETE SET NULL,
  INDEX idx_rr_when (generated_at),
  INDEX idx_rr_scope (barangay_id, generated_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS complaint_categories (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  complaint_id  INT NOT NULL,
  category_id   INT NOT NULL,
  is_primary    TINYINT(1) NOT NULL DEFAULT 0,
  source        ENUM('keyword','ai','staff') NOT NULL DEFAULT 'staff',
  confidence    DECIMAL(4,3) DEFAULT NULL,
  added_by      INT DEFAULT NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_cc_cp  FOREIGN KEY (complaint_id) REFERENCES complaints(id) ON DELETE CASCADE,
  CONSTRAINT fk_cc_cat FOREIGN KEY (category_id)  REFERENCES categories(id) ON DELETE CASCADE,
  CONSTRAINT fk_cc_by  FOREIGN KEY (added_by)     REFERENCES users(id)      ON DELETE SET NULL,
  UNIQUE KEY uq_cc (complaint_id, category_id),
  INDEX idx_cc_cat (category_id),
  INDEX idx_cc_primary (complaint_id, is_primary)
) ENGINE=InnoDB;

-- Every case that already has a category gets its primary row.
INSERT IGNORE INTO complaint_categories (complaint_id, category_id, is_primary, source, created_at)
SELECT c.id, c.category_id, 1,
       CASE WHEN c.recategorized_at IS NOT NULL THEN 'staff'
            WHEN c.ai_category_id = c.category_id THEN 'ai'
            ELSE 'keyword' END,
       c.created_at
  FROM complaints c
 WHERE c.category_id IS NOT NULL;

-- Confidentiality follows ANY category, not just the primary: a case whose
-- primary is Peace & Order but which also carries VAWC is a VAWC case.
UPDATE complaints c
   SET c.is_confidential = 1
 WHERE EXISTS (SELECT 1 FROM complaint_categories cc
                 JOIN categories cat ON cat.id = cc.category_id
                WHERE cc.complaint_id = c.id AND cat.is_confidential = 1);


SET FOREIGN_KEY_CHECKS = 1;

SELECT 'upgrade complete' AS status,
       (SELECT COUNT(*) FROM information_schema.TABLES
         WHERE TABLE_SCHEMA=DATABASE()) AS tables_,
       (SELECT COUNT(*) FROM complaints) AS cases_;
