-- ============================================================
-- PROJECT: Smart Petitioned Subject Management System (EVSU)
-- TITLE: Student Account Registration
-- MIGRATION ID: 005
-- DATABASE: evsu_petition_system
-- SOURCE FILE: migration_005_student_registration.sql (pre-reorganization)
-- ============================================================
-- PURPOSE:
-- Extends student_otps for registration challenges that precede an account:
-- nullable student_id, registration email, purpose, and a lookup index.
--
-- AFFECTED TABLES:
-- student_otps
--
-- DEPENDENCIES:
-- Canonical schema with student_otps. Apply before deploying student
-- registration and before 006b_student_password_recovery.sql.
--
-- EXECUTION NOTES:
-- Apply once to an existing database. Existing accounts, OTP rows, primary
-- keys, and foreign keys are retained. Re-running fails because the columns
-- already exist. No schema_versions row is written.
-- ============================================================
-- Apply once to the existing application database before deploying student registration.
-- Existing accounts, OTP rows, primary keys and foreign keys are retained.
ALTER TABLE student_otps
    MODIFY student_id INT NULL,
    ADD COLUMN email VARCHAR(254) NULL AFTER student_id,
    ADD COLUMN purpose ENUM('login','registration') NOT NULL DEFAULT 'login' AFTER email,
    ADD INDEX idx_otp_registration_email (email, purpose);
