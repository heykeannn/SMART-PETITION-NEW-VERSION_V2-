# Phase 5.1 — Student Academic Foundation Completion

**Result: PARTIAL — Migration 024 is validated on a disposable clone; production activation remains blocked.**

**Production state:** No production migration, feature activation, student/curriculum assignment, or BSIT curriculum update was performed. The existing BSIT curriculum remains inactive. Migration 023 was not rerun.

## 1. Existing architecture and schema findings

The existing petition path was retained:

1. Student academic preferences are read from student_academic_profiles.
2. student_petition_profile() resolves the authenticated student, program, active curriculum, and target curriculum period from database state.
3. student_curriculum_petition_subjects() joins curriculum mappings with program applicability, an active petition offering, verified enrollment in the actual academic term, and the petition window.
4. The petition POST rechecks these server-side candidates before saving.

Curriculum subject mappings already support First Semester, Second Semester, Summer, and Midyear. Before this work, the student target period and semesters.semester supported only First/Second (and Summer for actual terms), and the candidate query also required it to equal the actual petition term. The student profile had no admission cohort or verified curriculum assignment. students.year_level remained editable and could not establish official standing.

The isolated schema-v23 fixture contained 3 students, 7 petitions, 5 petition groups, 80 subjects, 1 curriculum, 52 curriculum mappings, 29 prerequisite mappings, 1 academic profile, 0 subject records, 13 term enrollments, 0 academic proofs, 1 document import, 2 extracted requirements, and 2 academic notes.

## 2. Implemented academic-foundation changes

### Migration proposal

[Migration 024](../assets/database/migrations/024_student_academic_foundation.sql) is additive and contains no record deletion, replacement, or backfill. It:

- Adds admission year, curriculum-assignment review state/source/verifier/time, and Fourth Year Standing review/evidence/verifier/time fields to student_academic_profiles.
- Defaults existing profiles to UNVERIFIED; does not infer admission cohort or standing from current year level.
- Adds curriculum_applicable_cohorts, uniquely keyed by curriculum and admission academic year, with explicit program identity, review status, source, verifier, and timestamp.
- Adds a composite curriculum/program foreign key so a cohort mapping cannot claim a different program from its curriculum.
- Extends target curriculum period and actual semester enums with Summer and Midyear.
- Adds the composite curriculum/program key needed for the cohort foreign key and records schema version 24.

The migration is **not applied to the active database**. It is the production migration authorization gate.

### Curriculum cohort and assignment handling

[app/curriculum_management.php](../app/curriculum_management.php) now provides transactional, audited cohort review and student curriculum-assignment review operations. They require an employee account whose role is explicitly listed in ACADEMIC_FOUNDATION_VERIFIER_ROLES; an unset or empty allowlist denies review. Assignment requires a verified curriculum/program/admission-year mapping and records the source, employee, and time.

Student Settings and registration no longer accept a student-selected curriculum when the new foundation is available. Curriculum selection is shown as a read-only assignment. The student may set the target curriculum year/period preference, but the authorized academic assignment is separate. Eligibility requires the exact curriculum, program, and verified admission-year mapping to agree. It does not infer the cohort from students.year_level or curriculum effective year.

The applicable-cohort verification and student-assignment operations are service functions only. No staff-facing review screen was added because no university-approved verifier role was established. Configure the approved role allowlist and add the authorized academic office workflow before production use.

### Fourth Year Standing

The eligibility handler now reads the separate verified standing status, decision, and linked proof. It requires the proof to belong to the student and have verification_status=verified; it does not read the editable year-level field. Both an affirmative decision and a negative/pending decision are handled distinctly, and review changes are audited transactionally.

The university’s exact Fourth Year Standing criteria and authorized verifier role remain unconfirmed. The handler stores the authorized reviewer’s explicit decision; it does not define those criteria. The existing curriculum activation gate continues to block Fourth Year Standing as unsupported until the policy and reviewer workflow are approved and validated. CACR and ordinary prerequisite logic were reused without changing their policy interpretation.

### Summer and Midyear

Student registration/settings accept curriculum years First through Fourth and periods First Semester, Second Semester, Summer, and Midyear after Migration 024. The petition candidate query now compares the saved target with curriculum_subjects.curriculum_semester, while the active petition term comes independently from an actual subject offering. Enrollment must be verified for that actual term and the term’s petition window must be open. Thus a Summer curriculum mapping may be petitioned in an offered Midyear term; the curriculum period is not conflated with the petition period.

Higher-year students can select an earlier curriculum year as their target when their verified curriculum assignment and academic requirements allow it. This does not grant standing or relax prerequisites.

## 3. Activation and safety gates

