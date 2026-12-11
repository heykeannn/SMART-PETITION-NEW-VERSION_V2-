---
title: "Phase 5.4.3 — Simplified Super Admin Prerequisite Management"
date: 2026-12-01
phase: "5.4.3"
task: "Prerequisite-focused Super Admin interface simplification"
status: "Implemented; isolated UI and prerequisite regression validation passed"
pilot_program: "BSIT synthetic fixtures"
active_database: "evsu_petition_system (read-only preservation checks)"
test_database: "evsu_test_phase5411_20261130"
schema_version: 24
migrations_executed: false
production_curriculum_activated: false
---

# Phase 5.4.3 — Simplified Super Admin Prerequisite Management

## Completion status

The existing Super Admin module now opens on a prerequisite-focused subject list. Program and curriculum version filters, instant code/title search, per-subject prerequisite status, required prerequisite names, unresolved special requirements, and direct edit actions are visible together. Existing curriculum setup, subject mapping, document import, and advanced dependency tools remain accessible as supporting workflows.

The prerequisite editor continues using the established service methods and authorization controls. No database schema, petition handler, academic evidence service, or production record was changed. Isolated regression, service, authenticated browser, and production-preservation checks are recorded below.

## Before and after screenshots

The before image is the authenticated curriculum-first landing view captured in Phase 5.4.2, before this redesign. The after images were captured through Playwright MCP against the disposable runtime using synthetic curriculum data.

### Before

![Before: curriculum-first Super Admin landing view](./screenshots/phase542_superadmin_subject_readiness.png)

### After

![After: prerequisite-focused subject table and filters](./screenshots/phase543_prerequisite_management_after.png)

![After: complete subject prerequisite table](./screenshots/phase543_prerequisite_subject_table_after.png)

![After: prerequisite editing and explicit verification controls](./screenshots/phase543_prerequisite_editor_after.png)

![After: narrow viewport with horizontally scrollable subject table](./screenshots/phase543_prerequisite_management_mobile_after.png)

## Implementation decisions

- The default module tab is now **Prerequisite Subjects**. The existing curriculum list/create form no longer dominates the initial screen.
- The subject table shows subject code and title, the curriculum-specific required prerequisite names, verification status, unresolved subject-scoped requirements, and an edit action.
- Program filtering narrows the available curricula; curriculum filtering includes the curriculum version and effective year. Search filters visible subject codes and titles immediately in the browser.
- Status labels are presentation text mapped from the existing canonical database states: `UNVERIFIED`, `VERIFIED_NO_PREREQUISITES`, and `VERIFIED_WITH_PREREQUISITES`.
- An empty relationship list remains “No relationships recorded” while unverified. It becomes “None confirmed” only after an explicit `VERIFIED_NO_PREREQUISITES` decision.
- Editing a subject opens the existing relationship editor for that exact curriculum-subject ID. It supports searching the available subjects, adding/removing edges, reviewing the source reference, and explicitly confirming the definition.
- The existing `set_prerequisites()` and `set_prerequisite_verification()` services remain authoritative. Changed edges reset review; self, circular, and cross-curriculum edges are rejected; duplicate IDs do not create duplicate rows; verification requires an authorized Super Admin and is audit logged.
- The advanced relationship list and dependency viewer are collapsed under a supporting disclosure. Import, metadata, cohort/applicability, and subject mapping workflows remain available in the existing tabs.
- No migrations were created or executed. No activation or eligibility gate was bypassed.

## Confirmed bug and resolution

The first browser render displayed dashes in the required-prerequisites column. The table used aliases that were not returned by `prerequisites_list_by_target()`. It now uses that query’s curriculum-specific `prereq_code` and `prereq_name` fields. Playwright inspection confirmed named prerequisites render correctly for single- and multiple-prerequisite synthetic subjects.

## Files inspected

- `docs/PHASE_5_4_2_SUBJECT_LEVEL_PREREQUISITE_ELIGIBILITY.md`
- `docs/PHASE_5_4_PREREQUISITE_SIMPLIFICATION_AUDIT.md`
- `docs/PHASE_5_4_1_2_PREREQUISITE_BROWSER_HTTP_VALIDATION.md`
- `superadmin/curriculum_management.php`
- `assets/css/superadmin_curriculum_management.css`
- `app/curriculum_management.php` — existing prerequisite relationship, verification, audit, and eligibility methods
- `tests/test_student_curriculum_eligibility.php`
- `tests/test_phase5411_prerequisite_evidence.php` — inspected; not rerun in this UI-only phase

## Files modified

- `superadmin/curriculum_management.php` — prerequisite-first default, program/version filters, subject summary table, inline filtering, and subject editor presentation.
- `assets/css/superadmin_curriculum_management.css` — focused table/editor styling and responsive horizontal table scrolling.
- `tests/test_phase543_prerequisite_admin.php` — new isolated regression coverage for the existing prerequisite services and student eligibility consistency.
- This report and the Phase 5.4.3 screenshots listed above.

No application backend service or migration file was modified.

## MCP browser observations and functional tests

