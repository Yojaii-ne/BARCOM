-- ===========================================================================
-- BARCOM · schema check
--
-- Read-only. Changes nothing, so it is safe to run on a database you are
-- unsure about — which is the point.
--
-- Reports every column, table and ENUM value the current code expects, and
-- names the migration that supplies anything missing. Run it, read the
-- VERDICT column, and run only the migrations it names.
--
--   mariadb -u root barcom < database/schema_check.sql
--
-- Or paste it into the phpMyAdmin SQL tab with barcom selected.
-- ===========================================================================

SELECT '════ BARCOM SCHEMA CHECK ════' AS `                                        `,
       DATABASE() AS `database`, VERSION() AS `server`;

-- ---------------------------------------------------------------------------
-- Every expectation, one row each.
--
-- Written as a UNION rather than a procedure so it runs anywhere, including
-- the phpMyAdmin SQL tab, and returns one table you can read top to bottom.
-- ---------------------------------------------------------------------------

SELECT
    seq                                    AS `#`,
    item                                   AS `WHAT THE CODE NEEDS`,
    IF(found = 1, 'OK', 'MISSING')         AS `VERDICT`,
    IF(found = 1, '—', fix)                AS `RUN THIS`
FROM (

    -- ── The phase model itself (schema.sql / catch_up.sql) ───────────────
    SELECT 1 AS seq, 'complaints.phase' AS item,
        (SELECT COUNT(*) FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='complaints'
            AND COLUMN_NAME='phase') AS found,
        'catch_up.sql' AS fix
UNION ALL SELECT 2, 'complaints.sub_status',
        (SELECT COUNT(*) FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='complaints'
            AND COLUMN_NAME='sub_status'), 'catch_up.sql'
UNION ALL SELECT 3, 'complaints.withdrawal_requested',
        (SELECT COUNT(*) FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='complaints'
            AND COLUMN_NAME='withdrawal_requested'), 'catch_up.sql'

    -- ── migration_phase_modals.sql ───────────────────────────────────────
UNION ALL SELECT 10, 'case_notes table (per-note resident visibility)',
        (SELECT COUNT(*) FROM information_schema.TABLES
          WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='case_notes'),
        'migration_phase_modals.sql'
UNION ALL SELECT 11, 'complaint_evidence.visible_to_resident',
        (SELECT COUNT(*) FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='complaint_evidence'
            AND COLUMN_NAME='visible_to_resident'), 'migration_phase_modals.sql'
UNION ALL SELECT 12, 'complaint_evidence.update_id',
        (SELECT COUNT(*) FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='complaint_evidence'
            AND COLUMN_NAME='update_id'), 'migration_phase_modals.sql'
UNION ALL SELECT 13, 'complaints.disposition_type',
        (SELECT COUNT(*) FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='complaints'
            AND COLUMN_NAME='disposition_type'), 'migration_phase_modals.sql'
UNION ALL SELECT 14, 'complaints.disposed_at',
        (SELECT COUNT(*) FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='complaints'
            AND COLUMN_NAME='disposed_at'), 'migration_phase_modals.sql'
UNION ALL SELECT 15, 'appointments.meeting_type knows all 7 proceeding types',
        (SELECT COUNT(*) FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='appointments'
            AND COLUMN_NAME='meeting_type'
            AND COLUMN_TYPE LIKE '%Respondent Interview%'
            AND COLUMN_TYPE LIKE '%Inspection%'
            AND COLUMN_TYPE LIKE '%Hearing%'), 'migration_phase_modals.sql'
UNION ALL SELECT 16, 'iir_records.proceeding_type uses the same 7',
        (SELECT COUNT(*) FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='iir_records'
            AND COLUMN_NAME='proceeding_type'
            AND COLUMN_TYPE LIKE '%Respondent Interview%'
            AND COLUMN_TYPE NOT LIKE '%Interrogation%'), 'migration_phase_modals.sql'
UNION ALL SELECT 17, 'complaint_updates.action knows monitor/dispose/validate',
        (SELECT COUNT(*) FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='complaint_updates'
            AND COLUMN_NAME='action'
            AND COLUMN_TYPE LIKE '%monitor%' AND COLUMN_TYPE LIKE '%dispose%'
            AND COLUMN_TYPE LIKE '%validate%'), 'migration_phase_modals.sql'

    -- ── migration_monitoring_is_iir.sql ──────────────────────────────────
UNION ALL SELECT 20, 'iir_records.appointment_id (Monitoring Form link)',
        (SELECT COUNT(*) FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='iir_records'
            AND COLUMN_NAME='appointment_id'), 'migration_monitoring_is_iir.sql'
UNION ALL SELECT 21, 'iir_records.created_by is nullable',
        (SELECT COUNT(*) FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='iir_records'
            AND COLUMN_NAME='created_by' AND IS_NULLABLE='YES'),
        'migration_monitoring_is_iir.sql'
UNION ALL SELECT 22, 'deleting staff keeps their forms (SET NULL, not CASCADE)',
        (SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS
          WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='iir_records'
            AND CONSTRAINT_NAME='fk_iir_by' AND DELETE_RULE='SET NULL'),
        'migration_monitoring_is_iir.sql'
UNION ALL SELECT 23, 'monitoring_records is GONE (folded into iir_records)',
        (SELECT COUNT(*)=0 FROM information_schema.TABLES
          WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='monitoring_records'),
        'migration_monitoring_is_iir.sql'

    -- ── migration_intervention_reschedule.sql ────────────────────────────
UNION ALL SELECT 30, 'complaint_updates.headline (timeline wording)',
        (SELECT COUNT(*) FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='complaint_updates'
            AND COLUMN_NAME='headline'), 'migration_intervention_reschedule.sql'
UNION ALL SELECT 31, 'complaint_updates.to_status is wide enough (>=64)',
        (SELECT COUNT(*) FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='complaint_updates'
            AND COLUMN_NAME='to_status' AND CHARACTER_MAXIMUM_LENGTH>=64),
        'migration_intervention_reschedule.sql'
UNION ALL SELECT 32, 'complaint_updates.from_status is wide enough (>=64)',
        (SELECT COUNT(*) FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='complaint_updates'
            AND COLUMN_NAME='from_status' AND CHARACTER_MAXIMUM_LENGTH>=64),
        'migration_intervention_reschedule.sql'
UNION ALL SELECT 33, 'appointments.reschedule_requested_by',
        (SELECT COUNT(*) FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='appointments'
            AND COLUMN_NAME='reschedule_requested_by'),
        'migration_intervention_reschedule.sql'
UNION ALL SELECT 34, 'appointments.reschedule_requested_at',
        (SELECT COUNT(*) FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='appointments'
            AND COLUMN_NAME='reschedule_requested_at'),
        'migration_intervention_reschedule.sql'
UNION ALL SELECT 35, 'appointments.status allows Reschedule Requested',
        (SELECT COUNT(*) FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='appointments'
            AND COLUMN_NAME='status' AND COLUMN_TYPE LIKE '%Reschedule Requested%'),
        'migration_intervention_reschedule.sql'
UNION ALL SELECT 36, 'complaint_updates.action knows intervene/reschedule_request',
        (SELECT COUNT(*) FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='complaint_updates'
            AND COLUMN_NAME='action'
            AND COLUMN_TYPE LIKE '%intervene%'
            AND COLUMN_TYPE LIKE '%reschedule_request%'),
        'migration_intervention_reschedule.sql'

    -- ── migration_eleven_stages.sql ──────────────────────────────────────
UNION ALL SELECT 40, 'complaints.phase knows the eleven stages',
        (SELECT COUNT(*) FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='complaints'
            AND COLUMN_NAME='phase'
            AND COLUMN_TYPE LIKE '%Intervention%' AND COLUMN_TYPE LIKE '%Scheduling%'
            AND COLUMN_TYPE LIKE '%Approving%'     AND COLUMN_TYPE LIKE '%Disposed%'
            AND COLUMN_TYPE LIKE '%Archived%'), 'migration_eleven_stages.sql'
UNION ALL SELECT 41, 'the two old phase names are gone',
        (SELECT COUNT(*)=1 FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='complaints'
            AND COLUMN_NAME='phase'
            AND COLUMN_TYPE NOT LIKE '%Disposition%'), 'migration_eleven_stages.sql'
UNION ALL SELECT 42, 'complaints.stage_entered_at (ageing + archive sweep)',
        (SELECT COUNT(*) FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='complaints'
            AND COLUMN_NAME='stage_entered_at'), 'migration_eleven_stages.sql'
UNION ALL SELECT 43, 'complaints.pending_verdict (what the Admin approves)',
        (SELECT COUNT(*) FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='complaints'
            AND COLUMN_NAME='pending_verdict'), 'migration_eleven_stages.sql'
UNION ALL SELECT 44, 'complaints.reopen_count and archived_at',
        (SELECT COUNT(*)=2 FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='complaints'
            AND COLUMN_NAME IN ('reopen_count','archived_at')), 'migration_eleven_stages.sql'
UNION ALL SELECT 45, 'timeline knows approve/reopen/archive_sweep',
        (SELECT COUNT(*) FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='complaint_updates'
            AND COLUMN_NAME='action' AND COLUMN_TYPE LIKE '%archive_sweep%'),
        'migration_eleven_stages.sql'
) AS checks
ORDER BY seq;

