-- ===========================================================================
-- BARCOM · 21 — generated case forms, and the department list from
--               "Departments.pdf"
--
-- Run after 20. Safe to run more than once. No case is moved or deleted.
--
--   case_forms     one row per form generated when staff press Submit:
--                  Proceeding Sheet (Proceed / Reschedule / Edit / Confirm),
--                  Monitoring Sheet (Monitor), Escalation Form and Resolution
--                  Form (Complete). Each is a DRAFT until approved.
--   categories     the nine existing departments get their new labels (same
--                  ids, so every case keeps its department) and twelve more
--                  are added. Only the four barangay-handled ones stay "in
--                  scope" for the AI.
-- ===========================================================================

SET NAMES utf8mb4;

-- ── 1 · Generated forms ──────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS case_forms (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  complaint_id  INT NOT NULL,
  update_id     INT DEFAULT NULL,
  kind          ENUM('proceeding','monitoring','escalation','resolution') NOT NULL,
  data          MEDIUMTEXT NOT NULL,
  status        ENUM('draft','approved') NOT NULL DEFAULT 'draft',
  approved_by   INT DEFAULT NULL,
  approved_at   DATETIME DEFAULT NULL,
  created_by    INT DEFAULT NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_case_forms_case (complaint_id),
  KEY idx_case_forms_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 2 · New labels for the existing departments ─────────────────────────
-- Matched on the old name, so re-running finds nothing and changes nothing.
UPDATE categories SET name = 'Lupon / Katarungang Pambarangay',
       full_name = 'Lupon / Katarungang Pambarangay', department = 'Lupon Tagapamayapa',
       description = 'Neighbor disputes, property/boundary disputes, debts, personal conflicts, minor disputes eligible for barangay conciliation'
 WHERE name = 'Justice';
UPDATE categories SET name = 'Peace and Order / Barangay Tanod',
       full_name = 'Peace and Order / Barangay Tanod', department = 'Barangay Tanod',
       description = 'Disturbances, noise, public disorder, suspicious activities, neighborhood security, peace-and-order incidents'
 WHERE name IN ('Peace & Order', 'Peace and Order');
UPDATE categories SET name = 'VAW Desk / VAWC',
       full_name = 'VAW Desk / VAWC (Violence Against Women and Children)', department = 'VAW Desk',
       description = 'Violence against women and children, domestic violence, abuse, threats, harassment, protection concerns'
 WHERE name = 'VAWC';
UPDATE categories SET name = 'Environmental Sanitation / Solid Waste Management',
       full_name = 'Environmental Sanitation / Solid Waste Management', department = 'Environmental Sanitation Desk',
       description = 'Improper garbage disposal, illegal dumping, littering, foul odors, stagnant water, unsanitary surroundings'
 WHERE name = 'Environmental Sanitation';
UPDATE categories SET name = 'Infrastructure Maintenance',
       full_name = 'Infrastructure Maintenance', department = 'Infrastructure Maintenance',
       description = 'Roads/potholes, drainage/canals, streetlights, sidewalks, pathways, bridges, barangay buildings, covered courts, public facilities, damaged public property, water-related infrastructure'
 WHERE name = 'Infrastructure & Utilities';
UPDATE categories SET name = 'Barangay Health / Health Center',
       full_name = 'Barangay Health / Health Center', department = 'Barangay Health Center',
       description = 'Health complaints, communicable-disease concerns, sanitation-related health issues, maternal/child health'
 WHERE name = 'Health Center';
UPDATE categories SET name = 'Barangay Social Welfare / Community Welfare',
       full_name = 'Barangay Social Welfare / Community Welfare', department = 'Social Welfare Desk',
       description = 'Indigent families, vulnerable individuals, family welfare, social assistance'
 WHERE name = 'Social Welfare';
UPDATE categories SET name = 'SK / Youth Affairs',
       full_name = 'SK / Youth Affairs', department = 'Sangguniang Kabataan',
       description = 'Youth-related programs, activities and youth welfare concerns'
 WHERE name = 'Youth & Sports';
UPDATE categories SET name = 'Barangay Secretary / Records',
       full_name = 'Barangay Secretary / Records', department = 'Office of the Barangay Secretary',
       description = 'Barangay records, certifications, documentation and administrative service complaints'
 WHERE name = 'Administrative';

-- ── 3 · New departments ─────────────────────────────────────────────────
-- INSERT IGNORE on the unique name: re-running never duplicates.
INSERT IGNORE INTO categories (name, color, full_name, department, description, is_confidential, in_scope, is_active, sort_order) VALUES
 ('BCPC', '#be185d', 'BCPC – Barangay Council for the Protection of Children', 'BCPC',
  'Child abuse, neglect, exploitation, child protection, children''s welfare', 0, 0, 1, 10),
 ('BDRRMC', '#0891b2', 'BDRRMC – Barangay Disaster Risk Reduction and Management', 'BDRRMC',
  'Flooding, fire/disaster concerns, hazards, evacuation, disaster preparedness and response', 0, 0, 1, 11),
 ('PWD Desk', '#4f46e5', 'PWD / PWD Desk', 'PWD Desk',
  'Disability-related assistance, discrimination, accessibility, PWD benefits/services', 0, 0, 1, 12),
 ('Senior Citizens / OSCA', '#a16207', 'Senior Citizens / OSCA Coordination', 'OSCA Coordination',
  'Elderly welfare, abuse/neglect, benefits and assistance', 0, 0, 1, 13),
 ('Solo Parent Desk', '#c2410c', 'Solo Parents / Solo Parent Desk', 'Solo Parent Desk',
  'Solo-parent assistance, benefits, livelihood and social protection', 0, 0, 1, 14),
 ('GAD / Women and Family', '#db2777', 'GAD / Women and Family Concerns', 'GAD Focal Point',
  'Gender-related concerns, discrimination, women''s welfare, family concerns', 0, 0, 1, 15),
 ('Barangay Nutrition', '#65a30d', 'Barangay Nutrition / Nutrition Services', 'Barangay Nutrition Office',
  'Malnutrition, feeding programs, child nutrition concerns', 0, 0, 1, 16),
 ('Day Care / Early Childhood', '#0d9488', 'Day Care / Early Childhood Services', 'Day Care Center',
  'Day-care concerns, child development and early-childhood welfare', 0, 0, 1, 17),
 ('Barangay Administration', '#334155', 'Barangay Administration / Punong Barangay', 'Office of the Punong Barangay',
  'General barangay complaints, implementation of ordinances, local administrative concerns', 0, 0, 1, 18),
 ('Sangguniang Barangay', '#475569', 'Sangguniang Barangay / Barangay Council', 'Sangguniang Barangay',
  'Barangay ordinances, local policies, community concerns requiring legislative action', 0, 0, 1, 19),
 ('Barangay Treasurer', '#15803d', 'Barangay Treasurer', 'Office of the Barangay Treasurer',
  'Barangay fees, collections, receipts and financial/transaction concerns', 0, 0, 1, 20),
 ('BDC', '#9333ea', 'Barangay Development Council (BDC)', 'Barangay Development Council',
  'Community development projects, development planning and community needs', 0, 0, 1, 21);

-- The PDF's order for the renamed ones.
UPDATE categories SET sort_order = 1 WHERE name = 'Lupon / Katarungang Pambarangay';
UPDATE categories SET sort_order = 2 WHERE name = 'VAW Desk / VAWC';
UPDATE categories SET sort_order = 3 WHERE name = 'Peace and Order / Barangay Tanod';
UPDATE categories SET sort_order = 4 WHERE name = 'Environmental Sanitation / Solid Waste Management';
UPDATE categories SET sort_order = 5 WHERE name = 'Barangay Health / Health Center';
UPDATE categories SET sort_order = 8 WHERE name = 'Barangay Social Welfare / Community Welfare';
UPDATE categories SET sort_order = 22 WHERE name = 'SK / Youth Affairs';
UPDATE categories SET sort_order = 23 WHERE name = 'Barangay Secretary / Records';
UPDATE categories SET sort_order = 24 WHERE name = 'Infrastructure Maintenance';

SELECT '21 applied' AS status,
       (SELECT COUNT(*) FROM categories WHERE is_active = 1) AS departments,
       (SELECT COUNT(*) FROM categories WHERE in_scope = 1)  AS handled_by_ai;
