-- ===========================================================================
-- BARCOM · 15 — clear the demo data, ready for real use
--
-- THIS DELETES CASES AND ACCOUNTS. Back up first:
--   phpMyAdmin → barcom → Export → Go
--
-- What is REMOVED
--   every complaint and incident, and everything hanging off them —
--   evidence, timeline, appointments, sheets, notes, people, forms
--   every resident, staff and admin account, with their contacts and IDs
--   notifications, audit log, mail log, AI cache, report runs, bulletins,
--   suggestions and requests
--
-- What is KEPT
--   the Superadmin account, so you can log in and create the real accounts
--   cities, barangays (including any map coordinates entered)
--   categories and their keywords, permissions, the form library
--   every setting in Configurations, including the API keys
--
-- Safe to run more than once: a second run finds nothing left to delete.
-- ===========================================================================

SET NAMES utf8mb4;

-- Foreign keys are switched off for the duration so the order of the deletes
-- below cannot matter. Switched back on at the end — and it is the same
-- session, so nothing else is affected.
SET FOREIGN_KEY_CHECKS = 0;

-- ── Everything belonging to cases ──────────────────────────────────────────
DELETE FROM complaint_evidence;
DELETE FROM complaint_updates;
DELETE FROM complaint_categories;
DELETE FROM case_collaborators;
DELETE FROM case_person_roles;
DELETE FROM case_persons;
DELETE FROM case_notes;
DELETE FROM proceeding_sheets;
DELETE FROM iir_records;
DELETE FROM idl_records;
DELETE FROM appointments;
DELETE FROM form_attachments;
DELETE FROM complaints;

-- ── Working records that only describe demo activity ───────────────────────
DELETE FROM notifications;
DELETE FROM audit_logs;
DELETE FROM mail_log;
DELETE FROM ai_cache;
DELETE FROM ai_log;
DELETE FROM report_runs;
DELETE FROM analytics_snapshots;
DELETE FROM bulletin_posts;
DELETE FROM backups;
DELETE FROM email_verifications;

-- Requests and proposals raised by demo staff.
DELETE FROM keyword_suggestion_comments;
DELETE FROM keyword_suggestions;
DELETE FROM category_request_keywords;
DELETE FROM category_request_comments;
DELETE FROM category_requests;
DELETE FROM confidentiality_request_comments;
DELETE FROM confidentiality_requests;
DELETE FROM form_proposal_comments;
DELETE FROM form_proposals;
DELETE FROM suggestions;

-- ── Accounts: everyone except the Superadmin ───────────────────────────────
-- Their desk assignments, contacts and ID records go with them.
DELETE FROM employee_categories WHERE user_id NOT IN (SELECT id FROM (
        SELECT id FROM users WHERE role = 'superadmin') AS keep_ec);
DELETE FROM user_contacts WHERE user_id NOT IN (SELECT id FROM (
        SELECT id FROM users WHERE role = 'superadmin') AS keep_uc);
DELETE FROM user_ids WHERE user_id NOT IN (SELECT id FROM (
        SELECT id FROM users WHERE role = 'superadmin') AS keep_ui);

DELETE FROM users WHERE role <> 'superadmin';

SET FOREIGN_KEY_CHECKS = 1;

-- ── What is left ───────────────────────────────────────────────────────────
SELECT '15 applied'                                        AS status,
       (SELECT COUNT(*) FROM users)                        AS accounts_kept,
       (SELECT COUNT(*) FROM complaints)                   AS cases_left,
       (SELECT COUNT(*) FROM barangays)                    AS barangays,
       (SELECT COUNT(*) FROM categories)                   AS categories,
       (SELECT COUNT(*) FROM configurations)               AS settings_kept;

SELECT CONCAT('Log in as: ', email) AS next_step FROM users WHERE role = 'superadmin';
