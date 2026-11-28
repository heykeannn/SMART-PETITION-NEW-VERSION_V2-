# Phase 5.3.2 A — isolated BSIT curriculum import testing

Date: 2026-11-28. Scope: EVSU Ormoc BSIT Revised Curriculum S.Y. 2025–2026 only. **Active database `evsu_petition_system` was not migrated or imported into.** No official CSV content was changed.

## Verdict

**Isolated import: PASS after targeted repairs. Active import: NO-GO.** The active database is still schema version 19, with zero curriculum records. It requires separately authorized, backed-up deployment and verification of migrations 020, 021, and the new 022 capacity migration, followed by an institutional review of unverified and special prerequisite conditions. This test does not authorize active deployment.

## Isolation and protection

- Primary fresh test database: `evsu_test_phase_5_2_3_20261128_025318`; confirmed by `SELECT DATABASE()` before application writes. It was restored from the pre-existing backup at `C:\xampp\evsu_backups\evsu_petition_system_phase_5_2_4_20261128_013702.sql` (127,714 bytes), outside the web root. Read-only inspection found no executable `CREATE DATABASE` or `USE` statement. Restore succeeded; then migration 020, migration 021, and migration 022 were applied **only** to this test database. Its maximum recorded schema version is 22.
- An earlier disposable test database, `evsu_test_phase_5_2_3_20261128_025012`, has migrations 020/021 and retains the first import demonstrating the version-truncation defect. It was not used for final pass counts. The corrected parser now reports 52 validation errors for the official CSV against its old `VARCHAR(50)` version column, preventing repeat silent truncation there.
- The isolated application ran on `localhost:8094` and `127.0.0.1:8094` with a process-local `DB_DATABASE` override and non-public session storage; the active application's configuration file was not changed. Synthetic Super Admin and student accounts, a test academic term, enrollment, and offerings were created in the primary test database only. No test account or offering was written to the active database.
- Final read-only active check: schema version 19, 0 curriculums, 56 subjects, 7 petitions, 3 payments, 1 PAOS document. Primary test: version 22, 1 curriculum, 80 global subjects (24 new codes), 7 petitions, 3 payments, 1 PAOS document.

## Authenticated browser import

An isolated Super Admin authenticated, opened Curriculum & Prerequisites, uploaded the **unchanged** `assets/database/curriculum/BSIT_CURRICULUM_2025_2026.csv` through the existing page, obtained a 52-row preview with no validation errors, clicked **Confirm Import**, then reloaded the curriculum and subject views. The application reported `Created curriculums: 1, mapped subjects: 52, skipped: 0`. The page displayed the complete 51-character version `Revised SY 2025-2026 / BR 64 s.2018 / CMO 25 s.2015`, 52 subjects, and 29 prerequisites. The Curriculum Subjects view displayed all 52 mappings, including revised IT 353 as **Systems Integration and Architecture** and Summer IT 303A as reference-only.

The exact CSV was uploaded, previewed, and confirmed again after the importer repair. The application reported `Created curriculums: 0, mapped subjects: 0, skipped: 0`. This repeat repaired missing BSIT program links without creating duplicate curriculum mappings.

| Database check after final repeat import | Result |
|---|---:|
| BSIT curriculums | 1 |
| Curriculum subject mappings | 52 |
| Curriculum-specific definitions | 52 |
| Sum of curriculum-specific academic units | 155.0 |
| Direct prerequisite relationships | 29 |
| Targets with listed prerequisite codes | 26 |
| `UNVERIFIED` mappings | 26 |
| Year 1–3, regular-semester mappings within petition scope | 47 |
| Summer/Fourth Year reference-only mappings | 5 |
| Duplicate curriculum mappings | 0 |
| Invalid prerequisite references, self-edges, cycles | 0 |
| Imported mappings missing a BSIT `subject_programs` link | 0 |

