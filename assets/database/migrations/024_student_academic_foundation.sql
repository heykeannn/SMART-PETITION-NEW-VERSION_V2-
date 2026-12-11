-- Migration 024: explicit student curriculum cohort, verified standing, and
-- canonical petition target periods. Additive and intentionally unbackfilled.
-- Apply only after backup and separate production authorization.

ALTER TABLE student_academic_profiles
  ADD COLUMN admission_academic_year CHAR(9) NULL AFTER curriculum_id,
  ADD COLUMN admission_evidence_proof_id BIGINT NULL AFTER admission_academic_year,
  ADD COLUMN curriculum_assignment_status ENUM('UNVERIFIED','PENDING','VERIFIED','REJECTED') NOT NULL DEFAULT 'UNVERIFIED' AFTER admission_academic_year,
  ADD COLUMN curriculum_assignment_source_reference VARCHAR(255) NULL AFTER curriculum_assignment_status,
  ADD COLUMN curriculum_assignment_verified_by INT NULL AFTER curriculum_assignment_source_reference,
  ADD COLUMN curriculum_assignment_verified_at DATETIME NULL AFTER curriculum_assignment_verified_by,
  ADD COLUMN standing_verification_status ENUM('UNVERIFIED','PENDING','VERIFIED','REJECTED') NOT NULL DEFAULT 'UNVERIFIED',
  ADD COLUMN fourth_year_standing_met TINYINT(1) NULL,
  ADD COLUMN standing_evidence_proof_id BIGINT NULL,
  ADD COLUMN standing_source_reference VARCHAR(255) NULL,
  ADD COLUMN standing_verified_by INT NULL,
  ADD COLUMN standing_verified_at DATETIME NULL,
  MODIFY COLUMN target_petition_semester ENUM('1st Semester','2nd Semester','Summer','Midyear') NULL,
  ADD KEY idx_sap_admission_cohort (admission_academic_year,curriculum_assignment_status),
  ADD KEY idx_sap_standing_verification (standing_verification_status,fourth_year_standing_met),
  ADD CONSTRAINT fk_sap_curriculum_assignment_verifier FOREIGN KEY (curriculum_assignment_verified_by) REFERENCES employees(employee_id) ON DELETE RESTRICT,
  ADD CONSTRAINT fk_sap_admission_evidence FOREIGN KEY (admission_evidence_proof_id) REFERENCES academic_proofs(proof_id) ON DELETE RESTRICT,
  ADD CONSTRAINT fk_sap_standing_evidence FOREIGN KEY (standing_evidence_proof_id) REFERENCES academic_proofs(proof_id) ON DELETE RESTRICT,
  ADD CONSTRAINT fk_sap_standing_verifier FOREIGN KEY (standing_verified_by) REFERENCES employees(employee_id) ON DELETE RESTRICT;

ALTER TABLE semesters
  MODIFY COLUMN semester ENUM('1st Semester','2nd Semester','Summer','Midyear') NOT NULL;

ALTER TABLE academic_proofs
  ADD COLUMN evidence_purpose ENUM('admission_cohort','curriculum_assignment','fourth_year_standing','subject_record','other') NOT NULL DEFAULT 'other' AFTER verification_status,
  ADD KEY idx_academic_proofs_purpose_status (student_id,evidence_purpose,verification_status);

ALTER TABLE curriculums
  ADD UNIQUE KEY uq_curriculum_program_identity (curriculum_id,program_id);

CREATE TABLE curriculum_applicable_cohorts (
  cohort_id BIGINT NOT NULL AUTO_INCREMENT,
  curriculum_id INT NOT NULL,
  program_id INT NOT NULL,
  admission_academic_year CHAR(9) NOT NULL,
  review_status ENUM('PENDING','VERIFIED','REJECTED') NOT NULL DEFAULT 'PENDING',
  source_reference VARCHAR(255) NULL,
  verified_by INT NULL,
  verified_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (cohort_id),
  UNIQUE KEY uq_curriculum_applicable_cohort (curriculum_id,admission_academic_year),
  KEY idx_applicable_cohort_program_year (program_id,admission_academic_year,review_status),
  CONSTRAINT fk_applicable_cohort_curriculum_program FOREIGN KEY (curriculum_id,program_id) REFERENCES curriculums(curriculum_id,program_id) ON DELETE RESTRICT,
  CONSTRAINT fk_applicable_cohort_verifier FOREIGN KEY (verified_by) REFERENCES employees(employee_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_versions (version) VALUES (24);
