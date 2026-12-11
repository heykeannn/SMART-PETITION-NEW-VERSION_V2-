-- 023: Additive persistence support for reviewed DOCX/PDF curriculum imports.
-- Review and approve this proposal before running it; do not execute against
-- the active database as part of Phase 4 implementation.

ALTER TABLE curriculum_subjects
  ADD COLUMN document_review_status ENUM('EXTRACTED','VERIFIED','REVIEW_REQUIRED') NOT NULL DEFAULT 'REVIEW_REQUIRED',
  ADD COLUMN document_source_reference VARCHAR(255) NULL,
  ADD COLUMN document_reviewed_by INT NULL,
  ADD COLUMN document_reviewed_at DATETIME NULL,
  ADD KEY idx_curriculum_subject_document_review (curriculum_id, document_review_status),
  ADD CONSTRAINT fk_curriculum_subject_document_reviewed_by FOREIGN KEY (document_reviewed_by) REFERENCES employees(employee_id) ON DELETE RESTRICT;

CREATE TABLE IF NOT EXISTS curriculum_document_imports (
  import_id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  curriculum_id INT NOT NULL,
  program_id INT NOT NULL,
  curriculum_identity_sha256 CHAR(64) NOT NULL,
  source_sha256 CHAR(64) NOT NULL,
  source_filename VARCHAR(255) NOT NULL,
  source_format ENUM('docx','pdf') NOT NULL,
  parser_version VARCHAR(40) NOT NULL,
  document_references TEXT NULL,
  imported_by INT NOT NULL,
  imported_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  subject_count INT NOT NULL,
  unit_total DECIMAL(6,1) NOT NULL,
  CONSTRAINT fk_curriculum_document_import_curriculum FOREIGN KEY (curriculum_id) REFERENCES curriculums(curriculum_id) ON DELETE RESTRICT,
  CONSTRAINT fk_curriculum_document_import_program FOREIGN KEY (program_id) REFERENCES programs(program_id) ON DELETE RESTRICT,
  CONSTRAINT fk_curriculum_document_import_user FOREIGN KEY (imported_by) REFERENCES users(user_id) ON DELETE RESTRICT,
  UNIQUE KEY uq_curriculum_document_source_sha256 (source_sha256),
  UNIQUE KEY uq_curriculum_document_identity_sha256 (curriculum_identity_sha256),
  KEY idx_curriculum_document_import_curriculum (curriculum_id, imported_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS curriculum_subject_requirements (
  requirement_id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  curriculum_id INT NOT NULL,
  curriculum_subject_id INT NOT NULL,
  requirement_kind ENUM('special','ambiguous','note') NOT NULL,
  requirement_text TEXT NOT NULL,
  review_status ENUM('REVIEW_REQUIRED','REVIEWED_UNRESOLVED','VERIFIED') NOT NULL DEFAULT 'REVIEW_REQUIRED',
  source_reference VARCHAR(255) NULL,
  reviewed_by INT NULL,
  reviewed_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_curriculum_requirement_curriculum FOREIGN KEY (curriculum_id) REFERENCES curriculums(curriculum_id) ON DELETE RESTRICT,
  CONSTRAINT fk_curriculum_requirement_subject FOREIGN KEY (curriculum_subject_id) REFERENCES curriculum_subjects(curriculum_subject_id) ON DELETE RESTRICT,
  CONSTRAINT fk_curriculum_requirement_reviewed_by FOREIGN KEY (reviewed_by) REFERENCES employees(employee_id) ON DELETE RESTRICT,
  KEY idx_curriculum_requirement_review (curriculum_id, review_status, requirement_kind)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS curriculum_academic_notes (
  note_id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  curriculum_id INT NOT NULL,
  note_text TEXT NOT NULL,
  source_reference VARCHAR(255) NULL,
  review_status ENUM('REVIEW_REQUIRED','VERIFIED') NOT NULL DEFAULT 'REVIEW_REQUIRED',
  reviewed_by INT NULL,
  reviewed_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_curriculum_academic_note_curriculum FOREIGN KEY (curriculum_id) REFERENCES curriculums(curriculum_id) ON DELETE RESTRICT,
  CONSTRAINT fk_curriculum_academic_note_reviewed_by FOREIGN KEY (reviewed_by) REFERENCES employees(employee_id) ON DELETE RESTRICT,
  KEY idx_curriculum_academic_note_review (curriculum_id, review_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_versions (version) VALUES (23);
