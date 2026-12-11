-- Phase 5.4: store the private GCash receipt reference for student submissions.
-- Receipt bytes live under UPLOAD_DIR (outside the web root); only the relative
-- path and integrity hash are kept in the payment ledger. No payment is marked paid.
ALTER TABLE payments
  ADD COLUMN receipt_path VARCHAR(255) NULL AFTER receipt_reference,
  ADD COLUMN receipt_sha256 CHAR(64) NULL AFTER receipt_path;

INSERT INTO schema_versions (version) VALUES (48);
