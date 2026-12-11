-- 028: record the reviewed subject scope of curriculum-level academic notes.
-- Additive only. Existing notes remain UNREVIEWED and continue to block student
-- eligibility until an explicitly configured academic verifier reviews scope.

ALTER TABLE curriculum_academic_notes
  ADD COLUMN applicability_status ENUM('UNREVIEWED','GLOBAL','SUBJECTS','RESOLVED','INFORMATIONAL') NOT NULL DEFAULT 'UNREVIEWED' AFTER review_status,
  ADD COLUMN scope_source_reference VARCHAR(255) NULL AFTER source_reference,
  ADD COLUMN scope_reviewed_by INT NULL AFTER reviewed_by,
  ADD COLUMN scope_reviewed_at DATETIME NULL AFTER reviewed_at,
  ADD KEY idx_curriculum_note_applicability (curriculum_id,applicability_status),
  ADD UNIQUE KEY uq_curriculum_academic_note_scope (note_id,curriculum_id),
  ADD CONSTRAINT fk_curriculum_note_scope_reviewer FOREIGN KEY (scope_reviewed_by) REFERENCES employees(employee_id) ON DELETE RESTRICT;

ALTER TABLE curriculum_subjects
  ADD UNIQUE KEY uq_curriculum_subject_id_curriculum (curriculum_subject_id,curriculum_id);

CREATE TABLE curriculum_academic_note_subjects (
  note_id BIGINT NOT NULL,
  curriculum_id INT NOT NULL,
  curriculum_subject_id INT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (note_id,curriculum_subject_id),
  KEY idx_academic_note_subject (curriculum_id,curriculum_subject_id),
  CONSTRAINT fk_academic_note_subject_note FOREIGN KEY (note_id,curriculum_id) REFERENCES curriculum_academic_notes(note_id,curriculum_id) ON DELETE RESTRICT,
  CONSTRAINT fk_academic_note_subject_identity FOREIGN KEY (curriculum_subject_id,curriculum_id) REFERENCES curriculum_subjects(curriculum_subject_id,curriculum_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_versions (version) VALUES (28);
