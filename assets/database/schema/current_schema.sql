-- ============================================================
-- PROJECT: Smart Petitioned Subject Management System (EVSU)
-- TITLE: Canonical Current Schema
-- MIGRATION ID: n/a (fresh-install baseline)
-- DATABASE: evsu_petition_system
-- SOURCE FILE: schema.sql (pre-reorganization)
-- ============================================================
-- PURPOSE:
-- Authoritative fresh-install schema for the current PHP application,
-- including student OTP/password login, employee login, petitions, approvals,
-- assessments, payments, notifications, and audit logging.
--
-- AFFECTED TABLES (28):
-- schema_versions, departments, programs, users, employees, faculty_profiles,
-- students, official_student_roster, student_otps, auth_rate_limits,
-- system_settings, semesters, subjects, subject_programs, subject_offerings,
-- student_term_enrollments, petition_groups, petitions, petition_group_members,
-- petition_documents, petition_approvals, petition_administrative_actions,
-- notifications, fee_assessments, payments, audit_logs, faculty_subjects,
-- group_assessments
--
-- DEPENDENCIES:
-- MySQL 8.0.16+ / MariaDB 10.4+. Empty database only. Prefer
-- tools/setup.php install, which refuses to overwrite existing tables.
--
-- EXECUTION NOTES:
-- Creates and selects evsu_petition_system; tools/setup.php replaces that name
-- with DB_DATABASE. Seeds schema version rows 1, 2, 3, 8, 9, 10, 11, 12, and
-- 16. The 13-15 structures are present, but their version rows are not seeded
-- here. Contains no accounts or production records. See
-- documentation/DATABASE_SCHEMA_AUDIT.md for active-database drift.
-- ============================================================
-- Canonical schema: MySQL 8.0.16+ / MariaDB 10.4+. EMPTY database only.
-- Prefer tools/setup.php install: it refuses to overwrite existing tables.
CREATE DATABASE IF NOT EXISTS evsu_petition_system CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE evsu_petition_system;
SET NAMES utf8mb4;
SET time_zone = '+00:00';
CREATE TABLE schema_versions (version INT PRIMARY KEY, installed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB;
CREATE TABLE departments (
 department_id INT AUTO_INCREMENT PRIMARY KEY,
 department_code VARCHAR(30) NOT NULL UNIQUE, department_name VARCHAR(150) NOT NULL UNIQUE
) ENGINE=InnoDB;
CREATE TABLE programs (
 program_id INT AUTO_INCREMENT PRIMARY KEY, department_id INT NOT NULL,
 program_code VARCHAR(30) NOT NULL UNIQUE, program_name VARCHAR(150) NOT NULL,
 category VARCHAR(100) NOT NULL DEFAULT 'Uncategorized', sort_order INT NOT NULL DEFAULT 0,
 is_active BOOLEAN NOT NULL DEFAULT TRUE,
 FOREIGN KEY (department_id) REFERENCES departments(department_id)
) ENGINE=InnoDB;
-- Common identity: employees/students reference one account; no duplicate credentials.
CREATE TABLE users (
 user_id INT AUTO_INCREMENT PRIMARY KEY,
 email VARCHAR(254) NOT NULL UNIQUE, username VARCHAR(100) UNIQUE, password_hash VARCHAR(255),
 role ENUM('student','department_head','faculty','superadmin','accounting','campus_director','vpaa','university_president') NOT NULL,
 is_active BOOLEAN NOT NULL DEFAULT TRUE, auth_version INT NOT NULL DEFAULT 1,
 must_change_password BOOLEAN NOT NULL DEFAULT FALSE,
 email_verified_at DATETIME NULL, last_login_at DATETIME NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CHECK (role='student' OR (password_hash IS NOT NULL AND username IS NOT NULL)),
 INDEX idx_user_role (role, is_active)
) ENGINE=InnoDB;
CREATE TABLE employees (
 employee_id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL UNIQUE,
 employee_number VARCHAR(30) NOT NULL UNIQUE, first_name VARCHAR(100) NOT NULL, last_name VARCHAR(100) NOT NULL,
 department_id INT NULL,
 FOREIGN KEY (user_id) REFERENCES users(user_id), FOREIGN KEY (department_id) REFERENCES departments(department_id)
) ENGINE=InnoDB;
CREATE TABLE faculty_profiles (
 faculty_id INT PRIMARY KEY,
 academic_rank VARCHAR(100) NOT NULL,
 hourly_rate DECIMAL(12,2) NULL DEFAULT NULL,
 external_load_count INT NOT NULL DEFAULT 0,
 FOREIGN KEY (faculty_id) REFERENCES employees(employee_id) ON DELETE CASCADE,
 CHECK (hourly_rate >= 0), CHECK (external_load_count >= 0)
) ENGINE=InnoDB;
CREATE TABLE students (
 student_id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL UNIQUE,
 student_number VARCHAR(30) NOT NULL UNIQUE, first_name VARCHAR(100) NOT NULL, last_name VARCHAR(100) NOT NULL,
 middle_name VARCHAR(100) NULL,
 program_id INT NOT NULL, year_level SMALLINT NOT NULL,
 FOREIGN KEY (user_id) REFERENCES users(user_id), FOREIGN KEY (program_id) REFERENCES programs(program_id), CHECK (year_level > 0)
) ENGINE=InnoDB;
CREATE TABLE official_student_roster (
 student_number VARCHAR(30) NOT NULL PRIMARY KEY, email VARCHAR(254) NOT NULL UNIQUE,
 is_active BOOLEAN NOT NULL DEFAULT TRUE,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 INDEX idx_official_roster_active (is_active)
) ENGINE=InnoDB;
CREATE TABLE student_otps (
 challenge_id CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY, student_id INT NULL,
 email VARCHAR(254) NULL, purpose ENUM('login','registration','password_reset') NOT NULL DEFAULT 'login',
 otp_hash VARCHAR(255) NOT NULL, attempts SMALLINT NOT NULL DEFAULT 0, expires_at DATETIME NOT NULL,
 consumed_at DATETIME NULL, revoked_at DATETIME NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (student_id) REFERENCES students(student_id), CHECK (attempts BETWEEN 0 AND 5),
 INDEX idx_otp_student (student_id, expires_at), INDEX idx_otp_registration_email (email, purpose)
) ENGINE=InnoDB;
CREATE TABLE auth_rate_limits (
 bucket_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 hits INT NOT NULL DEFAULT 0, expires_at DATETIME NOT NULL, INDEX idx_rate_expiry (expires_at)
) ENGINE=InnoDB;
CREATE TABLE system_settings (
 setting_key VARCHAR(100) NOT NULL PRIMARY KEY,
 setting_value VARCHAR(255) NOT NULL,
 updated_by INT NULL,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY (updated_by) REFERENCES users(user_id)
) ENGINE=InnoDB;
INSERT INTO system_settings (setting_key, setting_value) VALUES ('require_evsu_email', '1');
CREATE TABLE semesters (
 semester_id INT AUTO_INCREMENT PRIMARY KEY, academic_year VARCHAR(20) NOT NULL,
 semester ENUM('1st Semester','2nd Semester','Summer') NOT NULL, is_active BOOLEAN NOT NULL DEFAULT FALSE,
 petition_open_at DATETIME NOT NULL, petition_close_at DATETIME NOT NULL,
 UNIQUE (academic_year, semester), CHECK (petition_close_at > petition_open_at)
) ENGINE=InnoDB;
CREATE TABLE subjects (
 subject_id INT AUTO_INCREMENT PRIMARY KEY, subject_code VARCHAR(30) NOT NULL UNIQUE,
 subject_name VARCHAR(150) NOT NULL, units DECIMAL(4,1) NOT NULL, department_id INT NOT NULL,
 is_active BOOLEAN NOT NULL DEFAULT TRUE,
 FOREIGN KEY (department_id) REFERENCES departments(department_id), CHECK (units > 0)
) ENGINE=InnoDB;
CREATE TABLE subject_programs (
 subject_id INT NOT NULL, program_id INT NOT NULL, PRIMARY KEY (subject_id, program_id),
 FOREIGN KEY (subject_id) REFERENCES subjects(subject_id), FOREIGN KEY (program_id) REFERENCES programs(program_id)
) ENGINE=InnoDB;
CREATE TABLE subject_offerings (
 subject_id INT NOT NULL, semester_id INT NOT NULL, accepts_petitions BOOLEAN NOT NULL DEFAULT FALSE,
 -- Deprecated compatibility field. Actual participation count does not govern approval.
 is_regular_offered BOOLEAN NOT NULL DEFAULT TRUE, min_petitioners INT NOT NULL DEFAULT 1,
 PRIMARY KEY (subject_id, semester_id), FOREIGN KEY (subject_id) REFERENCES subjects(subject_id),
 FOREIGN KEY (semester_id) REFERENCES semesters(semester_id), CHECK (min_petitioners > 0)
) ENGINE=InnoDB;
CREATE TABLE student_term_enrollments (
 student_id INT NOT NULL, semester_id INT NOT NULL, verified_at DATETIME NOT NULL,
 status ENUM('enrolled','withdrawn','completed') NOT NULL DEFAULT 'enrolled',
 PRIMARY KEY (student_id, semester_id), FOREIGN KEY (student_id) REFERENCES students(student_id),
 FOREIGN KEY (semester_id) REFERENCES semesters(semester_id)
) ENGINE=InnoDB;
CREATE TABLE petition_groups (
 group_id INT AUTO_INCREMENT PRIMARY KEY, reference_no VARCHAR(50) NOT NULL UNIQUE,
 subject_id INT NOT NULL, semester_id INT NOT NULL, min_petitioners INT NOT NULL DEFAULT 1,
 status ENUM('pending','under_review','approved','awaiting_payment','rejected','cancelled','completed') NOT NULL DEFAULT 'pending',
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE (subject_id, semester_id), UNIQUE (group_id, subject_id, semester_id),
 FOREIGN KEY (subject_id, semester_id) REFERENCES subject_offerings(subject_id, semester_id), CHECK (min_petitioners > 0)
) ENGINE=InnoDB;
CREATE TABLE petitions (
 petition_id INT AUTO_INCREMENT PRIMARY KEY, reference_no VARCHAR(50) NOT NULL UNIQUE,
 group_id INT NOT NULL, student_id INT NOT NULL, subject_id INT NOT NULL, semester_id INT NOT NULL,
 declared_grade VARCHAR(10) NOT NULL, reason TEXT,
 status ENUM('pending','under_review','approved','rejected','cancelled','completed') NOT NULL DEFAULT 'pending',
 active_student_id INT GENERATED ALWAYS AS (CASE WHEN status IN ('pending','under_review','approved') THEN student_id ELSE NULL END) STORED,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE (active_student_id, subject_id, semester_id), UNIQUE (petition_id, group_id, student_id),
 FOREIGN KEY (group_id, subject_id, semester_id) REFERENCES petition_groups(group_id, subject_id, semester_id),
 FOREIGN KEY (student_id, semester_id) REFERENCES student_term_enrollments(student_id, semester_id),
 INDEX idx_petition_student (student_id, created_at)
) ENGINE=InnoDB;
CREATE TABLE petition_group_members (
 group_id INT NOT NULL, student_id INT NOT NULL, petition_id INT NOT NULL UNIQUE,
 joined_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (group_id, student_id),
 FOREIGN KEY (petition_id, group_id, student_id) REFERENCES petitions(petition_id, group_id, student_id)
) ENGINE=InnoDB;
CREATE TABLE petition_documents (
 document_id INT AUTO_INCREMENT PRIMARY KEY, petition_id INT NOT NULL, storage_key VARCHAR(100) NOT NULL UNIQUE,
 original_filename VARCHAR(255) NOT NULL, mime_type VARCHAR(100) NOT NULL, file_size INT NOT NULL, sha256 CHAR(64) NOT NULL,
 status ENUM('pending','verified','rejected') NOT NULL DEFAULT 'pending',
 ocr_status ENUM('not_processed','processed','failed') NOT NULL DEFAULT 'not_processed',
 verified_by INT NULL, verified_at DATETIME NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (petition_id) REFERENCES petitions(petition_id), FOREIGN KEY (verified_by) REFERENCES employees(employee_id),
 CHECK (file_size BETWEEN 1 AND 5242880), CHECK (status='pending' OR (verified_by IS NOT NULL AND verified_at IS NOT NULL))
) ENGINE=InnoDB;
CREATE TABLE petition_approvals (
 approval_id INT AUTO_INCREMENT PRIMARY KEY, group_id INT NOT NULL, sequence_no SMALLINT NOT NULL,
 approval_role ENUM('department_head','accounting','campus_director','vpaa','university_president') NOT NULL,
 approver_id INT NULL, status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending', remarks TEXT, acted_at DATETIME NULL,
 UNIQUE (group_id, sequence_no), FOREIGN KEY (group_id) REFERENCES petition_groups(group_id),
 FOREIGN KEY (approver_id) REFERENCES employees(employee_id),
 CHECK (status='pending' OR (approver_id IS NOT NULL AND acted_at IS NOT NULL))
) ENGINE=InnoDB;
CREATE TABLE petition_administrative_actions (
 action_id BIGINT AUTO_INCREMENT PRIMARY KEY, group_id INT NOT NULL,
 action_type ENUM('cancelled') NOT NULL, original_group_status VARCHAR(30) NOT NULL,
 reason VARCHAR(1000) NOT NULL, actor_user_id INT NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE (group_id, action_type), FOREIGN KEY (group_id) REFERENCES petition_groups(group_id),
 FOREIGN KEY (actor_user_id) REFERENCES users(user_id), INDEX idx_admin_action_actor (actor_user_id, created_at)
) ENGINE=InnoDB;
CREATE TABLE notifications (
 notification_id BIGINT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL,
 notification_type VARCHAR(50) NOT NULL, title VARCHAR(150) NOT NULL, message TEXT NOT NULL,
 group_id INT NULL, petition_id INT NULL, event_key VARCHAR(191) NOT NULL,
 is_read BOOLEAN NOT NULL DEFAULT FALSE, read_at DATETIME NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE (user_id, event_key), FOREIGN KEY (user_id) REFERENCES users(user_id),
 FOREIGN KEY (group_id) REFERENCES petition_groups(group_id), FOREIGN KEY (petition_id) REFERENCES petitions(petition_id),
 INDEX idx_notification_inbox (user_id, is_read, created_at)
) ENGINE=InnoDB;
CREATE TABLE fee_assessments (
 assessment_id INT AUTO_INCREMENT PRIMARY KEY, petition_id INT NOT NULL, revision_no INT NOT NULL DEFAULT 1,
 amount DECIMAL(12,2) NOT NULL, currency CHAR(3) NOT NULL DEFAULT 'PHP',
 status ENUM('draft','issued','cancelled','superseded') NOT NULL DEFAULT 'draft', issued_by INT NOT NULL, issued_at DATETIME NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 current_petition_id INT GENERATED ALWAYS AS (CASE WHEN status='issued' THEN petition_id ELSE NULL END) STORED,
 UNIQUE (petition_id, revision_no), UNIQUE (current_petition_id),
 FOREIGN KEY (petition_id) REFERENCES petitions(petition_id), FOREIGN KEY (issued_by) REFERENCES employees(employee_id),
 CHECK (amount >= 0 AND currency='PHP'), CHECK (status<>'issued' OR issued_at IS NOT NULL)
) ENGINE=InnoDB;
CREATE TABLE payments (
 payment_id BIGINT AUTO_INCREMENT PRIMARY KEY, assessment_id INT NOT NULL, amount DECIMAL(12,2) NOT NULL,
 currency CHAR(3) NOT NULL DEFAULT 'PHP', provider VARCHAR(60) NOT NULL, provider_transaction_id VARCHAR(191) NULL,
 idempotency_key VARCHAR(100) NOT NULL UNIQUE,
 status ENUM('pending','processing','paid','failed','cancelled','refunded') NOT NULL DEFAULT 'pending',
 paid_at DATETIME NULL, receipt_reference VARCHAR(100) NULL, verified_at DATETIME NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE (provider, provider_transaction_id),
 FOREIGN KEY (assessment_id) REFERENCES fee_assessments(assessment_id), CHECK (amount > 0 AND currency='PHP'),
 CHECK (status NOT IN ('paid','refunded') OR (verified_at IS NOT NULL AND paid_at IS NOT NULL AND provider_transaction_id IS NOT NULL)),
 INDEX idx_payment_assessment (assessment_id, status)
) ENGINE=InnoDB;
CREATE TABLE audit_logs (
 audit_id BIGINT AUTO_INCREMENT PRIMARY KEY, actor_user_id INT NULL, action VARCHAR(100) NOT NULL,
 entity_id BIGINT NULL, details TEXT NULL, ip_address VARCHAR(45), created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (actor_user_id) REFERENCES users(user_id), INDEX idx_audit_actor (actor_user_id, created_at), INDEX idx_audit_action (action, created_at)
) ENGINE=InnoDB;
INSERT INTO schema_versions (version) VALUES (1), (2), (3), (12);

-- Incremental additions only. Existing petitions, assessments and payments are retained.
ALTER TABLE petition_groups
 ADD COLUMN IF NOT EXISTS assigned_faculty_id INT NULL,
 ADD COLUMN IF NOT EXISTS assigned_by INT NULL,
 ADD COLUMN IF NOT EXISTS assigned_at DATETIME NULL;
-- Named constraints are installed once by this migration.
ALTER TABLE petition_groups
 ADD CONSTRAINT fk_group_faculty FOREIGN KEY (assigned_faculty_id) REFERENCES faculty_profiles(faculty_id),
 ADD CONSTRAINT fk_group_assigner FOREIGN KEY (assigned_by) REFERENCES employees(employee_id);

-- Subject qualifications are optional. If a department has any qualification rows,
-- only qualified faculty may be assigned to that subject; otherwise all active
-- faculty in the department remain eligible.
CREATE TABLE IF NOT EXISTS faculty_subjects (
 faculty_id INT NOT NULL,
 subject_id INT NOT NULL,
 PRIMARY KEY (faculty_id, subject_id),
 FOREIGN KEY (faculty_id) REFERENCES faculty_profiles(faculty_id) ON DELETE CASCADE,
 FOREIGN KEY (subject_id) REFERENCES subjects(subject_id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE group_assessments (
 group_assessment_id INT AUTO_INCREMENT PRIMARY KEY,
 group_id INT NOT NULL UNIQUE,
 faculty_id INT NOT NULL,
 rate_basis ENUM('hourly','fixed') NOT NULL,
 rate_amount DECIMAL(12,2) NOT NULL,
 teaching_hours DECIMAL(7,2) NOT NULL,
 total_amount DECIMAL(12,2) NOT NULL,
 student_count INT NOT NULL,
 status ENUM('draft','issued') NOT NULL DEFAULT 'draft',
 prepared_by INT NOT NULL, prepared_at DATETIME NOT NULL,
 published_by INT NULL, published_at DATETIME NULL,
 FOREIGN KEY (group_id) REFERENCES petition_groups(group_id),
 FOREIGN KEY (faculty_id) REFERENCES faculty_profiles(faculty_id),
 FOREIGN KEY (prepared_by) REFERENCES employees(employee_id),
 FOREIGN KEY (published_by) REFERENCES employees(employee_id),
 CHECK (rate_amount>0 AND teaching_hours>0 AND total_amount>0 AND student_count>0),
 CHECK (status<>'issued' OR (published_by IS NOT NULL AND published_at IS NOT NULL))
) ENGINE=InnoDB;
ALTER TABLE fee_assessments
 ADD COLUMN group_assessment_id INT NULL,
 ADD CONSTRAINT fk_fee_group_assessment FOREIGN KEY (group_assessment_id) REFERENCES group_assessments(group_assessment_id);

INSERT INTO schema_versions (version) VALUES (8);
INSERT INTO schema_versions (version) VALUES (9);
INSERT INTO schema_versions (version) VALUES (10);
INSERT INTO schema_versions (version) VALUES (11);
-- 16: NULL hourly rate means Accounting has not configured it; 0.00 is an explicit rate.
INSERT INTO schema_versions (version) VALUES (16);
