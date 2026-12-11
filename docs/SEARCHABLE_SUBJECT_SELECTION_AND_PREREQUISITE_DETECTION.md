---
title: Searchable Subject Selection and Automatic Prerequisite Detection
date: 2026-12-01
phase: Subject Search and Prerequisite Detection
status: Implemented and functionally validated in isolated environment
project: Smart Petitioned Subject Management System EVSU
pilot: BSIT
tags:
  - evsu
  - prerequisites
  - petition-application
  - validation
---

# Searchable Program-Based Subject Selection and Automatic Prerequisite Detection

## Completion status

Implemented and validated against a disposable schema-24 database clone (`evsu_subject_search_test_20261201`) using authenticated synthetic student and Super Admin browser sessions. Production remained read-only. This does not certify production BSIT readiness: production curriculum 1 is inactive and the applicable enrollment, offering, and prerequisite configuration still govern production availability.

## Implementation

- Replaced the visible Step 1 subject `<select>` with a keyboard-operable searchable picker. It searches database-backed subject code and title values and renders `Code — Title`; the existing server-populated subject catalogue remains the source of results.
- Preserved the authenticated server-side academic program and exact curriculum-specific subject identity. The browser posts both subject ID and curriculum subject ID; final petition submission rechecks both against the authenticated student's eligible server-side candidates. An ambiguous identity cannot be selected by code alone.
- Search results respond to the selected academic year and semester and inherit the server-side petition window, enrollment, program, and offering restrictions. Empty results clear the submitted subject IDs and explain that no applicable subject is available.
- Added immediate prerequisite information after subject selection: exact prerequisite code/title, current verified completion state, an answered/not-yet-completed question, and a grade field for student reporting. Self-reported grades are retained only as session application-preparation data and do not create or verify academic records.
- Existing verified passing records are reused. Pending/failed/INC states remain blocked. A verified no-prerequisite definition skips evidence prompts; an unverified definition remains an administrative-review blocker. Prerequisite evidence upload remains linked to an exact curriculum subject and subject to authorized review.
- Kept the existing Super Admin program/identity filters, search, and prerequisite editor. Added term-scoped petition availability controls on the subject table. The backend checks Super Admin authorization, curriculum/program membership, and term before updating the existing offering row and audit log. Availability changes do not create duplicate subject records.

## Files modified for this task

- `student/student_apply.php`
- `assets/js/student_apply.js`
- `assets/css/student_apply.css`
- `app/apply_petition.php`
- `app/petitions.php`
- `app/curriculum_management.php`
- `superadmin/curriculum_management.php`
- `assets/css/superadmin_curriculum_management.css`

The working tree contains unrelated pre-existing edits from prior work; they were preserved and not attributed to this task.

## Browser observations and screenshots

Playwright MCP used authenticated synthetic sessions against `http://127.0.0.1:8056`.

- Student subject search by code (`IT 200`) and title (`Synthetic failed target`) returned database records in `Code — Title` format. Arrow-key and Enter selection worked.
- Semester/year filtering used the authenticated student's saved target and the only configured synthetic term in the clone. A query with no matches displayed the empty state and cleared the submitted subject and exact identity values.
- Selecting `IT 203` immediately displayed `IT 102 — Synthetic prerequisite 2`, its verified-failed state, and the completion question. Selecting “yes” exposed a required self-reported grade field while the subject remained preparation-only.
- Selecting the verified no-prerequisite `IT 200` showed the verified-no-prerequisite status without evidence prompts.
- Step 4 filtered the evidence selector to the exact missing prerequisite. After a synthetic image upload, the application stated the evidence was submitted for authorized review, retained the draft, and kept petition submission unavailable. The database showed the proof and linked record pending.
- Super Admin filtering/search worked on program `P5411` (synthetic BSIT). Disabling IT 200 for synthetic term 12 removed it from the student picker; restoring the setting made it available again. Both changes were audited in the disposable clone.
- Browser console: 0 errors and 0 warnings reported. Relevant POST requests returned HTTP 200. The tested responses contained the expected validation messages.

Screenshots (before/after):

- Previous ordinary selector: [adaptive_petition_completion_step1.png](./screenshots/adaptive_petition_completion_step1.png)
- Searchable picker after change: [searchable_subject_picker_after.png](./screenshots/searchable_subject_picker_after.png)
- Previous prerequisite management table: [phase543_prerequisite_management_after.png](./screenshots/phase543_prerequisite_management_after.png)
- Program-filtered management with petition availability: [searchable_subject_management_after.png](./screenshots/searchable_subject_management_after.png)
- Evidence state before submission: [searchable_prerequisite_evidence_before_submit.png](./screenshots/searchable_prerequisite_evidence_before_submit.png)
- Evidence pending after submission: [searchable_prerequisite_evidence_pending_after.png](./screenshots/searchable_prerequisite_evidence_pending_after.png)

