---
title: "Phase 5.4 — Prerequisite-Focused Scope Simplification Audit"
date: 2026-11-30
phase: "5.4"
task: "Prerequisite-focused scope simplification audit"
status: "Read-only source audit complete; live runtime and isolated tests unavailable in this execution environment"
pilot_program: "BSIT"
database_expected: "evsu_petition_system, schema 24"
---

# Phase 5.4 — Prerequisite-Focused Scope Simplification Audit

## Completion status and scope

The targeted source and documentation audit is complete. Live authenticated browser inspection, a fresh database query, and test execution could not be completed: the browser redirected to Employee Login, and this execution environment has no XAMPP PHP/MariaDB binaries. Findings below are separated into source-confirmed behavior, prior dated test evidence, and untested current runtime behavior.

This was a read-only audit. No application code, migration, database record, prerequisite confirmation, or curriculum activation was changed. The BSIT pilot is the only curriculum scope considered. The existing Phase 5.3.1 report is itself marked incomplete; it is not treated as functional test evidence.

## Environment and MCP preflight

- Workspace resolved to `/opt/lampp/htdocs/SMART-PETITION-BACKUP`.
- `/opt/lampp/bin/php`, `/opt/lampp/bin/mysql`, `/opt/lampp/bin`, and `/opt/lampp/var/mysql` were absent in the available shell. `php`, `mysql`, and `mariadb` were not available on `PATH`; no local XAMPP Apache/MariaDB process was visible there.
- Playwright MCP tools were discovered and used: browser tabs, navigate, accessibility snapshot, screenshot, console messages, and network requests.
- The browser had no authenticated session. Navigating to the requested curriculum page returned **303** to `/employee/employee_login.php`; the login page returned **200**. The user was asked to sign in manually; no credentials were handled.
- Login-page console query returned **0 messages**. Network inspection showed the redirect and successful login page assets. The review UI itself was not reached.
- Screenshot: [phase54_auth_gate.png](./screenshots/phase54_auth_gate.png). It documents the authentication gate, not the curriculum UI.
- The Obsidian vault was accessed after requesting filesystem permission. Its relevant notes were read. The report copy was written to the existing `04 - Development` folder after a separate filesystem permission request.

## Current prerequisite architecture

### Identity and source mapping

Curriculum mappings have a `curriculum_subject_id`; subject-specific definitions keep code, title, units, and hours associated with the curriculum version. Prerequisite edges point from a target curriculum subject ID to prerequisite curriculum subject IDs and carry a curriculum ID. `academic_identity_sql()` uses a curriculum-specific definition when available and falls back to the global subject catalog for older/manual rows.

Eligibility records are looked up by `(student_id, curriculum_subject_id)`, not by subject code. Therefore the same code in two curriculum versions does not share a prerequisite completion record when both versions have distinct curriculum-subject IDs. The direct prerequisite editor validates that target and prerequisite IDs belong to the selected curriculum, rejects self-links and circular graphs, and changing an edge resets its verification state.

### Student eligibility and petition submission

`student_petition_profile()` resolves the student and academic profile from the database, checks program consistency, curriculum applicability, and (when Migration 024 is available) verified student assignment/cohort. It does not trust curriculum/program identity from browser fields.

`student_curriculum_subject_eligibility()` requires the target subject’s prerequisite status to be either verified-no-prerequisites or verified-with-prerequisites; `UNVERIFIED` and invalid values fail closed. It checks for inconsistency between the verification status and stored edges. For a verified prerequisite list, it checks every edge, so all listed prerequisites are treated as required. It also evaluates requirements attached to that target subject: unresolved non-special requirements block; unreviewed special requirements block; CACR invokes a course-completion check; Fourth Year Standing requires verified student evidence and an explicit standing decision.

`student_curriculum_completion_state()` accepts a record only when its completion status is `passed` and its verification status is `verified`. A verified failed or incomplete/INC record blocks when no verified pass exists; pending/unverified-only records remain pending; no record returns a missing-evidence reason. The implementation deliberately allows any verified passed record for that exact curriculum subject to satisfy completion even if a later verified attempt failed. Retake precedence is therefore an academic-policy question, not inferred here.

`student_curriculum_petition_subjects()` combines those checks with active curriculum, exact saved year/semester target, program-to-subject mapping, active offering, verified term enrollment, petition acceptance, non-regular offering, and open petition period. The student JavaScript only filters the already returned options by selected term; it is not the authority for eligibility.

