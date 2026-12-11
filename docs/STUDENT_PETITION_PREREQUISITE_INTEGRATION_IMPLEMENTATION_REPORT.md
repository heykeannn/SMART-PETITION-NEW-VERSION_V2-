---
title: "Student Petition Prerequisite Integration — Implementation Report"
date: 2026-12-01
project: "Smart Petitioned Subject Management System EVSU"
scope: "Program-scoped petition eligibility and academic-note applicability"
status: "Partial — source changes implemented; isolated schema-28 and authenticated runtime validation pending"
production_database_modified: false
migrations_executed: false
---

# Student Petition Prerequisite Integration — Implementation Report

## Executive summary

The student picker and final petition handler already use the standalone Prerequisite Management eligibility evaluator. They resolve subject identities within the student's registered program, target period, active petition offering, and verified enrollment. They do not require an active curriculum or a verified student curriculum/cohort assignment. Exact `curriculum_subject_id` values remain internal identity anchors because prerequisite edges and student academic records are stored against those IDs.

The confirmed blocker was a curriculum-wide query in `student_curriculum_subject_eligibility()`: any unresolved row in `curriculum_academic_notes` blocked every subject identity in that curriculum. Separately, the Apply page called a diagnostic helper that enumerated target-period subjects from curriculum identity sets rather than from the actual petitionable offerings, producing an oversized repeated review panel.

The implementation adds source-backed academic-note scope review through the existing configured academic-verifier workflow. Unreviewed notes remain fail-closed. A global requirement blocks the curriculum; a subject-scoped note blocks only its mapped exact subject identities; a resolved note requires separate verified subject-specific requirement rows with the same official source reference. The student page no longer renders the repeated diagnostic wall and presents concise selected-subject guidance. Final submission continues to re-run the server-side eligibility evaluator.

Migration 028 is additive and **has not been run**. Existing notes will default to `UNREVIEWED` after deployment, so their current blocking behavior remains until an authorized academic verifier records applicability. No academic facts were inferred or changed. Status is **Partial** because MariaDB was unavailable and the isolated migration, database regression, and authenticated browser tests could not be executed.

## Root cause and verified call graph

Student Apply page:

```text
student/student_apply.php
  -> app/apply_petition.php
     -> available_offerings($accountProfile, true)
        -> student_curriculum_petition_subjects(student_id, includePreparation=true)
           -> student_curriculum_subject_eligibility(student_id, curriculum_id, exact curriculum_subject_id)
              -> prerequisite, identity, applicable requirement, evidence, and note-scope checks
     -> student/student_apply.php renders the subject picker and eligibility status
```

Final POST:

```text
student/student_apply.php POST
  -> app/apply_petition.php
     -> save_petition(...)
        -> locks the requested subject offering
        -> reloads student_curriculum_petition_subjects(student_id) with ineligible rows excluded
        -> matches subject ID, term ID, and exact curriculum subject identity
        -> rejects if the subject is not currently eligible
        -> creates the petition only after all checks pass
```

The original academic-note predicate was equivalent to:

```sql
SELECT COUNT(*) FROM curriculum_academic_notes
WHERE curriculum_id=? AND review_status<>'VERIFIED'
```

It did not check which subject the note affects. The previous diagnostic helper also enumerated curriculum target rows rather than the same available-offering list used by the picker and final POST. No active database rows could be inspected in this implementation run, so the reported note contents and the eight example subjects remain unconfirmed against the live database.

## Implementation

- Added migration 028 with explicit applicability states: `UNREVIEWED`, `GLOBAL`, `SUBJECTS`, `RESOLVED`, and `INFORMATIONAL`.
- Added exact note-to-subject mappings with composite foreign keys that prevent linking a note to a subject identity from another curriculum.
- Added source/reference, verifier, timestamp, and audit logging for scope decisions.
- Reused `ACADEMIC_FOUNDATION_VERIFIER_ROLES`; no role or approval authority was added.
- Preserved fail-closed behavior when migration 028 is absent. After migration, a new or unreviewed note blocks all subjects until reviewed.
- Kept global requirements blocking. Subject-scoped notes block only their explicitly mapped subject identities. `RESOLVED` requires reviewed note text and a separately verified subject-specific requirement with the same official source reference for each mapped subject. `INFORMATIONAL` requires source review.
- Updated `student_curriculum_target_review_items()` to derive any preparation-only items from the same program, target, offering, and prerequisite evaluator used by the student picker.
- Removed the long multi-subject diagnostic panel from Apply for Petition. The selected subject retains exact prerequisite display and upload instructions; internal evaluator diagnostics are no longer emitted into the page's data attributes.
- Kept final POST eligibility authoritative and unchanged in structure. Client-side status and disabled buttons do not confer eligibility.
- No prerequisite edges, grades, identities, verification states, financial inputs, or institutional rules were fabricated or backfilled.

## Standalone Prerequisite Management and legacy curriculum dependencies

The existing Prerequisite Management records remain the source for reviewed prerequisite status and exact prerequisite edges. The student application uses the program-scoped subject list and does not require curriculum activation, cohort mapping, admission-year assignment, or student curriculum-version selection. Existing curriculum identity rows remain internal storage anchors; removing those would require a separate identity-model migration because prerequisites and academic records reference them.

