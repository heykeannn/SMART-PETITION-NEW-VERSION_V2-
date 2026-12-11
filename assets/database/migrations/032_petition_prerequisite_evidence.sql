-- 032: Link preliminary prerequisite evidence to its pending petition.
-- Apply only to a verified isolated schema for testing, or through an
-- authorized deployment after a fresh backup and restore check.
CREATE TABLE IF NOT EXISTS petition_prerequisite_evidence (
  petition_id INT NOT NULL,
  proof_id BIGINT NOT NULL,
  program_subject_identity_id BIGINT NULL,
  curriculum_subject_id INT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (petition_id,proof_id),
  KEY idx_petition_prerequisite_proof (proof_id),
  KEY idx_petition_prerequisite_identity (program_subject_identity_id),
  KEY idx_petition_prerequisite_curriculum_subject (curriculum_subject_id),
  CONSTRAINT fk_petition_prerequisite_petition FOREIGN KEY (petition_id) REFERENCES petitions(petition_id) ON DELETE RESTRICT,
  CONSTRAINT fk_petition_prerequisite_proof FOREIGN KEY (proof_id) REFERENCES academic_proofs(proof_id) ON DELETE RESTRICT,
  CONSTRAINT fk_petition_prerequisite_identity FOREIGN KEY (program_subject_identity_id) REFERENCES program_subject_identities(program_subject_identity_id) ON DELETE RESTRICT,
  CONSTRAINT fk_petition_prerequisite_curriculum_subject FOREIGN KEY (curriculum_subject_id) REFERENCES curriculum_subjects(curriculum_subject_id) ON DELETE RESTRICT,
  CONSTRAINT chk_petition_prerequisite_exact_identity CHECK ((program_subject_identity_id IS NOT NULL) <> (curriculum_subject_id IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS petition_document_ocr_claims (
  document_id INT NOT NULL,
  extracted_json JSON NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (document_id),
  CONSTRAINT fk_petition_document_ocr_claim_document FOREIGN KEY (document_id) REFERENCES petition_documents(document_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_versions (version) VALUES (32);
