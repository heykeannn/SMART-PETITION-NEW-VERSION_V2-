# Student All Available Subjects — Implementation Report

Date: 2026-12-06 (Asia/Manila)  
Scope: student subject selection, exact offering resolution, Super Admin offering metadata, focused schema change, and isolated acceptance. Phase 10 and the pending payment package were not deployed.

## Executive summary

Students can open Apply for Petition without target academic preferences and browse current, program-authorized petition offerings across academic years and semesters. Each card represents one exact subject identity and term. The selected offering supplies the subject, year level where recorded, academic year, semester, and group identity. Existing target 5.0 OCR, configured prerequisite evidence, Department Head review, CSRF, enrollment verification, duplicate checks, and payment/PAOS code remain in place.

The active `evsu_petition_system` database received focused Migration 039 after a private backup and successful isolated rehearsal. Existing petition, group, assessment, payment, and PAOS rows were not changed. The separate Phase 9.2 payment candidate remains unpublished.

## Previous and revised workflow

Previously, the registration form offered target year/semester preferences, the subject query required enrollment in the offering's exact term, and the search picker hid multiple offerings of one identity as ambiguous. The UI also labeled preparation offerings with unfinished prerequisite configuration as available. Final petition persistence had a database foreign key requiring enrollment in the selected offering term.

Now, registration does not collect or persist target preferences. Apply loads Super Admin controlled offerings for the student's program when the student has any verified enrollment, the term and petition window are active, the subject/program are active, the offering accepts petitions and is not regular, and the existing preliminary prerequisite/requirement policy permits an application. Pending prerequisite completion remains eligible for the existing evidence upload flow; unfinished Super Admin configuration is excluded. The exact identity **and** semester resolve the selection. Final submission repeats those checks under database locks.

The Student Settings screen already contained no Target Year Level, Target Academic Year, or Target Semester fields. It continues to show actual current year level, profile data, and academic evidence. The dashboard now describes cross-year and cross-term browsing. No student profile or historical target columns were deleted.

## Approved UI and offering identity

The Apply page uses the approved heading, subtitle, searchable white cards, dynamic result count, bounded scroll list, EVSU maroon selected state, green Available indicator, selected summary, and a Continue to Grade Verification button disabled until one card is selected. Search covers code, description, year level, academic year, and semester. The server renders the list and its empty/error message; the existing upload component provides OCR progress and error states. Buttons are keyboard accessible with visible focus. Desktop and 390 px mobile screenshots were inspected without horizontal overflow.

The form retains hidden academic fields for compatibility with OCR, but these are only consistency claims. The server reloads the authoritative `(program_subject_identity_id, semester_id)` or legacy curriculum identity and term, checks program scope and offering availability, and rejects mismatches. The same identity and term determine the petition group. Multiple terms of one subject remain separate cards. The stored `semesters` row supplies academic year and semester; Migration 039 adds `year_level` to the existing offering table. Unambiguous curriculum placements were backfilled. Where no reviewed year level exists, cards say **Year level pending**; no student target value or guessed year is substituted.

## Super Admin integration and historical protection

The existing Subject Management modal now edits offering year level and exact subject code/description. A changed code/description requires a cited source and Super Admin confirmation. Identity edits are blocked once petition groups, petitions, or student academic records reference that identity. Offering year edits are blocked once a group references that exact identity and term. To change an offering's academic year or semester, Super Admin selects or creates a different term offering; the prior term and its group remain intact. The existing availability and prerequisite controls remain the sole configuration source. Next student retrieval reflects safe edits, disables, and re-enables.

Migration 039 removed the old `petitions` to `student_term_enrollments(student_id,semester_id)` foreign key because it required enrollment in the selected offering's term. A verified enrollment in **some** term is still required by the listing query and rechecked with a locking read in final submission. No enrollment rows were created or changed to make cross-term applications work. The active database has 31 offering rows with unambiguous year-level backfill; 30 offering rows remain without a stored year level. Of those, three have historical groups and cannot be changed in place. An academic authority must decide whether to create successor offerings or preserve those historical year-level labels as pending.

The active database backup is private at `/home/kean/.local/share/evsu/all_available_subjects_20261206/active-pre-migration.sql` with its `.sha256` file. Byte-for-byte comparison of `petitions`, `petition_groups`, `fee_assessments`, `payments`, and `paos_documents` dumps before and after Migration 039 passed. In the isolated synthetic clone, all 13 pre-existing petitions, 13 groups, four assessments, four payments, and two PAOS document rows remained identical after mutation tests. Existing stored PAOS hashes were unchanged; historical PDFs were not regenerated.

## OCR, prerequisites, and backend checks

The accepted target and prerequisite OCR modules, upload formats, evidence ownership, file checks, and preliminary grade policies were not changed. A target grade of 5.0/5.00 remains required. The prerequisite rule accepts 1.0–3.0, rejects failed/incomplete records, and only displays prerequisite uploaders for configured prerequisites after target OCR. The final save rechecks the selected identity, term, current availability, verified enrollment, configured prerequisite graph, evidence receipts, duplicate petition, and open group. A disabled offering and manipulated identity received HTTP 422 in authenticated browser checks.

## Exact project files modified

