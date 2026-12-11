# PAOS Phase 1 — Schema and UI Validation Report

**Project:** Smart Petitioned Subject Management System EVSU  
**Report date:** 2026-12-01  
**Scope:** Isolated validation of migrations 025 and 026, targeted PAOS UI integration fixes, and PAOS regression testing.  
**Production database policy:** No migration, schema change, financial record change, approval record change, or PAOS document generation was performed against the active production database.

---

## 1. Task overview

Phase 1 had two safe objectives:

1. **Phase 1A — Isolated database migration validation.** Confirm production is on schema version 24, inspect migrations 025 and 026, restore a verified production clone, apply both migrations to that clone only, verify schema compatibility and data preservation, and exercise Accounting publication, stage-2 approval revision, and the six-revision PAOS lifecycle.
2. **Phase 1B — PAOS UI integration fixes.** Correct the missing PAOS asset includes and the registry availability guard identified by the PAOS readiness audit, without changing page layouts, navigation, PDF layout, or financial formulas.

Phase 1C regression testing covered PAOS V1 generation, control-number continuity, existing document access, PDF hash integrity, Accounting preview/approval revision, financial computation, role permissions, student/faculty restrictions, and Department Head/Accounting UI behavior.

**Safety boundaries observed:** no production migration, no production data mutation, no destructive Git operation, no change to subject multipliers or accounting formulas, no historical PAOS backfill, and no modification of unrelated uncommitted work.

---

## 2. Implementation summary

### 2.1 Isolated migration validation

- Production was confirmed read-only at **schema version 24**.
- A protected `mysqldump` of the active database was created, hashed, restored into a uniquely named disposable database, and verified at schema 24 before migration.
- **Migration 025** and then **Migration 026** were applied to the disposable clone only.
- The clone reached **schema version 26**.
- Existing PAOS documents, control numbers, version rows, approval counts, and legacy assessment fingerprints were preserved.
- All foreign keys were retained with no orphan rows.
- Accounting publication generated PAOS V2; explicit Accounting approval generated PAOS V3; the remaining workflow generated V4–V6 with one control number and six valid PDFs.

### 2.2 UI integration fixes

- `department_head/view_petition.php` now loads the existing `assets/css/paos.css` and `assets/js/paos.js`.
- `accounting/accounting_assessments.php` now loads the existing `assets/js/paos.js`; its `assets/css/paos.css` include was already present.
- `paos_documents.php` now evaluates `paos_available()` before any registry, verification, detail, retry, or correction query, so the documented “migration not applied” fallback is reachable instead of failing on a missing PAOS table.
- The PAOS notice Close button now has its handler on both the Department Head and Accounting pages.
- No page layout, sidebar/navigation structure, PDF layout, or financial formula was changed.

---

## 3. Files modified or created

### 3.1 Modified

| File | Change |
|---|---|
| `department_head/view_petition.php` | Added `assets/css/paos.css` to the head includes and `assets/js/paos.js` to the bottom scripts. |
| `accounting/accounting_assessments.php` | Added `assets/js/paos.js` to the bottom scripts. The page already loaded `assets/css/paos.css`. |
| `paos_documents.php` | Added `$paosAvailable = paos_available()` before POST handling; guarded retry/correction actions, control-number verification, selected-document detail/version queries, and `paos_registry()` behind availability; reused the guard for the fallback message. |

### 3.2 Created

| File | Purpose |
|---|---|
| `docs/PAOS_PHASE_1_SCHEMA_AND_UI_VALIDATION.md` | This report. |

### 3.3 Temporary test artifacts (outside the repository)

These were used only for isolated validation and were not added to the project:

- `/tmp/opencode/paos_phase1_schema_probe.php`
- `/tmp/opencode/paos_phase1_ui_check.php`
- `/tmp/opencode/paos_phase1_endpoint_check.php`
- `/tmp/opencode/paos_js_close_test.js`

No migration file, schema file, PDF renderer, financial service, or unrelated page was modified in this phase.

---

## 4. Isolated database migration results

### 4.1 Runtime and active database

| Check | Result |
|---|---|
| PHP | `/opt/lampp/bin/php` — PHP 8.3.37 |
| MariaDB | 10.11.19 |
| Socket | `/opt/lampp/var/mysql/mysql.sock` |
| Active database | `evsu_petition_system` |
| Active schema version | **24** |
| Active PAOS documents | 1 |
| Active PAOS versions | 1 |
| Active approval rows | 9 |
| Active group assessments | 2 |
| Active PAOS identity | `EVSU-PAOS-2026-000001`, current version 1, stage 1, status `in_progress` |

