-- Isolated synthetic demo only. Run through tools/migrate_045_mock_approval.php.
-- Version 040 is already used for subject identity; this adds the Phase 7
-- provenance schema under the next unused version without replaying 040.

ALTER TABLE petition_approvals
  ADD COLUMN IF NOT EXISTS decision_source ENUM('manual','mock_test') NOT NULL DEFAULT 'manual',
  ADD COLUMN IF NOT EXISTS actor_label VARCHAR(120) DEFAULT NULL;

ALTER TABLE petition_approvals
  MODIFY COLUMN approver_id INT(11) DEFAULT NULL,
  DROP CONSTRAINT IF EXISTS CONSTRAINT_1,
  ADD CONSTRAINT IF NOT EXISTS chk_petition_approval_provenance CHECK (
    status='pending' OR
    (status IN ('approved','rejected') AND acted_at IS NOT NULL AND
      ((decision_source='manual' AND approver_id IS NOT NULL AND actor_label IS NULL) OR
       (decision_source='mock_test' AND approver_id IS NULL AND actor_label='TEST MOCK SYSTEM — NOT AN INSTITUTIONAL APPROVAL')))
  );

ALTER TABLE paos_document_versions
  MODIFY COLUMN actor_user_id INT(11) DEFAULT NULL;

CREATE TABLE IF NOT EXISTS mock_executive_approval_runs (
  run_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  group_id INT NOT NULL,
  sequence_no TINYINT UNSIGNED NOT NULL,
  trigger_approval_id INT NOT NULL,
  state ENUM('running','succeeded','failed') NOT NULL,
  actor_label VARCHAR(120) NOT NULL,
  evidence_snapshot LONGTEXT DEFAULT NULL,
  evidence_sha256 CHAR(64) DEFAULT NULL,
  attempt_count INT UNSIGNED NOT NULL DEFAULT 0,
  failure_code VARCHAR(64) DEFAULT NULL,
  started_at DATETIME NOT NULL,
  completed_at DATETIME DEFAULT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (run_id),
  UNIQUE KEY uq_mock_exec_group_stage (group_id,sequence_no),
  UNIQUE KEY uq_mock_exec_trigger_stage (trigger_approval_id,sequence_no),
  KEY idx_mock_exec_state (state,updated_at),
  CONSTRAINT fk_mock_exec_group FOREIGN KEY (group_id) REFERENCES petition_groups(group_id) ON DELETE RESTRICT,
  CONSTRAINT fk_mock_exec_trigger FOREIGN KEY (trigger_approval_id) REFERENCES petition_approvals(approval_id) ON DELETE RESTRICT,
  CONSTRAINT chk_mock_exec_stage CHECK (sequence_no IN (3,4,5)),
  CONSTRAINT chk_mock_exec_evidence CHECK ((state='succeeded' AND evidence_sha256 IS NOT NULL AND completed_at IS NOT NULL) OR state<>'succeeded')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
