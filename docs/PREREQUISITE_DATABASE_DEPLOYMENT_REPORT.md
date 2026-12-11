# Prerequisite Database Deployment Report

## Deployment result

**DEPLOYED:** the authorized migrations 027, 032 and 033 are installed in `evsu_petition_system`. Migration 028 remains absent. Application writes are enabled again. Production schema readiness and prerequisite-editor readiness are both **true**. Live user acceptance remains pending the Super Admin's explicit configuration and authorized manual testing.

- Verified instance: XAMPP MariaDB `10.11.19-MariaDB`, host `keanuo-HP-EliteBook-830-G6`, port 3306, socket `/opt/lampp/var/mysql/mysql.sock`.
- Administrator: existing root socket access; no password request or privilege escalation was needed.
- Final deployment maintenance: **2026-12-03 01:08:01 +08:00–2026-12-03 01:08:05 +08:00**.
- No application, migration, UI, OCR, financial, payment or approval-routing source was changed. Existing unrelated working-tree changes were preserved. Only this report and its requested copy were added to the project deliverables.

## Backup, isolation and integrity

- Fresh full backup: [evsu_petition_system.pre-deployment.sql](/home/kean/evsu-prerequisite-deployment-20261203-l5X1Ol/evsu_petition_system.pre-deployment.sql); 258,649 bytes.
- SHA-256: `328bdad0d5419179208b9f1c8ea74ee379ab1f8f9c0c7ad8f4ed330406d85ef6`.
- Backup directory mode **0700**; SQL backup mode **0600**, outside the web root.
- Verified restore: `evsu_prereq_deploy_20261202_170801`. Every original table definition, row count and sorted per-record SHA-256 matched: **51 tables, 2,012 historical rows**. Trigger, routine and event inventories matched; `mysqlcheck` passed.
- Temporary `ACCOUNT LOCK` blocked new runtime-account connections. Existing requests/transactions drained; idle connections were closed. No other active-database sessions or enabled database events remained. An advisory lock serialized deployment. The original account was unlocked after verification.
- Production-account grants and credentials are unchanged. On production it retains SELECT/INSERT/UPDATE/DELETE only, with no global administrative privileges. Pre-existing grants on other isolated databases were preserved.
- Migrations replayed on the fresh restore before active DDL. Resulting definitions of all seven affected/new tables matched the previously tested restored database exactly, ignoring only auto-increment counters.
- After deployment, all **55 table definitions** matched the successful replay. Historical business records remained byte-equivalent by sorted record hashes; only the three authorized migration-history entries were added. All existing declared grades and evidence were preserved; new petition configuration references remain nullable for historical records.
- All nine new-table foreign keys, indexes, checks and petition/group identity/offering constraints match the tested schema. Foreign-key checks remain enabled. Final `mysqlcheck` passed for all 55 tables.
- No production synthetic records, prerequisite configurations, prerequisite evidence, assignments or financial metadata were inserted or changed.

Initial deployment-harness attempts stopped before active DDL while privilege-check scope and lock/reconnect handling were corrected; maintenance was released. The final run passed all preflight checks before applying migrations. Protected attempt logs are retained beside the backup.

## Migrations and dependencies

| Migration applied | SHA-256 |
|---|---|
| 027_optional_petition_declared_grade.sql | `b365cf28a8246215e43ccc3f7a43d72e280dc54c92263b32176935ed8718a115` |
| 032_petition_prerequisite_evidence.sql | `ac08f3c42d9c4fadc92a240e961313a9783f350606fe35adbed518f720b637db` |
| 033_superadmin_prerequisite_configurations.sql | `f7b144ecd39e79c44a464218d44ac7983f4a2a1b412ca65e8229ee844ebbd808` |

Existing 024–026 and 029–031 supplied the required dependencies. Migration 028 is not required by this path and was neither applied nor added to migration history. Migration 033 preserves historical 029/030 reviews without converting them into current Super Admin decisions.

Migration 027 makes `declared_grade` optional. Migration 032 creates petition prerequisite-evidence associations and document OCR claims. Migration 033 creates versioned explicit Super Admin configurations/edges, links petitions to their submitted version, and repairs the group foreign keys to enforce the exact catalog identity and offering.

The application and migration fingerprints were captured before deployment and rechecked afterward; they were unchanged. Full fingerprints and 105 successful deployment checks are retained in [deployment-results.json](/home/kean/evsu-prerequisite-deployment-20261203-l5X1Ol/deployment-results.json).

## Focused verification

| Check | Actual result |
|---|---|
| Fresh backup restore and isolated replay | Passed; original DDL/data equivalent, then tested migration DDL equivalent |
| Active integrity and migration history | Passed; only 027/032/033 added, 028 absent, 55 tables healthy |
| `petition_submission_schema_ready()` | **true**, using the unchanged production runtime account |
| `superadmin_prerequisite_schema_ready()` | **true**, using the production runtime account; the editor's disable guard is false |
| Focused authenticated synthetic HTTP checks | **22 passed**, including editor availability, saves of zero/one/two prerequisites, exact immediate student-page configuration, enabled upload metadata, and unresolved-subject blocking |
| Authenticated Playwright browser smoke | Passed in the isolated app: Edit Prerequisites opened; ordinary Save Prerequisites displayed “Prerequisites saved.”; a fresh student login immediately rendered the matching CCNA 213 evidence uploader |
| Synthetic test data integrity | No petitions/documents/proofs created by these configuration tests; original synthetic target's prerequisite selection restored through a normal explicit save |
| Live HTTP availability/authentication | Student and employee login pages returned 200; protected editor and student-application URLs returned expected 303 login redirects |
| Authenticated production save/submission | **Pending manual acceptance** with real authorized accounts; no production user was impersonated |

