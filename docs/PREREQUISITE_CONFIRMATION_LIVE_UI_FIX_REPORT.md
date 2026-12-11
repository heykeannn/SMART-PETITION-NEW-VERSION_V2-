# Prerequisite Confirmation Live UI Fix Report

> **Workflow note (2026-12-02):** The configuration confirmation safeguards documented here remain relevant. Its former requirement to finish a separate prerequisite evidence review before petition submission is superseded by [the simplified petition workflow](./SIMPLIFIED_STUDENT_PETITION_APPLICATION_IMPLEMENTATION_REPORT.md).

**Date:** 2026-12-02  
**Result:** Explicit Save Proposal / Save & Confirm actions now submit distinct server actions. The authorized confirmation path was exercised in an authenticated Playwright session and persisted to an isolated database. No live CCNA relationship was confirmed.

## Confirmed root cause and discrepancy

The confirmation service was already implemented. It accepts a verified decision only from an authorized Super Admin, requires an official source reference and explicit reviewer attestation, and rejects duplicate and circular edges. The page handler also already routed a verified decision through the Migration 029/030 bridge to the exact Migration 030 identity when the catalog row and all involved identities matched exactly.

The user-visible pending message is the expected result of **Save Proposal**. The browser request for that action carries `review_action=save_proposal`; the server stores `PROPOSED_WITH_PREREQUISITES` and displays “Prerequisite proposal saved. It remains pending academic confirmation and is not used for student eligibility.” Repeatedly saving a proposal therefore cannot confirm it. The previous dialog split review mode from the vague Save Changes action, so a reviewer could keep submitting the proposal state without a clearly named confirmation action.

The follow-up dialog now exposes **Save Proposal** and **Save & Confirm** together. The latter carries `review_action=save_and_confirm`; the server maps it to the verified service path and does not silently downgrade a failed or invalid confirmation to a proposal. The synthetic browser POST was inspected and contained the selected answer, source, explicit attestation, exact prerequisite ID, and `save_and_confirm` action. The resulting page and isolated database both showed `VERIFIED_WITH_PREREQUISITES`.

The previous implementation report also identified the distinct storage boundary: proposals are authored in Migration 029 program-subject storage while student eligibility reads the verified Migration 030 exact-identity configuration. The compatibility bridge is present in `app/standalone_subject_prerequisites.php`; it reuses a uniquely matched existing exact identity and fails closed on ambiguous variants. Identity verification and prerequisite confirmation remain separate decisions. No duplicate subject or identity was created.

## Main application and asset inspection

A Playwright GET to the main development route (`http://localhost/SMART-PETITION-BACKUP/superadmin/subject_prerequisite_management.php?search=CCNA`) returned HTTP 303 to employee login because the browser had no main-app Super Admin session. The user indicated they would sign in, but no authenticated main-app page became available during this run. Therefore the exact authenticated CCNA modal and PHP-rendered controls in the main session could not be observed, and the report does not claim otherwise.

The public JS asset served by Apache did match the workspace file byte-for-byte: SHA-256 `481397483f1354952b50bdb803eb19211368fb2afc4e55705782b97f2de734e0`; the response was HTTP 200 with Last-Modified `Wed, 02 Dec 2026 07:14:47 GMT`, cache version `1796195687`. This rules out a stale copy of that JS file at that URL. It does not establish which PHP document root produced the authenticated page, because the route redirected before rendering it.

The isolated authenticated Playwright app rendered the current PHP, CSS, and JS and demonstrated both actions. A proposal POST returned HTTP 200 and the pending message; an authorized confirmation POST returned HTTP 200 and the verified message. No academic confirmation request was sent to the real CCNA records.

## Database findings

The active application database was inspected read-only as `evsu_petition_system`. The schema ledger previously inspected for the current session contains versions `1,2,8,10,11,12,13,15,16,17,19,20,21,22,23,24,25,26,29,30,31`. No migration ran during this follow-up.

Current CCNA state remains unchanged:

| Target | Migration 029 review | Stored edge | Exact identity review |
|---|---|---|---|
| CCNA 213 | `PENDING_CONFIRMATION` | None | `UNVERIFIED` |
| CCNA 223 | `PROPOSED_WITH_PREREQUISITES` | CCNA 213 | `UNVERIFIED` |
| CCNA 313 | `PROPOSED_WITH_PREREQUISITES` | CCNA 223 | `UNVERIFIED` |
| CCNA 323 | `PROPOSED_WITH_PREREQUISITES` | CCNA 313 | `UNVERIFIED` |

CCNA 223's source text is proposal text, not an official confirmation source. CCNA 223 and CCNA 213 identities have not been verified. The prerequisite proposal was not promoted, and student grades were not changed.

The isolated schema `evsu_test_prereq_liveui_20261202` was made from schema structure only and used synthetic records. Playwright Save & Confirm produced:

- TST 101 → TST 100: `VERIFIED_WITH_PREREQUISITES`, synthetic source reference persisted.
- TST 102: `VERIFIED_NO_PREREQUISITES`, synthetic source reference persisted.
- TST 100 → TST 102: Save Proposal stored `PROPOSED_WITH_PREREQUISITES`, with no eligibility confirmation.

Direct database reads confirmed these state/source values and the proposal edge. The UI did not create any identity during these actions. The test harness is scoped to the explicitly named disposable schema and uses `INSERT IGNORE` for its schema-version fixture so it can be rerun safely there.

After the browser, SQL, and service checks, the isolated database and its test-only database account were dropped. The main database was not modified.

## Modified files

