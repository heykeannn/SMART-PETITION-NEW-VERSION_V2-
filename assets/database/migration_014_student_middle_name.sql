-- Optional name component; existing identities, enrollments and petitions are unchanged.
ALTER TABLE students ADD COLUMN IF NOT EXISTS middle_name VARCHAR(100) NULL AFTER first_name;
INSERT IGNORE INTO schema_versions (version) VALUES (14);
