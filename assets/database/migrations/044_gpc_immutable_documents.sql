-- Phase 6.1 isolated/staging migration. Do not apply to the active database.
ALTER TABLE group_payment_certifications
  ADD COLUMN document_storage_key VARCHAR(80) DEFAULT NULL,
  ADD COLUMN document_sha256 CHAR(64) DEFAULT NULL,
  ADD UNIQUE KEY uq_gpc_document_storage_key (document_storage_key);

INSERT IGNORE INTO schema_versions (version) VALUES (44);
