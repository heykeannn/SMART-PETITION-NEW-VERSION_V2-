# Super Admin Prerequisite End-to-End Implementation Report

Date: 2026-12-03 (Asia/Manila)

## Executive summary

**Implementation and isolated end-to-end testing passed. Production deployment is not authorized and has not been performed. The overall task is not yet complete.**

An explicit Super Admin save is now the only prerequisite configuration used by the standalone student application. Saving zero, one, or several prerequisites takes effect immediately. There is no second academic confirmation, curriculum activation, curriculum version assignment, or Department Head configuration approval. An unconfigured subject remains blocked and is distinct from an explicit no-prerequisite save.

The authenticated synthetic browser workflow completed configuration → target and two independent prerequisite PNG uploads/OCR → submission → Department Head verification and instructor assignment → approval → PAOS → Accounting assessment and test OR → Accounting approval → Campus Director → VPAA → President. PAOS reached version 6 and retained its control number. A separate no-prerequisite browser petition also saved successfully.

Production still needs migrations 027, 032, and 033, followed by the Super Admin's explicit prerequisite saves. No prerequisite relationship was assigned in production. Migration 028 is a separate pending feature, not a dependency of this implementation. Live CCNA 223 also has a separate Accounting metadata problem: both lecture and laboratory hours are 0.0. Those values were not guessed or changed.

## Exact root causes

1. **Competing configuration decisions.** For BSIT CCNA 223, target catalog/identity ID 22 is unique and valid. Migration 029 review 2 says `VERIFIED_WITH_PREREQUISITES`, with subject 33 (CCNA 213) and the source text `Save as a proposal for academic reviiew`. Migration 030 review 22 says `PROPOSED_WITH_PREREQUISITES`, with exact identity 33 and a pending-confirmation source. The previous resolver compared those decisions and returned a mapping failure even though both identities map uniquely. The new business rule supersedes that competing review model.
2. **Missing persistence schema.** Production lacks 027 and 032: declared grade is not nullable, and the prerequisite evidence and target OCR-claim tables do not exist. The submission schema gate remains false in production.
3. **Legacy offering FK.** `petition_groups_ibfk_1` requires a legacy `subject_offerings` row even when a valid standalone exact-identity offering exists. The first synthetic browser save exposed this foreign-key failure and rolled back. Migration 033 replaces this dependency with subject/term FKs and composite FKs enforcing the exact identity, its catalog subject, and its exact offering. Existing production groups were checked: zero mismatched identity/subject links and zero missing exact offerings. Live CCNA 223 already has its legacy offering; the failure matters globally for standalone-only offerings.
4. **Reviewer access depended on a separate allowlist.** The Department Head's existing prerequisite review form could fail when general academic-verifier roles were not configured. Department Heads can now review subject evidence within their own department. Other academic evidence purposes retain their existing verifier controls.

## Final prerequisite architecture

- `program_subject_prerequisite_configurations` stores each explicit Super Admin save as a new version, including actor, time, explicit yes/no answer, optional reference, and exact identity snapshot.
- `program_subject_prerequisite_configuration_edges` stores that version's exact prerequisite IDs. The latest saved version for the target is canonical. Runtime does not reconcile it against 029, 030, or curriculum prerequisite decisions.
- Older 029/030 records remain untouched. Migration 033 does not approve, copy, or promote historical proposals. An administrator must explicitly save each supported target through the existing interface.
- The existing editor uses the exact identity and program, a yes/no choice, prerequisite selection, an optional reference, and **Save Prerequisites**. The old proposal/confirmation actions are replaced by that single save action. No authority cards, badges, curriculum-confirmation labels, or new navigation were introduced. Header, sidebar, CSS, colors, typography, spacing, and upload design were left unchanged.
- Super Admin role and CSRF checks remain mandatory. The service rejects duplicate, self, cross-program, missing, and circular edges. It locks the program row before reading/updating the graph, serializing concurrent graph edits and submission revalidation.
- Each new petition records its submitted `prerequisite_configuration_id`. Versions and their edges are retained, so later edits do not silently rewrite pending or historical requirements.
- The student submission service locks the same program, reloads the current offering and configuration, and checks required proof IDs, receipt bindings, student identity, target/prerequisite file hashes, enrollment, duplicate petitions, and group acceptance before persistence.
- New OCR claims and academic records remain pending. Existing verified passing evidence is reused. Department Head approval checks target verification, required snapshot evidence links, proof/record identity consistency, passing outcomes, and original-file hashes.
- Exact identity review, enrollment, genuine non-prerequisite special requirements, and financial classification controls remain enforced. Legacy prerequisite interpretations cannot override a canonical save.
- Super Admin remains excluded from the petition approval chain.

