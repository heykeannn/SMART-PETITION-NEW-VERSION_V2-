-- 019: Academic curriculum and prerequisite foundation for student petitions.
-- Non-destructive. Creates normalized academic foundation tables only.
-- Does not alter petitions.declared_grade or existing workflows.
-- Run once with tools/migrate_database.php or run_migration_web.php after review.

CREATE TABLE IF NOT EXISTS curriculums (
  curriculum_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  program_id INT NOT NULL,
  curriculum_name VARCHAR(150) NOT NULL,
  curriculum_version VARCHAR(50) NULL,
  effective_academic_year VARCHAR(20) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_curriculums_program FOREIGN KEY (program_id) REFERENCES programs(program_id) ON DELETE RESTRICT,
  UNIQUE KEY uq_curriculum_program_name_year (program_id, curriculum_name, effective_academic_year),
  KEY idx_curriculum_program_active (program_id, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS curriculum_subjects (
  curriculum_subject_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  curriculum_id INT NOT NULL,
  subject_id INT NOT NULL,
  curriculum_year_level SMALLINT NOT NULL,
  curriculum_semester ENUM('1st Semester','2nd Semester','Summer','Midyear') NOT NULL,
  subject_classification ENUM('required','elective') NOT NULL DEFAULT 'required',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_curriculum_subjects_curriculum FOREIGN KEY (curriculum_id) REFERENCES curriculums(curriculum_id) ON DELETE RESTRICT,
  CONSTRAINT fk_curriculum_subjects_subject FOREIGN KEY (subject_id) REFERENCES subjects(subject_id) ON DELETE RESTRICT,
  UNIQUE KEY uq_curriculum_subject (curriculum_id, subject_id),
  KEY idx_curriculum_subject_year_semester (curriculum_id, curriculum_year_level, curriculum_semester)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS subject_prerequisites (
  prerequisite_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  curriculum_id INT NOT NULL,
  target_curriculum_subject_id INT NOT NULL,
  prerequisite_curriculum_subject_id INT NOT NULL,
  prerequisite_type ENUM('required') NOT NULL DEFAULT 'required',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_subject_prereq_curriculum FOREIGN KEY (curriculum_id) REFERENCES curriculums(curriculum_id) ON DELETE RESTRICT,
  CONSTRAINT fk_subject_prereq_target FOREIGN KEY (target_curriculum_subject_id) REFERENCES curriculum_subjects(curriculum_subject_id) ON DELETE RESTRICT,
  CONSTRAINT fk_subject_prereq_prereq FOREIGN KEY (prerequisite_curriculum_subject_id) REFERENCES curriculum_subjects(curriculum_subject_id) ON DELETE RESTRICT,
  UNIQUE KEY uq_subject_prerequisite (target_curriculum_subject_id, prerequisite_curriculum_subject_id),
  KEY idx_subject_prerequisite_curriculum (curriculum_id, target_curriculum_subject_id),
  CONSTRAINT chk_subject_prerequisite_not_self CHECK (target_curriculum_subject_id <> prerequisite_curriculum_subject_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS student_academic_profiles (
  profile_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  student_id INT NOT NULL,
  curriculum_id INT NULL,
  target_petition_year_level SMALLINT NULL,
  target_petition_semester ENUM('1st Semester','2nd Semester') NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_student_academic_profile_student FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE RESTRICT,
  CONSTRAINT fk_student_academic_profile_curriculum FOREIGN KEY (curriculum_id) REFERENCES curriculums(curriculum_id) ON DELETE RESTRICT,
  UNIQUE KEY uq_student_academic_profile_student (student_id),
  KEY idx_student_academic_profile_curriculum (curriculum_id, target_petition_year_level, target_petition_semester)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS student_subject_records (
  record_id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  student_id INT NOT NULL,
  curriculum_subject_id INT NULL,
  taken_academic_year VARCHAR(20) NULL,
  taken_semester ENUM('1st Semester','2nd Semester','Summer','Midyear') NULL,
  recorded_grade VARCHAR(10) NULL,
  completion_status ENUM('not_started','in_progress','passed','failed','dropped','incomplete') NOT NULL DEFAULT 'not_started',
  verification_status ENUM('unverified','pending','verified','rejected') NOT NULL DEFAULT 'unverified',
  verification_source ENUM('manual','ocr','import','system') NOT NULL DEFAULT 'manual',
  verified_by INT NULL,
  verified_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_student_subject_records_student FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE RESTRICT,
  CONSTRAINT fk_student_subject_records_curriculum_subject FOREIGN KEY (curriculum_subject_id) REFERENCES curriculum_subjects(curriculum_subject_id) ON DELETE RESTRICT,
  CONSTRAINT fk_student_subject_records_verified_by FOREIGN KEY (verified_by) REFERENCES employees(employee_id) ON DELETE RESTRICT,
  KEY idx_student_subject_records_student_subject (student_id, curriculum_subject_id, taken_academic_year, taken_semester),
  KEY idx_student_subject_records_verification (verification_status, completion_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS academic_proofs (
  proof_id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  student_id INT NOT NULL,
  storage_key VARCHAR(100) NOT NULL,
  original_filename VARCHAR(255) NOT NULL,
  mime_type VARCHAR(100) NOT NULL,
  file_size INT NOT NULL,
  sha256 CHAR(64) NOT NULL,
  uploaded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  verification_status ENUM('pending','verified','rejected') NOT NULL DEFAULT 'pending',
  CONSTRAINT fk_academic_proofs_student FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE RESTRICT,
  UNIQUE KEY uq_academic_proofs_storage_key (storage_key),
  KEY idx_academic_proofs_student (student_id, verification_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS academic_proof_records (
  proof_id BIGINT NOT NULL,
  record_id BIGINT NOT NULL,
  PRIMARY KEY (proof_id, record_id),
  CONSTRAINT fk_academic_proof_records_proof FOREIGN KEY (proof_id) REFERENCES academic_proofs(proof_id) ON DELETE RESTRICT,
  CONSTRAINT fk_academic_proof_records_record FOREIGN KEY (record_id) REFERENCES student_subject_records(record_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS academic_proof_verifications (
  verification_id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  proof_id BIGINT NOT NULL,
  method ENUM('ocr','manual') NOT NULL,
  extracted_subject_text VARCHAR(255) NULL,
  extracted_grade VARCHAR(20) NULL,
  ocr_confidence DECIMAL(5,2) NULL,
  result ENUM('matched','mismatch','uncertain','verified','rejected') NOT NULL,
  verified_by INT NULL,
  remarks TEXT NULL,
  verified_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_academic_proof_verifications_proof FOREIGN KEY (proof_id) REFERENCES academic_proofs(proof_id) ON DELETE RESTRICT,
  CONSTRAINT fk_academic_proof_verifications_verifier FOREIGN KEY (verified_by) REFERENCES employees(employee_id) ON DELETE RESTRICT,
  KEY idx_academic_proof_verifications_proof (proof_id, method, result)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_versions (version) VALUES (19);
