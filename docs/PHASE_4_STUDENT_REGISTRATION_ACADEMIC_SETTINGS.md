# Phase 4: Student Registration and Academic Profile Settings

## Summary

Phase 4 extends student registration and student settings with curriculum-based academic profiles and target petition preferences, using Migration 019. Existing authentication, petition, approval, accounting, payment, and PAOS workflows remain unchanged.

## Modified Files

- `app/student_auth.php` - `complete_student_registration()` accepts curriculum/target fields and persists `student_academic_profiles` transactionally.
- `app/register_student.php` - parses/validates academic fields, supports subject preview, loads curriculums.
- `student/student_register.php` - academic fields and subject preview UI.
- `app/student_settings.php` - upserts academic profile and validates curriculum compatibility.
- `student/student_settings.php` - loads academic profile, curriculums, preview.
- `app/student_account_view.php` - academic information section and preview.
- `app/curriculum_management.php` - helper functions for curriculum retrieval and target subject preview.

## Security and Validation

- Program, curriculum, target year (1-3), and target semester (1st/2nd) validated server-side.
- Curriculum must be active and belong to the student's program.
- CSRF and role guards reused.
- Transaction rollback on registration failure.

## Limitations

- Campus relationships are not modeled in the current schema; campus-dependent filtering is not implemented.
- Prerequisite verification status cannot be persisted due to schema limitations; preview labels recorded relationships as configured.
- No official curriculum data exists in the active database, so new registrations cannot complete academic profile selection until curriculums are configured.
- Existing-student academic profile setup notice is handled through settings; dashboard notice was not added due to file-edit constraints.
- Full browser/functional testing was not executed.

## Testing

- PHP syntax checks passed for all modified PHP files.
- Database integration uses existing Migration 019 tables.

## Readiness for Phase 5

Academic profile and target preference persistence is available for future subject filtering. Phase 5 can consume `student_academic_profiles`, `curriculums`, `curriculum_subjects`, and `subject_prerequisites`.