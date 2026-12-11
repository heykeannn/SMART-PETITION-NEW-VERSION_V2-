-- 026: Persist the confirmed curriculum-based PAOS/Accounting formula.
-- Apply only through an authorized maintenance plan after a verified backup.
-- Existing assessment/payment rows are preserved; no amount is recalculated.

ALTER TABLE group_assessments
  ADD COLUMN curriculum_units DECIMAL(4,1) NULL AFTER rate_amount,
  ADD COLUMN number_of_weeks SMALLINT UNSIGNED NULL AFTER curriculum_units,
  ADD COLUMN subject_type ENUM('LEC','LAB') NULL AFTER number_of_weeks,
  ADD COLUMN subject_multiplier DECIMAL(3,2) NULL AFTER subject_type,
  ADD COLUMN unrounded_total DECIMAL(17,5) NULL AFTER subject_multiplier,
  MODIFY COLUMN teaching_hours DECIMAL(7,2) NULL DEFAULT NULL,
  DROP CONSTRAINT CONSTRAINT_1,
  ADD CONSTRAINT chk_group_assessment_computation CHECK (
    rate_amount > 0 AND total_amount > 0 AND student_count > 0
    AND (
      (
        teaching_hours IS NOT NULL
        AND curriculum_units IS NULL AND number_of_weeks IS NULL
        AND subject_type IS NULL AND subject_multiplier IS NULL AND unrounded_total IS NULL
      )
      OR
      (
        teaching_hours IS NULL AND rate_basis = 'hourly'
        AND curriculum_units IS NOT NULL AND number_of_weeks IS NOT NULL
        AND subject_type IS NOT NULL AND subject_multiplier IS NOT NULL AND unrounded_total IS NOT NULL
        AND curriculum_units > 0 AND number_of_weeks > 0
        AND subject_type IN ('LEC','LAB')
        AND subject_multiplier = CASE subject_type WHEN 'LEC' THEN 1.15 WHEN 'LAB' THEN 1.20 END
        AND unrounded_total > 0
      )
    )
  );

INSERT IGNORE INTO schema_versions (version) VALUES (26);
