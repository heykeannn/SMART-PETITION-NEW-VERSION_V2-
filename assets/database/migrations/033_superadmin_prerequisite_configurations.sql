-- 033: Explicit Super Admin prerequisite saves, with append-only versions.
-- Requires 030/031 and 032. Does not promote or rewrite legacy 029/030 reviews.
-- Test on a verified restore first; production requires deployment authorization.
CREATE TABLE program_subject_prerequisite_configurations (
  configuration_id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  program_subject_identity_id BIGINT NOT NULL,
  configured_by INT NOT NULL,
  has_prerequisites TINYINT(1) NOT NULL,
  source_reference VARCHAR(255) NULL,
  identity_snapshot JSON NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_prerequisite_configuration_current (program_subject_identity_id,configuration_id),
  CONSTRAINT fk_prerequisite_configuration_identity FOREIGN KEY (program_subject_identity_id) REFERENCES program_subject_identities(program_subject_identity_id) ON DELETE RESTRICT,
  CONSTRAINT fk_prerequisite_configuration_actor FOREIGN KEY (configured_by) REFERENCES employees(employee_id) ON DELETE RESTRICT,
  CONSTRAINT chk_prerequisite_configuration_answer CHECK (has_prerequisites IN (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE program_subject_prerequisite_configuration_edges (
  configuration_id BIGINT NOT NULL,
  prerequisite_identity_id BIGINT NOT NULL,
  PRIMARY KEY (configuration_id,prerequisite_identity_id),
  KEY idx_prerequisite_configuration_edge_identity (prerequisite_identity_id),
  CONSTRAINT fk_prerequisite_configuration_edge_version FOREIGN KEY (configuration_id) REFERENCES program_subject_prerequisite_configurations(configuration_id) ON DELETE RESTRICT,
  CONSTRAINT fk_prerequisite_configuration_edge_identity FOREIGN KEY (prerequisite_identity_id) REFERENCES program_subject_identities(program_subject_identity_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE petitions
  ADD COLUMN prerequisite_configuration_id BIGINT NULL,
  ADD KEY idx_petition_prerequisite_configuration (prerequisite_configuration_id),
  ADD CONSTRAINT fk_petition_prerequisite_configuration FOREIGN KEY (prerequisite_configuration_id) REFERENCES program_subject_prerequisite_configurations(configuration_id) ON DELETE RESTRICT;

-- A standalone offering must not require a second legacy subject_offerings row.
-- Preserve legacy groups and enforce the exact identity, subject and term for new ones.
ALTER TABLE program_subject_identities
  ADD UNIQUE KEY uq_program_subject_identity_subject (program_subject_identity_id,subject_id);
ALTER TABLE petition_groups
  DROP FOREIGN KEY petition_groups_ibfk_1,
  ADD CONSTRAINT fk_petition_group_catalog_subject FOREIGN KEY (subject_id) REFERENCES subjects(subject_id) ON DELETE RESTRICT,
  ADD CONSTRAINT fk_petition_group_term FOREIGN KEY (semester_id) REFERENCES semesters(semester_id) ON DELETE RESTRICT,
  ADD CONSTRAINT fk_petition_group_exact_subject FOREIGN KEY (program_subject_identity_id,subject_id) REFERENCES program_subject_identities(program_subject_identity_id,subject_id) ON DELETE RESTRICT,
  ADD CONSTRAINT fk_petition_group_exact_offering FOREIGN KEY (program_subject_identity_id,semester_id) REFERENCES program_subject_identity_offerings(program_subject_identity_id,semester_id) ON DELETE RESTRICT;

INSERT IGNORE INTO schema_versions(version) VALUES (33);
