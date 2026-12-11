-- Phase 5.1: one current GCash account and QR image. No payment records are changed.
CREATE TABLE gcash_payment_settings (
  id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
  account_number VARCHAR(11) NOT NULL,
  qr_png MEDIUMBLOB NOT NULL,
  updated_by INT NOT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT chk_gcash_singleton CHECK (id = 1),
  CONSTRAINT fk_gcash_settings_admin FOREIGN KEY (updated_by) REFERENCES users(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO schema_versions (version) VALUES (47);
