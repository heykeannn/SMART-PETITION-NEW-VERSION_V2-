# Phase 5.2.4.1: Application Compatibility Repair

Date: 2026-11-28  
Status: Compatibility repair completed; active-database migration not executed.

## Executive result

The reported Super Admin Petition Management failure was reproduced against the active schema-19 database and fixed without changing that database. The immediate failure was an unconditional join to `curriculum_subject_definitions` from `superadmin_petitions()`. The table does not exist until migration 021, so MariaDB returned error 1146 before the page could render.

The repair adds centralized capability detection and makes legacy reads use the existing subject identity fields when migrations 020/021 are unavailable. Schema-21 reads continue to use curriculum-specific definitions and variant-aware group/petition references. The active database remains at schema version 19 with 56 subjects and 7 petitions.

## 1. Exact root cause

Affected page: `superadmin/admin_petition_management.php` → `superadmin_petitions()` in `app/petitions.php`.

The pre-repair SQL always joined:

```sql
LEFT JOIN curriculum_subject_definitions d
  ON d.curriculum_subject_id = p.curriculum_subject_id
```

On the active database the direct reproduction was:

```text
SQLSTATE[42S02]: Base table or view not found: 1146
Table 'evsu_petition_system.curriculum_subject_definitions' doesn't exist
```

Apache recorded the corresponding application failure as:

```text
EVSU request failed: PDOException code=42S02
```

The active database also lacks the migration-020/021 curriculum reference columns. The failure was therefore a schema compatibility regression, not a missing petition record or an invalid legacy relationship. The old `.runtime/php-error.log` contained unrelated historical entries; the Apache error log was the relevant evidence.

## 2. Implemented compatibility repair

Added `academic_schema_capabilities()` and `academic_identity_sql()` to `app/config.php`. They inspect `information_schema` and provide safe capability flags and SQL fragments for:

- migration-020 verification columns;
- `curriculum_subject_definitions`;
- `curriculum_subjects`;
- `petitions.curriculum_subject_id`;
- `petition_groups.curriculum_subject_id`;
- variant-aware subject code, title, and unit expressions.

The repaired reads preserve the legacy path when optional objects are absent and preserve the curriculum-aware path when they are present. Curriculum writes and prerequisite verification writes still fail closed with a migration-required message when their required schema is unavailable; they are not silently redirected to an incompatible structure.

The compatibility fragments were applied to the connected petition, accounting, workflow, PAOS, report, and petition-detail queries in:

- `app/petitions.php`;
- `app/group_accounting.php`;
- `workflow.php`;
- `app/paos.php`;
- `app/superadmin_reports.php`;
- `superadmin/view_petition.php`;
- `student/view_petition.php`;
- `department_head/view_petition.php`;
- `campusdirector/view_petition.php`.

Legacy curriculum-management reads in `app/curriculum_management.php` now return safe empty/fallback results on schema 19, label unavailable prerequisite verification as `UNVERIFIED`, and leave schema-dependent write operations unavailable until the required migration exists.

The earlier Phase 5.2.4 legacy-group repair remains in `app/petitions.php`; it locks the offering row before creating a NULL-curriculum legacy group, preventing duplicate legacy groups under concurrent creation.

## 3. Isolated databases and protection evidence

Tests used:

- schema 19 restoration: `evsu_test_phase_5_2_4_20261128_013702`;
- schema 21 isolated database: `evsu_test_phase_5_2_3_20261128_011900`.

Fresh backup used for the schema-19 restoration:

`C:\xampp\evsu_backups\evsu_petition_system_phase_5_2_4_20261128_013702.sql`

The fresh dump was readable, contained no executable `CREATE DATABASE` or `USE` selection statement, restored successfully into the isolated schema-19 database, and matched the active data-only backup hash. No credentials were written to the repository or exposed in the browser.

Read-only active verification after testing:

| Check | Result |
|---|---:|
| Maximum schema version | 19 |
| Version 20 recorded | 0 |
| Version 21 recorded | 0 |
| Subjects | 56 |
| Petitions | 7 |

No migration was applied to `evsu_petition_system`, and no synthetic record was inserted there. Temporary browser accounts and records were created only in the two isolated databases and were removed after testing.

## 4. Functional and service tests

Actual isolated service checks passed on both schema targets:

- `superadmin_petitions()`;
- student petition listing;
- accounting group listing;
- payment obligations;
- Super Admin report subject summary;
- PAOS registry;
- curriculum-management read helpers;
- petition detail resolution.

Schema-19 behavior used legacy subjects and returned no curriculum definitions. Schema-21 behavior resolved the curriculum-aware definitions where available. Existing curriculum mappings and petition rows were preserved.

