-- 020: Persist curriculum-specific prerequisite verification state.
-- Additive only. Apply with tools/migrate_academic_verification.php after review.

ALTER TABLE curriculum_subjects
  ADD COLUMN prerequisite_verification_status ENUM('UNVERIFIED','VERIFIED_NO_PREREQUISITES','VERIFIED_WITH_PREREQUISITES') NOT NULL DEFAULT 'UNVERIFIED',
  ADD COLUMN prerequisite_verified_by INT NULL,
  ADD COLUMN prerequisite_verified_at DATETIME NULL,
  ADD COLUMN prerequisite_source_reference VARCHAR(255) NULL,
  ADD KEY idx_curriculum_subject_prereq_verification (curriculum_id, prerequisite_verification_status),
  ADD CONSTRAINT fk_curriculum_subject_prereq_verified_by FOREIGN KEY (prerequisite_verified_by) REFERENCES employees(employee_id) ON DELETE RESTRICT;

INSERT IGNORE INTO schema_versions (version) VALUES (20);
