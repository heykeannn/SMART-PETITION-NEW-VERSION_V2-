-- Phase 6 isolated/staging migration. Do not apply to the active institutional database.
CREATE TABLE IF NOT EXISTS group_payment_certification_sequences (
  sequence_year SMALLINT UNSIGNED NOT NULL,
  next_number INT UNSIGNED NOT NULL,
  PRIMARY KEY (sequence_year),
  CONSTRAINT chk_gpc_sequence_positive CHECK (next_number > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS group_payment_certifications (
  certification_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  certification_reference VARCHAR(40) NOT NULL,
  group_id INT NOT NULL,
  group_assessment_id INT NOT NULL,
  snapshot_sha256 CHAR(64) NOT NULL,
  eligible_count INT UNSIGNED NOT NULL,
  total_assessment_cents BIGINT UNSIGNED NOT NULL,
  verified_payments_cents BIGINT UNSIGNED NOT NULL,
  certified_by_employee_id INT NOT NULL,
  certified_at DATETIME NOT NULL,
  validity_status ENUM('valid','invalidated') NOT NULL DEFAULT 'valid',
  invalidation_reason VARCHAR(500) DEFAULT NULL,
  active_assessment_id INT GENERATED ALWAYS AS (CASE WHEN validity_status='valid' THEN group_assessment_id ELSE NULL END) STORED,
  PRIMARY KEY (certification_id),
  UNIQUE KEY uq_gpc_reference (certification_reference),
  UNIQUE KEY uq_gpc_active_assessment (active_assessment_id),
  KEY idx_gpc_group_assessment (group_id,group_assessment_id,certified_at),
  CONSTRAINT fk_gpc_group FOREIGN KEY (group_id) REFERENCES petition_groups(group_id) ON DELETE RESTRICT,
  CONSTRAINT fk_gpc_assessment FOREIGN KEY (group_assessment_id) REFERENCES group_assessments(group_assessment_id) ON DELETE RESTRICT,
  CONSTRAINT fk_gpc_cashier FOREIGN KEY (certified_by_employee_id) REFERENCES employees(employee_id) ON DELETE RESTRICT,
  CONSTRAINT chk_gpc_totals CHECK (eligible_count > 0 AND total_assessment_cents > 0 AND verified_payments_cents = total_assessment_cents)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS group_payment_certification_members (
  certification_id BIGINT UNSIGNED NOT NULL,
  assessment_id INT NOT NULL,
  petition_id INT NOT NULL,
  student_id INT NOT NULL,
  obligation_cents BIGINT UNSIGNED NOT NULL,
  verified_paid_cents BIGINT UNSIGNED NOT NULL,
  payment_evidence_json LONGTEXT NOT NULL,
  PRIMARY KEY (certification_id,assessment_id),
  KEY idx_gpc_member_student (student_id,certification_id),
  CONSTRAINT fk_gpc_member_certification FOREIGN KEY (certification_id) REFERENCES group_payment_certifications(certification_id) ON DELETE RESTRICT,
  CONSTRAINT fk_gpc_member_assessment FOREIGN KEY (assessment_id) REFERENCES fee_assessments(assessment_id) ON DELETE RESTRICT,
  CONSTRAINT fk_gpc_member_petition FOREIGN KEY (petition_id) REFERENCES petitions(petition_id) ON DELETE RESTRICT,
  CONSTRAINT fk_gpc_member_student FOREIGN KEY (student_id) REFERENCES students(student_id) ON DELETE RESTRICT,
  CONSTRAINT chk_gpc_member_paid CHECK (obligation_cents > 0 AND verified_paid_cents = obligation_cents)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS group_payment_certification_events (
  event_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  certification_id BIGINT UNSIGNED NOT NULL,
  event_type ENUM('certified','invalidated','accounting_approved','accounting_notification') NOT NULL,
  actor_user_id INT DEFAULT NULL,
  event_key VARCHAR(191) NOT NULL,
  details_json LONGTEXT DEFAULT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (event_id),
  UNIQUE KEY uq_gpc_event_key (event_key),
  KEY idx_gpc_event_certification (certification_id,created_at),
  CONSTRAINT fk_gpc_event_certification FOREIGN KEY (certification_id) REFERENCES group_payment_certifications(certification_id) ON DELETE RESTRICT,
  CONSTRAINT fk_gpc_event_actor FOREIGN KEY (actor_user_id) REFERENCES users(user_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_versions (version) VALUES (43);
