-- ============================================================
-- PROJECT: Smart Petitioned Subject Management System (EVSU)
-- TITLE: Version 2 Schema Proposal (Historical Review Draft)
-- MIGRATION ID: n/a (not an upgrade)
-- DATABASE: caller-selected empty database
-- SOURCE FILE: schema_v2.sql (pre-reorganization)
-- ============================================================
-- PURPOSE:
-- Preserves a separate 24-table design proposal for review and comparison.
-- It changes the account, petition, assessment, payment, and audit contracts.
--
-- AFFECTED TABLES:
-- 24 tables including users, petitions, petition_students, assessments,
-- student_assessments, payments, classes, auth_challenges, notifications,
-- and audit_logs (see CREATE TABLE statements below).
--
-- DEPENDENCIES:
-- MariaDB 10.4. No database is selected; select a new empty database first.
--
-- EXECUTION NOTES:
-- DO NOT import over the canonical schema or existing data. This is not a
-- migration and does not connect the current PHP pages. Retained for audit.
-- ============================================================
-- REVIEW DRAFT: fresh database only; this is not a migration of schema.sql.
-- Select an EMPTY database before importing. No database is selected here.
-- Targets MariaDB 10.4 (the local XAMPP engine). See README.md for assumptions.
-- Keep application/database connections in UTC; display dates in local time.
SET NAMES utf8mb4;
SET time_zone = '+00:00';

