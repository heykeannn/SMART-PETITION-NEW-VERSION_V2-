-- 027: Allow petition reasons that do not assert a previously failed target subject.
-- Existing grade declarations are preserved; only the column's nullability changes.
-- Apply only to a verified isolated/test schema or under a separately authorized
-- production migration plan with a current backup.

ALTER TABLE petitions
  MODIFY COLUMN declared_grade VARCHAR(10) NULL DEFAULT NULL;

INSERT IGNORE INTO schema_versions (version) VALUES (27);
