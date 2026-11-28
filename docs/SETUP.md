# Database and login setup

## Academic Setup and optional registration roster

System administrators configure semesters, subject offering flags and verified
student term enrollments under **Management > Academic Setup**. CSV enrollment
imports require the exact header
`student_number,semester,year_level,program_code`; use a semester value such as
`2026-2027|1st Semester`. Uploading creates a preview only. Valid rows are saved
only after the administrator confirms the preview, and unregistered student
numbers never create accounts.

The optional official registration roster requires
`assets/database/migrations/009_official_student_roster.sql`. Review it and back
up the database before applying it. Until the table exists, or while it contains
no rows, student registration retains the existing email-domain and OTP rules.
Once it contains a row, new registration requires an active exact student-number
and email match. Existing student password setup remains unchanged.

## Before real deployment

- Copy `.env.example` to `.env`, configure it on the server, and never share or
  commit `.env`.
- Generate a unique `APP_KEY` with
  `C:\xampp\php\php.exe tools/setup.php key`. Changing `APP_KEY` invalidates
  pending OTP codes because their verification hashes use that key. PHP sessions
  are stored separately, so invalidate active sessions during the same rotation
  by clearing the server-side session store or incrementing account
  `auth_version`; then require users to sign in again.
- Change the database and SMTP passwords from all development or shared values.
- Keep `.runtime/`, uploaded documents, backups, SQL dumps, ZIP files and other
  archives outside Apache's document root and outside the project folder.
- Review demo identities with
  `C:\xampp\php\php.exe tools/list_demo_accounts.php`, then deactivate them with
  `C:\xampp\php\php.exe tools/list_demo_accounts.php --deactivate --confirm`.
  This deactivates accounts and invalidates their sessions; it never deletes users.
- Set `APP_ENV=production`. Confirm the deployed Apache `<Directory>` block uses
  `AllowOverride All`, because the project's `.htaccess` access restrictions do
  not apply when overrides are disabled.

Demo password and management seed tools run only from the CLI when `APP_ENV` is
`local` or `test` and `--confirm` is supplied. Set `DEMO_ACCOUNT_PASSWORD` only
as a temporary process environment variable; do not store it in `.env`, command
history, documentation or source control. Neither tool prints the password.

## Repair the November 22, 2026 schema gap

Back up first. From the project directory in PowerShell, use your database
administrator username in place of `root` if needed. `-p` prompts for the
password without putting it in command history. Choose a new backup filename
and confirm the command succeeded before continuing:

```powershell
& C:\xampp\mysql\bin\mysqldump.exe -h 127.0.0.1 -u root -p --single-transaction --routines --triggers --events --result-file=evsu_before_repair_20261122.sql evsu_petition_system
if ($LASTEXITCODE -ne 0) { throw 'Backup failed; stop here.' }
```

Run this one repair against the selected database (do not replay migration 007):

```powershell
& C:\xampp\mysql\bin\mysql.exe -h 127.0.0.1 -u root -p evsu_petition_system --execute="source assets/database/migrations/008_petition_group_assessment_repair.sql"
if ($LASTEXITCODE -ne 0) { throw 'Repair stopped; inspect the error before retrying.' }
```

[Migration 008](../assets/database/migrations/008_petition_group_assessment_repair.sql)
adds the missing group-assessment table, three nullable assignment columns,
nullable fee-assessment link, and the two requested named foreign keys.
The table definition includes the existing canonical indexes, checks and foreign
keys. It deliberately does not add `fk_group_assigner`, which was not in the
requested repair list. Existing records are not updated or deleted. Version 8
is recorded once, at the end. Fresh installations also record version 8.
The older reconciliation runner and validator still recognize baseline version 3
when later additive version rows exist.

Run one migration at a time. MariaDB DDL commits independently; a failed run may
leave some additions installed, and this repair can be rerun. Existing objects
are retained, not rewritten: incompatible definitions or orphaned foreign-key
values need separate investigation, not automatic data correction. Do not use
the mysql client's `--force` option, which continues after errors.

Read-only verification, with `evsu_petition_system` selected:

```sql
SHOW TABLES LIKE 'group_assessments';
SHOW COLUMNS FROM group_assessments;
SHOW COLUMNS FROM petition_groups WHERE Field IN
  ('assigned_faculty_id', 'assigned_by', 'assigned_at');
SHOW COLUMNS FROM fee_assessments WHERE Field = 'group_assessment_id';

SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE() AND (
  TABLE_NAME = 'group_assessments'
  OR (TABLE_NAME = 'petition_groups' AND COLUMN_NAME IN
    ('assigned_faculty_id', 'assigned_by', 'assigned_at'))
  OR (TABLE_NAME = 'fee_assessments' AND COLUMN_NAME = 'group_assessment_id'))
ORDER BY TABLE_NAME, ORDINAL_POSITION;

SELECT TABLE_NAME, CONSTRAINT_NAME, COLUMN_NAME,
       REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
FROM information_schema.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA = DATABASE()
  AND CONSTRAINT_NAME IN ('fk_group_faculty', 'fk_fee_group_assessment');
-- Expected: petition_groups.assigned_faculty_id -> faculty_profiles.faculty_id
-- and fee_assessments.group_assessment_id -> group_assessments.group_assessment_id.
SHOW CREATE TABLE group_assessments;
SELECT version, installed_at FROM schema_versions WHERE version = 8;
```

After backup, optional manual cleanup of the retired feature's table is:

```sql
DROP TABLE IF EXISTS student_trusted_devices;
```

This statement is not included in any automatic migration. Existing browser
device cookies are ignored. Authentication uses the normal session and account
password or OTP. Session rotation, auth-version checks, rate limits, OTP
revocation and password-reset session clearing remain in place.

After applying the repair, sign in with each relevant role and check
`student_dashboard`, `student_myPetition`, `student_payment`, `student_apply`,
`departHead_petition_groups`, `accounting_dashboard`, and `accounting_assessments`.
Also exercise password login, OTP login, registration and password reset.
Actual inbox delivery depends on the configured SMTP service.

The two login pages share one database, `evsu_petition_system`. Use
`assets/database/schema/current_schema.sql`; the legacy and v2 schemas do not match the PHP.
The full canonical schema is installed because the student dashboard also reads
petition and assessment tables immediately after login.

## Login data model

| Table | Purpose |
| --- | --- |
| `users` | Unique email, optional employee username, password hash, role, active state, session version |
| `students` | One student profile per user: student number, name, program, year level |
| `employees` | One employee profile per user: employee number, name, optional department |
| `departments`, `programs` | Academic records referenced by profiles |
| `student_otps` | Hashed, expiring, single-use OTP challenges and attempt counts |
| `auth_rate_limits` | Persistent limits for login, OTP requests and verification |
| `audit_logs` | Login and account activity, without plaintext passwords or OTPs |

Student login supports Student ID Number + password, or the existing email OTP
option. Password login requires an active student account with verified email.
Existing passwordless students use **Set up existing account password** with their
registered email and Student ID, then verify the email OTP. This cannot replace an
existing password or activate an inactive account.

Sign Up collects an approved-domain email, unique Student ID and password, sends
the existing SMTP OTP, then collects first name, last name, program and year level.
No account is created until verification and profile completion succeed together.
Profile completion expires 15 minutes after verification. Passwords require 12–72
bytes, uppercase, lowercase, a number and a special character; only hashes are
stored, including in pending server-side session data. Student IDs retain the
existing maximum of 30 characters without imposing a new numeric format.

Codes expire after five minutes, allow five attempts and cannot be reused. Resends
retain the 60-second cooldown and hourly limits. Password login permits 10 attempts
per Student ID and 50 per IP in 15 minutes. Student dashboard/application return paths are preserved. Students authenticate with their account password or email OTP.

Existing installations must apply [005_student_account_registration.sql](../assets/database/migrations/005_student_account_registration.sql)
once to their configured application database before using the updated student
authentication. It extends `student_otps` for registration challenges that precede
an account; it does not modify account records or remove foreign keys. Fresh
installations already include these columns in the canonical schema. Do not rerun
the migration after its columns have been added.

Employee login: existing active employee account + username/email + password ->
role dashboard. Supported employee roles: `department_head`, `superadmin`,
`accounting`, `campus_director`, `vpaa`, `university_president`.

## Install on a new local machine

