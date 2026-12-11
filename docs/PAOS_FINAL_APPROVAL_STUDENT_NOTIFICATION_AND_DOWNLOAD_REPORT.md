---
title: "PAOS Final Approval, Student Notification, and Download Report"
date: 2026-12-01
phase: "President Final Approval and Student Document Distribution"
status: "Partial — implementation added; student document distribution remains disabled pending institutional privacy authorization and isolated end-to-end validation"
project: "Smart Petitioned Subject Management System EVSU"
schema_version_expected: 26
production_database_modified: false
migrations_executed: false
---

# PAOS Final Approval, Student Notification, and Download Report

## 1. Executive summary

Implemented the server-side final V6 verification hook, retry-safe individual notification delivery, student-only V6 authorization, secure viewing and downloading through the existing streaming endpoint, and My Petitions/detail links. The existing PAOS generator and approval chain remain in use. No database schema or production data was changed.

Student delivery of the complete group PAOS is **default-off** through `PAOS_STUDENT_FULL_DOCUMENT_DISTRIBUTION`. The available project documentation does not establish institutional authority to disclose all petitioners' names and student identifiers to every group member. Until EVSU authorizes that disclosure, students can see the fully approved status, control number, and V6 label, but receive no document actions or final-document notification. This is a required policy decision, not a technical default to override.

Final status: **Partial**. Syntax, financial computation, and PDF-generation checks passed. An isolated schema-26 database and working MariaDB service were unavailable, so approval integration, student authorization, idempotency under concurrency, and authenticated browser acceptance remain unverified.

## 2. Initial PAOS functionality

PAOS already used a single immutable version generator and private storage. It records V1 after Department Head approval, V2 at Accounting assessment publication, V3 at Accounting approval when supported by migration 025, and V4–V6 at the remaining approvals. The existing endpoint checked employee authorization, file-key format, storage containment, and stored SHA-256. Students and faculty were denied document access. The notifications table already provided a unique `(user_id, event_key)` key and the student account menu displayed notifications.

The project context records production schema 24, with migrations 025 and 026 unapplied. That context was not confirmed against MariaDB during this task because the configured DB connection failed with error 2002.

## 3. Implemented features

- After the existing stage-5 generation flow returns, the application verifies final status, V6/current stage, all five approved workflow records, full payment, PDF MIME metadata, private file presence, and SHA-256 before attempting notifications.
- Added an opt-in policy gate for complete group PAOS distribution. Its default is off.
- Added per-student final-approval notifications for active student accounts with an approved petition, enrolled term, and exact petition-group membership.
- Added collision-safe per-user/per-document event keys backed by the existing unique database index. Repeated finalization and notification recovery do not create duplicate rows.
- Added student streaming access for V6 only, under the opt-in policy and exact membership/eligibility checks. Other roles retain their existing access rules; faculty remain denied.
- Added final status/control-number display in My Petitions and petition details. View and download actions appear only when the policy gate is enabled and the V6 document verifies.
- Final-approval notification links open the matching petition detail page. Existing mark-all-read and unread-count behavior remains in use.

## 4. Exact files modified

- `app/paos.php`
- `paos_document.php`
- `app/notifications.php`
- `app/student_data.php`
- `student/student_myPetition.php`
- `app/petition_detail.php`
- `docs/PAOS_FINAL_APPROVAL_STUDENT_NOTIFICATION_AND_DOWNLOAD_REPORT.md` (this report)

## 5. President finalization integration

No second PAOS generator was introduced. The existing `paos_after_decision()` → `paos_after_stage()` → `paos_generate_stage()` path remains responsible for V6 creation and immutable file/version records. Post-stage processing checks the resulting document and exact V6 revision before it can notify. Repeated calls for a completed V6 safely rerun notification delivery without regenerating or overwriting the PDF.

Finalization still requires the existing ordered approvals and payment gates. A generation or integrity failure cannot trigger a success notification.

## 6. Student notification implementation

The existing `notifications` table and service are reused. The title is “Your Petition Has Been Fully Approved!” The message uses the stored subject identity, PAOS control number, finalization date, and approved status. One row is targeted to each eligible student account, carrying its own petition ID and group ID.

Notifications are created only when distribution is enabled and the finalized V6 passes verification. The existing student notification list links this event type to the associated `student/view_petition.php` detail. Existing read/unread state and mark-all-read action are preserved.

## 7. View Final PAOS implementation

The existing `paos_document.php` secure stream endpoint now admits students only after shared authorization succeeds. Student requests are restricted to version 6 and a verified finalized PAOS. View mode uses `Content-Disposition: inline`, private no-store caching, MIME and nosniff headers, and logs the student access in the existing audit log.

## 8. Download Final PAOS implementation

