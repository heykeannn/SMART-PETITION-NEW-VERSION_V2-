# Phase 5.2.4 — Final Regression and Database Migration Readiness

Date: 2026-11-28

## Executive result

Recommendation: **NO-GO for active-database deployment in this phase.**

The active database remains protected at schema version 19. Migrations 020 and 021 were not applied to it, no official curriculum was imported, and no synthetic active-database writes were performed. The isolated migration and compatibility evidence is positive, but authenticated browser regression against an isolated web configuration and a complete UI-driven petition workflow were not completed. Deployment should proceed only during an approved maintenance window after the application and both migrations are released together.

## Urgent regression follow-up — Super Admin Petition Management

The confirmed root cause was an unconditional Phase 5.2.3 join to 'curriculum_subject_definitions' in the shared petition query path. The active database is intentionally still at schema version 19, where that table does not exist and 'petition_groups.curriculum_subject_id' / 'petitions.curriculum_subject_id' are also absent. Apache recorded repeated 'EVSU request failed: PDOException code=42S02' entries for Super Admin requests on 2026-11-28, including requests from 'superadmin/admin.php' and 'superadmin/admin_logs.php'. Direct reproduction against the active database identified the exact error:

'SQLSTATE[42S02]: Base table or view not found: 1146 Table evsu_petition_system.curriculum_subject_definitions does not exist'

The failure occurred before petition rows could be rendered, so filtering, detail navigation, and the administrative action endpoint were effectively unavailable through the page. The same schema mismatch affected connected employee/student read paths that used the shared academic identity query fragments.

The repair is capability-based, not hardcoded to one page:

- [app/config.php](../app/config.php) now detects optional tables and columns through 'information_schema' and supplies legacy-safe subject code, title, units, and optional-join expressions.
- [app/petitions.php](../app/petitions.php) uses those expressions for Super Admin monitoring/filter categories, student history, Department Head groups, executive queues, assessments, and administrative cancellation lookup.
- [app/group_accounting.php](../app/group_accounting.php), [workflow.php](../workflow.php), [app/paos.php](../app/paos.php), and [app/superadmin_reports.php](../app/superadmin_reports.php) now avoid unavailable definition joins on schema 19 while retaining variant-aware joins on schema 21.
- [superadmin/view_petition.php](../superadmin/view_petition.php), [student/view_petition.php](../student/view_petition.php), [department_head/view_petition.php](../department_head/view_petition.php), and [campusdirector/view_petition.php](../campusdirector/view_petition.php) use the same compatibility expressions.
- [app/curriculum_management.php](../app/curriculum_management.php) now keeps curriculum subject read helpers available on schema 19, reports prerequisite status as 'UNVERIFIED' when migration 020 is absent, and returns a clear migration-required error for editing curriculum-specific definitions or verification rather than leaking a missing-table/column exception.

Actual post-repair checks passed against both the active schema (read-only) and the isolated schema:

- Super Admin Petition Management page probe rendered 17,891 bytes and included the petition table marker; both schemas returned 7 petition rows.
- 'superadmin_petitions', 'student_petitions', 'accounting_groups', 'payment_obligations', 'superadmin_report_data', and 'paos_registry' all completed without missing-table/column errors on both schemas.
- Active schema remained version 19 with versions 20/21 absent.
- Isolated rollback-only administrative cancellation passed with two synthetic affected students; no fixture changes were committed.
- Curriculum read helper probe passed on schema 19 with zero available mappings and passed on schema 21 with one synthetic mapping.

## Database protection and backup

Active target: `evsu_petition_system`.

Fresh Phase 5.2.4 backup:

`C:\xampp\evsu_backups\evsu_petition_system_phase_5_2_4_20261128_013702.sql`

Results:

