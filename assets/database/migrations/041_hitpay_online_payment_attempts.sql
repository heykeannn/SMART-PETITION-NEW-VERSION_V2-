-- HitPay hosted-checkout attempts are kept separate from the official payments
-- ledger so sandbox confirmations can never satisfy financial certification.
CREATE TABLE IF NOT EXISTS hitpay_payment_attempts (
  attempt_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  payment_reference VARCHAR(80) NOT NULL,
  student_id INT NOT NULL,
  petition_id INT NOT NULL,
  group_id INT NOT NULL,
  assessment_id INT NOT NULL,
  assessment_revision INT NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  currency CHAR(3) NOT NULL,
  environment ENUM('sandbox','live') NOT NULL,
  provider_request_id VARCHAR(100) NULL,
  provider_transaction_id VARCHAR(191) NULL,
  checkout_url VARCHAR(1024) NULL,
  payment_method VARCHAR(80) NULL,
  status ENUM('pending','processing','paid','failed','expired','cancelled','reconciliation_required') NOT NULL DEFAULT 'pending',
  receipt_control_number VARCHAR(100) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  verified_at DATETIME NULL,
  paid_at DATETIME NULL,
  PRIMARY KEY (attempt_id),
  UNIQUE KEY uq_hitpay_reference (payment_reference),
  UNIQUE KEY uq_hitpay_provider_request (environment, provider_request_id),
  UNIQUE KEY uq_hitpay_provider_transaction (environment, provider_transaction_id),
  UNIQUE KEY uq_hitpay_receipt_control (receipt_control_number),
  KEY idx_hitpay_student_assessment (student_id, assessment_id, status),
  KEY idx_hitpay_group (group_id, environment, status),
  CONSTRAINT fk_hitpay_student FOREIGN KEY (student_id) REFERENCES students(student_id),
  CONSTRAINT fk_hitpay_petition FOREIGN KEY (petition_id) REFERENCES petitions(petition_id),
  CONSTRAINT fk_hitpay_group FOREIGN KEY (group_id) REFERENCES petition_groups(group_id),
  CONSTRAINT fk_hitpay_assessment FOREIGN KEY (assessment_id) REFERENCES fee_assessments(assessment_id),
  CONSTRAINT chk_hitpay_amount CHECK (amount > 0 AND currency = 'PHP')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hitpay_payment_audit_events (
  event_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  attempt_id BIGINT UNSIGNED NULL,
  event_type VARCHAR(60) NOT NULL,
  payload_sha256 CHAR(64) NULL,
  result_code VARCHAR(40) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (event_id),
  KEY idx_hitpay_audit_attempt (attempt_id, created_at),
  CONSTRAINT fk_hitpay_audit_attempt FOREIGN KEY (attempt_id) REFERENCES hitpay_payment_attempts(attempt_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_versions (version) VALUES (41);