CREATE TABLE departments (
    department_id INT AUTO_INCREMENT PRIMARY KEY,
    department_code VARCHAR(30) NOT NULL UNIQUE,
    department_name VARCHAR(150) NOT NULL UNIQUE,
    is_active BOOLEAN NOT NULL DEFAULT TRUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE programs (
    program_id INT AUTO_INCREMENT PRIMARY KEY,
    department_id INT NOT NULL,
    program_code VARCHAR(30) NOT NULL UNIQUE,
    program_name VARCHAR(150) NOT NULL,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    FOREIGN KEY (department_id) REFERENCES departments(department_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(254) NOT NULL UNIQUE,
    username VARCHAR(100) UNIQUE,
    password_hash VARCHAR(255), -- NULL for students using email OTP only.
    role ENUM('student','department_head','faculty','accounting','cashier',
        'campus_director','vpaa','university_president','registrar','superadmin') NOT NULL,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    email_verified_at DATETIME NULL,
    last_login_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_users_role_active (role, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE students (
    student_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL UNIQUE,
    student_number VARCHAR(30) NOT NULL UNIQUE,
    first_name VARCHAR(100) NOT NULL,
    middle_name VARCHAR(100),
    last_name VARCHAR(100) NOT NULL,
    program_id INT NOT NULL,
    year_level SMALLINT NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(user_id),
    FOREIGN KEY (program_id) REFERENCES programs(program_id),
    CHECK (year_level > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE employees (
    employee_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL UNIQUE,
    employee_number VARCHAR(30) NOT NULL UNIQUE,
    first_name VARCHAR(100) NOT NULL,
    middle_name VARCHAR(100),
    last_name VARCHAR(100) NOT NULL,
    position VARCHAR(100) NOT NULL,
    department_id INT NULL, -- Central offices may have no academic department.
    FOREIGN KEY (user_id) REFERENCES users(user_id),
    FOREIGN KEY (department_id) REFERENCES departments(department_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE faculty_profiles (
    faculty_id INT PRIMARY KEY,
    academic_rank VARCHAR(100) NOT NULL,
    hourly_rate DECIMAL(12,2) NULL DEFAULT NULL,
    -- Existing teaching load outside this petition system, in class sections.
    external_load_count INT NOT NULL DEFAULT 0,
    FOREIGN KEY (faculty_id) REFERENCES employees(employee_id),
    CHECK (hourly_rate >= 0),
    CHECK (external_load_count >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE semesters (
    semester_id INT AUTO_INCREMENT PRIMARY KEY,
    academic_year VARCHAR(20) NOT NULL,
    semester ENUM('1st Semester','2nd Semester','Summer') NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    petition_open_at DATETIME NULL,
    petition_close_at DATETIME NULL,
    is_active BOOLEAN NOT NULL DEFAULT FALSE,
    UNIQUE (academic_year, semester),
    CHECK (end_date >= start_date),
    CHECK (petition_open_at IS NULL OR petition_close_at IS NULL
        OR petition_close_at >= petition_open_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE student_term_enrollments (
    student_id INT NOT NULL,
    semester_id INT NOT NULL,
    status ENUM('enrolled','withdrawn','completed') NOT NULL DEFAULT 'enrolled',
    verified_by INT NOT NULL,
    verified_at DATETIME NOT NULL,
    PRIMARY KEY (student_id, semester_id),
    FOREIGN KEY (student_id) REFERENCES students(student_id),
    FOREIGN KEY (semester_id) REFERENCES semesters(semester_id),
    FOREIGN KEY (verified_by) REFERENCES employees(employee_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE subjects (
    subject_id INT AUTO_INCREMENT PRIMARY KEY,
    subject_code VARCHAR(30) NOT NULL UNIQUE,
    subject_name VARCHAR(150) NOT NULL,
    units DECIMAL(4,1) NOT NULL,
    subject_type ENUM('lecture','laboratory','lecture_laboratory') NOT NULL,
    department_id INT NOT NULL,
    description TEXT,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    FOREIGN KEY (department_id) REFERENCES departments(department_id),
    CHECK (units > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE subject_programs (
    subject_id INT NOT NULL,
    program_id INT NOT NULL,
    PRIMARY KEY (subject_id, program_id),
    FOREIGN KEY (subject_id) REFERENCES subjects(subject_id),
    FOREIGN KEY (program_id) REFERENCES programs(program_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE subject_offerings (
    subject_id INT NOT NULL,
    semester_id INT NOT NULL,
    is_regular_offered BOOLEAN NOT NULL,
    accepts_petitions BOOLEAN NOT NULL DEFAULT FALSE,
    min_petitioners INT NOT NULL DEFAULT 8, -- Provisional rule from the UI.
    PRIMARY KEY (subject_id, semester_id),
    FOREIGN KEY (subject_id) REFERENCES subjects(subject_id),
    FOREIGN KEY (semester_id) REFERENCES semesters(semester_id),
    CHECK (min_petitioners > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One SHARED group per subject and term. Each student's application is below.
CREATE TABLE petitions (
    petition_id INT AUTO_INCREMENT PRIMARY KEY,
    reference_no VARCHAR(50) NOT NULL UNIQUE,
    subject_id INT NOT NULL,
    semester_id INT NOT NULL,
    petitioner_id INT NOT NULL, -- Student who started the group.
    min_petitioners INT NOT NULL, -- Snapshot of offering policy when created.
    status ENUM('gathering','under_review','awaiting_payment','approved',
        'rejected','cancelled','class_activated','completed') NOT NULL DEFAULT 'gathering',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE (subject_id, semester_id),
    FOREIGN KEY (subject_id, semester_id)
        REFERENCES subject_offerings(subject_id, semester_id),
    FOREIGN KEY (petitioner_id) REFERENCES students(student_id),
    CHECK (min_petitioners > 0),
    INDEX idx_petitions_term_status (semester_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE petition_students (
    petition_student_id INT AUTO_INCREMENT PRIMARY KEY,
    petition_id INT NOT NULL,
    student_id INT NOT NULL,
    declared_grade VARCHAR(10) NOT NULL, -- Allowed grades are a backend policy.
    reason TEXT,
    eligibility_status ENUM('pending','eligible','ineligible') NOT NULL DEFAULT 'pending',
    eligibility_remarks TEXT,
    reviewed_by INT NULL,
    reviewed_at DATETIME NULL,
    membership_status ENUM('active','withdrawn') NOT NULL DEFAULT 'active',
    joined_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    withdrawn_at DATETIME NULL,
    UNIQUE (petition_id, student_id),
    FOREIGN KEY (petition_id) REFERENCES petitions(petition_id),
    FOREIGN KEY (student_id) REFERENCES students(student_id),
    FOREIGN KEY (reviewed_by) REFERENCES employees(employee_id),
    CHECK (eligibility_status = 'pending' OR (reviewed_by IS NOT NULL AND reviewed_at IS NOT NULL)),
    CHECK ((membership_status = 'active' AND withdrawn_at IS NULL)
        OR (membership_status = 'withdrawn' AND withdrawn_at IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Multiple submissions retain evidence history. OCR results alone are not approval.
CREATE TABLE petition_requirements (
    requirement_id INT AUTO_INCREMENT PRIMARY KEY,
    petition_student_id INT NOT NULL,
    requirement_name VARCHAR(150) NOT NULL,
    storage_key VARCHAR(255) NOT NULL UNIQUE, -- Private storage, not a public URL.
    original_filename VARCHAR(255) NOT NULL,
    mime_type VARCHAR(100) NOT NULL,
    file_size_bytes BIGINT NOT NULL,
    sha256 CHAR(64) NOT NULL,
    declared_grade_snapshot VARCHAR(10) NOT NULL,
    ocr_status ENUM('pending','processed','failed','not_required') NOT NULL DEFAULT 'pending',
    detected_grade VARCHAR(10),
    ocr_confidence DECIMAL(5,4) NULL,
    status ENUM('submitted','verified','rejected','superseded') NOT NULL DEFAULT 'submitted',
    verification_remarks TEXT,
    verified_by INT NULL,
    submitted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    verified_at DATETIME NULL,
    FOREIGN KEY (petition_student_id) REFERENCES petition_students(petition_student_id),
    FOREIGN KEY (verified_by) REFERENCES employees(employee_id),
    CHECK (file_size_bytes > 0),
    CHECK (ocr_confidence IS NULL OR ocr_confidence BETWEEN 0 AND 1),
    CHECK (status NOT IN ('verified','rejected') OR (verified_by IS NOT NULL AND verified_at IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Insert an ordered set of steps for each group after workflow policy is agreed.
-- sequence_no is a snapshot: changing policy must not reorder existing approvals.
CREATE TABLE petition_approvals (
    approval_id INT AUTO_INCREMENT PRIMARY KEY,
    petition_id INT NOT NULL,
    sequence_no SMALLINT NOT NULL,
    approval_level ENUM('department_head','faculty','accounting','cashier',
        'campus_director','vpaa','university_president','registrar') NOT NULL,
    assigned_to INT NULL,
    approver_id INT NULL, -- Actual actor; pending steps need not have an actor.
    status ENUM('waiting','pending','approved','rejected') NOT NULL DEFAULT 'waiting',
    remarks TEXT,
    acted_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (petition_id, sequence_no),
    UNIQUE (petition_id, approval_level),
    FOREIGN KEY (petition_id) REFERENCES petitions(petition_id),
    FOREIGN KEY (assigned_to) REFERENCES employees(employee_id),
    FOREIGN KEY (approver_id) REFERENCES employees(employee_id),
    CHECK (sequence_no > 0),
    CHECK ((status IN ('waiting','pending') AND approver_id IS NULL AND acted_at IS NULL)
        OR (status IN ('approved','rejected') AND approver_id IS NOT NULL AND acted_at IS NOT NULL)),
    INDEX idx_approval_queue (approval_level, status, assigned_to)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE faculty_assignments (
    assignment_id INT AUTO_INCREMENT PRIMARY KEY,
    petition_id INT NOT NULL,
    faculty_id INT NOT NULL,
    assigned_by INT NOT NULL,
    status ENUM('assigned','accepted','declined','replaced','completed') NOT NULL DEFAULT 'assigned',
    remarks TEXT,
    assigned_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    responded_at DATETIME NULL,
    -- A nullable generated key allows history but prevents two current instructors.
    current_petition_id INT GENERATED ALWAYS AS
        (CASE WHEN status IN ('assigned','accepted') THEN petition_id ELSE NULL END) STORED,
    UNIQUE (current_petition_id),
    FOREIGN KEY (petition_id) REFERENCES petitions(petition_id),
    FOREIGN KEY (faculty_id) REFERENCES faculty_profiles(faculty_id),
    FOREIGN KEY (assigned_by) REFERENCES employees(employee_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Versioned group assessment. The actual fee formula is not assumed here.
CREATE TABLE assessments (
    assessment_id INT AUTO_INCREMENT PRIMARY KEY,
    petition_id INT NOT NULL,
    revision_no INT NOT NULL,
    faculty_id INT NOT NULL,
    hourly_rate_snapshot DECIMAL(12,2) NOT NULL,
    teaching_hours DECIMAL(8,2) NOT NULL,
    additional_fees DECIMAL(12,2) NOT NULL DEFAULT 0,
    total_fee DECIMAL(12,2) NOT NULL,
    participant_count INT NOT NULL,
    calculation_notes TEXT NOT NULL,
    status ENUM('draft','issued','superseded','cancelled') NOT NULL DEFAULT 'draft',
    created_by INT NOT NULL,
    issued_at DATETIME NULL,
    due_date DATE NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    current_petition_id INT GENERATED ALWAYS AS
        (CASE WHEN status = 'issued' THEN petition_id ELSE NULL END) STORED,
    UNIQUE (current_petition_id),
    UNIQUE (petition_id, revision_no),
    UNIQUE (assessment_id, petition_id),
    FOREIGN KEY (petition_id) REFERENCES petitions(petition_id),
    FOREIGN KEY (faculty_id) REFERENCES faculty_profiles(faculty_id),
    FOREIGN KEY (created_by) REFERENCES employees(employee_id),
    CHECK (revision_no > 0 AND participant_count > 0),
    CHECK (hourly_rate_snapshot >= 0 AND teaching_hours > 0 AND additional_fees >= 0 AND total_fee >= 0),
    CHECK (status <> 'issued' OR issued_at IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE student_assessments (
    student_assessment_id INT AUTO_INCREMENT PRIMARY KEY,
    assessment_id INT NOT NULL,
    petition_id INT NOT NULL,
    student_id INT NOT NULL,
    amount_due DECIMAL(12,2) NOT NULL,
    UNIQUE (assessment_id, student_id),
    FOREIGN KEY (assessment_id, petition_id) REFERENCES assessments(assessment_id, petition_id),
    FOREIGN KEY (petition_id, student_id) REFERENCES petition_students(petition_id, student_id),
    CHECK (amount_due >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Each row is one receipt applied to one student's assessment; multiple receipts
-- support installments. Receipt numbers are assumed unique across this system.
CREATE TABLE payments (
    payment_id INT AUTO_INCREMENT PRIMARY KEY,
    student_assessment_id INT NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    payment_reference VARCHAR(100) NOT NULL UNIQUE,
    payment_status ENUM('pending','verified','rejected','voided') NOT NULL DEFAULT 'pending',
    recorded_by INT NOT NULL,
    paid_at DATETIME NOT NULL,
    verified_by INT NULL,
    verified_at DATETIME NULL,
    remarks TEXT,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (student_assessment_id) REFERENCES student_assessments(student_assessment_id),
    FOREIGN KEY (recorded_by) REFERENCES employees(employee_id),
    FOREIGN KEY (verified_by) REFERENCES employees(employee_id),
    CHECK (amount > 0),
    CHECK (payment_status NOT IN ('verified','rejected','voided')
        OR (verified_by IS NOT NULL AND verified_at IS NOT NULL)),
    INDEX idx_payment_balance (student_assessment_id, payment_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE classes (
    class_id INT AUTO_INCREMENT PRIMARY KEY,
    petition_id INT NOT NULL UNIQUE,
    faculty_id INT NOT NULL,
    section VARCHAR(30) NOT NULL,
    room VARCHAR(50),
    schedule VARCHAR(255),
    status ENUM('formed','active','completed','cancelled') NOT NULL DEFAULT 'formed',
    created_by INT NOT NULL,
    activated_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (class_id, petition_id),
    FOREIGN KEY (petition_id) REFERENCES petitions(petition_id),
    FOREIGN KEY (faculty_id) REFERENCES faculty_profiles(faculty_id),
    FOREIGN KEY (created_by) REFERENCES employees(employee_id),
    CHECK (status <> 'active' OR activated_at IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE class_students (
    class_student_id INT AUTO_INCREMENT PRIMARY KEY,
    class_id INT NOT NULL,
    petition_id INT NOT NULL,
    student_id INT NOT NULL,
    status ENUM('enrolled','dropped','completed') NOT NULL DEFAULT 'enrolled',
    enrolled_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (class_id, student_id),
    FOREIGN KEY (class_id, petition_id) REFERENCES classes(class_id, petition_id),
    FOREIGN KEY (petition_id, student_id) REFERENCES petition_students(petition_id, student_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE auth_challenges (
    challenge_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    purpose ENUM('student_login','password_reset','email_verification') NOT NULL,
    token_hash VARCHAR(255) NOT NULL, -- Never store plaintext OTPs/reset tokens.
    attempt_count SMALLINT NOT NULL DEFAULT 0,
    max_attempts SMALLINT NOT NULL DEFAULT 5,
    expires_at DATETIME NOT NULL,
    consumed_at DATETIME NULL,
    revoked_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id),
    CHECK (attempt_count >= 0 AND max_attempts > 0 AND attempt_count <= max_attempts),
    INDEX idx_challenges_user_purpose (user_id, purpose, expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notifications (
    notification_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    petition_id INT NULL,
    notification_type VARCHAR(50) NOT NULL,
    title VARCHAR(150) NOT NULL,
    message TEXT NOT NULL,
    read_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id),
    FOREIGN KEY (petition_id) REFERENCES petitions(petition_id),
    INDEX idx_notifications_inbox (user_id, read_at, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Append-only by backend policy. Do not log passwords, OTPs, or document contents.
CREATE TABLE audit_logs (
    audit_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    actor_user_id INT NULL, -- NULL for unauthenticated/system events.
    petition_id INT NULL,
    action VARCHAR(100) NOT NULL,
    entity_type VARCHAR(50) NOT NULL,
    entity_id VARCHAR(100),
    details TEXT,
    ip_address VARCHAR(45),
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (actor_user_id) REFERENCES users(user_id),
    FOREIGN KEY (petition_id) REFERENCES petitions(petition_id),
    INDEX idx_audit_actor_time (actor_user_id, created_at),
    INDEX idx_audit_entity (entity_type, entity_id),
    INDEX idx_audit_time (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