Administrative cancellation was exercised against a schema-21 synthetic fixture inside a rollback-only transaction: `affected=2`, then rolled back. The legacy group concurrency test produced one group for two concurrent creators. A duplicate curriculum-aware group insert was rejected by the unique rule. No cancellation or deletion was attempted against the active database.

Existing approval-remarks workflow and PAOS PDF tests also passed. The PAOS test generated a 139,804-byte PDF. Existing page-render checks passed for the index and login pages.

## 5. Authenticated browser tests

The application was served from its normal project path with process-level database overrides. No application `.env` or active configuration file was changed. Session storage was temporary and removed afterward.

### Schema 19

Passed:

- employee login as a synthetic Super Admin;
- Super Admin dashboard;
- Petition Management page loading;
- petition row listing with existing records;
- client-side petition search;
- petition detail navigation;
- student login;
- student dashboard and academic-profile notice;
- student settings page with the expected “no applicable curriculum configured” state;
- student Apply for Petition page with eligibility gating;
- employee login as a synthetic Department Head;
- Department Head dashboard and connected petition/instructor summary.

The Petition Management page displayed real rows such as `EVSU-P-62CF63B4032F`, showed status/stage values, and opened the corresponding Petition Details page. This is direct evidence that the reported page-loading regression is repaired on schema 19.

### Schema 21

Passed:

- authenticated Super Admin dashboard;
- Petition Management page and existing petition rows;
- petition detail navigation;
- authenticated student dashboard;
- Apply for Petition page;
- schema-21 curriculum-aware service reads.

The browser page preserved the curriculum-aware implementation while still rendering legacy petition records. The synthetic student had no configured academic profile, so the UI correctly displayed the setup notice and did not offer subjects. No official curriculum was imported.

Browser observations were clean for application responses on the correctly configured project-path servers. An earlier exploratory server run used the repository as document root instead of its parent and produced static-asset 404s plus a session-cookie path mismatch; that was a test harness configuration error, not an application regression. The final browser runs used the correct project path and session settings.

## 6. Related regression scan

The same unconditional optional-schema dependency was found in connected petition, accounting, workflow, PAOS, report, and detail queries. They were repaired through the centralized capability helper rather than with page-specific hardcoded workarounds.

No additional confirmed schema-19 fatal page regression remained after the service probes and authenticated browser checks. Curriculum-management mutation features remain intentionally unavailable on schema 19 because their required tables/columns do not exist; the UI/service layer fails closed and reports the setup requirement.

## 7. Modified files for this repair

- `app/config.php` — centralized capability detection and identity SQL fragments.
- `app/petitions.php` — legacy/curriculum-aware petition queries and existing legacy grouping safety.
- `app/curriculum_management.php` — schema-19-safe read fallbacks and migration-required write guards.
- `app/group_accounting.php` — capability-aware accounting reads.
- `workflow.php` — capability-aware approval queue reads.
- `app/paos.php` — capability-aware PAOS reads.
- `app/superadmin_reports.php` — capability-aware report reads.
- `superadmin/view_petition.php` — capability-aware detail read.
- `student/view_petition.php` — capability-aware detail read.
- `department_head/view_petition.php` — capability-aware detail read.
- `campusdirector/view_petition.php` — capability-aware detail read.
- `docs/PHASE_5_2_4_FINAL_REGRESSION_MIGRATION_READINESS.md` — prior phase regression evidence updated.

This report is the new Phase 5.2.4.1 deliverable.

## 8. Verification commands and limitations

PHP syntax checks passed for every modified PHP file listed above and for `tools/deploy_academic_migrations.php`. `git diff --check` reported no whitespace errors; only existing line-ending warnings.

Not performed in this repair:

- active-database migration 020 or 021;
- official curriculum import;
- destructive browser cancellation or deletion;
- a full end-to-end payment/approval workflow rerun in the browser;
- production notification delivery;
- full browser console audit across every role/page.

The service-level and rollback-only checks cover the corresponding destructive paths without mutating active or retained historical records. These limitations should remain explicit in the deployment decision.

## 9. Final recommendation

**Compatibility repair: GO.** The Super Admin Petition Management regression is fixed with actual schema-19 and schema-21 service and authenticated browser evidence.

**Active migration: NO-GO for execution in this task.** The active database is still intentionally at version 19, and the user has not authorized applying migrations 020/021. A future deployment may proceed only through the separately guarded deployment runner after a fresh verified backup, maintenance window, explicit production authorization, advisory lock, ordered 020 → validation → 021 → validation execution, and post-migration application verification.
