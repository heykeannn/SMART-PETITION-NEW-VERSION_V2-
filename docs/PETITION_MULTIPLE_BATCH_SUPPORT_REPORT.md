# Multiple Petition Batch Support

Date: 2026-12-03. **Implemented and validated. No migration is required.** Production batch creation remains an explicit authenticated Super Admin action.

## Root cause and schema finding

The previous submission code fetched one group by exact subject identity and term, then rejected it if approved. It neither selected among independent batches nor provided an administrator action to create a replacement collecting group.

Inspection of the active schema refined the earlier report: `petition_groups.idx_petition_groups_program_subject_identity` is an ordinary index, not a unique constraint. The legacy unique key covers `(curriculum_subject_id, semester_id)`; standalone groups have NULL curriculum IDs. Consequently, multiple standalone groups for the same exact identity and term are already supported by the schema. Each existing **group ID is its batch ID**. No new batch identifier, constraint removal, migration, or production DDL was necessary.

The existing `petitions.active_student_id` unique key still prevents a student from holding multiple pending/under-review/approved petitions for the same catalog subject and term, across batches. Rejected/cancelled applications retain the existing retry behavior. Historical group IDs, foreign keys and financial references were preserved.

## Actual implementation

- [petition_batches.php](../app/petition_batches.php): shared batch resolver and authorized creation/empty-cancellation service. A batch collects submissions only while pending/under review and before Department Head approval. Resolution requires exactly one collecting batch for the exact identity and term; zero or multiple matches return clear blocking messages. Closed groups are never reopened or reused.
- [petitions.php](../app/petitions.php): preliminary availability and final submission use that resolver. Student submission no longer creates groups. Final submission revalidates the current offering and duplicate rule and locks the selected batch. Current locking reads of Department Head approvals prevent an earlier repeatable-read snapshot from hiding a committed decision.
- [subject_prerequisite_management.php](../superadmin/subject_prerequisite_management.php), [batch controls](../superadmin/components/petition_batch_controls.php), and [management JavaScript](../assets/js/subject_prerequisite_management.js): existing **Manage exact identity** now shows term-specific batch references, status, minimum and application count, plus **Create Open Batch** and **Cancel Empty Batch**. Switching terms updates the controls; save/create/cancel retains the selected subject and term. Existing styling is reused. Direct access to the included controls returns 404.
- Added [HTTP/concurrency tests](../tests/test_multiple_petition_batches_http.py) and [workflow/isolation tests](../tests/test_multiple_petition_batches_workflow.php).

Creating a batch requires Super Admin, CSRF, a structurally valid exact program identity, a saved accepting/non-regular offering, an active term and open petition window. Creation copies the committed offering minimum and writes an audit entry in the same transaction. It does not invent an instructor, financial metadata, identity verification or prerequisites. A second creation request is rejected while any collecting batch exists.

All application group creation now passes through this service. Creation, offering saves and student submission share the program → offering → group lock order, including when no batch exists yet. Concurrent requests cannot independently create competing batches through the application. Unexpected duplicate collecting groups created externally are detected and blocked, never selected arbitrarily.

Only a completely unused collecting batch can be cancelled through the new button; applications, membership, approvals, PAOS or group assessment records block that action. Populated batches continue through the existing review/administrative cancellation workflow and its financial protections. Existing pending batches remain usable; initial batches for offerings without a group must now be explicitly created by Super Admin.

## Database safety and backup

Verified XAMPP MariaDB using `/opt/lampp/bin/mysql`, `/opt/lampp/bin/mysqldump` and `/opt/lampp/var/mysql/mysql.sock`. Fresh consistent backup:

`/home/kean/evsu-multiple-batches-20261203-a2eS54/production-before.sql`

Protected directory mode **0700**, backup mode **0600**, outside the web root. SHA-256:

`0785c04d994878c10093a21e7ef72fd3cef6b2c457395c54afe5c83217cfe540`

Restored into isolated `evsu_batches_restore_test_20261203`. Canonical ordered dumps of the restore and active database compared **identically**, including schema/data, triggers/routines/events. CHECK TABLE passed for groups, petitions, membership, PAOS documents/revisions, group/student assessments and payments. The temporary restore database was then removed; the protected backup remains.

Production canonical dumps before and after implementation/testing also compared **identically**. **No production DML, schema changes, migrations or privilege grants were performed.** Application schema-creation privileges were not granted. Existing migrations were not replayed. Since no schema deployment is needed, no new DDL authorization is pending.

## Focused tests and actual results

Tests used authenticated Playwright MCP and real HTTP requests against the same project source on isolated `127.0.0.1:8093`, with synthetic accounts/database/storage in `evsu_prereq_browser_20261203`. The temporary server was stopped afterward. Production student accounts and submissions were not used.

