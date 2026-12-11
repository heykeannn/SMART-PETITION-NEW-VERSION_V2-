# System Functional Test Report

**System:** EVSU Smart Petitioned Subject Management System
**Test date:** 2026-11-29 (PST)
**Base URL:** `http://127.0.0.1:3000` (PHP built-in server, Apache also running)
**Method:** reversible HTTP tests; password hashes snapshotted and restored
after each test. No permanent account or data changes.

---

## 1. Result summary

| Area | Result |
|------|--------|
| Database connectivity via app | PASS |
| Student authentication | PASS |
| Employee authentication (all roles) | PASS |
| Faculty authentication | PASS |
| Super Admin authentication | PASS |
| Role-based access control | PASS |
| Logout | PASS |
| CSRF protection | PASS |
| Session persistence | PASS |
| Role dashboards and pages | PASS |
| Petition document access control | PASS |
| PAOS generation/download integrity | PASS |
| Approval workflow consistency | PASS |
| Fees / payments consistency | PASS |
| Notifications | PASS (data present) |
| Audit logging | PASS (data present) |
| Dev-router sensitive-file blocking | PASS |
| Petition submission error handling | PASS (graceful) |
| Isolated login test harness | FAIL (schema drift — documented) |

---

## 2. Authentication and RBAC

Temporary passwords were set for test accounts, tested, then the exact original
`password_hash`, `must_change_password`, `auth_version` and `last_login_at`
values were restored. Restoration was confirmed by hash comparison
(`PASSWORDS_RESTORED=yes` in every run).

| Account | Login | Dashboard | Cross-role access |
|---------|-------|-----------|-------------------|
| Student `DEMO-STU-001` | 303 → dashboard | 200 | superadmin → 403 |
| Department head `demo.departmenthead@example.test` | 303 → dashboard | 200 | accounting → 403 |
| Faculty `morpos.josephjaymel@evsu.edu.ph` | 303 → dashboard | 200 | superadmin 403, student 403 |
| Super Admin `demo.superadmin@example.test` | 303 → admin | 200 | student → 403 |
| Accounting `demo.accounting@example.test` | 303 | 200 | — |
| Campus Director `demo.director.ormoc@example.test` | 303 | 200 | — |
| VPAA `demo.vicepresident@example.test` | 303 | 200 | — |
| University President `demo.president@example.test` | 303 | 200 | — |
| Anonymous → `/superadmin/admin.php` | 303 → `/employee/employee_login.php` | — | — |

- Invalid CSRF on login POST → **419**.
- Valid CSRF on login POST → reaches DB layer (no false "form expired").
- Logout (POST + CSRF) → 303 → login page.

---

## 3. Pages tested (all HTTP 200)

**Student:** dashboard, myPetition, apply, payment, profile, settings,
`view_petition?id=7`.

**Department Head:** dashboard, petition_groups, instructors, subjects, reports,
students, `view_petition?id=21`.

**Faculty:** dashboard.

**Accounting:** dashboard, assessments, payment.

**Campus Director:** dashboard, `view_petition?id=21`.

**VPAA:** dashboard. **University President:** dashboard.

**Super Admin:** admin, management (`section=users`, `section=subjects`),
admin_subject_management, admin_report, admin_logs, pending/approved/rejected
petitions, curriculum_management, settings, admin_workflow,
`view_petition?id=21`, `paos_documents.php`, `paos_document.php`.

**Legacy route:** `admin_user_management.php` → 303 →
`management.php?section=users` (200). This redirect is intentional.

**Unauthenticated auth pages:** student login (`login`/`signup`/`otp`/`setup`),
student forgot password, employee login — all 200 with CSRF tokens.
`employee_forgotpass.php` is a static "contact administrator" page (no form, no
CSRF needed). `otpVerify.php` correctly redirects when no OTP session exists.

---

## 4. Petition document access control

Student `DEMO-STU-001` (student_id=1):

| Document | Owner | Result |
|----------|-------|--------|
| 3 | student 1 | 200 `application/octet-stream` |
| 7 | student 1 | 200 (281,069 bytes) |
| 8 | student 4 | **404** |
| 9 | student 1 | 200 (271,962 bytes) |
| 10 | student 4 | **404** |
| 11 | student 1 | 200 (275,537 bytes) |
| 12 | student 4 | **404** |

