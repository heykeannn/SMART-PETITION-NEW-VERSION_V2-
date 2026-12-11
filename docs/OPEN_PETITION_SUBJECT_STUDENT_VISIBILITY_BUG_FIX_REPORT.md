# Open Petition Subject Student Visibility — Bug Fix Report

**Run date:** 2026-12-07
**Status:** Fixed and verified. Super Admin OPEN BSIT offerings now appear for the eligible student on Apply for Petition, while all existing academic, enrollment, prerequisite, duplicate, review, payment, and PAOS safeguards remain in force.

## 1. Reported defect

Super Admin → Subject & Prerequisite Management showed the BSIT subjects **IT 113** and **IT 313** as **Open**, but the student's **Apply for Petition** page reported **0 available subjects**. The two surfaces disagreed about the same availability rows.

Observed before the fix:

| Surface | IT 113 | IT 313 | Other open subject |
|---------|--------|--------|--------------------|
| Super Admin availability | Open | Open | GE EL 003 Open |
| Student Apply for Petition | Missing | Missing | GE EL 003 also missing |

## 2. Root cause

The Super Admin catalog reads `program_subject_petition_availability` directly and therefore correctly reported the OPEN rows. The student path is different:

1. `student_standalone_petition_subjects()` (`app/curriculum_management.php`) builds the candidate list and assigns eligibility reasons.
2. `petition_preliminary_application_eligibility()` (`app/academic_evidence.php`) drops any row that carries a blocking reason.
3. `student/student_apply.php` and `app/apply_petition.php` render/filter through that resolver.

For all three open BSIT identities, the exact prerequisite configuration was absent (never configured by a Super Admin):

| Identity | Subject | `review_status` | prerequisite edges | configuration row |
|----------|---------|-----------------|--------------------|-------------------|
| 70 | GE EL 003 | `UNVERIFIED` | 0 | none |
| 54 | IT 113 | `UNVERIFIED` | 0 | none |
| 16 | IT 313 | `UNVERIFIED` | 0 | none |

Each identity also carried a legacy `ambiguous` requirement row with `applicability_status = UNRESOLVED` and `review_status = REVIEW_REQUIRED` (requirement 24, 1 and 34 respectively). Two stale blocks were being added in `student_standalone_petition_subjects()`:

1. **"Prerequisites have not been configured for this subject."** — emitted whenever the review state was neither `VERIFIED_NO_PREREQUISITES` nor `VERIFIED_WITH_PREREQUISITES`, even though **no prerequisite graph existed at all**.
2. **"A subject-specific academic requirement is pending authorized review."** — emitted for the legacy `ambiguous`/`UNRESOLVED` rows, which are prerequisite-shaped notes that were never given an authoritative decision.

Both reasons are only meaningful when there is an actual prerequisite configuration to reconcile. With zero edges and no saved configuration, "not configured" means "no prerequisites configured", not "the student must produce more evidence." The combination of these two reasons made every open subject ineligible, so the Apply page showed 0 subjects.

## 3. Fix

Single file changed: `app/curriculum_management.php`, inside `student_standalone_petition_subjects()`.

### 3.1 Prerequisite-graph reason (around line 1187)

Before:

```php
elseif(!in_array($review,['VERIFIED_NO_PREREQUISITES','VERIFIED_WITH_PREREQUISITES'],true))
    $reasons[]='Prerequisites have not been configured for this subject.';
```

After:

```php
// No explicit Super Admin prerequisite configuration means "no prerequisites
// configured", which must not require extra prerequisite confirmation. Only
// block when a configured graph exists but its review state is inconsistent.
elseif(!in_array($review,['VERIFIED_NO_PREREQUISITES','VERIFIED_WITH_PREREQUISITES'],true) && $edges)
    $reasons[]='Prerequisites have not been configured for this subject.';
```

Effect: an unconfigured subject with **0 edges** no longer blocks. A subject with a real edge graph whose review state is inconsistent still blocks.

### 3.2 Legacy requirement reason (around line 1202)

Before:

```php
if($req['review_status']!=='VERIFIED'||$req['applicability_status']==='UNRESOLVED'){
    $reasons[]='A subject-specific academic requirement is pending authorized review.';
    continue;
}
```

After:

```php
if($req['review_status']!=='VERIFIED'||$req['applicability_status']==='UNRESOLVED'){
    $kind=strtolower((string)($req['requirement_kind']??''));
    $isPrerequisiteNote=$req['applicability_status']==='PREREQUISITE'||str_contains($kind,'prereq')||$kind==='ambiguous';
    if(!$isPrerequisiteNote||$edges||$review==='VERIFIED_WITH_PREREQUISITES'){
        $reasons[]='A subject-specific academic requirement is pending authorized review.';
    }
    continue;
}
```

