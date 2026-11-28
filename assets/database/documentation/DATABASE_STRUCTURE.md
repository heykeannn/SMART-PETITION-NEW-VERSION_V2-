# Database structure

The canonical schema is
[`../schema/current_schema.sql`](../schema/current_schema.sql). It targets
MariaDB 10.4+ / MySQL 8.0.16+ and contains 28 tables for the current PHP
application.

## Table groups

### Version and configuration

| Table | Purpose |
| --- | --- |
| `schema_versions` | Records the schema/migration versions known to a database. |
| `system_settings` | Persistent key/value application settings; seeded with `require_evsu_email=1`. |

### Identity and access

| Table | Purpose |
| --- | --- |
| `users` | One account per person: unique email, optional employee username, password hash, role, active flag, auth version, forced-password-change flag. |
| `students` | One student profile per user: student number, name (including optional middle name), program, year level. |
| `employees` | One employee profile per user: employee number, name, optional department. |
| `faculty_profiles` | Faculty-specific data linked one-to-one to an employee: academic rank, optional hourly rate, external load count. |
| `official_student_roster` | Optional registration allow-list keyed by student number and unique email. |
| `student_otps` | Hashed, expiring, single-use login, registration, and password-reset challenges with attempt counts. |
| `auth_rate_limits` | Persistent counters for login/OTP throttling. |

### Academic structure

| Table | Purpose |
| --- | --- |
| `departments` | Colleges/departments with unique code and name. |
| `programs` | Degree programs belonging to a department, with category, sort order, and active flag. |
| `semesters` | Academic year and term, active flag, and petition window. |
| `subjects` | Subject catalog with code, title, units, owning department, and active flag. |
| `subject_programs` | Many-to-many mapping of subjects to programs. |
| `subject_offerings` | Subject/term availability, whether petitions are accepted, and the compatibility `min_petitioners` value. |
| `student_term_enrollments` | Verified enrollment of a student in a term, with status. |

### Petitions and approvals

| Table | Purpose |
| --- | --- |
| `petition_groups` | One subject/term petition group, unique reference, overall status, and optional faculty assignment fields. |
| `petitions` | An individual student's petition within a group, declared grade, reason, and status. A generated `active_student_id` prevents duplicate active petitions for the same student/subject/term. |
| `petition_group_members` | Links a petition to its group/student membership. |
| `petition_documents` | Private document metadata, upload hash, OCR state, and staff verification. |
| `petition_approvals` | Ordered approval steps for a group: role, optional approver, status, remarks, and action time. |
| `petition_administrative_actions` | Super Admin administrative cancellations, with original status, reason, and actor. |

### Finance

| Table | Purpose |
| --- | --- |
| `group_assessments` | Instructor/group fee calculation: rate basis, rate, teaching hours, total, student count, draft/issued state, and preparer/publisher. |
| `fee_assessments` | Per-petition fee assessment with revision number, amount, currency, status, and issuer. A generated `current_petition_id` allows only one current issued assessment per petition. |
| `payments` | Payment attempts/receipts tied to a fee assessment, with provider transaction ID, idempotency key, status, and verification time. |

### Faculty assignment, notifications, and audit

| Table | Purpose |
| --- | --- |
| `faculty_subjects` | Optional subject-qualification mapping for faculty assignment. |
| `notifications` | Persistent per-user notifications with a unique `(user_id, event_key)` key and read state. |
| `audit_logs` | Append-oriented activity log with actor, action, entity, optional details, IP address, and time. |
| `role_migration_011_backup` | Migration artifact created by `011_superadmin_role_permissions.sql`; retained for audit/reversal. It exists in the active database but is not created by a fresh schema import. |

## Key relationships

- `users` is the identity root. `students.user_id` and `employees.user_id` are
  unique one-to-one references. `faculty_profiles.faculty_id` references
  `employees.employee_id`.
- `departments` owns `programs`, `subjects`, and optional employee department
  assignments.
- `programs` owns `students`; `subject_programs` maps subjects to programs.
- `subject_offerings` joins `subjects` and `semesters`; petition groups reference
  that pair. `petitions` also require a verified `student_term_enrollments` row
  for the student and term.
- `petition_groups` is unique per subject/term. `petitions` belong to a group,
  student, subject, and semester; `petition_group_members` links the petition to
  the group/student pair.
- `petition_documents` belongs to a petition and records staff verification.
- `petition_approvals` belongs to a group and is ordered by `sequence_no`.
- `fee_assessments` belongs to a petition and is issued by an employee.
  `payments` belongs to a fee assessment. `group_assessments` belongs to a
  group, references the assigned faculty member, and can be linked from
  `fee_assessments.group_assessment_id`.
- `notifications` may reference a user, group, and petition.
  `audit_logs.actor_user_id` references a user. `petition_administrative_actions`
  references the group and the acting user.
- `faculty_subjects` references `faculty_profiles` and `subjects`; deleting
  either cascades the qualification row.

Foreign keys generally retain history rather than cascading through petitions,
payments, or approvals. Deactivate or cancel records instead of deleting them.

## User roles

| Role | Responsibility |
| --- | --- |
| `student` | Registers, authenticates, submits petitions, uploads evidence, and views assessments/payments. |
| `department_head` | Reviews petitions at the first approval stage and manages department instructors. |
| `faculty` | Faculty profile/assignment role used by management screens. |
| `superadmin` | Manages accounts, academic setup, reports, and administrative cancellation. Super Admin monitors petitions but is outside the approval workflow and cannot make approval decisions. |
| `accounting` | Prepares group/instructor assessments and reviews the accounting approval stage. |
| `campus_director` | Approval stage after accounting. |
| `vpaa` | Approval stage after the campus director. |
| `university_president` | Final approval stage. |

## Petition approval workflow

The application's `APPROVAL_ROLES` constant defines five ordered stages:

1. `department_head`
2. `accounting`
3. `campus_director`
4. `vpaa`
5. `university_president`

The stage order is stored in `petition_approvals.sequence_no`. A decision must
match the next permitted stage and the actor's role. Rejections require remarks.
Super Admin can monitor, report, and administratively cancel, but is deliberately
excluded from the five approval roles.

## Accounting and payment relationships

`group_assessments` captures the instructor/group calculation (rate basis,
rate amount, teaching hours, total amount, and student count) and its
draft/issued state. `fee_assessments` records the per-petition amount and
revision, and may link to a group assessment. `payments` records provider and
idempotency data against a fee assessment. The schema does not store card
numbers or plaintext credentials.

Balances should be derived as the issued amount due minus verified receipts.
Browser-supplied amounts must not be trusted, and pending/failed/voided receipts
must not count as paid.

## Notifications and audit logging

`notifications` stores a durable in-app inbox, including read state and a unique
event key per user to prevent duplicate delivery. `audit_logs` records actor,
action, entity, optional details, IP address, and timestamp. The application
should treat audit rows as append-only and must never store passwords, OTPs, or
document contents in them.

## Related documentation

- [Migration history](MIGRATION_HISTORY.md)
- [Installation guide](INSTALLATION_GUIDE.md)
- [Active database audit](DATABASE_SCHEMA_AUDIT.md)
