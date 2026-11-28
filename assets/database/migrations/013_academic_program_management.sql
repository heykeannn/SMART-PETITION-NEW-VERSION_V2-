-- ============================================================
-- PROJECT: Smart Petitioned Subject Management System (EVSU)
-- TITLE: Academic Program Management
-- MIGRATION ID: 013
-- DATABASE: evsu_petition_system
-- SOURCE FILE: migration_013_academic_programs.sql (pre-reorganization)
-- ============================================================
-- PURPOSE:
-- Adds program grouping metadata (category, sort_order, is_active), seeds the
-- EVSU department/program catalog, and preserves existing program IDs.
--
-- AFFECTED TABLES:
-- programs, departments, schema_versions
-- (uses temporary table tmp_evsu_programs)
--
-- DEPENDENCIES:
-- departments, programs, students, and subject_programs. Run through
-- tools/migrate_academic_programs.php.
--
-- EXECUTION NOTES:
-- Idempotent and transactional. Existing program_id values and all
-- student/petition references are preserved. Records version 13.
-- ============================================================
-- 013: EVSU academic program catalog.
-- Idempotent. Preserves existing program_id values and all student/petition references.
-- Adds only the metadata needed to group and activate/deactivate programs.

ALTER TABLE programs
    ADD COLUMN IF NOT EXISTS category VARCHAR(100) NOT NULL DEFAULT 'Uncategorized' AFTER program_name,
    ADD COLUMN IF NOT EXISTS sort_order INT NOT NULL DEFAULT 0 AFTER category,
    ADD COLUMN IF NOT EXISTS is_active BOOLEAN NOT NULL DEFAULT TRUE AFTER sort_order;

START TRANSACTION;

-- Academic departments used by the catalog. Existing departments are never renamed.
INSERT INTO departments (department_code, department_name)
SELECT seed.department_code, seed.department_name
FROM (
    SELECT 'ENG' AS department_code, 'College of Engineering' AS department_name
    UNION ALL SELECT 'ARCH', 'College of Architecture and Allied Disciplines'
    UNION ALL SELECT 'CAME', 'College of Accountancy, Management and Entrepreneurship'
    UNION ALL SELECT 'COED', 'College of Education'
    UNION ALL SELECT 'CAS', 'College of Arts and Sciences'
    UNION ALL SELECT 'CTA', 'College of Technology and Agriculture'
) seed
WHERE NOT EXISTS (SELECT 1 FROM departments d WHERE d.department_code = seed.department_code);

DROP TEMPORARY TABLE IF EXISTS tmp_evsu_programs;
CREATE TEMPORARY TABLE tmp_evsu_programs (
    program_code VARCHAR(30) NOT NULL PRIMARY KEY,
    program_name VARCHAR(150) NOT NULL,
    category VARCHAR(100) NOT NULL,
    sort_order INT NOT NULL,
    department_code VARCHAR(30) NOT NULL
) ENGINE=InnoDB;

