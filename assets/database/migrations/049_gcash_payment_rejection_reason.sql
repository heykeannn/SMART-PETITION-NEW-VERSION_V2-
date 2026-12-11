-- Preserve the Cashier's rejection reason for the student who submitted the receipt.
ALTER TABLE payments
  ADD COLUMN rejection_reason VARCHAR(500) NULL AFTER receipt_sha256;

INSERT INTO schema_versions (version) VALUES (49);
