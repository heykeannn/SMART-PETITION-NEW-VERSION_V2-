# Dynamic Prerequisite Evidence Upload Implementation Report

> **Workflow superseded (2026-12-02):** This report documents the earlier separate prerequisite-evidence review step. The current direction collects required prerequisite proof inside the petition form and persists the petition and new evidence together, pending authorized review. Preserve the historical test results below; see [the simplified workflow report](./SIMPLIFIED_STUDENT_PETITION_APPLICATION_IMPLEMENTATION_REPORT.md).

**Date:** 2026-12-02  
**Scope:** Preliminary academic evidence upload for exact, uniquely resolved prerequisites in a confirmed prerequisite configuration.  
**Result:** Implemented and verified with authenticated Playwright against an isolated synthetic database. No real student record or grade was changed.

## Confirmed root cause

The student page already generated one evidence card per configured prerequisite, but the server-side `can_upload` decision and upload authorization coupled *collecting preliminary evidence* to *reviewing the subject identity*. For a confirmed relationship whose exact catalog identities were unique but still had identity status `UNVERIFIED` or `PENDING_REVIEW`, the card was withheld or its upload was rejected. This left no way to collect the evidence that an academic reviewer needs to resolve the prerequisite record.

The fix separates three decisions:

1. **Configuration confirmation:** the target prerequisite configuration must be `VERIFIED_WITH_PREREQUISITES`.
2. **Evidence routing:** the target and prerequisite must each resolve to one exact, program-scoped identity whose code, title, and units match the catalog. A uniquely resolved identity may collect evidence while identity review is pending.
3. **Eligibility and grade review:** an identity must be verified and the prerequisite record must receive an authorized passing review before it can satisfy eligibility. OCR and evidence upload do not verify an identity, grade, completion, or petition.

The existing dynamic card implementation and `academic_proof_records` linkage were retained. The target-subject check still precedes the card display. The UI clears selected files, receipts, and card state when the student changes the target subject.

## Implementation changes

- [`app/academic_evidence.php`](../app/academic_evidence.php) — added exact/unique identity resolution for the restricted evidence-collection path; the normal verified evidence selector and review path remain strict.
- [`app/apply_petition.php`](../app/apply_petition.php) — enables a separate upload card only for a confirmed relationship and uniquely resolved target/prerequisite identities; labels identity review separately and keeps eligibility fail-closed.
- [`assets/js/student_apply.js`](../assets/js/student_apply.js) — shows each prerequisite's own dynamic evidence card, review state, OCR summary, and upload controls; clears stale target and per-card state when the selected subject changes.
- [`assets/css/student_apply.css`](../assets/css/student_apply.css) — styles the prerequisite evidence cards and distinct identity/evidence statuses in the existing EVSU interface.
- [`tests/test_prerequisite_confirmation_workflow_isolated.php`](../tests/test_prerequisite_confirmation_workflow_isolated.php) — extended isolated assertions for evidence collection while a unique exact identity is pending, continued eligibility blocking, and ambiguity rejection.

No PaddleOCR, migration, curriculum activation, identity creation, PAOS, Accounting, payment, or approval workflow changes were made.

## Database findings

### Isolated browser database

Authenticated browser testing used the schema-only isolated database `evsu_test_dynamic_prereq_20261202`, two synthetic programs, synthetic offerings and enrollments, and generated grade-record imagery. The fixture covered:

- Program A: IT 200 with IT 102 (identity review pending) and IT 103 (identity verified).
- Program B: CS 200 with CS 101 (identity review pending), plus CS 205 explicitly confirmed as having no prerequisites.

Before the prerequisite regression script ran its own fixture setup, the browser submitted the IT 102 evidence through the real application handler. The isolated database recorded proof `3` as `subject_record`/`pending`, linked to subject-record claim `7` for exact identity `86`; that claim remained `not_started`/`pending` with no grade or term recorded. After page reload, the UI still showed **Evidence pending review**, IT 102 identity review pending, IT 103 with no evidence, and the final petition button disabled.

The isolated evidence file was stored in the inherited private upload directory because `.env` supplied `UPLOAD_DIR`. After verifying the proof hash, I removed only that synthetic fixture file (`67f9c63da38f5fc48da928add24cd3652510bd01e455885d.png`, SHA-256 `eb76dc8fe0ccea832c87db10b2dd45a0976a4c246f26b1796c90cda93043ada7`). The evidence-row observation above was captured before the isolated test suite reset its own fixture rows. No live database row was written.

### Main development database (read only)

No main-database write or migration was executed. A read-only query found a discrepancy that must be resolved through the normal authorized academic confirmation process:

| Storage path | CCNA 223 status | Existing prerequisite/source | CCNA 213 status |
|---|---|---|---|
| Migration 029 program-level compatibility rows | `VERIFIED_WITH_PREREQUISITES` | CCNA 213; source text is “Save as a proposal for academic reviiew” | `PENDING_CONFIRMATION` |
| Migration 030 exact-identity review rows | `PROPOSED_WITH_PREREQUISITES` | Existing CCNA 213 edge | `PENDING_CONFIRMATION` |
| Exact subject identities | Both identities `UNVERIFIED` | Existing rows only; no duplicate identity created | `UNVERIFIED` |

The standalone identity-scoped configuration consumed by the student integration remains proposed, and both exact identities remain unverified. The Migration 029 compatibility row has a verified enum but proposal-like source text. This report does not treat that text as official academic evidence and does not change either row. Confirm CCNA 223 only after an authorized reviewer supplies the official source reference and explicitly attests to the decision.

## Browser evidence and screenshots

Playwright used authenticated synthetic student accounts against the isolated local application.