`student_apply.php` is the only PHP route found calling `save_petition()`. `app/apply_petition.php` dispatches its POST to that service. `save_petition()` validates the request and re-fetches `student_curriculum_petition_subjects()` inside its transaction before creating the petition/group, then enforces duplicate and closed-group checks. Thus the source has a server-side recheck independent of the option list. A direct HTTP bypass was not exercised in this run.

### Evidence path and confirmed gap

Students may upload an academic proof with purpose `subject_record`; the upload is stored as pending. The academic verifier can mark a pending proof verified or rejected. However, the inspected application code has no subject-record creation/review action, no use of the existing `academic_proof_records` bridge, and no link from a verified subject-record proof to a curriculum-specific record. Eligibility reads only `student_subject_records`; it never reads `academic_proofs` or `academic_proof_records`.

**Confirmed defect:** the visible evidence upload/review capability cannot, by itself, turn a subject-record upload into a verified prerequisite pass. A student with missing prerequisite history can be told to submit proof, and the generic proof can be reviewed, but no inspected handler records the resulting passed/failed/incomplete status against the exact `curriculum_subject_id`. This is a source-confirmed missing workflow link; it was not reproduced in the browser because authentication was unavailable.

Also, eligibility trusts `student_subject_records.verification_status='verified'`; it does not require a linked proof row. Whether a manually verified academic record without a linked proof is acceptable must be made explicit in the authorized-record policy and verifier workflow. Do not infer that a proof is verified merely because it is uploaded or OCR-matched.

## Curriculum-wide gate versus subject-level readiness

`curriculum_is_applicable_for_program()` requires an active curriculum, verified cohort applicability, and for document imports `curriculum_activation_issues() === []`. That activation function currently checks every imported subject’s document/prerequisite review state, every unresolved requirement, all curriculum notes, unsupported special rules, and structural prerequisite consistency. It also blocks activation on any non-CACR special requirement.

The student profile calls this whole-curriculum check before it can evaluate any one subject. Consequently, an unrelated unresolved requirement (for example, Fourth Year Standing attached to IT 426) or an unreviewed document note can make every ordinary subject unavailable, even if that subject’s identity and own prerequisite set are reviewed. The per-subject eligibility function already enforces the target’s own prerequisite status and applicable requirements, but cannot be reached until the imported curriculum-wide gate passes.

**Confirmed scope overblocking:** the current imported-curriculum activation/applicability gate is broader than prerequisite-focused subject eligibility. This is not a reason to remove the gate outright. A safe future design must retain verified curriculum/program/cohort applicability and active status, then admit only individually ready subjects. Curriculum identity, version applicability, corrupt/out-of-curriculum edges, and any explicitly curriculum-wide policy must remain guarded.

## Classification

### Essential

- Exact curriculum-specific subject identity and prerequisite edges.
- Explicit prerequisite verification; absence of an edge is not proof of no prerequisites.
- Fail-closed behavior for unverified or inconsistent target prerequisite status.
- Verified passing record for every required edge; failed, incomplete/INC, missing, and pending records do not count as passed.
- Server-side candidate re-evaluation during petition submission.
- Program and verified curriculum applicability, term enrollment, valid active offering, open petition period, and duplicate/closed group checks.
- Keeping `INC` distinct from `failed` in prerequisite academic records. The petition form also accepts a declared `INC` for the subject being petitioned; that existing target-grade workflow is separate from treating an INC prerequisite as passed.
- Curriculum-specific IDs when codes repeat across versions.

### Supporting

- DOCX/PDF extraction and source references as optional ways to encode curriculum mappings.
- Reviewer attribution, audit history, and isolated correction persistence.
- Student target review summaries that can display unmet requirements and missing subject codes.
- Evidence upload, private storage, and pending/verified/rejected proof records, once joined to an authorized subject-record decision path.
- Summer/Midyear term separation and higher-year student ability to target an earlier curriculum year, as documented in prior Phase 5.1 tests.

### Unnecessarily complex for the prerequisite pilot

- Requiring all imported subject rows, all document notes, and all special requirements to be resolved before *any* subject in an imported curriculum can be used.
- Treating curriculum activation as the only release gate when eligibility is already evaluated subject by subject. The safer simplification is a small curriculum applicability gate plus subject readiness, not removal of prerequisite or academic evidence checks.
- Coupling the core subject/prerequisite review path to broad curriculum metadata and document-import review when a direct subject-level prerequisite editor could handle corrections. Keep document import optional.

### Requires institutional policy