## Database backup and restore verification

Verified XAMPP instance: hostname `keanuo-HP-EliteBook-830-G6`, MariaDB 10.11.19, port 3306, socket `/opt/lampp/var/mysql/mysql.sock`. Commands used `/opt/lampp/bin/mysql`, `/opt/lampp/bin/mysqldump`, and the local root socket account. No password was requested or retrieved.

Protected backup:

```text
/home/kean/evsu-prerequisite-validation-20261203-YkaJp3/evsu_petition_system.sql
SHA-256: 9fc6645854496c3081784c6b989033c93df09beb9afddaf4f992001195e9563b
```

The backup is mode 0600 inside a mode 0700 directory. It includes data, DDL, routines, triggers, and events. Restoration into `evsu_prereq_e2e_20261203` verified all **51 original tables** by identical DDL, row counts, and sorted per-row hashes; `mysqlcheck` passed. After the final migration edits, a fresh restore replayed 027/032/033 successfully. Existing records remained identical, excluding the additive nullable petition configuration column and new migration ledger entries. New canonical configuration tables remained empty: no historical decisions were promoted.

The browser database `evsu_prereq_browser_20261203` was created from migrated DDL only and seeded exclusively with synthetic accounts and records. Its runtime account has DML privileges only on that isolated database. Private uploads and sessions are outside the web root. Production account permissions were unchanged.

## Migration findings

| Migration | Production | Isolated test | Decision |
|---|---|---|---|
| 027 optional declared grade | Missing | Applied and nullability verified | Required |
| 028 curriculum note scope | Missing | Deliberately not applied | Separate pending feature; no actual dependency |
| 032 petition prerequisite evidence | Missing | Applied; FKs, uniqueness, identity check, JSON and rollback checked | Required |
| 033 explicit Super Admin configurations and exact offering constraints | New; not deployed | Applied on fresh restored data and synthetic schema | Required |

Existing 025, 026, 029, 030, and 031 were present. MariaDB DDL implicitly commits; schema changes must not rely on transactional rollback. Partial migration failures must be investigated before rerunning SQL.

**No migration or other write was made to the active database.** A final sorted row-hash comparison confirmed that every original production record still matches the protected restore baseline. Production `petition_submission_schema_ready()` is still false. It is true in the migrated synthetic environment without migration 028.

## Files modified

Application:

- [app/standalone_subject_prerequisites.php](../app/standalone_subject_prerequisites.php): canonical versioned saves/resolution, program graph lock, exact mapping adapter, audit trail.
- [superadmin/subject_prerequisite_management.php](../superadmin/subject_prerequisite_management.php): exact identity editor reads/writes the canonical configuration; single explicit save.
- [assets/js/subject_prerequisite_management.js](../assets/js/subject_prerequisite_management.js): removes obsolete proposal/confirmation behavior; existing picker design retained.
- [app/curriculum_management.php](../app/curriculum_management.php): carries the canonical configuration version and excludes overridden legacy prerequisite interpretations from eligibility.
- [app/academic_evidence.php](../app/academic_evidence.php): exact program identity validation, department-scoped evidence review, and historical petition snapshot support.
- [app/petitions.php](../app/petitions.php): schema readiness, program lock, version association, strict evidence-link verification, rejection of unchecked manual claims, and actual reviewer department enforcement.
- [assets/js/student_apply.js](../assets/js/student_apply.js): distinguishes exact variants from multiple offerings and uses existing validation messages without configuration-authority metadata.
- [033_superadmin_prerequisite_configurations.sql](../assets/database/migrations/033_superadmin_prerequisite_configurations.sql): additive history/evidence reference and exact offering FK repair.

Tests:

- [test_superadmin_prerequisite_configurations.php](../tests/test_superadmin_prerequisite_configurations.php)
- [test_prerequisite_workflow_http.py](../tests/test_prerequisite_workflow_http.py)
- [test_prerequisite_submission_rejections.py](../tests/test_prerequisite_submission_rejections.py)
- [test_prerequisite_schema_integrity.php](../tests/test_prerequisite_schema_integrity.php)
- [test_prerequisite_reviewer_authorization.php](../tests/test_prerequisite_reviewer_authorization.php)
- [test_paos_full_workflow_regression.php](../tests/test_paos_full_workflow_regression.php): fixture now uses the canonical configuration and explicit verified test documents; adds a guard against production database deletion. Financial assertions and formulas were retained.

