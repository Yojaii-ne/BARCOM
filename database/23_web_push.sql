-- ═══════════════════════════════════════════════════════════════════════
-- 23 · Phone notifications (Web Push)
--
-- One row per phone / browser that said "Allow" to BARCOM notifications.
-- The keys are the browser's own public encryption keys (not secrets of
-- ours); the endpoint is the address of the browser's push service.
--
-- The server's VAPID keys are created automatically the first time they are
-- needed and kept in `configurations` (group 'push') — nothing to set up.
--
-- Safe to run more than once.
-- ═══════════════════════════════════════════════════════════════════════

CREATE TABLE IF NOT EXISTS `push_subscriptions` (
  `id`           int(11)      NOT NULL AUTO_INCREMENT,
  `user_id`      int(11)      NOT NULL,
  `endpoint`     varchar(700) NOT NULL,
  `endpoint_hash` char(64)    NOT NULL,
  `p256dh`       varchar(255) NOT NULL,
  `auth`         varchar(64)  NOT NULL,
  `user_agent`   varchar(255) DEFAULT NULL,
  `fail_count`   tinyint(4)   NOT NULL DEFAULT 0,
  `last_sent_at` datetime     DEFAULT NULL,
  `created_at`   datetime     NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_push_endpoint` (`endpoint_hash`),
  KEY `idx_push_user` (`user_id`),
  CONSTRAINT `fk_push_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SELECT CONCAT('23 applied | push_subscriptions rows: ', COUNT(*)) AS result FROM push_subscriptions;
