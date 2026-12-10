-- ===========================================================================
-- BARCOM · 09 — settings for AI-assisted categorisation
--
-- Run after 08. Safe to run more than once.
--
-- The categoriser reads every one of these from the configurations table and
-- has done since it was written, but no rows existed, so it fell back to its
-- defaults and — with no key — never asked anything. These give the settings
-- page something to show and somewhere to put the key.
--
-- Deliberately shipped OFF. Turning it on is a decision with a cost attached
-- and a third party involved; it should be made by a person, on purpose.
-- ===========================================================================

SET NAMES utf8mb4;

INSERT IGNORE INTO configurations (config_group, config_key, config_value) VALUES
  -- '1' turns it on. Anything else, including an empty key, and the system
  -- uses the local keyword engine alone.
  ('ai', 'enabled',      '0'),

  -- The API key. Stored here rather than in config.php so it can be changed
  -- without editing code, and so it never travels in the project zip.
  ('ai', 'api_key',      ''),

  -- The model name, sent verbatim to the provider. Free text on purpose:
  -- models are renamed and retired far more often than this system will be
  -- edited, and a hardcoded list would go stale.
  ('ai', 'model',        'gpt-4o-mini'),

  -- Seconds to wait. The barangay hall's connection is not always good, and
  -- a complaint must never sit waiting on a third party.
  ('ai', 'timeout',      '8'),

  -- A ceiling on requests per calendar month, so a runaway loop or a busy
  -- month cannot quietly spend the budget. 0 means no cap.
  ('ai', 'monthly_cap',  '2000'),

  -- Where requests go. Left as the OpenAI chat-completions endpoint; changed
  -- only if the provider does.
  ('ai', 'endpoint',     'https://api.openai.com/v1/chat/completions');

SELECT '09 applied' AS status,
       (SELECT config_value FROM configurations WHERE config_group='ai' AND config_key='enabled') AS ai_enabled,
       (SELECT config_value FROM configurations WHERE config_group='ai' AND config_key='model')   AS ai_model,
       (SELECT CASE WHEN COALESCE(config_value,'') = '' THEN 'not set' ELSE 'set' END
          FROM configurations WHERE config_group='ai' AND config_key='api_key')                   AS api_key;
