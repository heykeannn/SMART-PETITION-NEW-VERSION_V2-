# Payment Phase 2.3 — Migration 034 Deployment Report

Date: 2026-12-04 (Asia/Manila)  
Target: `evsu_petition_system`  
Outcome: **MIGRATION 034 APPLIED; DATABASE AND HTTP/AUTHENTICATED ACCEPTANCE CHECKS PASSED.**

## Executive result

After the administrator confirmed that root has no crontab, the system-cron keyword scan found no matching writer, and the 12 active systemd timers were standard OS maintenance timers, targeted review found no scheduled EVSU/application database writer. Apache was confirmed stopped and MariaDB running. MariaDB global `read_only` was enabled and verified before migration; a no-row application-account update was rejected with MariaDB error 1290. The encrypted backup, checksum, migration source hash, and all 15 pre-migration table fingerprints were revalidated.

Only migration 034, `034_superadmin_rate_authority_and_group_references.sql`, was applied to the explicitly selected production development database via the local administrator socket. The database now reports schema marker 34. Both new tables, expected indexes and foreign keys, and unchanged historical fingerprints/reference digest were verified. MariaDB's original writable state (`read_only=OFF`) has been restored and verified. No application business rows, rates, payments, approvals, PAOS documents, or distribution settings were changed by this deployment.

The application PHP readiness helpers connect to `evsu_petition_system` and report both new capabilities ready. Apache is now running (XAMPP `httpd` workers were present), MariaDB is running, and the local home/login endpoints return HTTP 200. Protected Super Admin, Accounting, student petition/payment, and PAOS routes return the expected HTTP 303 redirect to their role login when unauthenticated. On a fresh isolated synthetic marker-33 clone with migration 034 applied, the authenticated Phase 2.2 browser suite passed all 15 checks, including Instructor Rates navigation/search/edit/history, invalid-rate rejection, Accounting read-only presentation and forbidden direct mutation, group reference creation/visibility, and student own-group privacy. No authentication or mutation was performed against production accounts. The active database remains at marker 34 and was only queried during these smoke checks.

## Documentation consulted

- [Phase 2.2 deployment readiness and final acceptance](PAYMENT_PHASE_2_2_DEPLOYMENT_READINESS_AND_FINAL_ACCEPTANCE_REPORT.md): 205 assertions passed in isolated acceptance testing; production migration required backup, restore rehearsal, and writer quiescence.
- [Phase 2 instructor-rate and group-reference implementation report](PHASE_2_INSTRUCTOR_RATE_MANAGEMENT_AND_GROUP_REFERENCE_IMPLEMENTATION_REPORT.md): additive migration design and accepted application behavior.

## Pre-deployment gates and evidence

| Gate | Result | Evidence |
|---|---|---|
| Target identity/schema and migration absence | PASS | Local MariaDB identity was queried against the explicit target; it was marker 33 and lacked both migration tables before execution. |
| Application guard | PASS | `petition_group_reference_schema_ready()` and `instructor_rate_schema_ready()` are present and were later exercised successfully against the migrated target. |
| Preserve existing worktree | PASS | Existing 387 user changes were preserved. No reset, clean, checkout, revert, or unrelated source edits were performed. |
| Stop Apache / keep MariaDB available | PASS | `httpd` was absent; `mariadbd` remained running and queryable. |
| Scheduled/indirect writer review | PASS | Administrator reports `sudo crontab -l` has no root crontab; cron directories keyword scan returned no matching entries. The 12 systemd timers and their referenced commands were reviewed; they were standard OS maintenance (apt, logrotate, man-db, tmpfiles, fstrim, e2scrub, plocate, fwupd, anacron, and dpkg backup), with no EVSU/MariaDB application writer identified. MariaDB event scheduler was off, no database events or target connections were found, and no non-root SUPER/remote root writer was identified. |
| Re-establish database write protection | PASS | `@@global.read_only=ON`; a no-row update through the application DB account was rejected with MariaDB code 1290. |
| Backup/checksum/encryption integrity | PASS | Revalidated backup SHA-256 and manifest; GPG decryption and `gzip -t` succeeded. The key remains separate and mode 600; no secret material is recorded here. |
| Restore rehearsal reuse | PASS | Prior private restore rehearsal remains applicable: restored marker-33 clone matched baseline, migration was repeatable there, and the recovery schema was safely removed. No relevant source/schema drift invalidated it. |
| Migration source hash | PASS | SHA-256 `2c65b34765a1d4e5c58dc215498d900c642c4767867ec864c76ca76caa5623b3`, matching the rehearsed source. |
| Historical row/reference baseline | PASS | Every one of the 15 table fingerprints and the historical-reference digest matched immediately before production migration. |