INSERT INTO tmp_evsu_programs (program_code, program_name, category, sort_order, department_code) VALUES
('BSIT',    'Bachelor of Science in Information Technology',              'Engineering & Information Technology', 10,  'ENG'),
('BSCE',    'Bachelor of Science in Civil Engineering',                   'Engineering & Information Technology', 20,  'ENG'),
('BSChE',   'Bachelor of Science in Chemical Engineering',                'Engineering & Information Technology', 30,  'ENG'),
('BSEE',    'Bachelor of Science in Electrical Engineering',              'Engineering & Information Technology', 40,  'ENG'),
('BSECE',   'Bachelor of Science in Electronics Engineering',             'Engineering & Information Technology', 50,  'ENG'),
('BSGE',    'Bachelor of Science in Geodetic Engineering',                'Engineering & Information Technology', 60,  'ENG'),
('BSIE',    'Bachelor of Science in Industrial Engineering',              'Engineering & Information Technology', 70,  'ENG'),
('BSME',    'Bachelor of Science in Mechanical Engineering',              'Engineering & Information Technology', 80,  'ENG'),
('BSAr',    'Bachelor of Science in Architecture',                        'Architecture & Allied Disciplines',    90,  'ARCH'),
('BSID',    'Bachelor of Science in Interior Design',                     'Architecture & Allied Disciplines',    100, 'ARCH'),
('BSA-ACC', 'Bachelor of Science in Accountancy',                         'Accountancy, Management & Entrepreneurship', 110, 'CAME'),
('BSE',     'Bachelor of Science in Entrepreneurship',                    'Accountancy, Management & Entrepreneurship', 120, 'CAME'),
('BSHM',    'Bachelor of Science in Hospitality Management',              'Accountancy, Management & Entrepreneurship', 130, 'CAME'),
('BSM',     'Bachelor of Science in Marketing',                           'Accountancy, Management & Entrepreneurship', 140, 'CAME'),
('BSOA',    'Bachelor of Science in Office Administration',               'Accountancy, Management & Entrepreneurship', 150, 'CAME'),
('BEED',    'Bachelor in Elementary Education',                           'Education',                            160, 'COED'),
('BSEd',    'Bachelor of Secondary Education',                            'Education',                            170, 'COED'),
('BCAEd',   'Bachelor of Culture & Arts Education',                       'Education',                            180, 'COED'),
('BPEd',    'Bachelor of Physical Education',                             'Education',                            190, 'COED'),
('BTVTEd',  'Bachelor of Technical-Vocational Teacher Education',         'Education',                            200, 'COED'),
('BTLEd',   'Bachelor of Technology & Livelihood Education',              'Education',                            210, 'COED'),
('DTS',     'Diploma in Teaching Secondary',                              'Education',                            220, 'COED'),
('BAEL',    'Bachelor of Arts in English Language',                       'Arts & Sciences',                      230, 'CAS'),
('BAFil',   'Batsilyer ng Sining sa Filipino',                            'Arts & Sciences',                      240, 'CAS'),
('BHumServ','Bachelor in Human Services',                                 'Arts & Sciences',                      250, 'CAS'),
('BSChem',  'Bachelor of Science in Chemistry',                           'Arts & Sciences',                      260, 'CAS'),
('BSEcon',  'Bachelor of Science in Economics',                           'Arts & Sciences',                      270, 'CAS'),
('BSES',    'Bachelor of Science in Environmental Science',               'Arts & Sciences',                      280, 'CAS'),
('BSMath',  'Bachelor of Science in Mathematics',                         'Arts & Sciences',                      290, 'CAS'),
('BSStat',  'Bachelor of Science in Statistics',                          'Arts & Sciences',                      300, 'CAS'),
('BSND',    'Bachelor of Science in Nutrition & Dietetics',               'Technology & Agriculture',             310, 'CTA'),
('BIndTech','Bachelor of Industrial Technology',                          'Technology & Agriculture',             320, 'CTA'),
('BSMT',    'Bachelor of Science in Mechanical Technology',               'Technology & Agriculture',             330, 'CTA'),
('BSHRT',   'Bachelor of Science in Hotel and Restaurant Technology',     'Technology & Agriculture',             340, 'CTA'),
('BSA-AGR', 'Bachelor of Science in Agriculture',                         'Technology & Agriculture',             350, 'CTA');

-- Convert the existing demo BSIT row in place when no canonical BSIT exists.
UPDATE programs p
LEFT JOIN programs existing ON existing.program_code = 'BSIT' AND existing.program_id <> p.program_id
SET p.program_code = 'BSIT',
    p.program_name = 'Bachelor of Science in Information Technology',
    p.category = 'Engineering & Information Technology',
    p.sort_order = 10
WHERE (p.program_code = 'DEMO-BSIT'
    OR p.program_name = 'Demo Bachelor of Science in Information Technology')
    AND existing.program_id IS NULL;

-- The CLI runner rejects conflicting demo/canonical rows before this transaction.
-- Never retire referenced programs automatically.

-- Insert missing programs. Skip by code and by name to prevent duplicate entries.
INSERT INTO programs (department_id, program_code, program_name, category, sort_order, is_active)
SELECT d.department_id, t.program_code, t.program_name, t.category, t.sort_order, 1
FROM tmp_evsu_programs t
JOIN departments d ON d.department_code = t.department_code
WHERE NOT EXISTS (SELECT 1 FROM programs p WHERE p.program_code = t.program_code)
  AND NOT EXISTS (SELECT 1 FROM programs p2 WHERE p2.program_name = t.program_name);

-- Normalize metadata for canonical rows. Names are matched too so a pre-existing
-- program with the same official name but a legacy code stays grouped correctly.
UPDATE programs p JOIN tmp_evsu_programs t ON t.program_code = p.program_code
SET p.category = t.category, p.sort_order = t.sort_order;

UPDATE programs p JOIN tmp_evsu_programs t ON t.program_name = p.program_name
SET p.category = t.category, p.sort_order = t.sort_order;

DROP TEMPORARY TABLE IF EXISTS tmp_evsu_programs;

INSERT IGNORE INTO schema_versions (version) VALUES (13);

COMMIT;