Documentation and authenticated screenshots are included with this report and the [test guide](./STUDENT_PETITION_END_TO_END_TEST_GUIDE.md). Unrelated working-tree changes were preserved.

## Automated results

| Suite | Actual result |
|---|---|
| Canonical configuration service | 19 checks passed: no/one/multiple, edit/remove, duplicate/self/cycle/cross-program rejection, role enforcement, audit/history, legacy non-override, unconfigured block |
| Synthetic HTTP workflow | 29 checks passed: CSRF/authorization, target/passing/failed/INC/wrong-owner/wrong-subject/unreadable checks, current configuration enforcement, verified proof reuse, duplicate prevention, persistence, and rollback |
| Final submission rejection/failure injection | 19 checks passed: failed/INC receipt cannot permit submission, changed file hashes rejected, fresh-group new-proof/record/link/file rollback, no orphan uploads |
| Schema integrity | 12 checks passed: nullability, 9 new FKs, key indexes, orphan/duplicate/invalid identity/JSON/answer rejection, exact subject/offering constraints, configuration history link |
| Reviewer authorization | 5 checks passed: Super Admin approval forbidden, unauthorized evidence verification forbidden, cross-department proof/document review denied, original proof preserved |
| Downstream PAOS regression | 45 PASS lines: 8 petitioners, formula and cent allocations, partial/full payment gates, explicit Accounting approval, all five roles, six revisions, stable control number, PDF SHA-256 integrity, unauthorized/duplicate approval rejection |
| Preliminary grade rules | 13 cases passed |
| Existing grade parser and financial calculation suites | Passed |
| PHP/JavaScript/editor diagnostics | Passed for changed application files; focused whitespace check passed |

The HTTP suites use real multipart uploads, the existing application services, valid sessions/CSRF tokens, and the isolated database. A test-only trigger raises an error at `petition_submitted`, after uploaded files have been moved; all new records and target/prerequisite/claim files are rolled back/removed. The trigger is removed in `finally`.

## Authenticated browser evidence

All images show synthetic data in the isolated application at `http://127.0.0.1:8093`:

- [Super Admin desktop](./screenshots/prerequisite-e2e-superadmin-desktop.png), [Super Admin mobile](./screenshots/prerequisite-e2e-superadmin-mobile.png).
- [Student ready with two prerequisites, desktop](./screenshots/prerequisite-e2e-student-ready-desktop.png), [mobile](./screenshots/prerequisite-e2e-student-ready-mobile.png).
- [Submitted petition](./screenshots/prerequisite-e2e-submitted.png), [explicit no-prerequisite route](./screenshots/prerequisite-e2e-no-prerequisites.png).
- [Department Head pending evidence](./screenshots/prerequisite-e2e-department-pending.png), [approved with PAOS](./screenshots/prerequisite-e2e-department-approved.png).
- [Accounting published assessment](./screenshots/prerequisite-e2e-accounting-assessment.png), [President/final PAOS](./screenshots/prerequisite-e2e-president-final.png).

Actual PaddleOCR read the synthetic target PNG as 5.0 at 98.9%, CCNA 213 as 2.0 at 98.7%, and the second prerequisite as 1.5 at 97.6%. Completing only the first prerequisite kept Submit disabled. Completing both enabled submission. The originals were accessible to the Department Head (HTTP 200). Initial approval attempts were blocked by target verification and then prerequisite verification. Later configuration removal did not erase the pending petition's requirements.

The browser also exercised save/reload of no prerequisites and multiple prerequisites. A no-prerequisite PDF route hid unnecessary uploaders and submitted successfully. The embedded browser's desktop pointer coordinates failed on that final button despite a correct DOM hit test; DOM activation invoked the normal button/validation/submission handler. No eligibility field or server check was bypassed. The multi-prerequisite submission used the normal pointer action at mobile width.

Final President PAOS retrieval returned HTTP 200 and `%PDF-`; the final page reported no failed resource responses. Setup encountered a temporary test-server session-directory permission issue, corrected using an isolated session directory; expected negative tests produced 419/403/422 and injected 503 responses. An intermediate JavaScript variable error found during final reload was corrected and retested. These are not counted as passing attempts.

**Layout limitation:** the student application fit 390 px without body overflow. The pre-existing Super Admin layout has a body width of 1206 px at a 390 px viewport. Its mobile screenshot documents the overflow; mobile Super Admin layout acceptance is not claimed. CSS was not redesigned.

## PAOS and Accounting compatibility

