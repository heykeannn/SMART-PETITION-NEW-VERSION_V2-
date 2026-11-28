-- ============================================================
-- PROJECT: Smart Petitioned Subject Management System (EVSU)
-- TITLE: Academic Subject Catalog for the BSIT Petition Workflow
-- MIGRATION ID: 006a
-- DATABASE: evsu_petition_system
-- SOURCE FILE: migration_006_academic_subject_catalog.sql (pre-reorganization)
-- DUPLICATE-NUMBER RESOLUTION: suffix 006a; independent of 006b
-- ============================================================
-- PURPOSE:
-- Seeds academic terms, BSIT subjects, subject-program links, subject
-- offerings, and verified term enrollments. Retires DEMO-* subjects and
-- academic years by setting is_active=0; it does not delete petition history.
--
-- AFFECTED TABLES:
-- subjects, semesters, subject_programs, subject_offerings,
-- student_term_enrollments
--
-- DEPENDENCIES:
-- Canonical schema plus a BSIT or DEMO-BSIT program and the referenced
-- students/departments. If no BSIT program exists, subject inserts receive a
-- NULL department_id and fail. Run after 002-005 in a reviewed upgrade.
--
-- EXECUTION NOTES:
-- Wrapped in a transaction. Includes UPDATE statements that deactivate DEMO
-- rows and INSERT IGNORE seed data. No schema_versions row is written, so
-- application status is Unverified in MIGRATION_HISTORY.md.
-- ============================================================
-- Academic subject catalog for the BSIT petition workflow.
-- Safe to run once against the existing database. It does not delete petition history.
START TRANSACTION;

SET @program_id := (
    SELECT program_id FROM programs
    WHERE program_code IN ('BSIT', 'DEMO-BSIT')
    ORDER BY program_code='BSIT' DESC, program_id
    LIMIT 1
);
SET @department_id := (SELECT department_id FROM programs WHERE program_id=@program_id);

UPDATE subjects SET is_active=0 WHERE subject_code LIKE 'DEMO-%';
UPDATE semesters SET is_active=0 WHERE academic_year LIKE 'DEMO-%';

INSERT INTO semesters (academic_year, semester, is_active, petition_open_at, petition_close_at) VALUES
    ('2025-2026', 'Summer',        1, '2020-01-01 00:00:00', '2035-12-31 23:59:59'),
    ('2025-2026', '2nd Semester',  1, '2020-01-01 00:00:00', '2035-12-31 23:59:59'),
    ('2024-2025', 'Summer',        1, '2020-01-01 00:00:00', '2035-12-31 23:59:59'),
    ('2024-2025', '2nd Semester',  1, '2020-01-01 00:00:00', '2035-12-31 23:59:59'),
    ('2024-2025', '1st Semester',  1, '2020-01-01 00:00:00', '2035-12-31 23:59:59'),
    ('2023-2024', '2nd Semester',  1, '2020-01-01 00:00:00', '2035-12-31 23:59:59'),
    ('2023-2024', '1st Semester',  1, '2020-01-01 00:00:00', '2035-12-31 23:59:59'),
    ('2022-2023', '2nd Semester',  1, '2020-01-01 00:00:00', '2035-12-31 23:59:59'),
    ('2022-2023', '1st Semester',  1, '2020-01-01 00:00:00', '2035-12-31 23:59:59')
ON DUPLICATE KEY UPDATE is_active=VALUES(is_active), petition_open_at=VALUES(petition_open_at), petition_close_at=VALUES(petition_close_at);

