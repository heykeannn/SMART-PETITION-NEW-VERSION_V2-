-- ============================================================
-- PROJECT: Smart Petitioned Subject Management System (EVSU)
-- TITLE: Admin Cancellation and Notifications
-- MIGRATION ID: 012
-- DATABASE: evsu_petition_system
-- SOURCE FILE: migration_012_admin_cancellation_notifications.sql (pre-reorganization)
-- ============================================================
-- PURPOSE:
-- Adds audit details, administrative cancellation records, persistent
-- notifications, and the final five-role approval enum.
--
-- AFFECTED TABLES:
-- audit_logs, petition_administrative_actions, notifications,
-- petition_approvals, schema_versions
--
-- DEPENDENCIES:
-- users, petition_groups, petitions, and canonical baseline definitions.
-- Run through tools/migrate_admin_cancellation_notifications.php.
--
-- EXECUTION NOTES:
-- PRECONDITION: stop for manual review if any historical Super Admin or
-- later-stage approvals exist. Modifies the approval_role enum and records
-- version 12. Existing rows are not deleted.
-- ============================================================
-- Administrative cancellation and persistent notifications.
-- PRECONDITION: stop for manual review if any historical Super Admin/later-stage approvals exist.
ALTER TABLE audit_logs ADD COLUMN IF NOT EXISTS details TEXT NULL AFTER entity_id;
CREATE TABLE IF NOT EXISTS petition_administrative_actions (
 action_id BIGINT AUTO_INCREMENT PRIMARY KEY,
 group_id INT NOT NULL,
 action_type ENUM('cancelled') NOT NULL,
 original_group_status VARCHAR(30) NOT NULL,
 reason VARCHAR(1000) NOT NULL,
 actor_user_id INT NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_group_admin_action (group_id, action_type),
 FOREIGN KEY (group_id) REFERENCES petition_groups(group_id),
 FOREIGN KEY (actor_user_id) REFERENCES users(user_id),
 INDEX idx_admin_action_actor (actor_user_id, created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS notifications (
 notification_id BIGINT AUTO_INCREMENT PRIMARY KEY,
 user_id INT NOT NULL,
 notification_type VARCHAR(50) NOT NULL,
 title VARCHAR(150) NOT NULL,
 message TEXT NOT NULL,
 group_id INT NULL,
 petition_id INT NULL,
 event_key VARCHAR(191) NOT NULL,
 is_read BOOLEAN NOT NULL DEFAULT FALSE,
 read_at DATETIME NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_notification_event (user_id, event_key),
 FOREIGN KEY (user_id) REFERENCES users(user_id),
 FOREIGN KEY (group_id) REFERENCES petition_groups(group_id),
 FOREIGN KEY (petition_id) REFERENCES petitions(petition_id),
 INDEX idx_notification_inbox (user_id, is_read, created_at)
) ENGINE=InnoDB;

ALTER TABLE petition_approvals MODIFY approval_role
 ENUM('department_head','accounting','campus_director','vpaa','university_president') NOT NULL;

INSERT INTO schema_versions (version)
SELECT 12 WHERE NOT EXISTS (SELECT 1 FROM schema_versions WHERE version=12);
