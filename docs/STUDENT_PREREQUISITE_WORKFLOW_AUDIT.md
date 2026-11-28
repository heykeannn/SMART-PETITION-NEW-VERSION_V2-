# Student Petition Prerequisite Workflow Audit

## 1. Executive Summary

This audit is **read-only**. It documents the current implementation of the Smart Petitioned Subject Management System (EVSU) and compares it with the proposed curriculum-based, prerequisite-driven student petition workflow. No source code, database rows, or schema objects were modified.

### Verified current state

- The system already has a mature petition group, employee approval, accounting, payment, PAOS, notification, and audit-log workflow.
- Student registration captures `program_id` and `year_level`, but does **not** capture target petition year level, target petition semester, or applicable curriculum.
- Subject availability is based on `subject_offerings`, `subject_programs`, `student_term_enrollments`, petition windows, and regular-offering exclusion. It does **not** filter by target petition year level/semester or curriculum.
- Petition submission requires a manual declared grade from a fixed set: `5.00`, `4.00`, `INC`, `DRP`. This is enforced in both frontend (`student/student_apply.php`, `assets/js/student_apply.js`) and backend (`app/petitions.php::save_petition()`).
- No database table exists for curriculum versions, subject prerequisites, student academic records, grades, or prerequisite verification results.
- OCR exists only as **client-side browser JavaScript** using Tesseract.js. It checks image quality and attempts to match the selected subject and selected grade. It does not persist OCR results and is not a server-side verification mechanism.
- Academic proof documents are stored privately and can be manually verified by a Department Head through `app/petitions.php::verify_petition_document()`.
- The employee approval chain is intact: Department Head → Accounting → Campus Director → VPAA → University President. Super Admin is explicitly blocked from approval decisions.

### Critical conclusion

The system is currently a **failed-grade-based petition application**. To support the requested curriculum/prerequisite model, new database entities and new eligibility logic must be added while preserving the existing approval/payment/PAOS workflow.

---

## 2. Current Student Workflow

1. Student registers with email verification OTP (`app/student_auth.php::begin_student_registration`, `verify_registration_otp`, `complete_student_registration`).
2. Registration stores `users` + `students(first_name, last_name, program_id, year_level)`.
3. Super Admin / staff verifies enrollment by inserting/updating `student_term_enrollments` (`app/academic_setup.php::save_verified_enrollment`).
4. Student logs in and views dashboard (`student/student_dashboard.php`).
5. Student opens Apply for Petition (`student/student_apply.php`).
6. Student selects a verified term/semester and subject from `available_offerings()`.
7. Student selects a manual grade (`5.00`, `4.00`, `INC`, `DRP`).
8. Student uploads a grade document.
9. Browser OCR attempts to match selected subject + selected grade.
10. `save_petition()` validates subject/term/grade, checks duplicate active petition, creates/reuses petition group, inserts petition + group member + document, stores file.
11. Document can later be verified by Department Head.
12. Petition group proceeds through approval/payment workflow.

**Current eligibility rule:** subject must be offered as a non-regular petitionable subject in a term where the student has verified enrollment, and the student must not already have an active petition for the same subject/term.

---

## 3. Proposed Student Workflow

1. Student registration includes:
   - current year level
   - program and applicable curriculum
   - target petition year level
   - target petition semester
2. Before submission, applicable subjects and prerequisites are displayed.
3. Student dashboard filters petition subjects by:
   - campus (implied by program/department; explicit campus field not currently verified)
   - program
   - applicable curriculum
   - target petition year level
   - target petition semester
4. Student selects target subject from applicable curriculum.
5. Manual grade selection is removed.
6. Student provides reason category: failed, missing, dropped, irregular progression, subject unavailable in regular semester.
7. System identifies target subject prerequisites.
8. Student uploads academic proof when applicable.
9. OCR assists extraction but does not prove authenticity.
10. Authorized personnel manually verify document/prerequisite eligibility.
11. Eligible petition proceeds through existing approval/payment workflow.
12. Approval/payment/completion are tracked separately from actual passing grades.

---

## 4. Connected File Inventory

### Student registration and authentication