Download mode uses the same stored immutable bytes and `Content-Disposition: attachment`. The student filename is `PAOS-[CONTROL-NUMBER]-FINAL.pdf`, derived from the trusted control number after safe-character filtering. Downloads do not regenerate documents.

## 9. Authorization and privacy safeguards

Student authorization requires an active authenticated student account; enabled institutional distribution; exact group membership through matching petition, student, and group relationships; approved petition status; enrolled term; active student record; group approval; a valid five-stage approval prefix; finalized V6; and a file that passes storage containment and SHA-256 verification. URL version changes cannot grant access to V1–V5. Non-members, inactive/deleted students, faculty, and students without an eligible petition are denied.

The entire PAOS can contain other petitioners' personal information. No written institutional authorization for full group disclosure was found in the reviewed project material. Therefore the environment setting is deliberately off by default. Do not enable it until the authorized EVSU privacy/policy owner records approval and deployment owners configure the application accordingly. The official PDF is not silently redacted or replaced.

## 10. Multi-student petition support

Each eligible approved petitioner is selected independently from the existing group membership, petition, student, user, and enrollment relationships. Each receives an individual notification and independently passes the access check. All members use the same group control number and stored V6 bytes.

## 11. Idempotency and retry handling

The event key is stable per PAOS registry ID and student user ID. The existing unique `(user_id,event_key)` database constraint provides concurrency protection. Duplicate inserts are harmless. If notification insertion fails after finalization, the finalized PAOS remains intact; a subsequent finalization retry or eligible student's My Petitions load retries delivery. Partial delivery is safe because successful per-student rows are not duplicated.

## 12. PDF integrity verification

Delivery calls the existing file-key regular expression, private storage `realpath()` containment, and `hash_equals()` SHA-256 validation. The finalization hook verifies V6 before sending notifications; each student request rechecks it before streaming. Earlier revisions remain append-only and are not rewritten.

## 13. Actual tests and results

- `php -l` passed for all six modified PHP files.
- `php tests/test_paos_financial_computation.php` passed. It exercised lecture/laboratory computation, cent allocation, PAOS financial snapshot/text, and synthetic PDF rendering.
- `php test_paos_pdf.php` generated a 139,804-byte PDF in the system temporary directory.
- A read-only database identity/schema probe failed to connect to MariaDB (error 2002). No database writes or migrations were attempted.
- `tests/test_paos_full_workflow_regression.php`, `tests/test_paos_migrations_025_026_restore.php`, and end-to-end database tests were not run: no verified disposable schema-26 target was available, and the production database must not be used as a test target.
- No production migrations, production test accounts, synthetic production documents, or database mutations were made.

## 14. Browser testing evidence

Playwright MCP opened the local site root at `http://127.0.0.1/SMART-PETITION-BACKUP/` and confirmed the public landing page rendered. An authenticated student acceptance run was not performed: the MariaDB connection was unavailable and no isolated schema-26 test environment was verified. Therefore no claims are made about browser testing of final approval, notifications, PDF viewing, or downloading.

## 15. Database changes

None. No migration was created or executed. The implementation uses the existing notification event key, PAOS registry/version, approval, student, and enrollment tables. Deployment requires migrations 025/026 and schema version 26 for the complete current workflow, but they remain unapplied to production.

## 16. Remaining limitations

- Institutional authorization for full PAOS disclosure to petition-group members remains unresolved; full student PDF access and finalization notifications are disabled until the policy setting is explicitly enabled.
- The live MariaDB connection failed, so the database identity/schema state was not independently confirmed in this run.
- No disposable schema-26 end-to-end run covered president approval through notifications, authorization denials, retries/concurrency, or byte-identical view/download behavior.
- No authenticated student browser acceptance test was completed.
- Employee workflow regression and final V6 generation remain unverified in this task.

## 17. Deployment prerequisites

1. Obtain and document institutional privacy authorization for group-wide full PAOS disclosure.
2. Deploy to a verified schema-26 environment with migrations 025/026 applied through the approved deployment process; do not apply them to production as part of this report.
3. Configure `PAOS_STUDENT_FULL_DOCUMENT_DISTRIBUTION=1` only after policy authorization.
4. Run the PAOS financial, full workflow, migration restore, PDF integrity, authorization, notification retry/concurrency, and authenticated browser acceptance tests against an isolated schema-26 clone and isolated private upload directory.
5. Review production deployment, HTTPS/session settings, private upload permissions, and audit retention before enabling student access.

## 18. Final status

**Partial.** Code paths and UI integration are implemented, and the privacy gate defaults to disabled. Production readiness is not claimed. Institutional privacy authorization, verified schema-26 deployment, database-backed regression, and authenticated browser acceptance remain outstanding.
