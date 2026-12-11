# Payment Phase 2.2 — Deployment Readiness and Final Acceptance

Date: 2026-12-04 (Asia/Manila)  
Scope: schema-034 compatibility guard, safe isolated test provisioning, migration validation, authenticated browser acceptance, and relevant PAOS/notification regression. Production deployment and Payment Phase 3 were not performed.

## Outcome

The scoped Phase 2.2 changes passed the final isolated acceptance run. Petition batch creation now fails closed with an actionable migration-034 message when the reference-sequence table is absent, and still creates batches through the existing workflow after migration 034 is present. Existing historical groups remain readable; there is no fallback reference or automatic schema creation.

Final enumerated results: **205 PASS, 3 FAIL (test-harness attempts only), 0 BLOCKED**. The three harness failures are documented below; each was corrected and the corresponding final browser or regression suite was rerun successfully. No application acceptance assertion remained failed. Production remains at schema marker 33 and migration 034 remains unapplied. Phase 3 is not started and production migration requires separate authorization.

## Root cause and source change

Production is at marker 33 while the Phase 2 application uses `petition_group_reference_sequences`, added by migration 034. `next_petition_group_reference()` previously issued SQL against that table without checking its availability. `manage_petition_batch()` began its transaction and reached reference allocation, so a marker-33 deployment could raise an unhandled missing-table error during a new batch request.

In [app/petition_batches.php](../app/petition_batches.php), a scoped readiness function checks the current schema through `information_schema`. Both direct reference allocation and the `create` branch in `manage_petition_batch()` fail before allocation; the latter does so before opening its creation transaction. The error explicitly says migration 034 is required and that no batch was created. It does not hide SQL errors, create tables, bypass uniqueness, or affect `cancel_empty`, existing references, or student access to existing groups. After migration, the existing sequence/upsert and group creation path is unchanged.

Before-migration execution against the isolated marker-33 clone confirmed:

- direct reference allocation returns the expected migration-required `DomainException` rather than a MariaDB missing-table error;
- new batch creation stops before the transaction and reports that no batch was created;
- petition-group and audit-log row counts remain unchanged.

After migration, authenticated browser creation generated a unique `PET-2026-0003` reference; the employee view showed it, and an existing synthetic member saw only the reference for their own group.

## Test-runner safety changes

The legacy Phase 2.1 scripts previously used a fixed database name or issued `DROP DATABASE IF EXISTS` against a generated name without first proving ownership. They now share [tests/phase2_1_test_safety.php](../tests/phase2_1_test_safety.php):

- require a fresh name matching `evsu_phase22_disposable_<12 lowercase hex>`; the compatibility wrapper generates one cryptographically and the standalone group-reference runner requires it through `TEST_DB`;
- refuse production, invalid, and already-existing targets before provisioning; never reuse or overwrite a database;
- provision only the exact absent disposable database and a generated `p22_<12 hex>` account;
- grant the runtime account only `SELECT, INSERT, UPDATE, DELETE` on that one database; DDL is limited to the local provisioning connection;
- verify `SELECT DATABASE()` and confirm the runtime account cannot read `evsu_petition_system`;
- clean up only database/account resources created by the current invocation, after rechecking the database name, existence, and current target identity.

[tests/phase2_1_final_test.php](../tests/phase2_1_final_test.php), [tests/phase2_1_group_ref_test.php](../tests/phase2_1_group_ref_test.php), and [tests/phase2_1_root_wrapper.php](../tests/phase2_1_root_wrapper.php) no longer contain fixed defaults, broad runtime grants, or unverified drops. The wrapper itself provisions nothing and carries no database credential.

Executed safety checks refused the production target, an invalid/unknown target, and a pre-existing name in the approved disposable namespace. The pre-existing database remained present until a separate exact-identity check permitted its cleanup. Successful test runs also removed only their own isolated database and restricted test account.

## Isolated environment and migration 034

Testing reused the Phase 1.1 synthetic fixture through [tests/phase11_environment.php](../tests/phase11_environment.php). The principal end-to-end clone was `evsu_phase11_test_cc6cfdd0f3`; fresh migration-acceptance clones included `evsu_phase11_test_586fd211c2` and `evsu_phase11_test_b85c1bfa17`. Each was confirmed at marker 33, with no migration-034 tables before application. The source fixture rejects non-synthetic users. Each clone used a separate restricted runtime account, private upload/session/temp directories, loopback-only HTTP endpoints, and a local SMTP sink with no external relay. Browser requests were restricted to `127.0.0.1` ports 8111/8112; port 8112 had distribution disabled. No production account, email, OTP, or financial transaction was used.

Migration 034 was applied only to the fresh synthetic marker-33 clone and then applied a second time. The test checked the live tables/foreign-key capabilities required by the migration, not just the marker. Results:

