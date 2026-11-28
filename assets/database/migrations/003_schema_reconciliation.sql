-- ============================================================
-- PROJECT: Smart Petitioned Subject Management System (EVSU)
-- TITLE: Schema Reconciliation to Version 3
-- MIGRATION ID: 003
-- DATABASE: evsu_petition_system
-- SOURCE FILE: migration_003_schema_reconciliation.sql (pre-reorganization)
-- ============================================================
-- PURPOSE:
-- Adds users.must_change_password so accounts can be forced to replace an
-- initial or reset password.
--
-- AFFECTED TABLES:
-- users
--
-- DEPENDENCIES:
-- Canonical schema at version 2. Run through tools/migrate_database.php.
--
-- EXECUTION NOTES:
-- Additive and non-destructive. The runner inserts schema version 3 only
-- after the final structure validates. No records are updated or deleted.
-- ============================================================
-- Canonical version 2 -> 3. Run through tools/migrate_database.php after backup.
-- No demo records, password resets, table renames, or record deletion.
ALTER TABLE users ADD COLUMN IF NOT EXISTS must_change_password
    BOOLEAN NOT NULL DEFAULT FALSE AFTER auth_version;

-- The runner records version 3 only after verifying the final structure.
