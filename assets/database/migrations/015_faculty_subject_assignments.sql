-- ============================================================
-- PROJECT: Smart Petitioned Subject Management System (EVSU)
-- TITLE: Faculty Subject Assignments
-- MIGRATION ID: 015
-- DATABASE: evsu_petition_system
-- SOURCE FILE: migration_015_faculty_subjects.sql (pre-reorganization)
-- ============================================================
-- PURPOSE:
-- Creates the optional faculty_subjects qualification mapping and seeds five
-- faculty demo accounts, employee profiles, and faculty profiles.
--
-- AFFECTED TABLES:
-- faculty_subjects, users, employees, faculty_profiles, schema_versions
--
-- DEPENDENCIES:
-- faculty_profiles, subjects, users, employees, and department_id=1.
--
-- EXECUTION NOTES:
-- WARNING: this file contains INSERT statements for named demo instructor
-- accounts with a shared pre-computed password hash. Review and remove or
-- replace that seed block before any production use. Records version 15.
-- Existing departments without qualification rows keep the current behavior.
-- ============================================================
-- Optional subject qualification mapping for instructor assignment.
-- Existing departments without qualification rows keep the current behavior:
-- any active faculty member in the department is eligible.
CREATE TABLE IF NOT EXISTS faculty_subjects (
 faculty_id INT NOT NULL,
 subject_id INT NOT NULL,
 PRIMARY KEY (faculty_id, subject_id),
 FOREIGN KEY (faculty_id) REFERENCES faculty_profiles(faculty_id) ON DELETE CASCADE,
 FOREIGN KEY (subject_id) REFERENCES subjects(subject_id) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT IGNORE INTO users (email, username, password_hash, role, is_active, auth_version, must_change_password)
VALUES ('morpos.josephjaymel@evsu.edu.ph','morpos.josephjaymel','$2y$10$IQOJ78o7dR5lHt8iWuR.q.RB/T3l34PK5DcPswKnAYRQEYAX3dNji','faculty',1,1,1),
       ('aseo.marcfritz@evsu.edu.ph','aseo.marcfritz','$2y$10$IQOJ78o7dR5lHt8iWuR.q.RB/T3l34PK5DcPswKnAYRQEYAX3dNji','faculty',1,1,1),
       ('perante.wilferdjude@evsu.edu.ph','perante.wilferdjude','$2y$10$IQOJ78o7dR5lHt8iWuR.q.RB/T3l34PK5DcPswKnAYRQEYAX3dNji','faculty',1,1,1),
       ('pol.apasmiro@evsu.edu.ph','pol.apasmiro','$2y$10$IQOJ78o7dR5lHt8iWuR.q.RB/T3l34PK5DcPswKnAYRQEYAX3dNji','faculty',1,1,1),
       ('bertulfo.edward@evsu.edu.ph','bertulfo.edward','$2y$10$IQOJ78o7dR5lHt8iWuR.q.RB/T3l34PK5DcPswKnAYRQEYAX3dNji','faculty',1,1,1);

INSERT IGNORE INTO employees (user_id, employee_number, first_name, last_name, department_id)
SELECT u.user_id, CONCAT('FAC-MIG-', LPAD(u.user_id, 5, '0')),
       CASE u.username
           WHEN 'morpos.josephjaymel' THEN 'Joseph Jaymel S.'
           WHEN 'aseo.marcfritz' THEN 'Marc Fritz Y.'
           WHEN 'perante.wilferdjude' THEN 'Wilferd Jude A.'
           WHEN 'pol.apasmiro' THEN 'Apas Miro'
           WHEN 'bertulfo.edward' THEN 'Edward'
       END,
       CASE u.username
           WHEN 'morpos.josephjaymel' THEN 'Morpos'
           WHEN 'aseo.marcfritz' THEN 'Aseo'
           WHEN 'perante.wilferdjude' THEN 'Perante'
           WHEN 'pol.apasmiro' THEN 'Pol'
           WHEN 'bertulfo.edward' THEN 'Bertulfo'
       END,
       1
FROM users u
WHERE u.username IN ('morpos.josephjaymel','aseo.marcfritz','perante.wilferdjude','pol.apasmiro','bertulfo.edward')
  AND NOT EXISTS (SELECT 1 FROM employees e WHERE e.user_id=u.user_id);

INSERT IGNORE INTO faculty_profiles (faculty_id, academic_rank, hourly_rate, external_load_count)
SELECT e.employee_id, 'Instructor I',
       NULL,
       0
FROM employees e JOIN users u ON u.user_id=e.user_id
WHERE u.username IN ('morpos.josephjaymel','aseo.marcfritz','perante.wilferdjude','pol.apasmiro','bertulfo.edward')
  AND NOT EXISTS (SELECT 1 FROM faculty_profiles f WHERE f.faculty_id=e.employee_id);

INSERT INTO schema_versions (version)
SELECT 15 WHERE NOT EXISTS (SELECT 1 FROM schema_versions WHERE version=15);
