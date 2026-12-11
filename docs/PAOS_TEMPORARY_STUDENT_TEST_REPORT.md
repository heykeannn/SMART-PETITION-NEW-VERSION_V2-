---
title: "PAOS Temporary Student Test Report"
date: 2026-12-01
project: "EVSU Smart Petitioned Subject Management System (Ormoc Campus)"
scope: "Synthetic Student → Petition → Department Head → PAOS V1"
environment: "Isolated disposable MariaDB clone + isolated PHP dev server"
production_modified: false
migrations_025_026_applied: false
test_status: "PASS (V1 objective) — with documented limitations"
---

# PAOS Temporary Student Test Report

> **Result: PASS for the requested V1 workflow.** A synthetic student logged in through the normal Student Login page in an isolated environment, viewed three eligible BSIT subjects, submitted a valid petition, and a synthetic Department Head assigned an instructor and approved it. PAOS **V1** was generated automatically with a valid control number, a rendered PDF, and a matching SHA-256. Students were denied protected PAOS PDF access.
>
> **The temporary password is intentionally not in this report.** It was printed only in the local terminal and stored in `/tmp/opencode/paos_test_password.txt` (mode `0600`).

---

## 1. Test account identity (no password)

| Field | Value |
|---|---|
| First name | PAOS |
| Last name | TestStudent |
| Email | `paos.test01@evsu.edu.ph` |
| Student ID Number | `PAOS-TEST-01` |
| Program | BSIT (`program_id=1`) |
| Current Year Level | Second Year (`year_level=2`) |
| Target Year Level | Second Year (`target_petition_year_level=2`) |
| Target Semester | Second Semester (`target_petition_semester='2nd Semester'`) |
| Synthetic student DB ids | `user_id=28`, `student_id=13` |
| Login page | `/student/student_login.php` (normal student login) |

Password policy: 12+ characters with uppercase, lowercase, digit, and special character; generated locally with `random_int()` and stored only as a `password_hash()` value in the isolated DB.

### 1.1 Synthetic employee fixtures (isolated DB only)

| Role | Name | Login | DB ids |
|---|---|---|---|
| Department Head (dept 1) | PAOS TestDeptHead | `paos.test.depthead01@evsu.edu.ph` / `paos_test_dh01` | `user_id=26`, `employee_id=14` |
| Instructor (dept 1) | PAOS TestInstructor | `paos.test.faculty01@evsu.edu.ph` / `paos_test_fac01` | `user_id=27`, `employee_id=15`, `faculty_profiles.hourly_rate=500.00` |

These are synthetic accounts created only in the disposable database. No real employee was used or modified.

---

## 2. Isolated database used

| Item | Value |
|---|---|
| Database | `evsu_paos_student_test_20261201` |
| Type | Disposable MariaDB database (`utf8mb4_unicode_ci`) |
| Tables | 43 |
| Schema state | Catalog/schema clone at recorded version **24** |
| Migrations 025/026 | **Not applied** (same as production schema 24) |
| Data copied | Reference catalogs only: departments, programs, semesters, subjects, `subject_programs`, `subject_offerings`, curriculums, `curriculum_subjects`, definitions, requirements, notes, `schema_versions` |
| Data deliberately not copied | Real `users`, `students`, `employees`, `petitions`, `payments`, assessments, audit logs, and PAOS records |
| Production DB | `evsu_petition_system` — **untouched** |

The clone was built schema-only, then catalog rows were copied; real user/petition data was excluded for privacy. Synthetic identities were then created in the clone.

---

## 3. Records created (all inside the isolated DB)

### 3.1 Identity and academic records

| Table | Record |
|---|---|
| `users` | Student (`user_id=28`), Department Head (`user_id=26`), Instructor (`user_id=27`) |
| `students` | `student_id=13`, `student_number=PAOS-TEST-01`, program BSIT, year level 2 |
| `student_academic_profiles` | `student_id=13`, target year 2, target semester `2nd Semester`, curriculum unassigned (`UNVERIFIED`) |
| `student_term_enrollments` | `student_id=13`, `semester_id=7` (2023-2024 2nd Semester), status `enrolled` |
| `employees` | Dept Head `employee_id=14`, Instructor `employee_id=15`, both department 1 |
| `faculty_profiles` | `faculty_id=15`, `academic_rank='Instructor I'`, `hourly_rate=500.00` |

### 3.2 Synthetic academic-verification fixtures (isolated DB only)

