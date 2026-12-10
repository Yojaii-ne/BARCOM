-- ===========================================================================
-- BARCOM · 20 — AI case assessment and the staff-approved complaint form
--
-- Run after 19. Safe to run more than once. Changes no existing case data.
--
--   categories.in_scope      the four departments the barangay handles itself
--                            (Environmental Sanitation, Peace & Order,
--                            Justice, VAWC). The AI chooses only among these;
--                            anything else is "outside scope — City".
--   case_classes             the specific case types per department, with the
--                            keywords used when the AI is off and the office
--                            recommended for each.
--   complaints.case_*        the working assessment staff verify and edit.
--   complaints.form_*        the complaint form: draft until staff approve.
--   ai_cache.payload         the full AI answer, so a cached reply restores
--                            the whole assessment and not just the category.
-- ===========================================================================

SET NAMES utf8mb4;

-- ── 1 · Departments in scope ──────────────────────────────────────────────
-- Written for both MariaDB and MySQL 8 (MySQL has no ADD COLUMN IF NOT EXISTS).
SET @s := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'categories' AND COLUMN_NAME = 'in_scope') = 0,
  'ALTER TABLE categories ADD COLUMN in_scope TINYINT(1) NOT NULL DEFAULT 0 AFTER is_confidential', 'SELECT 1');
PREPARE s FROM @s; EXECUTE s; DEALLOCATE PREPARE s;


UPDATE categories SET in_scope = 1
 WHERE name IN ('Environmental Sanitation', 'Peace & Order', 'Peace and Order', 'Justice', 'VAWC');

