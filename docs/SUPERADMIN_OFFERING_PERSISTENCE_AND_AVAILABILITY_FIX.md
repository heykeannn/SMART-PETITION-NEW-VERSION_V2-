# Super Admin Offering Persistence and Availability Fix

Date: 2026-12-03. Offering persistence fix implemented and focused acceptance tests passed. Production CCNA 323 term 5 remains legitimately closed because its group is approved.

## Exact root cause

Save Offering already upserted the correct composite key `(program_subject_identity_id, semester_id)`. The editor did not bind the saved record back to its controls: Minimum Petitioners was hardcoded to 1, both flag selects used their first options, and no term option was marked selected. Saved offerings were consulted only to append “configured” to term labels. No change handler loaded settings when switching terms. After saving, the selected subject/term and expanded editor were lost.

The term query ordered by descending database ID. Production term 10 is **2022–2023 First Semester**, whereas term 5 is **2024–2025 Second Semester**. Consequently, the editor selected the older term 10, and the reported minimum 5 really was saved there. This was incorrect rendering/default selection, not failed SQL persistence or missing migrations.

## Production database findings

Verified configured XAMPP MariaDB: host `keanuo-HP-EliteBook-830-G6`, port 3306, socket `/opt/lampp/var/mysql/mysql.sock`, database `evsu_petition_system`. Migrations 027/032/033 remain present; 028 remains absent. No migrations or production data/schema changes were executed.

Exact CCNA 323 identity **12**, catalog subject **12**, program **1**:

| Term | Saved settings before and after this task | Existing group |
| --- | --- | --- |
| 5: 2024–2025 Second Semester | Accept 1, regular 0, minimum **1**; updated 2026-12-02 00:57:46 | **13**, approved, minimum snapshot 1 |
| 10: 2022–2023 First Semester | Accept 1, regular 0, minimum **5**; updated 2026-12-03 03:16:02 | No exact-identity group found |

Relevant production group/schema snapshots compared identically before/after. Both offering values and update timestamps are unchanged. Existing approved petitions, PAOS documents, assessments and payments were preserved.

## Changes

- [subject_prerequisite_management.php](../superadmin/subject_prerequisite_management.php): render saved term-specific flags/minimum, retain explicit subject and term, reopen the selected editor, reject non-integer minimums/invalid flags, and redirect after committed saves with a success message. A single saved offering can select itself; multiple configurations require an explicit or previously remembered selection. Term sorting uses academic year rather than assuming IDs identify the latest year.
- [subject_prerequisite_management.js](../assets/js/subject_prerequisite_management.js): switching terms loads that term's database settings. Only an unconfigured term receives defaults 0/0/1. URL parameters retain refresh selection. Browser storage remembers only the selected term ID, scoped to user and exact identity, across logout/login; it never stores offering settings. Current request data supplies all values. Existing script modification-time cache versioning remains in place.
- [standalone_subject_prerequisites.php](../app/standalone_subject_prerequisites.php): offering upsert, read-back verification and audit now commit atomically. Failure rolls back the change. Saves share the program lock used by final submissions. Unchanged-value saves are valid; success does not depend on affected-row count.
- Added focused tests: [HTTP persistence/synchronization](../tests/test_offering_persistence_http.py) and [availability/protection](../tests/test_offering_availability.php).

No CSS, layout, upload sequence, OCR, prerequisite authority, manual identity eligibility, financial logic or downstream routing changed. Student eligibility/submission code required no modification.

## Actual isolated test results

Authenticated Playwright MCP exercised normal employee login/logout, editor controls, Save Offering buttons and the Student Submit Petition button against the same project source at `127.0.0.1:8093`. Database/storage/accounts were isolated in `evsu_prereq_browser_20261203`; no real student submission was made. Tests used synthetic exact identity **81**, catalog subject **83**, code **SYN 3050**.

| Mandatory check | Actual result |
| --- | --- |
| Save minimum 5 | Passed; committed POST returned 303 and success notice |
| Refresh/reopen retains 5 | Passed; freshly loaded form displayed 5 |
| Change minimum to 3 | Passed; committed save |
| Refresh retains 3 | Passed |
| Logout/login persistence | Passed; term A, accept 1, regular 0, minimum 3 loaded after fresh login |
| Accept petitions persistence | Passed; both enabled and disabled values persisted |
| Two independent terms | Passed; A retained 1/0/3 while B changed independently from 0/1/7 to 1/0/8 |
| Database matches rendered controls | Passed; exact identity/term rows matched browser values |
| Student reads latest configuration | Passed; next request removed/reintroduced the offering after disabling/enabling, without student relogin |
| Valid open-group submission | Passed; browser POST 200, `ok:true`, petition **35**, redirect to My Petitions with visible subject |
| Approved historical group protected | Passed; synthetic group **35** stayed approved with minimum 7 despite offering minimum 8; final save rejected it |
| Duplicate prevention | Passed; Submit disabled on repeat validation; forced final POST returned 422 with the active-petition message; one petition remained |

Synthetic term A = ID 12, 2024–2025 Second Semester: minimum **1 → 5 → 3**, accept 1, regular 0. Term B = ID 13, 2022–2023 First Semester: **0/1/7 → 1/0/8**. These IDs belong only to the isolated database. New pending group **36** inherited minimum 3. Its first student could submit before reaching that threshold; minimum is not maximum capacity. Petition 35, target document **26**, and group 36 are pending; canonical prerequisite configuration **46** is retained. This synthetic submission used an explicit no-prerequisite configuration; previous target/prerequisite OCR acceptance results were reused because that implementation was unchanged.