- both `instructor_rate_history` and `petition_group_reference_sequences` were created; marker 34 was present after migration;
- the annual sequence counters exactly matched the maximum pre-existing synthetic `PET-YYYY-NNNN` references;
- row hashes for existing `petition_groups`, `group_assessments`, `fee_assessments`, and `paos_documents` were identical before and after both applications;
- eight simultaneous reference allocations were unique and gap-free;
- a valid instructor-rate change wrote profile, history, and audit records; an isolated trigger-induced audit failure rolled back the profile/history change, proving transaction atomicity.

The verified command output is retained in [migration-034-acceptance.log](./phase22_evidence/migration-034-acceptance.log). The migration file was not changed.

## Authenticated browser acceptance

The previously reported Playwright limitation was resolved by using the already available module at `/home/kean/.npm/_npx/e41f203b7505f1fb/node_modules/playwright`. Chromium exercised the staged application over isolated loopback PHP servers. No production website or account was used.

[tests/phase22_browser.cjs](../tests/phase22_browser.cjs) completed **15 PASS** checks:

- Super Admin normal login, Instructor Rates sidebar navigation, instructor search, valid rate edit with reason/history, and over-precision rate rejection without profile/history mutation;
- Accounting read-only display and a direct unauthorized rate POST returning 403 with no rate change;
- petition batch creation through the Super Admin browser UI, unique PET reference, employee visibility, member-only student reference visibility, and absence of an unrelated group's reference.

The existing [tests/phase11_browser.cjs](../tests/phase11_browser.cjs) was rerun and completed **40 PASS** checks covering actual student petition submission, Department Head review/assignment/approval, Accounting assessment and manual payment verification, the manual Accounting/Campus Director/VPAA/President sequence, V1–V6, final notification, preview/download, and unauthorized/cross-group/disabled-distribution access. Screenshots are preserved in [phase22_evidence/](./phase22_evidence/), including the rates page/history, Accounting read-only page, batch reference, student petition view, approval stages, final notification, and authorized final document.

Three harness attempts failed before their respective final reruns: an ambiguous heading locator, a modal auto-open/pointer-interception issue, and a PAOS security fixture initially selecting a cloned legacy document whose PDF was not in the new private storage. These were fixture/selector issues, not authorization or application failures. The browser selectors were corrected, and the PAOS security test was rerun against newly generated synthetic V6 group 49. The successful final suite evidence is retained under `phase22_evidence/`.

## Regression results

| Newly executed suite | PASS | FAIL | Evidence |
|---|---:|---:|---|
| Marker-33 fail-closed guard and no partial writes | 3 | 0 | Direct isolated invocation; groups and audit counts unchanged |
| Phase 2.1 instructor-rate focused runner | 4 | 0 | Wrapper; profile, audit, history assertions |
| Phase 2.1 group-reference focused runner | 4 | 0 | Format, increment, year reset, sequence assertions |
| Migration 034 acceptance | 4 | 0 | Apply twice, historical seed, concurrency, transactional history/audit |
| Existing authenticated Phase 1.1 browser workflow | 40 | 0 | `browser-results.json`, actual Chromium screenshots |
| Phase 2.2 authenticated browser acceptance | 15 | 0 | `phase22-browser-results.json`, actual Chromium screenshots |
| Existing PAOS full workflow regression | 55 | 0 | [phase22-paos-regression.log](./phase22_evidence/phase22-paos-regression.log) |
| PAOS security and release regression | 24 | 0 | [phase22-paos-security.log](./phase22_evidence/phase22-paos-security.log) |
| Final notification/idempotency regression | 22 | 0 | [phase22-notifications.log](./phase22_evidence/phase22-notifications.log) |
| PDF/schema evidence validation | 31 | 0 | [phase22-paos-evidence.log](./phase22_evidence/phase22-paos-evidence.log) |
| Production/invalid/pre-existing database target refusal | 3 | 0 | Expected nonzero exits and preserved-target check |
| **Acceptance total** | **205** | **0** | 202 application/data assertions plus 3 expected safety refusals |

Harness-attempt accounting is separate from the assertion table: **3 failed harness attempts were corrected and rerun**. Overall activity classification is therefore 205 PASS, 3 harness FAIL attempts, 0 BLOCKED, 0 PARTIAL. No test case was represented as passed from static inspection alone.

The 55-check PAOS run created and validated exactly six revisions (V1–V6), retained one control number, populated the five authorized approval signatories, verified all stored PDF SHA-256 hashes and final PDF contents, and confirmed published financial snapshots stayed unchanged after rate changes. It used the existing six-week test fixture only: PHP 200.44 × 3 units × 6 weeks × 1.15 = PHP 4,149.11, allocated as PHP 518.64 for seven members and PHP 518.63 for one. Lecture 1.15/laboratory 1.20 multipliers were not changed. The institutional duration choice of six versus eighteen remains unresolved.