-- ── 2 · Case classifications ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS case_classes (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  category_id   INT NOT NULL,
  name          VARCHAR(80) NOT NULL,
  severity      ENUM('Low','Moderate','High','Critical') NOT NULL DEFAULT 'Moderate',
  office        VARCHAR(160) DEFAULT NULL,
  keywords      VARCHAR(500) DEFAULT NULL,
  sort_order    INT NOT NULL DEFAULT 0,
  is_active     TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_case_class (category_id, name),
  KEY idx_case_class_cat (category_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- INSERT IGNORE on (category_id, name): re-running never duplicates, and a
-- class someone has edited keeps their edits.
INSERT IGNORE INTO case_classes (category_id, name, severity, office, keywords, sort_order)
SELECT c.id, v.name, v.severity, v.office, v.keywords, v.sort_order
  FROM categories c
  JOIN (
    SELECT 'Environmental Sanitation' AS dept, 'Improper Waste Disposal' AS name, 'Low' AS severity, 'Environmental Sanitation Desk' AS office, 'basura,tapon,itinapon,waste,garbage,trash,segregat,hindi hiwalay' AS keywords, 1 AS sort_order
    UNION ALL SELECT 'Environmental Sanitation', 'Illegal Dumping', 'Moderate', 'Environmental Sanitation Desk', 'dumping,tambak,itinambak,bakanteng lote,vacant lot', 2
    UNION ALL SELECT 'Environmental Sanitation', 'Open Burning', 'Moderate', 'Environmental Sanitation Desk; BFP (if spreading)', 'sinusunog,nagsusunog,burning,usok,smoke,siga', 3
    UNION ALL SELECT 'Environmental Sanitation', 'Clogged Drainage / Canal', 'Moderate', 'Environmental Sanitation Desk', 'kanal,drainage,barado,baha,estero,imburnal', 4
    UNION ALL SELECT 'Environmental Sanitation', 'Animal Waste / Stray Animals', 'Low', 'Environmental Sanitation Desk', 'dumi ng aso,ebak,aso,pusa,manok,baboy,stray,alaga', 5
    UNION ALL SELECT 'Environmental Sanitation', 'Foul Odor / Unsanitary Premises', 'Low', 'Environmental Sanitation Desk', 'baho,mabaho,amoy,odor,smell,lamok,daga', 6
    UNION ALL SELECT 'Peace & Order', 'Theft', 'High', 'Barangay Tanod; Lupon Tagapamayapa', 'nakaw,ninakaw,magnanakaw,theft,stolen,nawala,snatch,dukot', 1
    UNION ALL SELECT 'Peace & Order', 'Physical Altercation', 'High', 'Barangay Tanod', 'away,suntok,sinuntok,sapak,gulpi,binugbog,sinampal,fight,punch,rambol', 2
    UNION ALL SELECT 'Peace & Order', 'Threat', 'High', 'Barangay Tanod; Lupon Tagapamayapa', 'banta,pinagbantaan,papatayin,threat,tinakot,kutsilyo,itak', 3
    UNION ALL SELECT 'Peace & Order', 'Noise Disturbance', 'Low', 'Barangay Tanod', 'ingay,maingay,videoke,karaoke,noise,sigawan,malakas na tugtog', 4
    UNION ALL SELECT 'Peace & Order', 'Alarm and Scandal / Public Intoxication', 'Moderate', 'Barangay Tanod', 'lasing,lasingero,inuman,nag-iinuman,drunk,eskandalo,gulo', 5
    UNION ALL SELECT 'Peace & Order', 'Vandalism / Malicious Mischief', 'Moderate', 'Barangay Tanod; Lupon Tagapamayapa', 'vandal,sinira,binasag,graffiti,pininturahan,sira', 6
    UNION ALL SELECT 'Peace & Order', 'Trespassing', 'Moderate', 'Barangay Tanod', 'pumasok,trespass,bakod,inakyat,walang paalam', 7
    UNION ALL SELECT 'Justice', 'Boundary Dispute', 'Moderate', 'Lupon Tagapamayapa', 'boundary,hangganan,bakod,lupa,sukat,mohon,lote', 1
    UNION ALL SELECT 'Justice', 'Unpaid Debt', 'Low', 'Lupon Tagapamayapa', 'utang,hindi nagbabayad,debt,loan,pautang,singil', 2
    UNION ALL SELECT 'Justice', 'Property Damage', 'Moderate', 'Lupon Tagapamayapa', 'nasira,damage,danyos,bayaran ang sira', 3
    UNION ALL SELECT 'Justice', 'Oral Defamation / Slander', 'Low', 'Lupon Tagapamayapa', 'chismis,tsismis,paninira,sinisiraan,defamation,slander,minura,mura', 4
    UNION ALL SELECT 'Justice', 'Landlord-Tenant Dispute', 'Moderate', 'Lupon Tagapamayapa', 'upa,renta,paupahan,landlord,tenant,pinapaalis,eviction', 5
    UNION ALL SELECT 'Justice', 'Breach of Agreement', 'Moderate', 'Lupon Tagapamayapa', 'kasunduan,agreement,kontrata,napagkasunduan,hindi tumupad', 6
    UNION ALL SELECT 'Justice', 'Neighbor Dispute', 'Low', 'Lupon Tagapamayapa', 'kapitbahay,neighbor,alitan,hindi magkasundo', 7
    UNION ALL SELECT 'VAWC', 'Domestic Violence', 'Critical', 'VAWC Desk; Barangay Tanod', 'asawa,mister,misis,live-in,kinakasama,binugbog,sinasaktan,domestic', 1
    UNION ALL SELECT 'VAWC', 'Psychological Abuse', 'High', 'VAWC Desk', 'pinapahiya,minumura,tinatakot,psychological,emotional,kontrolado', 2
    UNION ALL SELECT 'VAWC', 'Economic Abuse', 'High', 'VAWC Desk', 'sustento,hindi nagbibigay,suporta,financial,pera', 3
    UNION ALL SELECT 'VAWC', 'Sexual Abuse / Harassment', 'Critical', 'VAWC Desk; Barangay Tanod', 'hinipuan,harassment,sexual,ginahasa,bastos', 4
    UNION ALL SELECT 'VAWC', 'Child Abuse', 'Critical', 'VAWC Desk; BCPC', 'bata,anak,child,minor,menor', 5
  ) v ON v.dept = c.name;

-- ── 2b · Keywords the engine was missing ─────────────────────────────────
-- Without these, "ninakaw" (stolen) matched nothing exactly, fell through to
-- the fuzzy matcher, and was read as VAWC's "pananakit" — so a theft report
-- was filed as confidential VAWC and never reached the AI. Violence words
-- shared with Peace & Order now need a relationship word (asawa, live-in,
-- anak…) to count as VAWC; that rule is in Categorizer.php.
-- INSERT IGNORE on (category_id, tier, keyword): nothing is duplicated, and
-- a keyword someone switched off stays off.
INSERT IGNORE INTO category_keywords (category_id, tier, keyword, language, is_subject, active)
SELECT c.id, v.tier, v.keyword, v.lang, 0, 1
  FROM categories c
  JOIN (
    SELECT 'Peace & Order' AS dept, 'HIGH' AS tier, 'nakaw' AS keyword, 'tl' AS lang
    UNION ALL SELECT 'Peace & Order', 'HIGH', 'magnanakaw', 'tl'
    UNION ALL SELECT 'Peace & Order', 'HIGH', 'stole', 'en'
    UNION ALL SELECT 'Peace & Order', 'HIGH', 'stolen', 'en'
    UNION ALL SELECT 'Peace & Order', 'HIGH', 'theft', 'en'
    UNION ALL SELECT 'Peace & Order', 'HIGH', 'robbery', 'en'
    UNION ALL SELECT 'Peace & Order', 'HIGH', 'suntok', 'tl'
    UNION ALL SELECT 'Peace & Order', 'HIGH', 'sapak', 'tl'
    UNION ALL SELECT 'Peace & Order', 'HIGH', 'saktan', 'tl'
    UNION ALL SELECT 'Peace & Order', 'HIGH', 'bugbog', 'tl'
    UNION ALL SELECT 'Peace & Order', 'HIGH', 'gulpi', 'tl'
    UNION ALL SELECT 'Peace & Order', 'HIGH', 'papatayin', 'tl'
    UNION ALL SELECT 'Peace & Order', 'HIGH', 'banta', 'tl'
    UNION ALL SELECT 'Peace & Order', 'HIGH', 'pinagbantaan', 'tl'
    UNION ALL SELECT 'Justice', 'MEDIUM', 'sinisiraan', 'tl'
    UNION ALL SELECT 'Justice', 'MEDIUM', 'paninira', 'tl'
    UNION ALL SELECT 'Environmental Sanitation', 'MEDIUM', 'mabaho', 'tl'
    UNION ALL SELECT 'Environmental Sanitation', 'MEDIUM', 'baho', 'tl'
    UNION ALL SELECT 'Environmental Sanitation', 'LOW', 'dumi', 'tl'
    UNION ALL SELECT 'VAWC', 'HIGH', 'sustento', 'tl'
  ) v ON v.dept = c.name;

-- ── 3 · The working assessment and the form, on each case ────────────────
-- Written for both MariaDB and MySQL 8 (MySQL has no ADD COLUMN IF NOT EXISTS).
SET @s := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'complaints' AND COLUMN_NAME = 'case_class') = 0,
  'ALTER TABLE complaints ADD COLUMN case_class VARCHAR(80) DEFAULT NULL AFTER ai_status', 'SELECT 1');
