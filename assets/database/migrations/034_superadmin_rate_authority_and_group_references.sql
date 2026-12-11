-- ============================================================
-- PROJECT: Smart Petitioned Subject Management System (EVSU)
-- TITLE: Super Admin Instructor Rate Authority and Petition Group References
-- MIGRATION ID: 034
-- DATABASE: evsu_petition_system
-- ============================================================
-- PURPOSE:
-- 1. Records an immutable history entry for every instructor hourly-rate change
--    now that the authority moves from Accounting to Super Admin.
-- 2. Adds the monotonic per-year counter used to issue PET-YYYY-NNNN petition
--    group reference numbers under concurrent group creation.
--
-- SAFETY:
-- Additive only. Existing petition_groups.group_id values and all historical
-- reference_no values are preserved. No existing rate, assessment, payment,
-- PAOS document, approval, or file is rewritten.
--
-- EXECUTION:
-- Review and run in an isolated/disposable schema first. The application
-- account needs DDL only for this migration; normal runtime keeps DML only.
-- ============================================================

CREATE TABLE IF NOT EXISTS `instructor_rate_history` (
  `rate_history_id` bigint(20) NOT NULL AUTO_INCREMENT,
  `faculty_id` int(11) NOT NULL,
  `previous_rate` decimal(12,2) DEFAULT NULL,
  `new_rate` decimal(12,2) NOT NULL,
  `actor_user_id` int(11) NOT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`rate_history_id`),
  KEY `idx_rate_history_faculty` (`faculty_id`,`created_at`),
  KEY `idx_rate_history_actor` (`actor_user_id`,`created_at`),
  CONSTRAINT `fk_rate_history_faculty` FOREIGN KEY (`faculty_id`) REFERENCES `faculty_profiles` (`faculty_id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_rate_history_actor` FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`user_id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `petition_group_reference_sequences` (
  `ref_year` smallint(5) unsigned NOT NULL,
  `last_value` int(10) unsigned NOT NULL DEFAULT 0,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`ref_year`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed the counter from any already-issued PET-YYYY-NNNN references so new
-- values can never collide with a historical reference.
INSERT INTO `petition_group_reference_sequences` (`ref_year`, `last_value`)
SELECT CAST(SUBSTRING(`reference_no`, 5, 4) AS UNSIGNED),
       MAX(CAST(SUBSTRING(`reference_no`, 10) AS UNSIGNED))
FROM `petition_groups`
WHERE `reference_no` REGEXP '^PET-[0-9]{4}-[0-9]{4,}$'
GROUP BY CAST(SUBSTRING(`reference_no`, 5, 4) AS UNSIGNED)
ON DUPLICATE KEY UPDATE `last_value` = GREATEST(`last_value`, VALUES(`last_value`));

INSERT IGNORE INTO `schema_versions` (`version`) VALUES (34);
