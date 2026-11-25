-- Standardize the administrator role without changing account identity or credentials.
-- The backup rows are retained for audit/reversal if a rollback is ever required.
CREATE TABLE IF NOT EXISTS role_migration_011_backup (
 source_table VARCHAR(64) NOT NULL,
 record_id BIGINT NOT NULL,
 old_role VARCHAR(64) NOT NULL,
 new_role VARCHAR(64) NOT NULL,
 migrated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY (source_table, record_id)
) ENGINE=InnoDB;

INSERT IGNORE INTO role_migration_011_backup (source_table, record_id, old_role, new_role)
SELECT 'users', user_id, 'system_admin', 'superadmin'
FROM users WHERE role = 'system_admin';

INSERT IGNORE INTO role_migration_011_backup (source_table, record_id, old_role, new_role)
SELECT 'petition_approvals', approval_id, 'system_admin', 'superadmin'
FROM petition_approvals WHERE approval_role = 'system_admin';

ALTER TABLE users MODIFY role ENUM(
 'student','department_head','faculty','system_admin','superadmin','accounting',
 'campus_director','vpaa','university_president'
) NOT NULL;

ALTER TABLE petition_approvals MODIFY approval_role ENUM(
 'department_head','system_admin','superadmin','accounting','campus_director','vpaa','university_president'
) NOT NULL;

UPDATE users SET role = 'superadmin' WHERE role = 'system_admin';
UPDATE petition_approvals SET approval_role = 'superadmin' WHERE approval_role = 'system_admin';

ALTER TABLE users MODIFY role ENUM(
 'student','department_head','faculty','superadmin','accounting',
 'campus_director','vpaa','university_president'
) NOT NULL;

ALTER TABLE petition_approvals MODIFY approval_role ENUM(
 'department_head','superadmin','accounting','campus_director','vpaa','university_president'
) NOT NULL;

INSERT INTO schema_versions (version)
SELECT 11 WHERE NOT EXISTS (SELECT 1 FROM schema_versions WHERE version = 11);