| File | Relevant functions/symbols | Notes |
|---|---|---|
| `app/auth.php` | `current_user`, `profile`, `login_user`, `DASHBOARDS` | Core auth/session helpers |
| `app/student_auth.php` | `student_login`, `begin_student_registration`, `verify_registration_otp`, `complete_student_registration`, `student_password`, `student_number` | Registration and OTP flow |
| `student/student_register.php` | Form fields: first_name, last_name, program_id, year_level | Registration UI; no curriculum/target fields |
| `app/register_student.php` | POST handling, program list | Registration backend |
| `app/student_settings.php` | `update_student_settings`, `student_middle_name_supported` | Updates names and year_level only |
| `student/student_settings.php` | Settings form | No target petition preferences |
| `app/academic_setup.php` | `save_verified_enrollment`, `student_has_verified_enrollment`, `student_verified_terms`, `notify_pending_enrollment` | Enrollment verification and term data |

### Student dashboard and petition application

| File | Relevant functions/symbols | Notes |
|---|---|---|
| `student/student_dashboard.php` | Dashboard rendering, enrollment status | Displays current program/year |
| `app/student_data.php` | Loads petitions/assessments | Dashboard data |
| `student/student_apply.php` | Apply UI, manual grade radio buttons | Contains OCR UI and manual grade selection |
| `app/apply_petition.php` | `available_offerings`, `save_petition` caller | Builds subject list |
| `app/petitions.php` | `available_offerings`, `save_petition`, `student_petitions` | Core petition eligibility and submission |
| `assets/js/student_apply.js` | OCR/image quality/extraction logic | Client-side only |

### Subject, program, and offering management

| File | Relevant functions/symbols | Notes |
|---|---|---|
| `app/academic_setup.php` | Enrollment CSV parsing/validation | Super Admin academic setup |
| `superadmin/management.php`, `superadmin/management_action.php` | Administrative functions | Program/subject management likely here |
| `app/academic_setup.php` | `official_roster_*` | Roster enforcement |
| `assets/database/migrations/006a_academic_subject_catalog.sql` | Subject catalog migration | Historical schema |
| `assets/database/migrations/013_academic_program_management.sql` | Program management migration | Historical schema |

### Documents, OCR, and verification

| File | Relevant functions/symbols | Notes |
|---|---|---|
| `assets/js/student_apply.js` | `qualityScore`, `qualityError`, `processDocument`, `extractMatch`, `getOcrWorker` | Client-side OCR and blur detection |
| `app/petitions.php` | `verify_petition_document` | Department Head manual document verification |
| `petition_documents` table | status, ocr_status, verified_by | OCR status column exists but no OCR result storage |

### Approval and workflow

| File | Relevant functions/symbols | Notes |
|---|---|---|
| `app/petitions.php` | `PETITION_WORKFLOW`, `process_group_approval`, `current_workflow_step`, `approved_workflow_prefix` | Approval chain preserved |
| `app/petitions.php` | `administratively_cancel_petition_group` | Super Admin cancellation only |
| `app/group_accounting.php` | Group accounting helpers | Accounting workflow |
| `app/paos.php` / `paos_documents.php` | PAOS generation | Must remain compatible |
| `notifications` table and notification helpers | Notification delivery | Must remain compatible |

---

## 5. Database Schema Analysis

### Existing tables relevant to workflow

| Table | Purpose | Key observations |
|---|---|---|
| `students` | Student profile | Has `program_id`, `year_level`, soft delete. No curriculum, target year/semester, campus. |
| `programs` | Programs | Has department, active flag, category, sort order. |
| `departments` | Departments | No campus table verified. |
| `subjects` | Subjects | `subject_code`, `subject_name`, `units`, `department_id`, `is_active`. No year level, semester, campus, curriculum. |
| `subject_programs` | Subject-program mapping | Many-to-many. No curriculum version or year/semester mapping. |
| `subject_offerings` | Subject availability by semester | `accepts_petitions`, `is_regular_offered`, `min_petitioners`. |
| `semesters` | Academic terms | `academic_year`, semester enum, active flag, petition open/close. |
| `student_term_enrollments` | Verified enrollment | Links student to semester. |
| `petitions` | Petition records | Requires `declared_grade` NOT NULL. |
| `petition_groups` | Grouped petitions | Subject + semester. |
| `petition_documents` | Uploaded proof | status, ocr_status, verified_by. |
| `petition_approvals` | Approval chain | Department Head → Accounting → Campus Director → VPAA → President. |
| `fee_assessments`, `payments` | Billing/payment | Must remain intact. |
| `paos_documents`, `paos_document_versions` | PAOS forms | Must remain intact. |