- `mysqldump` completed successfully; file size was 127,714 bytes.
- A line-oriented inspection found zero executable `CREATE DATABASE` or `USE` statements.
- The backup restored successfully into `evsu_test_phase_5_2_4_20261128_013702` using the XAMPP MariaDB tools.
- The restored database contained 38 tables.
- Data-only dumps of the active database and the fresh restoration had identical SHA-256 hashes: `A24ACBB46157EC33C02480A8C1B487D8F9BBA58EBE33924F120C3FC974E4365D`.
- The fresh-backup result is separate from the earlier Phase 5.2.3 backup verification at `C:\xampp\evsu_backups\evsu_petition_system_phase_5_2_3_20261128_011636.sql`; both restorations were isolated and neither was restored to production.

Active post-test protection check:

| Check | Result |
|---|---:|
| Maximum schema version | 19 |
| Version 20 recorded | 0 |
| Version 21 recorded | 0 |
| Subjects | 56 |
| Petitions | 7 |

The isolated Phase 5.2.3 database used for compatibility regression was `evsu_test_phase_5_2_3_20261128_011900`. It remained at version 21 with 56 subjects, 3 synthetic curriculums, 6 curriculum mappings, 3 subject definitions, 7 petitions, 5 legacy groups, and 2 curriculum-aware groups.

## Confirmed issue and targeted repair

The curriculum-aware group uniqueness repair was already present from Phase 5.2.3: the old unique `(subject_id, semester_id)` rule is replaced by unique `(curriculum_subject_id, semester_id)`, while a nonunique `(subject_id, semester_id)` index preserves the existing subject-offering foreign-key path.

One compatibility issue was confirmed during this phase: a legacy petition path with a NULL `curriculum_subject_id` could look up groups only through the curriculum-aware key. Because MariaDB permits multiple NULL values in a unique index, that could create duplicate legacy groups. [app/petitions.php](../app/petitions.php) now falls back to `(subject_id, semester_id)` for NULL curriculum references and relies on the already-held offering row lock to serialize legacy group formation. The petition duplicate check also uses the legacy subject key in that branch.

Modified or created for this phase:

- [app/config.php](../app/config.php), [app/petitions.php](../app/petitions.php), [app/curriculum_management.php](../app/curriculum_management.php) — schema capability detection and legacy-schema fallbacks.
- [app/group_accounting.php](../app/group_accounting.php), [app/paos.php](../app/paos.php), [app/superadmin_reports.php](../app/superadmin_reports.php), and [workflow.php](../workflow.php) — optional curriculum-definition joins.
- [superadmin/view_petition.php](../superadmin/view_petition.php), [student/view_petition.php](../student/view_petition.php), [department_head/view_petition.php](../department_head/view_petition.php), and [campusdirector/view_petition.php](../campusdirector/view_petition.php) — compatible detail queries.
- [app/petitions.php](../app/petitions.php) — targeted legacy NULL curriculum-group repair.
- [tools/deploy_academic_migrations.php](../tools/deploy_academic_migrations.php) — separately controlled, production-only deployment mechanism; not executed.
- [docs/PHASE_5_2_4_FINAL_REGRESSION_MIGRATION_READINESS.md](./PHASE_5_2_4_FINAL_REGRESSION_MIGRATION_READINESS.md) — this report.

The Phase 5.2.3 implementation files remain as previously delivered, including [assets/database/migrations/021_curriculum_subject_identity_variants.sql](../assets/database/migrations/021_curriculum_subject_identity_variants.sql) and [tools/migrate_subject_identity.php](../tools/migrate_subject_identity.php).

## Subject identity and group regression

Actual isolated tests:

- Legacy global subject ID remained unchanged for synthetic IT 353 mappings.
- Historical global title remained `Data Mining and Analytics`.
- Curriculum definitions resolved `Data Mining and Analytics` and `Systems Integration and Architecture` for two curriculum variants sharing the same global subject ID.
- A duplicate curriculum-aware group insert was rejected by the unique `(curriculum_subject_id, semester_id)` constraint.
- Two concurrent synthetic legacy creators, both locking the same offering row and checking the NULL curriculum path, resulted in exactly one legacy group. The test rows were removed from the isolated database.
- Historical petitions with NULL curriculum references remained queryable through the legacy subject fallback.
- The repaired student subject filter excluded synthetic Summer and Fourth Year mappings from the new petition subject list when the student was in a first-semester context.

