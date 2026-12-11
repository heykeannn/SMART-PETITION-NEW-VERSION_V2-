# Subject Visibility Restoration Report

**Date:** 2026-12-02  
**Application:** `SMART-PETITION-BACKUP`  
**Database:** `evsu_petition_system`  
**Status:** Source fix implemented and verified with read-only rendering and an isolated missing-Migration-029 database. Authenticated browser acceptance remains pending because the available Playwright session is at Employee Login.

## Summary

The subject catalog is present in the live database. The active schema is at version 31, including Migrations 029, 030, and 031. The management page now obtains the selected program's catalog directly from `subject_programs` joined to `subjects`; curriculum activation and standalone-identity tables are not prerequisites for catalog visibility. Exact historical/revised identities that differ from their catalog record remain separate rows.

The current UI rendering issue was amplified by duplicate curriculum fallback rows and repeated prerequisite option payloads being serialized into every table row. The rendered page was approximately 3.26 MB with 180 data rows before the change, despite only 80 catalog associations and 20 distinct curriculum identity variants to present. The updated rendering is approximately 450 KB with 100 data rows (80 catalog associations and 20 non-identical historical/revised identities). CCNA search returns four existing rows.

Older Apache entries contain SQLSTATE `42S22` PDO errors, but the application's logger excludes the SQL statement and bound values. The logs therefore cannot establish which earlier statement failed. The currently deployed source and live schema render without that error. No claim is made that the exact statement behind those historical log entries has been identified.

## Documentation reviewed

Reviewed the requested reports under the Obsidian Development vault and their workspace copies:

- `COMPREHENSIVE_CURRICULUM_REMOVAL_AUDIT.md`
- `CONTROLLED_CURRICULUM_REMOVAL_IMPLEMENTATION_REPORT.md`
- `BSIT_SUBJECT_UNITS_AND_PREREQUISITE_CONFIGURATION_REPORT.md`
- `DIRECT_SUBJECT_PREREQUISITE_ASSIGNMENT_REPORT.md`
- `MIGRATION_029_ACTIVE_DATABASE_DEPLOYMENT_REPORT.md`

The reports support retaining the independent subject catalog and prerequisite workflow. Some earlier report sections describe a prior point-in-time schema state and are now superseded by the active Migration 030/031 deployment; the live schema was checked directly for this implementation.

## Root cause and confirmed live state

### Confirmed behavior

The page's primary catalog listing must come from `subject_programs` and `subjects`. Curriculum identity data is supplemental: it should distinguish academic definitions that differ, not gate the base catalog. The pre-fix render appended broad legacy curriculum results and repeated each same-program prerequisite option list in both row attributes and the global JavaScript payload. That duplicated records and expanded the initial response to roughly 3.26 MB. Migration 030 standalone identities provide 80 program-scoped identities, 60 of which exactly match the catalog code/title/units and 20 of which represent distinct identity definitions.

The page has been changed to show every catalog association, add only meaningful distinct identity variants (or multiple identities where present), and share prerequisite option lists once. A read-only PHP render against the live database succeeded after the change. This is the confirmed current-source root cause for the oversized/duplicated page response. It does not prove the exact cause of the older `42S22` requests.

### Read-only live database counts

| Check | Result |
| --- | ---: |
| Active database | `evsu_petition_system` |
| Highest installed migration version | 31 |
| BSIT program ID | 1 |
| BSIT `subject_programs` associations | 80 |
| Distinct associated catalog subjects | 80 |
| BSIT standalone program subject identities | 80 |
| Standalone identities exactly matching a catalog tuple (code, title, units) | 60 |
| Standalone identities differing from catalog tuple | 20 |
| Curriculum subject anchors | 52 |
| Existing curriculum prerequisite relationships | 27 |
| Migration 029 program prerequisite review rows | 4 |
| Migration 029 program prerequisite edges | 3 |
| Existing CCNA catalog associations | 4 |

The four CCNA records are CCNA 213 — Introduction to Networks, CCNA 223 — Routing and Switching Essentials, CCNA 313 — Scaling Networks, and CCNA 323 — Connecting Networks. Each has 3.0 units. These are existing rows; none were recreated.

No active database rows or schema were changed during this fix. Migration 006a was not run. No migration was applied to the active database.

## Implementation changes

