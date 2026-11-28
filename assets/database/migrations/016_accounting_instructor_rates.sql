-- ============================================================
-- PROJECT: Smart Petitioned Subject Management System (EVSU)
-- TITLE: Accounting Instructor Rates
-- MIGRATION ID: 016
-- DATABASE: evsu_petition_system
-- SOURCE FILE: migration_016_accounting_instructor_rates.sql (pre-reorganization)
-- ============================================================
-- PURPOSE:
-- Allows faculty_profiles.hourly_rate to be NULL when Accounting has not
-- configured a rate, and renames the demo department to Computer Department.
--
-- AFFECTED TABLES:
-- faculty_profiles, departments, schema_versions
--
-- DEPENDENCIES:
-- faculty_profiles and departments. Run through
-- tools/migrate_instructor_rates.php with migration credentials and backup.
--
-- EXECUTION NOTES:
-- NULL means not configured; 0.00 remains an explicit rate. Preserves every
-- existing numeric rate, department ID, and foreign-key relationship.
-- Records version 16.
-- ============================================================
-- NULL means Accounting has not assigned a rate; 0.00 is an explicitly configured rate.
-- Every existing numeric rate and department relationship is preserved.
ALTER TABLE faculty_profiles MODIFY hourly_rate DECIMAL(12,2) NULL DEFAULT NULL;
-- Keep the same department ID and all existing foreign-key relationships.
UPDATE departments SET department_name='Computer Department' WHERE department_name='Demo Computing Department';
INSERT IGNORE INTO schema_versions (version) VALUES (16);