IT 123 has IT 133 as its direct prerequisite. IT 263 has both IT 143 and IT 233. The 29 edges resolve within the single BSIT curriculum. No fake subject was created for CACR or Fourth Year Standing: IT 303A and IT 426 remain `UNVERIFIED`, with those conditions retained in `prerequisite_source_reference`.

## Subject identity and historical integrity

Existing global IDs and titles for reused codes remained intact. The imported curriculum definitions resolve separately:

| Code | Stable global title | Imported BSIT title |
|---|---|---|
| IT 113 | Introduction to Computing | Information Technology Fundamentals |
| IT 143 | Discrete Mathematics | Computer Programming 2 |
| IT 163 | Computer Programming 2 | Statistics and Probability |
| IT 263 | Integrative Programming and Technologies 1 | Event-Driven Programming |
| IT 353 | Data Mining and Analytics | Systems Integration and Architecture |

Read-only row-content comparisons between active and test databases matched for the original 56 subject rows, all payments, PAOS documents and versions, group assessments, and fee assessments. All 12 schema-19 columns of the 7 historical petition rows also matched; raw `SELECT *` is intentionally not comparable because the test schema adds curriculum identity columns. Historical petitions retain null curriculum identity references. The import did not change historical payment, assessment, or PAOS records. This was database-content verification, not a rerun of historical petition or payment browser workflows.

## Student and browser functional results

Using a synthetic BSIT student in the isolated database, the Student Settings page displayed the imported curriculum and allowed First/Second Year and 1st/2nd Semester target selections; it did not offer Summer or Fourth Year as a petition target. Settings saved successfully. The Super Admin Academic Setup page was used to create and activate a synthetic 2026–2027 2nd Semester term, set petitionable/non-regular offering flags, and verify the student's term enrollment. These offerings are test availability records, distinct from the 52 curriculum mappings.

With First Year / 2nd Semester selected, the authenticated student dashboard displayed **IT 123 — Human Computer Interaction**, 3.0 units, and `IT 133 — Computer Programming 1` with `Verified: Prerequisites Present`. The Apply for Petition page listed IT 123 in its subject selector after choosing the active term. With Second Year / 2nd Semester selected, the dashboard displayed **IT 263 — Event-Driven Programming**, 3.0 units, and both `IT 143 — Computer Programming 2` and `IT 233 — Object Oriented Programming`. A synthetic offering for GEN ED 005 displayed `Prerequisite Information Not Yet Verified`, rather than claiming no prerequisites. No Summer or Fourth Year mapping appeared in these student views. The browser retained the existing EVSU page styling and navigation.

Database/service verification found IT 123 and IT 263 each have 3.0 units, 2.0 lecture hours, and 3.0 laboratory hours. **The student dashboard and Apply page do not display lecture/laboratory hours**, so their student-visible rendering is untested and remains a UI limitation; the values were verified in `curriculum_subject_definitions` and the curriculum target query. The test did not submit a petition or grade evidence, and it did not test the new academic grade-eligibility engine (not implemented).

An authenticated student navigating to the Super Admin importer received HTTP 403. The browser console reported the expected forbidden resource, not an application error.

## Import safety tests

The repeat import above demonstrated idempotent mapping persistence and no duplicate mapping. A target-guarded CLI probe using the **application parser and commit functions**, with temporary synthetic CSV content (not an edit of the official file), produced:

| Test | Result |
|---|---|
| Official CSV parse on corrected schema 22 | 52 rows, 0 errors |
| Duplicate mapping in one CSV | Detected in preview |
| Invalid verification status | Detected in preview |
| Missing required columns/header | Rejected |
| Invalid prerequisite code during commit | Rejected with same-curriculum error |
| Transaction rollback after invalid reference | Counts and SHA-256 row-content digest unchanged for curriculums, subjects, program links, mappings, definitions, edges, and audit logs; transaction closed |
| Unauthorized importer page access | HTTP 403 in student browser |
| Official CSV parse on 50-character schema 21 | 52 version-limit errors; no write in this check |

