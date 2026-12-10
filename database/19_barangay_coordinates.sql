-- ===========================================================================
-- BARCOM · 19 — starting coordinates for the registered barangays
--
-- Run after 18. Safe to run more than once.
--
-- Migration 14 left these blank on purpose, so nothing invented a location
-- for a real place. That was the right default and the wrong outcome: the map
-- has stayed empty ever since, and nobody could tell why.
--
-- These are APPROXIMATE centre points for the three registered barangays,
-- good enough to place each one in the right part of Dasmariñas and to tell
-- them apart on the map. They are a starting point, not a survey — correct
-- them in Superadmin -> Barangays by right-clicking the spot on
-- openstreetmap.org and choosing "Show address", which gives latitude then
-- longitude in that order.
--
-- Only filled where empty, so a coordinate already corrected is never
-- overwritten by re-running this.
-- ===========================================================================

SET NAMES utf8mb4;

UPDATE barangays SET latitude = 14.3169, longitude = 120.9411
 WHERE latitude IS NULL AND name = 'Paliparan I';

UPDATE barangays SET latitude = 14.3243, longitude = 120.9506
 WHERE latitude IS NULL AND name = 'Paliparan II';

UPDATE barangays SET latitude = 14.3328, longitude = 120.9598
 WHERE latitude IS NULL AND name = 'Paliparan III';

-- The map no longer has a switch, but the row is left in place so an older
-- copy of the code that still reads it keeps working.
UPDATE configurations SET config_value = '1'
 WHERE config_group = 'map' AND config_key = 'enabled';

SELECT '19 applied' AS status,
       (SELECT COUNT(*) FROM barangays WHERE latitude IS NOT NULL) AS barangays_mapped,
       (SELECT COUNT(*) FROM barangays) AS barangays_total;