### Missing database capabilities

No tables were found for:

- curriculum versions
- curriculum-subject mappings with year level and semester
- subject prerequisites
- prerequisite groups / OR conditions
- student academic records or grades
- academic progression / completion status
- target petition preferences
- OCR result storage or confidence scores
- manual prerequisite verification decisions
- academic proof requirement rules
- campus (explicit table not verified)

### Key constraints

- `petitions.declared_grade` is `varchar(10) NOT NULL`.
- `petitions` has unique active-student-subject-semester index via `active_student_id`, `subject_id`, `semester_id`.
- `petition_documents.ocr_status` exists but stores only `not_processed`, `processed`, `failed`; no extracted values.
- `subjects` has no year-level or semester fields.
- `subject_programs` has no prerequisite or curriculum-version fields.

---

## 6. Existing Prerequisite Implementation

**Verified finding:** No prerequisite implementation was found in the application or database.

Evidence:

- No `subject_prerequisites` or equivalent table exists in the active database.
- No prerequisite references in `app/petitions.php`, `app/apply_petition.php`, `app/academic_setup.php`, or student-facing files.
- Subject catalog has no prerequisite columns.
- OCR matching only matches the selected subject and selected grade; it does not extract or verify prerequisites.

Therefore, prerequisite verification is currently **Not Implemented**.

---

## 7. Existing OCR Implementation

### Location

- Frontend: `student/student_apply.php` loads Tesseract.js and PDF.js from CDN.
- Logic: `assets/js/student_apply.js`.

### Capabilities verified

- Detects low resolution (`width < 700` or `height < 500`).
- Detects extreme brightness.
- Detects blur using Laplacian variance (`variance < 18`).
- Renders PDF pages (first 3 pages).
- OCRs image/PDF with Tesseract.js English.
- Matches selected subject code/name on an OCR line.
- Extracts grade only from the selected subject row or adjacent line.
- Compares extracted grade with manually selected grade.
- Blocks submission on mismatch; allows manual review if subject not found.

### Limitations verified

- OCR runs entirely in the browser; no server-side OCR or persisted OCR result.
- No database table stores OCR text, extracted subject, extracted grade, confidence, or review decision.
- OCR is designed around grade detection, not prerequisite extraction.
- OCR does not extract student information.
- OCR does not identify multiple prerequisite subjects.
- OCR does not prove document authenticity.
- If OCR fails, submission can still proceed in several branches, leaving verification to staff.
- OCR library availability depends on external CDN.

---

## 8. Current System Limitations

1. Grade-centered eligibility (`5.00`, `4.00`, `INC`, `DRP`) conflicts with new requirement.
2. No curriculum versioning.
3. No subject year-level/semester metadata.
4. No prerequisite relationships.
5. No academic records/grades.
6. No target petition preferences.
7. No campus entity verified.
8. Student settings cannot update program/curriculum/target preferences.
9. Subject filtering does not consider target petition year/semester.
10. OCR is client-side and grade-focused.
11. No server-side document verification automation.
12. No progression tracking to Fourth Year.
13. No distinction between petition approval, payment, class completion, and passing grade in schema (status fields exist but no grade result).

---

## 9. Confirmed Root Causes

- The data model was designed around petitioning a subject that was previously failed/dropped/incomplete, proven by a grade document.
- `petitions.declared_grade` is mandatory and tightly coupled to `save_petition()` and frontend UI.
- Subject catalog lacks curriculum metadata, so filtering cannot be curriculum-driven.
- No prerequisite or academic-record tables exist, so prerequisite eligibility cannot be computed.
- OCR implementation is a frontend helper for grade matching, not a verification service.

---

## 10. Reusable Components

