# Complete Curriculum Removal Implementation Report

**Date:** 2026-12-02  
**Status:** Partial implementation; full curriculum removal and standalone identity integration are not complete.

## Work completed

1. **Retired the Super Admin Curriculum Management route.** `superadmin/curriculum_management.php` now performs the existing Super Admin role check, gives a retirement message, and redirects to the standalone Subject & Prerequisite Management page. The old curriculum UI, import forms, and activation controls are no longer served from that route.
2. **Simplified the Accounting assessment view.** `app/accounting_assessment_view.php` removes the redundant live formula/unrounded preview and duplicate assessment summary. It keeps a compact summary with total, eligible petitioner count, individual allocation, and calculation status; keeps the weeks input, Calculate & Save Draft, Publish Assessment, and eligible petitioner details; and removes curriculum wording from visible unit labels and the obsolete draft warning. Calculation and persistence services were not changed.
3. **Preserved legacy records and financial behavior.** No database write, schema migration, payment operation, PAOS update, academic evidence change, upload/OCR change, or stakeholder approval change was performed.

## Root cause and remaining implementation gap

Curriculum Management combines two different responsibilities: the administrative curriculum workflow and exact academic subject identity. Although the administrative workflow can be retired independently, operational services still use curriculum subject IDs as canonical identity keys. The global `subjects` table cannot replace them on its own because it enforces unique subject codes and therefore cannot represent historical same-code/different-title variants. Prerequisite reviews in migration 029 use global subject IDs, while eligibility still uses curriculum-scoped prerequisite edges. Student records/proofs, petition/group identities, Accounting units and lecture/lab classification, and shared PAOS identity resolution retain curriculum references.

The required replacement is an exact program-associated identity layer that supports distinct code/title/unit variants and links existing curriculum rows without rewriting history. Petition offering, prerequisite graph, evidence/completion, OCR receipt binding, group identity, Accounting metadata, and PAOS reads then need a coordinated refactor. Backfill must be deterministic; uncertain mappings and prerequisite configurations must remain unverified. That refactor and migration were intentionally not attempted without the mandatory fresh backup and isolated restore.

## Files changed in this implementation slice

- `superadmin/curriculum_management.php` — replaced the active curriculum administration/import route with a Super Admin-only retirement redirect.
- `app/accounting_assessment_view.php` — simplified redundant assessment presentation and copy; existing server handlers remain authoritative.
- `docs/COMPLETE_CURRICULUM_REMOVAL_AUDIT.md` — source dependency audit and safety findings.
- `docs/COMPLETE_CURRICULUM_REMOVAL_IMPLEMENTATION_REPORT.md` — this report.
- `docs/POST_CURRICULUM_REMOVAL_REGRESSION_REPORT.md` — executed and blocked checks.

These source files were already modified in the pre-existing working tree before this task. The worktree contains extensive unrelated and prior-task changes; those were not reset or staged.

## Database impact

**No database impact in this turn.** No migration was added or run; no table, row, index, constraint, foreign key, schema version, record ID, assessment snapshot, or payment was changed. Existing curriculum and historical academic records remain untouched.

The required database safety gate remains unmet: the configured MariaDB connection failed with error 2002. No current database backup or isolated restore exists from this implementation run. Thus an additive migration design and data backfill cannot responsibly be applied or declared verified here.

## Accounting calculation and workflow impact

No changes were made to `assessment_total`, subject multiplier selection, integer-cent rounding, remainder allocation, draft save/publish code, PAOS snapshot construction, payments, approval signatures, or approval sequence. Existing behavior for lecture (1.15), laboratory (1.20), mixed classification clarification, and stored historical snapshots remains in the backend.

## Rollback

For the source slice, restore the prior `superadmin/curriculum_management.php` and `app/accounting_assessment_view.php` from a reviewed source-control patch or backup. Because this worktree has many pre-existing modifications, do not use a broad `git checkout` or reset. No database rollback is required because no DB change was made. The redirect is reversible; the UI change is reversible.

## Limitations and status

The implementation does **not** yet meet the acceptance criteria for curriculum-independent petitions, OCR identity, prerequisite eligibility, Accounting calculation, PAOS reads, or approvals. Retiring a page route does not remove active backend dependencies. The Accounting view remains backed by curriculum-derived units/classification until a verified replacement field/model is introduced. The legacy route redirect and UI changes could not be authenticated in a running app because the browser reached an HTTP 404 for the local project path and the database connection is unavailable.

**Implementation status: PARTIAL / NOT READY FOR PRODUCTION.** Completion depends on a reachable DB, fresh backup plus isolated restore, exact-identity migration and data reconciliation, coordinated service changes, and full isolated regression verification.
