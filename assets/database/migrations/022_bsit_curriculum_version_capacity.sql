-- 022: Preserve the complete EVSU Ormoc BSIT revised curriculum version.
-- Migration 019 used VARCHAR(50), but the approved CSV's version is 51 characters.
-- Widening is backward compatible; apply only after migrations 020 and 021.

ALTER TABLE curriculums
  MODIFY COLUMN curriculum_version VARCHAR(100) NULL;

INSERT IGNORE INTO schema_versions (version) VALUES (22);
