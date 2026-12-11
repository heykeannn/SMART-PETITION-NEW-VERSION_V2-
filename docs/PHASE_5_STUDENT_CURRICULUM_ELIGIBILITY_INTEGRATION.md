# Phase 5 — Student Curriculum Eligibility Integration

**Result: PARTIAL IMPLEMENTATION — PRODUCTION BSIT ACTIVATION BLOCKED**  
**Scope:** isolated code and runtime work only. No active curriculum, student, petition, prerequisite mapping, or production schema was changed.

## 1. Confirmed architecture

Student curriculum preferences are stored in `student_academic_profiles`; the profile contains a curriculum ID and a user-selected target year and semester. A separate `students.year_level` field is editable by the student. It is not acceptable as evidence of registrar-verified standing.

The existing request chain is:

1. Student Settings validates the selected active curriculum against the student's program.
2. `student_petition_profile()` resolves the student and curriculum from database records.
3. `student_curriculum_petition_subjects()` combines curriculum mappings with program membership, petition offerings, active terms, verified term enrollment, and petition-window dates.
4. `save_petition()` re-resolves the authenticated student's eligible subject/term before creating the petition and associated group. A forged subject ID does not bypass this server-side path.

The academic tables added in migration 019 include curriculum-specific subject records, `student_subject_records`, `academic_proofs`, and proof-to-record links. Grade records distinguish `passed`, `failed`, and `incomplete`, and have separate verification states. There is no active student proof upload and academic-record verification workflow in the application; the petition grade-slip upload is stored as petition evidence and does not verify prerequisite history.

## 2. Requirement classification findings

The DOCX fixture parses to 52 subjects, 155 units, nine term groupings, and 29 subject-code requisite references. It separately identifies CACR and Fourth Year Standing.

The active imported BSIT record currently has 52 `UNVERIFIED` requisite statuses, 50 `ambiguous` requirement rows, two special requirements, two academic notes, and zero stored prerequisite edges. Inspection of the importer showed why: blank cells and syntactically valid subject-code lists were both persisted as ambiguous rows when no reviewer confirmation had yet been supplied. They are pending review, but are not inherently ambiguous text.

New imports now preserve that distinction: blank cells remain pending absence review; valid subject-code lists remain pending relationship review; only unresolved text/logic is classified as ambiguous; special requirements and document notes remain separate. No requisite is automatically verified and no direct edge is written before review.

The existing production import's 50 historic rows were not rewritten. Reopen it through Review & Correct to adjudicate those existing rows against the source. Its current 29 references must be individually reviewed; none is treated as a prerequisite by this implementation until persisted as a reviewed relationship.

## 3. Implemented eligibility handlers

In [app/curriculum_management.php](../app/curriculum_management.php), the existing petition candidate path now:

- Rejects inactive curricula, program/curriculum mismatches, and imported curricula that fail the curriculum applicability gate.
- Requires the target's requisite status to be academically verified. `UNVERIFIED` and invalid status values fail closed.
- Requires each stored required prerequisite edge to have a student record for the same curriculum subject identity with both `completion_status='passed'` and `verification_status='verified'`.
- Treats verified failed records as failed, `incomplete` (including INC) as incomplete, pending/unverified records as pending, and absent records as missing evidence. A verified prior pass satisfies completion even if a later attempt failed.
- Blocks unresolved or unreviewed subject requirements.
- Returns a clear subject-level pending reason and missing evidence list for the student's saved target.

The petition POST continues to use the filtered server-side candidates in [app/petitions.php](../app/petitions.php). Frontend filtering is not the authorization check.

## 4. CACR and Fourth Year Standing

### CACR

For a reviewed special requirement containing CACR, the handler dynamically derives all required curriculum mappings from First Year through Third Year, Second Semester (required subjects, first and second semester). It requires verified passed academic records for every mapping. A missing record is reported as missing evidence; a failed, pending, or incomplete record does not count. It does not use current year level.

The source associates CACR with IT 303A in the imported BSIT fixture. This handler was positively tested in the isolated database with a full set of verified passes and negatively tested with an incomplete/missing course.

### Fourth Year Standing

The current schema has no registrar-verified standing field and no academic-standing evidence approval flow. The handler therefore returns pending for Fourth Year Standing and explicitly rejects `students.year_level` as evidence. This prevents an editable profile preference from authorizing IT 426.

The activation gate now recognizes CACR as supported, but continues to block Fourth Year Standing until the university-approved standing rule, evidence source, and authorized verification workflow are represented and tested. No standing policy was invented.

## 5. Student curriculum integration

Student Settings continues to use the existing program-filtered active curriculum list. The displayed curriculum option now includes its version and effective school year. Apply for Petition displays curriculum version/effective year and reports subject-specific pending review reasons and missing academic evidence where the saved target can be evaluated.

A fourth-year student can keep a prior-year target selection; petition candidate generation does not require the target year to equal `students.year_level`. Existing controls allow First–Third Year targets, and the earlier-year selection is a user preference, not verified standing.

The schema does **not** record admission cohort or the exact admission cohorts to which a curriculum applies. Curriculum ID plus program alone cannot prove that an active curriculum version applies to an individual student. The imported curriculum activation/applicability gate therefore blocks imported curricula while this cohort fact is absent. This is the confirmed reason an imported/approved version cannot safely populate Applicable Curriculum yet.

Summer and Midyear mappings are representable in `curriculum_subjects`, but student target preferences only support First/Second Semester; `semesters.semester` also lacks Midyear. Summer/Midyear petition target support requires an additive migration and UI/settings update. This work does not silently reinterpret the saved target semester.