- A curriculum cannot be considered applicable without Migration 024, a verified cohort mapping, and a matching verified student assignment.
- Imported curricula continue to require their existing document, requisite, note, subject, prerequisite, and special-requirement checks.
- An unresolved prerequisite, unsupported special rule, invalid program/cohort mapping, or missing schema capability keeps the curriculum unavailable.
- Fourth Year Standing remains an activation blocker pending university policy and authorized review.
- No curriculum is automatically activated, and no student is automatically reassigned.
- Registration and settings cannot self-assign a curriculum after the foundation schema is installed.

## 4. Migration validation and record preservation

Migration 024 was applied to two fresh disposable clones of schema 23 using the local XAMPP MariaDB server (one for runtime testing and one for before/after preservation verification). Both clones reported schema versions **23 and 24**; the cohort table had the expected unique/program indexes and two foreign-key constraints; the profile and semester columns included the new review fields and Summer/Midyear enum values. academic_foundation_schema_ready() returned true against the runtime clone.

Protected record counts before → after migration were identical:

| Records | Before | After |
|---|---:|---:|
| Students | 3 | 3 |
| Petitions | 7 | 7 |
| Petition groups | 5 | 5 |
| Subjects | 80 | 80 |
| Curricula | 1 | 1 |
| Curriculum subjects | 52 | 52 |
| Prerequisite mappings | 29 | 29 |
| Student academic profiles | 1 | 1 |
| Student subject records | 0 | 0 |
| Student term enrollments | 13 | 13 |
| Academic proofs | 0 | 0 |
| Document imports | 1 | 1 |
| Extracted requirements | 2 | 2 |
| Academic notes | 2 | 2 |

The migration added no student, petition, subject, or curriculum rows and did not change existing academic evidence.

## 5. Isolated runtime tests

Tests used /opt/lampp/bin/php against disposable XAMPP MariaDB clones only. Test fixtures were enclosed in transactions and rolled back.

**Passed on the schema-v24 clone:**

- Migration capability detection and unverified defaults.
- Missing cohort blocks applicability; verified cohort and assignment permit the exact matching curriculum.
- Two curriculum versions for one program remain separate; assigning one does not select the other.
- Program/curriculum mismatch is rejected.
- Activation remains blocked without cohort mapping and for unsupported Fourth Year Standing.
- Verified standing with a verified student-owned proof satisfies the handler; unverified standing does not.
- Changing editable year level does not substitute for verified standing.
- Summer curriculum target and actual Midyear petition term are treated independently.
- A Fourth Year student can target an earlier curriculum year.
- Student Settings accepts a Fourth Year/Summer target period, and cohort, assignment, and standing review actions produce audit records.
- A forged/unmatched term, missing enrollment, or closed petition window yields no eligible petition subject.
- Unauthenticated direct cohort review is rejected.
- Protected student, petition, group, subject, curriculum, prerequisite, and audit-log counts match after rollback.

**Regression suite passed on a fresh schema-v23 clone:**

- CACR complete and missing/INC cases.
- Ordinary prerequisite passed, failed, INC, missing, and pending evidence cases.
- Editable year-level tampering, inactive curriculum, imported review gates, program mismatch, and direct eligibility checks.
- The new schema-missing gate fails curriculum applicability closed until Migration 024 is installed.

PHP syntax checks passed with XAMPP PHP for the modified application files and both test scripts. The schema-v23 CACR/prerequisite regression harness and schema-v24 foundation harness both completed successfully.

These are isolated runtime tests, not a browser test. The authorized verifier’s real role and the student proof-submission/review screen are not available in this project configuration, so no production reviewer workflow was represented as approved.

## 6. Remaining blockers and migration/activation procedure

Production BSIT activation is **not ready**. Required before a separate production migration request:

1. University/Registrar approval of admission-cohort source rules and the exact Fourth Year Standing criteria.
2. Identification of authorized academic verifier roles and configuration of ACADEMIC_FOUNDATION_VERIFIER_ROLES.
3. A staff-facing cohort/standing review UI with CSRF protection and appropriate access control; a student academic-proof submission and review workflow.
4. Academic office review of curriculum-to-cohort applicability mappings. The effective year must not be treated as an admission cohort without source evidence.
5. Reopen BSIT curriculum ID 1 through Review & Correct, resolve its existing ambiguous prerequisite records and special rules against the official source, and retain it inactive until all existing activation checks pass.
6. Update the schema snapshot/release package if the deployment process requires current_schema.sql to mirror numbered migrations.

When authorized separately, take and verify a fresh active-database backup, apply Migration 024 once, check version 24 and all schema capabilities, verify record counts, configure only the approved academic reviewer role, and run the isolated and production read-only checks. Then complete the policy-backed cohort and evidence review in the authorized staff interface. Activate BSIT only after the imported curriculum’s academic review and prerequisite checks pass. Do not automatically assign the curriculum to existing students.

No production migration or BSIT activation was performed as part of Phase 5.1.
