# Post Curriculum Removal Regression Report

**Date:** 2026-12-02  
**Result:** Limited source-level checks passed; required integration/regression suite could not be run.

## Checks executed

| Check | Result | Notes |
|---|---|---|
| `php -l app/accounting_assessment_view.php` | PASS | No PHP syntax errors. |
| `php -l superadmin/curriculum_management.php` | PASS | No PHP syntax errors. |
| `php tests/test_paos_financial_computation.php` | PASS | Existing isolated computation test covered lecture/lab totals, centavo rounding, allocations, invalid inputs, classification, PAOS financial snapshot/text, and synthetic PDF output. This validates existing calculation behavior, not curriculum-independent Accounting. |
| `php tests/test_bsit_subject_batch_dataset.php` | PASS | Existing fixture check reports 47 included subjects, 24 prerequisite subjects, 27 relationships, 23 no-listed-prerequisite rows, configured exclusions, and an acyclic graph. This does not validate migration or live catalog persistence. |
| Configured DB connection probe | BLOCKED | MariaDB connection error 2002; no server/database reachable. |
| Browser navigation to local project Accounting route | BLOCKED | Playwright returned HTTP 404 (`Object not found!`) for both attempted localhost project paths; no authenticated application session or screenshot was available. |

## Acceptance tests not run

These require the fresh database backup and verified isolated restore specified in the task. They were not simulated or claimed as passed:

- Active curriculum route retirement/redirect through authenticated HTTP.
- Catalog subject identity variants, including CCNA and same-code/different-title identities.
- Standalone prerequisite create/edit/review, no-prerequisite review, duplicate/self/cycle/cross-program rejection, and conservative historical backfill.
- Petition availability and submit revalidation without curriculum activation, including active term offering and verified enrollment.
- OCR exact code/title matching and evidence-to-student-record association.
- Evidence preservation and verified/unverified completion behavior.
- Instructor assignment, Accounting draft calculation and publication using standalone exact subject units/classification.
- PAOS generation with unchanged formula, signed history, payment consistency, and current identity labels.
- Department Head → Accounting → Campus Director → VPAA → President approval path and Super Admin exclusion.
- Database FK/index integrity, data preservation counts, and migration rollback.
- Responsive Accounting before/after screenshots and broader authenticated browser acceptance.
- Full PHP suite and system-wide application tests against an isolated DB.

## Data integrity and prohibited changes

No database migration or data modification was run. No grade or academic record was created or marked verified. No payment, assessment snapshot, PAOS document, approval, or upload-progress code was modified by this implementation slice. No screenshot was captured because the local route was not served by the browser endpoint.

## Regression conclusion

The checks that could be performed passed, but this is not a comprehensive regression pass. The task's full system acceptance remains **BLOCKED / NOT COMPLETE** until database and authenticated application access are available and the standalone exact-identity integration is implemented and exercised in an isolated environment.