## 6. Isolated tests and runtime results

Tests used `/opt/lampp/bin/php` and a disposable clone of the isolated schema-v23 BSIT database. The test harness wraps fixture changes in a transaction and rolls back before checking protected row counts.

Passed checks:

- CACR accepts verified passes for required Year 1–3 first/second semester subjects.
- CACR blocks missing/incomplete course evidence.
- Ordinary prerequisite accepts a verified pass.
- Ordinary prerequisite blocks verified failure, INC/incomplete, missing evidence, and pending/unverified evidence.
- An unresolved ambiguous requirement blocks eligibility.
- Fourth Year Standing remains pending without registrar verification.
- Changing editable year level to Fourth Year does not satisfy Fourth Year Standing.
- A higher-year student can retain a First Year target on an applicable non-imported test curriculum.
- Inactive curriculum, program/curriculum mismatch, and an imported curriculum failing review/applicability are rejected.
- The direct server-side eligibility call cannot bypass curriculum applicability and academic review checks.
- The activation gate does not report CACR as unsupported, but still reports Fourth Year Standing and missing cohort applicability as blockers.
- After rollback, counts for students, petitions, petition groups, subjects, curricula, and prerequisite mappings matched their pre-test counts.
- XAMPP PHP syntax checks passed for modified PHP files; the BSIT DOCX parser test passed (52 subjects, 155 units).

The isolated harness could not positively test registrar-verified Fourth Year Standing because no such evidence field/workflow exists. It could not test Summer/Midyear petition selection because the profile schema cannot express those targets. The repository has no supported PDF fixture; PDF-specific extraction was not retested in this Phase 5 run.

The active XAMPP database was queried read-only after testing: database `evsu_petition_system`, schema 23, document import enabled, curriculum ID 1 inactive with 52 mappings; current production counts were 3 students, 7 petitions, and 5 petition groups. No active DB writes were performed.

## 7. Database preservation

All test mutations occurred only in the disposable database clone and were rolled back. The test compared protected table counts before and after rollback. The active database was used only for read-only status/count queries. Migration 023 was not rerun; no new migration was applied; no production student, petition, subject, prerequisite, or curriculum row was changed.

## 8. Additive migration proposal — not executed

An additive migration is required before imported curriculum activation can safely become student-applicable and before Fourth Year Standing or Summer/Midyear targets can be handled. Proposed scope:

1. Add nullable `student_academic_profiles.admission_academic_year CHAR(9)`; do not backfill from editable year level.
2. Add an explicit curriculum-to-admission-cohort mapping table (curriculum ID plus admission academic year, unique together) so cohort applicability is recorded rather than inferred from effective year alone.
3. Add nullable registrar-verified standing fields on the academic profile: verified standing level, verification status (`pending`, `verified`, `rejected`), verifying employee, timestamp, and a link to approved academic proof. Defaults remain unverified/null.
4. Extend `student_academic_profiles.target_petition_semester` to include Summer and Midyear, and extend `semesters.semester` to include Midyear. Apply only after confirming the university's term naming and petition-window rules.
5. Keep all new values null/unverified for existing students. Registrar staff must establish cohort and standing from approved records; no automatic student reassignment or grade backfill.

This is a proposal only. It needs schema review, an authorized migration, a separate academic-proof submission/review UI, and registrar-approved cohort/standing policy before execution. No migration SQL was run for Phase 5.

## 9. Remaining academic/policy limitations

- No application workflow currently accepts and verifies transcripts/grade evidence for prerequisite history; existing proof tables alone do not make evidence verified.
- No registrar-approved Fourth Year Standing rule or verification record is available.
- No student admission cohort or curriculum cohort applicability mapping exists.
- Summer/Midyear target selection is not expressible by current profile/term schema.
- Numeric passing-grade thresholds and rules for converting source grades into `passed` are not present. The handler consumes only authorized verified completion statuses and does not infer grade thresholds.
- The prerequisite edge schema represents each stored relation as `required`; it does not encode alternatives or co-requisite logic. Those source cases remain unresolved and block eligibility until academically adjudicated.
- Existing imported BSIT requisite rows and notes still need source-based Review & Correct work. The production curriculum remains inactive.

## 10. Manual BSIT review and activation instructions

1. In Super Admin → Curriculums, keep curriculum ID 1 inactive and open **Review & Correct**.
2. Verify the source-derived version (Board Resolution No. 64, s. 2018; CMO No. 25, s. 2015) and effective S.Y. 2025–2026. Preserve Board Resolution No. 76, s. 2020 as elective provenance.
3. Review each subject mapping, the blank requisite cells, and all 29 listed references against the official document. Confirm only supported direct relationships; leave co-requisites, alternatives, and unresolved references unverified.
4. Review the two academic notes, CACR for IT 303A, and Fourth Year Standing for IT 426 separately. Do not mark standing as satisfied from a student's editable year-level selection.
5. Resolve curriculum-specific subject conflicts without changing historical global subject definitions.
6. Do not activate until the cohort/standing migration and authorized evidence workflow are approved and deployed, cohort applicability is explicitly assigned, and all activation checks pass. Current Phase 5 state is **not ready for BSIT production activation**.
7. After those blockers are closed, run the documented isolated positive/negative eligibility tests again, review activation blockers in the Super Admin interface, and use the existing activation confirmation dialog. Do not automatically assign the new curriculum to existing students.
