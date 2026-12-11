-- Authoritative, program-scoped petition availability for canonical subjects.
-- One row represents one canonical subject (program_id + subject_id). Duplicate
-- exact identities that resolve to the same canonical master never create a
-- second availability row. Historical offerings, batches, and petitions are
-- intentionally left untouched.
CREATE TABLE IF NOT EXISTS program_subject_petition_availability (
  availability_id INT NOT NULL AUTO_INCREMENT,
  program_id INT NOT NULL,
  subject_id INT NOT NULL,
  status ENUM('OPEN','CLOSED') NOT NULL DEFAULT 'CLOSED',
  semester_id INT DEFAULT NULL,
  opened_at DATETIME DEFAULT NULL,
  opened_by INT DEFAULT NULL,
  closed_at DATETIME DEFAULT NULL,
  closed_by INT DEFAULT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (availability_id),
  UNIQUE KEY uq_program_subject_petition_availability (program_id,subject_id),
  KEY idx_program_subject_petition_availability_status (program_id,status),
  KEY fk_pspa_semester (semester_id),
  KEY fk_pspa_opened_by (opened_by),
  KEY fk_pspa_closed_by (closed_by),
  CONSTRAINT fk_pspa_program FOREIGN KEY (program_id) REFERENCES programs(program_id) ON DELETE RESTRICT,
  CONSTRAINT fk_pspa_subject FOREIGN KEY (subject_id) REFERENCES subjects(subject_id) ON DELETE RESTRICT,
  CONSTRAINT fk_pspa_semester FOREIGN KEY (semester_id) REFERENCES semesters(semester_id) ON DELETE RESTRICT,
  CONSTRAINT fk_pspa_opened_by FOREIGN KEY (opened_by) REFERENCES users(user_id) ON DELETE SET NULL,
  CONSTRAINT fk_pspa_closed_by FOREIGN KEY (closed_by) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed exactly one CLOSED row for every canonical subject already known to a
-- program. Availability starts closed and is opened explicitly by Super Admin;
-- no offering or batch is fabricated by this migration.
INSERT INTO program_subject_petition_availability (program_id,subject_id,status)
SELECT DISTINCT i.program_id,i.subject_id,'CLOSED'
FROM program_subject_identities i
JOIN subjects s ON s.subject_id=i.subject_id AND s.is_active=1
ON DUPLICATE KEY UPDATE subject_id=VALUES(subject_id);

INSERT IGNORE INTO schema_versions(version) VALUES (42);
