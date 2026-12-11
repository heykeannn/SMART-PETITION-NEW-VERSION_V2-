-- Additive PayMongo Hosted Checkout test-mode persistence.
-- Apply only through tools/migrate_paymongo_test.php to the exact allowlisted
-- fresh disposable database. Never replay staging migration 037 here.
-- The shared payments table remains the authoritative ledger.

CREATE TABLE paymongo_checkout_sessions (
  payment_id BIGINT NOT NULL,
  local_reference VARCHAR(64) NOT NULL,
  checkout_session_id VARCHAR(120) DEFAULT NULL,
  checkout_url VARCHAR(2048) DEFAULT NULL,
  provider_payment_intent_id VARCHAR(120) DEFAULT NULL,
  provider_payment_id VARCHAR(120) DEFAULT NULL,
  amount_cents BIGINT UNSIGNED NOT NULL,
  currency CHAR(3) NOT NULL DEFAULT 'PHP',
  request_payload LONGTEXT NOT NULL,
  request_sha256 CHAR(64) NOT NULL,
  state ENUM('creating','active','unknown','paid','failed','cancelled','expired','reconciliation_required') NOT NULL DEFAULT 'creating',
  livemode TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (payment_id),
  UNIQUE KEY uq_paymongo_local_reference (local_reference),
  UNIQUE KEY uq_paymongo_checkout_session (checkout_session_id),
  UNIQUE KEY uq_paymongo_payment_intent (provider_payment_intent_id),
  UNIQUE KEY uq_paymongo_provider_payment (provider_payment_id),
  KEY idx_paymongo_checkout_state (state, updated_at),
  CONSTRAINT fk_paymongo_checkout_payment FOREIGN KEY (payment_id)
    REFERENCES payments (payment_id) ON DELETE RESTRICT,
  CONSTRAINT chk_paymongo_checkout_php CHECK (currency = 'PHP' AND amount_cents > 0 AND livemode = 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE paymongo_webhook_events (
  webhook_event_id VARCHAR(120) NOT NULL,
  payment_id BIGINT DEFAULT NULL,
  event_type VARCHAR(100) NOT NULL,
  payload_sha256 CHAR(64) NOT NULL,
  processing_status ENUM('received','verified','rejected') NOT NULL DEFAULT 'received',
  rejection_code VARCHAR(64) DEFAULT NULL,
  received_at DATETIME NOT NULL,
  processed_at DATETIME DEFAULT NULL,
  PRIMARY KEY (webhook_event_id),
  KEY idx_paymongo_event_payment (payment_id, received_at),
  CONSTRAINT fk_paymongo_event_payment FOREIGN KEY (payment_id)
    REFERENCES payments (payment_id) ON DELETE RESTRICT,
  CONSTRAINT chk_paymongo_event_hash CHECK (payload_sha256 REGEXP '^[a-f0-9]{64}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payment_confirmations (
  confirmation_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  payment_id BIGINT NOT NULL,
  student_id INT NOT NULL,
  confirmation_reference VARCHAR(100) NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  currency CHAR(3) NOT NULL DEFAULT 'PHP',
  payment_method VARCHAR(60) NOT NULL,
  paid_at DATETIME NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (confirmation_id),
  UNIQUE KEY uq_payment_confirmation_payment (payment_id),
  UNIQUE KEY uq_payment_confirmation_reference (confirmation_reference),
  KEY idx_payment_confirmation_student (student_id, paid_at),
  CONSTRAINT fk_payment_confirmation_payment FOREIGN KEY (payment_id)
    REFERENCES payments (payment_id) ON DELETE RESTRICT,
  CONSTRAINT fk_payment_confirmation_student FOREIGN KEY (student_id)
    REFERENCES students (student_id) ON DELETE RESTRICT,
  CONSTRAINT chk_payment_confirmation_php CHECK (amount > 0 AND currency = 'PHP')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO schema_versions (version) VALUES (46);