-- ---------------------------------------------------------------------------
-- The data side.
--
-- A schema can be complete and the boards still read 0, because these are
-- about the rows rather than the columns. Both are repaired by
-- repair_phase_backfill.sql.
-- ---------------------------------------------------------------------------

SELECT '════ DATA CHECK ════' AS `                                        `;

SELECT
    item AS `WHAT TO LOOK FOR`,
    n    AS `ROWS`,
    IF(n = 0, 'OK', 'NEEDS REPAIR — run repair_phase_backfill.sql') AS `VERDICT`
FROM (
    -- Rows still sitting on the phase column's default while their legacy
    -- status says they are somewhere else: the boards will under-count.
    SELECT 1 AS seq, 'Cases whose phase was never backfilled' AS item,
           (SELECT COUNT(*) FROM complaints
             WHERE phase='Pending' AND status<>'Pending') AS n
UNION ALL
    -- A withdrawal flagged in a phase the Withdrawal board has no card for.
    -- These fall off every board while still showing in the entry list.
    SELECT 2, 'Cases in a stage with no card on their tab',
           (SELECT COUNT(*) FROM complaints
             WHERE case_type='incident' AND phase IN ('Pending','Withdrawal'))
UNION ALL
    -- case_type is what the Complaints/Incidents tabs filter on. A NULL here
    -- matches neither tab, so the case is invisible on both.
    SELECT 3, 'Cases with no case_type (invisible on both tabs)',
           (SELECT COUNT(*) FROM complaints WHERE case_type IS NULL)
) AS d
ORDER BY seq;

-- A quick look at where the cases actually are, to compare against the board.
SELECT '════ WHAT THE BOARD SHOULD SHOW (complaints tab) ════'
       AS `                                        `;

SELECT
    CASE
      WHEN phase IN ('Pending','Under Review','Intervention','Validated') THEN '1 · Validation'
      WHEN phase IN ('Scheduling','Proceedings','Monitoring')             THEN '2 · Progression'
      ELSE '3 · Disposition'
    END                            AS `BOARD`,
    phase                          AS `CARD`,
    COALESCE(sub_status,'—')      AS `SUB-STATE`,
    COUNT(*)                       AS `COUNT`
  FROM complaints
 WHERE case_type='complaint'
 GROUP BY `BOARD`, phase, sub_status
 ORDER BY `BOARD`, FIELD(phase,
   'Pending','Under Review','Intervention','Validated',
   'Scheduling','Proceedings','Monitoring',
   'Withdrawal','Approving','Disposed','Archived'), sub_status;
