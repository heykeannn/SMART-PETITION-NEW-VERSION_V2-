# Student Application Final Sequence and Submission Fix

## Result

The targeted implementation and focused synthetic acceptance tests passed. Academic Grade Evidence now precedes prerequisites; Submit Petition stays visible at the bottom and enables only after the applicable preliminary checks pass. A combined genuine-format synthetic screenshot independently produced target **5.0** and prerequisite **2.8**, and the normal browser submission saved petition **29**, group **31**, pending Department Head review.

**Active-data action still required:** the Super Admin must verify the real CCNA 323 and CCNA 313 exact identities against an actual source. No production identities were automatically verified and no production records or schema were changed by this task.

## Actual root causes and changes

- The template placed prerequisites before target evidence. It now orders Petition Information → target upload → detected target information → prerequisites and each detected prerequisite record → Submit Petition. The prerequisite section stays hidden and its inputs disabled until the currently selected target file passes grade 5.0 validation. Explicit no-prerequisite configurations skip that section.
- JavaScript set `finalSection.hidden = !canSubmit`. The final section is now always visible, with a disabled button until requirements pass and one readiness message showing the unresolved step or exact server eligibility reason.
- Duplicate summary/readiness error messages were removed; upload errors remain in their existing progress component. Retrying/replacing target evidence invalidates the prerequisite checks and hides their upload section until the new target passes.
- Prerequisite validation sent the same file twice in one request, under `grade_record` and `prerequisite_proof`, approximately doubling the payload. It now sends only `prerequisite_proof`. File metadata still shows the selected file size; progress bytes are explicitly labeled **Request**, including multipart overhead. Final submission correctly includes both evidence fields, even when they contain the same screenshot.
- Preliminary eligibility now explicitly checks prerequisite identity review as well as exact mapping. Messages identify the subject code and the existing authorized Super Admin action; a passing OCR result cannot bypass an unverified identity.
- The existing **Manage exact identity → Verify Identity** action is retained. Its confirmation accurately covers program/code/title/academic units, rather than asserting financial classification. The service locks the exact row inside its transaction and requires a valid catalog/program association, complete code/title/positive units, source reference, explicit confirmation and a Super Admin actor. It preserves all class-hour values and records the existing verification audit trail.

Existing component markup/classes, styles, header, sidebar, OCR engine, transactional petition service, PAOS, Accounting, payment and downstream approval implementations were preserved.

## Files modified

- [app/academic_evidence.php](../app/academic_evidence.php)
- [app/curriculum_management.php](../app/curriculum_management.php)
- [app/standalone_subject_prerequisites.php](../app/standalone_subject_prerequisites.php)
- [assets/js/student_apply.js](../assets/js/student_apply.js)
- [assets/js/student_upload_progress.js](../assets/js/student_upload_progress.js)
- [student/student_apply.php](../student/student_apply.php)
- [superadmin/subject_prerequisite_management.php](../superadmin/subject_prerequisite_management.php)

No migrations were rerun. Deployed versions 027/032/033 remain present; 028 remains absent.

## Focused test results

| Test | Actual result |
|---|---|
| Focused authenticated synthetic HTTP | **19 checks passed**: target-first server enforcement, combined-document 5.0/2.8 selection, target and prerequisite identity blockers, required source/confirmation, ordinary Super Admin verification action, unchanged 0/0 hours, explicit no-prerequisite route and successful save |
| Authenticated Playwright reported scenario | Passed: prerequisites initially hidden; Submit visible/disabled; target PNG 5.0 at **99.2%**; matching prerequisite uploader appears afterward; same PNG separately reads 2.8 at **98.9%**; Submit enables; ordinary click saves petition 29/group 31 and redirects to My Petitions |
| Explicit no-prerequisite browser route | Passed using a fresh synthetic subject: no prerequisite section before/after target validation, Submit visible and enabled after target 5.0 |
| No-prerequisite persistence | HTTP saved petition **28**, group **30**, with no prerequisite uploads |
| Same screenshot / data integrity | Saved target and prerequisite SHA-256 values are identical, with independent row extraction/receipt binding; both original evidence records remain pending |
| Department Head mandatory checks | **3 passed**: approval blocked for unverified target; with temporary synthetic target verification, approval still blocked for unverified prerequisite; all temporary changes rolled back and no approval was created |
| Syntax and editor diagnostics | Five PHP files, two JavaScript files and focused whitespace checks passed; no editor errors |

