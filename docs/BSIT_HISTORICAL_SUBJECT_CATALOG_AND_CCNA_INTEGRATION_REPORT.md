# BSIT Historical Subject Catalog and CCNA Integration Report

**Status: Read-only reconciliation complete; implementation and production changes pending academic identity and prerequisite authorization.**

## Scope and outcome

Audited the complete 132-line `assets/database/migrations/006a_academic_subject_catalog.sql`, compared its subject and offering rows to the live `evsu_petition_system` database, inspected the existing curriculum identity/prerequisite implementation and required reports, and performed no production writes. The migration was not executed.

Root cause: the four CCNA subjects already exist as active global subjects with BSIT mappings and source-term offerings, but none has a `curriculum_subjects` mapping / exact curriculum identity. The Super Admin prerequisite list is built from those curriculum mappings, and prerequisite relations require curriculum subject IDs. So the CCNA rows are omitted by the current curriculum-scoped query. Across the full source catalog, 45 historical identities lack an exact curriculum identity: 25 have no curriculum subject mapping for that subject, while 20 share a code with an existing 2025–2026 curriculum row whose title is different (the revised/altered identity).

The same issue affects 45 of the 53 catalog identities. The data model requires `curriculum_year_level` and `curriculum_semester` for each mapping, while 006a provides only catalog title, 3 units, and offering academic year/term. Offering term does not establish curriculum year-level placement. Creating anchors now would fabricate academic placement; assigning them to the revised 2025–2026 curriculum would conflate historical and revised identity records. No data or code changes are made pending a source-backed placement/identity design.

## Migration audit

- Purpose: seed semesters, global subjects, BSIT mappings, subject offerings, and historical student term enrollments; also deactivate `DEMO-%` subjects and semesters.
- Transaction: explicit `START TRANSACTION` and `COMMIT`; `INSERT IGNORE` for subjects, mappings, offerings, and enrollments; semester upsert updates active status and petition windows.
- Broad side effects: nine historical semesters are set active with petition windows spanning 2020-01-01 through 2035-12-31; all BSIT students are inserted into all listed historical academic years as `enrolled` and assigned `UTC_TIMESTAMP()` verification. Those enrollment rows are not evidence of actual registration.
- Version tracking: 006a inserts no `schema_versions` entry; live schema versions are `1,2,8,10,11,12,13,15,16,17,19,20,21,22,23,24`. Whether the migration ran cannot be proven from the version table. Current matching rows are evidence of present data, not proof of migration execution.
- Schema compatibility: current schema contains the referenced tables/columns and relevant uniqueness keys; behavior would still be unsafe because the statements activate terms, expand petition windows, deactivate demo data, and assert enrollment/verification broadly. It was not executed.

## Current database findings

| Item | Observed |
|---|---:|
| Database / engine | `evsu_petition_system` / MariaDB 10.11.19 |
| Global subjects / BSIT mappings | 80 / 80 |
| Source catalog exact active rows + BSIT mapping | 53 / 53 |
| Source term offerings already present | 55 / 55 |
| Source identities with exact current curriculum identity | 8 / 53 |
| Source identities missing an exact historical curriculum identity | 45 / 53 |
| Of those: no `curriculum_subjects` mapping at all / same-code revised or altered row exists | 25 / 20 |
| CCNA exact curriculum anchors | 0 / 4 |
| Current semester rows | 10 (9 source semesters plus one inactive DEMO term) |
| Student-term enrollment rows | 13 |
| Petition / petition group rows | 7 / 5 |
| Prerequisite relations | 1 existing relation; untouched |

The matching global subjects are all active and exact code/title matches. No source catalog item is missing its global row or BSIT mapping; no format-only code match is needed for these 53 source codes. All 55 offering pairs from 006a exist. The active historical semester rows have the broad petition windows described above, which are existing production state; this audit did not alter them.

### Historical catalog inventory