Existing Phase 5.2.3 migration evidence reused here: clean 020/021 execution, repeated execution, partial-object recovery, missing-FK recovery, premature-version protection, CSV circular-import rollback, and migration 021 post-schema validation. The active-database guard was rerun: [tools/migrate_academic_verification.php](../tools/migrate_academic_verification.php) and [tools/migrate_subject_identity.php](../tools/migrate_subject_identity.php) both rejected `evsu_petition_system` with exit code 1; the active database remained at version 19.

## Browser-level testing

Actual browser smoke tests against the running EVSU site passed for:

- Homepage rendering.
- Student login form rendering.
- Student sign-up form rendering.
- Protected Super Admin curriculum URL redirecting to employee login.

Authenticated isolated-database browser flows were **not claimed as complete**. The running Apache site remained configured for the active schema-19 database; temporarily rerouting the web server and creating browser accounts was not performed because it would expand configuration and account state beyond the confirmed regression fixture. Consequently, student login success, student registration completion, academic settings, dashboard notice, curriculum management CRUD, CSV preview/confirmation, prerequisite controls, and curriculum-aware petition selection remain browser-level limitations.

## Petition, accounting, payment, and PAOS regression

The existing isolated [tests/test_approval_remarks_workflow.php](../tests/test_approval_remarks_workflow.php) was run with the application account granted access only to the retained isolated database. It passed and rolled back its fixture transaction. It verified available Department Head, Accounting, Campus Director, VPAA, President, and faculty actors; payment fixture insertion; full-payment gating; VPAA and President stage transitions; approval remarks; historical visibility; rejection handling; group/member/payment retention; and the final approved/rejected state transitions.

This is a meaningful service-layer workflow regression, but it is not a complete UI-driven Department Head → Accounting → Campus Director → VPAA → President run. The fixture starts with the earlier approval stages established. Real payment processing, external notifications, and production PAOS delivery were not performed.

The standalone [test_paos_pdf.php](../test_paos_pdf.php) generated a synthetic PAOS PDF successfully, producing 139,804 bytes. No official PAOS document or external notification was sent.

Accounting and payment calculations were inspected through the isolated group-accounting path and the full-payment regression. No conflicting legacy-unit calculation was observed in the tested variant-aware service query. A full accounting-rate configuration and payment UI regression remains untested.

## Deployment mechanism prepared, not executed

[tools/deploy_academic_migrations.php](../tools/deploy_academic_migrations.php) is separate from the isolated runners and requires all of the following:

1. `--target=evsu_petition_system` exactly.
2. `--authorize-production` plus `EVSU_PRODUCTION_MIGRATION_AUTHORIZATION=I_UNDERSTAND_ACTIVE_DATABASE_MIGRATION`.
3. `--maintenance-window` plus `EVSU_MAINTENANCE_WINDOW_CONFIRMED=1`.
4. A readable backup under `C:\xampp\evsu_backups`, no older than 24 hours, non-empty, and free of executable database-selection statements.
5. A live connection whose `SELECT DATABASE()` exactly matches the target.

The runner validates dependencies, acquires an advisory lock, checks every column/index/foreign key individually, performs migration 020, validates and records version 20, then performs migration 021, validates and records version 21. It explicitly reports MariaDB implicit-commit behavior and does not claim transaction rollback can undo DDL. Partial objects are inspected before being added, and version registration occurs only after complete validation.

The guard was tested without authorization and refused before connecting for migration. The fully authorized production invocation was deliberately not run.

Required maintenance procedure:

