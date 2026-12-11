# Subject Deduplication and Permanent Duplicate Prevention

**Project:** SMART-PETITION-BACKUP  
**Verified:** 2026-12-07  
**Status:** Deduplication and scoped duplicate guards are implemented in the local project and active local database. The remaining academic eligibility and automatic-offering policy items are listed under Limitations; no external production deployment is claimed.

## Confirmed Root Cause

CCNA 223 is not duplicated in the master catalog, curriculum mappings, or program identity table:

| Record | Verified value |
|---|---|
| Master subject | `subject_id=22`, `CCNA 223`, “Routing and Switching Essentials”, 3 units, BSIT |
| Program identity | `program_subject_identity_id=22`, same code/title/units, program 1 |
| Curriculum mapping | No exact CCNA 223 row in `curriculum_subjects` |
| Petition offerings | Two rows for identity 22: term 7 (2023–2024, 2nd Semester, stored Year 2) and term 10 (2022–2023, 1st Semester, year level NULL) |

The duplicate card was caused by joining the one identity to both open historical offering rows. Both terms are active and have open petition windows. The student query returned a selectable row per term. The backend now groups eligible results by normalized program subject identity and retains one row, using the newest available processing term. CCNA 223 therefore appears once, with term 7 used for petition processing in this data set.

The two stored term rows do **not** establish CCNA 223’s academic placement. There is no curriculum mapping, and the offering rows disagree. The UI now shows “Academic placement pending” for CCNA 223 rather than presenting the stored Year 2 value as authoritative. No academic placement was guessed or written.

## Duplicate Inventory and Canonical Mapping

The full active inventory found seven BSIT pairs with equivalent normalized code, title, and units. The canonical master is the member referenced by the stored curriculum mapping. Each pair has matching program, department, description, and units. The alias master had no curriculum mapping; the canonical member had one.

| Alias ID | Canonical ID | Normalized code | Subject | Preserved curriculum placement |
|---:|---:|---|---|---|
| 40 | 64 | `GENED003` | Readings in Philippine History | Year 1, 2nd Semester |
| 23 | 76 | `GENED005` | Art Appreciation | Year 2, 2nd Semester |
| 45 | 61 | `GENED006` | Ethics | Year 1, 1st Semester |
| 41 | 71 | `GENED007` | The Contemporary World | Year 2, 1st Semester |
| 37 | 67 | `IT213` | Data Structures and Algorithms | Year 2, 1st Semester |
| 36 | 68 | `IT233` | Object Oriented Programming | Year 2, 1st Semester |
| 30 | 69 | `IT253` | Platform Technologies | Year 2, 1st Semester |

The stored placements above remain attached to their original curriculum subject rows. Their document-review states are `REVIEW_REQUIRED` or `EXTRACTED`, so they are preserved for review but are not treated as verified academic placement by the student picker. The picker displays placement only from an exact curriculum mapping whose mapping and document review states are both `VERIFIED`.

Each pair had one legacy `subject_offerings` row on the alias subject and one row on the canonical subject. The alias offerings were retained. The old standalone identities were not deleted: their exact code, title, units, lecture/lab hours, prerequisite links, and offering history remain. Their `subject_id` now points to the canonical master. This preserves differences in class-hour data rather than overwriting them.

No petition, petition group, assessment, payment, approval, or PAOS record referenced the seven alias master IDs in the inspected foreign-key dependents. Alias subject rows are marked inactive and retained; alias-to-canonical mappings are stored in `subject_master_aliases`. Their program links were moved to the canonical master. The active catalog now has zero normalized duplicate master identities within program scope.

### Preserved Identity Differences

The duplicate master pairs had standalone identity rows with different lecture/laboratory values. The legacy catalog identities contain `0/0`; their curriculum-linked counterparts contain `3/0` for the four GE subjects and `2/3` for IT 213, IT 233, and IT 253. These rows were retained separately because the authoritative class-hour source has not been verified. No class-hour values were merged or rewritten.

No additional active normalized code/title/unit collision remained after the seven aliases were reconciled. Similar-but-different titles or codes were not automatically merged.

## Implementation

The additive schema change is migration 040 in [040_subject_identity_deduplication.sql](../assets/database/migrations/040_subject_identity_deduplication.sql). It creates:

- `subject_identity_registry`, uniquely keyed by program, normalized code, normalized title, and units, with the canonical master subject ID;
- `subject_master_aliases`, recording the retired master ID, canonical ID, program scope, identity values, and merge reason.

Six MariaDB triggers in [040_subject_identity_guards.sql](../assets/database/migrations/040_subject_identity_guards.sql) protect program subject mapping inserts/updates and subject code/title/unit edits. The composite database key permits separate identities in separate program scopes and permits same-code records with different title or unit identity. The existing exact global `subjects.subject_code` unique key was not changed.

The reviewed reconciliation is in [reconcile_subject_identity_duplicates.php](../tools/reconcile_subject_identity_duplicates.php). It verifies the pair fields and curriculum mapping, refuses unexpected dependents, updates standalone identity foreign keys, preserves legacy offering rows, archives aliases, seeds registry claims, and records schema version 40 in one DML transaction. DDL was applied by the local database administrator because the application DB account has DML-only privileges.

Application writes now normalize code punctuation/case consistently and reserve the scoped identity:

