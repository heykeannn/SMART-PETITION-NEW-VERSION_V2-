-- Optional registration roster. Review and back up before applying to an existing database.
-- Additive only: no account, student, enrollment, petition, or other record is changed.
CREATE TABLE IF NOT EXISTS official_student_roster (
    student_number VARCHAR(30) NOT NULL PRIMARY KEY,
    email VARCHAR(254) NOT NULL UNIQUE,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_official_roster_active (is_active)
) ENGINE=InnoDB;

INSERT INTO schema_versions (version)
SELECT 9 WHERE NOT EXISTS (SELECT 1 FROM schema_versions WHERE version=9);