### Before target check

This earlier synthetic screenshot shows the selected target before the target grade record was checked; the prerequisite evidence section is not yet revealed.

![Before target OCR check](screenshots/dynamic_prerequisite_before_target_check.png)

### After target OCR and evidence upload: separate cards

The target record was read as IT 200, grade 2.00, academic year 2025–2026, Second Semester. Two separate cards appeared. IT 102 showed **Identity review pending** and allowed preliminary evidence upload because its exact identity was unique; IT 103 showed **Identity verified**. The full-page view below was captured after the independent IT 102 submission, so it also shows the pending evidence state. Both prerequisites remain unverified for academic completion.

![Two dynamic prerequisite evidence cards](screenshots/dynamic_prerequisite_evidence_cards_after.png)

### Prerequisite-card detail after reload

The close-up shows the same post-reload state. PaddleOCR read IT 102, its exact synthetic title, grade 1.75, 2025–2026, First Semester. The evidence was stored pending review. Reload preserved the pending evidence state; eligibility stayed blocked.

![Prerequisite evidence pending after submission](screenshots/dynamic_prerequisite_evidence_pending_after.png)

The synthetic OCR input is also included with the Obsidian copy for reproducibility: `screenshots/dynamic_prerequisite_synthetic_grade.png`.

## Test results

### Authenticated Playwright

- **Two prerequisites:** IT 200 rendered separate IT 102 and IT 103 upload cards after successful target OCR.
- **Pending exact identity:** IT 102 evidence upload remained available while identity status was pending; it did not satisfy eligibility.
- **Independent evidence submission:** IT 102 OCR check produced an evidence receipt; submission returned the pending-review state and wrote a proof plus a linked pending claim in the isolated database.
- **Persistence:** page reload continued to display IT 102 evidence as pending review.
- **Second program / one prerequisite:** CS 200 in Program B rendered only its CS 101 prerequisite card. The final petition submit control remained disabled because the prerequisite was not passed.
- **No-prerequisite decision:** CS 205 showed `Verified: No Prerequisites`, no direct prerequisites, and no prerequisite upload section.
- **Stale association:** changing from CS 205 to CS 200 cleared the selected target file, OCR summary, and prerequisite card state.
- **No automatic verification:** target OCR and prerequisite evidence upload left records pending; no grade was marked passed.

This run verified student-side submission and persistence, but did not repeat the authorized reviewer browser action. The existing authenticated synthetic reviewer flow (pending evidence review, recorded outcome, and refreshed eligibility) is documented in the prior [automatic prerequisite evidence report](./AUTOMATIC_PREREQUISITE_GRADE_EVIDENCE_UPLOAD_REPORT.md); the reviewer implementation was not changed here.

### Isolated service/regression suite

`tests/test_prerequisite_confirmation_workflow_isolated.php` passed all 23 assertions in the disposable schema-only test database. This included save-proposal behavior; authorized confirmation and official source persistence; rejection of unauthorized and unattested confirmation; status persistence after reload; duplicate and circular relationship rejection; explicit `VERIFIED_NO_PREREQUISITES`; no duplicate subject identity; missing, failed, and pending prerequisite blocks; pending and rejected evidence behavior; verified pass behavior; unique-but-unverified evidence collection without eligibility; exact prerequisite upload authorization; and ambiguous identity upload rejection.

### OCR and syntax checks

- The PHP grade parser read the synthetic target and prerequisite with `PaddleOCR PP-OCRv5 Mobile`; the prerequisite extraction returned IT 102 / 1.75 / 2025–2026 / First Semester. OCR output remained preliminary.
- `php -l` passed for `app/academic_evidence.php`, `app/apply_petition.php`, and the isolated test.
- `node --check assets/js/student_apply.js` passed.

## Limitations

- The isolated schema retained `petitions.declared_grade` as `NOT NULL` (the optional-grade Migration 027 change was not applied). The browser correctly kept final petition submission unavailable in that fixture. Eligibility outcomes were verified through the isolated service suite, but this run does not claim a browser-submitted final petition.
- The live Super Admin database was inspected read-only, not confirmed. CCNA's Migration 029 compatibility row conflicts with its Migration 030 identity-scoped review state; this requires an authorized academic review with an official source.
- The authorized reviewer UI was not re-exercised in this run; the previous synthetic reviewer acceptance is referenced above.
- OCR is sensitive to the source grade-record layout. The test fixture was adjusted to the existing EVSU Grade → Code → Description table layout; PaddleOCR implementation itself was not changed.
- The application browser test ran against the local main-development source tree and isolated DB, not the externally hosted/live student portal.

## Rollback

Revert the four application files listed under Implementation changes and the isolated regression-test changes. Remove the report and the three `dynamic_prerequisite_*` screenshot artifacts if the implementation is reverted. The isolated test database and its synthetic records are disposable. No migration rollback or main-database rollback is required because no main migration or data write was performed.

## SHA-256 integrity

The repository and Obsidian report copies are byte-identical. Their matching report hash is stored in the detached `.sha256` sidecar files alongside each copy. Screenshot hashes are:

| Artifact | SHA-256 |
|---|---|
| `dynamic_prerequisite_evidence_cards_after.png` | `0232ed9840e9ce4d6519766d002513808f923d233e6c31aa0d371149e96116dd` |
| `dynamic_prerequisite_evidence_pending_after.png` | `4783f1c20f956130df56b3373f684c605679bbe232bffdd4d3ac09b98f96ad75` |
| `dynamic_prerequisite_synthetic_grade.png` | `eb76dc8fe0ccea832c87db10b2dd45a0976a4c246f26b1796c90cda93043ada7` |

