-- The student's verified enrollment remains mandatory in application code, but
-- it no longer has to be for the offering's semester. Preserve every enrollment
-- and petition row. Year level belongs to the authoritative offering.
ALTER TABLE program_subject_identity_offerings
  ADD COLUMN year_level SMALLINT NULL AFTER semester_id,
  ADD CONSTRAINT chk_identity_offering_year_level CHECK (year_level IS NULL OR year_level BETWEEN 1 AND 4);

-- Backfill only unambiguous existing curriculum placements. A Super Admin can
-- set the remaining offering year levels through Subject Management.
UPDATE program_subject_identity_offerings o
JOIN program_subject_identities i ON i.program_subject_identity_id=o.program_subject_identity_id
JOIN (
  SELECT i2.program_subject_identity_id, MIN(cs.curriculum_year_level) AS year_level
  FROM program_subject_identities i2
  JOIN curriculums c ON c.program_id=i2.program_id
  JOIN curriculum_subjects cs ON cs.curriculum_id=c.curriculum_id AND cs.subject_id=i2.subject_id
  GROUP BY i2.program_subject_identity_id
  HAVING COUNT(DISTINCT cs.curriculum_year_level)=1
) placement ON placement.program_subject_identity_id=i.program_subject_identity_id
SET o.year_level=placement.year_level
WHERE placement.year_level BETWEEN 1 AND 4;

-- The old composite FK mandated enrollment in the offering term. The verified
-- enrollment check is now performed by the current offering query and again
-- within the final submission transaction.
ALTER TABLE petitions DROP FOREIGN KEY petitions_ibfk_2;

INSERT INTO schema_versions(version) VALUES (39);