To exercise the existing standalone prerequisite workflow **without changing its implementation**, the clone was seeded with verified academic state for the three Year-2/Second-Semester BSIT curriculum subjects that already have petitionable offerings in semester 7:

| Curriculum subject | Subject | Verification changes |
|---|---|---|
| `curriculum_subject_id=26` | IT 223 — Information Management | `document_review_status='VERIFIED'`, `prerequisite_verification_status='VERIFIED_NO_PREREQUISITES'`, requirement row `VERIFIED` |
| `curriculum_subject_id=27` | IT 243 — Quantitative Methods | same |
| `curriculum_subject_id=28` | IT 263 — Integrative Programming and Technologies 1 | same |

Also set `curriculum_academic_notes.review_status='VERIFIED'` for the test curriculum so document-level notes do not block eligibility. No `subject_prerequisites` rows exist (0), consistent with `VERIFIED_NO_PREREQUISITES`.

> These edits exist **only** in `evsu_paos_student_test_20261201`. Production curriculum records remain `UNVERIFIED`.

### 3.3 Petition records

| Table | Record |
|---|---|
| `petitions` | `petition_id=22`, reference `EVSU-P-3080BAB3044D`, subject IT 243 (`subject_id=26`), `curriculum_subject_id=27`, term `semester_id=7`, status `pending` → `under_review` after approval |
| `petition_groups` | `group_id=22`, status `pending` → `under_review` |
| `petition_group_members` | Synthetic student linked to petition 22 |
| `petition_documents` | Synthetic grade-proof PDF stored in the isolated upload directory |
| `petition_approvals` | `approval_id=45`, sequence 1, role `department_head`, status `approved` |
| `audit_logs` | `student_registered` scope events, `login_success`, `petition_submitted`, `group_instructor_assigned`, `petition_group_approved`, `paos_registered`, `paos_version_generated`, `paos_viewed` |

### 3.4 PAOS records

| Table | Record |
|---|---|
| `paos_documents` | `paos_id=2`, `group_id=22`, control `EVSU-PAOS-2026-000002`, version 1, stage 1, status `in_progress` |
| `paos_document_versions` | version 1, `workflow_stage=1`, `approval_id=45`, file size 139,743 bytes, SHA-256 recorded |

---

## 4. Files modified

### 4.1 Repository files

| File | Change |
|---|---|
| `docs/PAOS_TEMPORARY_STUDENT_TEST_REPORT.md` | **Created** (this report) |
| `tools/cleanup_paos_student_test.sh` | **Created** (safe teardown) |

**No application source file, migration, schema file, or existing production record was modified.** No migrations were applied. Production remains schema 24.

### 4.2 Isolated runtime artifacts (outside the repo)

| Path | Purpose |
|---|---|
| `/tmp/opencode/paos-test-uploads/` | Isolated `UPLOAD_DIR` (mode 0700), including `paos/` PDFs |
| `/tmp/opencode/paos-test-sessions/` | Isolated PHP session store |
| `/tmp/opencode/paos_test_password.txt` | Temporary password, mode 0600 (terminal-only) |
| `/tmp/opencode/paos_test_fixture.json` | Fixture IDs for verification/cleanup |
| Isolated DB `evsu_paos_student_test_20261201` | Disposable test database |

### 4.3 Isolated server configuration used

The app was run against the clone by environment override (no code change):

```bash
DB_DATABASE=evsu_paos_student_test_20261201 \
APP_URL=http://127.0.0.1:8099 \
UPLOAD_DIR=/tmp/opencode/paos-test-uploads \
SESSION_SECURE=0 \
php -d session.save_path=/tmp/opencode/paos-test-sessions \
    -S 127.0.0.1:8099 -t /opt/lampp/htdocs/SMART-PETITION-BACKUP
```

`app/config.php` honors pre-set environment variables over `.env`, so only the test process used the clone.

---

## 5. Login verification

| Check | Result |
|---|---|
| Load `/student/student_login.php` | HTTP 200, real login form with CSRF |
| POST credentials (`action=login`) | **HTTP 303** → `Location: /student/student_dashboard.php` |
| Session established | Yes; dashboard and apply pages resolved the student profile |
| Displayed name | `PAOS TestStudent` |
| Email verification | Satisfied for synthetic identities by setting `users.email_verified_at` directly in the isolated DB. **No OTP was generated and no email was sent.** Production OTP verification code was not modified. |

This confirms the account logs in through the **normal Student Login page**, not a bypass route.

