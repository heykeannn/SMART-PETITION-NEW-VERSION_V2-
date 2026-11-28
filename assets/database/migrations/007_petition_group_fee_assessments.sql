-- ============================================================
-- PROJECT: Smart Petitioned Subject Management System (EVSU)
-- TITLE: Petition Group Fee Assessments
-- MIGRATION ID: 007
-- DATABASE: evsu_petition_system
-- SOURCE FILE: migration_007_group_assessments.sql (pre-reorganization)
-- ============================================================
-- PURPOSE:
-- Adds instructor-assignment fields to petition groups, creates
-- group_assessments, and links fee_assessments to a group assessment.
--
-- AFFECTED TABLES:
-- petition_groups, group_assessments, fee_assessments
--
-- DEPENDENCIES:
-- faculty_profiles, employees, petition_groups, and fee_assessments.
--
-- EXECUTION NOTES:
-- Additive but NOT idempotent: CREATE TABLE has no IF NOT EXISTS and the
-- named constraints are added unconditionally. Do not replay after 008.
-- No schema_versions row is written. Prefer 008 on installations whose 007
-- state is unknown.
-- ============================================================
-- Incremental additions only. Existing petitions, assessments and payments are retained.
ALTER TABLE petition_groups
 ADD COLUMN IF NOT EXISTS assigned_faculty_id INT NULL,
 ADD COLUMN IF NOT EXISTS assigned_by INT NULL,
 ADD COLUMN IF NOT EXISTS assigned_at DATETIME NULL;
-- Named constraints are installed once by this migration.
ALTER TABLE petition_groups
 ADD CONSTRAINT fk_group_faculty FOREIGN KEY (assigned_faculty_id) REFERENCES faculty_profiles(faculty_id),
 ADD CONSTRAINT fk_group_assigner FOREIGN KEY (assigned_by) REFERENCES employees(employee_id);
CREATE TABLE group_assessments (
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
ALTER TABLE fee_assessments
 ADD COLUMN group_assessment_id INT NULL,
 ADD CONSTRAINT fk_fee_group_assessment FOREIGN KEY (group_assessment_id) REFERENCES group_assessments(group_assessment_id);