- `superadmin/subject_prerequisite_management.php` — use explicit `save_proposal` and `save_and_confirm` server actions; require an explicit yes/no decision; show clear result and validation messages; display exact identity review separately; expose review of an existing unique exact identity without creating one.
- `assets/js/subject_prerequisite_management.js` — keep both modal actions accessible, set the selected action mode, require confirmation attestation for Save & Confirm, show no-prerequisite confirmation text, and reject a yes decision without a selected prerequisite.
- `assets/css/subject_prerequisite_management.css` — style separate identity and prerequisite statuses and the explicit validation feedback.
- `tests/test_prerequisite_confirmation_workflow_isolated.php` — make the schema-version setup rerunnable within its explicitly selected test database.

The Migration 029/030 bridge and student/evidence integration in `app/standalone_subject_prerequisites.php`, `app/curriculum_management.php`, and `app/academic_evidence.php` were reviewed and exercised; they were not modified again in this follow-up. No migration file changed. PaddleOCR, curriculum activation, PAOS, Accounting, payments, and approval workflows were not modified.

## Screenshots

The before image is the saved authenticated CCNA proposal view from the prior implementation report. The after images below are from the current isolated authenticated Playwright run and contain synthetic academic identities only.

### Before: CCNA 223 proposal remains pending

![Read-only CCNA proposal state before this UI follow-up](screenshots/prerequisite_confirmation_before_ccna_proposal.png)

SHA-256: `876c2a8b79a685125627a99eba4844e1f6e70b81247509ab639bf5b13737d0d6`

### After: modal exposes distinct Save Proposal and Save & Confirm actions

![Current isolated modal with both actions](screenshots/prerequisite_confirmation_synthetic_modal.png)

SHA-256: `a17d4ad7ef5d8d704372d9744db65239b3204fb9b706e375bc5b90165b8065bc`

### After: authorized synthetic confirmation is rendered as verified

![Isolated synthetic target and no-prerequisite decisions after confirmation](screenshots/prerequisite_confirmation_synthetic_verified.png)

SHA-256: `57a09769e2672d493c35f40df0c3f8a8973b0bd21ab98ff201c6fb096868dc66`

The separate source and attestation fields were visible and required after selecting Save & Confirm in the authenticated modal. The HTTP POST and persisted database rows are the evidence for the confirmation shown in the third image.

## Test results

The isolated database suite passed **19 assertions**:

- Proposal and edge persisted while remaining excluded from eligibility.
- Unauthorized confirmation and confirmation without reviewer attestation were rejected.
- Authorized confirmation persisted with source and resolved to the same exact identity relationship when read again by the student eligibility service.
- No duplicate exact identity was created.
- Duplicate and circular prerequisite edges were rejected.
- Confirm No Prerequisites persisted as `VERIFIED_NO_PREREQUISITES`.
- Missing, failed, pending, and rejected evidence did not satisfy eligibility; pending and rejected evidence remained visible for review or resubmission.
- A verified passing record satisfied the prerequisite and removed it from the evidence request selector.

Authenticated Playwright coverage on the isolated app additionally verified:

- Save Proposal sends `review_action=save_proposal`, returns the pending-confirmation message, and persists a proposed status and edge.
- Save & Confirm sends `review_action=save_and_confirm`, the explicit attestation, source reference, yes/no answer and selected identity/subject IDs.
- The authorized with-prerequisite and no-prerequisite decisions returned HTTP 200 and rendered the corresponding verified labels.
- Database reads after the browser POST confirmed the status and source reference.

`php -l` passed for the management page and test file. The prior PaddleOCR acceptance report documents a separate isolated authenticated browser run using synthetic fixtures: target OCR exposed the required prerequisite evidence path, PaddleOCR PP-OCRv5 Mobile extracted the synthetic target and prerequisite candidates, evidence remained pending until normal authorized academic review, verified passing evidence unlocked the target, and a failed prerequisite remained blocked. The same report explicitly records that a main-system web upload was not run. No PaddleOCR code or configuration was changed for this follow-up.

## Exact CCNA instructions for an authorized academic reviewer

1. In **Super Admin → Subject & Prerequisite Management**, select **BSIT** and search **CCNA 223**.
2. Open **Edit Prerequisites** on the existing CCNA 223 row. Confirm the exact target and prerequisite codes shown; do not add a new subject or identity.
3. Select **Yes, it has prerequisites** and ensure **CCNA 213** is the selected prerequisite.
4. Enter the official catalog/curriculum title plus page or circular reference. Check the explicit accuracy attestation.
5. Click **Save & Confirm**. The page should display **Verified With Prerequisites**. If source or attestation validation fails, use the displayed error and leave the relationship pending until the source is available.
6. Review the exact CCNA 223 and CCNA 213 identity rows separately. Their current status is **Unverified**. If academically authorized, verify each existing exact identity against its own official identity source using the row's identity review control. This does not create identities.

Until both the prerequisite decision and the exact subject identities pass their separate authorized reviews, student eligibility remains blocked. No live confirmation should be inferred from these instructions or this report.

## Limitations

- Main-app authenticated rendering could not be verified because the main browser route remained at login. The current controls and actual request payload were validated in the authenticated isolated app. The user should hard reload or reopen the management page after the main session is authenticated; if the page still shows the old single Save Changes control, the authenticated page must be compared against the current file path/document root.
- This application records a reviewer-provided official source reference and attestation; it does not independently authenticate the cited institutional document.
- Student OCR and evidence browser acceptance is carried forward from the existing synthetic PaddleOCR report; it was not re-run in this follow-up. That report notes the main-system browser upload is untested.
- Existing live CCNA exact identities are unverified. Confirmation of the relationship alone cannot authorize student eligibility.
- No migration, live academic write, student-grade verification, curriculum activation, or student curriculum assignment occurred.

## Matching report-copy SHA-256

The repository and Obsidian copies are byte-identical. The report digest is stored in adjacent `.sha256` sidecars so that embedding the digest does not change the file being hashed.