The rollback test called the same `import_curriculum_commit()` used by the browser, but injected an invalid prerequisite into an in-memory copy of the parsed rows. It did not change the official CSV. Browser-level preview of a malformed CSV, and deliberate failure through the browser confirmation form, were not separately exercised; the parser and commit paths were exercised directly in the isolated database.

## Confirmed issues and repairs

1. `superadmin/curriculum_management.php` called undefined `subjects_all()`, causing a fatal page load; the PHP server logged an `Error code=0`, and direct probing confirmed `Call to undefined function subjects_all()`. Added the existing active-subject catalog helper in `app/curriculum_management.php`. Authenticated page load, upload, preview, confirm, and reload then succeeded.
2. The official curriculum version is 51 characters while migration 019 defined `curriculums.curriculum_version VARCHAR(50)`. The initial isolated import under schema 21 silently truncated the final character because MariaDB was not running in strict mode. Added parser-side column-capacity validation and migration `assets/database/migrations/022_bsit_curriculum_version_capacity.sql` to widen the field to `VARCHAR(100)`. The corrected isolated import preserved the full version; old-schema preview now blocks it. **Migration 022 has not been applied to the active database.**
3. The identity importer created 24 new global subject codes but did not add their `subject_programs` links. Student availability joins that table, so those subjects were invisible despite imported mappings and test offerings. Added idempotent program-link insertion inside the import transaction in `app/curriculum_management.php`. Repeat browser import reduced missing links from 24 to 0, without adding mappings or changing historical subject IDs. GEN ED 005 became student-visible with its unverified notice.
4. The existing Academic Setup action handler removed underscores from the `section` redirect parameter, sending a successful action to `academicsetup` rather than `academic_setup`. Allowed underscores in the sanitized section value in `superadmin/management_action.php`. This was found while configuring isolated offerings. The repaired redirect itself was source-inspected and PHP-linted but **not retested in the browser after the code edit**.

## Files created or modified during this phase

- Modified: `app/curriculum_management.php` (subject catalog helper, version-capacity check, idempotent program links).
- Modified: `superadmin/management_action.php` (Academic Setup redirect compatibility).
- Created: `assets/database/migrations/022_bsit_curriculum_version_capacity.sql`.
- Created: `tools/test_bsit_import_safety.php` (isolated-target-only regression probe).
- Created: this report.
- Removed: temporary `_phase53_probe.php` debugging file; no user data was removed.

`php -l` passed for both modified PHP application files and the new test probe. Existing unrelated uncommitted files were preserved.

## Remaining limitations and next decision

- The 26 `UNVERIFIED` entries, including CACR and Fourth Year Standing, are **not** verified no-prerequisite cases. The current application displays this uncertainty; it does not enforce these special conditions or full academic progression.
- Multiple listed codes are stored as direct relationships. Institutional confirmation of whether they mean AND/OR, co-requisites, or other condition groups is still required before automatic eligibility enforcement.
- Student-facing lecture/laboratory hours are stored and queryable but not shown in the tested dashboard/Apply UI.
- The active deployment mechanism previously prepared for 020/021 must be reviewed and extended or separately controlled for 022. Back up and validate the active database again immediately before any authorized migration window. No active import should occur until migrations 020 → 021 → 022 and their post-checks are explicitly authorized and completed.
- The synthetic test term overlapped another active test term; the application displayed its overlap warning. This did not affect the isolated subject-availability observations but would be unacceptable as an unchecked production timetable.
- Browser testing covered the specified import path and representative student filtering/prerequisite displays, not every one of the 52 subjects individually, petition submission, official grade eligibility, or downstream approval/payment workflows.

**Recommendation: NO-GO for active curriculum import now.** Isolated CSV import and representative student display pass after repairs; active schema and academic-policy prerequisites remain open.