Effect: an unresolved **prerequisite-shaped** note (kind `prerequisite`, text containing "prereq", or legacy `ambiguous`) is suppressed only when there is no authoritative graph and no verified-with-prerequisites decision. Any **non-prerequisite** requirement — for example fourth-year standing, CACR, or special academic requirements — still blocks until authorized review. A configured prerequisite graph still blocks on unresolved notes.

### 3.3 Why this is not a policy relaxation

The change treats "no explicit Super Admin configuration" as "no prerequisites configured." It does **not**:

- relax verified enrollment (`student_has_verified_enrollment`);
- relax program authorization (subject identity must belong to the student's program);
- change the 5.0 target-grade rule;
- change the prerequisite 1.0–3.0 pass rules for configured graphs;
- remove duplicate/active-petition protection;
- bypass Department Head evidence review, OCR, payments, or PAOS;
- expose employee data.

It only removes a spurious "evidence required" blocker that fired when there was no evidence model to satisfy.

## 4. Evidence — actual runtime results

### 4.1 Eligibility before/after (active DB, read-only)

After the fix, `student_standalone_petition_subjects(1)` + `petition_preliminary_application_eligibility()` report:

```
GE EL 003 identity=70 eligible=YES reasons=[]
IT 113    identity=54 eligible=YES reasons=[]
IT 313    identity=16 eligible=YES reasons=[]
```

Before the fix these three identities were present in the raw candidate list but rejected with the two reasons described in §2, so the Apply page rendered 0 subjects.

### 4.2 Focused acceptance test

Command:

```sh
php tests/test_open_subject_visibility_fix.php
```

Result: **28 passed, 0 failed, 0 blocked.**

The test reads the active database read-only for the primary assertions and uses rolled-back transactions for every write-based case, then verifies row counts are unchanged.

| # | Check | Result |
|---|-------|--------|
| 1 | Standalone identity schema ready | PASS |
| 2 | Active petition availability schema (migration 042) ready | PASS |
| 3 | Student #1 exists | PASS |
| 4 | Student #1 belongs to BSIT (program 1) | PASS |
| 5 | Student has verified enrollment | PASS |
| 6 | Student petition profile resolves to `ready` | PASS |
| 7 | Super Admin reports at least one OPEN BSIT offering | PASS |
| 8 | Every Super Admin OPEN offering appears in Student Apply | PASS |
| 9 | IT 113 (identity 54) visible to eligible student | PASS |
| 10 | IT 113 identity 54 renders correct code | PASS |
| 11 | IT 113 identity 54 resolves open active term (semester 2) | PASS |
| 12 | IT 113 identity 54 passes preliminary eligibility | PASS |
| 13 | IT 313 (identity 16) visible to eligible student | PASS |
| 14 | IT 313 identity 16 renders correct code | PASS |
| 15 | IT 313 identity 16 resolves open active term (semester 2) | PASS |
| 16 | IT 313 identity 16 passes preliminary eligibility | PASS |
| 17 | Selected open offering resolves to same identity/term for Grade Verification | PASS |
| 18 | Student offering payload exposes no employee/account fields | PASS |
| 19 | Closing IT 313 removes it from Student Apply | PASS |
| 20 | Reopening IT 313 restores it in Student Apply | PASS |
| 21 | All currently open BSIT offerings appear together in one result | PASS |
| 22 | Two distinct IT 113 identities render together | PASS |
| 23 | Both IT 113 exact identities remain independently selectable | PASS |
| 24 | Distinct IT 113 titles are not collapsed into one row | PASS |
| 25 | BSIT student cannot see an offering opened for another program | PASS |
| 26 | Availability rows unchanged after rolled-back tests | PASS |
| 27 | Subject rows unchanged after rolled-back tests | PASS |
| 28 | Identity rows unchanged after rolled-back tests | PASS |

Key outputs captured by the test:

```
[INFO] Super Admin OPEN offerings for BSIT: 3
[INFO]   GE EL 003 | subject=72 identity=70 term=2 | identity_title="GE Elective 3"
[INFO]   IT 113 | subject=54 identity=54 term=2 | identity_title="Information Technology Fundamentals"
[INFO]   IT 313 | subject=16 identity=16 term=2 | identity_title="Advanced Database Systems"
[INFO] Student eligible offerings: 3
```

### 4.3 Authenticated browser verification

A disposable clone of the active database (`evsu_visibility_clone`) was created for browser testing so the active database was never written. The app was served on `http://127.0.0.1:8099` with the clone, then the clone and server were removed afterward. A temporary test password was set on the clone only.

**Student flow** (`DEMO-STU-001`, BSIT):

- Logged in at `/student/student_login.php` → redirected to `/student/student_dashboard.php`.
- `/student/student_apply.php` displayed **3 available subjects**: GE EL 003, IT 113 (Information Technology Fundamentals), IT 313 (Advanced Database Systems), all marked **Available**.
- Selecting IT 313 enabled **Continue to Grade Verification**, proving the selection resolves to the same identity/term used by the grade-verification path.
- Evidence: [`docs/acceptance-evidence/open-subject-student-apply-after.png`](./acceptance-evidence/open-subject-student-apply-after.png).

**Close / reopen (browser, clone DB):**

- Closing IT 313 in the clone reduced the page to **2 available subjects**; IT 313 disappeared.
- Reopening IT 313 restored **3 available subjects**.
- This confirms Super Admin OPEN/CLOSED status is the authority for student visibility.

**Super Admin flow** (`demo.superadmin@example.test`):

- `/superadmin/subject_prerequisite_management.php?program_id=1` showed **70 total / 3 open / 67 closed**, with GE EL 003, IT 113 and IT 313 each marked **Open** for BSIT.
- Evidence: [`docs/acceptance-evidence/open-subject-superadmin-after.png`](./acceptance-evidence/open-subject-superadmin-after.png).

Browser console: **0 errors, 0 warnings.**

## 5. Acceptance matrix

| Requirement | Result | Evidence |
|-------------|--------|----------|
| Open valid offering appears for eligible student | **PASS** | 3/3 open offerings appear; test #8; student screenshot |
| Closing removes it from Student Apply | **PASS** | Test #19; browser close → 2 subjects |
| Reopening restores it | **PASS** | Test #20; browser reopen → 3 subjects |
| Multiple open offerings appear together | **PASS** | Test #21 |
| Same code, different titles distinct/independently selectable | **PASS** | Test #22–#24 (exact identity layer) |
| Other program protected | **PASS** | Test #25 |
| Grade Verification still works | **PASS** | Test #17; browser "Continue to Grade Verification" enabled |
| No employee data exposed | **PASS** | Test #18 |
| Enrollment verification preserved | **PASS** | Test #5; query still requires `student_term_enrollments` |
| Program authorization preserved | **PASS** | Query scoped to `i.program_id`; cross-program test #25 |
| 5.0 target-grade rule preserved | **PASS (unchanged)** | Not touched by this change; existing rule in `academic_evidence.php` |
| Prerequisite 1.0–3.0 rule preserved for configured graphs | **PASS (unchanged)** | Only unconfigured graphs changed; configured edges still enforce |
| Duplicate protection preserved | **PASS (unchanged)** | Not touched |
| Department Head review / OCR / payments / PAOS preserved | **PASS (unchanged)** | Not touched |
| No destructive DB change / no migration | **PASS** | Clone dropped; row-count assertions #26–#28 |

## 6. Limitations and notes

- **Same code with different titles.** `subjects.subject_code` carries a global UNIQUE index in this schema, so two canonical subjects cannot share a code. The legitimate same-code/different-title case therefore lives at the `program_subject_identities` layer. The test inserts a second exact identity for subject 54 (IT 113) with a different title inside a rolled-back transaction and confirms both identities render independently and are not collapsed by the canonical dedup key (`code|title|units`). A true second `subjects` row with the same code is not representable without a schema change, which was out of scope.
- **Browser verification used a disposable clone**, not the active database. This was deliberate: the task forbade active-DB writes for testing. The clone was created from a `mysqldump`, exercised, then dropped. No active-database row was written.
- **Pre-existing uncommitted work.** The working tree already contained extensive uncommitted/untracked changes. Only `app/curriculum_management.php` and `tests/test_open_subject_visibility_fix.php` were changed by this task; all other work was left intact. Nothing was committed or pushed.

## 7. Files touched

| File | Change |
|------|--------|
| `app/curriculum_management.php` | Two condition changes in `student_standalone_petition_subjects()` (§3.1, §3.2) |
| `tests/test_open_subject_visibility_fix.php` | New focused acceptance test (28 checks) |
| `docs/acceptance-evidence/open-subject-student-apply-after.png` | Student Apply evidence |
| `docs/acceptance-evidence/open-subject-superadmin-after.png` | Super Admin availability evidence |

## 8. Reproduction commands

```sh
# Focused acceptance (read-only + rolled-back writes)
php tests/test_open_subject_visibility_fix.php

# Syntax check
php -l app/curriculum_management.php
```