- Whether multiple listed references are conjunctive (all required), alternatives (OR), co-requisites, or a mixture.
- Whether a blank source cell means verified no prerequisites; it must remain unverified until source review.
- Numeric grade/pass thresholds, allowed grade equivalencies, and whether an earlier verified pass overrides a later failed retake.
- Who may verify transcripts/records and what counts as acceptable evidence.
- Applicable admission cohorts and curriculum assignment rules.
- CACR scope, Fourth Year Standing criteria/evidence, and any other special requirement semantics.
- Whether document-level TOPCIT/DICT notes are curriculum-wide conditions or advisory notes.

### Confirmed defects

1. `subject_record` proof upload/review is not connected to `student_subject_records`, the source of prerequisite eligibility decisions. See the evidence-path finding above.
2. Imported-curriculum activation/applicability is curriculum-wide and blocks unrelated subjects on any unresolved row/note/special requirement. Narrowing requires an equally safe subject-level release design; the current gate must not simply be bypassed.

No code fix was made because this is a read-only audit.

## Required scenario coverage

“Prior isolated evidence” below refers to the Phase 5 reports and their harnesses; none of these tests was rerun during this audit.

| Scenario | Source behavior | Test evidence |
|---|---|---|
| 1. Verified subject with no prerequisite | Eligible if active/applicable and no conflicting requirement; target status must explicitly be `VERIFIED_NO_PREREQUISITES`. | No fresh run; no focused standalone assertion identified in the inspected suite. |
| 2. Single prerequisite passed and verified | A curriculum-specific `passed` + `verified` record satisfies the edge. | Prior isolated test report says ordinary verified pass passed; not rerun. |
| 3. Single prerequisite failed | Fails when no verified passed attempt exists. | Prior isolated test report says verified failure blocked; not rerun. |
| 4. Prerequisite with INC | Stored as `incomplete`; does not satisfy edge. | Prior isolated suite says INC blocked; not rerun. |
| 5. Missing prerequisite grade | Returns missing evidence and blocks. | Prior isolated suite says missing record blocked; not rerun. |
| 6. Pending/unverified evidence | Does not satisfy `passed` + `verified`. | Prior isolated suite says pending/unverified blocked; not rerun. |
| 7. Multiple prerequisites, one unmet | Source loops over every edge and blocks if any is not passed. | No dedicated multiple-edge/one-unmet assertion found; not run here. |
| 8. Unverified prerequisite definition | `UNVERIFIED` or invalid target prerequisite status blocks. | Source-confirmed; no fresh isolated assertion specifically for this condition. |
| 9. Same code, different curriculum identities | Completion is keyed by exact curriculum-subject ID; prerequisite edges also use those IDs. | Prior Phase 5.1 tests verify distinct curriculum assignments, not a full same-code/different-definition prerequisite case; not rerun. |
| 10. Direct HTTP submission bypass | `save_petition()` re-fetches the server-side eligible candidate list before writes. | Prior source/tests include a direct eligibility-call bypass assertion, but no direct HTTP POST bypass test was identified. Not run here. |
| 11. Eligible previous-year subject | Target year comes from saved academic preference; it need not equal editable student year level. | Prior Phase 5.1 isolated test report says higher-year/earlier-year target passed; not rerun. |
| 12. Unresolved applicable special requirement | A target’s unreviewed special requirement blocks that target; the curriculum-wide gate currently blocks all subjects for unsupported specials in imported curricula. | Prior tests cover CACR and pending Fourth Year Standing behavior; not rerun. |

## Actual runtime and test results for this audit

- Runtime executable preflight: **XAMPP PHP/MySQL unavailable in this shell**; no direct schema-24 query was possible.
- Playwright route: **303 to login, login 200**. Authentication was required; the requested UI was not inspected.
- Console: **0 messages** on the login page.
- Browser DOM: login controls only; no curriculum or student flow was visible.
- Test suites: **not run**. No isolated database connection was available; no tests are claimed as passing in this audit.
- Active DB writes: **none**. No migration, academic confirmation, or curriculum activation was attempted.
- Historical evidence: Phase 5 reports document isolated eligibility tests passing for ordinary pass/fail/INC/missing/pending cases, CACR, verified cohort/assignment checks, earlier-year targeting, Summer/Midyear term separation, direct eligibility guards, and rollback preservation. Those dated results are not fresh runtime verification.

## Recommended simplified workflows

### Super Admin / academic reviewer

Use one prerequisite-focused screen with: program; curriculum identity/version; subject code/title; required prerequisite subjects; verification state; official source reference; reviewer/date; and edit/review action. Resolve a subject’s prerequisite edges and status in one audited transaction. Do not allow “no prerequisites” without explicit review. Keep direct imports as optional draft/prepopulation tools, with unresolved rows visible but not treated as approved.

