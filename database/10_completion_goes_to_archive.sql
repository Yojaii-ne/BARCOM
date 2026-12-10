-- ===========================================================================
-- BARCOM · 10 — a completed case is filed, with its outcome
--
-- Run after 09. Safe to run more than once.
--
-- The Disposed stage is gone. Confirming an approval now files the case in
-- the archive directly, and the outcome it was given — Resolved, Escalated,
-- Dismissed or Discarded — is kept as the case's sub-status, so the archive
-- says WHAT happened rather than only that the case ended.
--
-- This moves the cases that were sitting in Disposed when the change was
-- made. Their outcome travels with them; nothing is flattened to a single
-- "closed" state, and no case loses its history.
-- ===========================================================================

SET NAMES utf8mb4;

-- A Disposed case with no sub-status at all: its outcome is whatever verdict
-- was still pending on it. Done first, so the move below has something to
-- carry.
UPDATE complaints
   SET sub_status = pending_verdict
 WHERE phase = 'Disposed'
   AND (sub_status IS NULL OR sub_status = '')
   AND pending_verdict IS NOT NULL;

-- Anything still without one is recorded as Resolved, which is what a
-- confirmed approval with no other verdict meant.
UPDATE complaints
   SET sub_status = 'Resolved'
 WHERE phase = 'Disposed'
   AND (sub_status IS NULL OR sub_status = '');

UPDATE complaints
   SET phase          = 'Archived',
       pending_verdict = NULL,
       disposed_at     = COALESCE(disposed_at, updated_at, created_at)
 WHERE phase = 'Disposed';

-- The stage stays in the column's type. Removing it would rewrite the
-- definition for no gain, and the timeline holds rows that name it in
-- their own text; leaving it costs nothing and breaks nothing.

SELECT '10 applied' AS status,
       (SELECT COUNT(*) FROM complaints WHERE phase = 'Disposed')  AS still_disposed,
       (SELECT COUNT(*) FROM complaints WHERE phase = 'Archived')  AS archived,
       (SELECT COUNT(*) FROM complaints
         WHERE phase = 'Archived' AND (sub_status IS NULL OR sub_status = '')) AS archived_without_outcome;
