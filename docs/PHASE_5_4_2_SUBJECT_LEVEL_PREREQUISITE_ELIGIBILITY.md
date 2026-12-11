---
title: "Phase 5.4.2 — Subject-Level Prerequisite Eligibility Simplification"
date: 2026-12-01
phase: "5.4.2"
task: "Subject-level prerequisite eligibility simplification"
status: "Implemented and validated against the disposable schema-24 environment"
pilot_program: "BSIT synthetic test fixtures"
active_database: "evsu_petition_system (read-only checks only)"
test_database: "evsu_test_phase5411_20261130"
production_curriculum_activated: false
migrations_executed: false
---

# Phase 5.4.2 — Subject-Level Prerequisite Eligibility Simplification

## Completion status

The eligibility gate is now split between curriculum applicability and subject readiness. An active, program-applicable curriculum with verified cohort and student assignment can expose subjects independently when each subject's identity, prerequisite definition, prerequisite records, and applicable requirements are ready. Subject-specific review items no longer block unrelated ordinary subjects. Curriculum-wide notes and structurally invalid prerequisite graphs remain curriculum-wide blockers.

The change was exercised against the disposable schema-24 database through regression assertions, authenticated student and Super Admin browser sessions, direct authenticated petition POSTs, and evidence-linkage rollback checks. Production remained read-only; BSIT curriculum ID 1 was not activated.

## Previous and revised eligibility architecture

### Previous behavior

For imported curricula, `curriculum_is_applicable_for_program()` called `curriculum_activation_issues()`, and `student_petition_profile()` required curriculum applicability before evaluating a subject. The activation function treated unresolved subject rows, prerequisite review states, subject-scoped requirements, and unsupported special requirements as blockers for the entire curriculum. An unresolved requirement on Practicum could therefore prevent an unrelated ordinary subject from reaching its own eligibility check.

### Revised behavior

The curriculum-wide gate now checks curriculum metadata, schema support, active status, a verified program/cohort mapping, curriculum-level academic notes, and prerequisite graph integrity. Student assignment is still checked against the same program and verified cohort before subject evaluation.

For an imported curriculum, each candidate subject is separately checked for:

- A reviewed curriculum-specific identity and a non-empty definition for the exact curriculum subject ID.
- Explicitly verified prerequisite status, with consistency between the reviewed status and stored edges.
- Edges that belong to the exact curriculum, do not self-reference, and do not create cycles.
- Verified identity for each required prerequisite, plus an exact curriculum-specific verified passing record for that prerequisite.
- Any subject-scoped requirement, including CACR and Fourth Year Standing, remaining satisfied for that subject.

The evidence selector and verifier now use the same identity readiness condition: an unresolved imported identity cannot receive linked evidence or be verified as an outcome. Editing an imported subject identity, year, semester, or classification resets only that subject's document review to `REVIEW_REQUIRED` and clears its reviewer attribution.

The student-facing list contains only subjects that have passed server-side checks. Subjects requiring attention display their codes and specific reasons, including verified failure, INC/incomplete, missing or unverified prerequisite records, and unverified prerequisite information.

## Curriculum-wide and subject-level safeguards

| Curriculum-wide safeguards retained | Subject-level safeguards applied to the affected subject |
|---|---|
| Curriculum must be active and match the student's program. | Imported subject identity and definition must be verified. |
| Schema-24 academic foundation, verified applicable cohort, and verified student assignment are required. | Prerequisite information must be explicitly verified; unreviewed or inconsistent definitions block. |
| Missing curriculum-level note review remains blocking. TOPCIT/DICT notes are not discarded or treated as optional while unresolved. | Every prerequisite edge must resolve to the correct curriculum-specific subject and every required record must be verified as passed. |
| Cross-curriculum, misassigned, and circular prerequisite edges remain activation blockers. | Failed, INC, incomplete, missing, pending, and rejected records do not satisfy prerequisites without a qualifying verified pass. |
| Curriculum creation is forced inactive; activation continues through the confirmation and blocker workflow. | CACR applies only to subjects carrying the verified CACR requirement; Fourth Year Standing blocks the subject to which it applies. |

