# Simplified Student Petition Application — Implementation Report

**Date:** 2026-12-02 (Asia/Manila)  
**Status:** Source changes prepared; acceptance is incomplete. The active database still blocks submission, and authenticated acceptance testing could not run in this environment.

## Scope and decision

This implementation replaces the student-facing year/semester selectors with a searchable subject picker. The server resolves the single active petition offering for that exact subject and refuses ambiguous or multiple offerings. Target and required prerequisite evidence are checked in the same application form. OCR remains preliminary; petitions and new prerequisite records remain pending until authorized review.

The current source had no separate approved reason routes. This implementation therefore adds only the explicitly described failed-subject route. It does not invent requirements for other petition reasons.

## Workflow comparison

| Area | Previous page | New source behavior |
|---|---|---|
| Offering selection | Student selected academic year, semester, then subject | Student searches for a subject; the server resolves its active period and requires a unique offering |
| Target evidence | Required grade-record OCR, any readable grade could reach the next stage | The failed-subject route proceeds only when OCR reads target grade 5.0 without ambiguity |
| Prerequisite evidence | Not shown on the current Apply page; earlier code required a separate evidence review step | Direct confirmed prerequisites needing proof render immediately; each has independent upload and OCR state |
| Preliminary result | Eligibility waited for verified academic completion | Prerequisite OCR in the range 1.0–3.0 allows application submission for review; 5.0, INC, 4.0, and unclear results block |
| Submission | Blocked by verified prerequisite state and a `NOT NULL` `declared_grade` column | Submission persists the petition and all new evidence in one transaction, with pending review state; Migration 027 and 032 must be installed before the page enables it |
| Department Head | Reviewed target petition documents | Also sees attached prerequisite originals and preliminary OCR claims; approval is blocked until target documents are verified and prerequisite records are explicitly verified as passed |

## Workflow diagrams

### Confirmed subject with no prerequisites

```mermaid
flowchart TD
  A[Student opens Apply for Petition] --> B[Search and select subject]
  B --> C[Server resolves one active offering]
  C --> D[Upload target grade evidence]
  D --> E[OCR identifies exact subject and grade]
  E --> F{Grade is an unambiguous 5.0?}
  F -- No --> G[Retry or contact academic office]
  F -- Yes --> H{Subject identity and other requirements are ready?}
  H -- No --> I[Show blocker; keep submit disabled]
  H -- Yes --> J[Submit Petition]
  J --> K[Persist pending petition and target evidence transactionally]
  K --> L[Department Head inspects original and OCR claim]
  L --> M{Target evidence verified?}
  M -- No --> N[Request more evidence or reject]
  M -- Yes --> O[Continue existing approval workflow]
```

### Confirmed subject with prerequisites

```mermaid
flowchart TD
  A[Student selects subject] --> B[Server resolves one active offering and confirmed prerequisite graph]
  B --> C[Show target uploader and each unresolved direct prerequisite uploader]
  C --> D[Check target OCR]
  C --> E[Check each prerequisite OCR independently]
  D --> F{Target grade is an unambiguous 5.0?}
  E --> G{Every required prerequisite preliminarily reads 1.0–3.0?}
  F -- No --> R[Retry or authorized resolution]
  G -- No --> R
  F -- Yes --> H{Identity, offering, and other requirements ready?}
  G -- Yes --> H
  H -- No --> I[Show blocker; keep submit disabled]
  H -- Yes --> J[Submit Petition once]
  J --> K[Persist petition, target file, prerequisite proofs, pending records, and links in one transaction]
  K --> L[Department Head inspects all original files and OCR claims]
  L --> M[Authorized reviewer records each prerequisite outcome]
  M --> N{All required prerequisites verified as passed and target evidence verified?}
  N -- No --> O[Block approval; request evidence or reject]
  N -- Yes --> P[Continue existing approval workflow]
```

In both flows, OCR never writes a verified academic outcome. Existing verified passing prerequisite records are reused and linked to the petition rather than requested again. Conflicting Migration 029 and 030 decisions return unresolved and do not establish a no-prerequisite result.

## Source and database changes

