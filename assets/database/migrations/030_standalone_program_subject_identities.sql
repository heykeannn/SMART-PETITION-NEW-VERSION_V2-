-- 030: Standalone exact program subject identities for petitions, evidence,
-- prerequisites, and Accounting/PAOS. Additive; curriculum rows remain intact.
-- Run only after a fresh backup has been restored and verified and migrations
-- 025/026 and 029 are present. The historical curriculum_units snapshot stays
-- available for legacy rows; new assessments use subject_units.

CREATE TABLE program_subject_identities (
  program_subject_identity_id BIGINT NOT NULL AUTO_INCREMENT,
  program_id INT NOT NULL,
  subject_id INT NOT NULL,
  subject_code VARCHAR(30) NOT NULL,
  subject_title VARCHAR(150) NOT NULL,
  academic_units DECIMAL(4,1) NOT NULL,
  lecture_hours DECIMAL(4,1) NOT NULL DEFAULT 0.0,
  laboratory_hours DECIMAL(4,1) NOT NULL DEFAULT 0.0,
  identity_review_status ENUM('UNVERIFIED','PENDING_REVIEW','VERIFIED') NOT NULL DEFAULT 'UNVERIFIED',
  source_reference VARCHAR(255) NULL,
  reviewed_by INT NULL,
  reviewed_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (program_subject_identity_id),
  UNIQUE KEY uq_program_subject_exact_identity
    (program_id,subject_id,subject_code,subject_title,academic_units,lecture_hours,laboratory_hours),
  KEY idx_program_subject_identity_code (program_id,subject_code),
  KEY idx_program_subject_identity_review (program_id,identity_review_status),
  CONSTRAINT fk_program_subject_identity_program FOREIGN KEY (program_id) REFERENCES programs(program_id) ON DELETE RESTRICT,
  CONSTRAINT fk_program_subject_identity_subject FOREIGN KEY (subject_id) REFERENCES subjects(subject_id) ON DELETE RESTRICT,
  CONSTRAINT fk_program_subject_identity_reviewer FOREIGN KEY (reviewed_by) REFERENCES employees(employee_id) ON DELETE RESTRICT,
  CONSTRAINT chk_program_subject_identity_units CHECK (academic_units > 0 AND lecture_hours >= 0 AND laboratory_hours >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE program_subject_identity_legacy_map (
  curriculum_subject_id INT NOT NULL,
  program_subject_identity_id BIGINT NOT NULL,
  source_document_review_status ENUM('EXTRACTED','VERIFIED','REVIEW_REQUIRED') NOT NULL,
  source_prerequisite_review_status ENUM('UNVERIFIED','VERIFIED_NO_PREREQUISITES','VERIFIED_WITH_PREREQUISITES') NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (curriculum_subject_id),
  KEY idx_identity_legacy_map_identity (program_subject_identity_id),
  CONSTRAINT fk_identity_legacy_map_curriculum_subject FOREIGN KEY (curriculum_subject_id) REFERENCES curriculum_subjects(curriculum_subject_id) ON DELETE RESTRICT,
  CONSTRAINT fk_identity_legacy_map_identity FOREIGN KEY (program_subject_identity_id) REFERENCES program_subject_identities(program_subject_identity_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE program_subject_identity_offerings (
  program_subject_identity_id BIGINT NOT NULL,
  semester_id INT NOT NULL,
  accepts_petitions TINYINT(1) NOT NULL DEFAULT 0,
  is_regular_offered TINYINT(1) NOT NULL DEFAULT 1,
  min_petitioners INT NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (program_subject_identity_id,semester_id),
  CONSTRAINT fk_identity_offering_identity FOREIGN KEY (program_subject_identity_id) REFERENCES program_subject_identities(program_subject_identity_id) ON DELETE RESTRICT,
  CONSTRAINT fk_identity_offering_semester FOREIGN KEY (semester_id) REFERENCES semesters(semester_id) ON DELETE RESTRICT,
  CONSTRAINT chk_identity_offering_min_petitioners CHECK (min_petitioners > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Preserve existing subject-specific requirement evidence with an exact
-- standalone identity anchor; curriculum source rows remain untouched.
CREATE TABLE program_subject_identity_requirements (
  requirement_id BIGINT NOT NULL AUTO_INCREMENT,
  program_subject_identity_id BIGINT NOT NULL,
  legacy_requirement_id INT NULL,
  requirement_kind VARCHAR(30) NOT NULL,
  requirement_text TEXT NOT NULL,
  review_status ENUM('UNVERIFIED','REVIEW_REQUIRED','VERIFIED') NOT NULL DEFAULT 'UNVERIFIED',
  source_reference VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (requirement_id),
  UNIQUE KEY uq_identity_legacy_requirement (legacy_requirement_id),
  KEY idx_identity_requirement_target (program_subject_identity_id,review_status),
  CONSTRAINT fk_identity_requirement_target FOREIGN KEY (program_subject_identity_id) REFERENCES program_subject_identities(program_subject_identity_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE program_subject_identity_prerequisite_reviews (
  review_id BIGINT NOT NULL AUTO_INCREMENT,
  program_subject_identity_id BIGINT NOT NULL,
  review_status ENUM('UNVERIFIED','PENDING_CONFIRMATION','PROPOSED_WITH_PREREQUISITES','VERIFIED_NO_PREREQUISITES','VERIFIED_WITH_PREREQUISITES') NOT NULL DEFAULT 'UNVERIFIED',
  source_reference VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (review_id),
  UNIQUE KEY uq_identity_prerequisite_review (program_subject_identity_id),
  KEY idx_identity_prerequisite_review_status (review_status),
  CONSTRAINT fk_identity_prerequisite_review_target FOREIGN KEY (program_subject_identity_id) REFERENCES program_subject_identities(program_subject_identity_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE program_subject_identity_prerequisite_edges (
  edge_id BIGINT NOT NULL AUTO_INCREMENT,
  review_id BIGINT NOT NULL,
  prerequisite_identity_id BIGINT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (edge_id),
  UNIQUE KEY uq_identity_prerequisite_edge (review_id,prerequisite_identity_id),
  KEY idx_identity_prerequisite_edge_source (prerequisite_identity_id),
  CONSTRAINT fk_identity_prerequisite_edge_review FOREIGN KEY (review_id) REFERENCES program_subject_identity_prerequisite_reviews(review_id) ON DELETE RESTRICT,
  CONSTRAINT fk_identity_prerequisite_edge_subject FOREIGN KEY (prerequisite_identity_id) REFERENCES program_subject_identities(program_subject_identity_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE petition_groups
  ADD COLUMN program_subject_identity_id BIGINT NULL AFTER curriculum_subject_id,
  ADD KEY idx_petition_groups_program_subject_identity (program_subject_identity_id,semester_id),
  ADD CONSTRAINT fk_petition_groups_program_subject_identity FOREIGN KEY (program_subject_identity_id) REFERENCES program_subject_identities(program_subject_identity_id) ON DELETE RESTRICT;

ALTER TABLE petitions
  ADD COLUMN program_subject_identity_id BIGINT NULL AFTER curriculum_subject_id,
  ADD KEY idx_petitions_program_subject_identity (program_subject_identity_id),
  ADD CONSTRAINT fk_petitions_program_subject_identity FOREIGN KEY (program_subject_identity_id) REFERENCES program_subject_identities(program_subject_identity_id) ON DELETE RESTRICT;

ALTER TABLE student_subject_records
  ADD COLUMN program_subject_identity_id BIGINT NULL AFTER curriculum_subject_id,
  ADD KEY idx_student_record_program_subject_identity (student_id,program_subject_identity_id),
  ADD CONSTRAINT fk_student_record_program_subject_identity FOREIGN KEY (program_subject_identity_id) REFERENCES program_subject_identities(program_subject_identity_id) ON DELETE RESTRICT;

ALTER TABLE group_assessments
  ADD COLUMN program_subject_identity_id BIGINT NULL AFTER faculty_id,
  ADD COLUMN subject_units DECIMAL(4,1) NULL AFTER curriculum_units,
  ADD KEY idx_group_assessment_program_subject_identity (program_subject_identity_id),
  ADD CONSTRAINT fk_group_assessment_program_subject_identity FOREIGN KEY (program_subject_identity_id) REFERENCES program_subject_identities(program_subject_identity_id) ON DELETE RESTRICT,
  DROP CONSTRAINT chk_group_assessment_computation,
  ADD CONSTRAINT chk_group_assessment_computation CHECK (
    rate_amount > 0 AND total_amount > 0 AND student_count > 0
    AND (
      (teaching_hours IS NOT NULL AND subject_units IS NULL AND number_of_weeks IS NULL
       AND subject_type IS NULL AND subject_multiplier IS NULL AND unrounded_total IS NULL)
      OR
      (teaching_hours IS NULL AND curriculum_units IS NOT NULL AND subject_units IS NULL
       AND rate_basis = 'hourly' AND number_of_weeks IS NOT NULL AND subject_type IS NOT NULL
       AND subject_multiplier IS NOT NULL AND unrounded_total IS NOT NULL
       AND curriculum_units > 0 AND number_of_weeks > 0
       AND subject_type IN ('LEC','LAB')
       AND subject_multiplier = CASE subject_type WHEN 'LEC' THEN 1.15 WHEN 'LAB' THEN 1.20 END
       AND unrounded_total > 0)
      OR
      (teaching_hours IS NULL AND rate_basis = 'hourly' AND program_subject_identity_id IS NOT NULL
       AND curriculum_units IS NULL
       AND subject_units IS NOT NULL AND number_of_weeks IS NOT NULL AND subject_type IS NOT NULL
       AND subject_multiplier IS NOT NULL AND unrounded_total IS NOT NULL
       AND subject_units > 0 AND number_of_weeks > 0
       AND subject_type IN ('LEC','LAB')
       AND subject_multiplier = CASE subject_type WHEN 'LEC' THEN 1.15 WHEN 'LAB' THEN 1.20 END
       AND unrounded_total > 0)
    )
  );

-- Preserve each exact curriculum code/title/unit/hour variant as a distinct
-- standalone identity. Only a previously verified document identity carries
-- forward as verified; extracted and review-required rows remain unverified.
INSERT IGNORE INTO program_subject_identities
  (program_id,subject_id,subject_code,subject_title,academic_units,lecture_hours,laboratory_hours,identity_review_status,source_reference)
SELECT x.program_id,x.subject_id,x.subject_code,x.subject_title,x.academic_units,x.lecture_hours,x.laboratory_hours,
       CASE WHEN MAX(x.source_review_status='VERIFIED')=1 THEN 'VERIFIED' ELSE 'UNVERIFIED' END,
       MAX(x.source_reference)
FROM (
  SELECT c.program_id,cs.subject_id,COALESCE(d.subject_code,s.subject_code) AS subject_code,
         COALESCE(d.subject_title,s.subject_name) AS subject_title,
         COALESCE(d.academic_units,s.units) AS academic_units,
         COALESCE(d.lecture_hours,0.0) AS lecture_hours,
         COALESCE(d.laboratory_hours,0.0) AS laboratory_hours,
         cs.document_review_status AS source_review_status,
         d.source_reference
  FROM curriculum_subjects cs
  JOIN curriculums c ON c.curriculum_id=cs.curriculum_id
  JOIN subjects s ON s.subject_id=cs.subject_id
  LEFT JOIN curriculum_subject_definitions d ON d.curriculum_subject_id=cs.curriculum_subject_id
  UNION ALL
  SELECT sp.program_id,s.subject_id,s.subject_code,s.subject_name,s.units,0.0,0.0,'REVIEW_REQUIRED',NULL
  FROM subject_programs sp
  JOIN subjects s ON s.subject_id=sp.subject_id
  WHERE NOT EXISTS (
    SELECT 1 FROM curriculums c JOIN curriculum_subjects cs ON cs.curriculum_id=c.curriculum_id
    WHERE c.program_id=sp.program_id AND cs.subject_id=sp.subject_id
  )
) x
GROUP BY x.program_id,x.subject_id,x.subject_code,x.subject_title,x.academic_units,x.lecture_hours,x.laboratory_hours;

INSERT IGNORE INTO program_subject_identity_legacy_map
  (curriculum_subject_id,program_subject_identity_id,source_document_review_status,source_prerequisite_review_status)
SELECT cs.curriculum_subject_id,i.program_subject_identity_id,cs.document_review_status,cs.prerequisite_verification_status
FROM curriculum_subjects cs
JOIN curriculums c ON c.curriculum_id=cs.curriculum_id
JOIN subjects s ON s.subject_id=cs.subject_id
LEFT JOIN curriculum_subject_definitions d ON d.curriculum_subject_id=cs.curriculum_subject_id
JOIN program_subject_identities i ON i.program_id=c.program_id AND i.subject_id=cs.subject_id
  AND i.subject_code=COALESCE(d.subject_code,s.subject_code)
  AND i.subject_title=COALESCE(d.subject_title,s.subject_name)
  AND i.academic_units=COALESCE(d.academic_units,s.units)
  AND i.lecture_hours=COALESCE(d.lecture_hours,0.0)
  AND i.laboratory_hours=COALESCE(d.laboratory_hours,0.0);

INSERT IGNORE INTO program_subject_identity_requirements
  (program_subject_identity_id,legacy_requirement_id,requirement_kind,requirement_text,review_status,source_reference)
SELECT m.program_subject_identity_id,r.requirement_id,r.requirement_kind,r.requirement_text,
  CASE WHEN r.review_status='VERIFIED' THEN 'VERIFIED' WHEN r.review_status='REVIEW_REQUIRED' THEN 'REVIEW_REQUIRED' ELSE 'UNVERIFIED' END,
  r.source_reference
FROM curriculum_subject_requirements r
JOIN program_subject_identity_legacy_map m ON m.curriculum_subject_id=r.curriculum_subject_id;

-- Offerings can be mapped only where a program/subject pair has one exact
-- identity. Ambiguous variants receive no invented term offering.
INSERT IGNORE INTO program_subject_identity_offerings
  (program_subject_identity_id,semester_id,accepts_petitions,is_regular_offered,min_petitioners)
SELECT i.program_subject_identity_id,o.semester_id,o.accepts_petitions,o.is_regular_offered,o.min_petitioners
FROM program_subject_identities i
JOIN subject_offerings o ON o.subject_id=i.subject_id
WHERE 1=(SELECT COUNT(*) FROM program_subject_identities x WHERE x.program_id=i.program_id AND x.subject_id=i.subject_id);

UPDATE petition_groups g
JOIN program_subject_identity_legacy_map m ON m.curriculum_subject_id=g.curriculum_subject_id
SET g.program_subject_identity_id=m.program_subject_identity_id
WHERE g.program_subject_identity_id IS NULL AND g.curriculum_subject_id IS NOT NULL;

UPDATE petition_groups g
JOIN (
  SELECT g0.group_id,MIN(i.program_subject_identity_id) AS identity_id
  FROM petition_groups g0
  JOIN petition_group_members gm ON gm.group_id=g0.group_id
  JOIN petitions p ON p.petition_id=gm.petition_id
  JOIN students st ON st.student_id=p.student_id
  JOIN program_subject_identities i ON i.program_id=st.program_id AND i.subject_id=g0.subject_id
  WHERE g0.program_subject_identity_id IS NULL
  GROUP BY g0.group_id
  HAVING COUNT(DISTINCT i.program_subject_identity_id)=1
) resolved ON resolved.group_id=g.group_id
SET g.program_subject_identity_id=resolved.identity_id;

UPDATE petitions p
JOIN petition_groups g ON g.group_id=p.group_id
SET p.program_subject_identity_id=g.program_subject_identity_id
WHERE p.program_subject_identity_id IS NULL AND g.program_subject_identity_id IS NOT NULL;

UPDATE student_subject_records r
JOIN program_subject_identity_legacy_map m ON m.curriculum_subject_id=r.curriculum_subject_id
SET r.program_subject_identity_id=m.program_subject_identity_id
WHERE r.program_subject_identity_id IS NULL AND r.curriculum_subject_id IS NOT NULL;

UPDATE group_assessments a
JOIN petition_groups g ON g.group_id=a.group_id
SET a.program_subject_identity_id=g.program_subject_identity_id
WHERE a.program_subject_identity_id IS NULL AND g.program_subject_identity_id IS NOT NULL;

INSERT IGNORE INTO program_subject_identity_prerequisite_reviews (program_subject_identity_id)
SELECT program_subject_identity_id FROM program_subject_identities;

-- Migration 029 stores global subject IDs. Reconcile only when both target and
-- prerequisite IDs resolve to exactly one identity in the same program.
UPDATE program_subject_identity_prerequisite_reviews target_review
JOIN program_subject_identities target_identity ON target_identity.program_subject_identity_id=target_review.program_subject_identity_id
JOIN program_subject_prerequisite_reviews source_review
  ON source_review.program_id=target_identity.program_id AND source_review.target_subject_id=target_identity.subject_id
SET target_review.review_status=CASE
      WHEN target_review.review_status='UNVERIFIED' THEN source_review.review_status
      WHEN target_review.review_status=source_review.review_status THEN target_review.review_status
      ELSE 'PENDING_CONFIRMATION' END,
    target_review.source_reference=COALESCE(target_review.source_reference,source_review.source_reference)
WHERE 1=(SELECT COUNT(*) FROM program_subject_identities x WHERE x.program_id=source_review.program_id AND x.subject_id=source_review.target_subject_id);

INSERT IGNORE INTO program_subject_identity_prerequisite_edges (review_id,prerequisite_identity_id)
SELECT r.review_id,pre.program_subject_identity_id
FROM program_subject_prerequisite_reviews old
JOIN program_subject_identities target_i ON target_i.program_id=old.program_id AND target_i.subject_id=old.target_subject_id
JOIN program_subject_identity_prerequisite_reviews r ON r.program_subject_identity_id=target_i.program_subject_identity_id
JOIN program_subject_prerequisite_edges old_edge ON old_edge.review_id=old.review_id
JOIN program_subject_identities pre ON pre.program_id=old.program_id AND pre.subject_id=old_edge.prerequisite_subject_id
WHERE 1=(SELECT COUNT(*) FROM program_subject_identities x WHERE x.program_id=old.program_id AND x.subject_id=old.target_subject_id)
  AND 1=(SELECT COUNT(*) FROM program_subject_identities x WHERE x.program_id=old.program_id AND x.subject_id=old_edge.prerequisite_subject_id);

-- Copy legacy curriculum edges under exact identity IDs. Verification is
-- carried forward only for a single, complete, exact legacy source row. All
-- conflicting or uncertain cases remain proposals/pending/unverified.
INSERT IGNORE INTO program_subject_identity_prerequisite_edges (review_id,prerequisite_identity_id)
SELECT r.review_id,pm.program_subject_identity_id
FROM subject_prerequisites sp
JOIN program_subject_identity_legacy_map tm ON tm.curriculum_subject_id=sp.target_curriculum_subject_id
JOIN program_subject_identity_legacy_map pm ON pm.curriculum_subject_id=sp.prerequisite_curriculum_subject_id
JOIN program_subject_identities ti ON ti.program_subject_identity_id=tm.program_subject_identity_id
JOIN program_subject_identities pi ON pi.program_subject_identity_id=pm.program_subject_identity_id AND pi.program_id=ti.program_id
JOIN program_subject_identity_prerequisite_reviews r ON r.program_subject_identity_id=ti.program_subject_identity_id;

UPDATE program_subject_identity_prerequisite_reviews r
JOIN program_subject_identities i ON i.program_subject_identity_id=r.program_subject_identity_id
SET r.review_status=CASE
  WHEN r.review_status<>'UNVERIFIED' THEN r.review_status
  WHEN (SELECT COUNT(*) FROM program_subject_identity_legacy_map m WHERE m.program_subject_identity_id=i.program_subject_identity_id)=1
   AND (SELECT MAX(m.source_prerequisite_review_status) FROM program_subject_identity_legacy_map m WHERE m.program_subject_identity_id=i.program_subject_identity_id)='VERIFIED_NO_PREREQUISITES'
   AND NOT EXISTS (SELECT 1 FROM subject_prerequisites sp JOIN program_subject_identity_legacy_map m ON m.curriculum_subject_id=sp.target_curriculum_subject_id WHERE m.program_subject_identity_id=i.program_subject_identity_id)
    THEN 'VERIFIED_NO_PREREQUISITES'
  WHEN (SELECT COUNT(*) FROM program_subject_identity_legacy_map m WHERE m.program_subject_identity_id=i.program_subject_identity_id)=1
   AND (SELECT MAX(m.source_prerequisite_review_status) FROM program_subject_identity_legacy_map m WHERE m.program_subject_identity_id=i.program_subject_identity_id)='VERIFIED_WITH_PREREQUISITES'
   AND EXISTS (SELECT 1 FROM program_subject_identity_prerequisite_edges e WHERE e.review_id=r.review_id)
   AND (SELECT COUNT(*) FROM subject_prerequisites sp JOIN program_subject_identity_legacy_map m ON m.curriculum_subject_id=sp.target_curriculum_subject_id WHERE m.program_subject_identity_id=i.program_subject_identity_id)
       =(SELECT COUNT(*) FROM program_subject_identity_prerequisite_edges e WHERE e.review_id=r.review_id)
    THEN 'VERIFIED_WITH_PREREQUISITES'
  WHEN EXISTS (SELECT 1 FROM program_subject_identity_prerequisite_edges e WHERE e.review_id=r.review_id)
    THEN 'PROPOSED_WITH_PREREQUISITES'
  WHEN EXISTS (SELECT 1 FROM program_subject_identity_legacy_map m WHERE m.program_subject_identity_id=i.program_subject_identity_id)
    THEN 'PENDING_CONFIRMATION'
  ELSE 'UNVERIFIED' END,
  r.source_reference=CASE WHEN r.source_reference IS NULL AND EXISTS (
    SELECT 1 FROM program_subject_identity_legacy_map m WHERE m.program_subject_identity_id=i.program_subject_identity_id
  ) THEN 'Migrated from preserved legacy academic records; review state carried forward only when exact.' ELSE r.source_reference END;

INSERT IGNORE INTO schema_versions (version) VALUES (30);
