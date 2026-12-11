# Student Account Deletion — End-to-End Test Preparation Report

**Date:** 2026-12-02 (Asia/Manila)  
**Target database:** `evsu_petition_system`  
**Outcome:** **Deletion stopped before any active-database mutation.** The identified account is linked to retained audit history, shared petitions, shared financial records, and a PAOS document. Full deletion cannot be guaranteed without deleting or rewriting protected institutional history, which is outside this authorization.

## Pre-deletion identity check

The authorized XAMPP MariaDB runtime was reachable (MariaDB 10.11.19). The active database reported exactly one student-role account whose email exactly matched `keanandre.maglasang@evsu.edu.ph` (`user_id=1`), and exactly one associated student profile (`student_id=1`). The account was active at the time of inspection. No password, OTP code, private academic document content, or credential hash was read into this report.

## Backup and restore verification

- A fresh private SQL backup was created at `/home/kean/secure_backups/student_account_deletion_20261201T171146Z/evsu_petition_system.sql`.
- The backup directory is mode `700`; the dump is mode `600` and is 244,600 bytes.
- SHA-256: `1e8752c6a3485162d3cb4f2f8ec919437edf5cedc0f08b1bd5b05698bff6efc7`.
- `sha256sum -c` returned `OK`.
- The dump was restored into the isolated schema `evsu_student_delete_restore_20261201T171146Z`. All 51 base tables restored and their row counts matched the active database at the time of backup.
- The isolated restore is retained because the instruction prohibited `DROP`. It contains a protected copy of the database. Remove it only through a separately authorized retention procedure that permits dropping that exact isolated schema.
- No active database rows were modified. The isolated restore is the only database change made for this task.

## Associated records found before deletion

Counts below are limited to records directly keyed to the target account/student or to its petitions. No document contents were opened.

| Table / relationship | Rows found |
|---|---:|
| `users` exact email, role `student` | 1 |
| `students` | 1 |
| `student_academic_profiles` | 1 |
| `student_term_enrollments` | 10 |
| `student_subject_records` | 0 |
| `academic_proofs` | 0 |
| `academic_proof_records` through target proofs | 0 |
| `academic_proof_verifications` through target proofs | 0 |
| `student_otps` by `student_id` | 16 |
| `student_otps` by exact email | 1 |
| `notifications` | 3 |
| `petitions` owned by target student | 4 |
| `petition_group_members` for target student | 4 |
| `petition_documents` through target-owned petitions | 4 |
| `fee_assessments` directly linked through target-owned petitions | 1 |
| `payments` through those directly linked assessments | 1 |
| `audit_logs` where target is actor | 174 |
| `curriculum_document_imports` where target is importer | 0 |
| `petition_administrative_actions` where target is actor | 0 |
| `paos_documents` where target is recorded as closer | 0 |
| `paos_document_versions` where target is recorded as actor | 0 |
| `auth_rate_limits` matching inspected exact-email hash pattern | 0 |

Group-level safety checks found four associated petition groups: two cancelled single-member groups; one approved two-member group with two assessments and two payments; and one cancelled two-member group with a PAOS document. The latter group-level records may include other students and were not altered. These are protected shared/institutional records and are not safe to remove as part of a single-account deletion.

## Foreign-key and deletion safety

`audit_logs.actor_user_id` references `users.user_id` with `ON DELETE RESTRICT`. The target is the actor on 174 audit entries. Deleting the user while preserving audit history is therefore blocked by the live schema. Other student-owned tables also have restrictive foreign keys to `students`. No foreign keys were disabled, and no `TRUNCATE`, `DROP`, or schema changes were executed.

The shared approved petition group, its assessment/payment history, and the PAOS-bearing shared group independently meet the stated stop conditions. Deleting only the target’s directly keyed rows would not remove these group-level records, and deleting broader petition history would violate the preservation requirements. Accordingly, no transaction attempting deletion was started.

## Deletion and integrity results

- Target account, student profile, and associated records: **not deleted**.
- Other student and employee accounts: **not modified**.
- Subject catalog, academic units, prerequisite configuration, programs, PAOS, Accounting, payments, and approval workflows: **not modified**.
- Active database: no row changes were made by this task.
- Backup restore: 51/51 base-table row counts matched at restore time.
- Foreign-key integrity: no delete was attempted, so no new orphan references were introduced. Existing restrictive foreign keys remain enabled.
- Registration readiness: the exact email remains occupied by the existing account. Fresh registration with that email is **not ready** until an institutionally approved removal or pseudonymization process resolves the retained-history references.
- Authenticated registration/OTP flow: not exercised because the account was not removed and no replacement account was authorized.

## Recommended safe path and remaining limitations

Obtain an institutional retention decision for the 174 audit entries and the shared petition/financial/PAOS records. If policy requires keeping those records, use a separately approved tombstone or pseudonymization process that preserves `user_id` referential integrity and audit attribution while releasing the email; validate that process against a restored copy first. Do not delete shared petition, assessment, payment, PAOS, or audit rows to force the requested email to become available. This report does not authorize or perform that alternative.

The requested full account deletion and fresh-registration readiness remain incomplete. The backup and isolated restore are verified, but the explicit safety conditions prevent deletion.
