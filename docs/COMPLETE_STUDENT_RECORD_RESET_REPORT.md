# Complete Student Record Reset — End-to-End Testing Report

**Date:** 2026-12-02 (Asia/Manila)  
**Outcome:** A clean, isolated testing database and loopback-only application URL are ready. The active `evsu_petition_system` database was not modified. The target email and Student ID are available only in the clean testing database; they remain in the original database by design.

## Isolation and source

The previously verified restore `evsu_student_delete_restore_20261201T171146Z` was used as the source. Before creating the test copy, checks confirmed that it was a distinct schema from `evsu_petition_system`, contained exactly one matching target student account and Student ID, and had no schema grants to the original application account. The restored source was retained unchanged because the target is linked to shared petition, payment, and PAOS history.

A new database, `evsu_petition_e2e_test_20261202`, was created from that isolated restore. The earlier protected backup remains at `/home/kean/secure_backups/student_account_deletion_20261201T171146Z/evsu_petition_system.sql`, SHA-256 `1e8752c6a3485162d3cb4f2f8ec919437edf5cedc0f08b1bd5b05698bff6efc7`; its checksum and isolated restore were verified in the prior account-deletion preparation report.

## Reset and deleted rows

The source restore showed why a target-only removal could not preserve all shared history: the target participated in four petition groups, including a shared approved group with assessment/payment records and a shared group with a PAOS document. The target was associated with 4 petitions, 4 group memberships, 4 petition documents, 1 directly linked assessment and payment, 10 enrollment records, 16 OTP records, 3 notifications, and 174 audit entries. No academic proof or student-subject record existed for the target.

To avoid altering shared records or other real accounts, the clean test database was reset to contain no prior student transactional history. All three student accounts in the restored source copy were removed from this new test database; employee and Super Admin accounts were preserved. Row counts below are the actual rows deleted in the committed reset transaction:

| Table | Rows deleted |
|---|---:|
| `users` where role is `student` | 3 |
| `students` | 3 |
| `student_academic_profiles` | 1 |
| `student_term_enrollments` | 13 |
| `student_subject_records` | 0 |
| `academic_proofs` | 0 |
| `academic_proof_records` | 0 |
| `academic_proof_verifications` | 0 |
| `student_otps` | 27 |
| `petition_groups` | 5 |
| `petitions` | 7 |
| `petition_group_members` | 7 |
| `petition_documents` | 7 |
| `fee_assessments` | 3 |
| `payments` | 3 |
| `group_assessments` | 2 |
| `petition_approvals` | 9 |
| `petition_administrative_actions` | 3 |
| `paos_documents` | 1 |
| `paos_document_versions` | 1 |
| `notifications` | 8 |
| `audit_logs` | 881, including all 174 target-actor entries |
| `auth_rate_limits` | 72 |

The first reset attempt encountered the foreign key from petitions to student-term enrollments. It was rolled back; verification showed all pre-reset rows were still present. The corrected transaction deleted children and petitions before their parent groups and enrollments, then committed. Foreign-key checks remained enabled (`@@FOREIGN_KEY_CHECKS=1`). No `DROP`, `TRUNCATE`, schema change, or foreign-key-check disabling was performed.

The clean test database has no student-role users, students, enrollment records, petitions, petition groups, student documents, assessments, payments, PAOS records, OTPs, notifications, or audit entries. There is no separate profile-picture table in this schema. A fresh empty session directory was prepared for the test app; no account session files were copied. Anonymous session files created during page verification were removed before handoff.

## Preserved catalog, staff, settings, and schema

Counts in the clean test database match the restored source for the preserved configuration:

| Preserved data | Rows / value in source and test database |
|---|---:|
| Subjects | 80 |
| Total subject academic units (`subjects.units`) | 239.0 |
| Subject-program associations | 80 |
| Programs | 35 |
| Departments | 7 |
| Existing `subject_prerequisites` relationships | 27 |
| Standalone prerequisite edges | 3 |
| Standalone prerequisite reviews | 4 |
| Program subject identities | 80 |
| System settings | 1 |
| Employee profiles | 13 |
| Non-student user accounts | 13 |
| Schema-version rows | 21 |

All non-student role counts matched: 2 department heads, 5 faculty, 1 Super Admin, 2 Accounting, 1 campus director, 1 VPAA, and 1 university president. Database tables and foreign-key structure were copied from the restored source; all 103 foreign-key constraints are present in both. PAOS, Accounting, approval-workflow, academic catalog, and prerequisite table structures remain available; their prior transaction rows were removed only from this clean test database.

## Separate local testing application

- **Testing URL:** `http://127.0.0.1:8081/student/student_login.php?mode=signup`
- **Test database:** `evsu_petition_e2e_test_20261202`
- **Application copy:** `/opt/lampp/htdocs/SMART-PETITION-BACKUP-TEST`
- **Isolated upload storage:** `/tmp/evsu-petition-e2e-20261202/uploads`
- **Isolated PHP sessions:** `/tmp/evsu-petition-e2e-20261202/sessions`
- Both storage directories are mode `700`, outside the web root. The application copy uses a separate `.env`, a separate session path, and a dedicated database account with only `SELECT`, `INSERT`, `UPDATE`, and `DELETE` on the test database. It has no DDL or administrative privileges.
- SMTP settings were copied privately so the user can manually initiate OTP delivery. No OTP was requested or sent as part of this reset. No replacement student account was created.

## Actual verification results

- The registration page returned HTTP 200 and displayed a registration form.
- Requests for the testing `.env`, `app/config.php`, and a SQL schema file returned HTTP 404. The environment response contained no database password.
- In the test database, exact-email match count is 0 and Student ID match count is 0. Student account count is 0. The registration page connected successfully to the test database.
- In the original database, the exact email and Student ID still each match one record, confirming this task did not change the original database.
- Catalog, unit totals, prerequisite configuration, employee roles, system settings, and schema-version row counts matched the isolated source restore.
- Foreign-key checks remained enabled, and no foreign-key error occurred in the committed reset. No account was automatically registered.

## Limitations and handoff

- The restored source schema does not contain an `official_student_roster` table. The current registration code therefore cannot cross-check the Student ID/email pair against an official roster in this test database. The unique email and Student ID checks are clear, but institutional roster eligibility is not verified here.
- OTP delivery was not exercised; the user should initiate registration manually and confirm receipt in the target mailbox. No OTP or private academic document is included in this report.
- The original database still contains the original account and its retained records. This is intentional under the instruction not to modify `evsu_petition_system`.
- The source restore and clean test database both contain copies of database data. Retain access controls and remove either database only through a separately authorized retention process; this task did not use `DROP`.
- The project report and Obsidian report were compared byte-for-byte and had matching SHA-256 digests at final verification. The matching digest is provided in the handoff message because adding a file’s own digest to its contents would change that digest.
