# Active Petition Subjects Synchronization Report

**Project:** Smart Petitioned Subject Management System
**Path:** `/opt/lampp/htdocs/SMART-PETITION-BACKUP`
**Database:** `evsu_petition_system` (schema version 42)
**Date:** 2026-12-07
**Scope:** Super Admin → Subject & Prerequisite Management → Active Petition Subjects, synchronized with the Student → Apply for Petition picker.

---

## 1. Executive summary

A new **Active Petition Subjects** control surface was added to Super Admin →
Subject & Prerequisite Management. It is backed by a new authoritative table,
`program_subject_petition_availability`, keyed by `(program_id, subject_id)`.
The canonical `subjects.subject_id` is the availability identity, so multiple
historical `program_subject_identities` rows that share one canonical subject
never create duplicate availability rows.

Opening a subject:

- upserts exactly one availability row to `OPEN`,
- provisions/reuses the current-term petition offering,
- reuses or creates a legitimately authorized open petition batch,
- leaves every historical offering, batch, petition, approval, financial, OCR,
  and PAOS record untouched.

Closing a subject flips the one availability row to `CLOSED` and removes the
subject from the student picker and from direct POST validation. Reopening
restores availability without another manual offering step. Existing petitions
continue through their workflow unchanged.

The implementation is deployed to the live database (schema version 42). All 70
canonical BSIT subjects were seeded `CLOSED`, which is intentional and matches
the pre-existing live condition: before this change, **0 subjects were actually
submittable** because no petition batch was open after department-head approval.

---

## 2. Architecture before and after

### 2.1 Before

```
Student picker query
  └─ program_subject_identity_offerings
        accepts_petitions = 1
        is_regular_offered = 0
        active term + open global petition window
        verified enrollment
  └─ (submit time) petition_open_batch()
```

Problems:

- The offering flag `accepts_petitions` was the de-facto availability switch,
  but it is a per-identity-offering row, not a canonical subject decision.
- Duplicate identity rows for one canonical subject could disagree.
- There was no single place a Super Admin could see or control canonical
  availability per subject with an Open/Closed state.
- The live database listed 53 subjects to students but only 1 was actually
  eligible, and none could submit because no batch was open.

### 2.2 After

```
Super Admin → Active Petition Subjects
  └─ program_subject_petition_availability  (authoritative)
        program_id + subject_id  UNIQUE
        status OPEN / CLOSED
        opened_at/by, closed_at/by, semester_id
  └─ Open: provision current-term offering + ensure open batch
  └─ Close: status = CLOSED (history untouched)

Student picker query
  └─ program_subject_petition_availability.status = 'OPEN'   (authoritative gate)
  └─ active offering + active term + open global petition window
  └─ verified enrollment
  └─ (submit time) active_petition_subject_is_open() recheck
  └─ petition_open_batch()
```

The offering still supplies the exact term, year level, window, and historical
dependency. It is no longer a second source of truth for *whether* a canonical
subject is open.

---

## 3. Authoritative availability source

**Table:** `program_subject_petition_availability`

| Column | Meaning |
|---|---|
| `program_id`, `subject_id` | Canonical program + canonical subject identity |
| `status` | `OPEN` / `CLOSED` (single authority) |
| `semester_id` | Term the decision applies to |
| `opened_at`, `opened_by` | Audit of the last open/reopen |
| `closed_at`, `closed_by` | Audit of the last close |
| `updated_at` | Last modification |

A unique key `uq_program_subject_petition_availability (program_id, subject_id)`
guarantees one row per canonical subject.

Availability is intentionally **fail-closed**: `active_petition_subject_schema_ready()`
returns false if the table is missing, and every gate then denies availability.

---

## 4. Files and database changes

### 4.1 New files

| File | Purpose |
|---|---|
| `assets/database/migrations/042_active_petition_subjects.sql` | Creates availability table, seeds one `CLOSED` row per active program subject, records schema version 42 |
| `app/active_petition_subjects.php` | Availability service: schema readiness, current-term helper, canonical catalog, summary/filter, status mutation with CSRF/audit/transaction, offering provisioning, open-batch creation |
| `docs/ACTIVE_PETITION_SUBJECTS_SYNCHRONIZATION_REPORT.md` | This report |
| `docs/acceptance/active_petition_subjects/*.png` | Acceptance screenshots |

### 4.2 Modified files