- [subject_identity.php](../app/subject_identity.php) centralizes normalization, registry lookup/reservation, and duplicate error handling.
- [management_action.php](../superadmin/management_action.php) checks Super Admin create/edit actions and returns “This subject already exists.” for duplicate identity conflicts.
- [standalone_subject_prerequisites.php](../app/standalone_subject_prerequisites.php) guards exact program identity creation and edits.
- [curriculum_management.php](../app/curriculum_management.php) routes legacy CSV imports through the same program-scoped identity registry and consolidates eligible subject results server-side.
- [curriculum_document_import_service.php](../app/curriculum_document_import_service.php) resolves equivalent identities to the canonical master and rejects conflicting claims.

The picker in [student_apply.php](../student/student_apply.php) now says “Search subjects” and “available subjects”, removes historical academic-year labels, and displays only verified curriculum placement. [student_apply.js](../assets/js/student_apply.js) updates the filtered count with the same terminology. The database-backed student query, rather than JavaScript filtering, emits one subject row for equivalent identities.

Schema notes were appended to [current_schema.sql](../assets/database/schema/current_schema.sql) and [MIGRATION_HISTORY.md](../assets/database/documentation/MIGRATION_HISTORY.md).

## Active Database Changes and Backup

The local active database is `evsu_petition_system`. Before applying migration 040, a full `mysqldump --single-transaction --routines --triggers --events` backup was created and gzip-verified:

- Backup: `/home/kean/.local/share/evsu/migration_backups/evsu_petition_system_before_subject_dedup_20261207_0214.sql.gz`
- SHA-256: `64a2e811c6b07689525befd9a547e8c4cdd1abc08fefd0183958695100d998e8`
- File mode: `0600`; parent directory mode: `0700`

Post-change checks returned schema version 40, 7 aliases, 92 scoped registry claims, all 6 integrity triggers, zero active aliases, 7 preserved legacy alias offerings, both CCNA offerings, and zero normalized duplicate active master groups.

No financial, petition, approval, or PAOS records were edited. The migration did not change subject academic placement, prerequisite status, offering eligibility, minimum petitioner counts, or payment data.

### Rollback

For a complete rollback, stop local application writes and restore the full pre-change backup to `evsu_petition_system` using the MariaDB administrator account, for example:

```sh
gzip -dc /home/kean/.local/share/evsu/migration_backups/evsu_petition_system_before_subject_dedup_20261207_0214.sql.gz \
  | /opt/lampp/bin/mysql --protocol=SOCKET --socket=/opt/lampp/var/mysql/mysql.sock --user=root evsu_petition_system
```

Verify the restored schema marker and subject IDs before reopening the application. A full restore also replaces any records written after the backup; preserve and reconcile later records before restoring. Do not use `git reset` or blanket checkout to roll back project source because the working tree contains unrelated accepted changes. Revert only the files listed above if a source rollback is needed.

## Acceptance Results

All database acceptance tests ran against a disposable isolated schema cloned with subject/curriculum data and no production student or financial rows. A fresh synthetic student and synthetic prerequisite decision were used for picker testing.

| Check | Result |
|---|---|
| CCNA 223, two retained historical offerings, one backend subject row | PASS |
| Newest open processing term selected while academic placement remains pending | PASS |
| No equivalent subject identity duplicated in the returned eligible set | PASS |
| Seven aliases archived; seven canonical curriculum mappings and their placement values preserved | PASS |
| Existing prerequisite/identity rows remain linked after master canonicalization | PASS |
| Equivalent code punctuation/case cannot reserve a second scoped master identity | PASS |
| Database trigger rejects a conflicting program mapping and subject edit | PASS |
| Import resolver maps formatting variants to the canonical identity | PASS |
| Concurrent program mapping attempts produce one canonical claim and one rejection | PASS, repeated twice |
| Same subject identity can be claimed under a separate program scope | PASS |
| Student academic placement is not inferred from an unverified offering row | PASS |
| Browser page, authenticated synthetic student | PASS: CCNA 223 appeared once; searching “CCNA 223” showed one result and “1 available subject”; selection advanced to Grade Verification |
| PHP syntax for changed PHP files; JavaScript parse check | PASS |
| BSIT source dataset prerequisite integrity test | PASS: 47 records, 27 prerequisite edges, acyclic graph |

The disposable database, synthetic account, test credentials, and browser session files were removed after acceptance. The active backup remains for rollback.

## Limitations and Next Required Decision

1. **Academic range limit:** prior accepted implementation intentionally did not gate availability on student-selected target preferences. The current schema has `students.year_level` and profile target year/semester fields, but those do not establish registrar-authorized standing or an authoritative limit. The duplicate fix preserves existing server-side enrollment, prerequisite, failed-grade, duplicate-submission, petition-window, and batch checks; it does not invent a new year/semester limit. A verified authority field or explicit rule is needed to apply the requested academic range limit safely.
2. **Manual offering and batch setup:** the accepted workflow requires an authorized petition offering and open Super Admin-managed batch. This change removes duplicate offering rows from the student selection result, but it does not synthesize offering or batch records. Automatically creating them would change current authorization and minimum-petitioner workflow behavior; that policy was not inferred.
3. **Academic placement review:** CCNA 223 has no exact curriculum mapping; its year-level/semester placement remains pending. The seven retained canonical curriculum rows have extracted or review-required status and must remain pending until their source records are reviewed. Missing year levels were not filled.
4. **Global exact-code constraint:** the legacy `subjects.subject_code` column remains globally unique for exact strings. This work adds a program-scoped normalized identity constraint; it does not remove or broaden the old exact-code schema rule.
5. **Import acceptance scope:** the importer paths now use the shared registry and were exercised through isolated registry resolution/constraint tests. A complete authenticated curriculum-document upload/import was not performed in this acceptance run.

The local project and active local database contain the deduplication changes. No external production deployment was performed or verified.