INSERT IGNORE INTO subjects (subject_code, subject_name, units, department_id) VALUES
    ('IT 303A','Capstone Project and Research 1',3,@department_id),('IT 303','Information Assurance and Security 2',3,@department_id),
    ('IT 323','Software Engineering',3,@department_id),('IT 363A','Application Development and Emerging Technologies',3,@department_id),
    ('IT 353','Data Mining and Analytics',3,@department_id),('IT 343A','IT Electives',3,@department_id),('IT 343','Multimedia Systems',3,@department_id),
    ('IT 363','Information Assurance and Security 1',3,@department_id),('CCNA 323','Connecting Networks',3,@department_id),
    ('IT 383','Integrative Programming and Technologies 2',3,@department_id),('IT 383A','Systems Integration and Architecture 2',3,@department_id),
    ('CCNA 313','Scaling Networks',3,@department_id),('IT 313','Advanced Database Systems',3,@department_id),('IT 373','Web Systems and Technology 2',3,@department_id),
    ('IT 353A','Systems Integration and Architecture 1',3,@department_id),('IT 333','Systems Analysis and Design',3,@department_id),
    ('IT 373A','Event-Driven Programming',3,@department_id),('IT 393','Social and Professional Issues',3,@department_id),
    ('CCNA 223','Routing and Switching Essentials',3,@department_id),('GEN. ED. 005','Art Appreciation',3,@department_id),
    ('IT 263','Integrative Programming and Technologies 1',3,@department_id),('GEN. ED. 011','Technical Writing',3,@department_id),
    ('IT 243','Quantitative Methods',3,@department_id),('PATHFIT 222','Dance, Sport Group Exercise Outdoor & Adventure Activities',3,@department_id),
    ('IT 223','Information Management',3,@department_id),('GEN. ED. 08','Science, Technology, and Society',3,@department_id),
    ('IT253','Platform Technologies',3,@department_id),('RIZAL 001','Rizal''s Life and Works',3,@department_id),
    ('PATHFIT 212','Dance, Sports, Group Exercise, Outdoor and Adventure Activities',3,@department_id),('CCNA 213','Introduction to Networks',3,@department_id),
    ('IT273','Web Systems Technologies',3,@department_id),('IT 293','Statistics and Probability',3,@department_id),('IT233','Object Oriented Programming',3,@department_id),
    ('IT213','Data Structures and Algorithms',3,@department_id),('IT 163','Computer Programming 2',3,@department_id),
    ('IT 123','Introduction to Human Computer Interaction',3,@department_id),('GEN. ED. 003','Readings in Philippine History',3,@department_id),
    ('GEN. ED. 007','The Contemporary World',3,@department_id),('IT 143','Discrete Mathematics',3,@department_id),('PATHFIT 122','Fitness Training',3,@department_id),
    ('GEN. ED. 010','Living in the IT Era',3,@department_id),('GEN. ED. 006','Ethics',3,@department_id),('NSTP 123','CWTS, LTS, MTS (Naval or Air Force)',3,@department_id),
    ('GEN ED 002','Understanding the Self',3,@department_id),('GEN ED 004','Mathematics in the Modern World',3,@department_id),
    ('MATH ENHANCE 1','College Algebra and Trigonometry',3,@department_id),('GEN ED 009','The Entrepreneurial Mind',3,@department_id),
    ('IT 134','Computer Programming 1',3,@department_id),('GEN ED 001','Purposive Communication',3,@department_id),
    ('DRR 113','Disaster Risk Reduction and Education in Emergencies',3,@department_id),('IT 113','Introduction to Computing',3,@department_id),
    ('PATHFIT 112','Movement Competency Training',3,@department_id),('NSTP 113','CWTS, LTS, MTS (Naval or Air Force)',3,@department_id);

INSERT IGNORE INTO subject_programs (subject_id, program_id)
SELECT subject_id, @program_id FROM subjects WHERE subject_code IN (
    'IT 303A','IT 303','IT 323','IT 363A','IT 353','IT 343A','IT 343','IT 363','CCNA 323','IT 383','IT 383A',
    'CCNA 313','IT 313','IT 373','IT 353A','IT 333','IT 373A','IT 393','CCNA 223','GEN. ED. 005','IT 263','GEN. ED. 011',
    'IT 243','PATHFIT 222','IT 223','GEN. ED. 08','IT253','RIZAL 001','PATHFIT 212','CCNA 213','IT273','IT 293','IT233','IT213',
    'IT 163','IT 123','GEN. ED. 003','GEN. ED. 007','IT 143','PATHFIT 122','GEN. ED. 010','GEN. ED. 006','NSTP 123','GEN ED 002',
    'GEN ED 004','MATH ENHANCE 1','GEN ED 009','IT 134','GEN ED 001','DRR 113','IT 113','PATHFIT 112','NSTP 113'
);