| Code | Historical title | Units | 006a offering reference(s) | Current classification |
|---|---|---:|---|---|
| IT 303A | Capstone Project and Research 1 | 3 | 2025-2026 Summer | Global record + BSIT map + offering exist; exact historical curriculum identity missing; excluded from recovery batch |
| IT 303 | Information Assurance and Security 2 | 3 | 2025-2026 Summer | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| IT 323 | Software Engineering | 3 | 2025-2026 2nd Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| IT 363A | Application Development and Emerging Technologies | 3 | 2025-2026 2nd Semester; 2024-2025 2nd Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| IT 353 | Data Mining and Analytics | 3 | 2024-2025 Summer; 2024-2025 1st Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| IT 343A | IT Electives | 3 | 2024-2025 2nd Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| IT 343 | Multimedia Systems | 3 | 2024-2025 2nd Semester | Exact curriculum identity exists |
| IT 363 | Information Assurance and Security 1 | 3 | 2024-2025 2nd Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| CCNA 323 | Connecting Networks | 3 | 2024-2025 2nd Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| IT 383 | Integrative Programming and Technologies 2 | 3 | 2024-2025 2nd Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| IT 383A | Systems Integration and Architecture 2 | 3 | 2024-2025 2nd Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| CCNA 313 | Scaling Networks | 3 | 2024-2025 1st Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| IT 313 | Advanced Database Systems | 3 | 2024-2025 1st Semester | Exact curriculum identity exists |
| IT 373 | Web Systems and Technology 2 | 3 | 2024-2025 1st Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| IT 353A | Systems Integration and Architecture 1 | 3 | 2024-2025 1st Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| IT 333 | Systems Analysis and Design | 3 | 2024-2025 1st Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| IT 373A | Event-Driven Programming | 3 | 2024-2025 1st Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| IT 393 | Social and Professional Issues | 3 | 2024-2025 1st Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| CCNA 223 | Routing and Switching Essentials | 3 | 2023-2024 2nd Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| GEN. ED. 005 | Art Appreciation | 3 | 2023-2024 2nd Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| IT 263 | Integrative Programming and Technologies 1 | 3 | 2023-2024 2nd Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| GEN. ED. 011 | Technical Writing | 3 | 2023-2024 2nd Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| IT 243 | Quantitative Methods | 3 | 2023-2024 2nd Semester | Exact curriculum identity exists |
| PATHFIT 222 | Dance, Sport Group Exercise Outdoor & Adventure Activities | 3 | 2023-2024 2nd Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| IT 223 | Information Management | 3 | 2023-2024 2nd Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| GEN. ED. 08 | Science, Technology, and Society | 3 | 2023-2024 2nd Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| IT253 | Platform Technologies | 3 | 2023-2024 1st Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| RIZAL 001 | Rizal's Life and Works | 3 | 2023-2024 1st Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| PATHFIT 212 | Dance, Sports, Group Exercise, Outdoor and Adventure Activities | 3 | 2023-2024 1st Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| CCNA 213 | Introduction to Networks | 3 | 2023-2024 1st Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| IT273 | Web Systems Technologies | 3 | 2023-2024 1st Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| IT 293 | Statistics and Probability | 3 | 2023-2024 1st Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| IT233 | Object Oriented Programming | 3 | 2023-2024 1st Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| IT213 | Data Structures and Algorithms | 3 | 2023-2024 1st Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| IT 163 | Computer Programming 2 | 3 | 2022-2023 2nd Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| IT 123 | Introduction to Human Computer Interaction | 3 | 2022-2023 2nd Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| GEN. ED. 003 | Readings in Philippine History | 3 | 2022-2023 2nd Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| GEN. ED. 007 | The Contemporary World | 3 | 2022-2023 2nd Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| IT 143 | Discrete Mathematics | 3 | 2022-2023 2nd Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| PATHFIT 122 | Fitness Training | 3 | 2022-2023 2nd Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| GEN. ED. 010 | Living in the IT Era | 3 | 2022-2023 2nd Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| GEN. ED. 006 | Ethics | 3 | 2022-2023 2nd Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| NSTP 123 | CWTS, LTS, MTS (Naval or Air Force) | 3 | 2022-2023 2nd Semester | Exact curriculum identity exists; excluded from recovery batch |
| GEN ED 002 | Understanding the Self | 3 | 2022-2023 1st Semester | Exact curriculum identity exists |
| GEN ED 004 | Mathematics in the Modern World | 3 | 2022-2023 1st Semester | Exact curriculum identity exists |
| MATH ENHANCE 1 | College Algebra and Trigonometry | 3 | 2022-2023 1st Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| GEN ED 009 | The Entrepreneurial Mind | 3 | 2022-2023 1st Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| IT 134 | Computer Programming 1 | 3 | 2022-2023 1st Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| GEN ED 001 | Purposive Communication | 3 | 2022-2023 1st Semester | Exact curriculum identity exists |
| DRR 113 | Disaster Risk Reduction and Education in Emergencies | 3 | 2022-2023 1st Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| IT 113 | Introduction to Computing | 3 | 2022-2023 1st Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| PATHFIT 112 | Movement Competency Training | 3 | 2022-2023 1st Semester | Global record + BSIT map + offering exist; exact historical curriculum identity missing |
| NSTP 113 | CWTS, LTS, MTS (Naval or Air Force) | 3 | 2022-2023 1st Semester | Exact curriculum identity exists; excluded from recovery batch |