| File | Change |
|---|---|
| `app/curriculum_management.php` | `student_standalone_petition_subjects()` and the curriculum picker require an `OPEN` canonical availability row; the legacy `accepts_petitions=1` gate was removed from the student listing |
| `app/petitions.php` | `petition_submission_blocker()` rechecks `active_petition_subject_is_open()` at submit time |
| `superadmin/subject_prerequisite_management.php` | New Active Petition Subjects section: summary counts, search + status filter, 7-column table, Open/Close/Reopen action, EVSU-styled confirmation dialog, Manage Subject link; `set_active_petition_status` POST handler with CSRF |
| `assets/js/subject_prerequisite_management.js` | Confirmation dialog behavior: copy per action, focus return, backdrop/Escape handling, danger styling for Close |
| `assets/css/subject_prerequisite_management.css` | Maroon/white responsive styling for the section, cards, filters, table, dialog, mobile layout |
| `assets/database/documentation/MIGRATION_HISTORY.md` | Documents migration 042 |
| `assets/database/schema/current_schema.sql` | Documents the new table and schema version 42 |

### 4.3 Database changes

```sql
CREATE TABLE program_subject_petition_availability (
  availability_id INT AUTO_INCREMENT PRIMARY KEY,
  program_id INT NOT NULL,
  subject_id INT NOT NULL,
  status ENUM('OPEN','CLOSED') NOT NULL DEFAULT 'CLOSED',
  semester_id INT DEFAULT NULL,
  opened_at DATETIME NULL, opened_by INT NULL,
  closed_at DATETIME NULL, closed_by INT NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_program_subject_petition_availability (program_id, subject_id),
  ...foreign keys to programs, subjects, semesters, users...
);
```

Migration 042 seeds:

```sql
INSERT INTO program_subject_petition_availability (program_id, subject_id, status)
SELECT DISTINCT i.program_id, i.subject_id, 'CLOSED'
FROM program_subject_identities i
JOIN subjects s ON s.subject_id = i.subject_id AND s.is_active = 1
ON DUPLICATE KEY UPDATE subject_id = VALUES(subject_id);
```

No offerings, batches, petitions, approvals, OCR rows, or placements are created
by the migration.

---

## 5. Synchronization behavior

### 5.1 Open

`active_petition_set_status($programId, $subjectId, 'open')`:

1. Verifies the actor is Super Admin.
2. Resolves the canonical subject linked to the program and the current active term.
3. Selects one representative identity deterministically (verified identity,
   verified prerequisites, existing offering for the term, historical usage, then
   oldest identity as a stable tie-break). Other identities are never merged or deleted.
4. Provisions or updates the offering for the current term
   (`accepts_petitions=1`, `is_regular_offered=0`). Year level comes from the
   offering, then any existing offering, then a verified curriculum placement,
   then a safe default of 1. Minimum petitioners comes from the existing offering
   or defaults to 1.
5. Upserts the one availability row to `OPEN`.
6. Reuses an open batch if one exists, otherwise inserts a legitimate `pending`
   batch with a generated reference and audits `petition_batch_created`.
7. Audits `active_petition_subject_opened`.

### 5.2 Close

1. Upserts the availability row to `CLOSED` with `closed_at`/`closed_by`.
2. Sets `accepts_petitions=0` only on the current-term offering (historical terms
   untouched).
3. Audits `active_petition_subject_closed`.
4. Does not modify petitions, groups, approvals, assessments, payments, PAOS, or evidence.

### 5.3 Reopen

Same path as Open. It reuses the existing current-term offering and existing open
batch rather than creating duplicates, and clears `closed_at`/`closed_by`.

### 5.4 Student side

- The picker query requires `program_subject_petition_availability.status='OPEN'`
  for the student's program and the canonical subject.
- It still requires: active program, active canonical subject, exact identity,
  active term within the global petition window, `is_regular_offered=0`, and a
  verified enrollment.
- Eligibility badges, prerequisite checks, OCR evidence, target grade 5.0,
  duplicate-petition prevention, and batch rules are unchanged.
- A direct POST while closed is rejected server-side by
  `petition_submission_blocker()` with:
  "This subject is not open for petitions. Ask Super Admin to open it in Active
  Petition Subjects." The offering resolver also rejects it with
  "Choose an available subject for your program and active petition period."
- Existing petitions are not affected by Close.

---

## 6. Duplicate prevention

- One row per canonical subject is enforced by the unique
  `(program_id, subject_id)` key.
