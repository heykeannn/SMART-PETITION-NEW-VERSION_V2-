# Automatic Prerequisite Grade Evidence Upload

> **Workflow superseded (2026-12-02):** This report records a prior flow where prerequisite evidence was submitted and human-reviewed separately before final petition submission. The current direction attaches prerequisite evidence to a pending petition submission and moves review to the Department Head stage. Historical acceptance results and limitations below remain unchanged; see [the simplified workflow report](./SIMPLIFIED_STUDENT_PETITION_APPLICATION_IMPLEMENTATION_REPORT.md).

**Acceptance status: Partial — the core authenticated prerequisite evidence flow passed, but final petition submission and several edge-case acceptance scenarios remain blocked or unverified.**

## Executive summary

The interrupted implementation was preserved and its core student and reviewer flow was completed in the isolated application `SMART-PETITION-BACKUP-TEST` using database `evsu_petition_e2e_test_20261202`. The student uploaded synthetic target-subject and prerequisite evidence through the actual Apply for Petition page. OCR extracted the expected subject, grade, academic year, semester, section, program, and confidence values. The prerequisite evidence was independently submitted, persisted, reviewed by an authenticated synthetic academic reviewer, and then shown as verified passed after the student refreshed eligibility.

The student UI now renders a separate evidence card for each dynamically returned unsatisfied direct prerequisite. Its server endpoints bind the upload to the authenticated student, the selected target, the current exact prerequisite identity, the current academic term, and the checked evidence hash. It reuses the existing local OCR and evidence workflows. No OCR recognition, parsing, matching, confidence, or prerequisite policy code was changed as part of this UI/workflow implementation.

The implementation is **not complete for final petition acceptance**. The final submission path is unavailable in the isolated database because `petitions.declared_grade` is still `NOT NULL` under schema version 24. The existing report identifies migration 027 as the separately reviewed schema change needed for non-failed petition reasons. No migration was run. A legacy curriculum eligibility regression also failed its initial CACR positive assertion; it rolled back its transaction. Multi-prerequisite, no-prerequisite, unconfirmed-configuration, cross-student tampering, and duplicate-submission cases were not all independently exercised in this browser run.

## Reviewed project knowledge

The implementation was checked against the corresponding project and Obsidian reports, including:

- `PADDLEOCR_FINAL_ACCEPTANCE_AND_ACTIVATION_REPORT.md`
- `PADDLEOCR_INTEGRATION_IMPLEMENTATION_REPORT.md`
- `STUDENT_OCR_RESULT_UI_CLEANUP_REPORT.md`
- `STUDENT_OCR_MANUAL_REVIEW_UI_REMOVAL_REPORT.md`
- `STANDALONE_PREREQUISITE_MANAGEMENT_IMPLEMENTATION_REPORT.md`
- `ADAPTIVE_PETITION_APPLICATION_COMPLETION_REPORT.md`
- `DIRECT_SUBJECT_PREREQUISITE_ASSIGNMENT_REPORT.md`
- `SUBJECT_VISIBILITY_RESTORATION_REPORT.md`
- `PREREQUISITE_CONFIRMATION_WORKFLOW_FIX_REPORT.md`
- `PHASE_5_5_FINAL_PREREQUISITE_INTEGRATION_REPORT.md`

The reports describe an existing exact subject identity and prerequisite workflow, PaddleOCR as the local primary OCR with Tesseract fallback, separate evidence and authorized review states, and intentionally removed student OCR correction/table UI. They also document that unreviewed academic identities and prerequisites must fail closed, and that migration 027 has not been deployed to the relevant schema.

## Existing implementation and confirmed root cause

The Apply for Petition page already handled target-subject grade evidence, but it did not offer a dedicated dynamically generated upload control for each prerequisite returned by the authoritative subject eligibility data. Students therefore had no direct way on that page to submit the missing prerequisite record for independent academic review. The implementation adds this page component and its AJAX handlers while continuing to use the existing eligibility evaluator, prerequisite identity checks, academic evidence service, local OCR integration, private evidence storage, and reviewer workflow.

The standalone prerequisite identity/relationship model remains authoritative where it is configured. The page does not hardcode CCNA subject codes, create a second relationship store, confirm unreviewed relationships, or treat OCR confidence as academic approval. The existing `student_subject_records` and proof link workflow remains the academic evidence store.

## Implementation decisions and files