INSERT IGNORE INTO subject_offerings (subject_id, semester_id, accepts_petitions, is_regular_offered, min_petitioners)
SELECT s.subject_id, t.semester_id, 1, 0, 1
FROM subjects s
JOIN (
    SELECT 'IT 303A' code,'2025-2026' ay,'Summer' term UNION ALL SELECT 'IT 303','2025-2026','Summer'
    UNION ALL SELECT 'IT 323','2025-2026','2nd Semester' UNION ALL SELECT 'IT 363A','2025-2026','2nd Semester'
    UNION ALL SELECT 'IT 353','2024-2025','Summer'
    UNION ALL SELECT 'IT 343A','2024-2025','2nd Semester' UNION ALL SELECT 'IT 363A','2024-2025','2nd Semester'
    UNION ALL SELECT 'IT 343','2024-2025','2nd Semester' UNION ALL SELECT 'IT 363','2024-2025','2nd Semester'
    UNION ALL SELECT 'CCNA 323','2024-2025','2nd Semester' UNION ALL SELECT 'IT 383','2024-2025','2nd Semester'
    UNION ALL SELECT 'IT 383A','2024-2025','2nd Semester'
    UNION ALL SELECT 'CCNA 313','2024-2025','1st Semester' UNION ALL SELECT 'IT 313','2024-2025','1st Semester'
    UNION ALL SELECT 'IT 373','2024-2025','1st Semester' UNION ALL SELECT 'IT 353A','2024-2025','1st Semester'
    UNION ALL SELECT 'IT 353','2024-2025','1st Semester' UNION ALL SELECT 'IT 333','2024-2025','1st Semester'
    UNION ALL SELECT 'IT 373A','2024-2025','1st Semester' UNION ALL SELECT 'IT 393','2024-2025','1st Semester'
    UNION ALL SELECT 'CCNA 223','2023-2024','2nd Semester' UNION ALL SELECT 'GEN. ED. 005','2023-2024','2nd Semester'
    UNION ALL SELECT 'IT 263','2023-2024','2nd Semester' UNION ALL SELECT 'GEN. ED. 011','2023-2024','2nd Semester'
    UNION ALL SELECT 'IT 243','2023-2024','2nd Semester' UNION ALL SELECT 'PATHFIT 222','2023-2024','2nd Semester'
    UNION ALL SELECT 'IT 223','2023-2024','2nd Semester' UNION ALL SELECT 'GEN. ED. 08','2023-2024','2nd Semester'
    UNION ALL SELECT 'IT253','2023-2024','1st Semester' UNION ALL SELECT 'RIZAL 001','2023-2024','1st Semester'
    UNION ALL SELECT 'PATHFIT 212','2023-2024','1st Semester' UNION ALL SELECT 'CCNA 213','2023-2024','1st Semester'
    UNION ALL SELECT 'IT273','2023-2024','1st Semester' UNION ALL SELECT 'IT 293','2023-2024','1st Semester'
    UNION ALL SELECT 'IT233','2023-2024','1st Semester' UNION ALL SELECT 'IT213','2023-2024','1st Semester'
    UNION ALL SELECT 'IT 163','2022-2023','2nd Semester' UNION ALL SELECT 'IT 123','2022-2023','2nd Semester'
    UNION ALL SELECT 'GEN. ED. 003','2022-2023','2nd Semester' UNION ALL SELECT 'GEN. ED. 007','2022-2023','2nd Semester'
    UNION ALL SELECT 'IT 143','2022-2023','2nd Semester' UNION ALL SELECT 'PATHFIT 122','2022-2023','2nd Semester'
    UNION ALL SELECT 'GEN. ED. 010','2022-2023','2nd Semester' UNION ALL SELECT 'GEN. ED. 006','2022-2023','2nd Semester'
    UNION ALL SELECT 'NSTP 123','2022-2023','2nd Semester'
    UNION ALL SELECT 'GEN ED 002','2022-2023','1st Semester' UNION ALL SELECT 'GEN ED 004','2022-2023','1st Semester'
    UNION ALL SELECT 'MATH ENHANCE 1','2022-2023','1st Semester' UNION ALL SELECT 'GEN ED 009','2022-2023','1st Semester'
    UNION ALL SELECT 'IT 134','2022-2023','1st Semester' UNION ALL SELECT 'GEN ED 001','2022-2023','1st Semester'
    UNION ALL SELECT 'DRR 113','2022-2023','1st Semester' UNION ALL SELECT 'IT 113','2022-2023','1st Semester'
    UNION ALL SELECT 'PATHFIT 112','2022-2023','1st Semester' UNION ALL SELECT 'NSTP 113','2022-2023','1st Semester'
) catalog ON catalog.code=s.subject_code
JOIN semesters t ON t.academic_year=catalog.ay AND t.semester=catalog.term
WHERE s.is_active=1;

INSERT IGNORE INTO student_term_enrollments (student_id, semester_id, verified_at, status)
SELECT st.student_id, t.semester_id, UTC_TIMESTAMP(), 'enrolled'
FROM students st JOIN semesters t
WHERE st.program_id=@program_id AND t.academic_year IN ('2025-2026','2024-2025','2023-2024','2022-2023');

COMMIT;