- [student/student_apply.php](../student/student_apply.php) removes visible year and semester controls, keeps server context hidden, and adds the dynamic prerequisite section.
- [assets/js/student_apply.js](../assets/js/student_apply.js) handles subject search, unique-offering guidance, independent per-prerequisite OCR checks, result states, and one multipart submission.
- [assets/css/student_apply.css](../assets/css/student_apply.css) adds responsive prerequisite evidence cards.
- [app/apply_petition.php](../app/apply_petition.php) applies the target and prerequisite preliminary grade rules, binds checks to the student, selected subject, offering, target file hash, and prerequisite file hash, and passes all evidence to persistence.
- [app/academic_evidence.php](../app/academic_evidence.php) resolves a unique active offering server-side, separates preliminary submit eligibility from academic completion, and finds reusable verified prerequisite evidence.
- [app/petitions.php](../app/petitions.php) persists target and prerequisite evidence, pending proof records, OCR claims, and exact petition links in one transaction. It also blocks Department Head approval until evidence is reviewed and original files still match their hashes.
- [app/standalone_subject_prerequisites.php](../app/standalone_subject_prerequisites.php) fails closed when the Migration 029 program-level decision conflicts with Migration 030 identity-level configuration.
- [department_head/view_petition.php](../department_head/view_petition.php) displays target and prerequisite originals, preliminary OCR summaries, and the authorized prerequisite outcome review form.
- [department_head/prerequisite_evidence_file.php](../department_head/prerequisite_evidence_file.php) provides department-scoped access to the privately stored prerequisite originals.
- [assets/database/migrations/032_petition_prerequisite_evidence.sql](../assets/database/migrations/032_petition_prerequisite_evidence.sql) adds petition-to-prerequisite evidence links and target OCR summary storage. It is prepared only; it was not applied.
- [assets/database/migrations/027_optional_petition_declared_grade.sql](../assets/database/migrations/027_optional_petition_declared_grade.sql) is the existing prepared migration; it was not changed or applied.
- [tests/test_petition_preliminary_grade_rules.php](../tests/test_petition_preliminary_grade_rules.php) covers the preliminary grading decisions. [tests/test_simplified_petition_migrations.php](../tests/test_simplified_petition_migrations.php) contains an isolated disposable-schema migration and transaction test.

No OCR engine/model, curriculum catalog, active prerequisite decision, PAOS computation, Accounting calculation, payment path, or downstream approval routing was changed. PAOS and group-assessment entry points were inspected: financial assessment follows Department Head approval, and PAOS generation requires the existing approval sequence. The new Department Head gate verifies all current group submissions before that first approval transition.

## Grade screening and review responsibility

| Evidence | Preliminary result | Server action |
|---|---|---|
| Target grade 5.0 | Failed-subject route may proceed | Petition remains pending; Department Head checks the original |
| Target grade 1.0–3.0 | Does not establish a failed-subject route | Block |
| Target INC, 4.0, DRP, other, unreadable, or ambiguous | Not eligible for this route without authorized resolution | Block |
| Prerequisite grade 1.0–3.0 | Preliminary pass only | Allow application for review; do not mark record passed |
| Prerequisite grade 5.0 | Failed | Block |
| Prerequisite INC | Incomplete | Block |
| Prerequisite 4.0, other special value, unreadable, or ambiguous | Unknown | Block pending authorized interpretation |

The Department Head can inspect the selected subject, target grade, document term, prerequisite subjects, original evidence, extracted grades, OCR confidence, and unresolved recognition status. The configured academic verifier role must permit the Department Head account to record prerequisite completion outcomes; the server continues to enforce that role configuration. Department Head approval is blocked while target documents are unverified, prerequisite proof is pending/rejected, any prerequisite outcome is not passed, or a stored evidence file is missing or hash-mismatched.

## Active database and migration status

Read-only inspection confirmed the active database is `evsu_petition_system` on MariaDB 10.11.19. Versions 29, 30, and 31 are present; 27, 28, and 32 are absent. `petitions.declared_grade` is `NOT NULL`. Both tables introduced by Migration 032 are absent. The source-level submit gate therefore remains false in the active database.