## Test results

### Isolated browser and HTTP checks

| Scenario | Result |
|---|---|
| Subject code search and keyboard selection | Passed |
| Subject title search | Passed |
| Semester/year constrained results | Passed for the configured synthetic term |
| No-match empty state and cleared hidden IDs | Passed |
| Immediate prerequisite code/title and failed state | Passed |
| Student completion answer and grade collection | Passed; reporting only, no academic outcome write |
| Explicit verified no-prerequisite subject | Passed; evidence controls skipped |
| Exact prerequisite evidence selection and upload | Passed; synthetic proof linked to exact subject, pending verification |
| Application draft retained while pending | Passed |
| Super Admin program/search and availability controls | Passed in isolated clone; disable/restore reflected in picker |
| Authenticated direct POST for unmet prerequisite (IT 203 / exact ID 63) | Rejected as unavailable to verified enrollment/program; no petition writes |
| Authenticated direct POST with ambiguous curriculum identity (subject 95 / exact ID 75) | Rejected as unavailable to verified enrollment/program; no petition writes |

The clone had only one program (`P5411`, synthetic BSIT), so a cross-program subject row could not be exercised there. Forged identity requests and authenticated server-side candidate matching were exercised; a true cross-program fixture remains a coverage gap.

### Regression and static checks

During this task run, the existing regression results were:

- `tests/test_student_curriculum_eligibility.php`: 29 assertions passed.
- `tests/test_phase543_prerequisite_admin.php`: 14 assertions passed.
- `tests/test_individual_petitions.php`: 164 assertions passed, including the existing petition/accounting/payment/approval regression path.
- PHP lint passed for the modified PHP files; `node --check assets/js/student_apply.js` passed; `git diff --check` passed for the task files.

The academic evidence service itself was not changed in this task; its 29-assertion service suite had passed in the preceding evidence-linkage validation. The current browser test directly verified the new upload path and pending linkage.

## Database protection and actual limits

- The browser runtime used the disposable `evsu_subject_search_test_20261201` database, schema version 24, isolated session/upload paths, and synthetic users/records. No migration was run.
- After testing, the clone had 10 proof rows, 10 proof links, and 10 subject records, including exactly one new pending synthetic proof/link/subject-record trio for the upload. It still had 2 petitions, 2 petition groups, and 2 petition documents; the direct negative requests created none.
- Read-only production checks confirmed database `evsu_petition_system`, schema version 24, 7 petitions, 5 groups, 0 academic proofs, 0 proof links, 0 student subject records, and curriculum 1 with `is_active=0`.
- Production subject availability was not altered, production academic data was not written, and no migration or curriculum activation was performed.
- The clone exposed only one synthetic program and one semester; broad multi-program and multi-semester filtering was not independently exercised.
- Two synthetic OCR files returned “Manual Review Required” due to structure/quality. A separate synthetic PNG was successfully submitted and persisted pending. OCR failure did not grant eligibility.
- Petition submission for non-failed reasons still reports that the database requires the legacy non-null `declared_grade`. The optional-grade migration is not applied to production and was outside this task. This is a distinct existing database blocker to fully submitting those petition reasons; it was not bypassed.
- Production BSIT curriculum ID 1 remains inactive. Until authorized configuration makes the applicable subjects eligible under existing safeguards, production search may have no petition subjects to display.

## Remaining blockers

1. A clone with a second synthetic program is needed to execute a positive/negative cross-program fixture end-to-end.
2. Production petition submission for legitimate non-failed reasons requires an approved nullable `petitions.declared_grade` schema change; do not apply it without explicit authorization.
3. Production subject availability still depends on existing authenticated enrollment, petition window, offering, and prerequisite verification rules. The production BSIT curriculum remains inactive and was intentionally not activated.
4. Academic prerequisite definitions and verification authority remain institutional responsibilities; this implementation does not infer equivalence or approve academic data.

## Next recommended action

Provision a second-program schema-24 clone fixture, rerun the program-isolation HTTP scenario, and have the database owner review/authorize the optional `declared_grade` migration before scheduling any production rollout. Do not activate the production curriculum until the institution has approved the prerequisite definitions, verifier authority, and applicable enrollment configuration.

## Related Obsidian notes

- [[Curriculum and Prerequisite Validation]]
- [[Implementation Status and Open Issues]]
- [[Schema and Relationships]]
- [[ADAPTIVE_PETITION_APPLICATION_COMPLETION_REPORT]]
- [[STANDALONE_PREREQUISITE_MANAGEMENT_IMPLEMENTATION_REPORT]]
