-- Scoped canonical subject identity keys and historical master aliases.
-- Duplicate resolution is performed by the verified reconciliation runner;
-- this migration only creates the integrity structures.
CREATE TABLE subject_identity_registry (
  program_id INT NOT NULL,
  normalized_code VARCHAR(30) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  normalized_title VARCHAR(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  academic_units DECIMAL(4,1) NOT NULL,
  canonical_subject_id INT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (program_id,normalized_code,normalized_title,academic_units),
  KEY idx_subject_identity_registry_subject (canonical_subject_id),
  CONSTRAINT fk_subject_identity_registry_program FOREIGN KEY (program_id) REFERENCES programs(program_id) ON DELETE RESTRICT,
  CONSTRAINT fk_subject_identity_registry_subject FOREIGN KEY (canonical_subject_id) REFERENCES subjects(subject_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE subject_master_aliases (
  alias_subject_id INT NOT NULL,
  canonical_subject_id INT NOT NULL,
  program_id INT NOT NULL,
  normalized_code VARCHAR(30) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  normalized_title VARCHAR(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  academic_units DECIMAL(4,1) NOT NULL,
  reason VARCHAR(255) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (alias_subject_id),
  KEY idx_subject_master_alias_canonical (canonical_subject_id),
  CONSTRAINT fk_subject_master_alias_source FOREIGN KEY (alias_subject_id) REFERENCES subjects(subject_id) ON DELETE RESTRICT,
  CONSTRAINT fk_subject_master_alias_canonical FOREIGN KEY (canonical_subject_id) REFERENCES subjects(subject_id) ON DELETE RESTRICT,
  CONSTRAINT fk_subject_master_alias_program FOREIGN KEY (program_id) REFERENCES programs(program_id) ON DELETE RESTRICT,
  CONSTRAINT chk_subject_master_alias_distinct CHECK (alias_subject_id<>canonical_subject_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_versions(version) VALUES (40);
