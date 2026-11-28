-- ============================================================
-- PROJECT: Smart Petitioned Subject Management System (EVSU)
-- TITLE: System Configuration Settings
-- MIGRATION ID: 010
-- DATABASE: evsu_petition_system
-- SOURCE FILE: migration_010_system_settings.sql (pre-reorganization)
-- ============================================================
-- PURPOSE:
-- Creates persistent application settings and seeds the restricted
-- registration policy (require_evsu_email=1).
--
-- AFFECTED TABLES:
-- system_settings, schema_versions
--
-- DEPENDENCIES:
-- users (updated_by foreign key).
--
-- EXECUTION NOTES:
-- Apply once. CREATE TABLE has no IF NOT EXISTS, so a rerun fails after the
-- table exists. Records version 10. No existing record is deleted.
-- ============================================================
-- Persistent application settings. Safe to apply once to an existing installation.
CREATE TABLE system_settings (
 setting_key VARCHAR(100) NOT NULL PRIMARY KEY,
 setting_value VARCHAR(255) NOT NULL,
 updated_by INT NULL,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY (updated_by) REFERENCES users(user_id)
) ENGINE=InnoDB;

-- Enabled preserves the existing restricted registration policy on deployment.
INSERT INTO system_settings (setting_key, setting_value)
VALUES ('require_evsu_email', '1');

INSERT INTO schema_versions (version) VALUES (10);
