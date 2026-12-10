-- ===========================================================================
-- BARCOM · 08 — repair the category links
--
-- Run after 07. Safe to run more than once.
--
-- Migration 05 backfilled complaint_categories for every case that existed at
-- the time, but nothing kept NEW cases in step: only setCategories() wrote
-- both tables, so a case filed by a resident, logged on the Incident &
-- Dispatch Log, or recategorised by staff ended up with a primary category in
-- complaints.category_id and no row here at all.
--
-- The code now keeps the two in step at every path that writes a category.
-- This repairs the cases created in between.
--
-- Effect of the gap: multi-category analytics undercounted those cases, and
-- adding a second category to one of them started from an empty set. Case
-- visibility was unaffected — the confidentiality rule falls back to the
-- primary column when a case has no rows here — but the two tables
-- disagreeing is the kind of thing that goes wrong later.
-- ===========================================================================

SET NAMES utf8mb4;

INSERT IGNORE INTO complaint_categories (complaint_id, category_id, is_primary, source, created_at)
SELECT c.id, c.category_id, 1,
       CASE WHEN c.recategorized_at IS NOT NULL THEN 'staff'
            WHEN c.ai_category_id = c.category_id THEN 'ai'
            ELSE 'keyword' END,
       c.created_at
  FROM complaints c
 WHERE c.category_id IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM complaint_categories cc
                    WHERE cc.complaint_id = c.id AND cc.category_id = c.category_id);

-- A case must have exactly one primary, and it must be the category the rest
-- of the system reads from complaints.category_id.
UPDATE complaint_categories cc
  JOIN complaints c ON c.id = cc.complaint_id
   SET cc.is_primary = CASE WHEN cc.category_id = c.category_id THEN 1 ELSE 0 END;

-- Confidentiality follows any category on the case. Only raised, never
-- lowered: a case can be confidential for reasons besides its categories.
UPDATE complaints c
   SET c.is_confidential = 1
 WHERE EXISTS (SELECT 1 FROM complaint_categories cc
                 JOIN categories cat ON cat.id = cc.category_id
                WHERE cc.complaint_id = c.id AND cat.is_confidential = 1);

SELECT '08 applied' AS status,
       (SELECT COUNT(*) FROM complaints WHERE category_id IS NOT NULL) AS categorised_cases,
       (SELECT COUNT(DISTINCT complaint_id) FROM complaint_categories) AS cases_linked,
       (SELECT COUNT(*) FROM complaints c
         WHERE c.category_id IS NOT NULL
           AND NOT EXISTS (SELECT 1 FROM complaint_categories cc
                            WHERE cc.complaint_id = c.id)) AS still_missing;
