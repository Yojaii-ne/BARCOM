-- ===========================================================================
-- BARCOM · 07 — the Incident & Dispatch Log records a stage, not a status
--
-- Run after 06. Safe to run more than once.
--
-- The column held the old one-word statuses — Ongoing, Forwarded, Dismissed —
-- and was sized for them. It now records where the incident was filed in the
-- eleven-stage model, and "Intervention / For Intervention" is twenty-nine
-- characters, so writing it silently failed and took the whole submission
-- with it.
--
-- Widened rather than re-typed as an ENUM: this column is a record of what
-- was chosen on a form at a moment in time, and an ENUM would have to be
-- migrated again every time the stages change, rewriting history to match
-- the present.
-- ===========================================================================

SET NAMES utf8mb4;

ALTER TABLE idl_records
  MODIFY starting_status VARCHAR(64) DEFAULT NULL;

-- Old rows keep their wording; only the space they sit in has changed.
SELECT '07 applied' AS status,
       (SELECT COUNT(*) FROM idl_records) AS idl_records,
       (SELECT COUNT(DISTINCT starting_status) FROM idl_records) AS distinct_values;