- [`superadmin/subject_prerequisite_management.php`](../superadmin/subject_prerequisite_management.php): loads program subjects through the catalog relationship without requiring curriculum activation, a curriculum assignment, or Migration 029/030 identity availability. Displays distinct historical/revised tuples without merging on code alone. Excluded subjects remain visible while their configuration actions remain restricted. When prerequisite-management tables are unavailable, catalog display remains available and the page explains that saves are disabled.
- [`assets/js/subject_prerequisite_management.js`](../assets/js/subject_prerequisite_management.js): consumes shared catalog and standalone prerequisite option sets, excluding the current target, instead of receiving the same option array on every row. Modal edit and error restoration use this shared data.
- [`app/standalone_subject_prerequisites.php`](../app/standalone_subject_prerequisites.php): detects incomplete Migration 029 table schemas before enabling writes; treats optional review metadata as optional when displaying legacy prerequisite edges; prevents excluded subjects from being configured as offerings or requirement-review targets.

The direct prerequisite assignment modal and the existing Migration 029 persistence path are retained. No student eligibility enforcement, academic verification, PAOS, Accounting, payment, assessment, or stakeholder approval code was changed in this task.

## Database impact and protection

- Active database: read-only inspection and PHP rendering only; no `INSERT`, `UPDATE`, `DELETE`, DDL, migration, or backup restore was run against it for this change.
- Isolated verification: a private pre-review backup was restored to a disposable database, Migration 031 was applied to that clone for schema consistency, Migration 029 tables and its ledger entry were removed from the clone, the fallback render was checked, and the disposable schema was dropped afterward. The active database was not used as the test target and remained unchanged.
- Historical curriculum, catalog subjects, program associations, prerequisites, payments, assessments, petition IDs, and approval history were preserved.

## Verification results

| Verification | Result |
| --- | --- |
| Live active database/schema and catalog counts | Pass; counts above |
| Full program listing render, read-only Super Admin PHP context | Pass; 100 data rows (80 associations + 20 distinct identity variants), about 449,859 bytes, no displayed database error |
| CCNA-filtered render | Pass; four rows, about 39,521 bytes, no displayed database error |
| Isolated render after removing Migration 029 tables from disposable clone | Pass; four CCNA rows remain visible, missing-schema notice is shown, no database error |
| PHP syntax: `superadmin/subject_prerequisite_management.php` | Pass |
| PHP syntax: `app/standalone_subject_prerequisites.php` | Pass |
| JavaScript syntax: `assets/js/subject_prerequisite_management.js` | Pass |
| Scoped `git diff --check` for implementation files | Pass |
| Global `git diff --check` | Existing unrelated trailing whitespace in `assets/database/schema/current_schema.sql`; implementation-file scoped check passes |
| Authenticated Playwright page/search/edit/save/console checks | Pending; current browser is unauthenticated and the route redirects to Employee Login |

The PHP render is a read-only CLI simulation of the Super Admin rendering context. It is not represented as an authenticated browser test and does not verify an edit/save round trip.

## Screenshots

No authenticated after screenshot could be captured: the current Playwright tab is at `http://localhost/SMART-PETITION-BACKUP/employee/employee_login.php` after navigation to the requested page. Authentication will be needed to complete the required real-browser checks; no login bypass or fabricated session was used.

Existing screenshots are historical references only, not evidence of this change's after state:

- [Earlier authenticated Migration 029 view](./screenshots/subject_visibility_before_authenticated_migration029.png) — shows an earlier interface state, before the current implementation; SHA-256: `876c2a8b79a685125627a99eba4844e1f6e70b81247509ab639bf5b13737d0d6`.
- [Prior isolated CCNA UI reference](./screenshots/subject_visibility_prior_isolated_ui.png) — captured against an isolated environment, not the current live database; SHA-256: `91e9c6416c6a5b39a078131442d8106b779dba1b251c415511a4d6708b0cd753`.

## Remaining limitations

1. Authenticated browser verification of BSIT selection, CCNA search, units, identity distinction, edit modal, persistence, and JavaScript console state remains pending until the Playwright browser is signed in as Super Admin.
2. The exact SQL statement behind historical Apache `42S22` errors cannot be reconstructed from current logs because SQL text and parameters are intentionally omitted. Current read-only rendering succeeds against the active schema.
3. Distinct curriculum identity variants without an exact catalog tuple remain visible as separate records. Migration 029 prerequisite editing is scoped to catalog subjects, so these variants are not assigned a guessed catalog identity.

## Implementation status

**Implemented:** independent subject catalog listing, CCNA visibility, variant distinction, compact prerequisite payload, and safe missing-Migration-029 behavior.  
**Not yet fully accepted:** authenticated Playwright checks and an after screenshot. The implementation should be marked fully accepted only after those browser checks pass.

## Report copy and SHA-256

The Obsidian Development-vault copy is intended to be byte-identical to this report. The final matching SHA-256 is included in the completion response after the copy is made and verified.
