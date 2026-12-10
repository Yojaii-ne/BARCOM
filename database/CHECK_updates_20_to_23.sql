-- ═══════════════════════════════════════════════════════════════════════
-- BARCOM · Are migrations 20–23 applied?   (READ-ONLY — changes nothing)
--
-- phpMyAdmin -> your BARCOM database -> SQL tab -> paste -> Go.
-- Every row should say OK. For any MISSING row, import the file named in
-- the RUN THIS column (database/ folder), then run this check again.
-- ═══════════════════════════════════════════════════════════════════════
SELECT item AS `WHAT THE CODE NEEDS`,
       IF(found > 0, 'OK', 'MISSING') AS `VERDICT`,
       IF(found > 0, '-', fix) AS `RUN THIS`
FROM (
  SELECT 1 AS seq, 'complaints.case_class (case type)' AS item,
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'complaints' AND COLUMN_NAME = 'case_class') AS found,
    '20_ai_assessment.sql' AS fix
  UNION ALL SELECT 2, 'complaints.form_data (complaint form)',
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'complaints' AND COLUMN_NAME = 'form_data'), '20_ai_assessment.sql'
  UNION ALL SELECT 3, 'table case_classes (list of case types)',
    (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'case_classes'), '20_ai_assessment.sql'
  UNION ALL SELECT 4, 'table case_forms (generated forms)',
    (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'case_forms'), '21_case_forms_and_departments.sql'
  UNION ALL SELECT 5, 'complaints.form_status can be "invalidated"',
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'complaints' AND COLUMN_NAME = 'form_status'
       AND COLUMN_TYPE LIKE '%invalidated%'), '22_form_invalidation.sql'
  UNION ALL SELECT 6, 'complaints.form_invalid_reason',
    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'complaints' AND COLUMN_NAME = 'form_invalid_reason'), '22_form_invalidation.sql'
  UNION ALL SELECT 7, 'table push_subscriptions (phone notifications)',
    (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'push_subscriptions'), '23_web_push.sql'
) AS checks
ORDER BY seq;