- OTP-based student registration and login.
- Enrollment verification workflow.
- Subject offering and petition window logic.
- Petition group creation and duplicate prevention.
- Approval chain and role enforcement.
- Department Head document verification.
- Accounting assessments and payment workflow.
- PAOS document generation.
- Notifications and audit logs.
- Private upload storage and file hash.
- Client-side image quality checks.

---

## 11. Features Requiring Modification

- Student registration form and backend to add curriculum/target petition fields.
- Student settings to allow secure updates to target petition preferences.
- Student dashboard to display applicable subjects based on target preferences.
- `available_offerings()` to filter by target petition year level/semester and curriculum.
- `save_petition()` to remove mandatory declared grade or replace with reason/proof category.
- Petition application UI to remove manual grade selection.
- Petition detail and employee views to display new eligibility/proof data.
- OCR UI to focus on academic proof and prerequisite extraction assistance.
- Reports/analytics to distinguish approval/payment/completion/passing grade.

---

## 12. Features Requiring Removal

- Manual grade radio buttons (`5.00`, `4.00`, `INC`, `DRP`) in `student/student_apply.php`.
- Backend validation requiring `grade in ['5.00','4.00','INC','DRP']` in `app/petitions.php::save_petition()`.
- Eligibility text stating subject must have been previously failed/dropped/incomplete.
- OCR grade-only matching as a submission gate, unless repurposed.

**Note:** Do not remove historical `declared_grade` data; migrate or retain for audit.

---

## 13. New Features Requiring Implementation

- Curriculum and curriculum version management.
- Subject curriculum mapping with year level and semester.
- Subject prerequisite relationships (one, many, curriculum-specific).
- Student academic profile: current year level, program, curriculum, target petition year level, target petition semester.
- Secure update of target petition preferences.
- Subject filtering by campus/program/curriculum/target year/target semester.
- Petition reason categories (failed, missing, dropped, irregular progression, unavailable).
- Academic proof upload requirements.
- OCR-assisted extraction of subject codes/names/grades/prerequisites.
- Manual prerequisite verification by authorized personnel.
- Academic progression/completion tracking before Fourth Year.
- Status model distinguishing petition approval, payment completion, class completion, and passing grade.
- Campus entity if not already represented by department/program.

---

## 14. Database Migration Recommendations (not executed)

Recommended new tables:

1. `curriculums`
   - `curriculum_id`, `program_id`, `campus_id` (if campus exists), `version`, `effective_from`, `is_active`
2. `curriculum_subjects`
   - `curriculum_id`, `subject_id`, `year_level`, `semester` (1st/2nd), `is_required`, `sort_order`
3. `subject_prerequisites`
   - `subject_id`, `prerequisite_subject_id`, `curriculum_id`, `prerequisite_type` (required/all/any), `min_grade` (optional)
4. `student_academic_profiles` or extend `students`
   - `current_year_level`, `program_id`, `curriculum_id`, `target_petition_year_level`, `target_petition_semester`
5. `student_subject_records`
   - `student_id`, `subject_id`, `semester_id`, `grade`, `status` (passed/failed/dropped/incomplete), `source_document_id`
6. `prerequisite_verifications`
   - `petition_id`, `prerequisite_subject_id`, `status`, `method` (ocr/manual), `verified_by`, `notes`
7. `ocr_results`
   - `document_id`, `extracted_text`, `extracted_subject_code`, `extracted_grade`, `confidence`, `status`
8. `academic_progression_statuses`
   - `student_id`, `curriculum_id`, `required_subjects_total`, `completed_subjects`, `eligible_for_fourth_year`

Recommended modifications:

- Add nullable `curriculum_id` to `students`.
- Add target petition fields to `students` or a separate profile table.
- Make `petitions.declared_grade` nullable or replace with `petition_reason`.
- Add `campus_id` if campus is a real entity.
- Add `subject_year_level` and `subject_semester` only if curriculum mapping is not used; prefer curriculum mapping.
- Add indexes on new foreign keys and unique constraints.

---

## 15. Security and Data Integrity Risks