- `app/academic_evidence.php`, `app/apply_petition.php`, `app/curriculum_management.php`, `app/petitions.php`, `app/register_student.php`, `app/standalone_subject_prerequisites.php`, `app/student_account_view.php`, `app/student_auth.php`
- `student/student_apply.php`, `student/student_dashboard.php`, `student/student_register.php`
- `superadmin/subject_prerequisite_management.php`, `superadmin/components/subject_management_modal.php`
- `assets/js/student_apply.js`, `assets/js/subject_prerequisite_management.js`, `assets/css/student_apply.css`
- `assets/database/migrations/039_all_available_petition_offerings.sql`
- This report

No other application, payment, approval, OCR, or PAOS source was changed for this revision.

## Actual acceptance results

| Area | Result | Evidence and limits |
|---|---|---|
| Existing student access with null target fields; target preference rollback comparison | **PASS** | Authenticated browser; isolated transaction showed identical offering identities and terms after setting legacy target preferences. |
| New student registration without targets, login, Settings, Apply access | **PASS** | Isolated synthetic registration and authenticated browser. Without verified enrollment, Apply correctly shows an empty state and does not accept a petition. |
| Four year levels, code/title/year/semester search, count, one-card selection, disabled Continue, responsive layout | **PASS** | 23 main browser checks, eight year-level checks, desktop/mobile screenshots. Year levels were configured through authenticated synthetic Super Admin actions. |
| Distinct offerings across academic years/semesters | **PASS** | Same exact subject appeared as two separate term cards. The student selected the 2022–2023 term while enrolled only in 2024–2025. |
| Target 5.0 OCR, no-prerequisite submission, exact term/group persistence | **PASS** | Eight cross-term browser checks; synthetic petition 39 was saved in group 45, identity 81, term 13. No term-13 enrollment row was created. |
| Super Admin year/description edit, disable/re-enable, stale request, manipulated identity | **PASS** | Main authenticated browser checks. Stale status and manipulated identity requests returned 422. |
| Historical identity/year edit protection; historical rows | **PASS** | Two authenticated browser rejections; active dumps matched before/after; isolated row comparison passed. |
| Duplicate application guard | **PASS** | Isolated server resolver returned an existing-active-petition blocker for the exact selected identity and term. |
| Target/prerequisite grade rule boundaries | **PASS** | 13 focused preliminary grade cases, including 5.0 target and prerequisite 1.0–3.0. |
| Disabled/unavailable catalog rows and unconfigured prerequisites | **PASS** | Active read-only query excluded three disabled/unavailable rows; only six of 58 active program offering candidates passed the existing preliminary prerequisite policy. |
| Syntax and task diff whitespace | **PASS** | All changed PHP files, both changed JavaScript files, and focused `git diff --check`. |
| Existing full registration test suite | **FAIL** | 34 checks passed, then its unrelated fixture assumption that disabling the EVSU-only flag permits personal email domains failed under the configured `STUDENT_EMAIL_DOMAINS=example.test` policy. The focused new-student test passed. |
| Full prerequisite evidence browser resubmission, failed prerequisite browser case, Department Head review, Accounting/Cashier/PAOS end-to-end | **BLOCKED / not executed** | Existing OCR/prerequisite/payment logic was preserved; these workflow mutations were not rerun in this focused revision. Do not count historical runs as new passes. |
| Separate archived flag, cross-program fixture, stale **final** submission, actual loading state timing, 48-item full matrix | **BLOCKED / not executed** | The schema has `subjects.is_active` but no separate archive flag. Program predicates and final submission rechecks were source-reviewed; these distinct browser cases were not executed. The list is server-rendered, so no asynchronous subject-fetch spinner is used. |

Private sanitized synthetic browser evidence: `/home/kean/.local/share/evsu/all_available_subjects_20261206/` (`student-desktop.png`, `student-mobile.png`, `cross-term-ready.png`, `cross-term-submitted.png`, `new-student-empty.png`, and JSON results). These contain only synthetic identities. The active institutional database was not used for mutation tests.

## Phase 9.2 candidate, payment, PAOS, and demonstration compatibility

The accepted private Phase 9.2 patch contains a separate change to `app/petitions.php` for the Group Payment Certification Accounting gate. A private integration overlay at `/home/kean/.local/share/evsu/phase3_staging/phase9_2-release-20261206/integration-student-all-subjects/` contains the 17 revised application/migration files, including a merged `app/petitions.php` retaining that gate. Its `MANIFEST.sha256` verified all 17 files, the original accepted candidate patch checksum still verifies, and the merged PHP file passed syntax validation. The original accepted patch and 138 synthetic results remain untouched. The pending Phase 9.2 migrations 036–038 were not applied to the active database; the candidate's full 138-assertion suite was not rerun against this overlay. The separate presentation environment was not changed or retested.

Active and isolated historical financial/PAOS rows were unchanged. No assessment, payment, Group Payment Certification, executive demonstration, or PAOS generation path was modified or freshly exercised. The active database now reports schema version 39; the historical Phase 9.2 report's schema-35 baseline describes its original acceptance snapshot, not the current active schema.

## Remaining limitations

The 30 offering rows without an authoritative year level need Super Admin review; three have historical groups and require successor-offering or historical-snapshot policy before a year label can be assigned safely. In the active database, only six offerings currently meet the existing prerequisite configuration and requirement policy, so the interface cannot show every year level until Super Admin completes valid configuration. New students without verified enrollment can browse the Apply page but cannot petition until enrollment verification. A separate full downstream workflow and Phase 9.2 overlay rerun remain outstanding; no unexecuted case is claimed as passed.
