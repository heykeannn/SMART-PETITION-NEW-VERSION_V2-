-- NULL means Accounting has not assigned a rate; 0.00 is an explicitly configured rate.
-- Every existing numeric rate and department relationship is preserved.
ALTER TABLE faculty_profiles MODIFY hourly_rate DECIMAL(12,2) NULL DEFAULT NULL;
-- Keep the same department ID and all existing foreign-key relationships.
UPDATE departments SET department_name='Computer Department' WHERE department_name='Demo Computing Department';
INSERT IGNORE INTO schema_versions (version) VALUES (16);
