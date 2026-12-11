# GPC 043/044 candidate validation record

## Candidate checks

| Check | Result | Observed result |
|---|---|---|
| PHP runner syntax | PASS | `apply.php` has no syntax errors. |
| Isolated target identity | PASS | `DATABASE()` returned exactly `evsu_paymongo_test_652dc5203f`; MariaDB `10.11.19-MariaDB`. |
| Guarded dry-run | PASS | Schema marker 035 and markers 043/044 exist; all four expected GPC tables and both document metadata columns exist; `ddl_executed=false`. |
| Repeat-safe candidate apply | PASS | Guarded runner reported `schema validated`, markers `[35, 43, 44]`, and `ddl_repeat_safe=true`. The candidate contains additive `IF NOT EXISTS` DDL and marker inserts are `INSERT IGNORE`; it does not update payment or assessment records. |
| Full isolated schema metadata check | PASS | Read-only verification confirmed 4/4 InnoDB tables, 11 expected indexes including uniqueness, all 9 foreign-key mappings, 3 check constraints, both nullable document columns, and markers 035/043/044. No payment, student, receipt, or assessment rows were selected; mutations: 0. |
| Fresh installation | BLOCKED | No authorized clean disposable MariaDB target was available. The existing authorized synthetic DB already has 043/044 and was not reset or replaced. |
| Injected partial-migration failure | BLOCKED | No clean authorized target was available for fault injection. Recovery behavior was reviewed statically; this is not a dynamic test result. |
| Institutional database mutation | NOT RUN | No DDL or data mutation was run against `evsu_petition_system`. |

This run checks exact identity, already-installed schema recognition, and idempotent replay against the existing isolated database. It is not a fresh-schema installation test. No additional GPC/PAOS or Cashier/Accounting acceptance suite was repeated.

The known historical Phase 6 synthetic database has an earlier GPC migration lineage and existing test records. It was not treated as a clean target, modified, reset, or deleted. No new database was created.

## Institutional read-only compatibility check

The observed identity was `evsu_petition_system`, MariaDB `10.11.19-MariaDB`. Schema marker 035 exists; markers 043 and 044 do not. Metadata inspection found the expected InnoDB base tables and compatible signed integer parent keys for the candidate foreign keys. The source migrations remain labeled staging-only and were not edited.

An aggregate-only read found 8 issued group assessments; 3 have no `published` row in `group_assessment_workflow_events`. The GPC service fails closed for an assessment without that event. Accounting and Cashier must decide an auditable, truthful reconciliation path for each affected legacy assessment. Do not synthesize or backdate publication events, create duplicate assessments, or alter their payment/receipt rows as part of this migration.

The existing Cashier publish handler requires an Accounting-forwarded `draft` and creates new issued fee obligations before writing the actual Cashier publication event. It rejects an already-issued assessment. The three legacy assessments therefore cannot use this action again without changing state and risking duplicate obligations. While the GPC gate remains off, existing issued obligations can continue through the current payment/approval path. If the institution requires GPC-gated Accounting approval for them, pause those gated approvals until a separately authorized legacy-reconciliation path is approved and implemented. That path must preserve historical amounts, payments, and ORs, and record the real reconciliation actor, time, and evidence; it must not claim a past publication or certification that did not occur.

## Partial-failure recovery review (static only)

MariaDB DDL is not transactional. The runner validates the 043 objects before inserting marker 043, then validates 044 metadata before inserting marker 044. A mid-run failure may leave additive schema objects or marker 043, but the migration SQL does not write payment, assessment, receipt, approval, or PAOS records. On failure, keep the GPC flag disabled, retain the error, inspect schema metadata, and do not drop objects or financial data. After DBA review, rerun the guarded runner to add missing `IF NOT EXISTS` objects and safely ignore existing marker rows. A mismatched definition stops the runner and requires a separate reviewed repair. This behavior was reviewed in code but not dynamically fault-injected.

## Rollback checkpoint and recovery

The prior checkpoint search did not locate a verified GPC-specific rollback checkpoint. No existing checkpoint was replaced. Before a production change, the authorized DBA must either locate and verify the original checkpoint or create a new protected pre-change backup. Because MariaDB DDL auto-commits, table drops are not an automatic rollback plan.

Required DBA preparation:

1. Schedule and announce a maintenance window; pause application writers.
2. Back up the complete target database, current source tree, protected runtime configuration, and private upload storage containing GPC/PAOS documents. Encrypt the database backup, store its key separately, and record backup and file hashes.
3. Restore that backup into a private recovery environment and verify schema/data fingerprints and stored-file hashes before deployment.
4. Obtain an approved institutional change reference and a backup reference tied to the verified backup. Use a separately provisioned migration account scoped only to `evsu_petition_system`; do not use the runtime account.
5. Review the candidate SQL and target metadata, confirm `DATABASE()` and `CURRENT_USER()` from the migration session, then run the guarded runner during the approved window. Validate all four tables, constraints/indexes, document columns, and schema markers 043/044.
6. Keep `GPC_ACCOUNTING_APPROVAL_REQUIRED=0` until the schema and application are separately accepted. Do not change PayMongo or executive-mock settings as part of this work.
7. If the change must be reversed, first stop writers and assess any GPC data created after deployment. Prefer a tested source/config rollback. Do not drop GPC tables or restore the full database over later writes without a separate approved recovery plan.

## Remaining authorization

The DBA/institution must approve the production DDL package, maintenance window, verified backup and restore rehearsal, scoped migration account, exact deployment invocation, treatment of the 3 legacy assessments, and the later activation decision for the GPC Accounting approval flag. This package does not grant those approvals or activate any application flag.