---

## 6. Petition submission result

| Check | Result |
|---|---|
| `/student/student_apply.php` | HTTP 200 |
| Eligible subjects shown | **3**: IT 223, IT 243, IT 263 (all `status=eligible`) |
| Eligibility copy | "Eligible to petition: the subjects listed below passed verified identity, prerequisite, and applicable requirement checks." |
| Submitted subject | IT 243 — Quantitative Methods (`subject_id=26`, `semester_id=7`, AY 2023-2024 2nd Semester) |
| Upload | Synthetic PDF (`application/pdf`), accepted |
| POST result | **HTTP 303** → `Location: /student/student_myPetition.php` |
| DB result | `petition_id=22`, `group_id=22`, status `pending` |
| Student "My Petition" page | HTTP 200, shows IT 243 and `EVSU-P-3080BAB3044D` |

Validation applied by the existing code: grade/term/subject/classification/reason/explanation, academic-year match, offering lock, eligibility re-check, duplicate check, and MIME/size checks.

---

## 7. Department Head assignment and approval

| Step | Action | Result |
|---|---|---|
| 1 | Department Head login via `/employee/employee_login.php` | **HTTP 303** → `/department_head/departHead_dashboard.php` |
| 2 | Open `/department_head/view_petition.php?id=22` | HTTP 200; group 22 visible (same department) |
| 3 | POST `action=assign_instructor`, `faculty_id=15` | **HTTP 303** back to the petition |
| 4 | DB after assignment | `assigned_faculty_id=15`, `assigned_by=14`, `assigned_at` set |
| 5 | POST `action=decide_group`, `decision=approved` | **HTTP 303** → `view_petition.php?id=22&paos=1` |
| 6 | DB after approval | `petition_approvals` row 45 (`department_head`, `approved`); group status `under_review` |
| 7 | Audit | `group_instructor_assigned`, `petition_group_approved` recorded |

The server-side rules were enforced by the existing implementation: actor role, employee identity, department scope, assigned-instructor eligibility, eligible petitioners, no duplicate decision, and Super Admin non-approval.

---

## 8. PAOS V1 generation result

PAOS V1 was generated automatically by the existing post-approval hook (`process_group_approval` → `paos_after_decision` → `paos_after_stage` → `paos_generate_stage`).

| Check | Result |
|---|---|
| Registry row | `paos_documents.paos_id=2`, `group_id=22` |
| Control number | **`EVSU-PAOS-2026-000002`** — matches `^EVSU-PAOS-[0-9]{4}-[0-9]{6}$` |
| Version / stage | `version_no=1`, `workflow_stage=1` |
| Status | `in_progress` |
| Source approval | `approval_id=45` |
| Snapshot | subject `IT 243`, title `Quantitative Methods`, AY `2023-2024`, semester `2nd Semester`, instructor `PAOS TestInstructor`, `petitioner_count=1` |
| Audit | `paos_registered`, `paos_version_generated` recorded |
| PDF file | `paos/f492f4e7eadc1a1d1ad7b5e1acd367c1d7283825b4c9aba1.pdf` under the isolated upload dir |
| File size | 139,743 bytes |
| PDF header | `%PDF-` |

The V1 snapshot and PDF were produced from the committed Department Head approval — no manual document construction.

---

## 9. PDF integrity and access-control result

### 9.1 SHA-256 integrity

| Check | Value |
|---|---|
| Stored `sha256` | `270aeb4e41f79980053c9f5ab4db80842bffd65d3aad6dc2b09b5ba6056c4987` |
| Recalculated `hash_file('sha256')` | `270aeb4e41f79980053c9f5ab4db80842bffd65d3aad6dc2b09b5ba6056c4987` |
| Result | **MATCH** |
| App verifier | `paos_version_file()` accepted the file (containment + regex + hash check) |

### 9.2 Protected delivery and role separation

| Actor | Request | Result |
|---|---|---|
| Synthetic Student | `GET /paos_document.php?group_id=22` | **403 Forbidden** (students denied) |
| Anonymous | `GET /paos_document.php?group_id=22` | **303** → `/employee/employee_login.php` |
| Synthetic Department Head | `GET /paos_document.php?group_id=22` | **200 OK**, `Content-Type: application/pdf`, `Content-Length: 139743`, `Cache-Control: private, no-store, max-age=0`, `X-Content-Type-Options: nosniff`, `X-PAOS-Status: in_progress`, `X-PAOS-SHA256` matching the stored hash |
| Synthetic Student | `GET /department_head/view_petition.php?id=22` | **403 Forbidden** |

