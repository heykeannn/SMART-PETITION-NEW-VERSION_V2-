-- ============================================================
-- PROJECT: Smart Petitioned Subject Management System (EVSU)
-- TITLE: Petition Group Assessment Repair
-- MIGRATION ID: 008
-- DATABASE: evsu_petition_system
-- SOURCE FILE: migration_008_repair_group_assessments.sql (pre-reorganization)
-- ============================================================
-- PURPOSE:
-- Additive repair for the November 22, 2026 group-assessment gap. Creates the
-- missing table, assignment columns, fee-assessment link, and named foreign
-- keys without replaying migration 007.
--
-- AFFECTED TABLES:
-- petition_groups, group_assessments, fee_assessments, schema_versions
--
-- DEPENDENCIES:
-- MariaDB 10.4+ / MySQL 8.0.16+; faculty_profiles, employees, petition_groups,
-- and fee_assessments. Select the target database and back up first.
--
-- EXECUTION NOTES:
-- Safe to rerun after partial DDL completion. Existing records are not updated
-- or deleted. Records version 8 once, at the end. It deliberately does not add
-- fk_group_assigner.
-- ============================================================
-- MariaDB 10.4+: select the target database before running. BACK UP FIRST.
-- Additive repair only; safe to rerun after partial DDL completion.
-- Does not replay migration 007 or alter any existing business records.
ALTER TABLE petition_groups
 ADD COLUMN IF NOT EXISTS assigned_faculty_id INT NULL,
 ADD COLUMN IF NOT EXISTS assigned_by INT NULL,
 ADD COLUMN IF NOT EXISTS assigned_at DATETIME NULL;
CREATE TABLE IF NOT EXISTS group_assessments (
 group_assessment_id INT AUTO_INCREMENT PRIMARY KEY,
 group_id INT NOT NULL UNIQUE,
 faculty_id INT NOT NULL,
 rate_basis ENUM('hourly','fixed') NOT NULL,
 rate_amount DECIMAL(12,2) NOT NULL,
 teaching_hours DECIMAL(7,2) NOT NULL,
 total_amount DECIMAL(12,2) NOT NULL,
 student_count INT NOT NULL,
 status ENUM('draft','issued') NOT NULL DEFAULT 'draft',
 prepared_by INT NOT NULL, prepared_at DATETIME NOT NULL,
 published_by INT NULL, published_at DATETIME NULL,
 FOREIGN KEY (group_id) REFERENCES petition_groups(group_id),
 FOREIGN KEY (faculty_id) REFERENCES faculty_profiles(faculty_id),
 FOREIGN KEY (prepared_by) REFERENCES employees(employee_id),
 FOREIGN KEY (published_by) REFERENCES employees(employee_id),
 CHECK (rate_amount>0 AND teaching_hours>0 AND total_amount>0 AND student_count>0),
 CHECK (status<>'issued' OR (published_by IS NOT NULL AND published_at IS NOT NULL))
) ENGINE=InnoDB;
ALTER TABLE fee_assessments ADD COLUMN IF NOT EXISTS group_assessment_id INT NULL;

-- MariaDB has no portable ADD CONSTRAINT IF NOT EXISTS for foreign keys.
SET @evsu_repair_sql = IF(EXISTS(
 SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
 WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='petition_groups'
 AND CONSTRAINT_NAME='fk_group_faculty' AND CONSTRAINT_TYPE='FOREIGN KEY'
), 'DO 0', 'ALTER TABLE petition_groups ADD CONSTRAINT fk_group_faculty FOREIGN KEY (assigned_faculty_id) REFERENCES faculty_profiles(faculty_id)');
PREPARE evsu_repair_stmt FROM @evsu_repair_sql;
EXECUTE evsu_repair_stmt;
DEALLOCATE PREPARE evsu_repair_stmt;

SET @evsu_repair_sql = IF(EXISTS(
 SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
 WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='fee_assessments'
 AND CONSTRAINT_NAME='fk_fee_group_assessment' AND CONSTRAINT_TYPE='FOREIGN KEY'
), 'DO 0', 'ALTER TABLE fee_assessments ADD CONSTRAINT fk_fee_group_assessment FOREIGN KEY (group_assessment_id) REFERENCES group_assessments(group_assessment_id)');
PREPARE evsu_repair_stmt FROM @evsu_repair_sql;
EXECUTE evsu_repair_stmt;
DEALLOCATE PREPARE evsu_repair_stmt;

INSERT INTO schema_versions (version)
SELECT 8 WHERE NOT EXISTS (SELECT 1 FROM schema_versions WHERE version=8);