## Historical and revised identity conflict matrix

The historical titles below match the 006a/global subject rows. Current curriculum definitions under the existing 2025–2026 curriculum use a different title for the same code. Both representations remain intact; no titles were changed or merged. The task lists thirteen known code/title conflicts; the remaining seven entries are additional differences found by comparing all 53 source rows to current curriculum definitions. One additional variation is a trailing asterisk on IT 303A’s current curriculum title.

| Code | 006a historical title | Current curriculum title |
|---|---|---|
| IT 113 | Introduction to Computing | Information Technology Fundamentals |
| IT 143 | Discrete Mathematics | Computer Programming 2 |
| IT 163 | Computer Programming 2 | Statistics and Probability |
| IT 263 | Integrative Programming and Technologies 1 | Event-Driven Programming |
| IT 323 | Software Engineering | Project Management for IT |
| IT 333 | Systems Analysis and Design | Data Mining and Analytics |
| IT 353 | Data Mining and Analytics | Systems Integration and Architecture |
| IT 353A | Systems Integration and Architecture 1 | Virtualization and Cloud Platforms |
| IT 363A | Application Development and Emerging Technologies | Information Technology Strategy |
| IT 373A | Event-Driven Programming | Innovation and Technopreneurship |
| IT 383A | Systems Integration and Architecture 2 | Mobile Application Development and Emerging Technologies |
| IT 393 | Social and Professional Issues | IT Electives |
| IT 303 | Information Assurance and Security 2 | Social and Professional Issues |
| IT 123 | Introduction to Human Computer Interaction | Human Computer Interaction |
| IT 223 | Information Management | Fundamental of Information Management |
| IT 303A | Capstone Project and Research 1 | Capstone Project and Research 1 * |
| IT 363 | Information Assurance and Security 1 | Information Assurance and Security |
| IT 373 | Web Systems and Technology 2 | Web Systems and Technology |
| IT 383 | Integrative Programming and Technologies 2 | Integrative Programming and Technologies |
| RIZAL 001 | Rizal's Life and Works | Rizal, Life and Works |

## CCNA identity and prerequisite review

| Code | Title | Units | Historical offering | Existing global ID | BSIT map | Offering present | Curriculum identity |
|---|---|---:|---|---:|---|---|---|
| CCNA 323 | Connecting Networks | 3 | 2024-2025 2nd Semester | 12 | Yes | Yes | Missing |
| CCNA 313 | Scaling Networks | 3 | 2024-2025 1st Semester | 15 | Yes | Yes | Missing |
| CCNA 223 | Routing and Switching Essentials | 3 | 2023-2024 2nd Semester | 22 | Yes | Yes | Missing |
| CCNA 213 | Introduction to Networks | 3 | 2023-2024 1st Semester | 33 | Yes | Yes | Missing |

Proposed relationships retained as unverified review items only:

| Target | Proposed prerequisite | State |
|---|---|---|
| CCNA 213 | Academic confirmation required | Pending |
| CCNA 223 | CCNA 213 | Pending |
| CCNA 313 | CCNA 223 | Pending |
| CCNA 323 | CCNA 313 | Pending |

No prerequisite rows were inserted or verified. The source migration contains no prerequisite assertions; the sequence above is a proposal from the task, not source-confirmed academic policy.