- `student/student_apply.php` — adds a prerequisite evidence section in the requested page order and retains the simplified target-subject summary.
- `app/apply_petition.php` — adds prerequisite check, evidence upload, status refresh, and final server recheck actions. Each request is validated against the authenticated student, checked target receipt, exact configured prerequisite identity, current term, and evidence hash.
- `assets/js/student_apply.js` — builds an independent card and progress state for each prerequisite; presents only the relevant extracted record and student-friendly status; refreshes server eligibility after review.
- `assets/css/student_apply.css` — styles the prerequisite card, status, and responsive layout in the existing EVSU maroon-and-white design.
- Existing dependencies retained: `app/academic_evidence.php`, `app/petition_grade_record.php`, `app/petitions.php`, `app/curriculum_management.php`, `app/standalone_subject_prerequisites.php`, `employee/academic_verification.php`, `employee/academic_evidence_file.php`, and `assets/js/student_upload_progress.js`.

No full OCR result table, raw OCR JSON, manual correction controls, unrelated subjects, internal diagnostics, or profile-picture statuses were restored. Prerequisite-specific information remains in its own section. Existing PaddleOCR and Tesseract fallback behavior were not changed.

## Database and academic policy impact

- No production or main development database records were modified.
- No migration was executed.
- The isolated test DB was checked as `evsu_petition_e2e_test_20261202` before test work. It contains explicitly synthetic student, subject, prerequisite, evidence, and reviewer data.
- Synthetic proof 4 is linked to synthetic student 15's prerequisite identity 132. A read-only post-review check returned proof `verified`, purpose `subject_record`, and the linked record `passed` and `verified`. This is test-only synthetic state.
- A synthetic reviewer credential was temporarily reset through the test app's existing forced password-change/login flow, then the original synthetic credential row was restored. Temporary credentials and source overlays were removed. The test app `.env` was restored and mode 0600.
- Production subject identities, prerequisite policy, verification state, PAOS, Accounting, payments, approval workflows, and active database records were not changed.

## OCR and evidence workflow

The browser tests used synthetic grade evidence created in the isolated environment. The existing OCR service processed the images and a scanned PDF locally. Target evidence established only a preliminary claim; it did not satisfy prerequisite completion. Once target OCR had found the petition subject, the prerequisite card was available before the target claim had a final review outcome. The prerequisite document was checked against the required subject identity and submitted separately as evidence for reviewer action.

The OCR parser may normalize inconsistent subject-code spacing; it does not invent a subject, grade, term, or year. Uncertain OCR remains pending authorized review. The original evidence remains associated with the secure evidence workflow and available to authorized reviewers. The student correction panel remains removed by design.

## Actual test results

### Syntax and focused regression checks

| Check | Result |
|---|---|
| PHP syntax: `app/apply_petition.php`, `student/student_apply.php`, `app/academic_evidence.php`, `app/petitions.php`, `app/petition_grade_record.php`, `app/standalone_subject_prerequisites.php` | Passed |
| JavaScript syntax: `assets/js/student_apply.js`, `assets/js/student_upload_progress.js` | Passed |
| `git diff --check` on the four feature files | Passed |
| `tests/test_curriculum_note_scope_rules.php` | Passed, 11 scope-rule assertions |
| `tests/test_petition_grade_record.php` | Passed, subject/term/policy/incomplete/ambiguous-row checks |
| `tests/test_student_curriculum_eligibility.php` on the isolated schema-24 test DB | **Failed** at its first CACR positive assertion (“verified passes for all required Year 1 through Year 3 second-semester subjects”). The test's catch path rolled back its transaction. The failure occurs in the existing curriculum eligibility regression and is not attributed to the prerequisite upload UI without further diagnosis. |

### Authenticated browser acceptance

All browser steps below used the actual login interface and synthetic test accounts in the isolated test application.

| Scenario | Result |
|---|---|
| Student target screenshot upload | Passed. Actual upload completed and target subject `SYN-OCR200` was extracted with grade `5.00`, academic year `2025-2026`, Second Semester, section `2B`, and synthetic program identity. |
| Upload transfer and OCR state | Passed. Playwright observed upload progress separately from server OCR processing; completion displayed extracted academic information pending authorized review. |
| Automatic prerequisite section | Passed. The prerequisite card appeared after successful target extraction, while target review was still pending. |
| Prerequisite screenshot extraction | Passed. `SYN-0CR100` / “Synthetic prerequisite subject”, grade `2.00`, academic year `2025-2026`, Second Semester, section `2B`, expected synthetic program, and confidence were displayed in the prerequisite card. Code spacing normalization matched the exact configured synthetic identity. |
| Independent evidence submission | Passed. The prerequisite proof was created independently and the UI changed to awaiting authorized review. |
| Evidence persistence | Passed. Reloading the student page retained the pending review state and selected prerequisite claim. The proof and exact identity link were also confirmed by a separate read-only DB query after review. |
| Authorized academic review | Passed. A synthetic `department_head` authenticated in the employee login UI, completed the forced password-change step, reviewed the original evidence, and submitted a synthetic test-only Passed decision. The decision was not derived from OCR confidence or generalized to institutional grading policy. |
| Student status and eligibility refresh | Passed. After reviewer action, the student refreshed eligibility and saw the prerequisite as verified passed. |
| Continued failed/unverified protection | Passed for the tested synthetic prerequisite state: the student's pre-existing verified-failed state blocked eligibility; while the replacement evidence was pending, the page continued to show pending review and did not enable final submission. |
| Scanned PDF processing | Passed in the prior authenticated acceptance run with the same synthetic record: the scanned PDF returned the expected target-subject values. This completed test was not repeated. |
| Invalid file rejection | Passed. A text payload named with a `.jpg` suffix was rejected by the student page; it was not accepted as evidence. |
| Responsive layout and hidden OCR internals | Passed at a 390 × 844 viewport. The page had no horizontal overflow, displayed only the selected target/prerequisite summaries, and did not display a full OCR records table. |
| Final petition submission | **Blocked.** After the prerequisite was verified, the page refreshed the eligibility state but the server reported final petition submission temporarily unavailable. The isolated DB remains at schema version 24 with `petitions.declared_grade NOT NULL`; migration 027 is not deployed and was not applied. |

