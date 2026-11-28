# Phase 3: Curriculum and Prerequisite Management

## 1. Summary

Phase 3 implements a functional Super Admin Curriculum and Prerequisite Management module on top of Migration 019. The module reuses the existing layout, authentication, CSRF, audit logging, program and subject catalogs, and standard UI conventions. It does not modify petition approval, accounting, payment, PAOS, notification, or student workflows.

## 2. Created and Modified Files

Created/modified:

- `app/curriculum_management.php` - curriculum, subject mapping, prerequisite, dependency viewer, import, and scope-label helpers.
- `superadmin/curriculum_management.php` - four-section Super Admin UI (Curriculums, Curriculum Subjects, Prerequisites, Import).
- `assets/templates/curriculum_import_template.csv` - downloadable CSV template.
- `docs/PHASE_3_CURRICULUM_PREREQUISITE_MANAGEMENT.md` - this report.

Navigation was already present through `superadmin/admin.php` and `assets/js/nextpage.js` (`adminCurriculum()`).

## 3. Database Integration

Active database: `evsu_petition_system`; schema version 19 is recorded. Tables used:

- `curriculums`
- `curriculum_subjects`
- `subject_prerequisites`
- `programs`
- `subjects`
- `student_subject_records` (used to guard curriculum-subject removal)

No tables were recreated or altered. No migrations were executed during this phase.

## 4. Reused Components

- `app/bootstrap.php`: session, CSRF auto-validation, flash/message helpers.
- `app/page.php`: role guard and display name.
- `app/auth.php`: `require_role('superadmin')`, `audit()`.
- Existing EVSU Super Admin layout and sidebar navigation.
- Existing `programs` and `subjects` catalogs.
- Existing audit logging.

## 5. Functional Coverage

Implemented:

- Curriculum version create/edit/view/list, activate/deactivate, program/year filtering, duplicate prevention, subject/prerequisite counts.
- Curriculum subject mapping add/edit/remove, year/semester/classification, subject search and filters, safe removal checks.
- Petition scope labels: Within Petition Scope, Regular Enrollment Only, Outside Petition Scope.
- Prerequisite management: target selection, multiple prerequisites, save/replace, existing relationship listing, dependency viewer.
- Server-side validation: self-reference, duplicates, circular dependencies, curriculum membership, invalid identifiers.
- CSV import: upload, size restriction, validation, preview, error display, confirmation, transactional commit, summary.
- CSV template download.

## 6. UI Summary

The module uses the existing fixed sidebar/header, maroon scheme, tables, forms, badges, and links. It provides empty states through normal table rendering and validation messages through `messages()`. Asynchronous loading indicators are not implemented; operations use standard form posts.

## 7. CSV Import Template

Template path: `assets/templates/curriculum_import_template.csv`

Header:

`program_code,curriculum_name,effective_academic_year,subject_code,curriculum_year_level,curriculum_semester,classification,prerequisite_subject_codes,prerequisite_verification_status`

The final column is accepted for documentation/preview compatibility but is not persisted because `subject_prerequisites` has no verification-status column.

## 8. Security Validation

- Super Admin role guard via `require_role`.
- CSRF auto-check on every POST.
- Prepared statements through `query()`.
- Output escaping through `e()`.
- CSV upload size limit of 2 MB and header validation.
- Transaction handling for prerequisite and import changes.
- Audit entries for curriculum, subject mapping, prerequisite, and import actions.

## 9. Known Limitations

- Prerequisite verification status (`Confirmed No Prerequisites` vs `Not Yet Verified`) cannot be persisted because the database schema has no status column for prerequisite verification. The UI reports `Prerequisites Configured` or `No prerequisite relationships recorded` only.
- Curriculum deletion is intentionally not provided.
- Subject dependency viewer computes indirect prerequisites in application code; very deep graphs may require optimization.
- No automated tests were added for this phase.
- Official curriculum data has not been entered; the active database contains no fabricated curriculum records.

## 10. Testing Results

- PHP syntax checks passed for `app/curriculum_management.php` and `superadmin/curriculum_management.php`.
- Database table presence and schema version 19 verified in `evsu_petition_system`.
- Full functional browser testing was not executed in this environment.

## 11. Regression Assessment

No existing petition, approval, accounting, payment, PAOS, notification, or audit workflow files were modified. The new module is isolated to Super Admin curriculum management and its helper file.

## 12. Required Official Curriculum Information

Still required from the university:

- Official curriculum versions by program.
- Official subject lists by year level and semester.
- Official prerequisite relationships.
- Passing-grade and progression policies.
- Campus/program scope definitions.

## 13. Readiness for Phase 4

The curriculum and prerequisite management foundation is ready for Phase 4 (Student Registration and Settings), subject to the documented limitations. Phase 4 should consume `curriculums`, `curriculum_subjects`, and `subject_prerequisites` without modifying existing petition workflows.