1. Start XAMPP MySQL and Apache.
2. Copy `.env.example` to `.env`. Set database host/port/name and credentials.
3. Run `C:\xampp\php\php.exe tools/setup.php key` and put the result in `APP_KEY`.
4. Set `APP_URL` to the actual URL. For Apache's default project directory use
   `http://localhost/Smart_Petitioned_Subject_Management_System_EVSU-main`.
   For the PHP development server use `http://localhost:8000`.
5. Run `C:\xampp\php\php.exe tools/setup.php install` with a database account
   allowed to create the schema. It refuses to install over existing tables.
6. Use a dedicated application database account in `.env` with SELECT, INSERT,
   UPDATE and DELETE privileges on this database. Installation privileges are
   not needed for normal login or the account-creation command.
7. For an existing installation, back up the database and run
   `assets/database/migrations/002_phase3_faculty_management.sql` once. This adds the `faculty` role and
   `faculty_profiles` table required by Phase 3 management. Its load field is
   named `external_load_count`, matching the database naming convention. The
   migration also includes clearly marked demo records for local testing; use
   `DemoPass123!` for the sample employee accounts and remove that section for
   production deployment.
8. Run `C:\xampp\php\php.exe tools/setup.php check` to check the connection,
   login tables, account counts and presence of email settings. This does not send mail.

The installer creates no sample accounts or academic records. Do not import
multiple schema files into the same database. Back up existing data before any
separate migration; this installer is not a migration tool.

## Create accounts

Use `tools/create_account.php` from the project directory. It reads JSON from
standard input, creates the user and matching profile together, and refuses
duplicate emails, usernames or profile numbers. Replace these examples with
real records. Do not put plaintext employee passwords in SQL.

PowerShell employee example:

```powershell
$account = @{ email='employee@example.edu'; role='superadmin'; number='EMP-001'; first_name='Example'; last_name='Employee'; username='example.admin' }
$account | ConvertTo-Json -Compress | C:\xampp\php\php.exe tools/create_account.php
```

The command generates a random initial employee password and displays it once.
Use it on `/employee/employee_login.php`; employees can change their password
on `/employee/employee_changepass.php`. A department head also needs an existing
`department_id`.

Before creating a student, insert the actual department and program into
`departments` and `programs` using your database tool. Use the resulting program ID:

```powershell
$account = @{ email='student@evsu.edu.ph'; role='student'; number='STUDENT-001'; first_name='Example'; last_name='Student'; program_id=1; year_level=1 }
$account | ConvertTo-Json -Compress | C:\xampp\php\php.exe tools/create_account.php
```

The student email must belong to `STUDENT_EMAIL_DOMAINS`. No OTP is sent by account
creation. Student login is `/student/student_login.php`. Enrollment, subjects and
petition windows are needed to apply for petitions, but not to authenticate.

## Student email delivery

Configure `SMTP_HOST`, `SMTP_PORT`, `SMTP_ENCRYPTION`, `SMTP_USERNAME`,
`SMTP_PASSWORD`, `SMTP_FROM_EMAIL` and `SMTP_FROM_NAME` in `.env` for your actual
mail service. Use TLS or SSL. Do not replace OTP verification with a fixed code.
Database setup alone cannot deliver email without a working mail account.

`.env` is ignored by Git. Keep `SESSION_SECURE=0` only for local HTTP; use HTTPS
and `SESSION_SECURE=1` in deployment. Private `UPLOAD_DIR` configuration is needed
for petition documents, not for login.

## Login integration checks

```powershell
$env:LOGIN_TEST_DB_USERNAME = 'root'
$env:LOGIN_TEST_DB_PASSWORD = ''
C:\xampp\php\php.exe tests/login_database.php
Remove-Item Env:LOGIN_TEST_DB_USERNAME, Env:LOGIN_TEST_DB_PASSWORD -ErrorAction SilentlyContinue
```

The test creates and removes its own randomly named database. Its database
account needs CREATE/DROP DATABASE privileges. It uses a loopback SMTP sink,
never sends external email, and leaves the application's accounts unchanged.
It checks employee credentials/roles, inactive accounts, student OTP issuance,
expiry, attempt limits, reuse protection, duplicate-account constraints, the
registration migration, password login/setup, profile completion, session rotation,
and duplicate races. Email delivery uses a local SMTP sink; actual EVSU inbox
delivery must be checked separately with the configured mail service.
