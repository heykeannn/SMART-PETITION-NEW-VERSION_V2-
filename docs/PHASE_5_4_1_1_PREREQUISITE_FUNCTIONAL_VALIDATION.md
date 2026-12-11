---
title: "Phase 5.4.1.1 — Prerequisite Evidence Functional Validation"
date: 2026-11-30
phase: "5.4.1.1"
task: "Prerequisite evidence functional validation"
status: "Isolated service validation passed; authenticated browser and HTTP validation pending manual sign-in"
pilot_program: "BSIT"
production_curriculum_activated: false
migrations_executed: false
---

# Phase 5.4.1.1 — Prerequisite Evidence Functional Validation

## Completion status

The schema-24 evidence-review transaction and prerequisite evaluator passed 29 synthetic assertions against a dedicated schema-only clone. PHP syntax checks passed. Production preservation checks matched the pre-test baseline. The task is **partially validated**, not fully complete: the Playwright session remained unauthenticated, so actual file upload, reviewer UI, and direct HTTP petition submission were not exercised.

No production records, verifier configuration, curriculum status, or petition data were changed. No migration was run. Production BSIT curriculum ID 1 remains inactive.

## Isolated environment

- Project: `/opt/lampp/htdocs/SMART-PETITION-BACKUP`.
- Runtime: XAMPP PHP 8.3.37 and MariaDB 10.11.19.
- Test database: `evsu_test_phase5411_20261130`.
- The disposable test database was created from the active schema using a schema-only dump (`--no-data`, triggers omitted). It contained 43 base tables and zero student, petition, or academic-proof rows before synthetic fixtures were added.
- The existing Phase 5.2 test database was not altered. No `.env` settings or migrations were changed.
- The test harness sets an explicit connection to the disposable database and checks `SELECT DATABASE()` before any fixture write. Synthetic student, reviewer, programs, curriculum versions, subject mappings, records, and evidence were used only in that clone.
- A temporary PHP server was bound to `127.0.0.1:8054` with its own session and upload temp paths and an isolated database environment. The reviewer-role allowlist was set only for this temporary server/test harness. Production verifier configuration remained unchanged.
- The test database and synthetic fixtures are retained as a disposable reproduction environment; no production data was copied into it.

## Findings and targeted correction

The prerequisite evidence selector originally returned direct prerequisite-edge subjects only. The existing CACR eligibility validator can also require lower-year required subjects, so a missing CACR subject could block petition eligibility while remaining unavailable in the ordinary evidence selector.

The confirmed selector mismatch was fixed in `app/academic_evidence.php`. The selector and server-side upload validator now both admit an exact curriculum subject when it is either a prerequisite of a target with a verified prerequisite definition, or a required first/second-semester subject in years 1–3 covered by a verified CACR requirement. The server still checks the student’s verified curriculum assignment, exact curriculum ID, and current verified passing records; it does not infer a grade from uploaded evidence.

No schema change was needed. The existing proof, bridge, student subject record, verification history, and audit tables supported the service-level workflow.

## Actual isolated test results

`tests/test_phase5411_prerequisite_evidence.php` completed successfully with **29 PASS assertions**:

- Explicitly reviewed no-prerequisite subject was eligible and survived the petition eligibility filter.
- Missing prerequisite blocked and named its curriculum-specific subject.
- Pending evidence did not count as completion.
- A CACR-required missing lower-year subject appeared in the evidence selector; the CACR validator named the same subject.
- Reviewer verification atomically linked the proof and subject record, recorded the reviewer and timestamp, added verification history, and unlocked the dependent target for a passed result.
- Failed and incomplete/INC outcomes remained distinct and blocked dependent targets. Missing records and unverified prerequisite definitions also blocked.
- Rejected evidence did not satisfy the prerequisite; a new proof could be submitted for review after rejection and its verified passing result unlocked the target.
- Multiple prerequisites remained conjunctive: one failed required subject blocked the target.
- Duplicate verification was rejected; a concurrent pair of review requests produced exactly one committed decision and one history row.
- An unauthorized student reviewer was denied without changing the pending proof.
- A cross-student proof-to-record link was denied without changing either row.
- An identical subject code in another curriculum version was excluded from the student’s evidence selector and had independent completion state.
- An injected audit-write failure rolled back the proof decision, linked academic record, and verification history.

The harness seeds pending evidence and invokes the service transaction directly; it does **not** simulate an uploaded HTTP file. Forged curriculum-subject-ID handling was source-inspected but not separately exercised. A successful no-prerequisite eligibility result is not evidence that a complete petition POST succeeds.