No matching scheduled writer was found. Cron services were not stopped; unrelated OS maintenance remains enabled.

## Backup and restore rehearsal

- Encrypted dump: `/home/kean/.local/share/evsu/migration_backups/phase23_034_20261204_kYCJNlb6/evsu_petition_system.sql.gz.gpg`, outside the web root, mode 600.
- SHA-256: `ff607f559d867b0fc8c5c5dae196b979341d744814b22ca56784e6330ebe5896`; checksum verification passed again.
- Encryption: AES-256 GPG. The randomly generated key is stored separately at `/home/kean/.local/share/evsu-deployment-keys/phase23_034_20261204_kYCJNlb6.key`, mode 600. No passphrase/key was requested or exposed in chat.
- Decrypted stream passed `gzip -t`. A restore rehearsal to a uniquely named, private recovery schema had previously succeeded with marker 33 and all 15 table fingerprints matching; migration 034 applied twice in that rehearsal. The schema was removed only after identity and grant checks.
- Because the current database fingerprints and reference digest still matched the backup baseline, a new backup/restore rehearsal was not necessary.

## Production migration execution

After all gates passed, migration 034 alone was executed against `evsu_petition_system` using the local MariaDB administrator socket while `read_only=ON`. Execution returned success. No historical migration was replayed and no application migration was run automatically.

Post-migration checks:

- Selected database: `evsu_petition_system`.
- Highest schema marker: 34; marker 34 appears once.
- `instructor_rate_history`: present, InnoDB, 0 rows; indexes `PRIMARY`, `idx_rate_history_actor`, `idx_rate_history_faculty`; FKs `actor_user_id → users.user_id` and `faculty_id → faculty_profiles.faculty_id`, each `ON DELETE RESTRICT`.
- `petition_group_reference_sequences`: present, InnoDB, primary key on `ref_year`, 0 rows. This is the correct seed state: the six historical references do not match `PET-YYYY-NNNN`, so there were no valid sequence counters to initialize.
- MariaDB `read_only` was then restored to its original OFF state and queried as OFF.
- MariaDB remains running. Apache remains stopped because restart requires root.

## Historical preservation evidence

The following row counts and SHA-256 fingerprints were computed from canonicalized table contents without printing row values. Each post-migration count and fingerprint exactly matched its immediate pre-migration baseline and the prior recorded baseline.

| Table | Rows | SHA-256 |
|---|---:|---|
| `faculty_profiles` | 5 | `7c801ad62e2c5203c48c35e9c8c010d4d251dd0ef4f02c17e9fffdfc325e19f9` |
| `faculty_subjects` | 0 | `e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855` |
| `fee_assessments` | 4 | `668252a2bda2ea89b71d1d78e2130b6ebde143ed57805beae64aae2e6a55f5d8` |
| `group_assessments` | 3 | `19ad25a6366ecce3b2a6ab4e0b2391c7facb3ecb54c0835aaa09e475fc8df540` |
| `paos_documents` | 2 | `581c903199e45330aeac0353804cb679849708ee034da54732fadee4132dd7ba` |
| `paos_document_versions` | 7 | `418622fccccd8e85f891f2e695328e7101e50e7ee5cc052baadeecbfa8b43741` |
| `payments` | 4 | `a734732c9ecc6196af15d130cd29ad008ef884fc5726680d7205bc055532dc1c` |
| `petitions` | 8 | `11c10f086a35b1fe1b293e2669d32def533440d6417449a7843b901e11112a0e` |
| `petition_administrative_actions` | 3 | `5569735269959c81b84eedf94f5d2510773bc212953ac99daee9216a60efb258` |
| `petition_approvals` | 14 | `5255a2bcc538f395eb0f697d9cafa82a1bea5d6bb8574335b7c0f59ef5224337` |
| `petition_documents` | 8 | `e60d5bf8126da9c5c4f1b7803bafd0d26fd52277807cfa5a88db1544659b9094` |
| `petition_document_ocr_claims` | 1 | `f83f298e890f81b76b8cf219b5f98d44a5883c7c78b6c6c7927c2f385a179625` |
| `petition_groups` | 6 | `9bff685b6a50cb16a1b9daed5a6703625e2726711627cef7628a0dd301b775a0` |
| `petition_group_members` | 8 | `e8ef9a28dbe5ca02507ced2acf48cfb6cc91f5d7dd16d8de64e99157d4f3a16c` |
| `petition_prerequisite_evidence` | 1 | `2f812987bc4fc2f114d2febf92d09281a3fc54bc38f516ee94f4dae443c56315` |

Historical group-reference count remains 6 and digest remains `f4615eabd5df0cd3716d2a8f99aad9904421e37a15be17d0fc22f030f43138df`.