Do not make an ordinary subject eligible merely because the curriculum is active. Require that the curriculum is active and applicable to the student’s verified program/cohort, the exact subject identity is mapped, the subject’s own prerequisite definition is verified, every required prerequisite is passed on verified academic evidence, and any special requirement applicable to that subject is independently satisfied.

### Student

List only subjects that pass server-side eligibility. For unavailable targets, show the exact subject code and reason (unverified requisite, named prerequisite missing/pending/failed/incomplete, or subject-specific policy requirement). Offer evidence submission tied to the exact curriculum-specific subject identity. Keep the proof pending until an authorized reviewer records the academic result and links the proof to the resulting subject record. Do not treat upload, OCR match, or student-declared grade as verification.

## Exact files for a future implementation

- `app/curriculum_management.php` — subject-level readiness, prerequisite identity, completion state, and separation of applicability from whole-curriculum review.
- `app/petitions.php` and `app/apply_petition.php` — keep one server-side submission gate and provide stable, specific rejection reasons.
- `student/student_apply.php` and `assets/js/student_apply.js` — display eligible options and exact per-subject review/evidence status without becoming the authorization layer.
- `app/academic_evidence.php`, `employee/academic_verification.php`, `student/student_settings.php`, and `app/student_account_view.php` — connect subject-record proof to an exact curriculum subject and authorized record decision.
- `superadmin/curriculum_management.php` and `assets/js/curriculum_document_import.js` — simplify the review path to prerequisite-first; retain document parsing as optional input.
- `tests/test_student_curriculum_eligibility.php`, `tests/test_phase5_1_academic_foundation.php`, plus focused isolated tests for multi-prerequisite behavior, proof linkage, identical codes with different definitions, per-subject release, and direct HTTP submission.

No migration is recommended by this audit as a first step: the inspected schema already includes `student_subject_records`, `academic_proofs`, `academic_proof_records`, verifier/audit data, curriculum-specific subject IDs, and prerequisite edges. Verify those structures in a disposable schema-24 clone before deciding whether existing tables suffice.

## Minimal implementation plan

1. Obtain institutional decisions for prerequisite AND/OR/co-requisite semantics, grade equivalency/retakes, authorized verifier roles, and cohort applicability. Do not encode guesses.
2. Add an authorized subject-record review transaction using existing `academic_proofs`, `student_subject_records`, and `academic_proof_records`; bind every decision to the student and exact curriculum-subject ID; require verified evidence and audit the result.
3. Split curriculum applicability (active status, program, verified applicable cohort/student assignment, structural integrity) from subject readiness. Admit a subject only when its own identity, prerequisite definition, all required prior passes, and applicable special requirements are verified. Keep unsupported conditions blocking only the affected subject unless policy explicitly makes them curriculum-wide.
4. Simplify the Super Admin task flow around selecting a curriculum subject and editing/reviewing its required edges and source reference. Preserve document import as optional draft encoding.
5. Run all 12 scenarios against an isolated schema-24 clone, including direct HTTP POST with forged subject/term values, source-proof linkage, rollback, protected-table before/after hashes, and identical subject codes in separate curriculum versions. Do not create test confirmations in production.
6. Only after those tests pass and institutional roles/policies are approved, separately review activation/applicability and BSIT pilot rollout. This audit does not authorize activation.

## Security and academic-integrity risks

- Weakening `curriculum_activation_issues()` before a verified applicability gate exists could expose a wrong curriculum version to a student cohort.
- Accepting a verified proof without linking it to a student-owned, curriculum-specific subject record can satisfy the wrong course/version or no course at all.
- Trusting a subject code alone can conflate curriculum-version variants; use stable curriculum-subject IDs end to end.
- Treating blank cells as no prerequisites, multiple edges as alternatives, OCR as verification, or a declared grade as a passing academic result can authorize an ineligible petition.
- Current prerequisite edges are all required in the evaluator. Do not change this to OR semantics absent institutional approval.
- Direct HTTP tests must ensure forged curriculum IDs, subject IDs, term IDs, student IDs, and stale proof IDs cannot bypass the server-side checks.

## Exact next task

**Phase 5.4.1 — Isolated prerequisite evidence linkage and per-subject eligibility design.** First obtain a disposable schema-24 clone and the approved verifier/grade policy inputs. Implement no production change until those are available. Start with the evidence-to-`student_subject_records` transaction and tests for pass, fail, INC, missing, pending, version-specific identity, and rollback; then evaluate the per-subject release gate.

## Obsidian links

- [[Curriculum and Prerequisite Validation]]
- [[Implementation Status and Open Issues]]
- [[Schema and Relationships]]
- [[INDEX]]