### 4.2 Protected backup and isolated clone identity

The existing isolated migration test created a protected dump and restored it into a uniquely named disposable database.

| Evidence | Value |
|---|---|
| Backup path | `/tmp/paos-025-026-1f90a462c372/active-before-migrations.sql` |
| Backup SHA-256 | `35930f097b92e058f10e8036f88539e869f94d30fc37d4452bb2bdefc90a122f` |
| Backup size | 178,836 bytes |
| Backup mode | `0600` |
| Restored clone | `evsu_paos_025_026_20261130_184252_3605e7` |
| Clone version before migration | **24** (asserted by the test) |

The clone was confirmed as the migration target before any DDL was executed. The active database was not used as the migration target.

### 4.3 Migration execution

Migrations were applied in this order, to the clone only:

1. `assets/database/migrations/025_paos_accounting_approval_revisions.sql`
2. `assets/database/migrations/026_accounting_paos_subject_formula.sql`

Result:

| Check | Result |
|---|---|
| Schema ledger | **PASS** — clone reached version **26** |
| Foreign keys retained | **PASS** — 89 foreign keys, no orphans |
| PAOS/control-number fingerprint | **PASS** — unchanged after migration |
| Legacy assessment fingerprint | **PASS** — unchanged after migration |
| Source table row counts | **PASS** — retained, except the two expected `schema_versions` rows (25 and 26) |
| Active database after isolated test | **PASS** — still schema version 24; unchanged |

The test also confirmed that the repaired Migration 025 FK-supporting index is present before the old assessment index is removed, so the previously identified foreign-key failure is not reproduced.

---

## 5. Schema compatibility verification

A separate disposable clone, `evsu_paos_phase1_schema_20261201_024825`, was restored from the same protected backup and migrated to version 26. The following checks passed.

### 5.1 New assessment columns

`group_assessments` contains:

- `curriculum_units`
- `number_of_weeks`
- `subject_type`
- `subject_multiplier`
- `unrounded_total`

`teaching_hours` is nullable after Migration 026.

### 5.2 PAOS indexes

Present:

- `uq_paos_version`
- `uq_paos_approval`
- `uq_paos_file`
- `uq_paos_approval_stage`
- `uq_paos_assessment_preview`
- `idx_paos_version_assessment`

Removed as intended:

- `uq_paos_stage`
- `uq_paos_assessment`

### 5.3 Constraints and foreign keys

Check constraints present:

- `chk_paos_source`
- `chk_group_assessment_computation`

PAOS foreign keys present:

- `fk_paos_version_document`
- `fk_paos_version_approval`
- `fk_paos_version_assessment`
- `fk_paos_version_actor`

### 5.4 Constraint behavior probes

All probes were run inside a transaction and rolled back.

| Probe | Result |
|---|---|
| Stage-2 assessment preview accepted | **PASS** |
| Stage-2 Accounting approval revision accepted with the same assessment | **PASS** |
| Duplicate assessment preview rejected | **PASS** — duplicate key |
| Duplicate approval reference rejected | **PASS** — duplicate key |
| Duplicate approval revision for the same workflow stage rejected | **PASS** — duplicate key |
| Invalid stage/source pairing rejected | **PASS** — check constraint |
| Valid LEC formula snapshot accepted | **PASS** |
| Subject-type multiplier mismatch rejected | **PASS** — check constraint |
| Incomplete formula snapshot rejected | **PASS** — check constraint |
| Existing PAOS document, version, and control number intact after rollback | **PASS** |

No schema inconsistency remained unresolved.

---

## 6. PAOS regression test results

### 6.1 Full six-revision workflow

`tests/test_paos_full_workflow_regression.php` ran against a migrated disposable clone with isolated PDF storage. The test dropped the clone and storage after completion.

