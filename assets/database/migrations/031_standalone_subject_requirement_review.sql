-- 031: Add an explicit, auditable interpretation workflow for preserved
-- subject-specific requirements. Existing rows remain unresolved by default.
ALTER TABLE program_subject_identity_requirements
  ADD COLUMN applicability_status ENUM('UNRESOLVED','PREREQUISITE','SPECIAL','INFORMATIONAL','NOT_APPLICABLE') NOT NULL DEFAULT 'UNRESOLVED' AFTER review_status,
  ADD COLUMN resolved_prerequisite_identity_id BIGINT NULL AFTER applicability_status,
  ADD COLUMN review_source_reference VARCHAR(255) NULL AFTER source_reference,
  ADD COLUMN reviewed_by INT NULL,
  ADD COLUMN reviewed_at DATETIME NULL,
  ADD KEY idx_identity_requirement_resolution (program_subject_identity_id,applicability_status),
  ADD CONSTRAINT fk_identity_requirement_prerequisite FOREIGN KEY (resolved_prerequisite_identity_id) REFERENCES program_subject_identities(program_subject_identity_id) ON DELETE RESTRICT,
  ADD CONSTRAINT fk_identity_requirement_reviewer FOREIGN KEY (reviewed_by) REFERENCES employees(employee_id) ON DELETE RESTRICT;

INSERT IGNORE INTO schema_versions (version) VALUES (31);
