-- ===========================================================================
-- BARCOM · 01 — STRUCTURE
--
-- The 40 tables, and nothing else. No rows.
--
-- Import this first. On its own it gives a working but completely empty
-- system: no barangay, no categories, no accounts, so nobody can log in yet.
-- File 02 supplies what the system needs to function; file 03 supplies the
-- demo cases used for the defence.
--
-- There is deliberately no CREATE DATABASE and no USE. The database is
-- created by hand (locally) or handed to you under a fixed name on shared
-- hosting, e.g. epiz_1234567_barcom. Select the database first, then import —
-- this file adopts whichever one you chose.
--
-- Every table is dropped before it is created, so re-importing is safe and
-- gives an identical result. It also destroys whatever was in those tables:
-- on anything live, take a backup first.
-- ===========================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';




/*M!999999\- enable the sandbox mode */ 
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
DROP TABLE IF EXISTS `ai_cache`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ai_cache` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `text_hash` char(64) NOT NULL,
  `model` varchar(60) NOT NULL,
  `category_id` int(11) DEFAULT NULL,
  `confidence` decimal(4,3) DEFAULT NULL,
  `rationale` varchar(400) DEFAULT NULL,
  `tokens_used` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ai_cache` (`text_hash`,`model`),
  KEY `fk_aic_cat` (`category_id`),
  CONSTRAINT `fk_aic_cat` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ai_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ai_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `complaint_id` int(11) DEFAULT NULL,
  `model` varchar(60) NOT NULL,
  `outcome` enum('hit','cached','skipped_vawc','disabled','failed') NOT NULL,
  `engine_category_id` int(11) DEFAULT NULL,
  `ai_category_id` int(11) DEFAULT NULL,
  `agreed` tinyint(1) DEFAULT NULL,
  `confidence` decimal(4,3) DEFAULT NULL,
  `tokens_used` int(11) DEFAULT NULL,
  `ms` int(11) DEFAULT NULL,
  `error` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_ail_case` (`complaint_id`),
  KEY `idx_ail_created` (`created_at`),
  KEY `idx_ail_outcome` (`outcome`),
  CONSTRAINT `fk_ail_case` FOREIGN KEY (`complaint_id`) REFERENCES `complaints` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `analytics_snapshots`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `analytics_snapshots` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `period` varchar(20) NOT NULL,
  `payload` longtext NOT NULL,
  `refreshed_at` datetime NOT NULL DEFAULT current_timestamp(),
  `refreshed_by` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_snap_period` (`period`),
  KEY `fk_snap_by` (`refreshed_by`),
  CONSTRAINT `fk_snap_by` FOREIGN KEY (`refreshed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `appointments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `appointments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `complaint_id` int(11) NOT NULL,
  `barangay_id` int(11) NOT NULL,
  `title` varchar(160) NOT NULL DEFAULT 'Mediation Hearing',
  `meeting_type` enum('Investigation','Respondent Interview','Inspection','Mediation','Conciliation','Arbitration','Hearing') NOT NULL DEFAULT 'Mediation',
  `official_id` int(11) DEFAULT NULL,
  `official_names` text DEFAULT NULL,
  `complainant_side` text DEFAULT NULL,
  `respondent_side` text DEFAULT NULL,
  `witnesses` text DEFAULT NULL,
  `scheduled_date` date NOT NULL,
  `scheduled_time` time NOT NULL,
  `venue` varchar(255) DEFAULT NULL,
  `status` enum('Scheduled','Reschedule Requested','Rescheduled','Completed','No-show','Cancelled') NOT NULL DEFAULT 'Scheduled',
  `reschedule_note` varchar(255) DEFAULT NULL,
  `reschedule_requested_by` int(11) DEFAULT NULL,
  `reschedule_requested_at` datetime DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_ap_cp` (`complaint_id`),
  KEY `fk_ap_brgy` (`barangay_id`),
  KEY `fk_ap_by` (`created_by`),
  KEY `fk_ap_offl` (`official_id`),
  KEY `idx_ap_date` (`scheduled_date`,`scheduled_time`),
  KEY `fk_ap_resched_by` (`reschedule_requested_by`),
  CONSTRAINT `fk_ap_brgy` FOREIGN KEY (`barangay_id`) REFERENCES `barangays` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ap_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_ap_cp` FOREIGN KEY (`complaint_id`) REFERENCES `complaints` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ap_offl` FOREIGN KEY (`official_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_ap_resched_by` FOREIGN KEY (`reschedule_requested_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `audit_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `audit_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `barangay_id` int(11) DEFAULT NULL,
  `action` varchar(80) NOT NULL,
  `entity_type` varchar(60) DEFAULT NULL,
  `entity_id` int(11) DEFAULT NULL,
  `description` varchar(255) DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_al_brgy` (`barangay_id`),
  KEY `idx_al_created` (`created_at`),
  KEY `idx_al_user` (`user_id`),
  CONSTRAINT `fk_al_brgy` FOREIGN KEY (`barangay_id`) REFERENCES `barangays` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_al_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `backups`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `backups` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `file_path` varchar(255) NOT NULL,
  `file_size` bigint(20) DEFAULT 0,
  `status` enum('running','success','failed') NOT NULL DEFAULT 'running',
  `run_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_bk_by` (`run_by`),
  CONSTRAINT `fk_bk_by` FOREIGN KEY (`run_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `barangays`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `barangays` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `city_id` int(11) NOT NULL,
  `name` varchar(120) NOT NULL,
  `code` varchar(20) NOT NULL,
  `captain` varchar(160) DEFAULT NULL,
  `hall_address` varchar(255) DEFAULT NULL,
  `contact_no` varchar(40) DEFAULT NULL,
  `email` varchar(160) DEFAULT NULL,
  `population` int(11) DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`),
  KEY `idx_brgy_city` (`city_id`),
  CONSTRAINT `fk_brgy_city` FOREIGN KEY (`city_id`) REFERENCES `cities` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `bulletin_posts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `bulletin_posts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `barangay_id` int(11) DEFAULT NULL,
  `post_type` enum('Announcement','Advisory','Report') NOT NULL DEFAULT 'Announcement',
  `title` varchar(200) NOT NULL,
  `body` text NOT NULL,
  `image_path` varchar(255) DEFAULT NULL,
  `is_pinned` tinyint(1) NOT NULL DEFAULT 0,
  `is_archived` tinyint(1) NOT NULL DEFAULT 0,
  `posted_by` int(11) NOT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_bp_by` (`posted_by`),
  KEY `idx_bp_brgy` (`barangay_id`,`is_archived`,`created_at`),
  CONSTRAINT `fk_bp_brgy` FOREIGN KEY (`barangay_id`) REFERENCES `barangays` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_bp_by` FOREIGN KEY (`posted_by`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `case_notes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `case_notes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `complaint_id` int(11) NOT NULL,
  `update_id` int(11) DEFAULT NULL,
  `body` text NOT NULL,
  `visible_to_resident` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_note_by` (`created_by`),
  KEY `idx_note_cp` (`complaint_id`,`created_at`),
  KEY `idx_note_update` (`update_id`),
  KEY `idx_note_visible` (`visible_to_resident`),
  CONSTRAINT `fk_note_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_note_cp` FOREIGN KEY (`complaint_id`) REFERENCES `complaints` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_note_update` FOREIGN KEY (`update_id`) REFERENCES `complaint_updates` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `case_person_roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `case_person_roles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `person_id` int(11) NOT NULL,
  `complaint_id` int(11) NOT NULL,
  `role` enum('complainant','respondent','witness') NOT NULL,
  `source` enum('complaint','idl','iir') NOT NULL DEFAULT 'complaint',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_role` (`person_id`,`complaint_id`,`role`),
  KEY `idx_cpr_case` (`complaint_id`),
  KEY `idx_cpr_role` (`role`),
  CONSTRAINT `fk_cpr_case` FOREIGN KEY (`complaint_id`) REFERENCES `complaints` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cpr_person` FOREIGN KEY (`person_id`) REFERENCES `case_persons` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `case_persons`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `case_persons` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `full_name` varchar(160) NOT NULL,
  `normalized` varchar(160) NOT NULL,
  `contact_no` varchar(40) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `birthdate` date DEFAULT NULL,
  `sex` enum('Male','Female','Prefer not to say') DEFAULT NULL,
  `civil_status` enum('Single','Married','Widowed','Separated') DEFAULT NULL,
  `occupation` varchar(120) DEFAULT NULL,
  `remarks` text DEFAULT NULL,
  `barangay_id` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `updated_by` int(11) DEFAULT NULL,
  `is_archived` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_person` (`normalized`,`barangay_id`),
  KEY `fk_person_user` (`user_id`),
  KEY `fk_person_editor` (`updated_by`),
  KEY `fk_person_brgy` (`barangay_id`),
  KEY `idx_person_name` (`normalized`),
  KEY `idx_person_archived` (`is_archived`),
  CONSTRAINT `fk_person_brgy` FOREIGN KEY (`barangay_id`) REFERENCES `barangays` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_person_editor` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_person_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `categories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(80) NOT NULL,
  `full_name` varchar(160) NOT NULL,
  `department` varchar(160) NOT NULL,
  `description` text DEFAULT NULL,
  `is_confidential` tinyint(1) NOT NULL DEFAULT 0,
  `always_high` tinyint(1) NOT NULL DEFAULT 0,
  `auto_low` tinyint(1) NOT NULL DEFAULT 0,
  `allows_high` tinyint(1) NOT NULL DEFAULT 1,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `archive_note` varchar(255) DEFAULT NULL,
  `archived_by` int(11) DEFAULT NULL,
  `archived_at` datetime DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `category_keywords`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `category_keywords` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `category_id` int(11) NOT NULL,
  `tier` enum('LOW','MEDIUM','HIGH') NOT NULL,
  `keyword` varchar(120) NOT NULL,
  `language` enum('en','tl','taglish') NOT NULL DEFAULT 'en',
  `is_subject` tinyint(1) NOT NULL DEFAULT 0,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `archive_note` varchar(255) DEFAULT NULL,
  `archived_by` int(11) DEFAULT NULL,
  `archived_at` datetime DEFAULT NULL,
  `added_by` int(11) DEFAULT NULL,
  `approved_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_kw` (`category_id`,`tier`,`keyword`),
  KEY `fk_kw_added` (`added_by`),
  KEY `fk_kw_approved` (`approved_by`),
  KEY `idx_kw_cat` (`category_id`),
  KEY `idx_kw_active` (`active`),
  CONSTRAINT `fk_kw_added` FOREIGN KEY (`added_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_kw_approved` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_kw_cat` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=714 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `category_request_comments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `category_request_comments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `request_id` int(11) NOT NULL,
  `author_id` int(11) NOT NULL,
  `barangay_id` int(11) DEFAULT NULL,
  `body` text NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_crc_by` (`author_id`),
  KEY `fk_crc_brgy` (`barangay_id`),
  KEY `idx_crc_req` (`request_id`,`created_at`),
  CONSTRAINT `fk_crc_brgy` FOREIGN KEY (`barangay_id`) REFERENCES `barangays` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_crc_by` FOREIGN KEY (`author_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_crc_req` FOREIGN KEY (`request_id`) REFERENCES `category_requests` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `category_request_keywords`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `category_request_keywords` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `request_id` int(11) NOT NULL,
  `tier` enum('LOW','MEDIUM','HIGH') NOT NULL,
  `keyword` varchar(120) NOT NULL,
  `language` enum('en','tl','taglish') NOT NULL DEFAULT 'tl',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_crk` (`request_id`,`tier`,`keyword`),
  KEY `idx_crk_req` (`request_id`),
  CONSTRAINT `fk_crk_req` FOREIGN KEY (`request_id`) REFERENCES `category_requests` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `category_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `category_requests` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(80) NOT NULL,
  `department` varchar(160) NOT NULL,
  `reason` text NOT NULL,
  `is_confidential` tinyint(1) NOT NULL DEFAULT 0,
  `always_high` tinyint(1) NOT NULL DEFAULT 0,
  `auto_low` tinyint(1) NOT NULL DEFAULT 0,
  `allows_high` tinyint(1) NOT NULL DEFAULT 1,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `requested_by` int(11) NOT NULL,
  `barangay_id` int(11) DEFAULT NULL,
  `reviewed_by` int(11) DEFAULT NULL,
  `review_note` varchar(255) DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `created_category_id` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `is_archived` tinyint(1) NOT NULL DEFAULT 0,
  `archive_note` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_cr_by` (`requested_by`),
  KEY `fk_cr_brgy` (`barangay_id`),
  KEY `fk_cr_rev` (`reviewed_by`),
  KEY `fk_cr_cat` (`created_category_id`),
  KEY `idx_cr_status` (`status`,`created_at`),
  CONSTRAINT `fk_cr_brgy` FOREIGN KEY (`barangay_id`) REFERENCES `barangays` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_cr_by` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cr_cat` FOREIGN KEY (`created_category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_cr_rev` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cities`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `cities` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(120) NOT NULL,
  `province` varchar(120) NOT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `complaint_categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `complaint_categories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `complaint_id` int(11) NOT NULL,
  `category_id` int(11) NOT NULL,
  `is_primary` tinyint(1) NOT NULL DEFAULT 0,
  `source` enum('keyword','ai','staff') NOT NULL DEFAULT 'staff',
  `confidence` decimal(4,3) DEFAULT NULL,
  `added_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cc` (`complaint_id`,`category_id`),
  KEY `fk_cc_by` (`added_by`),
  KEY `idx_cc_cat` (`category_id`),
  KEY `idx_cc_primary` (`complaint_id`,`is_primary`),
  CONSTRAINT `fk_cc_by` FOREIGN KEY (`added_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_cc_cat` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cc_cp` FOREIGN KEY (`complaint_id`) REFERENCES `complaints` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=544 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `complaint_evidence`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `complaint_evidence` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `complaint_id` int(11) NOT NULL,
  `update_id` int(11) DEFAULT NULL,
  `file_path` varchar(255) NOT NULL,
  `file_name` varchar(160) DEFAULT NULL,
  `mime_type` varchar(80) DEFAULT NULL,
  `file_size` int(11) DEFAULT 0,
  `capture_type` enum('upload','camera') NOT NULL DEFAULT 'upload',
  `visible_to_resident` tinyint(1) NOT NULL DEFAULT 1,
  `uploaded_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_ev_by` (`uploaded_by`),
  KEY `idx_ev_cp` (`complaint_id`),
  KEY `idx_ev_update` (`update_id`),
  CONSTRAINT `fk_ev_by` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_ev_cp` FOREIGN KEY (`complaint_id`) REFERENCES `complaints` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `complaint_updates`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `complaint_updates` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `complaint_id` int(11) NOT NULL,
  `actor_id` int(11) DEFAULT NULL,
  `action` enum('filed','assigned','status_change','note','schedule','reschedule','forward','resolve','dismiss','reject','close','recategorize','evidence','iir','idl','phase_change','validate','proceed','monitor','dispose','withdraw_request','withdraw_decision','intervene','reschedule_request','approve','reopen','archive_sweep','raise','undo','redo','complete','edit') NOT NULL,
  `from_status` varchar(64) DEFAULT NULL,
  `to_status` varchar(64) DEFAULT NULL,
  `headline` varchar(255) DEFAULT NULL,
  `note` text DEFAULT NULL,
  `internal_note` text DEFAULT NULL,
  `ref_type` enum('iir','idl','evidence','appointment','proceeding_sheet') DEFAULT NULL,
  `ref_id` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_cu_actor` (`actor_id`),
  KEY `idx_cu_cp` (`complaint_id`,`created_at`),
  KEY `idx_cu_ref` (`ref_type`,`ref_id`),
  CONSTRAINT `fk_cu_actor` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_cu_cp` FOREIGN KEY (`complaint_id`) REFERENCES `complaints` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=789 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `complaints`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `complaints` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `tracking_no` varchar(40) NOT NULL,
  `barangay_id` int(11) NOT NULL,
  `complainant_id` int(11) DEFAULT NULL,
  `assigned_to` int(11) DEFAULT NULL,
  `category_id` int(11) DEFAULT NULL,
  `narration` text NOT NULL,
  `incident_location` varchar(255) DEFAULT NULL,
  `incident_date` date DEFAULT NULL,
  `incident_time` time DEFAULT NULL,
  `respondent_name` varchar(160) DEFAULT NULL,
  `is_anonymous` tinyint(1) NOT NULL DEFAULT 0,
  `is_confidential` tinyint(1) NOT NULL DEFAULT 0,
  `is_private` tinyint(1) NOT NULL DEFAULT 0,
  `privacy_set_by` int(11) DEFAULT NULL,
  `privacy_note` varchar(255) DEFAULT NULL,
  `severity` enum('LOW','MEDIUM','HIGH') NOT NULL DEFAULT 'LOW',
  `priority` tinyint(4) NOT NULL DEFAULT 3,
  `confidence` tinyint(4) NOT NULL DEFAULT 0,
  `matched_keywords` text DEFAULT NULL,
  `vawc_override` tinyint(1) NOT NULL DEFAULT 0,
  `is_uncategorized` tinyint(1) NOT NULL DEFAULT 0,
  `phase` enum('Pending','Under Review','Intervention','Validated','Scheduling','Proceedings','Monitoring','Withdrawal','Approving','Disposed','Archived') NOT NULL DEFAULT 'Pending',
  `sub_status` varchar(30) DEFAULT NULL,
  `stage_entered_at` datetime DEFAULT NULL,
  `disposition_type` enum('Resolve','Escalate','Discard') DEFAULT NULL,
  `pending_verdict` enum('Resolved','Escalated','Dismissed','Discarded') DEFAULT NULL,
  `disposed_at` datetime DEFAULT NULL,
  `reopen_count` int(11) NOT NULL DEFAULT 0,
  `archived_at` datetime DEFAULT NULL,
  `withdrawal_requested` tinyint(1) NOT NULL DEFAULT 0,
  `withdrawal_note` varchar(400) DEFAULT NULL,
  `withdrawal_at` datetime DEFAULT NULL,
  `auto_category_id` int(11) DEFAULT NULL,
  `ai_category_id` int(11) DEFAULT NULL,
  `ai_confidence` decimal(4,3) DEFAULT NULL,
  `ai_rationale` varchar(400) DEFAULT NULL,
  `ai_model` varchar(60) DEFAULT NULL,
  `ai_at` datetime DEFAULT NULL,
  `ai_status` enum('none','suggested','accepted','overridden','skipped','failed') NOT NULL DEFAULT 'none',
  `recategorized_by` int(11) DEFAULT NULL,
  `recategorized_at` datetime DEFAULT NULL,
  `source` enum('online','walk-in','hotline','radio','referral') NOT NULL DEFAULT 'online',
  `case_type` enum('complaint','incident') NOT NULL DEFAULT 'complaint',
  `status` enum('Pending','Responded','Ongoing','Scheduled','Request','Withdrawn','Returned','Rejected','Cancelled','Raised','Forwarded','Resolved','Discarded','Dismissed','Escalated','Terminated','Closed','Invalid') NOT NULL DEFAULT 'Pending',
  `is_restricted` tinyint(1) NOT NULL DEFAULT 0,
  `previous_status` varchar(30) DEFAULT NULL,
  `raised_by` int(11) DEFAULT NULL,
  `raise_note` text DEFAULT NULL,
  `raised_at` datetime DEFAULT NULL,
  `needs_client_action` tinyint(1) NOT NULL DEFAULT 0,
  `client_action_note` varchar(255) DEFAULT NULL,
  `forwarded_agency` varchar(160) DEFAULT NULL,
  `resolution_note` text DEFAULT NULL,
  `closed_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `tracking_no` (`tracking_no`),
  KEY `fk_cp_staff` (`assigned_to`),
  KEY `fk_cp_auto` (`auto_category_id`),
  KEY `fk_cp_ai` (`ai_category_id`),
  KEY `fk_cp_recat` (`recategorized_by`),
  KEY `fk_cp_raised` (`raised_by`),
  KEY `fk_cp_privacy` (`privacy_set_by`),
  KEY `idx_cp_brgy_status` (`barangay_id`,`status`),
  KEY `idx_cp_client` (`complainant_id`),
  KEY `idx_cp_cat` (`category_id`),
  KEY `idx_cp_phase` (`phase`,`sub_status`),
  KEY `idx_cp_withdrawal` (`withdrawal_requested`),
  KEY `idx_cp_priority` (`priority`,`created_at`),
  KEY `idx_cp_conf` (`is_confidential`),
  KEY `idx_cp_restricted` (`is_restricted`),
  KEY `idx_cp_private` (`is_private`,`assigned_to`),
  KEY `idx_cp_stage_entered` (`phase`,`stage_entered_at`),
  CONSTRAINT `fk_cp_ai` FOREIGN KEY (`ai_category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_cp_auto` FOREIGN KEY (`auto_category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_cp_brgy` FOREIGN KEY (`barangay_id`) REFERENCES `barangays` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cp_cat` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_cp_client` FOREIGN KEY (`complainant_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_cp_privacy` FOREIGN KEY (`privacy_set_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_cp_raised` FOREIGN KEY (`raised_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_cp_recat` FOREIGN KEY (`recategorized_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_cp_staff` FOREIGN KEY (`assigned_to`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=270 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `confidentiality_request_comments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `confidentiality_request_comments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `request_id` int(11) NOT NULL,
  `author_id` int(11) NOT NULL,
  `barangay_id` int(11) DEFAULT NULL,
  `body` text NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_confc_by` (`author_id`),
  KEY `fk_confc_brgy` (`barangay_id`),
  KEY `idx_crc_req` (`request_id`,`created_at`),
  CONSTRAINT `fk_confc_brgy` FOREIGN KEY (`barangay_id`) REFERENCES `barangays` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_confc_by` FOREIGN KEY (`author_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_confc_req` FOREIGN KEY (`request_id`) REFERENCES `confidentiality_requests` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `confidentiality_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `confidentiality_requests` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `category_id` int(11) NOT NULL,
  `direction` enum('make','remove') NOT NULL DEFAULT 'make',
  `reason` text NOT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `requested_by` int(11) NOT NULL,
  `barangay_id` int(11) DEFAULT NULL,
  `reviewed_by` int(11) DEFAULT NULL,
  `review_note` varchar(255) DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `is_archived` tinyint(1) NOT NULL DEFAULT 0,
  `archive_note` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_conf_cat` (`category_id`),
  KEY `fk_conf_by` (`requested_by`),
  KEY `fk_conf_brgy` (`barangay_id`),
  KEY `fk_conf_rev` (`reviewed_by`),
  KEY `idx_cr_status` (`status`,`created_at`),
  CONSTRAINT `fk_conf_brgy` FOREIGN KEY (`barangay_id`) REFERENCES `barangays` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_conf_by` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_conf_cat` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_conf_rev` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `configurations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `configurations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `config_group` varchar(60) NOT NULL,
  `config_key` varchar(80) NOT NULL,
  `config_value` text DEFAULT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cfg` (`config_group`,`config_key`),
  KEY `fk_cfg_by` (`updated_by`),
  CONSTRAINT `fk_cfg_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=26 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `email_verifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `email_verifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `code_hash` varchar(255) NOT NULL,
  `purpose` enum('signup','email_change','reset') NOT NULL DEFAULT 'signup',
  `attempts` tinyint(4) NOT NULL DEFAULT 0,
  `sent_count` tinyint(4) NOT NULL DEFAULT 1,
  `expires_at` datetime NOT NULL,
  `consumed_at` datetime DEFAULT NULL,
  `last_sent_at` datetime NOT NULL DEFAULT current_timestamp(),
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_ev_user` (`user_id`,`consumed_at`),
  CONSTRAINT `fk_ev_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `employee_categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `employee_categories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `category_id` int(11) NOT NULL,
  `granted_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ec` (`user_id`,`category_id`),
  KEY `fk_ec_cat` (`category_id`),
  KEY `fk_ec_by` (`granted_by`),
  CONSTRAINT `fk_ec_by` FOREIGN KEY (`granted_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_ec_cat` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ec_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=48 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `form_attachments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `form_attachments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `form_type` enum('IDL','IIR') NOT NULL,
  `form_id` int(11) NOT NULL,
  `file_path` varchar(255) NOT NULL,
  `file_name` varchar(160) DEFAULT NULL,
  `capture_type` enum('upload','camera') NOT NULL DEFAULT 'upload',
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_fa` (`form_type`,`form_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `form_library`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `form_library` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `barangay_id` int(11) DEFAULT NULL,
  `title` varchar(160) NOT NULL,
  `form_type` enum('Intake','Mediation','Conciliation','Escalation','Resolution') NOT NULL DEFAULT 'Intake',
  `description` text DEFAULT NULL,
  `file_path` varchar(255) DEFAULT NULL,
  `version` varchar(20) DEFAULT '1.0',
  `is_archived` tinyint(1) NOT NULL DEFAULT 0,
  `archive_note` varchar(255) DEFAULT NULL,
  `archived_by` int(11) DEFAULT NULL,
  `archived_at` datetime DEFAULT NULL,
  `published_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_fl_brgy` (`barangay_id`),
  KEY `fk_fl_by` (`published_by`),
  CONSTRAINT `fk_fl_brgy` FOREIGN KEY (`barangay_id`) REFERENCES `barangays` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_fl_by` FOREIGN KEY (`published_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `form_proposal_comments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `form_proposal_comments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `proposal_id` int(11) NOT NULL,
  `author_id` int(11) NOT NULL,
  `barangay_id` int(11) DEFAULT NULL,
  `body` text NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_fpc_by` (`author_id`),
  KEY `fk_fpc_brgy` (`barangay_id`),
  KEY `idx_fpc_prop` (`proposal_id`,`created_at`),
  CONSTRAINT `fk_fpc_brgy` FOREIGN KEY (`barangay_id`) REFERENCES `barangays` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_fpc_by` FOREIGN KEY (`author_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_fpc_prop` FOREIGN KEY (`proposal_id`) REFERENCES `form_proposals` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `form_proposals`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `form_proposals` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(180) NOT NULL,
  `form_type` enum('Intake','Mediation','Conciliation','Escalation','Resolution') NOT NULL DEFAULT 'Intake',
  `description` text DEFAULT NULL,
  `file_path` varchar(255) DEFAULT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `proposed_by` int(11) NOT NULL,
  `barangay_id` int(11) DEFAULT NULL,
  `reviewed_by` int(11) DEFAULT NULL,
  `review_note` varchar(255) DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `is_archived` tinyint(1) NOT NULL DEFAULT 0,
  `archive_note` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_fp_by` (`proposed_by`),
  KEY `fk_fp_brgy` (`barangay_id`),
  KEY `fk_fp_rev` (`reviewed_by`),
  KEY `idx_fp_type` (`form_type`,`status`),
  CONSTRAINT `fk_fp_brgy` FOREIGN KEY (`barangay_id`) REFERENCES `barangays` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_fp_by` FOREIGN KEY (`proposed_by`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_fp_rev` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `idl_records`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `idl_records` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `complaint_id` int(11) DEFAULT NULL,
  `barangay_id` int(11) NOT NULL,
  `channel` enum('Walk-in','Phone','Radio','Online','Referral','Patrol') NOT NULL,
  `category_id` int(11) DEFAULT NULL,
  `incident_date` date NOT NULL,
  `incident_time` time NOT NULL,
  `reporting_person` varchar(160) DEFAULT NULL,
  `contact_no` varchar(40) DEFAULT NULL,
  `incident_location` varchar(255) DEFAULT NULL,
  `involved_person` varchar(255) DEFAULT NULL,
  `narrative` text NOT NULL,
  `immediate_action` text DEFAULT NULL,
  `responders` varchar(255) DEFAULT NULL,
  `starting_status` varchar(64) DEFAULT NULL,
  `logged_by` int(11) NOT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_idl_cp` (`complaint_id`),
  KEY `fk_idl_brgy` (`barangay_id`),
  KEY `fk_idl_cat` (`category_id`),
  KEY `fk_idl_by` (`logged_by`),
  CONSTRAINT `fk_idl_brgy` FOREIGN KEY (`barangay_id`) REFERENCES `barangays` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_idl_by` FOREIGN KEY (`logged_by`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_idl_cat` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_idl_cp` FOREIGN KEY (`complaint_id`) REFERENCES `complaints` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `iir_records`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `iir_records` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `complaint_id` int(11) NOT NULL,
  `appointment_id` int(11) DEFAULT NULL,
  `proceeding_type` enum('Investigation','Respondent Interview','Inspection','Mediation','Conciliation','Arbitration','Hearing') NOT NULL DEFAULT 'Mediation',
  `date_conducted` date NOT NULL,
  `place_conducted` varchar(255) DEFAULT NULL,
  `complainant_side` text DEFAULT NULL,
  `respondent_side` text DEFAULT NULL,
  `witnesses` text DEFAULT NULL,
  `statements` text DEFAULT NULL,
  `findings` text DEFAULT NULL,
  `recommendation` text DEFAULT NULL,
  `prepared_by` varchar(160) DEFAULT NULL,
  `attested_by` varchar(160) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_iir_cp` (`complaint_id`),
  KEY `fk_iir_appt` (`appointment_id`),
  KEY `fk_iir_by` (`created_by`),
  CONSTRAINT `fk_iir_appt` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_iir_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_iir_cp` FOREIGN KEY (`complaint_id`) REFERENCES `complaints` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `keyword_suggestion_comments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `keyword_suggestion_comments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `suggestion_id` int(11) NOT NULL,
  `author_id` int(11) NOT NULL,
  `barangay_id` int(11) DEFAULT NULL,
  `body` text NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_ksc_by` (`author_id`),
  KEY `fk_ksc_brgy` (`barangay_id`),
  KEY `idx_ksc_sug` (`suggestion_id`,`created_at`),
  CONSTRAINT `fk_ksc_brgy` FOREIGN KEY (`barangay_id`) REFERENCES `barangays` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_ksc_by` FOREIGN KEY (`author_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ksc_sug` FOREIGN KEY (`suggestion_id`) REFERENCES `keyword_suggestions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `keyword_suggestions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `keyword_suggestions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `category_id` int(11) NOT NULL,
  `tier` enum('LOW','MEDIUM','HIGH') NOT NULL,
  `keyword` varchar(120) NOT NULL,
  `language` enum('en','tl','taglish') NOT NULL DEFAULT 'en',
  `rationale` text DEFAULT NULL,
  `suggested_by` int(11) NOT NULL,
  `barangay_id` int(11) DEFAULT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `reviewed_by` int(11) DEFAULT NULL,
  `review_note` varchar(255) DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `is_archived` tinyint(1) NOT NULL DEFAULT 0,
  `archive_note` varchar(255) DEFAULT NULL,
  `archived_by` int(11) DEFAULT NULL,
  `archived_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_ks_cat` (`category_id`),
  KEY `fk_ks_by` (`suggested_by`),
  KEY `fk_ks_brgy` (`barangay_id`),
  KEY `fk_ks_rev` (`reviewed_by`),
  KEY `idx_ks_status` (`status`),
  CONSTRAINT `fk_ks_brgy` FOREIGN KEY (`barangay_id`) REFERENCES `barangays` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_ks_by` FOREIGN KEY (`suggested_by`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ks_cat` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ks_rev` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `mail_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `mail_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `to_email` varchar(160) NOT NULL,
  `subject` varchar(200) NOT NULL,
  `body` text DEFAULT NULL,
  `status` enum('sent','failed','suppressed') NOT NULL DEFAULT 'sent',
  `error` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_mail_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `notifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `complaint_id` int(11) DEFAULT NULL,
  `type` enum('status','appointment','note','system','bulletin','approval','withdrawal','reschedule','assignment') NOT NULL DEFAULT 'status',
  `title` varchar(160) NOT NULL,
  `body` text DEFAULT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `read_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_nt_cp` (`complaint_id`),
  KEY `idx_nt_user` (`user_id`,`is_read`,`created_at`),
  CONSTRAINT `fk_nt_cp` FOREIGN KEY (`complaint_id`) REFERENCES `complaints` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_nt_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `permissions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `role` enum('client','employee','admin','superadmin') NOT NULL,
  `page_key` varchar(80) NOT NULL,
  `can_view` tinyint(1) NOT NULL DEFAULT 0,
  `can_create` tinyint(1) NOT NULL DEFAULT 0,
  `can_edit` tinyint(1) NOT NULL DEFAULT 0,
  `can_delete` tinyint(1) NOT NULL DEFAULT 0,
  `is_default` tinyint(1) NOT NULL DEFAULT 1,
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_perm` (`role`,`page_key`)
) ENGINE=InnoDB AUTO_INCREMENT=64 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `proceeding_sheets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `proceeding_sheets` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `complaint_id` int(11) NOT NULL,
  `appointment_id` int(11) DEFAULT NULL,
  `proceeding_type` enum('Investigation','Respondent Interview','Inspection','Mediation','Conciliation','Arbitration','Hearing') NOT NULL DEFAULT 'Mediation',
  `scheduled_date` date NOT NULL,
  `scheduled_time` time DEFAULT NULL,
  `place_of_meeting` varchar(255) DEFAULT NULL,
  `officials` text DEFAULT NULL,
  `complainant_side` text DEFAULT NULL,
  `respondent_side` text DEFAULT NULL,
  `witnesses` text DEFAULT NULL,
  `state_as` enum('For Confirmation','Scheduled') NOT NULL DEFAULT 'For Confirmation',
  `reschedule_reason` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_ps_appt` (`appointment_id`),
  KEY `fk_ps_by` (`created_by`),
  KEY `idx_ps_cp` (`complaint_id`,`created_at`),
  KEY `idx_ps_date` (`scheduled_date`),
  CONSTRAINT `fk_ps_appt` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_ps_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_ps_cp` FOREIGN KEY (`complaint_id`) REFERENCES `complaints` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `report_runs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `report_runs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `barangay_id` int(11) DEFAULT NULL,
  `period_label` varchar(80) NOT NULL,
  `period_type` varchar(20) NOT NULL,
  `date_from` date NOT NULL,
  `date_to` date NOT NULL,
  `record_type` enum('complaint','incident','both') NOT NULL DEFAULT 'both',
  `filters` text DEFAULT NULL,
  `format` enum('screen','pdf','print') NOT NULL DEFAULT 'screen',
  `generated_by` int(11) DEFAULT NULL,
  `generated_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_rr_by` (`generated_by`),
  KEY `idx_rr_when` (`generated_at`),
  KEY `idx_rr_scope` (`barangay_id`,`generated_at`),
  CONSTRAINT `fk_rr_brgy` FOREIGN KEY (`barangay_id`) REFERENCES `barangays` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_rr_by` FOREIGN KEY (`generated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `suggestions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `suggestions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `barangay_id` int(11) NOT NULL,
  `raised_by` int(11) NOT NULL,
  `subject` varchar(200) NOT NULL,
  `body` text NOT NULL,
  `status` enum('Raised','Ongoing','Resolved') NOT NULL DEFAULT 'Raised',
  `response` text DEFAULT NULL,
  `responded_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_sg_brgy` (`barangay_id`),
  KEY `fk_sg_by` (`raised_by`),
  KEY `fk_sg_resp` (`responded_by`),
  CONSTRAINT `fk_sg_brgy` FOREIGN KEY (`barangay_id`) REFERENCES `barangays` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sg_by` FOREIGN KEY (`raised_by`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sg_resp` FOREIGN KEY (`responded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `user_contacts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_contacts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `contact_no` varchar(40) NOT NULL,
  `label` varchar(60) DEFAULT 'Mobile',
  `is_primary` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_contact_user` (`user_id`),
  CONSTRAINT `fk_contact_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `user_ids`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_ids` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `id_type` varchar(80) DEFAULT NULL,
  `file_path` varchar(255) NOT NULL,
  `status` enum('pending','verified','rejected') NOT NULL DEFAULT 'pending',
  `reviewed_by` int(11) DEFAULT NULL,
  `review_note` varchar(255) DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_uid_user` (`user_id`),
  KEY `fk_uid_reviewer` (`reviewed_by`),
  CONSTRAINT `fk_uid_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_uid_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `role` enum('client','employee','admin','superadmin') NOT NULL DEFAULT 'client',
  `barangay_id` int(11) DEFAULT NULL,
  `email` varchar(160) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `password_expires_at` datetime DEFAULT NULL,
  `must_change_password` tinyint(1) NOT NULL DEFAULT 0,
  `first_name` varchar(80) NOT NULL,
  `middle_name` varchar(80) DEFAULT NULL,
  `last_name` varchar(80) NOT NULL,
  `suffix` varchar(20) DEFAULT NULL,
  `birthdate` date DEFAULT NULL,
  `sex` enum('Male','Female','Prefer not to say') DEFAULT NULL,
  `gender` varchar(40) DEFAULT NULL,
  `civil_status` enum('Single','Married','Widowed','Separated') DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `purok` varchar(80) DEFAULT NULL,
  `position` varchar(120) DEFAULT NULL,
  `employment_date` date DEFAULT NULL,
  `employee_no` varchar(40) DEFAULT NULL,
  `id_file_path` varchar(255) DEFAULT NULL,
  `id_status` enum('none','pending','verified','rejected') NOT NULL DEFAULT 'none',
  `email_verified_at` datetime DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `is_archived` tinyint(1) NOT NULL DEFAULT 0,
  `dark_mode` tinyint(1) NOT NULL DEFAULT 0,
  `notify_email` tinyint(1) NOT NULL DEFAULT 1,
  `notify_sms` tinyint(1) NOT NULL DEFAULT 1,
  `last_login_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`),
  UNIQUE KEY `employee_no` (`employee_no`),
  KEY `idx_user_role` (`role`),
  KEY `idx_user_brgy` (`barangay_id`),
  CONSTRAINT `fk_user_brgy` FOREIGN KEY (`barangay_id`) REFERENCES `barangays` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;


SET FOREIGN_KEY_CHECKS = 1;

SELECT '01 · structure imported' AS step,
       (SELECT COUNT(*) FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE()) AS tables_created;