Downloaded bytes began with `%PDF-` and the response SHA header matched the stored checksum. Role-based access was preserved.

---

## 10. Production safety verification

Read-only checks after the test:

| Production fact | Value |
|---|---|
| Database | `evsu_petition_system` |
| Users | 16 (unchanged) |
| Students | 3 (unchanged) |
| Petitions | 7 (unchanged) |
| Petition groups | 5 (unchanged) |
| PAOS documents / versions | 1 / 1 (unchanged) |
| Recorded schema version | 24 |
| `schema_versions` rows | 16 |
| Migration 025 columns on `paos_document_versions` | 0 (still absent) |
| Migration 026 columns on `group_assessments` | 0 (still absent) |
| Users matching `paos.test%` | 0 |

No production record was created, updated, or deleted. Migrations 025/026 were **not** applied.

---

## 11. Test limitations

1. **V2–V6 were not tested.** Only the requested V1 workflow was exercised. A schema-26 clone was **not** created or used, so Accounting/Campus Director/VPAA/President revisions and formula-based assessments remain untested in this pass.
2. **Email verification is fixture-only.** `users.email_verified_at` was set directly in the disposable DB; no OTP was issued and no email was sent. The production OTP flow and mail configuration were not altered.
3. **Curriculum verification is synthetic.** The clone marks three curriculum subjects/requirements/notes `VERIFIED`. Production curriculum data remains unresolved/`UNVERIFIED`.
4. **Synthetic people.** Student, Department Head, and Instructor are fictional fixtures, not real accounts.
5. **HTTP-level testing only.** Pages were exercised with `curl` sessions; JavaScript-driven wizard behavior and CSS layout were not validated in a browser.
6. **Grade proof is synthetic.** The uploaded PDF is a minimal generated file, not a real academic document; OCR/forensic validation was not in scope.
7. **Clone excludes real data.** Because real users/petitions were deliberately not copied, cross-student grouping, historical assessments, and historical PAOS reconciliation were not reproduced.
8. **`curriculum_document_imports` was not copied.** The clone therefore took the non-import identity-review branch; the test still set `document_review_status='VERIFIED'` to mirror the intended reviewed state.

---

## 12. Cleanup procedure

A safe teardown script is provided at:

```
tools/cleanup_paos_student_test.sh
```

It has hard guards: it refuses to run if the target is not named with the `evsu_paos_student_test_` prefix, or if it matches the database configured in `.env` (production).

Preview (no changes):

```bash
tools/cleanup_paos_student_test.sh --dry-run
```

Execute teardown:

```bash
tools/cleanup_paos_student_test.sh
```

What it removes:

- the disposable database `evsu_paos_student_test_20261201` (including the synthetic student, employees, petition, approval, and PAOS rows),
- `/tmp/opencode/paos-test-uploads/` (isolated documents/PAOS PDFs),
- `/tmp/opencode/paos-test-sessions/`,
- the local password file and fixture/session artifacts.

What it never touches:

- the production database `evsu_petition_system`,
- any real user, employee, student, petition, assessment, payment, or historical PAOS record.

If a targeted removal is preferred instead of dropping the disposable DB, delete the synthetic identity chain inside that DB only (order matters): `paos_document_versions` → `paos_documents` → `petition_approvals` → `petition_documents` → `petition_group_members` → `petitions` → `petition_groups` → `student_term_enrollments` → `student_academic_profiles` → `students` → `faculty_profiles` → `employees` → `users`, filtered by the synthetic emails/numbers listed in §1. Dropping the disposable DB is the recommended and safest method.

---

## 13. Final status

**COMPLETE (V1 objective met).**

- Synthetic student created and logged in through the normal student login page in an isolated schema-24 database.
- Student viewed 3 eligible BSIT subjects and submitted a valid petition.
- Synthetic Department Head assigned a synthetic instructor and approved the petition.
- PAOS **V1** generated automatically: control `EVSU-PAOS-2026-000002`, v1/stage 1, PDF rendered (139,743 bytes), SHA-256 verified.
- Students were denied protected PAOS PDF access; Department Head access succeeded.
- Production database, schema 24, migrations 025/026, and all real/historical records remain unchanged.
- Temporary password remains only in the local terminal / `/tmp/opencode/paos_test_password.txt` (0600).
