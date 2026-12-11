-- 025: Permit append-only PAOS revisions for Accounting approval.
-- Review and back up the target database before applying. Do not execute as part
-- of source deployment without the authorized maintenance procedure.
-- Preserves existing versions/control numbers and permits an Accounting
-- approval revision to reference the same issued assessment as its preview.

ALTER TABLE paos_document_versions
  ADD INDEX idx_paos_version_assessment (group_assessment_id),
  ADD COLUMN approval_stage TINYINT UNSIGNED
    GENERATED ALWAYS AS (CASE WHEN approval_id IS NOT NULL THEN workflow_stage ELSE NULL END) PERSISTENT,
  ADD UNIQUE KEY uq_paos_approval_stage (paos_id, approval_stage),
  ADD COLUMN assessment_preview_id BIGINT UNSIGNED
    GENERATED ALWAYS AS (CASE WHEN workflow_stage = 2 AND approval_id IS NULL THEN group_assessment_id ELSE NULL END) PERSISTENT,
  ADD UNIQUE KEY uq_paos_assessment_preview (paos_id, assessment_preview_id),
  DROP INDEX uq_paos_stage,
  DROP INDEX uq_paos_assessment,
  DROP CONSTRAINT chk_paos_source,
  ADD CONSTRAINT chk_paos_source CHECK (
    (workflow_stage = 2 AND group_assessment_id IS NOT NULL)
    OR (workflow_stage <> 2 AND approval_id IS NOT NULL AND group_assessment_id IS NULL)
  );

INSERT IGNORE INTO schema_versions (version) VALUES (25);