- OCR runs client-side and can be bypassed; it must not be treated as proof.
- Manual grade selection can be spoofed; backend validation must be replaced, not removed without replacement.
- No server-side persistence of OCR results or verification decisions.
- `declared_grade` is mandatory; removing UI without schema change will break submissions.
- Student can update `year_level` in settings, but no audit of target petition preferences (not implemented).
- Campus is not explicitly modeled in verified schema; filtering by campus may be impossible without clarification.
- No prerequisite relationships means eligibility cannot be validated.
- Payment/approval statuses could be misinterpreted as passing grades if reporting is not corrected.
- File upload validation is good (MIME, size, private storage, hash), but OCR quality does not guarantee readability/authenticity.

---

## 16. Existing Workflow Compatibility Analysis

The following must remain compatible:

- Department Head → Accounting → Campus Director → VPAA → President.
- Instructor assignment before Department Head approval.
- Petition group creation and member tracking.
- Accounting assessments and payments.
- Full payment verification before later approvals.
- PAOS form generation/control numbers.
- Notifications and audit logs.
- Super Admin monitoring/cancellation; Super Admin remains outside approval decisions.

The proposed changes are primarily **student-facing and data-model additions**. They should not alter approval sequence logic. However, Department Head document verification may need to expand to prerequisite verification.

---

## 17. Recommended Implementation Phases

### Phase 1: Data model foundation

- Add curriculum, curriculum subjects, prerequisites, student academic profile, and academic records tables.
- Add target petition preference fields.
- Keep existing petition workflow intact.

### Phase 2: Registration and settings

- Add curriculum/target petition fields to registration.
- Add secure update of target preferences in settings.
- Display applicable subjects/prerequisites before registration completion.

### Phase 3: Subject filtering

- Implement curriculum/target-based filtering in `available_offerings()`.
- Exclude Fourth Year and Midyear from new petition applications.

### Phase 4: Petition application refactor

- Remove manual grade selection.
- Add petition reason categories.
- Require academic proof.
- Implement prerequisite eligibility check.

### Phase 5: Verification

- Store OCR results.
- Improve OCR to assist prerequisite extraction.
- Add manual verification workflow.

### Phase 6: Progression and reporting

- Track completion before Fourth Year.
- Update reports to distinguish approval/payment/completion/passing grade.

---

## 18. Acceptance Criteria and Testing Scenarios

1. Student registration stores current year level, program, curriculum, target petition year level, and target petition semester separately.
2. Subjects/prerequisites display before registration completion.
3. Dashboard only shows subjects matching campus/program/curriculum/target year/target semester.
4. Fourth Year and Midyear subjects are excluded from new petition applications.
5. Manual grade selection no longer appears or is required.
6. Petition requires reason category and/or academic proof.
7. Subjects with zero, one, or multiple prerequisites are handled.
8. Prerequisite relationships are curriculum-specific.
9. OCR can flag blurry/unreadable images.
10. OCR can extract subject codes/names/grades for selected subject.
11. Uncertain OCR results are flagged for manual review.
12. Prerequisite verification can be manual.
13. Approval/payment/completion/passing grade remain distinct.
14. Existing approval chain remains unchanged.
15. Super Admin cannot approve petitions.

---

## 19. Missing Official Curriculum or Academic Policy Information

The following must be supplied by the university; do not invent:

- Official curriculum versions by program and campus.
- Official subject list by year level and semester.
- Official prerequisite relationships for every subject.
- Definition of campus scope and whether campus is a separate entity.
- Whether midyear subjects can ever be petitioned.
- Passing grade threshold and grade scale.
- Rules for irregular progression and missing subjects.
- Whether OCR is allowed to auto-approve or only assist.
- Retention period and authenticity requirements for academic proof.
- Whether students may update target preferences freely or require staff approval.

---

## 20. Current and Proposed Mermaid.js Flowcharts

### Current flowchart

```mermaid
flowchart TD
    A[Student Registration] --> B[Email OTP Verification]
    B --> C[Store students.program_id, year_level]
    C --> D[Staff Verifies Enrollment]
    D --> E[Student Dashboard]
    E --> F[Apply for Petition]
    F --> G[Select Verified Term]
    G --> H[Select Subject from available_offerings]
    H --> I[Select Manual Grade: 5.00/4.00/INC/DRP]
    I --> J[Upload Grade Document]
    J --> K[Client-side OCR Grade Match]
    K --> L[save_petition validates grade]
    L --> M[Create/Reuse Petition Group]
    M --> N[Department Head Document Verification]
    N --> O[Approval Chain]
    O --> P[Payment]
    P --> Q[PAOS]
```