| Requirement | Result |
|---|---|
| Department Head approval generates PAOS V1 | **PASS** |
| Department Head can view generated PAOS | **PASS** |
| Accounting can view PAOS before Accounting approval | **PASS** |
| Unauthorized role action blocked | **PASS** |
| Assessment publication generates PAOS V2 | **PASS** |
| Server assessment matches `PHP 200.44 × 3 × 6 × 1.15 = PHP 4,149.11` | **PASS** |
| V2 PAOS uses the published formula and deterministic shares | **PASS** — `PHP 518.64 × 7; PHP 518.63 × 1` |
| Eight published payment obligations exist | **PASS** |
| Incomplete payment blocks Accounting approval | **PASS** |
| Payment verification alone does not create Accounting approval | **PASS** |
| Explicit Accounting approval creates PAOS V3 | **PASS** |
| Duplicate Accounting approval blocked | **PASS** |
| Campus Director approval creates PAOS V4 | **PASS** |
| VPAA approval creates PAOS V5 | **PASS** |
| University President approval creates PAOS V6 | **PASS** |
| Exactly six logical PAOS revisions created | **PASS** |
| Same control number retained through finalized V6 | **PASS** |
| V1–V6 PDFs exist and pass SHA-256 integrity | **PASS** |
| Final PAOS contains financial snapshot, eight petitioners, and approval signatories | **PASS** |
| Student and Faculty roles cannot view protected PAOS | **PASS** |
| All five authorized approval records exist | **PASS** |

The fixture used synthetic isolated data; no notifications or email delivery were invoked. The generated control number in the fixture was `EVSU-PAOS-2026-000002`, separate from the production control number.

### 6.2 Financial computation

`tests/test_paos_financial_computation.php` passed:

- Lecture total: raw `4149.10800`, rounded `4149.11`
- Laboratory total: raw `4329.50400`, rounded `4329.50`
- Variable-input total: raw `1727.87500`, rounded `1727.88`
- Integer-cent allocation and sum checks
- Zero rate, zero units, zero weeks, unsupported classification, mixed/unknown classification, missing curriculum source, and insufficient per-student cents all rejected
- PAOS financial snapshot/text contains the stored formula and actual share allocation
- Synthetic PAOS PDF generation returns a valid `%PDF-` document

No financial formula or subject multiplier was changed.

### 6.3 Existing document accessibility and PDF integrity

An isolated clone was restored at schema 24 and given an isolated copy of the existing production PAOS PDF. The document endpoint was exercised through CLI with isolated storage:

| Role | Result |
|---|---|
| Super Admin | **PASS** — returned the registered PDF, 139,803 bytes, matching registry SHA-256 |
| Accounting | **PASS** — returned the registered PDF, 139,803 bytes, matching registry SHA-256 |
| Department Head | **PASS** — returned the registered PDF, 139,803 bytes, matching registry SHA-256 |
| Student | **PASS** — denied with `You do not have access to PAOS documents.` |
| Unauthenticated | **PASS** — redirect path produced no PDF output |

Production file integrity was also checked read-only:

| Check | Result |
|---|---|
| Path | `/home/kean/.local/share/evsu/uploads/paos/c5e23b86244d702f4ca16981d12e7f0943813e30fa55130c.pdf` |
| Size | 139,803 bytes |
| Stored SHA-256 | `005c365c4d03433f33d0aaabc4b05fa8032778322f5a2d7d2a932b250002828d` |
| Actual SHA-256 | `005c365c4d03433f33d0aaabc4b05fa8032778322f5a2d7d2a932b250002828d` |
| Integrity | **PASS** |

### 6.4 Department Head and Accounting UI behavior

A migrated disposable clone was used to render the affected pages:

| Page | Result |
|---|---|
| `department_head/view_petition.php` | **PASS** — 27,062 bytes rendered; contains `assets/css/paos.css`, `assets/js/paos.js`, PAOS notice markup, and `EVSU-PAOS-2026-000001` |
| `accounting/accounting_assessments.php` | **PASS** — 12,851 bytes rendered; contains `assets/css/paos.css`, `assets/js/paos.js`, PAOS notice markup, and `EVSU-PAOS-2026-000001` |
| `paos_documents.php` | **PASS** — 14,418 bytes rendered; registry and control number visible |
| Fallback with PAOS tables absent | **PASS** — 10,080 bytes rendered; showed the “PAOS registry migration has not been applied” message with no SQL error |
| Fallback POST retry with PAOS tables absent | **PASS** — 10,259 bytes rendered; showed the graceful “PAOS registry is not available” error |

A Node-based DOM harness executed the actual `assets/js/paos.js` and confirmed:

- The Close handler is registered for `[data-paos-dismiss]`.
- Clicking Close hides the enclosing `[data-paos-notice]`.
- The control-number input is uppercased.

**PASS** — the Close button is no longer inert on the Department Head and Accounting pages.

---

## 7. Issues encountered and fixes applied

### 7.1 Migration 025 foreign-key index defect

