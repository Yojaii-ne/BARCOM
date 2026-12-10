-- ===========================================================================
-- BARCOM · 11 — each person's own language
--
-- Run after 10. Safe to run more than once.
--
-- The choice belongs to the person, not to the browser or the device: a
-- resident who picks Filipino should get Filipino on the barangay hall's
-- computer as well as on their own phone. So it lives on the user row.
--
-- Filipino is the default because most residents of Paliparan read it more
-- comfortably than English, and a government service should not make the
-- majority change a setting before it speaks to them properly.
-- ===========================================================================

SET NAMES utf8mb4;

ALTER TABLE users
  ADD COLUMN IF NOT EXISTS language ENUM('fil','en') NOT NULL DEFAULT 'fil'
  AFTER email;

SELECT '11 applied' AS status,
       (SELECT COUNT(*) FROM users WHERE language = 'fil') AS reading_filipino,
       (SELECT COUNT(*) FROM users WHERE language = 'en')  AS reading_english;