## Browser and HTTP observations

Playwright MCP opened `http://127.0.0.1:8054/student/student_settings.php`. The unauthenticated request redirected to the synthetic-site Student Login page. The login DOM showed the expected student ID/email and password controls. No credentials were entered by the agent. The user was asked to authenticate manually in that browser using the synthetic student account; the login remained active and no authenticated session was available during this validation.

- Student subject selector and evidence upload form: **not reached**.
- Pending student evidence display: **not reached**.
- Academic reviewer outcome form and verified record display: **not reached**.
- Petition eligibility refresh after browser verification: **not reached**.
- Direct HTTP petition POST bypass: **not run**. The server-side `save_petition()` source rechecks the server-produced eligible offering list, but source inspection is not an HTTP test.
- Browser console: **0 errors and 0 warnings** on the login page.
- Network: the page loaded the login route and static assets; no authenticated workflow requests occurred.
- Screenshot: [phase5411_isolated_student_login.png](./screenshots/phase5411_isolated_student_login.png). This shows only the isolated test login gate.

## Production preservation

Read-only checks against `evsu_petition_system` before and after the synthetic suite matched:

| Check | Before | After |
|---|---:|---:|
| Schema version 24 present | 1 | 1 |
| Students | 3 | 3 |
| Petitions | 7 | 7 |
| Academic proofs | 0 | 0 |
| Student subject records | 0 | 0 |
| Synthetic test usernames | 0 | 0 |
| Curriculum ID 1 `is_active` | 0 | 0 |

The `evsu_test_phase5411_20261130` database name was verified before fixture writes. All synthetic writes and the test offering were confined to it. No migration, production academic confirmation, petition write, production verifier enablement, or curriculum activation occurred.

## Files inspected

- `docs/PHASE_5_4_1_PREREQUISITE_EVIDENCE_LINKAGE.md`
- `docs/PHASE_5_4_PREREQUISITE_SIMPLIFICATION_AUDIT.md`
- `app/academic_evidence.php`
- `app/curriculum_management.php`
- `app/petitions.php`
- `app/apply_petition.php`
- `student/student_apply.php`
- `student/student_settings.php`
- `app/student_account_view.php`
- `employee/academic_verification.php`
- `app/bootstrap.php` and `app/config.php`
- `tests/test_phase5411_prerequisite_evidence.php`
- Relevant schema-24 evidence, record, curriculum, prerequisite, and audit tables in the active schema, inspected read-only.

## Files modified or created for this phase

- `app/academic_evidence.php` — CACR lower-year subject evidence selection and matching upload validation.
- `tests/test_phase5411_prerequisite_evidence.php` — guarded synthetic schema-24 functional harness, including concurrency, cross-student linkage, CACR, and rollback assertions.
- `docs/screenshots/phase5411_isolated_student_login.png` — Playwright screenshot of the isolated login gate.
- This report.

PHP lint passed for the evidence service, the isolated test harness, reviewer page, student settings handler, and student account view.

## Remaining blockers and institutional policy

1. Authenticated Playwright validation is pending. The user must manually sign in to the open isolated browser with the synthetic student account; then the student upload, reviewer outcome, and post-verification eligibility screens can be tested. A separate synthetic reviewer login is needed for the reviewer UI.
2. The actual multipart upload path and its file storage rollback remain untested through HTTP.
3. Direct HTTP submission with a forged/unmet prerequisite subject has not been executed; no HTTP bypass test is claimed as passed.
4. Forged curriculum-subject-ID rejection is source-inspected but needs a service/HTTP negative test.
5. Institutional approval is still required before configuring production verifier roles or deciding evidence acceptance, grade equivalence, and retake precedence. No grade thresholds or retake rules were inferred.

## Exact next recommended action

**Finish the pending isolated browser/API validation in Phase 5.4.1.1:** manually authenticate to the running test site, submit a synthetic academic evidence file for the CACR-required subject, review it from the isolated synthetic reviewer account, confirm the dependent target becomes eligible, and issue a direct HTTP POST for an unmet prerequisite subject to verify the server rejects it without creating a petition. Also exercise forged curriculum-subject IDs and confirm test database row counts after each request. Do not proceed to curriculum activation or subject-level readiness changes.

## Obsidian links

- [[Curriculum and Prerequisite Validation]]
- [[Implementation Status and Open Issues]]
- [[Schema and Relationships]]
- [[INDEX]]
- [[PHASE_5_4_1_PREREQUISITE_EVIDENCE_LINKAGE]]
- [[PHASE_5_4_PREREQUISITE_SIMPLIFICATION_AUDIT]]
