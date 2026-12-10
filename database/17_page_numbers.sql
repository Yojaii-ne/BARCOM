-- ===========================================================================
-- BARCOM · 17 — which page of a document an attachment is
--
-- Run after 16. Safe to run more than once.
--
-- A Notice of Mediation runs to three pages and arrives as three photographs.
-- Without a page number they sit in the gallery in whatever order they were
-- uploaded, and the only way to put them back in order is to open each one.
-- ===========================================================================

SET NAMES utf8mb4;

ALTER TABLE complaint_evidence
  ADD COLUMN IF NOT EXISTS page_number TINYINT UNSIGNED DEFAULT NULL AFTER doc_name;

SELECT '17 applied' AS status,
       (SELECT COUNT(*) FROM complaint_evidence) AS attachments,
       (SELECT COUNT(*) FROM complaint_evidence WHERE page_number IS NOT NULL) AS numbered;