Ownership enforcement is correct.

---

## 5. PAOS integrity and access control

PAOS document for group 21 (`EVSU-PAOS-2026-000001`, version 1):

| Role | HTTP | Result |
|------|------|--------|
| Super Admin | 200 | PDF, 139,803 bytes, header SHA = DB SHA, body SHA = header |
| Department Head | 200 | same |
| Accounting | 200 | same |
| Campus Director | 404 | correctly denied (stage not reached) |
| VPAA | 404 | correctly denied |
| University President | 404 | correctly denied |

- Stored SHA-256: `005c365c4d03433f33d0aaabc4b05fa8032778322f5a2d7d2a932b250002828d`
- `X-PAOS-SHA256` header matches the database value and the response body.
- Requesting a group with no PAOS document (group 12) returns 404.

---

## 6. Workflow, accounting, notifications, audit

- **Approvals:** 9 rows; group 13 completed all 5 stages; groups 4/9/12/21 have
  the department-head stage approved.
- **Fees vs payments:** 3 assessments, all fully paid, no overpayment.
- **Group assessments:** 2 issued.
- **Petition/group status:** 7/7 consistent.
- **Notifications:** 6 rows (unread for users 3, 12, 24).
- **Audit logs:** 655 rows (login/logout, OTP, approvals, PAOS views, document
  verification, password changes, etc.).

---

## 7. Security controls

- Dev router blocks: `/.env`, `/app/config.php`, `/tools/start-evsu.sh`,
  `/.git/config`, `/run_migration_web.php`, `/test_paos_pdf.php`, `/PAOS.pdf`,
  `/.runtime/...` → all **404**.
- Legitimate auth endpoints under `student/` and `employee/` → **200**.
- CSRF token identical across repeated requests; invalid token → **419**.
- Session cookie `HttpOnly; SameSite=Lax`; session file mode `600`.

---

## 8. Petition submission error handling

A POST to `student/student_apply.php` with a valid CSRF token, subject, term,
grade and a probe PDF returned **HTTP 200** with the friendly message
"...unavailable..." (eligibility not met because curriculum/enrollment data is
empty). No rows were written (`petitions` 7→7, `petition_groups` 5→5,
`petition_documents` 7→7, `petition_group_members` 7→7), no upload was added
(8→8), and the student password was restored. The missing-column path is
unreachable with current data, so there is no 500 error.

---

## 9. Isolated test harness

`tests/login_database.php` creates a disposable database and runs login checks.
It reported **14 PASS** then **1 FAIL**:

```
FAIL: SQLSTATE[42S22]: Column not found: 1054 Unknown column 's.is_deleted' in 'WHERE'
```

Cause: `assets/database/schema/current_schema.sql` is stale (28 tables; lacks
`students.is_deleted` and PAOS/curriculum tables). The **live database is
unaffected** because it already has these columns. This is a fresh-install
schema-drift issue, documented in `DATABASE_RESTORATION_VERIFICATION.md` §11.

`test_paos_pdf.php` (CLI) generated a valid 139,804-byte PDF successfully.

`tools/setup.php check` passed: DB connected; accounts — student 3,
department_head 2, faculty 5, superadmin 1, accounting 2, campus_director 1,
vpaa 1, university_president 1; student email domain `evsu.edu.ph`; OTP sender
configured (delivery not tested).

---

## 10. Findings

| # | Finding | Severity | Action |
|---|---------|----------|--------|
| 1 | Migrations 020–022 unapplied; `petitions.curriculum_subject_id` missing | Medium (latent) | Apply after approval + backup |
| 2 | `current_schema.sql` stale (fresh installs fail) | Medium | Restore from dump; regenerate schema |
| 3 | `document_id=3` demo placeholder hash/size | Low | Correct when convenient |
| 4 | Faculty demo email in earlier test did not exist | None (test artifact) | Used real faculty account |
| 5 | Legacy `admin_user_management.php` redirect | None (intentional) | Keep |

---

## 11. Conclusion

All authentication, authorization, page rendering, document access, PAOS
integrity, workflow, accounting and security-control tests pass. The only
failures are the documented pre-existing schema drift, which does not affect the
live system's current data.