The prior readiness audit found that dropping `uq_paos_assessment` without a replacement index broke the PAOS assessment foreign key. The migration file already contained the repair: it adds `idx_paos_version_assessment(group_assessment_id)` before dropping the old unique index. The isolated run confirmed the repaired migration applies cleanly and all four PAOS foreign keys remain.

### 7.2 Missing PAOS CSS on the Department Head review page

`department_head/view_petition.php` rendered `paos_render_notice()` without `assets/css/paos.css`, so the notice was unstyled. The stylesheet include was added. The rendered page now contains the PAOS stylesheet and the notice markup renders with the shared PAOS classes.

### 7.3 Missing PAOS JavaScript / inert Close button

`department_head/view_petition.php` and `accounting/accounting_assessments.php` rendered the PAOS notice Close button but did not load `assets/js/paos.js`. The script include was added to both pages. The JS harness confirmed the dismiss handler works.

### 7.4 Registry availability fallback was unreachable

`paos_documents.php` executed `paos_verify_control()`, `paos_document_detail()`, `paos_versions()`, and `paos_registry()` before checking `paos_available()`. If the PAOS migration had not been applied, those queries would fail before the fallback message could render. Availability is now evaluated once at the top and gates every PAOS query, including POST retry/correction handling. The fallback and fallback-POST tests both passed with the PAOS tables removed from a disposable clone.

### 7.5 Test limitations

- The UI checks were CLI render checks, not browser screenshots or live HTTP sessions. The Close button logic was separately exercised with a DOM harness.
- The document endpoint was exercised at CLI level. Authorized roles returned the registered PDF with matching SHA-256; the Student response contained the denial message; the unauthenticated path returned no PDF. HTTP response headers, cookies, and browser download behavior were not re-tested in this phase.
- The full six-revision workflow used synthetic isolated fixtures. It did not approve a live production group or send email/notifications.
- Production migration 025/026 remains intentionally unapplied pending separate authorization.

No test failed in a way that required a source repair beyond the UI fixes above.

---

## 8. Remaining production blockers

1. **Migrations 025 and 026 are not applied to production.** The active database remains at schema version 24, so the new assessment formula snapshot columns, PAOS approval-revision uniqueness rules, and related functionality are not active in production.
2. **An authorized production migration window is still required.** It must use a verified backup, confirm the active version is exactly 24 immediately before migration, and follow the approved maintenance procedure.
3. **Migration 025 is a one-time, non-idempotent DDL upgrade.** Rerunning it after success will fail because the old indexes/constraint are gone. An operator recovery procedure for a DDL-success/ledger-failure partial state should be documented and rehearsed before deployment.
4. **Accounting’s written confirmation of the formula/presentation remains an external sign-off item** if it is still outstanding. This phase did not change formulas, multipliers, or PDF layout.
5. **Browser/HTTP acceptance testing remains outstanding.** The Close button and notice styling were verified by render output and a DOM harness, not a live browser session. Department Head and Accounting HTTP behavior should be rechecked after deployment.
6. **Historical PAOS backfill policy is not approved.** No historical PAOS documents were generated, and no missing curriculum mappings were inferred.

---

## 9. Recommended next phase

**Phase 2 — Authorized production migration and browser acceptance.**

1. Obtain the separate production migration authorization and a verified pre-migration backup.
2. Apply Migration 025 and then Migration 026 during a maintenance window, with explicit checks for schema version 24 before execution and version 26 afterward.
3. Re-run the isolated schema/constraint probe and the full six-revision workflow against a post-migration clone before enabling production use.
4. Perform live HTTP/browser checks for Department Head and Accounting PAOS notices, the Close button, registry search, version history, View, and Download.
5. Confirm Accounting’s formula/presentation sign-off and document the migration runner’s partial-failure recovery procedure.
6. Keep historical PAOS generation disabled until an approved backfill policy exists.

---

## 10. Final implementation status

**Complete — Phase 1 scope.**

All required Phase 1 checks passed:

- Production confirmed at schema version 24.
- Migrations 025 and 026 applied successfully to isolated clones only.
- Resulting schema version, assessment columns, indexes, constraints, and foreign keys verified.
- Existing PAOS records, control numbers, version rows, and PDF hash integrity preserved.
- Accounting publication, stage-2 approval revision, and the six-revision PAOS lifecycle verified on isolated data.
- Missing PAOS CSS/JS includes fixed.
- PAOS notice Close button verified.
- Registry availability fallback verified.
- Financial computation, role permissions, and student/faculty restrictions verified.
- No production database records were modified.

Production deployment of migrations 025/026 remains pending separate authorization and is not claimed as completed by this phase.