No PAOS, Accounting formula, rate, payment service, signatory, control-number, or downstream routing implementation was changed. Synthetic fixture identity metadata explicitly used 3.0 units, 3.0 lecture hours, and 0.0 laboratory hours; it does not assert live CCNA classification.

The tested calculation was PHP 200.44 × 3 × 6 × 1.15 = PHP 4,149.11. Payment verification did not create an Accounting approval. The normal explicit approval advanced to Campus Director, VPAA, then President. The main browser group was 23; control `EVSU-PAOS-2026-000002` finalized at version 6. A separate disposable regression group also completed the six-revision sequence; its database/storage were removed by the test.

**Separate live CCNA blocker:** identity 22 has 3.0 academic units but lecture/laboratory hours `0.0 / 0.0`. Calling the existing financial classifier with the full identity returns: `Subject classification requires confirmation before Accounting can calculate an assessment.` Obtain the correct source-backed financial metadata through an authorized data correction. No hours or multiplier were inferred, and no financial policy was changed. This does not prevent preparing a petition for Department Head review, but it blocks a claim that live CCNA 223 can complete Accounting end-to-end today.

## Production deployment plan and authorization boundary

Required schema scope is exactly 027, 032, and 033. Review those files, take another fresh protected backup immediately before deployment, restore it to a new isolated schema, compare data/DDL, and replay the tested migration set. Then apply only those three files after explicit authorization. Do not deploy 028 as an incidental dependency.

Example XAMPP terminal preparation (run from the project folder with root socket access; no password goes into chat):

```bash
set -euo pipefail
umask 077
STAMP=$(date -u +%Y%m%dT%H%M%SZ)
BACKUP_DIR="$HOME/evsu-prerequisite-deployment-$STAMP"
mkdir -m 700 "$BACKUP_DIR"
/opt/lampp/bin/mysqldump --socket=/opt/lampp/var/mysql/mysql.sock -u root \
  --single-transaction --routines --triggers --events --hex-blob evsu_petition_system \
  > "$BACKUP_DIR/evsu_petition_system.sql"
chmod 600 "$BACKUP_DIR/evsu_petition_system.sql"
sha256sum "$BACKUP_DIR/evsu_petition_system.sql"
RESTORE_DB="evsu_prereq_predeploy_${STAMP}"
/opt/lampp/bin/mysql --socket=/opt/lampp/var/mysql/mysql.sock -u root \
  -e "CREATE DATABASE \`$RESTORE_DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
/opt/lampp/bin/mysql --socket=/opt/lampp/var/mysql/mysql.sock -u root "$RESTORE_DB" \
  < "$BACKUP_DIR/evsu_petition_system.sql"
/opt/lampp/bin/mysqlcheck --socket=/opt/lampp/var/mysql/mysql.sock -u root "$RESTORE_DB"
for f in 027_optional_petition_declared_grade.sql 032_petition_prerequisite_evidence.sql 033_superadmin_prerequisite_configurations.sql; do
  /opt/lampp/bin/mysql --socket=/opt/lampp/var/mysql/mysql.sock -u root "$RESTORE_DB" < "assets/database/migrations/$f"
done
```

Use administrator permissions for backup/restore and DDL; keep the production application account limited to runtime DML. Production execution is the same three migration commands with the separately authorized active target, after preflight passes. It has not been run. After deployment, verify the schema gate is true, then have the Super Admin explicitly save CCNA 223's intended prerequisites (or explicitly none). No automatic CCNA 213 assignment is part of the deployment.

## Rollback and remaining work

- No active database rollback is currently needed; production was not modified.
- Preserve the prepared changes as a patch before deploying because the repository already contains extensive unrelated edits. Revert only this task's changes if code rollback is needed; do not reset entire dirty files.
- After schema deployment, MariaDB DDL is not transactionally reversible. Restore the verified pre-deployment backup during an approved maintenance/recovery procedure if needed; account for any intervening writes. Retain canonical configuration versions and petition links once real records use them.
- Before complete production acceptance: obtain deployment authorization, deploy/verify 027/032/033, have the Super Admin save the actual intended configurations, resolve live CCNA financial metadata through an authorized source, and perform user acceptance with authorized accounts/evidence. Do not use real student records for destructive tests.
- The Super Admin mobile overflow is an existing documented layout limitation. Its correction would need a separately scoped layout change under the current strict UI restrictions.

The report and test guide are copied byte-for-byte to `/home/kean/Documents/EVSU_Knowledge/`; screenshot copies accompany them. This report does not mark blocked production functionality or mobile Super Admin layout as successful.
