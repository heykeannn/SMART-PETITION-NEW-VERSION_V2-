-- Execute after 040_subject_identity_deduplication.sql and verified alias
-- reconciliation. These triggers make the scoped UNIQUE registry apply to
-- every future program mapping, including direct SQL and concurrent inserts.
DELIMITER $$
CREATE TRIGGER subject_program_identity_guard_before_insert
BEFORE INSERT ON subject_programs FOR EACH ROW
BEGIN
  DECLARE conflict_count INT DEFAULT 0;
  SELECT COUNT(*) INTO conflict_count
  FROM subject_identity_registry r
  JOIN subjects s ON s.subject_id=NEW.subject_id
  WHERE r.program_id=NEW.program_id
    AND r.normalized_code=REGEXP_REPLACE(UPPER(TRIM(s.subject_code)),'[^A-Z0-9]','')
    AND r.normalized_title=REGEXP_REPLACE(UPPER(TRIM(s.subject_name)),'[^[:alnum:]]','')
    AND r.academic_units=s.units
    AND r.canonical_subject_id<>NEW.subject_id;
  IF conflict_count>0 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='This subject already exists.';
  END IF;
END$$

CREATE TRIGGER subject_program_identity_register_after_insert
AFTER INSERT ON subject_programs FOR EACH ROW
BEGIN
  INSERT INTO subject_identity_registry(program_id,normalized_code,normalized_title,academic_units,canonical_subject_id)
  SELECT NEW.program_id,
    REGEXP_REPLACE(UPPER(TRIM(s.subject_code)),'[^A-Z0-9]',''),
    REGEXP_REPLACE(UPPER(TRIM(s.subject_name)),'[^[:alnum:]]',''),
    s.units,NEW.subject_id
  FROM subjects s WHERE s.subject_id=NEW.subject_id
    AND NOT EXISTS (SELECT 1 FROM subject_identity_registry r WHERE r.program_id=NEW.program_id
      AND r.normalized_code=REGEXP_REPLACE(UPPER(TRIM(s.subject_code)),'[^A-Z0-9]','')
      AND r.normalized_title=REGEXP_REPLACE(UPPER(TRIM(s.subject_name)),'[^[:alnum:]]','')
      AND r.academic_units=s.units AND r.canonical_subject_id=NEW.subject_id);
END$$

CREATE TRIGGER subject_program_identity_guard_before_update
BEFORE UPDATE ON subject_programs FOR EACH ROW
BEGIN
  DECLARE conflict_count INT DEFAULT 0;
  SELECT COUNT(*) INTO conflict_count
  FROM subject_identity_registry r
  JOIN subjects s ON s.subject_id=NEW.subject_id
  WHERE r.program_id=NEW.program_id
    AND r.normalized_code=REGEXP_REPLACE(UPPER(TRIM(s.subject_code)),'[^A-Z0-9]','')
    AND r.normalized_title=REGEXP_REPLACE(UPPER(TRIM(s.subject_name)),'[^[:alnum:]]','')
    AND r.academic_units=s.units
    AND r.canonical_subject_id<>NEW.subject_id;
  IF conflict_count>0 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='This subject already exists.';
  END IF;
END$$

CREATE TRIGGER subject_program_identity_register_after_update
AFTER UPDATE ON subject_programs FOR EACH ROW
BEGIN
  INSERT INTO subject_identity_registry(program_id,normalized_code,normalized_title,academic_units,canonical_subject_id)
  SELECT NEW.program_id,
    REGEXP_REPLACE(UPPER(TRIM(s.subject_code)),'[^A-Z0-9]',''),
    REGEXP_REPLACE(UPPER(TRIM(s.subject_name)),'[^[:alnum:]]',''),
    s.units,NEW.subject_id
  FROM subjects s WHERE s.subject_id=NEW.subject_id
    AND NOT EXISTS (SELECT 1 FROM subject_identity_registry r WHERE r.program_id=NEW.program_id
      AND r.normalized_code=REGEXP_REPLACE(UPPER(TRIM(s.subject_code)),'[^A-Z0-9]','')
      AND r.normalized_title=REGEXP_REPLACE(UPPER(TRIM(s.subject_name)),'[^[:alnum:]]','')
      AND r.academic_units=s.units AND r.canonical_subject_id=NEW.subject_id);
END$$

CREATE TRIGGER subject_identity_guard_before_update
BEFORE UPDATE ON subjects FOR EACH ROW
BEGIN
  DECLARE conflict_count INT DEFAULT 0;
  IF NOT (NEW.subject_code <=> OLD.subject_code) OR NOT (NEW.subject_name <=> OLD.subject_name) OR NOT (NEW.units <=> OLD.units) THEN
    SELECT COUNT(*) INTO conflict_count
    FROM subject_identity_registry r
    JOIN subject_programs sp ON sp.program_id=r.program_id
    WHERE sp.subject_id=OLD.subject_id
      AND r.normalized_code=REGEXP_REPLACE(UPPER(TRIM(NEW.subject_code)),'[^A-Z0-9]','')
      AND r.normalized_title=REGEXP_REPLACE(UPPER(TRIM(NEW.subject_name)),'[^[:alnum:]]','')
      AND r.academic_units=NEW.units AND r.canonical_subject_id<>OLD.subject_id;
    IF conflict_count>0 THEN
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='This subject already exists.';
    END IF;
  END IF;
END$$

CREATE TRIGGER subject_identity_register_after_update
AFTER UPDATE ON subjects FOR EACH ROW
BEGIN
  IF NOT (NEW.subject_code <=> OLD.subject_code) OR NOT (NEW.subject_name <=> OLD.subject_name) OR NOT (NEW.units <=> OLD.units) THEN
    INSERT INTO subject_identity_registry(program_id,normalized_code,normalized_title,academic_units,canonical_subject_id)
    SELECT sp.program_id,
      REGEXP_REPLACE(UPPER(TRIM(NEW.subject_code)),'[^A-Z0-9]',''),
      REGEXP_REPLACE(UPPER(TRIM(NEW.subject_name)),'[^[:alnum:]]',''),
      NEW.units,NEW.subject_id
    FROM subject_programs sp WHERE sp.subject_id=NEW.subject_id
      AND NOT EXISTS (SELECT 1 FROM subject_identity_registry r WHERE r.program_id=sp.program_id
        AND r.normalized_code=REGEXP_REPLACE(UPPER(TRIM(NEW.subject_code)),'[^A-Z0-9]','')
        AND r.normalized_title=REGEXP_REPLACE(UPPER(TRIM(NEW.subject_name)),'[^[:alnum:]]','')
        AND r.academic_units=NEW.units AND r.canonical_subject_id=NEW.subject_id);
  END IF;
END$$
DELIMITER ;
