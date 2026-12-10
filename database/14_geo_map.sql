-- ===========================================================================
-- BARCOM · 14 — the geographic heat map
--
-- Run after 13. Safe to run more than once.
--
-- Coordinates are left EMPTY on purpose. A map of a real city drawn from
-- numbers somebody guessed would put a barangay in the wrong place and state
-- it with the authority of a map — so each barangay's point is entered by
-- hand in Superadmin → Barangays, and the map plots only the ones that have
-- been set. A barangay with no coordinates simply does not appear.
-- ===========================================================================

SET NAMES utf8mb4;

ALTER TABLE barangays
  ADD COLUMN IF NOT EXISTS latitude  DECIMAL(10,7) DEFAULT NULL AFTER hall_address,
  ADD COLUMN IF NOT EXISTS longitude DECIMAL(10,7) DEFAULT NULL AFTER latitude;

INSERT IGNORE INTO configurations (config_group, config_key, config_value) VALUES
  -- MapTiler key. Stored here, not in code, so it never travels in the
  -- project zip and can be changed without a developer.
  ('map', 'maptiler_key', ''),
  -- The style the map is drawn with. MapTiler's own URL takes the key as a
  -- query parameter; it is appended at render time, not stored here.
  ('map', 'style',        'https://api.maptiler.com/maps/streets-v2/style.json'),
  -- Where the map opens. Dasmariñas City Hall, to the nearest tenth of a
  -- degree — close enough to frame the city, not precise enough to claim a
  -- boundary.
  ('map', 'center_lat',   '14.3294'),
  ('map', 'center_lng',   '120.9367'),
  ('map', 'zoom',         '12'),
  ('map', 'enabled',      '0');

SELECT '14 applied' AS status,
       (SELECT COUNT(*) FROM barangays WHERE latitude IS NOT NULL) AS barangays_mapped,
       (SELECT COUNT(*) FROM barangays) AS barangays_total,
       (SELECT CASE WHEN COALESCE(config_value,'')='' THEN 'not set' ELSE 'set' END
          FROM configurations WHERE config_group='map' AND config_key='maptiler_key') AS api_key;