The 24 security checks and 22 notification checks confirmed eight eligible synthetic members receive one final notification each, the existing event keys remain stable, retries recover a missing event without duplication, non-members remain excluded, and disabled distribution, incomplete/invalid final documents, bad hashes, and invalid file references block release. Notification email was sent only to the no-relay local sink. Final browser PDF SHA-256 matched the response hash; [final-paos.pdf](./phase22_evidence/final-paos.pdf) is synthetic test evidence, not an institutional record.

## Production and Git safety

- Production `evsu_petition_system` remains at schema marker **33**; both migration-034 tables remain absent.
- The live `schema_versions` rows are non-contiguous: `1,2,8,10,11,12,13,15,16,17,19,20,21,22,23,24,25,26,27,29,30,31,32,33`. Migration readiness was therefore checked against the live table/column capabilities in the isolated synthetic clone, not inferred from a continuous marker sequence.
- The isolated environment recorded full production table-row hashes before testing; the post-test comparison passed with every hash unchanged. Production schema metadata was also checked read-only after testing.
- No production migration, DML, authentication, PAOS release-setting change, or delivery to real users occurred.
- Initial Git status contained 381 changed/untracked entries; its porcelain hash was `b7afe78cf49674662914ddbd7aaf537318de5647d3fd1b4fe1f99ce4231e1d6` (captured before work). No reset, clean, checkout, or revert command was used. The final worktree contains the scoped guard/test/report/evidence additions alongside the pre-existing user work. `git diff --check` passed for the scoped tracked edits.
- The test databases and runtime accounts created by the fixture helper were removed after exact-identity checks; their credential files were deleted. Screenshots, sanitized logs, and the synthetic PDF were retained in this report's evidence folder.
- `docs/phase22_evidence/.htaccess` denies direct Apache requests to the synthetic screenshots, logs, and PDF. The same 20-file evidence set was copied beside the Obsidian report so its relative links resolve there as well.

## Production migration 034 procedure (not executed)

1. Schedule an approved maintenance window; stop or drain petition-batch and instructor-rate writes. Keep the fail-closed application guard deployed so marker-33 batch creation cannot partially proceed.
2. Take a timestamped, access-controlled, encrypted backup of `evsu_petition_system` and verify its checksum. Restore that backup into an isolated authorized recovery environment; confirm the restored marker is 33 and run the migration there before the window. Do not use production personal records in ordinary test fixtures.
3. Preflight the actual target schema for `schema_versions`, `faculty_profiles.faculty_id`, `users.user_id`, and `petition_groups.reference_no`, plus InnoDB and the expected unique constraint. Record the pre-migration maximum `PET-YYYY-NNNN` per year and row counts/hashes for reference, assessment, fee, and PAOS records.
4. Confirm application version/guard deployment first. Apply [migration 034](../assets/database/migrations/034_superadmin_rate_authority_and_group_references.sql) once with an authorized temporary DDL account, not the runtime account. Never use the isolated-test database identity or credentials for production.
5. Verify both tables, foreign keys/indexes, marker 34, seeded sequence maxima, and unchanged historical references. Run controlled smoke tests for Super Admin rate/history and one new reference allocation; verify Accounting remains read-only and existing student group/PAOS views still work. Reopen traffic only after all checks pass.
6. If an application-layer problem appears after migration, roll back the application release while leaving additive schema/data in place. If migration execution is partial, keep the system in maintenance and inspect/re-run the idempotent migration after verifying state. Do not drop either table as a rollback: rate history or issued references may already exist. A database restore is a last-resort recovery requiring a separately approved write freeze and reconciliation of writes since the backup.

## Readiness assessment and remaining blockers

| Area | Assessment |
|---|---|
| Marker-33 compatibility | **PASS** — guarded and verified in isolation; new batch creation is intentionally unavailable until migration 034 |
| Migration 034 compatibility/repeatability | **PASS in isolated synthetic clone** — not a production deployment approval |
| Super Admin rate and group-reference browser paths | **PASS in isolated browser acceptance** |
| Existing manual approval, PAOS V1–V6, PDF integrity, and notification behavior | **PASS in fresh isolated regression** |
| Production deployment readiness | **CONDITIONALLY READY** — backup/restore rehearsal and authorized maintenance-window migration remain outstanding |
| Payment Phase 3 readiness | **NOT READY TO START** — migration 034 has not been authorized/deployed and post-deployment acceptance is pending |

No Cashier, migration 035, provider integration, mock payment, executive auto-approval, or Phase 3 functionality was implemented. Await separate authorization for production migration 034 and Phase 3.
