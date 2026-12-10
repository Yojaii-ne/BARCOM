-- ===========================================================================
-- BARCOM · 18 — a colour for every category, and OpenStreetMap instead
--               of MapTiler
--
-- Run after 17. Safe to run more than once.
--
-- The heat map now draws each barangay in the colour of the category most
-- reported there, so the map can be read without a key beside it. The colours
-- are stored per category and can be changed in Mga Kategorya — a barangay
-- that adds a category later needs a colour without anybody editing code.
--
-- The MapTiler settings are left in place but no longer used. OpenStreetMap
-- tiles need no account and no key, so the whole class of "the map is blank
-- and nobody can say why" disappears with them. The rows are kept rather than
-- deleted so a key already typed in is not silently thrown away.
-- ===========================================================================

SET NAMES utf8mb4;

ALTER TABLE categories
  ADD COLUMN IF NOT EXISTS color CHAR(7) DEFAULT NULL AFTER name;

-- Seeded only where empty, so a colour someone has already changed is never
-- overwritten by re-running this.
UPDATE categories SET color = '#1d4ed8' WHERE color IS NULL AND name = 'Justice';
UPDATE categories SET color = '#dc2626' WHERE color IS NULL AND name = 'Peace & Order';
UPDATE categories SET color = '#7c3aed' WHERE color IS NULL AND name = 'VAWC';
UPDATE categories SET color = '#16a34a' WHERE color IS NULL AND name = 'Environmental Sanitation';
UPDATE categories SET color = '#8b5a2b' WHERE color IS NULL AND name = 'Infrastructure & Utilities';
-- White needs a visible outline on the map; the renderer gives it one.
UPDATE categories SET color = '#ffffff' WHERE color IS NULL AND name = 'Health Center';
UPDATE categories SET color = '#eab308' WHERE color IS NULL AND name = 'Social Welfare';
UPDATE categories SET color = '#f97316' WHERE color IS NULL AND name = 'Youth & Sports';
UPDATE categories SET color = '#ec4899' WHERE color IS NULL AND name = 'Administrative';

-- Anything added later, so no category is ever colourless on the map.
UPDATE categories SET color = '#64748b' WHERE color IS NULL OR color = '';

INSERT IGNORE INTO configurations (config_group, config_key, config_value) VALUES
  -- OpenStreetMap's own tiles. No key. Their usage policy asks for a real
  -- referrer and modest volume, which a barangay office comfortably meets.
  ('map', 'tile_url',        'https://tile.openstreetmap.org/{z}/{x}/{y}.png'),
  ('map', 'tile_attribution', '&copy; OpenStreetMap contributors');

SELECT '18 applied' AS status,
       (SELECT COUNT(*) FROM categories WHERE color IS NOT NULL) AS coloured,
       (SELECT COUNT(*) FROM categories) AS categories;