### Not yet verified in this run

- Multiple direct prerequisites rendered and uploaded independently.
- Confirmed no-prerequisite and unconfirmed prerequisite configurations.
- A prior verified prerequisite evidence reuse path and duplicate submission attempted by a second request.
- Direct tampering tests for another student's evidence and an unrelated subject identity.
- Successful final petition creation after satisfying prerequisites. The known schema blocker prevents this acceptance.
- The service downtime/fallback scenarios were completed in the prior PaddleOCR acceptance report and were not repeated because OCR service code/configuration was not changed here.

The reviewer decision and proof state are captured in the isolated synthetic dataset; no real student record was used. The final petition submission result is an actual blocked result, not a simulated pass.

## Screenshots

Screenshots contain synthetic data only:

- [Target upload and extracted record](./screenshots/automatic_prerequisite_target_upload.png)
- [Prerequisite evidence pending review](./screenshots/automatic_prerequisite_pending_review.png)
- [Verified prerequisite at mobile viewport](./screenshots/automatic_prerequisite_verified_mobile.png)

Identical screenshot copies were saved under the Obsidian development folder's `screenshots/` directory.

## Security validation

- Student and reviewer authentication used the application login and password-change screens; no fabricated session or disabled security check was used.
- Test DB identity was checked before fixture work. Synthetic user credentials were protected in temporary local files and removed after use; none are included in this report, screenshots, or Git.
- Upload validation uses the existing type, content, and 5 MiB size checks. The disguised invalid image was rejected.
- Server-side prerequisite handlers re-resolve the authenticated student and current exact prerequisite/target identities rather than trusting browser-supplied completion status.
- OCR output remains preliminary. Only the authorized academic reviewer can set the verified outcome.
- Originals remain in private evidence storage. No academic image was sent to an external OCR service.

## Remaining limitations and blockers

1. **Final submission schema blocker:** schema version 24 still requires `petitions.declared_grade`. Migration 027 is not applied. Obtain the database owner's explicit approval and complete the approved backup/rehearsal process before applying it. Do not use a placeholder or relax eligibility to work around the constraint.
2. **Eligibility regression failure:** diagnose the legacy CACR positive-case fixture failure in `tests/test_student_curriculum_eligibility.php` against the intended isolated schema and curriculum fixture. Its transaction rolled back; no policy change was made.
3. **Edge-case acceptance coverage:** multi-prerequisite, confirmed-none, unconfirmed, reuse, duplicate, and cross-student/cross-subject tampering cases still need authenticated or guarded isolated tests before declaring full acceptance.
4. **Production academic readiness:** existing institutional subject definitions and reviewer authority remain governed by prior reports. No unverified academic relationships were confirmed.

## Rollback procedure

The feature files listed under “Implementation decisions and files” contain the prerequisite page component and request handlers. To roll back only this feature, restore their pre-change versions from the preserved source-control baseline after reviewing the current diff; retain the existing OCR engine, evidence service, prerequisite evaluator, and historical reports. Do not revert unrelated dirty working-tree changes. The isolated synthetic proof and student record can be removed only through an explicitly authorized isolated test-data cleanup after confirming all linked rows and storage objects; no production cleanup is part of this procedure.

The test application source overlay and temporary environment changes were restored after acceptance, and its isolated PHP server and mail sink were stopped. No main-system service configuration was changed.

## Documentation integrity

This report has an identical copy in the Obsidian development folder. The detached checksum manifest is `AUTOMATIC_PREREQUISITE_GRADE_EVIDENCE_UPLOAD_REPORT.sha256`; it records the same SHA-256 digest for both report paths. The report remains marked **Partial** until the final submission blocker is resolved and all mandatory edge-case acceptance tests pass.