Only isolated `evsu_prereq_browser_20261203` records were created or changed. The previous full regression suite was not repeated. Earlier successful rejection/rollback/downstream results remain documented in the [implementation report](./SUPERADMIN_PREREQUISITE_END_TO_END_IMPLEMENTATION_REPORT.md); affected identity gates were specifically retested here.

An initial synthetic PNG omitted the grade-table headings and was correctly rejected as unreadable. A corrected, clearly marked synthetic table screenshot then passed through the unchanged OCR engine. Test-only assertions were corrected to use the actual document status column and verification constraints; final assertions passed. The confidence figures above belong to the synthetic image, not the user's original evidence.

Screenshots: [desktop ready](./screenshots/student-sequence-ready-desktop.png), [mobile ready](./screenshots/student-sequence-ready-mobile.png). The 390 px student view had no body overflow. Detailed test logs, synthetic fixtures, source fingerprints and the task-only rollback patch are protected in `/home/kean/evsu-student-sequence-20261203-agdL7a`.

## Exact live blocker and authorized action

| Exact identity | Current active record |
|---|---|
| **12 / catalog 12**, BSIT, CCNA 323 — Connecting Networks | 3.0 units, `UNVERIFIED`; source/reviewer/date NULL; offering term **5**, 2024–2025 Second Semester |
| **15 / catalog 15**, BSIT, CCNA 313 — Scaling Networks | 3.0 units, `UNVERIFIED`; source/reviewer/date NULL; prerequisite identity selected by latest CCNA 323 configuration **5** |

The latest explicit configuration correctly requires identity 15 for identity 12. The prerequisite save did not constitute a claim that either subject's identity information had been reviewed. Program associations, codes, titles and positive units are present. What remains missing for academic identity review is the Super Admin's source-backed verification record. Both identities must be verified individually; no curriculum confirmation or another stakeholder's configuration approval is required.

Both also contain lecture/laboratory hours **0.0/0.0**. These values were preserved. They are not invented as part of academic identity verification and remain unsuitable for the existing Accounting classifier. Before financial assessment, the Super Admin must obtain the authoritative lecture/lab classification and request a separately authorized correction of those exact records; this page has no class-hour edit action. Do not create duplicate identities or infer hours from the three academic units.

## Manual testing

1. Sign in as Super Admin at [active employee login](http://localhost/SMART-PETITION-BACKUP/employee/employee_login.php). Open [Subject & Prerequisite Management, BSIT](http://localhost/SMART-PETITION-BACKUP/superadmin/subject_prerequisite_management.php?program_id=1).
2. Search **CCNA 323**, expand **Manage exact identity**, provide the actual **Identity source reference**, confirm that BSIT/program, code, title and 3.0 academic units match that source, then click **Verify Identity**. Repeat for **CCNA 313**. Do not confirm inaccurate identity information; correct any actual mismatch first. This action does not change class hours or the saved prerequisite selection.
3. Log out and sign in with the authorized student account. Reload [Apply for Petition](http://localhost/SMART-PETITION-BACKUP/student/student_apply.php), select CCNA 323 for the student's eligible term, and upload the real target record first. Submit must remain visible/disabled while validation is incomplete.
4. After target 5.0 passes, upload the prerequisite record showing 2.8. The same genuine screenshot may be selected in both independent fields if both rows are present and readable. Confirm the two detected codes/grades, then submit and check My Petitions.
5. The responsible Department Head must verify the original target and prerequisite evidence before approving. An explicitly configured no-prerequisite subject must omit the prerequisite section. Live submission still requires valid enrollment/offering, no conflicting petition and all existing server checks.

Authenticated production acceptance is pending these user actions. No real-account credentials were requested, reset or used.

## Rollback

Task-only source snapshots and `sequence-fix.patch` are retained in the protected directory above. From the project root, first run `git apply --check -R` against that patch, then apply it in reverse only if it still matches. This reverts only this task's edits and preserves earlier unrelated changes. No production database rollback is needed; this task made no active database writes. The requested Documents copy and its screenshots are byte-identical to the project copies.