An active curriculum can therefore include subjects that remain individually unavailable. The Super Admin list says how many imported subjects are still restricted, and the activation confirmation explains that activation does not make those subjects petitionable. A curriculum cannot activate until its cohort map, unresolved curriculum-level notes, metadata, and structural prerequisite graph pass their existing gates.

## Files inspected

- `docs/PHASE_5_4_PREREQUISITE_SIMPLIFICATION_AUDIT.md`
- `docs/PHASE_5_4_1_2_PREREQUISITE_BROWSER_HTTP_VALIDATION.md`
- `app/curriculum_management.php`
- `app/academic_evidence.php`
- `app/apply_petition.php`
- `app/petitions.php`
- `student/student_apply.php`
- `student/student_settings.php`
- `superadmin/curriculum_management.php`
- `tests/test_student_curriculum_eligibility.php`
- Relevant schema-24 curriculum, cohort, evidence, prerequisite, and student-record structures in the disposable database; production queries were read-only.

## Files modified

- `app/curriculum_management.php` — separated curriculum-wide blockers from subject readiness; added imported identity validation, prerequisite identity/edge validation, subject restriction summary, and review reset after edits; new curricula must start inactive.
- `app/academic_evidence.php` — filter the prerequisite evidence selector by exact imported identity readiness and reject evidence upload/review when that identity is unresolved.
- `student/student_apply.php` — display eligible-state context and subject-specific unmet reasons, including the reason for each missing or unverified prerequisite.
- `superadmin/curriculum_management.php` — show subject-level restricted counts and clarify that unresolved subjects remain unavailable after curriculum activation; create status is inactive only.
- `tests/test_student_curriculum_eligibility.php` — exact test-database guard, synthetic fixtures, and subject-level readiness regression cases. Fixtures run inside a transaction and roll back.
- This report and the screenshots listed below.

No migration was created or executed.

## Regression and HTTP test results

### Isolated regression suite

`tests/test_student_curriculum_eligibility.php` passed **28 assertions** against `evsu_test_phase5411_20261130`. Before fixture writes, the suite verified `SELECT DATABASE()` and schema version 24. The full synthetic transaction rolled back and student, petition, group, subject, curriculum, and prerequisite table counts matched afterward.

Validated cases include:

- Verified CACR completion passes; missing or INC CACR coursework blocks.
- Verified passing prerequisite succeeds; failed, INC, missing, and pending records block.
- Unverified prerequisite definition and unresolved imported subject identity block.
- An unresolved prerequisite identity blocks a dependent subject even when an old passing record exists.
- Editing an imported identity returns that subject to `REVIEW_REQUIRED`.
- An unresolved Fourth Year Standing requirement on another subject does not block an ordinary verified subject; the subject carrying the requirement remains blocked.
- Cross-curriculum prerequisite edges block both subject eligibility and curriculum activation.
- Incorrect/unverified student assignment and inactive curriculum remain blocked.
- Higher-year student targeting a verified previous-year curriculum remains supported.
- Creating a curriculum as active is rejected; activation must use the reviewed workflow.
- The existing CACR handler remains recognized, and curriculum activation no longer treats subject-specific Fourth Year Standing as a whole-curriculum blocker.
- Test fixtures rolled back without changing protected table counts.

A separate guarded evidence-service smoke test passed: it linked synthetic proof, record, and reviewer outcome, then rolled back its outer transaction and confirmed no evidence rows remained.

### Authenticated HTTP petition checks

Both requests used the authenticated synthetic student session and valid CSRF token. Synthetic PDF payloads were used.

| Request | Actual result |
|---|---|
| Direct POST for IT 203 (subject ID 93, term 12) with its prerequisite recorded as failed | HTTP 200 response rendered the server-side unavailable-subject error. Before/after counts remained 0 petitions, 0 groups, and 0 petition documents for that student/subject/term; proof and subject-record totals also remained unchanged. |
| Valid POST for dependent IT 205 (subject ID 95, curriculum subject ID 65, term 12) after exact IT 104 prerequisite identity 56 was verified passed | Followed the normal redirect to My Petitions and displayed the synthetic petition. Isolated database count changed from 0 to 1 petition, 0 to 1 group, and 0 to 1 petition document for that exact curriculum subject and term. |

