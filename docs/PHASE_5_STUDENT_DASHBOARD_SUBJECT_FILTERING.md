# Phase 5: Student Dashboard and Curriculum-Based Subject Filtering

## Implementation status

Phase 5 is implemented in the student dashboard and new petition subject-selection path. Existing declared-grade collection, document upload, petition grouping, approvals, accounting, payments, PAOS, notifications, and historical petition queries were preserved.

## Changed files

- `app/curriculum_management.php` — added database-authoritative student profile resolution, reusable curriculum petition subject filtering, secure subject/term eligibility validation, and prerequisite display state handling.
- `app/petitions.php` — routed `available_offerings()` and `save_petition()` through the shared curriculum filter. Manipulated subject, term, curriculum, and program values are rejected by server-side re-resolution.
- `app/apply_petition.php` — added explicit incomplete-profile and no-match empty-state messages.
- `student/student_dashboard.php` — added the academic profile summary, settings link, available-subject table, curriculum placement, units, and prerequisite information.
- `student/student_apply.php` — displays the saved target as read-only context and uses the filtered subject list while retaining the manual declared-grade step.
- `assets/css/student_dashboard.css` and `assets/css/student_apply.css` — added compact responsive styling for the new summary, table, badges, and notices.

The existing `assets/database/migrations/019_academic_curriculum_prerequisite_foundation.sql` supplies the normalized curriculum, mapping, prerequisite, student profile, academic record, and proof tables. It is additive and does not delete or rewrite official curriculum or historical petition data.

## Query and relationship details

The subject query joins:

`student_academic_profiles → curriculums → curriculum_subjects → subjects → subject_programs → subject_offerings → semesters → student_term_enrollments`

It requires an active curriculum and subject, the authenticated student's program, the saved curriculum, saved target year and semester, year levels 1–3, first/second curriculum semester, a petition-accepting non-regular offering, an active petition window, and verified enrollment. The semester row remains the actual academic period used by the petition record; it is not compared to the curriculum target semester.

Prerequisites are loaded in the same subject query using an aggregate subquery, avoiding a per-subject dashboard query. Configured relationships show `Prerequisites Required`; an empty mapping shows `Prerequisite Information Not Yet Verified`, because an empty mapping is not treated as proof of no prerequisites.

## Security validation

- Profile, program, curriculum, target year, and target semester are read from the database using the authenticated student's `student_id`.
- `save_petition()` rechecks eligibility immediately before insertion; hidden fields and altered identifiers cannot broaden the subject list.
- Curriculum scope excludes Fourth Year, Midyear, and Summer from new petition subject selection.
- Existing CSRF, prepared statements, authorization, upload validation, and output escaping remain in use.
- Existing petitions and historical records are not re-filtered by current preferences.

## Verification performed

PHP syntax checks passed for:

- `app/curriculum_management.php`
- `app/petitions.php`
- `app/apply_petition.php`
- `student/student_dashboard.php`
- `student/student_apply.php`

Static review confirms the dashboard and application use the same `available_offerings()` resolver and that the submission path calls `student_petition_subject_is_eligible()`.

## Not yet integration-tested

The active database was not modified and no fabricated curriculum data was inserted. Database-backed scenarios require an isolated test database populated with approved curriculum mappings and offerings. The following remain pending integration verification: cross-program isolation, curriculum-version selection, preference-change refresh, active-term versus curriculum-semester behavior, prerequisite rendering with multiple mappings, and rejection of manipulated identifiers.

## Remaining limitations and Phase 6 readiness

- Campus restrictions are not applied because the current schema has no verified campus relationship for programs or curricula.
- Prerequisite completion and academic proof verification are intentionally not enforced in Phase 5.
- The existing manual declared-grade and OCR workflow remains by design.
- The migration must be reviewed and applied to the target database before the new pages can query the academic foundation tables.

The implementation is ready for Phase 6 planning, but Phase 6 should begin only after applying migration 019 to an isolated test database and completing the integration scenarios above.