PREPARE s FROM @s; EXECUTE s; DEALLOCATE PREPARE s;
SET @s := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'complaints' AND COLUMN_NAME = 'case_severity') = 0,
  'ALTER TABLE complaints ADD COLUMN case_severity ENUM(''Low'',''Moderate'',''High'',''Critical'') DEFAULT NULL AFTER case_class', 'SELECT 1');
PREPARE s FROM @s; EXECUTE s; DEALLOCATE PREPARE s;
SET @s := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'complaints' AND COLUMN_NAME = 'recommended_office') = 0,
  'ALTER TABLE complaints ADD COLUMN recommended_office VARCHAR(160) DEFAULT NULL AFTER case_severity', 'SELECT 1');
PREPARE s FROM @s; EXECUTE s; DEALLOCATE PREPARE s;
SET @s := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'complaints' AND COLUMN_NAME = 'form_data') = 0,
  'ALTER TABLE complaints ADD COLUMN form_data MEDIUMTEXT DEFAULT NULL AFTER recommended_office', 'SELECT 1');
PREPARE s FROM @s; EXECUTE s; DEALLOCATE PREPARE s;
SET @s := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'complaints' AND COLUMN_NAME = 'ai_snapshot') = 0,
  'ALTER TABLE complaints ADD COLUMN ai_snapshot MEDIUMTEXT DEFAULT NULL AFTER form_data', 'SELECT 1');
PREPARE s FROM @s; EXECUTE s; DEALLOCATE PREPARE s;
SET @s := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'complaints' AND COLUMN_NAME = 'form_status') = 0,
  'ALTER TABLE complaints ADD COLUMN form_status ENUM(''none'',''draft'',''approved'') NOT NULL DEFAULT ''none'' AFTER ai_snapshot', 'SELECT 1');
PREPARE s FROM @s; EXECUTE s; DEALLOCATE PREPARE s;
SET @s := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'complaints' AND COLUMN_NAME = 'form_approved_by') = 0,
  'ALTER TABLE complaints ADD COLUMN form_approved_by INT DEFAULT NULL AFTER form_status', 'SELECT 1');
PREPARE s FROM @s; EXECUTE s; DEALLOCATE PREPARE s;
SET @s := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'complaints' AND COLUMN_NAME = 'form_approved_at') = 0,
  'ALTER TABLE complaints ADD COLUMN form_approved_at DATETIME DEFAULT NULL AFTER form_approved_by', 'SELECT 1');
PREPARE s FROM @s; EXECUTE s; DEALLOCATE PREPARE s;


-- Written for both MariaDB and MySQL 8 (MySQL has no ADD COLUMN IF NOT EXISTS).
SET @s := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'ai_cache' AND COLUMN_NAME = 'payload') = 0,
  'ALTER TABLE ai_cache ADD COLUMN payload MEDIUMTEXT DEFAULT NULL AFTER rationale', 'SELECT 1');
PREPARE s FROM @s; EXECUTE s; DEALLOCATE PREPARE s;


-- ── 4 · A timeline verb for verification (appended, never rewritten) ─────
SET @aenum := (SELECT COLUMN_TYPE FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME   = 'complaint_updates'
                  AND COLUMN_NAME  = 'action');
SET @aadd := IF(@aenum LIKE "%'assessment'%", '', ",'assessment'");
SET @asql := IF(@aadd = '', 'SELECT 1',
  CONCAT('ALTER TABLE complaint_updates MODIFY action ',
         LEFT(@aenum, CHAR_LENGTH(@aenum) - 1), @aadd, ") NOT NULL DEFAULT 'note'"));
PREPARE astmt FROM @asql;
EXECUTE astmt;
DEALLOCATE PREPARE astmt;

-- ── 5 · The fuller answer takes a little longer to write ────────────────
UPDATE configurations SET config_value = '20'
 WHERE config_group = 'ai' AND config_key = 'timeout'
   AND CAST(config_value AS UNSIGNED) < 20;

SELECT '20 applied' AS status,
       (SELECT COUNT(*) FROM categories WHERE in_scope = 1) AS departments_in_scope,
       (SELECT COUNT(*) FROM case_classes) AS case_classes;
