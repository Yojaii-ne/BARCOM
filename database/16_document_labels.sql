-- ===========================================================================
-- BARCOM · 16 — naming the attachments, and putting cases on the map
--
-- Run after 15 (or after 14 if you skipped the clean-out). Safe to re-run.
--
-- Two additions:
--
--   Every attached file now records WHICH DEPARTMENT it came from and WHAT
--   DOCUMENT it is, so a file in the gallery reads as "Lupon/Justice —
--   Notice of Mediation Proceeding" rather than "IMG_2291.jpg".
--
--   A case can carry the coordinates of where the incident happened, taken
--   from OpenStreetMap when the location is typed. These feed the heat map,
--   which until now could only plot a barangay as a whole.
-- ===========================================================================

SET NAMES utf8mb4;

ALTER TABLE complaint_evidence
  -- The department is a category, so the list is whatever the barangay
  -- actually has rather than a second list to keep in step.
  ADD COLUMN IF NOT EXISTS department_id INT DEFAULT NULL AFTER update_id,
  -- The document's name is free text in the column but chosen from a fixed
  -- list in the form. Text, not an ENUM: the list differs per action and
  -- grows, and an ENUM would need a migration every time a form changes.
  ADD COLUMN IF NOT EXISTS doc_name VARCHAR(120) DEFAULT NULL AFTER department_id;

ALTER TABLE complaints
  ADD COLUMN IF NOT EXISTS incident_lat DECIMAL(10,7) DEFAULT NULL AFTER incident_location,
  ADD COLUMN IF NOT EXISTS incident_lng DECIMAL(10,7) DEFAULT NULL AFTER incident_lat;

-- A foreign key would refuse an attachment whose department is later
-- archived, and losing the label on an old document is worse than the label
-- pointing at a retired department.
CREATE INDEX IF NOT EXISTS idx_evidence_dept ON complaint_evidence (department_id);
CREATE INDEX IF NOT EXISTS idx_complaints_coords ON complaints (incident_lat, incident_lng);

SELECT '16 applied' AS status,
       (SELECT COUNT(*) FROM complaint_evidence)                              AS attachments,
       (SELECT COUNT(*) FROM complaint_evidence WHERE doc_name IS NOT NULL)   AS labelled,
       (SELECT COUNT(*) FROM complaints WHERE incident_lat IS NOT NULL)       AS cases_with_coords;