| Mandatory test | Actual result |
| --- | --- |
| Approved historical group unchanged | Passed. Synthetic approved group **23**, its petitions/members/approvals, assessments, payments, prerequisite configuration, PAOS rows and six PDF hashes compared identically before/after the new workflow. Production group **13** and the entire production database dump also remained unchanged. |
| Super Admin creates a separate open batch in the same term | Passed through the browser **Create Open Batch** button: group **37** alongside approved group 23, exact identity **22**, term **7**. Empty cancellation also passed without touching history. |
| Eligible students submit to the new batch | Passed. Target **5.0** and configured prerequisite **2.8** independently validated. Two concurrent HTTP submissions and one normal browser Submit click saved petitions **36, 37, 38** to authorized batch **39**. Browser final POST returned **200**, `ok:true`, and redirected to My Petitions. All documents/evidence initially remained pending. |
| Duplicate applications blocked | Passed. Repeat final submission returned **422**, the active-subject/term message, and no additional application. The database uniqueness rule remains unchanged across batches. |
| Concurrent requests do not create duplicate batches | Passed. Four independent authenticated creation requests produced **one** batch 39; one returned **303**, three returned explicit existing-open-batch errors. Concurrent students joined that batch without creating another. |
| New batch owns its PAOS | Passed. Department Head approval generated **PAOS ID 3**, control **EVSU-PAOS-2026-000003**, independently of historical PAOS ID 2/control 000002. |
| Existing PAOS/financial records unchanged | Passed. Ten historical record sets compared identically, and all six historical PDF SHA-256 values remained unchanged after new assessments/payments/approvals. |
| Accounting/downstream compatibility | Passed. New batch generated its own assessment and three student obligations; payment remained mandatory; Accounting, Campus Director, VPAA and University President approvals succeeded through the unchanged workflow. New batch reached approved status with six independent PAOS revisions whose PDF hashes passed integrity checks. |

Additional passing checks: ambiguous open batches rejected; pending target evidence blocked Department Head approval; passing prerequisite verification remained mandatory; batch audit failure rolled back the inserted group and displayed an error without success; students could not create batches (403); missing CSRF was rejected (419); populated/approved batch cancellation was rejected; another batch could be authorized after closure; locked resolution honored Department Head closure.

Totals: **17 HTTP/concurrency checks**, **59 focused workflow/isolation checks**, **3 final locking checks**, authenticated administrator/student browser operations, direct-access protection, syntax checks and editor diagnostics passed. The original prerequisite configuration was reused unchanged. Tests deliberately used existing synthetic **CCNA 223 / CCNA 213**, demonstrating generic behavior without changing production CCNA 323 records. The production CCNA 323 browser submission has not been performed.

Test-harness corrections: an initial baseline query used the wrong PAOS version column name; duplicate testing initially reused consumed OCR receipts; an unauthorized-request helper incorrectly tried to extract CSRF from a denied page. These helper issues were corrected, and successful checkpoints were resumed. Repeated synthetic admin logins reached the existing login throttle; the authenticated synthetic browser session was reused to finish, without altering authentication controls. The application fixes did not require relaxing validation or authentication.

Evidence: [Super Admin creates separate batch](./screenshots/multiple-batches-admin-created.png), [student target/prerequisite ready](./screenshots/multiple-batches-student-ready.png), [successful My Petitions entry](./screenshots/multiple-batches-student-submitted.png). Protected detailed results, baseline, backup, browser evidence and source patch are under `/home/kean/evsu-multiple-batches-20261203-a2eS54/`.

## Production readiness and exact manual steps

Source changes are active. Existing CCNA 323 group **13** remains approved for exact identity **12**, term **5**, **2024–2025 Second Semester**. Its offering is accepting petitions, non-regular, active and inside its petition window, with saved minimum **1**. No replacement production batch was created by impersonating a Super Admin.

1. Log in as Super Admin and hard-refresh **Subject & Prerequisite Management**. Open CCNA 323 → **Manage exact identity**. Explicitly select **2024–2025 Second Semester** (term 5), not 2022–2023. Direct selection: `subject_prerequisite_management.php?program_id=1&search=CCNA+323&identity_id=12&semester_id=5`.
2. If a different minimum is intended, set it and click **Save Offering** first. Confirm the committed value. Batch creation uses this saved value, not unsaved edits.
3. Click **Create Open Batch**. Confirm its new reference/ID, pending status and correct minimum appear alongside closed historical group 13. The creation button becomes disabled while a collecting batch exists. Do not change group 13.
4. In Student Application, refresh/revalidate CCNA 323 target **5.0** and configured CCNA 313 prerequisite **2.8** using genuine evidence. Submit becomes enabled when the existing academic/enrollment checks pass and the authorized batch is available. Submit and confirm the new pending application under My Petitions. An already active/approved application by the same student for that subject/term remains a duplicate.
5. Department Head assigns an eligible instructor, verifies original target/prerequisite evidence and approves the new batch through the existing workflow. Its PAOS, assessments, payments and later approvals remain scoped to its own group ID. After Department Head approval, collection is closed and Super Admin can authorize the next batch if needed.

Remaining operational step: **an authenticated Super Admin must create the intended production batch**. No migration or deployment approval is required for this implementation. Existing financial metadata requirements remain in place; no class hours, instructor details or rates were guessed. The focused financial test used existing complete synthetic metadata and does not certify production CCNA 323 financial completeness.

## Rollback

Task-only patch: `/home/kean/evsu-multiple-batches-20261203-a2eS54/multiple-batches-fix.patch`. From the project directory, run `git apply --check -R` with that path, then `git apply -R` with the same path only if the check passes. The reverse check passed at report creation. This restores only this task's source edits and removes its two new runtime files; preserve unrelated/subsequent changes.

Production database rollback is unnecessary because no production records/schema were changed. Once production has multiple same-term batches, reverting to the former single-group resolver would restore the original ambiguity/blocker: do not revert that resolver without a compatible selection plan. Preserve every new batch and its historical relationships. A full backup restore would be a separate controlled recovery operation, not an ordinary code rollback. An identical copy of this report is saved in `/home/kean/Documents/EVSU_Knowledge/`.