The evidence-linkage HTTP upload, reviewer outcome, duplicate handling, and injected file rollback were exercised in Phase 5.4.1.2 and are recorded in [that report](./PHASE_5_4_1_2_PREREQUISITE_BROWSER_HTTP_VALIDATION.md). The evidence service was smoke-tested again in this phase after the eligibility changes.

## MCP browser validation

Playwright MCP authenticated normally as synthetic student and synthetic Super Admin accounts in the disposable runtime. No authentication was bypassed.

- **Student Apply for Petition:** the page showed an “Eligible to petition” message and only eligible options. IT 203 displayed the failed IT 102 requirement; IT 204 displayed the incomplete IT 103 requirement; IT 208 showed that prerequisite information was not verified.
- **Academic Evidence selector:** the exact prerequisite selector showed missing synthetic subjects IT 102 and IT 103. Verified IT 104 was not offered for resubmission. Submitted evidence remained visible with its existing verified state.
- **Super Admin curriculum list:** the synthetic inactive imported curriculum displayed “1 of 1 subjects remain unavailable pending subject-level review,” alongside two curriculum-wide blockers: no verified cohort mapping and an unresolved synthetic TOPCIT/DICT academic note. Activation was disabled. No production curriculum was opened for mutation or activated.
- Student and Super Admin browser checks reported 0 console errors and 0 failed or HTTP-error requests on the inspected routes. The direct HTTP response and database counts were checked separately.

Screenshots:

- [Student subject readiness](./screenshots/phase542_student_subject_readiness.png)
- [Student prerequisite evidence selector](./screenshots/phase542_student_prerequisite_evidence_selector.png)
- [Super Admin subject readiness and activation blockers](./screenshots/phase542_superadmin_subject_readiness.png)

## Production preservation

The final read-only active-schema check confirmed:

| Check | Result |
|---|---:|
| Active schema | `evsu_petition_system` |
| Schema version 24 present | 1 |
| Students | 3 |
| Petitions | 7 |
| Academic proofs | 0 |
| Student subject records | 0 |
| Curriculum ID 1 active | 0 |
| `phase542.*` synthetic users | 0 |
| Production academic verifier role allowlist | empty |

These values match the pre-test baseline recorded in the prior phase report. No production data, verifier configuration, or curriculum status was written. The disposable test schema retains its synthetic IT 205 petition and one inactive readiness-display curriculum plus its synthetic Super Admin account; no test curriculum was activated. The isolated regression fixtures themselves rolled back. No migrations ran.

## Remaining institutional policy requirements

- Obtain approved admission cohort-to-curriculum mappings and authorized production verifier roles before production eligibility can be enabled for a cohort.
- Resolve the meaning and scope of curriculum-level TOPCIT/DICT notes through an authorized academic review; until marked reviewed, they remain curriculum-wide blockers.
- Keep institution-dependent grade equivalency, retake precedence, prerequisite AND/OR interpretation, CACR meaning, and Fourth Year Standing criteria tied to approved policy. No new policy was inferred here.

## Exact next recommended action

Have the authorized academic office resolve the BSIT curriculum-level TOPCIT/DICT note and approve the applicable cohort mapping and verifier roles. Then run a separate pre-activation review against the real BSIT source document and policy decisions. Keep production curriculum ID 1 inactive until those approvals and the review are complete.

## Obsidian links

- [[Curriculum and Prerequisite Validation]]
- [[Implementation Status and Open Issues]]
- [[Schema and Relationships]]
- [[INDEX]]
- [[PHASE_5_4_PREREQUISITE_SIMPLIFICATION_AUDIT]]
- [[PHASE_5_4_1_2_PREREQUISITE_BROWSER_HTTP_VALIDATION]]