- Seven historical duplicate identity pairs (e.g. 45/59, 40/62, 37/65, 36/66,
  30/67, 41/69, 23/74) share the same canonical `subject_id`, so they map to one
  availability row and cannot disagree.
- Migration 040 triggers remain in place (verified: 6 triggers present after
  migration 042).
- The catalog groups all exact identities under one canonical row and labels
  multi-identity rows with "One canonical row · N exact identities preserved".
- No master subject is created, deleted, or merged by this feature.

---

## 7. Security

- Super Admin-only action enforced inside `active_petition_set_status()`; a
  student session attempting the action is denied.
- CSRF token required on the POST (`check_csrf()` and `csrf_field()`).
- Server-side validation of program, subject, active status, action, and term.
- Availability rechecked at submission, not only at listing.
- Transactions with `FOR UPDATE` locks on program and offering rows.
- Audit log entries for open, close, reopen, and auto-created batches.
- Financial, approval, and PAOS records are never touched.

---

## 8. Actual test results

### 8.1 Environment

- Isolated database: `evsu_aps_test_20261207`, cloned from live, migration 042 applied.
- Isolated DB account: `aps_test` (ALL on that schema only).
- App server: `http://127.0.0.1:8111` with `APP_ENV=test`, isolated upload/session dirs.
- Super Admin: `demo.superadmin@example.test`; Student: `DEMO-STU-001` (student_id 1).
- Live database was not used for mutation testing before deployment.

### 8.2 Service-level results (PHP, isolated DB)

| Case | Result |
|---|---|
| Migration 042 applied | 70 availability rows, schema version 42 |
| Initial summary | `{"total":70,"open":0,"closed":70}` |
| Open CCNA 213 | `{"status":"OPEN","identity_id":33,"semester_id":2,"group_id":29}` |
| Summary after open | `{"total":70,"open":1,"closed":69}` |
| Catalog row after open | `OPEN`, `2025-2026 — Summer`, year 1, "Accepting petitions", batch present, action `Close` |
| Student picker after open | 1 visible row; CCNA 213 eligible |
| Student picker after close | 0 visible rows |
| Submission blocker while closed | "This subject is not open for petitions. Ask Super Admin to open it in Active Petition Subjects." |
| Offering resolver while closed | rejected: "Choose an available subject for your program and active petition period." |
| Reopen | row still 1, status `OPEN`, blocker empty, student row 1 |
| Duplicate Open twice | avail_rows = 1, group count unchanged (2), same group returned |
| Unauthorized (student session) | denied: "Only Super Admin may change active petition subjects." |
| Close and existing records | petitions 9 → 9, groups 13 → 13 |
| Availability rows after close | exactly 1 for (program 1, subject 33), status `CLOSED` |
| Final totals | total_avail 70, open 1, closed 69 |
| OCR records | 2 → 2 (unchanged) |
| Prerequisite reviews | 80 → 80 (unchanged) |
| Migration 040 triggers | 6 present |
| Petitions | 9 (unchanged) |

### 8.3 Browser acceptance (Playwright)

| Case | Result |
|---|---|
| Super Admin login | Passed |
| Active Petition Subjects renders with summary cards (70 total / 0 open / 70 closed) | Passed |
| Search "CCNA 213" + status Open filter | Passed, exactly one row |
| Close action opens EVSU-styled confirmation dialog | Passed |
| Confirm Close | Passed; toast "Active petition subject closed. Existing petitions were not changed."; summary 0 open / 70 closed; row shows `Closed by Super Admin`; action becomes `Reopen` |
| Student Apply for Petition after Close | Passed; `0 available subjects`, "No petitionable subject offerings are currently available for BSIT." |
| Direct POST while closed (`check_grade_record`, subject 33) | Passed; HTTP 422, "Choose an available subject for your program and active petition period." |
| Reopen from dialog | Passed; toast "Active petition subject reopened. Open batch #29 is ready."; summary 1 open |
| Student picker after Reopen | Passed; `1 available subject`, CCNA 213 / Introduction to Networks shown |
| Search "IT 303" (closed subject) | Passed; `0 available subjects`, "No subjects match your search." |
| Manage Subject link from active row | Passed; opens Manage Subject modal for identity 33 |
| Mobile 390×844 layout | Passed; cards stack, filters stack, table scrolls horizontally |

### 8.4 Screenshots