The isolated server runs on `http://127.0.0.1:8093` against exclusively synthetic data. Save smoke tests used synthetic identity 37; no production records were used for destructive tests.

The previous [implementation report](./SUPERADMIN_PREREQUISITE_END_TO_END_IMPLEMENTATION_REPORT.md) remains the historical source for comprehensive successful results: configuration service 19; HTTP workflow 29; submission rejection/rollback 19; schema integrity 12; reviewer authorization 5; PAOS regression 45 PASS lines; preliminary grades 13; grade parser/financial calculation suites; authenticated full downstream browser workflow. Those workflows were reused without rerunning the entire approval chain. No application or migration rewrite was needed for deployment.

Existing authenticated [desktop student](./screenshots/prerequisite-e2e-student-ready-desktop.png), [mobile student](./screenshots/prerequisite-e2e-student-ready-mobile.png), [Super Admin](./screenshots/prerequisite-e2e-superadmin-desktop.png), and [final approval](./screenshots/prerequisite-e2e-president-final.png) evidence is reused. Screenshots show synthetic isolated records. The previously documented Super Admin mobile overflow remains outside this deployment's UI scope.

## Remaining blockers and manual acceptance

1. **Explicit configuration:** live CCNA 223 is exact identity **22**, catalog subject **22**, BSIT program **1**, active offering term **7** (2023–2024, Second Semester). It has no new-style saved configuration yet. The Super Admin must explicitly save the intended zero, one or multiple prerequisites. Historical review rows are preserved but do not assign requirements automatically. No curriculum confirmation or additional academic-configuration approval is required.
2. **Academic evidence:** target 5.0 must pass preliminary screening; every configured prerequisite needs passing preliminary evidence or existing verified passing evidence. Failed/incomplete/unresolved evidence remains blocked. Department Head verification and petition approval remain mandatory.
3. **Downstream financial metadata:** live identity 22 still has 3.0 academic units and lecture/laboratory hours **0.0/0.0**. Existing Accounting classification cannot calculate an assessment from that configuration. This separate issue requires a source-backed authorized data correction; it does not block preparing a valid petition for Department Head review. No financial values were guessed.
4. Authenticated live user acceptance has not been performed. Deployment and isolated smoke acceptance passed; a complete live student-to-final-approval outcome is not claimed.

### Exact manual steps on the active application

1. Open [active employee login](http://localhost/SMART-PETITION-BACKUP/employee/employee_login.php), sign in with your authorized Super Admin account, then open [Subject & Prerequisite Management](http://localhost/SMART-PETITION-BACKUP/superadmin/subject_prerequisite_management.php?program_id=1).
2. Select BSIT, search **CCNA 223**, verify the title **Routing and Switching Essentials**, and click **Edit Prerequisites**. Choose **Yes** and select precisely the prerequisites you intend, or choose **No prerequisites required** if that is your explicit decision. Click **Save Prerequisites**. Reload and reopen to confirm persistence. No separate confirmation step is needed.
3. Log out. Open [active student login](http://localhost/SMART-PETITION-BACKUP/student/student_login.php) using your authorized student account, then [Apply for Petition](http://localhost/SMART-PETITION-BACKUP/student/student_apply.php). Select CCNA 223 for the student's eligible active term. Use the active application, rather than the synthetic port 8093.
4. Upload the student's genuine target grade record showing **5.0**. Upload genuine passing grade evidence for each saved prerequisite; an explicit no-prerequisite configuration must show no unnecessary prerequisite uploaders. Wait for preliminary validation and click **Submit Petition** once enabled. Confirm the new petition under **My Petition**.
5. Sign in as the responsible Department Head. Review the original target and prerequisite evidence, record verification, and approve only when academic requirements are satisfied. Accounting and later roles retain their existing gates; resolve the known financial metadata issue before expecting an Accounting assessment.

## Rollback

MariaDB DDL implicitly commits; a SQL transaction cannot undo these migrations.

1. Keep this protected backup and restore database. Before any recovery, stop application writes again by locking the runtime account, drain all existing sessions/transactions, and take a fresh backup of the current migrated database. Preserve/reconcile every write made after deployment.
2. Recheck the pre-deployment backup's SHA-256 against the value above and restore it into a fresh administrator-only rollback-validation database with the verified XAMPP binaries/socket. Run `mysqlcheck` and the same DDL/row equivalence checks before touching the active database.
3. For a full approved recovery, an administrator must replace the active schema with that verified **51-table** pre-deployment restore. Merely importing the old dump over the migrated database leaves the four new tables behind and is not a complete rollback. Do not drop configuration/evidence tables after real petitions reference them; prefer a forward repair or reconcile those new records first.
4. Verify original migration history, original records and application behavior, then unlock the unchanged runtime account. Source rollback is unnecessary because this deployment changed no application files. Restoring the pre-deployment schema restores the former disabled-editor/submission schema gates.

Run administrator backup/restore commands with `/opt/lampp/bin/mysql`, `/opt/lampp/bin/mysqldump`, and `/opt/lampp/bin/mysqlcheck`, using socket `/opt/lampp/var/mysql/mysql.sock` and the existing root account. Do not grant production schema privileges to the application account.

## Report copies

This report is saved in the project documentation and identically at `/home/kean/Documents/EVSU_Knowledge/PREREQUISITE_DATABASE_DEPLOYMENT_REPORT.md`. Deployment artifacts and detailed logs remain in the protected directory `/home/kean/evsu-prerequisite-deployment-20261203-l5X1Ol`.