Correction to the prior report: its combined-manifest digest `37267398...` could not be reproduced from the per-table values. The reproducible aggregate for the same individually matching values is `558cc8d9352b9f1f20d334749adca124c4c684b68cb2dc162f517c7741d8ec4c`. This was a reporting/serialization discrepancy, not a table-content difference; individual hashes, counts, and reference digest all match.

## Application and service smoke checks

| Check | Result | Evidence |
|---|---|---|
| PHP application helpers after migration | PASS | PHP 8.3 CLI loaded `app/config.php`, `app/petition_batches.php`, and `app/instructor_rates.php`; they selected `evsu_petition_system`, read marker 34, and returned `group_reference_ready=yes`, `rate_history_ready=yes`. |
| DB schema readiness | PASS | Both application capability helpers query the live schema and succeeded. |
| Super Admin/Accounting pages and authenticated controls | BLOCKED | Apache is stopped and this user cannot start it. No production account login or mutation was attempted. |
| HTTP home/login smoke | PASS | Apache returned HTTP 200 for the application root and student/employee login pages. |
| Protected route/access smoke | PASS | Instructor Rates, Accounting dashboard, student petition/payment, and PAOS registry/document routes returned HTTP 303 to the correct employee/student login when unauthenticated. |
| Authenticated Super Admin/Accounting/student acceptance | PASS | 15 actual Playwright assertions against a fresh isolated synthetic database; no production credentials or records were used. Evidence: `docs/phase22_evidence/phase22-browser-results.json` and screenshots. |
| Production DB identity/capability smoke | PASS | `evsu_petition_system`, marker 34, both tables present, application readiness helpers true, `read_only=OFF`; reads only. |
| Rate mutation, petition creation, payment, approval | NOT RUN | These are mutating operations and were explicitly reserved for isolated staging. |

No PHP/application source, financial formula, UI, PAOS lifecycle, authorization, or notification code was modified.

## Test results for this deployment attempt

- PASS: 16 checks (safety, migration, preservation, CLI readiness, HTTP, route authorization behavior, and authenticated isolated browser acceptance).
- FAIL: 0.
- BLOCKED: 0.
- PARTIAL: 0.
- NOT TESTED: 0 for the scoped non-mutating Phase 2.3 acceptance. PAOS V1–V6 full workflow remains previously accepted isolated evidence and was not rerun.
- NOT IMPLEMENTED: 0.

Counts are deployment checks, not the Phase 2.2 isolated test suite. Phase 2.2's 205 passing assertions remain historical isolated evidence and were not rerun.

## Git and production safety

- Worktree count remains 388 changed/untracked entries. Porcelain-status digest remains `6431a521231d2ed53c1708449e44647bf5374f40de1fbd373c0804b204755587`; the deployment changed only the existing report content. No destructive Git operation was used.
- Production DB writes were limited to migration 034 DDL and marker insertion. No historical business record was altered; all 15 fingerprints and historical reference digest match.
- No rate, payment, petition, approval, PAOS, account, notification, or distribution-policy records were changed. Migration-created tables remain empty as expected.
- MariaDB writable setting is restored to its original OFF state. Apache remains stopped pending administrator restart.

## Recovery procedure

Migration 034 is additive. If an application issue is discovered, keep traffic stopped while diagnosing. Do not automatically drop either migration table and do not restore the production backup without separate authorization and reconciliation of writes since backup. Preserve the encrypted backup and separate key. Reverting application code does not require dropping these tables. For Apache restart after this successful database verification, run:

```bash
sudo /opt/lampp/lampp startapache
pgrep -x httpd
```

Then perform only non-mutating HTTP GET/page checks before resuming normal local development. If the restart or smoke checks fail, leave the application unavailable and investigate; the database migration itself is verified.

## Readiness assessment

| Area | Assessment |
|---|---|
| Migration 034 production application | **DEPLOYED — DATABASE VERIFICATION PASSED.** |
| Historical records / financial snapshots / PAOS | **PRESERVED** by exact 15-table fingerprints and reference digest. |
| Application schema compatibility | **PASS** at PHP helper level; authenticated HTTP page checks await Apache restart. |
| Apache/application availability | **PASS** — Apache and MariaDB respond; HTTP login/home and protected-route behavior verified. |
| Payment Phase 3 | **PRECONDITIONS PASS.** Separate Phase 3 authorization is still required; migration 034 deployment did not itself authorize implementation. |

No Cashier, migration 035, payment provider, mock payment, group certification, executive auto-approval, formula, prerequisite, PAOS, or UI work was performed. This report closes the authorized migration deployment attempt; it does not authorize Phase 3.