Additional checks passed: decimal minimum rejected without modification; contradictory accept/regular flags rejected; isolated audit failure (SQLSTATE 45000) produced an error, no success notice, and rolled back the upsert; stale final submission after disabling an offering returned 422 without a partial petition; regular flag persisted; ambiguous eligible terms remained blocked. The temporary failure trigger was removed. Totals: **16 admin browser assertions, 16 focused HTTP/database checks, 10 availability checks**, plus successful student browser submission/duplicate checks. PHP/JavaScript/Python syntax and editor diagnostics passed. Browser console errors were expected 422 duplicate responses; no application JavaScript exception blocked the flow. One browser test-helper used `Response.status()` instead of the fetch `Response.status` property; correcting the helper confirmed the expected 422 and required no application change.

Screenshots: [admin persisted minimum 3](./screenshots/offering-persistence-admin.png), [student ready](./screenshots/offering-student-ready.png), [submitted My Petitions entry](./screenshots/offering-student-submitted.png). Protected test traces, SQL snapshots, fixtures and source backups: `/home/kean/evsu-offering-fix-20261203-m49Mix` (directory mode 0700). No entire regression suite or approval workflow was repeated. The temporary isolated server on port 8093 was stopped after testing; active XAMPP remains available for manual testing.

## Term resolution, synchronization and closed groups

Historical grade-evidence year/semester describe the uploaded academic record. Petition offering year/semester come from the exact identity offering, active term, open petition window and verified student enrollment. A synthetic PDF labeled 2023–2024 successfully validated target 5.0 for its student's eligible 2024–2025 offering; the historical grade term did not overwrite the selected offering term.

Student requests query current committed offerings and canonical prerequisite settings; no offering settings are cached in the session. Final submission locks and reloads the selected offering and revalidates enrollment, availability and closed/duplicate guards. The stale-request test demonstrated this existing behavior. Department Head evidence verification remains mandatory before approval.

Group 13 is resolved by **identity 12 + term 5** and is approved. Accepting petitions at the offering level does not reopen an approved group. Minimum is a threshold copied into a group at creation; changing an offering does not rewrite existing groups' snapshots or approval status. If a student qualifies for multiple accepting terms of the same exact identity, the existing picker/resolver fails closed rather than silently choosing a term.

### Supported procedure for another eligible offering

1. In **Super Admin → Management → Academic Setup** (`management.php?section=academic_setup`), create/select the genuinely intended different academic year/semester. Set its UTC petition window; use its explicit **Activate** action if inactive. Saving the semester alone does not activate it.
2. In **Subject & Prerequisite Management**, select the program and subject, open **Manage exact identity**, explicitly select that term, choose **Accept petitions**, **Regularly offered: No**, set the intended minimum, then **Save Offering**. Reopen and confirm the selected term and persisted values.
3. Verify the student's real enrollment for that term through **Academic Setup → Manual Student Enrollment** or the existing enrollment verification workflow. Retain the existing saved prerequisite configuration.
4. If several terms would otherwise be eligible for that student, explicitly stop accepting petitions for the obsolete exact-identity offering through this editor. This changes availability without reopening or deleting its historical group. Do not select an older term merely because it has no group.
5. The student reloads Student Application, uploads target 5.0 and all configured passing prerequisite evidence, and submits for Department Head review. An eligible different term with no closed group can form a new pending group through the existing transaction.

A second batch for the **same identity and same term** is not supported by the current application selection model. It would require an explicit batch identifier and agreed rules for group selection, duplicate scope and associated workflow references. No such business-rule/schema change was implemented. Production term 5 therefore remains blocked for new applications to approved group 13.

## Manual persistence check and remaining blockers

Hard-refresh the active admin page. Open CCNA 323 using `subject_prerequisite_management.php?program_id=1&search=CCNA+323&identity_id=12&semester_id=5`; it must display the actual term-5 minimum **1**, not term-10 minimum 5. If intending to change this term, save 5, refresh/reopen, then save 3 and repeat after logout/login. Switch explicitly to term 10: its separately saved minimum remains 5. These changes will not reopen group 13. Use the supported different-term procedure above for a real new application, then confirm the My Petitions entry is pending and arrange Department Head original-evidence review.

Offering persistence acceptance criteria passed. Remaining production blocker: approved CCNA 323 group 13, requiring an authorized genuinely eligible offering in another term or a separately approved same-term batch design. Real-student production submission was not attempted. No database permissions, schema creation grants, financial metadata or identity verification records were fabricated or changed.

## Rollback

Task-only source patch: `/home/kean/evsu-offering-fix-20261203-m49Mix/offering-fix.patch`. From the project directory, first run `git apply --check -R /home/kean/evsu-offering-fix-20261203-m49Mix/offering-fix.patch`; apply `git apply -R` with that same path only if the check succeeds. The check passed when this report was created. Preserve subsequent and unrelated edits. Production database rollback is unnecessary because this task did not alter production rows/schema. Synthetic records remain confined to the isolated test database. An identical report copy is saved in `/home/kean/Documents/EVSU_Knowledge/`.
