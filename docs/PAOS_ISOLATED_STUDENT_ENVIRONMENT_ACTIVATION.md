---
title: "PAOS Isolated Student Environment Activation"
date: 2026-12-01
database: "evsu_paos_student_test_20261201"
server: "http://127.0.0.1:8099"
production_modified: false
status: "PASS"
---

# PAOS Isolated Student Environment — Activation and Login Verification

## Summary

The existing isolated student testing environment was started against the disposable
database `evsu_paos_student_test_20261201`. The pre-existing student account
`paos.test01@evsu.edu.ph` was confirmed present and email-verified, and login through
the normal student login page succeeded.

No account was registered, no OTP was bypassed, no production record was changed, and
no prerequisite code was modified.

## Verified student account

| Field | Value |
|---|---|
| Email | `paos.test01@evsu.edu.ph` |
| `user_id` | 28 |
| `student_id` / number | 13 / `PAOS-TEST-01` |
| Role | `student` |
| Active | Yes (`is_active = 1`) |
| Email verified | Yes — `email_verified_at = 2026-12-01 07:55:42` |
| Forced password change | No (`must_change_password = 0`) |

The password was **not** displayed or recorded in this report. It remains only in the
pre-existing local credential file `/tmp/opencode/paos_test_password.txt` (mode `0600`).

## Server configuration

The isolated server reuses the existing environment-override approach, so `.env` and
application source are unchanged:

```bash
DB_DATABASE=evsu_paos_student_test_20261201
APP_URL=http://127.0.0.1:8099
UPLOAD_DIR=/tmp/opencode/paos-test-uploads
SESSION_SECURE=0
session.save_path=/tmp/opencode/paos-test-sessions
```

`app/config.php` gives pre-set process environment variables precedence over `.env`, so
only this PHP process used the disposable database and isolated session/upload paths.

## Browser URL

```
http://127.0.0.1:8099/student/student_login.php
```

Login with the existing student number `PAOS-TEST-01` or email
`paos.test01@evsu.edu.ph`, plus the existing local temporary password.

## Login result

| Check | Result |
|---|---|
| `GET /student/student_login.php` | HTTP 200, normal login form with CSRF token |
| `POST` credentials (`action=login`) | HTTP 303 → `/student/student_dashboard.php` |
| Session cookie | `EVSUPETITION` issued, `HttpOnly`, `SameSite=Lax` |
| `GET /student/student_dashboard.php` | HTTP 200 |
| Displayed student | `PAOS TestStudent` |
| Isolated DB updated | `last_login_at = 2026-12-01 08:12:29` |
| Session stored in isolated path | Yes — `/tmp/opencode/paos-test-sessions` |

This confirms authentication occurred through the normal student login flow against the
isolated database.

## Start command

Foreground:

```bash
cd /opt/lampp/htdocs/SMART-PETITION-BACKUP

DB_DATABASE=evsu_paos_student_test_20261201 \
APP_URL=http://127.0.0.1:8099 \
UPLOAD_DIR=/tmp/opencode/paos-test-uploads \
SESSION_SECURE=0 \
php -d session.save_path=/tmp/opencode/paos-test-sessions \
    -S 127.0.0.1:8099 -t /opt/lampp/htdocs/SMART-PETITION-BACKUP
```

Background variant:

```bash
cd /opt/lampp/htdocs/SMART-PETITION-BACKUP

DB_DATABASE=evsu_paos_student_test_20261201 \
APP_URL=http://127.0.0.1:8099 \
UPLOAD_DIR=/tmp/opencode/paos-test-uploads \
SESSION_SECURE=0 \
nohup php -d session.save_path=/tmp/opencode/paos-test-sessions \
    -S 127.0.0.1:8099 -t /opt/lampp/htdocs/SMART-PETITION-BACKUP \
    > /tmp/opencode/paos-test-server.log 2>&1 &
```

Health check:

```bash
ss -ltnp | grep 8099
curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1:8099/student/student_login.php
```

## Stop command

```bash
pkill -f -- '-S 127.0.0.1:8099'
```

Alternatively, if the PID is known:

```bash
kill <pid>
```

Confirm the port is closed:

```bash
ss -ltnp | grep 8099 || echo "test server stopped"
```

## Production safety

| Check | Value |
|---|---|
| Production database | `evsu_petition_system` (unchanged) |
| Production users | 16 |
| `paos.test%` users in production | 0 |
| `.env` | Not modified |
| Application/prerequisite source | Not modified |
| New accounts / OTP bypass | None |
| Migrations applied | None |

Cleanup of the disposable database and isolated files remains available through the
pre-existing `tools/cleanup_paos_student_test.sh` script.

## Notes

- This activation provides the existing test environment; it does not extend the scope
  of the earlier workflow test (V1 PAOS scenario).
- Email verification is pre-existing fixture state in the disposable database; no OTP
  was requested or bypassed during this run.