| Before / state | File |
|---|---|
| Close confirmation dialog (desktop) | `acceptance/active_petition_subjects/01-close-confirmation-desktop.png` |
| Active table, one subject open (desktop) | `acceptance/active_petition_subjects/02-active-table-desktop.png` |
| Active table (mobile 390×844) | `acceptance/active_petition_subjects/03-active-table-mobile.png` |
| Student picker with subject open | `acceptance/active_petition_subjects/04-student-picker-open.png` |
| Open confirmation dialog (desktop) | `acceptance/active_petition_subjects/05-open-confirmation-desktop.png` |
| Student picker after subject closed (0 available) | `acceptance/active_petition_subjects/06-student-picker-closed.png` |

---

## 9. Deployment status

- Backup created before deployment:
  `/home/kean/.local/share/evsu/migration_backups/evsu_petition_system_before_active_petition_subjects_20261207_0332.sql.gz`
  SHA-256 `214f4f98fb0538d609208e8e5f6daf7b01c766a7d087897a198e533b5e35182e`
  (mode 0600).
- Migration 042 applied to live `evsu_petition_system`.
- Live verification:
  - schema version = 42
  - availability rows = 70
  - open = 0, closed = 70
  - migration 040 triggers = 6
  - petitions = 9 (unchanged)
  - offerings = 61 (unchanged)
  - `active_petition_subject_catalog(1)` → total 70, open 0, closed 70
  - `student_curriculum_petition_subjects(1,true)` → 0 visible (fail-closed)
- The live page loads and reports schema ready through the read-capable app
  account.

---

## 10. Limitations and remaining blockers

1. **Academic standing / academic range authority is not implemented.** The
   student list preserves the existing program, term, window, enrollment, and
   eligibility checks, but there is no separate "academic standing" or
   "academic range" record to enforce. This must be implemented as its own
   feature; it was not fabricated here.
2. **Current-term selection is deterministic, not academic-calendar-authoritative.**
   The demo database has several active semesters. `active_petition_current_term()`
   selects the newest active term by `academic_year DESC`, then semester order
   (`Summer`, `Midyear`, `2nd Semester`, `1st Semester`), then `semester_id DESC`.
   In the current data this resolves to semester 2 (2025-2026 Summer). A future
   change should designate one authoritative active term explicitly.
3. **Initial state is fully closed.** All 70 canonical subjects are seeded
   `CLOSED`, so students see no subjects until Super Admin opens at least one.
   This reflects the real pre-deployment condition, not a regression.
4. **Year-level fallback defaults to 1** when no offering or verified placement
   exists. This keeps the subject openable but should be reviewed by the academic
   office for subjects whose true placement is unknown.
5. **The legacy offering checkbox remains in Manage Subject.** It is no longer
   authoritative for student listing; availability now controls the gate. The
   checkbox is still written for compatibility and historical tooling.
6. **A subject with no exact program identity cannot be opened.** The table shows
   "Identity required" and the action is disabled; Super Admin must save Subject
   Details first.
7. **Global petition window and batch rules still apply.** Opening a subject does
   not bypass the petition window; if the window is closed, students still cannot
   submit until it opens.
8. **Automated regression suite was not run in full.** Only the focused PHP and
   Playwright acceptance cases above were executed; unrelated suites were not
   re-run in this session.

---

## 11. Rollback procedure

Rollback must revert both schema and code, because removing the table alone makes
the availability gate fail open in the current code.

```bash
# 1) Restore code files to their pre-feature state (or git checkout the specific files).
# 2) Drop the new table and ledger row.
mysql -uroot evsu_petition_system <<'SQL'
DROP TABLE IF EXISTS program_subject_petition_availability;
DELETE FROM schema_versions WHERE version = 42;
SQL

# 3) Or restore the verified pre-deployment backup:
gunzip -c /home/kean/.local/share/evsu/migration_backups/evsu_petition_system_before_active_petition_subjects_20261207_0332.sql.gz \
  | mysql -uroot evsu_petition_system
```

After rollback, the student picker returns to the previous
`accepts_petitions=1` offering behavior. No historical offering, batch,
petition, approval, financial, OCR, or PAOS record is deleted by the feature, so
data rollback only affects the new availability table.

---

## 12. Conclusion

The Active Petition Subjects feature is implemented, migrated, and deployed to
the live database. It provides a single canonical availability source, keeps the
student picker synchronized (open → visible; closed → hidden and POST-rejected;
reopen → visible again), preserves duplicate-identity history and migration 040
guards, and leaves financial/approval/PAOS records untouched. The remaining
academic-standing/range authority is documented as an explicit future blocker
rather than simulated.