Subject-specific requirements such as CACR and Fourth Year Standing continue through their existing evaluator. Ambiguous identities, unverified prerequisite definitions, malformed/circular relationships, missing or non-passing verified completion, unresolved subject requirements, and unsupported special rules remain blocked.

## Student-facing changes

- Removed the repeated “Subjects needing academic review” list from the application header.
- A selected preparation-only subject now displays a short status: either a prerequisite/requirement needs verification or the subject is temporarily unavailable pending academic review.
- Exact prerequisite subjects, evidence state, and upload guidance remain in the selected-subject prerequisite panel.
- The no-catalog message continues to identify the student's program and saved target term.

## Files changed

- `app/curriculum_management.php` — note-scope schema checks, authorized review service, subject-specific blocker logic, and shared-list diagnostic helper.
- `app/apply_petition.php` — removed the full target review-list query from the student page request.
- `student/student_apply.php` — removed the repeated diagnostic wall and replaced internal reason attributes with concise student guidance.
- `assets/js/student_apply.js` — displays the concise selected-subject message.
- `employee/academic_verification.php` — added authorized academic-note applicability review UI.
- `assets/database/migrations/028_curriculum_academic_note_applicability.sql` — additive migration.
- `assets/database/schema/current_schema.sql` — canonical schema updated through version 28.
- `assets/database/documentation/MIGRATION_HISTORY.md` — documented migration 028 and its unapplied state.
- `tests/test_curriculum_note_scope_rules.php` — 11 database-free scope-rule checks.
- `tests/test_curriculum_academic_note_scope_isolated.php` — guarded schema-28 isolated integration test; not executed in this run.

`assets/js/student_upload_progress.js` was not modified. The student application JavaScript was changed only in its eligibility-status presentation; upload progress behavior remains intact.

No PAOS generation, PDF, finance, Accounting, petition approval, or stakeholder workflow source files were changed.

## Database impact and safety

Migration 028 adds scope metadata to `curriculum_academic_notes`, a `curriculum_academic_note_subjects` mapping table, and composite uniqueness needed to enforce same-curriculum identity links. Existing rows receive the default `UNREVIEWED` status; no historical note or subject record is rewritten by the migration. Existing notes are not automatically marked reviewed or assigned a scope.

The canonical `current_schema.sql` includes schema version 28. Production migrations were not applied. No production records, uploads, student accounts, petitions, prerequisites, curriculum status, PAOS documents, or verification records were modified.

## Tests and results

- PHP lint passed for `app/curriculum_management.php`, `app/apply_petition.php`, `app/petitions.php`, `student/student_apply.php`, `employee/academic_verification.php`, and both new test files.
- `php tests/test_curriculum_note_scope_rules.php` passed all 11 database-free scope cases, including fail-closed defaults, global blocking, scoped blocking, resolved requirements, informational review, and unknown states.
- `node --check assets/js/student_apply.js` passed.
- `node --check assets/js/student_upload_progress.js` passed; the upload-progress script itself was not changed.
- `php tests/test_paos_financial_computation.php` passed as a compatibility regression check; no PAOS/accounting source was changed.
- `git diff --check` reported a trailing space on line 1 of `assets/database/schema/current_schema.sql`; that line was not edited in this task and the schema file was already modified in the working tree before implementation.
- A read-only PHP database probe failed to connect to MariaDB with error 2002. The database identity and active schema version could not be independently confirmed in this run.
- The new isolated schema-28 note-scope integration test, existing prerequisite/evidence database regressions, petition HTTP checks, and authenticated browser acceptance were not run because no verified disposable schema-28 database was available and the MariaDB service did not accept a connection.
- No tests are reported as passed unless they were executed above.

## Remaining limitations and deployment prerequisites

1. Apply migrations 025–028 only to an isolated schema clone first, then run the new note-scope integration test and existing prerequisite, eligibility, evidence, and petition HTTP regressions there. Production migration execution is outside this change.
2. An authorized academic verifier must review each existing note's meaning and scope. Existing rows remain `UNREVIEWED`; this is intentionally fail-closed and may continue blocking all subjects until that review occurs.
3. For a `SUBJECTS` note, the verifier must map exact curriculum subject identities. To mark a note `RESOLVED`, each mapped subject must have its own separately verified requirement record with the matching official source reference. No prerequisite or standing data is created by the note workflow.
4. Confirm the actual affected note rows and the official TOPCIT/DICT applicability from institutional sources. This run had no database connection and made no policy determination.
5. Run an authenticated desktop/mobile acceptance test in XAMPP against an isolated database clone, including final POST tampering, prerequisite evidence states, unrelated scoped notes, global notes, upload progress, and preservation of petition/approval behavior.
6. Review the added note-scope workflow and migration with the database owner before deployment. Until migration 028 is deployed and the verifier records reviewed scopes, production behavior remains the old fail-closed behavior.

## Implementation status

**Partial.** The source-level root cause has an auditable, fail-closed remediation path, and student presentation now follows the subject-level prerequisite workflow. Existing eligibility and final-submit checks remain in force. Database-backed validation, migration rehearsal, the live affected-note audit, and authenticated browser acceptance remain pending.