1. Announce the maintenance window and stop writes.
2. Create and verify a fresh backup outside the web root.
3. Confirm the target database and active application configuration.
4. Run migration 020 and verify all four columns, default, index, actor FK, and version 20.
5. Run migration 021 and verify definitions, both petition columns, indexes, legacy-support index, unique curriculum-aware group rule, FKs, and version 21.
6. Run application smoke tests and compare protected record counts.
7. If a DDL step fails, keep the site in maintenance mode, inspect the exact object state, and resume only through the guarded runner or a reviewed repair. Do not rely on rollback.

## Fifteen-column CSV contract

The accepted identity header is exactly:

`program_code,curriculum_name,curriculum_version,effective_academic_year,subject_code,subject_title,academic_units,lecture_hours,laboratory_hours,curriculum_year_level,curriculum_semester,classification,prerequisite_subject_codes,prerequisite_verification_status,prerequisite_source_reference`

Accepted values and current validation:

| Field | Accepted format/value |
|---|---|
| `program_code` | Active program code; must already exist. |
| `curriculum_name` | Text; used with program and academic year to identify the curriculum. |
| `curriculum_version` | Text; stored as supplied. The importer does not yet enforce a version pattern. |
| `effective_academic_year` | Text such as `2025-2026`; stored as supplied. The importer does not yet enforce a year-pattern regex. |
| `subject_code` | Existing active global subject code may be reused; an absent code can create a subject in identity import. |
| `subject_title` | Required identity-import text, preserved in the curriculum definition. |
| `academic_units` | Required numeric value from `0` through `99.9`; one decimal is supported. |
| `lecture_hours` | Blank or numeric `0` through `99.9`. |
| `laboratory_hours` | Blank or numeric `0` through `99.9`. |
| `curriculum_year_level` | Integer at least 1; Fourth Year is represented by `4`. |
| `curriculum_semester` | `1st Semester`, `2nd Semester`, `Summer`, or `Midyear`. |
| `classification` | `required` or `elective`. |
| `prerequisite_subject_codes` | Blank or semicolon-separated codes, for example `IT 101;IT 102`; every code must map within the same curriculum import. |
| `prerequisite_verification_status` | `UNVERIFIED`, `VERIFIED_NO_PREREQUISITES`, or `VERIFIED_WITH_PREREQUISITES`. The latter requires codes; the former cannot contain codes. |
| `prerequisite_source_reference` | Optional text, maximum 255 characters; retained as source evidence. |

CSV is read through PHP `fgetcsv`; UTF-8 without a BOM is the safest format. Summer and Fourth Year rows can be preserved as curriculum mappings, but the student petition query requires the offering semester to equal the curriculum semester and excludes Summer/Midyear from regular new-petition eligibility. CACR and Fourth Year Standing must remain in source references or a future requirement table; they must not be represented by invented subjects or prerequisite edges.

## Remaining limitations and blockers

- Active schema is still version 19, while the repaired application paths require the 020/021 objects; application deployment and migrations must be coordinated.
- No official EVSU Ormoc BSIT 2025–2026 records were imported.
- Authenticated browser testing against the isolated database was not completed.
- Full UI-driven approval, accounting-rate, payment, notification, report, and PAOS workflow testing remains incomplete.
- Curriculum version and effective academic-year strings are stored but not format-enforced.
- CACR, Fourth Year Standing, co-requisites, multiple prerequisite condition groups, and unknown prerequisite conditions remain assessment items, not implemented progression enforcement.
- OCR behavior, declared-grade compatibility, historical petition display in every role page, and all report variants were not comprehensively rerun in this phase.

## Final verdict

**NO-GO for active migration today.** The backup and isolated migration evidence are sufficient to prepare a controlled deployment, but the active database should remain at version 19 until an authorized maintenance window is scheduled, the application release is deployed with migrations 020 and 021, and the remaining authenticated browser and complete workflow regression checks are completed against an isolated configuration first.