### Proposed flowchart

```mermaid
flowchart TD
    A[Student Registration] --> B[Email OTP Verification]
    B --> C[Store current year level, program, curriculum, target petition year, target semester]
    C --> D[Display applicable subjects and prerequisites]
    D --> E[Staff Verifies Enrollment]
    E --> F[Student Dashboard]
    F --> G[Filter subjects by campus, program, curriculum, target year, target semester]
    G --> H[Select Target Subject]
    H --> I[Identify Prerequisites]
    I --> J[Select Reason: failed/missing/dropped/irregular/unavailable]
    J --> K[Upload Academic Proof]
    K --> L[OCR Assistance + Image Quality Check]
    L --> M[Prerequisite Eligibility Verification]
    M --> N[Manual Verification by Authorized Personnel]
    N --> O[Eligible Petition Submission]
    O --> P[Existing Approval Chain]
    P --> Q[Payment]
    Q --> R[Class Completion and Grade Tracking]
```

---

## Gap Analysis

| Requirement | Current Implementation | Evidence | Gap | Required Action | Priority |
|---|---|---|---|---|---|
| Current year level in registration | Partially Implemented | `students.year_level`, registration form | Target fields missing | Add curriculum/target fields | High |
| Program and curriculum | Partially Implemented | `students.program_id`, `programs` | No curriculum table | Add curriculum entities | High |
| Target petition year level | Not Implemented | No column/table | Missing entirely | Add field/table | High |
| Target petition semester | Not Implemented | No column/table | Missing entirely | Add field/table | High |
| Separate current vs target year | Partially Implemented | `students.year_level` only | No target field | Add target field | High |
| Display subjects/prerequisites before registration | Not Implemented | Registration form has no subject display | Missing | Add UI/data | Medium |
| Persist academic info | Partially Implemented | `students` table | Incomplete | Extend schema | High |
| First-Third Year, 1st/2nd Sem focus | Not Implemented | No subject year/semester metadata | Missing | Curriculum mapping | High |
| Exclude Fourth Year/Midyear | Not Implemented | No exclusion logic | Missing | Filter rules | Medium |
| Campus/program/curriculum filtering | Partially Implemented | `available_offerings()` filters program/enrollment/offering | No campus/curriculum/target filters | Modify query | High |
| Distinguish curriculum semester vs current academic semester | Partially Implemented | `semesters` used for petition window | No curriculum semester mapping | Add curriculum mapping | High |
| Secure update of target preferences | Not Implemented | Settings updates names/year only | Missing | Add settings fields/API | Medium |
| Remove manual grade selection | Incorrectly Implemented | Grade radio buttons and backend validation | Must be removed/replaced | Refactor UI/backend | High |
| Failed/missing/dropped/irregular/unavailable reasons | Not Implemented | Only `reason` text | No categories | Add reason enum | Medium |
| Prerequisite support | Not Implemented | No prerequisite table/code | Missing entirely | Add prerequisite model | Critical |
| Academic proof uploads | Fully Implemented | `petition_documents`, private storage | Reusable | Keep | Low |
| OCR-assisted verification | Partially Implemented | Client-side Tesseract.js | No persistence/server verification | Enhance/store results | Medium |
| Manual verification | Fully Implemented | `verify_petition_document` | Reusable | Keep/extend | Low |
| Progression before Fourth Year | Not Implemented | No academic records | Missing | Add records/progression | High |
| Approval/payment/completion/passing distinction | Partially Implemented | Status fields exist | No passing grade tracking | Add grade result | High |
| Preserve approval chain | Fully Implemented | `PETITION_WORKFLOW` | Compatible | Keep | Low |
| Super Admin outside approval | Fully Implemented | `process_group_approval` blocks superadmin | Compatible | Keep | Low |
```

---

## Final Notes

This report is based on verified source code and active database schema. Recommendations are not yet implemented. No migrations or source changes were executed.
