/*M!999999\- enable the sandbox mode */ 
-- MariaDB dump 10.19  Distrib 10.11.19-MariaDB, for Linux (x86_64)
--
-- Host: localhost    Database: evsu_petition_system
-- ------------------------------------------------------
-- Server version	10.11.19-MariaDB

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Current Database: `evsu_petition_system`
--

CREATE DATABASE /*!32312 IF NOT EXISTS*/ `evsu_petition_system` /*!40100 DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci */;

USE `evsu_petition_system`;

--
-- Table structure for table `academic_proof_records`
--

DROP TABLE IF EXISTS `academic_proof_records`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `academic_proof_records` (
  `proof_id` bigint(20) NOT NULL,
  `record_id` bigint(20) NOT NULL,
  PRIMARY KEY (`proof_id`,`record_id`),
  KEY `fk_academic_proof_records_record` (`record_id`),
  CONSTRAINT `fk_academic_proof_records_proof` FOREIGN KEY (`proof_id`) REFERENCES `academic_proofs` (`proof_id`),
  CONSTRAINT `fk_academic_proof_records_record` FOREIGN KEY (`record_id`) REFERENCES `student_subject_records` (`record_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `academic_proof_verifications`
--

DROP TABLE IF EXISTS `academic_proof_verifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `academic_proof_verifications` (
  `verification_id` bigint(20) NOT NULL AUTO_INCREMENT,
  `proof_id` bigint(20) NOT NULL,
  `method` enum('ocr','manual') NOT NULL,
  `extracted_subject_text` varchar(255) DEFAULT NULL,
  `extracted_grade` varchar(20) DEFAULT NULL,
  `ocr_confidence` decimal(5,2) DEFAULT NULL,
  `result` enum('matched','mismatch','uncertain','verified','rejected') NOT NULL,
  `verified_by` int(11) DEFAULT NULL,
  `remarks` text DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`verification_id`),
  KEY `fk_academic_proof_verifications_verifier` (`verified_by`),
  KEY `idx_academic_proof_verifications_proof` (`proof_id`,`method`,`result`),
  CONSTRAINT `fk_academic_proof_verifications_proof` FOREIGN KEY (`proof_id`) REFERENCES `academic_proofs` (`proof_id`),
  CONSTRAINT `fk_academic_proof_verifications_verifier` FOREIGN KEY (`verified_by`) REFERENCES `employees` (`employee_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `academic_proofs`
--

DROP TABLE IF EXISTS `academic_proofs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `academic_proofs` (
  `proof_id` bigint(20) NOT NULL AUTO_INCREMENT,
  `student_id` int(11) NOT NULL,
  `storage_key` varchar(100) NOT NULL,
  `original_filename` varchar(255) NOT NULL,
  `mime_type` varchar(100) NOT NULL,
  `file_size` int(11) NOT NULL,
  `sha256` char(64) NOT NULL,
  `uploaded_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `verification_status` enum('pending','verified','rejected') NOT NULL DEFAULT 'pending',
  `evidence_purpose` enum('admission_cohort','curriculum_assignment','fourth_year_standing','subject_record','other') NOT NULL DEFAULT 'other',
  PRIMARY KEY (`proof_id`),
  UNIQUE KEY `uq_academic_proofs_storage_key` (`storage_key`),
  KEY `idx_academic_proofs_student` (`student_id`,`verification_status`),
  KEY `idx_academic_proofs_purpose_status` (`student_id`,`evidence_purpose`,`verification_status`),
  CONSTRAINT `fk_academic_proofs_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `audit_logs`
--

DROP TABLE IF EXISTS `audit_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `audit_logs` (
  `audit_id` bigint(20) NOT NULL AUTO_INCREMENT,
  `actor_user_id` int(11) DEFAULT NULL,
  `action` varchar(100) NOT NULL,
  `entity_id` bigint(20) DEFAULT NULL,
  `details` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`audit_id`),
  KEY `idx_audit_actor` (`actor_user_id`,`created_at`),
  KEY `idx_audit_action` (`action`,`created_at`),
  CONSTRAINT `audit_logs_ibfk_1` FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`user_id`)
) ENGINE=InnoDB AUTO_INCREMENT=753 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `auth_rate_limits`
--

DROP TABLE IF EXISTS `auth_rate_limits`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `auth_rate_limits` (
  `bucket_key` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `hits` int(11) NOT NULL DEFAULT 0,
  `expires_at` datetime NOT NULL,
  PRIMARY KEY (`bucket_key`),
  KEY `idx_rate_expiry` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `curriculum_academic_notes`
--

DROP TABLE IF EXISTS `curriculum_academic_notes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `curriculum_academic_notes` (
  `note_id` bigint(20) NOT NULL AUTO_INCREMENT,
  `curriculum_id` int(11) NOT NULL,
  `note_text` text NOT NULL,
  `source_reference` varchar(255) DEFAULT NULL,
  `review_status` enum('REVIEW_REQUIRED','VERIFIED') NOT NULL DEFAULT 'REVIEW_REQUIRED',
  `applicability_status` enum('UNREVIEWED','GLOBAL','SUBJECTS','RESOLVED','INFORMATIONAL') NOT NULL DEFAULT 'UNREVIEWED',
  `scope_source_reference` varchar(255) DEFAULT NULL,
  `reviewed_by` int(11) DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `scope_reviewed_by` int(11) DEFAULT NULL,
  `scope_reviewed_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`note_id`),
  UNIQUE KEY `uq_curriculum_academic_note_scope` (`note_id`,`curriculum_id`),
  KEY `fk_curriculum_academic_note_reviewed_by` (`reviewed_by`),
  KEY `idx_curriculum_note_applicability` (`curriculum_id`,`applicability_status`),
  KEY `idx_curriculum_academic_note_review` (`curriculum_id`,`review_status`),
  KEY `fk_curriculum_note_scope_reviewer` (`scope_reviewed_by`),
  CONSTRAINT `fk_curriculum_academic_note_curriculum` FOREIGN KEY (`curriculum_id`) REFERENCES `curriculums` (`curriculum_id`),
  CONSTRAINT `fk_curriculum_academic_note_reviewed_by` FOREIGN KEY (`reviewed_by`) REFERENCES `employees` (`employee_id`),
  CONSTRAINT `fk_curriculum_note_scope_reviewer` FOREIGN KEY (`scope_reviewed_by`) REFERENCES `employees` (`employee_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `curriculum_applicable_cohorts`
--

DROP TABLE IF EXISTS `curriculum_applicable_cohorts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `curriculum_applicable_cohorts` (
  `cohort_id` bigint(20) NOT NULL AUTO_INCREMENT,
  `curriculum_id` int(11) NOT NULL,
  `program_id` int(11) NOT NULL,
  `admission_academic_year` char(9) NOT NULL,
  `review_status` enum('PENDING','VERIFIED','REJECTED') NOT NULL DEFAULT 'PENDING',
  `source_reference` varchar(255) DEFAULT NULL,
  `verified_by` int(11) DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`cohort_id`),
  UNIQUE KEY `uq_curriculum_applicable_cohort` (`curriculum_id`,`admission_academic_year`),
  KEY `idx_applicable_cohort_program_year` (`program_id`,`admission_academic_year`,`review_status`),
  KEY `fk_applicable_cohort_curriculum_program` (`curriculum_id`,`program_id`),
  KEY `fk_applicable_cohort_verifier` (`verified_by`),
  CONSTRAINT `fk_applicable_cohort_curriculum_program` FOREIGN KEY (`curriculum_id`, `program_id`) REFERENCES `curriculums` (`curriculum_id`, `program_id`),
  CONSTRAINT `fk_applicable_cohort_verifier` FOREIGN KEY (`verified_by`) REFERENCES `employees` (`employee_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `curriculum_document_imports`
--

DROP TABLE IF EXISTS `curriculum_document_imports`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `curriculum_document_imports` (
  `import_id` bigint(20) NOT NULL AUTO_INCREMENT,
  `curriculum_id` int(11) NOT NULL,
  `program_id` int(11) NOT NULL,
  `curriculum_identity_sha256` char(64) NOT NULL,
  `source_sha256` char(64) NOT NULL,
  `source_filename` varchar(255) NOT NULL,
  `source_format` enum('docx','pdf') NOT NULL,
  `parser_version` varchar(40) NOT NULL,
  `document_references` text DEFAULT NULL,
  `imported_by` int(11) NOT NULL,
  `imported_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `subject_count` int(11) NOT NULL,
  `unit_total` decimal(6,1) NOT NULL,
  PRIMARY KEY (`import_id`),
  UNIQUE KEY `uq_curriculum_document_source_sha256` (`source_sha256`),
  UNIQUE KEY `uq_curriculum_document_identity_sha256` (`curriculum_identity_sha256`),
  KEY `fk_curriculum_document_import_program` (`program_id`),
  KEY `fk_curriculum_document_import_user` (`imported_by`),
  KEY `idx_curriculum_document_import_curriculum` (`curriculum_id`,`imported_at`),
  CONSTRAINT `fk_curriculum_document_import_curriculum` FOREIGN KEY (`curriculum_id`) REFERENCES `curriculums` (`curriculum_id`),
  CONSTRAINT `fk_curriculum_document_import_program` FOREIGN KEY (`program_id`) REFERENCES `programs` (`program_id`),
  CONSTRAINT `fk_curriculum_document_import_user` FOREIGN KEY (`imported_by`) REFERENCES `users` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `curriculum_subject_definitions`
--

DROP TABLE IF EXISTS `curriculum_subject_definitions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `curriculum_subject_definitions` (
  `definition_id` bigint(20) NOT NULL AUTO_INCREMENT,
  `curriculum_id` int(11) NOT NULL,
  `curriculum_subject_id` int(11) NOT NULL,
  `subject_code` varchar(30) NOT NULL,
  `subject_title` varchar(150) NOT NULL,
  `academic_units` decimal(4,1) NOT NULL,
  `lecture_hours` decimal(4,1) DEFAULT NULL,
  `laboratory_hours` decimal(4,1) DEFAULT NULL,
  `source_reference` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`definition_id`),
  UNIQUE KEY `uq_curriculum_subject_definition_mapping` (`curriculum_subject_id`),
  UNIQUE KEY `uq_curriculum_subject_definition_code` (`curriculum_id`,`subject_code`),
  KEY `idx_curriculum_subject_definition_identity` (`curriculum_id`,`subject_code`,`subject_title`),
  CONSTRAINT `fk_curriculum_subject_definition_curriculum` FOREIGN KEY (`curriculum_id`) REFERENCES `curriculums` (`curriculum_id`),
  CONSTRAINT `fk_curriculum_subject_definition_mapping` FOREIGN KEY (`curriculum_subject_id`) REFERENCES `curriculum_subjects` (`curriculum_subject_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `curriculum_subject_requirements`
--

DROP TABLE IF EXISTS `curriculum_subject_requirements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `curriculum_subject_requirements` (
  `requirement_id` bigint(20) NOT NULL AUTO_INCREMENT,
  `curriculum_id` int(11) NOT NULL,
  `curriculum_subject_id` int(11) NOT NULL,
  `requirement_kind` enum('special','ambiguous','note') NOT NULL,
  `requirement_text` text NOT NULL,
  `review_status` enum('REVIEW_REQUIRED','REVIEWED_UNRESOLVED','VERIFIED') NOT NULL DEFAULT 'REVIEW_REQUIRED',
  `source_reference` varchar(255) DEFAULT NULL,
  `reviewed_by` int(11) DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`requirement_id`),
  KEY `fk_curriculum_requirement_subject` (`curriculum_subject_id`),
  KEY `fk_curriculum_requirement_reviewed_by` (`reviewed_by`),
  KEY `idx_curriculum_requirement_review` (`curriculum_id`,`review_status`,`requirement_kind`),
  CONSTRAINT `fk_curriculum_requirement_curriculum` FOREIGN KEY (`curriculum_id`) REFERENCES `curriculums` (`curriculum_id`),
  CONSTRAINT `fk_curriculum_requirement_reviewed_by` FOREIGN KEY (`reviewed_by`) REFERENCES `employees` (`employee_id`),
  CONSTRAINT `fk_curriculum_requirement_subject` FOREIGN KEY (`curriculum_subject_id`) REFERENCES `curriculum_subjects` (`curriculum_subject_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `curriculum_subjects`
--

DROP TABLE IF EXISTS `curriculum_subjects`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `curriculum_subjects` (
  `curriculum_subject_id` int(11) NOT NULL AUTO_INCREMENT,
  `curriculum_id` int(11) NOT NULL,
  `subject_id` int(11) NOT NULL,
  `curriculum_year_level` smallint(6) NOT NULL,
  `curriculum_semester` enum('1st Semester','2nd Semester','Summer','Midyear') NOT NULL,
  `subject_classification` enum('required','elective') NOT NULL DEFAULT 'required',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `prerequisite_verification_status` enum('UNVERIFIED','VERIFIED_NO_PREREQUISITES','VERIFIED_WITH_PREREQUISITES') NOT NULL DEFAULT 'UNVERIFIED',
  `prerequisite_verified_by` int(11) DEFAULT NULL,
  `prerequisite_verified_at` datetime DEFAULT NULL,
  `prerequisite_source_reference` varchar(255) DEFAULT NULL,
  `document_review_status` enum('EXTRACTED','VERIFIED','REVIEW_REQUIRED') NOT NULL DEFAULT 'REVIEW_REQUIRED',
  `document_source_reference` varchar(255) DEFAULT NULL,
  `document_reviewed_by` int(11) DEFAULT NULL,
  `document_reviewed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`curriculum_subject_id`),
  UNIQUE KEY `uq_curriculum_subject_id_curriculum` (`curriculum_subject_id`,`curriculum_id`),
  UNIQUE KEY `uq_curriculum_subject` (`curriculum_id`,`subject_id`),
  KEY `fk_curriculum_subjects_subject` (`subject_id`),
  KEY `idx_curriculum_subject_year_semester` (`curriculum_id`,`curriculum_year_level`,`curriculum_semester`),
  KEY `idx_curriculum_subject_prereq_verification` (`curriculum_id`,`prerequisite_verification_status`),
  KEY `fk_curriculum_subject_prereq_verified_by` (`prerequisite_verified_by`),
  KEY `idx_curriculum_subject_document_review` (`curriculum_id`,`document_review_status`),
  KEY `fk_curriculum_subject_document_reviewed_by` (`document_reviewed_by`),
  CONSTRAINT `fk_curriculum_subject_document_reviewed_by` FOREIGN KEY (`document_reviewed_by`) REFERENCES `employees` (`employee_id`),
  CONSTRAINT `fk_curriculum_subject_prereq_verified_by` FOREIGN KEY (`prerequisite_verified_by`) REFERENCES `employees` (`employee_id`),
  CONSTRAINT `fk_curriculum_subjects_curriculum` FOREIGN KEY (`curriculum_id`) REFERENCES `curriculums` (`curriculum_id`),
  CONSTRAINT `fk_curriculum_subjects_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`subject_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `curriculum_academic_note_subjects`
--

DROP TABLE IF EXISTS `curriculum_academic_note_subjects`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `curriculum_academic_note_subjects` (
  `note_id` bigint(20) NOT NULL,
  `curriculum_id` int(11) NOT NULL,
  `curriculum_subject_id` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`note_id`,`curriculum_subject_id`),
  KEY `idx_academic_note_subject` (`curriculum_id`,`curriculum_subject_id`),
  CONSTRAINT `fk_academic_note_subject_note` FOREIGN KEY (`note_id`,`curriculum_id`) REFERENCES `curriculum_academic_notes` (`note_id`,`curriculum_id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_academic_note_subject_identity` FOREIGN KEY (`curriculum_subject_id`,`curriculum_id`) REFERENCES `curriculum_subjects` (`curriculum_subject_id`,`curriculum_id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `curriculums`
--

DROP TABLE IF EXISTS `curriculums`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `curriculums` (
  `curriculum_id` int(11) NOT NULL AUTO_INCREMENT,
  `program_id` int(11) NOT NULL,
  `curriculum_name` varchar(150) NOT NULL,
  `curriculum_version` varchar(100) DEFAULT NULL,
  `effective_academic_year` varchar(20) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`curriculum_id`),
  UNIQUE KEY `uq_curriculum_program_identity` (`curriculum_id`,`program_id`),
  UNIQUE KEY `uq_curriculum_program_name_year` (`program_id`,`curriculum_name`,`effective_academic_year`),
  KEY `idx_curriculum_program_active` (`program_id`,`is_active`),
  CONSTRAINT `fk_curriculums_program` FOREIGN KEY (`program_id`) REFERENCES `programs` (`program_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `departments`
--

DROP TABLE IF EXISTS `departments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `departments` (
  `department_id` int(11) NOT NULL AUTO_INCREMENT,
  `department_code` varchar(30) NOT NULL,
  `department_name` varchar(150) NOT NULL,
  PRIMARY KEY (`department_id`),
  UNIQUE KEY `department_code` (`department_code`),
  UNIQUE KEY `department_name` (`department_name`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `employees`
--

DROP TABLE IF EXISTS `employees`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `employees` (
  `employee_id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `employee_number` varchar(30) NOT NULL,
  `first_name` varchar(100) NOT NULL,
  `last_name` varchar(100) NOT NULL,
  `department_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`employee_id`),
  UNIQUE KEY `user_id` (`user_id`),
  UNIQUE KEY `employee_number` (`employee_number`),
  KEY `department_id` (`department_id`),
  CONSTRAINT `employees_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`),
  CONSTRAINT `employees_ibfk_2` FOREIGN KEY (`department_id`) REFERENCES `departments` (`department_id`)
) ENGINE=InnoDB AUTO_INCREMENT=14 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `faculty_profiles`
--

DROP TABLE IF EXISTS `faculty_profiles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `faculty_profiles` (
  `faculty_id` int(11) NOT NULL,
  `academic_rank` varchar(100) NOT NULL,
  `hourly_rate` decimal(12,2) DEFAULT NULL,
  `external_load_count` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`faculty_id`),
  CONSTRAINT `faculty_profiles_ibfk_1` FOREIGN KEY (`faculty_id`) REFERENCES `employees` (`employee_id`) ON DELETE CASCADE,
  CONSTRAINT `CONSTRAINT_1` CHECK (`hourly_rate` >= 0),
  CONSTRAINT `CONSTRAINT_2` CHECK (`external_load_count` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `faculty_subjects`
--

DROP TABLE IF EXISTS `faculty_subjects`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `faculty_subjects` (
  `faculty_id` int(11) NOT NULL,
  `subject_id` int(11) NOT NULL,
  PRIMARY KEY (`faculty_id`,`subject_id`),
  KEY `subject_id` (`subject_id`),
  CONSTRAINT `faculty_subjects_ibfk_1` FOREIGN KEY (`faculty_id`) REFERENCES `faculty_profiles` (`faculty_id`) ON DELETE CASCADE,
  CONSTRAINT `faculty_subjects_ibfk_2` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`subject_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `fee_assessments`
--

DROP TABLE IF EXISTS `fee_assessments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `fee_assessments` (
  `assessment_id` int(11) NOT NULL AUTO_INCREMENT,
  `petition_id` int(11) NOT NULL,
  `revision_no` int(11) NOT NULL DEFAULT 1,
  `amount` decimal(12,2) NOT NULL,
  `currency` char(3) NOT NULL DEFAULT 'PHP',
  `status` enum('draft','issued','cancelled','superseded') NOT NULL DEFAULT 'draft',
  `issued_by` int(11) NOT NULL,
  `issued_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `current_petition_id` int(11) GENERATED ALWAYS AS (case when `status` = 'issued' then `petition_id` else NULL end) STORED,
  `group_assessment_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`assessment_id`),
  UNIQUE KEY `petition_id` (`petition_id`,`revision_no`),
  UNIQUE KEY `current_petition_id` (`current_petition_id`),
  KEY `issued_by` (`issued_by`),
  KEY `fk_fee_group_assessment` (`group_assessment_id`),
  CONSTRAINT `fee_assessments_ibfk_1` FOREIGN KEY (`petition_id`) REFERENCES `petitions` (`petition_id`),
  CONSTRAINT `fee_assessments_ibfk_2` FOREIGN KEY (`issued_by`) REFERENCES `employees` (`employee_id`),
  CONSTRAINT `fk_fee_group_assessment` FOREIGN KEY (`group_assessment_id`) REFERENCES `group_assessments` (`group_assessment_id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`amount` >= 0 and `currency` = 'PHP'),
  CONSTRAINT `CONSTRAINT_2` CHECK (`status` <> 'issued' or `issued_at` is not null)
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `group_assessments`
--

DROP TABLE IF EXISTS `group_assessments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `group_assessments` (
  `group_assessment_id` int(11) NOT NULL AUTO_INCREMENT,
  `group_id` int(11) NOT NULL,
  `faculty_id` int(11) NOT NULL,
  `rate_basis` enum('hourly','fixed') NOT NULL,
  `rate_amount` decimal(12,2) NOT NULL,
  `teaching_hours` decimal(7,2) DEFAULT NULL,
  `curriculum_units` decimal(4,1) DEFAULT NULL,
  `number_of_weeks` smallint(5) unsigned DEFAULT NULL,
  `subject_type` enum('LEC','LAB') DEFAULT NULL,
  `subject_multiplier` decimal(3,2) DEFAULT NULL,
  `unrounded_total` decimal(17,5) DEFAULT NULL,
  `total_amount` decimal(12,2) NOT NULL,
  `student_count` int(11) NOT NULL,
  `status` enum('draft','issued') NOT NULL DEFAULT 'draft',
  `prepared_by` int(11) NOT NULL,
  `prepared_at` datetime NOT NULL,
  `published_by` int(11) DEFAULT NULL,
  `published_at` datetime DEFAULT NULL,
  PRIMARY KEY (`group_assessment_id`),
  UNIQUE KEY `group_id` (`group_id`),
  KEY `faculty_id` (`faculty_id`),
  KEY `prepared_by` (`prepared_by`),
  KEY `published_by` (`published_by`),
  CONSTRAINT `group_assessments_ibfk_1` FOREIGN KEY (`group_id`) REFERENCES `petition_groups` (`group_id`),
  CONSTRAINT `group_assessments_ibfk_2` FOREIGN KEY (`faculty_id`) REFERENCES `faculty_profiles` (`faculty_id`),
  CONSTRAINT `group_assessments_ibfk_3` FOREIGN KEY (`prepared_by`) REFERENCES `employees` (`employee_id`),
  CONSTRAINT `group_assessments_ibfk_4` FOREIGN KEY (`published_by`) REFERENCES `employees` (`employee_id`),
  CONSTRAINT `chk_group_assessment_computation` CHECK (`rate_amount` > 0 and `total_amount` > 0 and `student_count` > 0 and ((`teaching_hours` is not null and `curriculum_units` is null and `number_of_weeks` is null and `subject_type` is null and `subject_multiplier` is null and `unrounded_total` is null) or (`teaching_hours` is null and `rate_basis` = 'hourly' and `curriculum_units` is not null and `number_of_weeks` is not null and `subject_type` is not null and `subject_multiplier` is not null and `unrounded_total` is not null and `curriculum_units` > 0 and `number_of_weeks` > 0 and `subject_type` in ('LEC','LAB') and `subject_multiplier` = case `subject_type` when 'LEC' then 1.15 when 'LAB' then 1.20 end and `unrounded_total` > 0))),
  CONSTRAINT `CONSTRAINT_2` CHECK (`status` <> 'issued' or `published_by` is not null and `published_at` is not null)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `notifications`
--

DROP TABLE IF EXISTS `notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `notifications` (
  `notification_id` bigint(20) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `notification_type` varchar(50) NOT NULL,
  `title` varchar(150) NOT NULL,
  `message` text NOT NULL,
  `group_id` int(11) DEFAULT NULL,
  `petition_id` int(11) DEFAULT NULL,
  `event_key` varchar(191) NOT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `read_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`notification_id`),
  UNIQUE KEY `uq_notification_event` (`user_id`,`event_key`),
  KEY `group_id` (`group_id`),
  KEY `petition_id` (`petition_id`),
  KEY `idx_notification_inbox` (`user_id`,`is_read`,`created_at`),
  CONSTRAINT `notifications_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`),
  CONSTRAINT `notifications_ibfk_2` FOREIGN KEY (`group_id`) REFERENCES `petition_groups` (`group_id`),
  CONSTRAINT `notifications_ibfk_3` FOREIGN KEY (`petition_id`) REFERENCES `petitions` (`petition_id`)
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `paos_document_versions`
--

DROP TABLE IF EXISTS `paos_document_versions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `paos_document_versions` (
  `paos_version_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `paos_id` bigint(20) unsigned NOT NULL,
  `version_no` int(11) NOT NULL,
  `workflow_stage` tinyint(3) unsigned NOT NULL,
  `approval_id` int(11) DEFAULT NULL,
  `group_assessment_id` int(11) DEFAULT NULL,
  `actor_user_id` int(11) NOT NULL,
  `actor_name` varchar(255) NOT NULL,
  `approved_at` datetime NOT NULL,
  `data_snapshot` longtext NOT NULL,
  `file_key` varchar(80) NOT NULL,
  `mime_type` varchar(80) NOT NULL DEFAULT 'application/pdf',
  `file_size` bigint(20) unsigned NOT NULL DEFAULT 0,
  `sha256` char(64) NOT NULL,
  `generated_at` datetime NOT NULL DEFAULT current_timestamp(),
  `approval_stage` tinyint(3) unsigned GENERATED ALWAYS AS (CASE WHEN `approval_id` IS NOT NULL THEN `workflow_stage` ELSE NULL END) PERSISTENT,
  `assessment_preview_id` bigint(20) unsigned GENERATED ALWAYS AS (CASE WHEN `workflow_stage` = 2 and `approval_id` IS NULL THEN `group_assessment_id` ELSE NULL END) PERSISTENT,
  PRIMARY KEY (`paos_version_id`),
  UNIQUE KEY `uq_paos_version` (`paos_id`,`version_no`),
  UNIQUE KEY `uq_paos_file` (`file_key`),
  UNIQUE KEY `uq_paos_approval` (`approval_id`),
  UNIQUE KEY `uq_paos_approval_stage` (`paos_id`,`approval_stage`),
  UNIQUE KEY `uq_paos_assessment_preview` (`paos_id`,`assessment_preview_id`),
  KEY `idx_paos_generated` (`generated_at`),
  KEY `idx_paos_version_assessment` (`group_assessment_id`),
  KEY `fk_paos_version_actor` (`actor_user_id`),
  CONSTRAINT `fk_paos_version_actor` FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`user_id`),
  CONSTRAINT `fk_paos_version_approval` FOREIGN KEY (`approval_id`) REFERENCES `petition_approvals` (`approval_id`),
  CONSTRAINT `fk_paos_version_assessment` FOREIGN KEY (`group_assessment_id`) REFERENCES `group_assessments` (`group_assessment_id`),
  CONSTRAINT `fk_paos_version_document` FOREIGN KEY (`paos_id`) REFERENCES `paos_documents` (`paos_id`),
  CONSTRAINT `chk_paos_snapshot` CHECK (json_valid(`data_snapshot`)),
  CONSTRAINT `chk_paos_stage` CHECK (`workflow_stage` between 1 and 5),
  CONSTRAINT `chk_paos_source` CHECK ((`workflow_stage` = 2 and `group_assessment_id` is not null) or (`workflow_stage` <> 2 and `approval_id` is not null and `group_assessment_id` is null))
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `paos_documents`
--

DROP TABLE IF EXISTS `paos_documents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `paos_documents` (
  `paos_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `group_id` int(11) NOT NULL,
  `control_no` varchar(40) DEFAULT NULL,
  `form_id` varchar(30) NOT NULL DEFAULT 'EVSU-ACA-F-012',
  `form_revision` varchar(10) NOT NULL DEFAULT '0',
  `current_version` int(11) NOT NULL DEFAULT 0,
  `current_stage` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `pending_stage` tinyint(3) unsigned DEFAULT NULL,
  `status` enum('in_progress','finalized','rejected','cancelled','generation_failed') NOT NULL DEFAULT 'in_progress',
  `last_error` varchar(255) DEFAULT NULL,
  `closed_at` datetime DEFAULT NULL,
  `closed_by_user_id` int(11) DEFAULT NULL,
  `closure_reason` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `finalized_at` datetime DEFAULT NULL,
  PRIMARY KEY (`paos_id`),
  UNIQUE KEY `uq_paos_group` (`group_id`),
  UNIQUE KEY `uq_paos_control` (`control_no`),
  KEY `idx_paos_status` (`status`,`updated_at`),
  KEY `fk_paos_closed_by` (`closed_by_user_id`),
  CONSTRAINT `fk_paos_closed_by` FOREIGN KEY (`closed_by_user_id`) REFERENCES `users` (`user_id`),
  CONSTRAINT `fk_paos_group` FOREIGN KEY (`group_id`) REFERENCES `petition_groups` (`group_id`),
  CONSTRAINT `chk_paos_version` CHECK (`current_version` >= 0 and `current_stage` <= 5 and (`pending_stage` is null or `pending_stage` between 1 and 5))
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `payments`
--

DROP TABLE IF EXISTS `payments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `payments` (
  `payment_id` bigint(20) NOT NULL AUTO_INCREMENT,
  `assessment_id` int(11) NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `currency` char(3) NOT NULL DEFAULT 'PHP',
  `provider` varchar(60) NOT NULL,
  `provider_transaction_id` varchar(191) DEFAULT NULL,
  `idempotency_key` varchar(100) NOT NULL,
  `status` enum('pending','processing','paid','failed','cancelled','refunded') NOT NULL DEFAULT 'pending',
  `paid_at` datetime DEFAULT NULL,
  `receipt_reference` varchar(100) DEFAULT NULL,
  `receipt_path` varchar(255) DEFAULT NULL,
  `receipt_sha256` char(64) DEFAULT NULL,
  `rejection_reason` varchar(500) DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`payment_id`),
  UNIQUE KEY `idempotency_key` (`idempotency_key`),
  UNIQUE KEY `provider` (`provider`,`provider_transaction_id`),
  KEY `idx_payment_assessment` (`assessment_id`,`status`),
  CONSTRAINT `payments_ibfk_1` FOREIGN KEY (`assessment_id`) REFERENCES `fee_assessments` (`assessment_id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`amount` > 0 and `currency` = 'PHP'),
  CONSTRAINT `CONSTRAINT_2` CHECK (`status` not in ('paid','refunded') or `verified_at` is not null and `paid_at` is not null and `provider_transaction_id` is not null)
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `petition_administrative_actions`
--

DROP TABLE IF EXISTS `petition_administrative_actions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `petition_administrative_actions` (
  `action_id` bigint(20) NOT NULL AUTO_INCREMENT,
  `group_id` int(11) NOT NULL,
  `action_type` enum('cancelled') NOT NULL,
  `original_group_status` varchar(30) NOT NULL,
  `reason` varchar(1000) NOT NULL,
  `actor_user_id` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`action_id`),
  UNIQUE KEY `uq_group_admin_action` (`group_id`,`action_type`),
  KEY `idx_admin_action_actor` (`actor_user_id`,`created_at`),
  CONSTRAINT `petition_administrative_actions_ibfk_1` FOREIGN KEY (`group_id`) REFERENCES `petition_groups` (`group_id`),
  CONSTRAINT `petition_administrative_actions_ibfk_2` FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`user_id`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `petition_approvals`
--

DROP TABLE IF EXISTS `petition_approvals`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `petition_approvals` (
  `approval_id` int(11) NOT NULL AUTO_INCREMENT,
  `group_id` int(11) NOT NULL,
  `sequence_no` smallint(6) NOT NULL,
  `approval_role` enum('department_head','accounting','campus_director','vpaa','university_president') NOT NULL,
  `approver_id` int(11) DEFAULT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `remarks` text DEFAULT NULL,
  `acted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`approval_id`),
  UNIQUE KEY `group_id` (`group_id`,`sequence_no`),
  KEY `approver_id` (`approver_id`),
  CONSTRAINT `petition_approvals_ibfk_1` FOREIGN KEY (`group_id`) REFERENCES `petition_groups` (`group_id`),
  CONSTRAINT `petition_approvals_ibfk_2` FOREIGN KEY (`approver_id`) REFERENCES `employees` (`employee_id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`status` = 'pending' or `approver_id` is not null and `acted_at` is not null)
) ENGINE=InnoDB AUTO_INCREMENT=45 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `petition_documents`
--

DROP TABLE IF EXISTS `petition_documents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `petition_documents` (
  `document_id` int(11) NOT NULL AUTO_INCREMENT,
  `petition_id` int(11) NOT NULL,
  `storage_key` varchar(100) NOT NULL,
  `original_filename` varchar(255) NOT NULL,
  `mime_type` varchar(100) NOT NULL,
  `file_size` int(11) NOT NULL,
  `sha256` char(64) NOT NULL,
  `status` enum('pending','verified','rejected') NOT NULL DEFAULT 'pending',
  `ocr_status` enum('not_processed','processed','failed') NOT NULL DEFAULT 'not_processed',
  `verified_by` int(11) DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`document_id`),
  UNIQUE KEY `storage_key` (`storage_key`),
  KEY `petition_id` (`petition_id`),
  KEY `verified_by` (`verified_by`),
  CONSTRAINT `petition_documents_ibfk_1` FOREIGN KEY (`petition_id`) REFERENCES `petitions` (`petition_id`),
  CONSTRAINT `petition_documents_ibfk_2` FOREIGN KEY (`verified_by`) REFERENCES `employees` (`employee_id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`file_size` between 1 and 5242880),
  CONSTRAINT `CONSTRAINT_2` CHECK (`status` = 'pending' or `verified_by` is not null and `verified_at` is not null)
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `petition_group_members`
--

DROP TABLE IF EXISTS `petition_group_members`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `petition_group_members` (
  `group_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `petition_id` int(11) NOT NULL,
  `joined_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`group_id`,`student_id`),
  UNIQUE KEY `petition_id` (`petition_id`),
  KEY `petition_id_2` (`petition_id`,`group_id`,`student_id`),
  CONSTRAINT `petition_group_members_ibfk_1` FOREIGN KEY (`petition_id`, `group_id`, `student_id`) REFERENCES `petitions` (`petition_id`, `group_id`, `student_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `petition_groups`
--

DROP TABLE IF EXISTS `petition_groups`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `petition_groups` (
  `group_id` int(11) NOT NULL AUTO_INCREMENT,
  `reference_no` varchar(50) NOT NULL,
  `subject_id` int(11) NOT NULL,
  `semester_id` int(11) NOT NULL,
  `min_petitioners` int(11) NOT NULL DEFAULT 1,
  `status` enum('pending','under_review','approved','awaiting_payment','rejected','cancelled','completed') NOT NULL DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `assigned_faculty_id` int(11) DEFAULT NULL,
  `assigned_by` int(11) DEFAULT NULL,
  `assigned_at` datetime DEFAULT NULL,
  `curriculum_subject_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`group_id`),
  UNIQUE KEY `reference_no` (`reference_no`),
  UNIQUE KEY `group_id` (`group_id`,`subject_id`,`semester_id`),
  UNIQUE KEY `uq_petition_group_curriculum_subject_semester` (`curriculum_subject_id`,`semester_id`),
  KEY `fk_group_faculty` (`assigned_faculty_id`),
  KEY `idx_petition_groups_curriculum_subject` (`curriculum_subject_id`,`semester_id`),
  KEY `idx_petition_groups_subject_semester` (`subject_id`,`semester_id`),
  CONSTRAINT `fk_group_faculty` FOREIGN KEY (`assigned_faculty_id`) REFERENCES `faculty_profiles` (`faculty_id`),
  CONSTRAINT `fk_petition_groups_curriculum_subject` FOREIGN KEY (`curriculum_subject_id`) REFERENCES `curriculum_subjects` (`curriculum_subject_id`),
  CONSTRAINT `petition_groups_ibfk_1` FOREIGN KEY (`subject_id`, `semester_id`) REFERENCES `subject_offerings` (`subject_id`, `semester_id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`min_petitioners` > 0)
) ENGINE=InnoDB AUTO_INCREMENT=22 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `petitions`
--

DROP TABLE IF EXISTS `petitions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `petitions` (
  `petition_id` int(11) NOT NULL AUTO_INCREMENT,
  `reference_no` varchar(50) NOT NULL,
  `group_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `subject_id` int(11) NOT NULL,
  `semester_id` int(11) NOT NULL,
  `declared_grade` varchar(10) DEFAULT NULL,
  `reason` text DEFAULT NULL,
  `status` enum('pending','under_review','approved','rejected','cancelled','completed') NOT NULL DEFAULT 'pending',
  `active_student_id` int(11) GENERATED ALWAYS AS (case when `status` in ('pending','under_review','approved') then `student_id` else NULL end) STORED,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `curriculum_subject_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`petition_id`),
  UNIQUE KEY `reference_no` (`reference_no`),
  UNIQUE KEY `petition_id` (`petition_id`,`group_id`,`student_id`),
  UNIQUE KEY `active_student_id` (`active_student_id`,`subject_id`,`semester_id`),
  KEY `group_id` (`group_id`,`subject_id`,`semester_id`),
  KEY `student_id` (`student_id`,`semester_id`),
  KEY `idx_petition_student` (`student_id`,`created_at`),
  KEY `idx_petitions_curriculum_subject` (`curriculum_subject_id`),
  CONSTRAINT `fk_petitions_curriculum_subject` FOREIGN KEY (`curriculum_subject_id`) REFERENCES `curriculum_subjects` (`curriculum_subject_id`),
  CONSTRAINT `petitions_ibfk_1` FOREIGN KEY (`group_id`, `subject_id`, `semester_id`) REFERENCES `petition_groups` (`group_id`, `subject_id`, `semester_id`),
  CONSTRAINT `petitions_ibfk_2` FOREIGN KEY (`student_id`, `semester_id`) REFERENCES `student_term_enrollments` (`student_id`, `semester_id`)
) ENGINE=InnoDB AUTO_INCREMENT=22 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `programs`
--

DROP TABLE IF EXISTS `programs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `programs` (
  `program_id` int(11) NOT NULL AUTO_INCREMENT,
  `department_id` int(11) NOT NULL,
  `program_code` varchar(30) NOT NULL,
  `program_name` varchar(150) NOT NULL,
  `category` varchar(100) NOT NULL DEFAULT 'Uncategorized',
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`program_id`),
  UNIQUE KEY `program_code` (`program_code`),
  KEY `department_id` (`department_id`),
  CONSTRAINT `programs_ibfk_1` FOREIGN KEY (`department_id`) REFERENCES `departments` (`department_id`)
) ENGINE=InnoDB AUTO_INCREMENT=67 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `role_migration_011_backup`
--

DROP TABLE IF EXISTS `role_migration_011_backup`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `role_migration_011_backup` (
  `source_table` varchar(64) NOT NULL,
  `record_id` bigint(20) NOT NULL,
  `old_role` varchar(64) NOT NULL,
  `new_role` varchar(64) NOT NULL,
  `migrated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`source_table`,`record_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `schema_versions`
--

DROP TABLE IF EXISTS `schema_versions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `schema_versions` (
  `version` int(11) NOT NULL,
  `installed_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `semesters`
--

DROP TABLE IF EXISTS `semesters`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `semesters` (
  `semester_id` int(11) NOT NULL AUTO_INCREMENT,
  `academic_year` varchar(20) NOT NULL,
  `semester` enum('1st Semester','2nd Semester','Summer','Midyear') NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 0,
  `petition_open_at` datetime NOT NULL,
  `petition_close_at` datetime NOT NULL,
  PRIMARY KEY (`semester_id`),
  UNIQUE KEY `academic_year` (`academic_year`,`semester`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`petition_close_at` > `petition_open_at`)
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `student_academic_profiles`
--

DROP TABLE IF EXISTS `student_academic_profiles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `student_academic_profiles` (
  `profile_id` int(11) NOT NULL AUTO_INCREMENT,
  `student_id` int(11) NOT NULL,
  `curriculum_id` int(11) DEFAULT NULL,
  `admission_academic_year` char(9) DEFAULT NULL,
  `curriculum_assignment_status` enum('UNVERIFIED','PENDING','VERIFIED','REJECTED') NOT NULL DEFAULT 'UNVERIFIED',
  `curriculum_assignment_source_reference` varchar(255) DEFAULT NULL,
  `curriculum_assignment_verified_by` int(11) DEFAULT NULL,
  `curriculum_assignment_verified_at` datetime DEFAULT NULL,
  `admission_evidence_proof_id` bigint(20) DEFAULT NULL,
  `target_petition_year_level` smallint(6) DEFAULT NULL,
  `target_petition_semester` enum('1st Semester','2nd Semester','Summer','Midyear') DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `standing_verification_status` enum('UNVERIFIED','PENDING','VERIFIED','REJECTED') NOT NULL DEFAULT 'UNVERIFIED',
  `fourth_year_standing_met` tinyint(1) DEFAULT NULL,
  `standing_evidence_proof_id` bigint(20) DEFAULT NULL,
  `standing_source_reference` varchar(255) DEFAULT NULL,
  `standing_verified_by` int(11) DEFAULT NULL,
  `standing_verified_at` datetime DEFAULT NULL,
  PRIMARY KEY (`profile_id`),
  UNIQUE KEY `uq_student_academic_profile_student` (`student_id`),
  KEY `idx_student_academic_profile_curriculum` (`curriculum_id`,`target_petition_year_level`,`target_petition_semester`),
  KEY `idx_sap_admission_cohort` (`admission_academic_year`,`curriculum_assignment_status`),
  KEY `idx_sap_standing_verification` (`standing_verification_status`,`fourth_year_standing_met`),
  KEY `fk_sap_curriculum_assignment_verifier` (`curriculum_assignment_verified_by`),
  KEY `fk_sap_admission_evidence` (`admission_evidence_proof_id`),
  KEY `fk_sap_standing_evidence` (`standing_evidence_proof_id`),
  KEY `fk_sap_standing_verifier` (`standing_verified_by`),
  CONSTRAINT `fk_sap_admission_evidence` FOREIGN KEY (`admission_evidence_proof_id`) REFERENCES `academic_proofs` (`proof_id`),
  CONSTRAINT `fk_sap_curriculum_assignment_verifier` FOREIGN KEY (`curriculum_assignment_verified_by`) REFERENCES `employees` (`employee_id`),
  CONSTRAINT `fk_sap_standing_evidence` FOREIGN KEY (`standing_evidence_proof_id`) REFERENCES `academic_proofs` (`proof_id`),
  CONSTRAINT `fk_sap_standing_verifier` FOREIGN KEY (`standing_verified_by`) REFERENCES `employees` (`employee_id`),
  CONSTRAINT `fk_student_academic_profile_curriculum` FOREIGN KEY (`curriculum_id`) REFERENCES `curriculums` (`curriculum_id`),
  CONSTRAINT `fk_student_academic_profile_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `student_otps`
--

DROP TABLE IF EXISTS `student_otps`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `student_otps` (
  `challenge_id` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `student_id` int(11) DEFAULT NULL,
  `email` varchar(254) DEFAULT NULL,
  `purpose` enum('login','registration','password_reset') NOT NULL DEFAULT 'login',
  `otp_hash` varchar(255) NOT NULL,
  `attempts` smallint(6) NOT NULL DEFAULT 0,
  `expires_at` datetime NOT NULL,
  `consumed_at` datetime DEFAULT NULL,
  `revoked_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`challenge_id`),
  KEY `idx_otp_student` (`student_id`,`expires_at`),
  KEY `idx_otp_registration_email` (`email`,`purpose`),
  CONSTRAINT `student_otps_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`attempts` between 0 and 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `student_subject_records`
--

DROP TABLE IF EXISTS `student_subject_records`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `student_subject_records` (
  `record_id` bigint(20) NOT NULL AUTO_INCREMENT,
  `student_id` int(11) NOT NULL,
  `curriculum_subject_id` int(11) DEFAULT NULL,
  `taken_academic_year` varchar(20) DEFAULT NULL,
  `taken_semester` enum('1st Semester','2nd Semester','Summer','Midyear') DEFAULT NULL,
  `recorded_grade` varchar(10) DEFAULT NULL,
  `completion_status` enum('not_started','in_progress','passed','failed','dropped','incomplete') NOT NULL DEFAULT 'not_started',
  `verification_status` enum('unverified','pending','verified','rejected') NOT NULL DEFAULT 'unverified',
  `verification_source` enum('manual','ocr','import','system') NOT NULL DEFAULT 'manual',
  `verified_by` int(11) DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`record_id`),
  KEY `fk_student_subject_records_curriculum_subject` (`curriculum_subject_id`),
  KEY `fk_student_subject_records_verified_by` (`verified_by`),
  KEY `idx_student_subject_records_student_subject` (`student_id`,`curriculum_subject_id`,`taken_academic_year`,`taken_semester`),
  KEY `idx_student_subject_records_verification` (`verification_status`,`completion_status`),
  CONSTRAINT `fk_student_subject_records_curriculum_subject` FOREIGN KEY (`curriculum_subject_id`) REFERENCES `curriculum_subjects` (`curriculum_subject_id`),
  CONSTRAINT `fk_student_subject_records_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`),
  CONSTRAINT `fk_student_subject_records_verified_by` FOREIGN KEY (`verified_by`) REFERENCES `employees` (`employee_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `student_term_enrollments`
--

DROP TABLE IF EXISTS `student_term_enrollments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `student_term_enrollments` (
  `student_id` int(11) NOT NULL,
  `semester_id` int(11) NOT NULL,
  `verified_at` datetime NOT NULL,
  `status` enum('enrolled','withdrawn','completed') NOT NULL DEFAULT 'enrolled',
  PRIMARY KEY (`student_id`,`semester_id`),
  KEY `semester_id` (`semester_id`),
  CONSTRAINT `student_term_enrollments_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`),
  CONSTRAINT `student_term_enrollments_ibfk_2` FOREIGN KEY (`semester_id`) REFERENCES `semesters` (`semester_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `students`
--

DROP TABLE IF EXISTS `students`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `students` (
  `student_id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `student_number` varchar(30) NOT NULL,
  `first_name` varchar(100) NOT NULL,
  `last_name` varchar(100) NOT NULL,
  `program_id` int(11) NOT NULL,
  `year_level` smallint(6) NOT NULL,
  `is_deleted` tinyint(1) NOT NULL DEFAULT 0,
  `deleted_at` datetime DEFAULT NULL,
  `deleted_by` int(11) DEFAULT NULL,
  `deletion_reason` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`student_id`),
  UNIQUE KEY `user_id` (`user_id`),
  UNIQUE KEY `student_number` (`student_number`),
  KEY `program_id` (`program_id`),
  CONSTRAINT `students_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`),
  CONSTRAINT `students_ibfk_2` FOREIGN KEY (`program_id`) REFERENCES `programs` (`program_id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`year_level` > 0)
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `subject_offerings`
--

DROP TABLE IF EXISTS `subject_offerings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `subject_offerings` (
  `subject_id` int(11) NOT NULL,
  `semester_id` int(11) NOT NULL,
  `accepts_petitions` tinyint(1) NOT NULL DEFAULT 0,
  `is_regular_offered` tinyint(1) NOT NULL DEFAULT 1,
  `min_petitioners` int(11) NOT NULL DEFAULT 1,
  PRIMARY KEY (`subject_id`,`semester_id`),
  KEY `semester_id` (`semester_id`),
  CONSTRAINT `subject_offerings_ibfk_1` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`subject_id`),
  CONSTRAINT `subject_offerings_ibfk_2` FOREIGN KEY (`semester_id`) REFERENCES `semesters` (`semester_id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`min_petitioners` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `subject_prerequisites`
--

DROP TABLE IF EXISTS `subject_prerequisites`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `subject_prerequisites` (
  `prerequisite_id` int(11) NOT NULL AUTO_INCREMENT,
  `curriculum_id` int(11) NOT NULL,
  `target_curriculum_subject_id` int(11) NOT NULL,
  `prerequisite_curriculum_subject_id` int(11) NOT NULL,
  `prerequisite_type` enum('required') NOT NULL DEFAULT 'required',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`prerequisite_id`),
  UNIQUE KEY `uq_subject_prerequisite` (`target_curriculum_subject_id`,`prerequisite_curriculum_subject_id`),
  KEY `fk_subject_prereq_prereq` (`prerequisite_curriculum_subject_id`),
  KEY `idx_subject_prerequisite_curriculum` (`curriculum_id`,`target_curriculum_subject_id`),
  CONSTRAINT `fk_subject_prereq_curriculum` FOREIGN KEY (`curriculum_id`) REFERENCES `curriculums` (`curriculum_id`),
  CONSTRAINT `fk_subject_prereq_prereq` FOREIGN KEY (`prerequisite_curriculum_subject_id`) REFERENCES `curriculum_subjects` (`curriculum_subject_id`),
  CONSTRAINT `fk_subject_prereq_target` FOREIGN KEY (`target_curriculum_subject_id`) REFERENCES `curriculum_subjects` (`curriculum_subject_id`),
  CONSTRAINT `chk_subject_prerequisite_not_self` CHECK (`target_curriculum_subject_id` <> `prerequisite_curriculum_subject_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `subject_programs`
--

DROP TABLE IF EXISTS `subject_programs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `subject_programs` (
  `subject_id` int(11) NOT NULL,
  `program_id` int(11) NOT NULL,
  PRIMARY KEY (`subject_id`,`program_id`),
  KEY `program_id` (`program_id`),
  CONSTRAINT `subject_programs_ibfk_1` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`subject_id`),
  CONSTRAINT `subject_programs_ibfk_2` FOREIGN KEY (`program_id`) REFERENCES `programs` (`program_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `subjects`
--

DROP TABLE IF EXISTS `subjects`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `subjects` (
  `subject_id` int(11) NOT NULL AUTO_INCREMENT,
  `subject_code` varchar(30) NOT NULL,
  `subject_name` varchar(150) NOT NULL,
  `units` decimal(4,1) NOT NULL,
  `department_id` int(11) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`subject_id`),
  UNIQUE KEY `subject_code` (`subject_code`),
  KEY `department_id` (`department_id`),
  CONSTRAINT `subjects_ibfk_1` FOREIGN KEY (`department_id`) REFERENCES `departments` (`department_id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`units` > 0)
) ENGINE=InnoDB AUTO_INCREMENT=59 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `system_settings`
--

DROP TABLE IF EXISTS `system_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `system_settings` (
  `setting_key` varchar(100) NOT NULL,
  `setting_value` varchar(255) NOT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`setting_key`),
  KEY `updated_by` (`updated_by`),
  CONSTRAINT `system_settings_ibfk_1` FOREIGN KEY (`updated_by`) REFERENCES `users` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `user_id` int(11) NOT NULL AUTO_INCREMENT,
  `email` varchar(254) NOT NULL,
  `username` varchar(100) DEFAULT NULL,
  `password_hash` varchar(255) DEFAULT NULL,
  `role` enum('student','department_head','faculty','superadmin','accounting','cashier','campus_director','vpaa','university_president') NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `auth_version` int(11) NOT NULL DEFAULT 1,
  `must_change_password` tinyint(1) NOT NULL DEFAULT 0,
  `email_verified_at` datetime DEFAULT NULL,
  `last_login_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `email` (`email`),
  UNIQUE KEY `username` (`username`),
  KEY `idx_user_role` (`role`,`is_active`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`role` = 'student' or `password_hash` is not null and `username` is not null)
) ENGINE=InnoDB AUTO_INCREMENT=25 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `group_assessment_workflow_events`
--

CREATE TABLE `group_assessment_workflow_events` (
  `event_id` bigint(20) NOT NULL AUTO_INCREMENT,
  `group_assessment_id` int(11) NOT NULL,
  `event_type` enum('forwarded','returned','published') NOT NULL,
  `actor_user_id` int(11) NOT NULL,
  `reason` varchar(500) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`event_id`),
  KEY `idx_assessment_workflow_event` (`group_assessment_id`,`event_id`),
  KEY `idx_assessment_workflow_actor` (`actor_user_id`,`created_at`),
  CONSTRAINT `fk_assessment_workflow_assessment` FOREIGN KEY (`group_assessment_id`) REFERENCES `group_assessments` (`group_assessment_id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_assessment_workflow_actor` FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`user_id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
INSERT IGNORE INTO schema_versions (version) VALUES (35);

--
-- Dumping events for database 'evsu_petition_system'
--

--
-- Dumping routines for database 'evsu_petition_system'
--
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-11-29 12:44:41
INSERT IGNORE INTO schema_versions (version) VALUES (1);
INSERT IGNORE INTO schema_versions (version) VALUES (2);
INSERT IGNORE INTO schema_versions (version) VALUES (8);
INSERT IGNORE INTO schema_versions (version) VALUES (10);
INSERT IGNORE INTO schema_versions (version) VALUES (11);
INSERT IGNORE INTO schema_versions (version) VALUES (12);
INSERT IGNORE INTO schema_versions (version) VALUES (13);
INSERT IGNORE INTO schema_versions (version) VALUES (15);
INSERT IGNORE INTO schema_versions (version) VALUES (16);
INSERT IGNORE INTO schema_versions (version) VALUES (17);
INSERT IGNORE INTO schema_versions (version) VALUES (19);
INSERT IGNORE INTO schema_versions (version) VALUES (20);
INSERT IGNORE INTO schema_versions (version) VALUES (21);
INSERT IGNORE INTO schema_versions (version) VALUES (22);
INSERT IGNORE INTO schema_versions (version) VALUES (23);
INSERT IGNORE INTO schema_versions (version) VALUES (24);
INSERT IGNORE INTO schema_versions (version) VALUES (25);
INSERT IGNORE INTO schema_versions (version) VALUES (26);
INSERT IGNORE INTO schema_versions (version) VALUES (27);
INSERT IGNORE INTO schema_versions (version) VALUES (28);
CREATE TABLE IF NOT EXISTS program_subject_prerequisite_reviews (
  review_id bigint(20) NOT NULL AUTO_INCREMENT,
  program_id int(11) NOT NULL,
  target_subject_id int(11) NOT NULL,
  review_status enum('UNVERIFIED','PENDING_CONFIRMATION','PROPOSED_WITH_PREREQUISITES','VERIFIED_NO_PREREQUISITES','VERIFIED_WITH_PREREQUISITES') NOT NULL DEFAULT 'UNVERIFIED',
  source_reference varchar(255) DEFAULT NULL,
  created_at timestamp NOT NULL DEFAULT current_timestamp(),
  updated_at timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (review_id),
  UNIQUE KEY uq_program_subject_prereq_review_target (program_id,target_subject_id),
  KEY idx_program_subject_prereq_review_status (program_id,review_status),
  CONSTRAINT fk_program_subject_prereq_review_program FOREIGN KEY (program_id) REFERENCES programs (program_id) ON DELETE RESTRICT,
  CONSTRAINT fk_program_subject_prereq_review_target FOREIGN KEY (target_subject_id) REFERENCES subjects (subject_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS program_subject_prerequisite_edges (
  edge_id bigint(20) NOT NULL AUTO_INCREMENT,
  review_id bigint(20) NOT NULL,
  prerequisite_subject_id int(11) NOT NULL,
  created_at timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (edge_id),
  UNIQUE KEY uq_program_subject_prereq_edge (review_id,prerequisite_subject_id),
  KEY idx_program_subject_prereq_edge_subject (prerequisite_subject_id),
  CONSTRAINT fk_program_subject_prereq_edge_review FOREIGN KEY (review_id) REFERENCES program_subject_prerequisite_reviews (review_id) ON DELETE RESTRICT,
  CONSTRAINT fk_program_subject_prereq_edge_subject FOREIGN KEY (prerequisite_subject_id) REFERENCES subjects (subject_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO schema_versions (version) VALUES (29);

--
-- Migration 034 additions: Super Admin rate history and group reference sequence
--
CREATE TABLE IF NOT EXISTS `instructor_rate_history` (
  `rate_history_id` bigint(20) NOT NULL AUTO_INCREMENT,
  `faculty_id` int(11) NOT NULL,
  `previous_rate` decimal(12,2) DEFAULT NULL,
  `new_rate` decimal(12,2) NOT NULL,
  `actor_user_id` int(11) NOT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`rate_history_id`),
  KEY `idx_rate_history_faculty` (`faculty_id`,`created_at`),
  KEY `idx_rate_history_actor` (`actor_user_id`,`created_at`),
  CONSTRAINT `fk_rate_history_faculty` FOREIGN KEY (`faculty_id`) REFERENCES `faculty_profiles` (`faculty_id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_rate_history_actor` FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`user_id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `petition_group_reference_sequences` (
  `ref_year` smallint(5) unsigned NOT NULL,
  `last_value` int(10) unsigned NOT NULL DEFAULT 0,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`ref_year`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO schema_versions (version) VALUES (34);
-- Scoped canonical subject identity keys and historical master aliases.
-- Duplicate resolution is performed by the verified reconciliation runner;
-- this migration only creates the integrity structures.
CREATE TABLE subject_identity_registry (
  program_id INT NOT NULL,
  normalized_code VARCHAR(30) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  normalized_title VARCHAR(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  academic_units DECIMAL(4,1) NOT NULL,
  canonical_subject_id INT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (program_id,normalized_code,normalized_title,academic_units),
  KEY idx_subject_identity_registry_subject (canonical_subject_id),
  CONSTRAINT fk_subject_identity_registry_program FOREIGN KEY (program_id) REFERENCES programs(program_id) ON DELETE RESTRICT,
  CONSTRAINT fk_subject_identity_registry_subject FOREIGN KEY (canonical_subject_id) REFERENCES subjects(subject_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE subject_master_aliases (
  alias_subject_id INT NOT NULL,
  canonical_subject_id INT NOT NULL,
  program_id INT NOT NULL,
  normalized_code VARCHAR(30) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  normalized_title VARCHAR(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  academic_units DECIMAL(4,1) NOT NULL,
  reason VARCHAR(255) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (alias_subject_id),
  KEY idx_subject_master_alias_canonical (canonical_subject_id),
  CONSTRAINT fk_subject_master_alias_source FOREIGN KEY (alias_subject_id) REFERENCES subjects(subject_id) ON DELETE RESTRICT,
  CONSTRAINT fk_subject_master_alias_canonical FOREIGN KEY (canonical_subject_id) REFERENCES subjects(subject_id) ON DELETE RESTRICT,
  CONSTRAINT fk_subject_master_alias_program FOREIGN KEY (program_id) REFERENCES programs(program_id) ON DELETE RESTRICT,
  CONSTRAINT chk_subject_master_alias_distinct CHECK (alias_subject_id<>canonical_subject_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_versions(version) VALUES (40);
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

-- Migration 041: sandbox/live provider attempts are kept separate from the
-- official payments ledger; sandbox payments never satisfy GPC/accounting.
CREATE TABLE `hitpay_payment_attempts` (
  `attempt_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `payment_reference` varchar(80) NOT NULL,
  `student_id` int(11) NOT NULL,
  `petition_id` int(11) NOT NULL,
  `group_id` int(11) NOT NULL,
  `assessment_id` int(11) NOT NULL,
  `assessment_revision` int(11) NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `currency` char(3) NOT NULL,
  `environment` enum('sandbox','live') NOT NULL,
  `provider_request_id` varchar(100) DEFAULT NULL,
  `provider_transaction_id` varchar(191) DEFAULT NULL,
  `checkout_url` varchar(1024) DEFAULT NULL,
  `payment_method` varchar(80) DEFAULT NULL,
  `status` enum('pending','processing','paid','failed','expired','cancelled','reconciliation_required') NOT NULL DEFAULT 'pending',
  `receipt_control_number` varchar(100) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `verified_at` datetime DEFAULT NULL,
  `paid_at` datetime DEFAULT NULL,
  PRIMARY KEY (`attempt_id`), UNIQUE KEY `uq_hitpay_reference` (`payment_reference`),
  UNIQUE KEY `uq_hitpay_provider_request` (`environment`,`provider_request_id`),
  UNIQUE KEY `uq_hitpay_provider_transaction` (`environment`,`provider_transaction_id`),
  UNIQUE KEY `uq_hitpay_receipt_control` (`receipt_control_number`),
  KEY `idx_hitpay_student_assessment` (`student_id`,`assessment_id`,`status`),
  KEY `idx_hitpay_group` (`group_id`,`environment`,`status`),
  CONSTRAINT `fk_hitpay_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`),
  CONSTRAINT `fk_hitpay_petition` FOREIGN KEY (`petition_id`) REFERENCES `petitions` (`petition_id`),
  CONSTRAINT `fk_hitpay_group` FOREIGN KEY (`group_id`) REFERENCES `petition_groups` (`group_id`),
  CONSTRAINT `fk_hitpay_assessment` FOREIGN KEY (`assessment_id`) REFERENCES `fee_assessments` (`assessment_id`),
  CONSTRAINT `chk_hitpay_amount` CHECK (`amount` > 0 and `currency` = 'PHP')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `hitpay_payment_audit_events` (
  `event_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `attempt_id` bigint unsigned DEFAULT NULL,
  `event_type` varchar(60) NOT NULL,
  `payload_sha256` char(64) DEFAULT NULL,
  `result_code` varchar(40) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`event_id`), KEY `idx_hitpay_audit_attempt` (`attempt_id`,`created_at`),
  CONSTRAINT `fk_hitpay_audit_attempt` FOREIGN KEY (`attempt_id`) REFERENCES `hitpay_payment_attempts` (`attempt_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO schema_versions (`version`) VALUES (41);
CREATE TABLE IF NOT EXISTS program_subject_petition_availability (
  availability_id int(11) NOT NULL AUTO_INCREMENT,
  program_id int(11) NOT NULL,
  subject_id int(11) NOT NULL,
  status enum('OPEN','CLOSED') NOT NULL DEFAULT 'CLOSED',
  semester_id int(11) DEFAULT NULL,
  opened_at datetime DEFAULT NULL,
  opened_by int(11) DEFAULT NULL,
  closed_at datetime DEFAULT NULL,
  closed_by int(11) DEFAULT NULL,
  updated_at timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (availability_id),
  UNIQUE KEY uq_program_subject_petition_availability (program_id,subject_id),
  KEY idx_program_subject_petition_availability_status (program_id,status),
  KEY fk_pspa_semester (semester_id),
  KEY fk_pspa_opened_by (opened_by),
  KEY fk_pspa_closed_by (closed_by),
  CONSTRAINT fk_pspa_program FOREIGN KEY (program_id) REFERENCES programs (program_id) ON DELETE RESTRICT,
  CONSTRAINT fk_pspa_subject FOREIGN KEY (subject_id) REFERENCES subjects (subject_id) ON DELETE RESTRICT,
  CONSTRAINT fk_pspa_semester FOREIGN KEY (semester_id) REFERENCES semesters (semester_id) ON DELETE RESTRICT,
  CONSTRAINT fk_pspa_opened_by FOREIGN KEY (opened_by) REFERENCES users (user_id) ON DELETE SET NULL,
  CONSTRAINT fk_pspa_closed_by FOREIGN KEY (closed_by) REFERENCES users (user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO schema_versions (`version`) VALUES (42);