The isolated PHP server at `127.0.0.1:8054` was restarted with an explicit connection to `evsu_test_phase5411_20261130`. The browser initially reached Employee Login because its prior session had expired. The existing synthetic Super Admin account was authenticated through the normal login form; its stored password hash was restored after testing. No production account or authentication bypass was used. The server was stopped after browser validation.

Playwright MCP confirmed:

- **Program and curriculum filters:** the synthetic BSIT program was selected and three version/year choices for that program were visible.
- **Subject search:** searching a title fragment left exactly one visible row, `IT 202`.
- **Editor search:** searching `IT 102` left exactly its one matching prerequisite checkbox.
- **Existing prerequisites:** known names rendered for the single and multiple prerequisite synthetic rows after the display-field fix.
- **Authenticated UI relationship changes:** a valid session and CSRF-protected form POST added a synthetic edge and returned HTTP 303; the redirected page returned HTTP 200 and showed `Needs Review`. Removing the edge through the same UI kept the definition `UNVERIFIED`. Explicitly selecting `VERIFIED_NO_PREREQUISITES`, entering a synthetic source reference, and submitting the confirmation form returned HTTP 303 and saved the source/status. The synthetic student became eligible again under the existing validator.
- **Fixture restoration:** the exact original edges, verification fields, and source reference were restored after UI testing. Synthetic test audit events remain only in the disposable database.
- **Browser errors:** 0 console errors or warnings on the authenticated validation run. Current page/static asset requests returned HTTP 200; the three form submissions returned HTTP 303 and redirected to HTTP 200. Earlier connection-refused requests occurred before the isolated server was restarted.
- **Responsive layout:** at a 390px viewport, the subject list remains in its horizontally scrollable table container; the mobile screenshot records this behavior.

### Isolated regression results

`tests/test_student_curriculum_eligibility.php` passed **28 assertions** against `evsu_test_phase5411_20261130`. The test verified its database name and schema version before fixtures, then rolled the fixture transaction back. It covers prerequisite pass/fail/INC/missing/pending behavior, curriculum-specific identities, special requirements, eligibility gates, and rollback preservation.

`tests/test_phase543_prerequisite_admin.php` passed **14 assertions** against the same disposable schema. It verified:

- Add and remove relationship behavior.
- Review reset to `UNVERIFIED` after a changed relationship list.
- Duplicate submissions do not create duplicate rows.
- Self, circular, and cross-curriculum relationships are rejected.
- An unverified definition blocks the synthetic student; an explicit verified no-prerequisite decision restores eligibility.
- Verification writes an audit event.
- Original relationship edges and review fields are restored afterward.

PHP syntax checks passed for the Super Admin page and the new test. The editor and student-side checks used synthetic curriculum subject IDs and a synthetic student only.

### HTTP and evidence-linkage coverage boundary

The student petition endpoint was **not directly POSTed again in Phase 5.4.3**. This phase changed only the Super Admin page and styles, and no petition handler changed. Authenticated direct petition POSTs with valid CSRF and server-side eligibility results were previously exercised in [Phase 5.4.2](./PHASE_5_4_2_SUBJECT_LEVEL_PREREQUISITE_ELIGIBILITY.md). The prerequisite eligibility regression suite was rerun here, but that is not represented as a fresh direct-HTTP test.

The academic evidence linkage suite was inspected but not rerun in this phase. No evidence service, table, upload, or reviewer handler was modified; prior actual evidence upload, review, and rollback results are in [Phase 5.4.1.2](./PHASE_5_4_1_2_PREREQUISITE_BROWSER_HTTP_VALIDATION.md). This report does not claim a new evidence-linkage execution.

## Production preservation checks

The final read-only check against `evsu_petition_system` reported:

| Check | Final result |
|---|---:|
| Schema version 24 present | Yes |
| Students | 3 |
| Petitions | 7 |
| Academic proofs | 0 |
| Student subject records | 0 |
| BSIT curriculum ID 1 active | No |
| Production academic verifier allowlist configured | No |

The reported values matched the pre-test production baseline recorded in the prior phase report. All test writes in this phase targeted the disposable schema. No production database write, academic confirmation, curriculum activation, or migration occurred.

## Remaining blockers and recommended next action

No software blocker was found in the prerequisite UI or existing prerequisite services during this phase. Two checks were intentionally not rerun here: direct student petition HTTP submission and the academic evidence upload/reviewer linkage suite. Their earlier isolated results remain documented in the linked prior-phase reports. If release confidence requires a fresh end-to-end run, execute those two suites against a disposable schema-24 environment before any rollout.

Production BSIT activation remains out of scope. Keep institutional cohort mapping, authorized reviewer configuration, and unresolved curriculum-wide academic note/policy decisions in their existing fail-closed state. Do not infer policy from the interface.

**Recommended next action:** review this report and the screenshots; if further verification is needed, schedule only the isolated direct-HTTP and evidence-linkage reruns. Production activation requires a separate authorized decision.

## Obsidian links

- [[Curriculum and Prerequisite Validation]]
- [[Implementation Status and Open Issues]]
- [[Schema and Relationships]]
- [[PHASE_5_4_2_SUBJECT_LEVEL_PREREQUISITE_ELIGIBILITY]]
- [[PHASE_5_4_1_2_PREREQUISITE_BROWSER_HTTP_VALIDATION]]
- [[INDEX]]
