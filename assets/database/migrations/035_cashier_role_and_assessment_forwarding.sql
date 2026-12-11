-- Add Cashier account support and immutable Accounting/Cashier handoff history.
-- Preview deployment does not expose or enable any financial workflow action.
ALTER TABLE users MODIFY COLUMN role ENUM(
  'student','department_head','faculty','superadmin','accounting','cashier',
  'campus_director','vpaa','university_president'
) NOT NULL;

CREATE TABLE IF NOT EXISTS group_assessment_workflow_events (
  event_id BIGINT NOT NULL AUTO_INCREMENT,
  group_assessment_id INT NOT NULL,
  event_type ENUM('forwarded','returned','published') NOT NULL,
  actor_user_id INT NOT NULL,
  reason VARCHAR(500) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (event_id),
  KEY idx_assessment_workflow_event (group_assessment_id,event_id),
  KEY idx_assessment_workflow_actor (actor_user_id,created_at),
  CONSTRAINT fk_assessment_workflow_assessment FOREIGN KEY (group_assessment_id)
    REFERENCES group_assessments (group_assessment_id) ON DELETE RESTRICT,
  CONSTRAINT fk_assessment_workflow_actor FOREIGN KEY (actor_user_id)
    REFERENCES users (user_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_versions (version) VALUES (35);