The migration test attempted to create a randomly named disposable schema and was denied with MariaDB error 1044 because the configured application account (`evsu_app_e693015a`) has no schema-creation privilege. A second attempt with an empty local socket account was also denied. No schema or active data was changed. Migration 027 and 032 still need a run against an approved isolated database before deployment review.

## Validation performed

- PHP syntax checks passed for all changed PHP files and both added test files.
- `node --check assets/js/student_apply.js` passed.
- `git diff --check` reported trailing whitespace only in pre-existing dirty changes to `assets/css/student_layout.css` and `assets/database/schema/current_schema.sql`; none of the changed workflow files were reported.
- The database-free preliminary grade test passed all 13 cases, including target 5.0/5.00 equivalence, a passing target, INC, 4.0, DRP, prerequisite 1.0/3.0, 3.01, 4.0, 5.0, INC, and unknown.
- The isolated migration test did not execute because no configured test account could create a disposable schema. The test script remains ready for an isolated database admin account.
- Authenticated Playwright acceptance did not execute. Navigation to the Apply route redirected to Student Login, and no synthetic student or Department Head test credentials were available. No live file upload or petition submission was attempted.
- Current source screenshots could not be captured behind authentication. The existing [historical desktop screenshot](screenshots/student_application_layout_after_initial_desktop.png) is pre-change. The [current authentication-gate screenshot](screenshots/simplified_workflow_authentication_gate.png) records the login redirect; it is not an after-workflow screenshot.
- Consequently, multi-offering, multiple-prerequisite, no-prerequisite, OCR engine selection, wrong-student and wrong-subject file tampering, database rollback, Department Head approval, and browser layout acceptance remain unverified.

## Security and data integrity

- Student authentication, CSRF validation, enrollment, program scope, exact identity, current offering, duplicate petition, group state, and approval state remain server-checked.
- A target check must match the same target file hash on submission. Each prerequisite receipt binds the student, target identity/term/hash, exact prerequisite identity, and prerequisite file hash.
- All newly uploaded target and prerequisite files, pending academic proof records, and petition links are persisted in one database transaction. File moves are cleaned up if the transaction fails.
- Existing verified passing prerequisite evidence is linked to the petition and is not requested a second time.
- Unconfirmed, ambiguous, or conflicting prerequisite definitions stay blocked. OCR claims remain preliminary and verified records are written only by an authorized reviewer.
- Target and prerequisite originals are stored using the existing private upload directory. Reviewer downloads are scoped to the Department Head’s department and file integrity is checked before approval.
- No placeholder grade or automatic completion outcome is written.

## Screenshots and remaining limitations

The requested authenticated before-and-after evidence is incomplete. The old authenticated synthetic screenshot predates these changes, while the current browser could reach only the login gate. Capture desktop/mobile after-workflow images and run the full synthetic Playwright suite after an isolated test database and authenticated synthetic student/reviewer sessions are made available.

Other limitations are the unresolved institutional interpretation of 4.0 and other special grades, the absence of other approved reason routes in current source, and the still-uninstalled active database migrations. Completion cannot be claimed until the valid petition path is enabled in an isolated environment, all mandatory acceptance scenarios pass, and an authorized deployment process addresses the active schema.

## Rollback

Revert only the listed application changes and Migration 032 after reviewing the current working-tree diff. Do not revert unrelated pre-existing changes. No database rollback is needed for this work because no migration was applied. If Migration 032 is later deployed, follow the approved migration rollback plan and preserve petition evidence, verification history, and existing academic records.

## SHA-256

| File | SHA-256 |
|---|---|
| This report | Recorded in the companion `.sha256` manifest after final edits |
| `screenshots/student_application_layout_after_initial_desktop.png` | `dae97c25dca777034878edb68c20357fa584907f0acc0365d1c9bef76145a0e2` |
| `screenshots/simplified_workflow_authentication_gate.png` | `cb80537dbf6e6e0787437fe3affed59979810d713b6c4f6892c658cdad1940e7` |

The Obsidian copy and updated historical notes are prepared for byte-identical synchronization after the outside-folder write approval.
