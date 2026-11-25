-- Phase 3 migration for the canonical schema.sql database.
-- Run once against an existing EVSU database after taking a backup.
ALTER TABLE users MODIFY role ENUM(
    'student','department_head','faculty','superadmin','accounting',
    'campus_director','vpaa','university_president'
) NOT NULL;

CREATE TABLE IF NOT EXISTS faculty_profiles (
    faculty_id INT PRIMARY KEY,
    academic_rank VARCHAR(100) NOT NULL,
    hourly_rate DECIMAL(12,2) NULL DEFAULT NULL,
    external_load_count INT NOT NULL DEFAULT 0,
    FOREIGN KEY (faculty_id) REFERENCES employees(employee_id) ON DELETE CASCADE,
    CHECK (hourly_rate >= 0),
    CHECK (external_load_count >= 0)
) ENGINE=InnoDB;

INSERT INTO schema_versions (version)
SELECT 2 WHERE NOT EXISTS (SELECT 1 FROM schema_versions WHERE version = 2);

-- Optional local demo data is provisioned separately by tools/seed_management_demo.php.
-- Existing version-2 installations must use the version-3 migration runner.
