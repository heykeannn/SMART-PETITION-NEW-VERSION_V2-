-- 021: Curriculum-specific subject identity definitions.
-- Additive only. Existing subjects, petitions, payments, and approvals remain unchanged.

CREATE TABLE IF NOT EXISTS curriculum_subject_definitions (
  definition_id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  curriculum_id INT NOT NULL,
  curriculum_subject_id INT NOT NULL,
  subject_code VARCHAR(30) NOT NULL,
  subject_title VARCHAR(150) NOT NULL,
  academic_units DECIMAL(4,1) NOT NULL,
  lecture_hours DECIMAL(4,1) NULL,
  laboratory_hours DECIMAL(4,1) NULL,
  source_reference VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_curriculum_subject_definition_curriculum FOREIGN KEY (curriculum_id) REFERENCES curriculums(curriculum_id) ON DELETE RESTRICT,
  CONSTRAINT fk_curriculum_subject_definition_mapping FOREIGN KEY (curriculum_subject_id) REFERENCES curriculum_subjects(curriculum_subject_id) ON DELETE RESTRICT,
  UNIQUE KEY uq_curriculum_subject_definition_mapping (curriculum_subject_id),
  UNIQUE KEY uq_curriculum_subject_definition_code (curriculum_id, subject_code),
  KEY idx_curriculum_subject_definition_identity (curriculum_id, subject_code, subject_title)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE petition_groups
  ADD COLUMN curriculum_subject_id INT NULL,
  ADD KEY idx_petition_groups_curriculum_subject (curriculum_subject_id, semester_id),
  ADD KEY idx_petition_groups_subject_semester (subject_id, semester_id),
  DROP INDEX subject_id,
  ADD UNIQUE KEY uq_petition_group_curriculum_subject_semester (curriculum_subject_id, semester_id),
  ADD CONSTRAINT fk_petition_groups_curriculum_subject FOREIGN KEY (curriculum_subject_id) REFERENCES curriculum_subjects(curriculum_subject_id) ON DELETE RESTRICT;

ALTER TABLE petitions
  ADD COLUMN curriculum_subject_id INT NULL,
  ADD KEY idx_petitions_curriculum_subject (curriculum_subject_id),
  ADD CONSTRAINT fk_petitions_curriculum_subject FOREIGN KEY (curriculum_subject_id) REFERENCES curriculum_subjects(curriculum_subject_id) ON DELETE RESTRICT;

INSERT IGNORE INTO schema_versions (version) VALUES (21);