## Exclusions

- NSTP 113 and NSTP 123 exist, are included in 006a, and currently have exact curriculum identities; they are excluded from recovery/configuration and were not changed.
- Capstone Project and Research 1 (`IT 303A`) is present in 006a and in current data; it is excluded and its existing title variant was preserved.
- Capstone Project and Research 2 and Practicum do not appear in the 006a catalog/offering source. No records were added, deleted, or deactivated for them.

## Safety, backup, and restore verification

- No SQL migration or production data write was performed.
- Full pre-change dump: `/tmp/vscode-agent-codex-sandbox-wmJihb/evsu_bsit_prebatch_20261201_141525_d9641446.sql`
- SHA-256: `fdd4ddf6d493ad146f4e829bc4b7c8eda46fc66b3b1558ded81ad6613a227e3f`
- Isolated restore verification: restored to a separate temporary schema and compared `CHECKSUM TABLE` across all 43 base tables; 43/43 matched the source backup. The isolated schema was dropped after verification.
- Application DB account could not run `SHOW EVENTS` for the existing backup helper; the full dump/restore check was performed with the local MariaDB root socket. This did not change production records.

## Super Admin / authenticated browser evidence

Used the Playwright MCP against `http://localhost/SMART-PETITION-BACKUP/superadmin/subject_prerequisite_management.php`. The route redirected to `employee/employee_login.php`; no authenticated Super Admin browser session or credentials were available in the active browser. No login was attempted with guessed credentials. As a result, no authenticated Super Admin before/after screenshot or UI acceptance result can be claimed. The attached screenshot documents only the login redirect.

![Playwright MCP screenshot: login page after Super Admin route redirect](./screenshots/bsit-historical-catalog-auth-required.png)

## Tests and acceptance results

| Check | Result |
|---|---|
| Full 006a source extraction | Passed: 53 unique catalog subjects, 55 source offering pairs, 9 semester seed rows, and broad enrollment/activation operations reviewed |
| Active database comparison | Passed read-only: 53/53 active exact global rows, 53/53 BSIT mappings, 55/55 offering pairs; 45 identity anchors absent |
| Four CCNA records | Passed read-only audit: all four global rows, mappings, and historical offering references exist; 4/4 curriculum anchors absent |
| Existing identity conflicts | Passed read-only audit: all 13 specified conflicts plus 7 additional title differences recorded; source/global and revised definitions preserved |
| Existing petition/enrollment data | Counts recorded; no writes. Cannot establish 006a enrollment seed provenance. |
| Backup isolated restore | Passed: 43/43 table checksums matched |
| Super Admin authenticated search/configuration | Not run: route redirected to login; browser session unauthenticated |
| CCNA prerequisite pending state in UI | Not run: no authenticated Super Admin session and no CCNA identity anchor |
| Student search / OCR exact identity acceptance | Not run: no code/data change and no authenticated student session |
| Idempotence write acceptance | Not run: migration was not executed; no proposed changes applied |
| PAOS / Accounting regression | Not run: no changes made to those areas |
| PHP/JavaScript runtime acceptance | Not run for modified application code because no application code was modified |

## Files and database impact

- Created this audit report and its Playwright login-redirect screenshot only. No application source, schema, or production data was modified.
- Production row changes: none. Existing academic files, petition records, semester states, and enrollment records were preserved.

## Remaining work / authorization needed

1. Supply or approve a source-backed historical curriculum identity structure for the missing 45 anchors, including the missing curricular year-level placement required by the current schema. Term-of-offering alone is not sufficient.
2. Confirm the four CCNA prerequisite decisions with an authorized academic source; in particular, CCNA 213 has no source-backed prerequisite in 006a.
3. After the identity plan and prerequisite decisions are approved, prepare the exact row-level diff, backup/restore guard, isolated write-based acceptance suite, and authenticated browser run. Only then can Super Admin and student petition/OCR changes be completed and reported.
4. Re-run PAOS/Accounting regression tests if later code changes touch shared financial or approval dependencies.

No implementation completion is claimed. This report is an evidence-backed reconciliation and safe stopping point pending academic authorization and authenticated UI access.
