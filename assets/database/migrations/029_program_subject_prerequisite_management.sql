-- 029: Curriculum-independent prerequisite review for existing program subjects.
-- Additive only. It does not create or alter subject identities, offerings,
-- curriculum placements, student records, petitions, or approval data.

CREATE TABLE IF NOT EXISTS program_subject_prerequisite_reviews (
  review_id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  program_id INT NOT NULL,
  target_subject_id INT NOT NULL,
  review_status ENUM(
    'UNVERIFIED',
    'PENDING_CONFIRMATION',
    'PROPOSED_WITH_PREREQUISITES',
    'VERIFIED_NO_PREREQUISITES',
    'VERIFIED_WITH_PREREQUISITES'
  ) NOT NULL DEFAULT 'UNVERIFIED',
  source_reference VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_program_subject_prereq_review_program
    FOREIGN KEY (program_id) REFERENCES programs(program_id) ON DELETE RESTRICT,
  CONSTRAINT fk_program_subject_prereq_review_target
    FOREIGN KEY (target_subject_id) REFERENCES subjects(subject_id) ON DELETE RESTRICT,
  UNIQUE KEY uq_program_subject_prereq_review_target (program_id, target_subject_id),
  KEY idx_program_subject_prereq_review_status (program_id, review_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS program_subject_prerequisite_edges (
  edge_id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  review_id BIGINT NOT NULL,
  prerequisite_subject_id INT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_program_subject_prereq_edge_review
    FOREIGN KEY (review_id) REFERENCES program_subject_prerequisite_reviews(review_id) ON DELETE RESTRICT,
  CONSTRAINT fk_program_subject_prereq_edge_subject
    FOREIGN KEY (prerequisite_subject_id) REFERENCES subjects(subject_id) ON DELETE RESTRICT,
  UNIQUE KEY uq_program_subject_prereq_edge (review_id, prerequisite_subject_id),
  KEY idx_program_subject_prereq_edge_subject (prerequisite_subject_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_versions (version) VALUES (29);
