# BSIT Standalone Subject Identity Architecture Review

**Status:** Architecture investigation complete. Additive schema and application changes are proposed below; no structural migration or application implementation was performed in this review.

**Purpose:** Let Super Admins see and manage every subject associated with a program without requiring a curriculum placement, while keeping student petition eligibility subject to its own verified academic requirements.

## Executive summary

The current Subject & Prerequisite Management listing is curriculum-derived. It iterates [curriculum_list](../app/curriculum_management.php#L22) and then [curriculum_subjects_list](../app/curriculum_management.php#L160). That means an active global subject linked through `subject_programs` is invisible on this page unless it also has a `curriculum_subjects` row. In the live database, BSIT has 80 associated global subjects; 52 have at least one curriculum mapping and 28 have none. The four CCNA subjects are in the latter group.

A program-scoped catalog query can make all 80 associated subjects visible now, without writing data or creating curriculum placements. This is a possible read-only/transitional listing change, but it would need to label unanchored subjects and withhold the current curriculum-keyed prerequisite editor for them. That alone does not make the missing subjects manageable in the current prerequisite editor: `subject_prerequisites` requires curriculum subject IDs, and save/verification operations update the corresponding `curriculum_subjects` row. Therefore the current storage model cannot hold independently managed prerequisite definitions for an unplaced subject.

**Recommended architecture:** introduce a program-scoped exact subject identity registry, with optional explicit curriculum mappings, identity-scoped prerequisite decisions, and exact identity references on eligibility-related records. Keep curriculum placement optional and separate. Keep subject visibility independent of curriculum activation and verification; keep student eligibility fail-closed until identity, offering, enrollment, and prerequisite checks are satisfied. Preserve existing `subjects.subject_id`, curriculum rows, prerequisite rows, petition data, PAOS, Accounting, and approval history.

This report is the design review only. It does not create a migration, perform a production write, infer academic information, or claim acceptance tests passed.

## Investigation scope and reports reviewed

Reviewed the completed historical catalog audit and these existing implementation reports:

- [Historical catalog audit](./BSIT_HISTORICAL_SUBJECT_CATALOG_AND_CCNA_INTEGRATION_REPORT.md)
- [Standalone prerequisite implementation report](./STANDALONE_PREREQUISITE_MANAGEMENT_IMPLEMENTATION_REPORT.md)
- [Direct prerequisite assignment report](./DIRECT_SUBJECT_PREREQUISITE_ASSIGNMENT_REPORT.md)
- [BSIT batch configuration report](./BSIT_SUBJECT_AND_PREREQUISITE_BATCH_CONFIGURATION_REPORT.md)
- [Student petition prerequisite integration report](./STUDENT_PETITION_PREREQUISITE_INTEGRATION_IMPLEMENTATION_REPORT.md)
- [Phase 5.2.3 identity compatibility report](./PHASE_5_2_3_SUBJECT_IDENTITY_COMPATIBILITY.md)

Inspected the live [Subject & Prerequisite Management page](../superadmin/subject_prerequisite_management.php), [curriculum identity and prerequisite helpers](../app/curriculum_management.php), [petition subject resolution](../app/petitions.php), and [migrations 019](../assets/database/migrations/019_academic_curriculum_prerequisite_foundation.sql) and [021](../assets/database/migrations/021_curriculum_subject_identity_variants.sql). Read-only inspection confirmed the active database is `evsu_petition_system`, schema version 24, MariaDB 10.11.19. Migration 006a was not rerun.

## Confirmed findings

### Program subject catalog and current listing

- `subjects` is the shared global catalog. `subject_code` is globally unique; each row has one global title and units.
- `subject_programs` is the many-to-many program association. Its primary key is `(subject_id, program_id)` and it does not require a curriculum row.
- The active database has **80** global subjects associated with BSIT. The standalone page loads programs, then loops through every curriculum and its `curriculum_subjects_list()` result. It never starts from `subject_programs`, so program-associated subjects with no curriculum mapping do not appear.
- The live database has **52** BSIT-associated subject rows with curriculum mappings and **28** with no curriculum mapping. All four CCNA subjects are among those 28.
- Prior audit confirmed the four CCNA global rows are active, have BSIT associations, and have the 006a historical offerings. Their IDs are 33, 22, 15, and 12, respectively. None has a curriculum-subject identity anchor.
- Across the 53 rows in 006a, all global subject rows, BSIT associations, and 55 source offering pairs already exist. Forty-five lack an exact historical curriculum identity: 25 have no curriculum mapping and 20 have a same-code curriculum row with a different title. The historical/revised title variants remain distinct in the data today.

### Prerequisite data and save path

- Migration 019 defines `subject_prerequisites` with `curriculum_id`, `target_curriculum_subject_id`, and `prerequisite_curriculum_subject_id`; both subject references are foreign keys to `curriculum_subjects`.
- Migration 021 adds curriculum-scoped definitions, but each definition still requires a `curriculum_subject_id`; `(curriculum_id, subject_code)` is unique. This supports revised curriculum wording but does not establish an independent program-level identity.
- The management page builds rows, prerequisite options, verification labels, and availability by iterating curriculum subjects. Its POST handler calls [save_direct_subject_prerequisite_management](../app/curriculum_management.php#L520) with a curriculum ID and target curriculum-subject ID.
- That save function verifies that both target and prerequisites belong to the selected curriculum/program, writes `subject_prerequisites`, and updates verification metadata on `curriculum_subjects`. It can also update the global `subject_offerings` record for the selected term. It cannot save a prerequisite relationship against a `subject_id` or `subject_programs` association alone.
- `curriculum_subjects` requires `curriculum_year_level` and `curriculum_semester`; 006a does not establish either value for the CCNA identities. Creating curriculum rows for visibility or prerequisite storage would invent placement. Making a curriculum active would also mix identity management with activation controls.

### Eligibility and downstream record dependencies

- [student_curriculum_petition_subjects](../app/curriculum_management.php#L1049) still starts with `curriculum_subjects`, joins the owning curriculum and program, then joins the global subject, program association, offering, active term, and an enrollment row with status `enrolled`. It applies exact identity ambiguity and prerequisite/academic eligibility checks afterward. A global BSIT subject without a curriculum mapping is therefore not returned as petitionable by this path.
- `save_petition()` selects an eligible row from that same function, checks its exact code/title against the OCR receipt, and writes the stable `subject_id` plus an optional `curriculum_subject_id` to petitions and petition groups.
- `student_subject_records` currently references `curriculum_subject_id` only. Academic proof records link to those student subject records. Exact historical prerequisite completion cannot be independently represented when no curriculum identity exists.
- `subject_offerings` is keyed by `(subject_id, semester_id)`, not by exact subject identity or program. It controls whether the global catalog subject is offered in a term. It cannot by itself prove which of multiple same-code curriculum identities an offering applies to.
- Existing financial and approval data uses stable subject and petition/group keys. Any new exact identity reference should be supplemental; `subject_id`, existing foreign keys, payment snapshots, and workflow state must remain intact.

## Architecture proposal (before any structural migration)

### 1. Separate the catalog identity from curriculum placement

Add an identity registry scoped by program. Candidate name: `program_subject_identities`.

Proposed fields:

- `subject_identity_id` primary key.
- `program_id` and `subject_id` foreign keys. A matching row in `subject_programs` is required.
- Exact identity values: `subject_code`, `subject_title`, `academic_units`; nullable lecture/laboratory hours where no verified source exists.
- Stable source lineage: `source_kind`, `source_reference`, and a source-local key or fingerprint for idempotent imports. Do not use subject code alone as a key or merge rule.
- Separate review state and audit fields for identity validation. New rows begin unverified unless an authorized source review establishes otherwise.

This identity row has no required curriculum year-level, curriculum semester, curriculum ID, or active curriculum flag. A subject can be listed and edited at program scope without pretending it belongs to a curriculum placement. The global `subjects` row remains the operational/catalog foreign-key anchor; it is not overwritten to display a revised or historical title.

Create an optional mapping table, candidate name `program_subject_identity_curriculum_mappings`, from `subject_identity_id` to an existing `curriculum_subject_id`, including mapping provenance/review metadata. Only an exact, source-supported mapping is recorded. The table does not insert or edit `curriculum_subjects`, and no curriculum activation is required. Existing curriculum records remain authoritative for their own placement metadata.

### 2. Store prerequisite decisions against exact program identities

Add `program_subject_identity_prerequisites` (or an equivalent identity-scoped relation) with:

- target and prerequisite `subject_identity_id` foreign keys;
- a relationship state such as `PROPOSED`, `VERIFIED`, `REJECTED`, or `SUPERSEDED`;
- source reference, proposing/reviewing actor, timestamps, and audit trail;
- self-edge, cross-program, duplicate, and cycle constraints/validation.

The target identity should carry a separate prerequisite-review state so an authorized reviewer can explicitly verify either “no prerequisites” or “listed prerequisites.” A blank edge list is not proof of no prerequisite. Proposed edges never participate in eligibility. Existing `subject_prerequisites` rows remain untouched and continue serving existing curriculum-scoped definitions; new management must not silently translate, overwrite, or mark those rows verified.

### 3. Keep offering scope distinct from identity and eligibility

Retain `subject_offerings` and the existing semester windows. Add an explicit identity-to-existing-offering association only if review confirms the current global offering row is not sufficient to identify the exact variant. The association must reference an existing `(subject_id, semester_id)` offering and the exact program identity; it must not create an offering or activate a semester. No associated offering means “not petitionable.”

This prevents a global subject's term offering from being treated as evidence that every same-code identity is offered. It also avoids rerunning 006a or broadening petition windows.

### 4. Carry exact identity into eligibility records without replacing legacy keys

For future migration design, evaluate nullable `subject_identity_id` foreign keys on:

- `petition_groups` and `petitions`;
- `student_subject_records` (so prerequisite completion references the exact identity);
- any proof-to-record resolution that needs to retain identity context.

Keep existing `subject_id`, `curriculum_subject_id`, payment/accounting links, and workflow keys. A curriculum mapping can coexist as optional context when present. Historical rows remain unchanged and are interpreted using their existing values; no automatic backfill should infer their identity from code alone.

Student search/OCR should match the selected exact identity's code and title. A selected identity must remain bound to its identity ID through the grade-check receipt, petition submission, prerequisite completion lookup, and evidence review. Same-code/different-title records must never be merged or accepted as aliases without a reviewed mapping.

### 5. Keep management visibility independent from eligibility

The proposed Super Admin listing starts from `subject_programs` for the selected program and joins global subject rows, including inactive rows with their state shown, then lists all exact identity variants as distinct rows. Search covers exact code/title and shows source, linked curriculum placement (if any), identity review state, prerequisite review state, and offering associations.

Display and administrative maintenance are not eligibility grants:

- unreviewed identities remain visible and editable to authorized administrators;
- proposed prerequisites remain visibly pending;
- only verified exact identities, verified prerequisite decisions, a legitimate existing active offering, the existing enrolled-term record check, and all existing petition safeguards can pass student eligibility;
- curriculum placement/activation is consulted only when a rule actually depends on that placement, never as a list-visibility prerequisite.

### Conceptual relationship map

```mermaid
erDiagram
  PROGRAMS { int program_id PK }
  SUBJECTS { int subject_id PK }
  SUBJECT_PROGRAMS { int subject_id FK int program_id FK }
  PROGRAM_SUBJECT_IDENTITIES { int subject_identity_id PK int subject_id FK int program_id FK }
  CURRICULUM_SUBJECTS { int curriculum_subject_id PK }
  PROGRAM_SUBJECT_IDENTITY_CURRICULUM_MAPPINGS { int subject_identity_id FK int curriculum_subject_id FK }
  PROGRAM_SUBJECT_IDENTITY_PREREQUISITES { int target_identity_id FK int prerequisite_identity_id FK }
  IDENTITY_OFFERING_ASSOCIATIONS { int subject_identity_id FK int semester_id FK }
  SUBJECT_OFFERINGS { int subject_id FK int semester_id FK }
  PETITIONS { int subject_identity_id FK int subject_id FK }
  PROGRAMS ||--o{ SUBJECT_PROGRAMS : associates
  SUBJECTS ||--o{ SUBJECT_PROGRAMS : catalog
  SUBJECTS ||--o{ PROGRAM_SUBJECT_IDENTITIES : supports
  PROGRAMS ||--o{ PROGRAM_SUBJECT_IDENTITIES : scopes
  PROGRAM_SUBJECT_IDENTITIES ||--o{ PROGRAM_SUBJECT_IDENTITY_CURRICULUM_MAPPINGS : optionally_maps
  CURRICULUM_SUBJECTS ||--o{ PROGRAM_SUBJECT_IDENTITY_CURRICULUM_MAPPINGS : existing_placement
  PROGRAM_SUBJECT_IDENTITIES ||--o{ PROGRAM_SUBJECT_IDENTITY_PREREQUISITES : target
  PROGRAM_SUBJECT_IDENTITIES ||--o{ PROGRAM_SUBJECT_IDENTITY_PREREQUISITES : prerequisite
  PROGRAM_SUBJECT_IDENTITIES ||--o{ IDENTITY_OFFERING_ASSOCIATIONS : eligibility_scope
  SUBJECT_OFFERINGS ||--o{ IDENTITY_OFFERING_ASSOCIATIONS : existing_term_offer
  PROGRAM_SUBJECT_IDENTITIES ||--o{ PETITIONS : exact_identity
```

Names in this diagram are proposed only; no such tables or columns were created by this review.

## Data transition proposal

1. Create a schema-24 isolated clone and test migration DDL there first. Never execute migration 006a.
2. Add identity structures and nullable references only; do not alter or drop existing curriculum, subject, offering, petition, prerequisite, payment, approval, or verification records.
3. Preview identity rows using source-scoped keys. Represent the existing global BSIT row and every exact curriculum definition as separate candidate identities when their code/title/units differ. Do not collapse by code. For matching exact tuples, only link them after documenting the source/provenance rule.
4. Preview curriculum links separately. Add no curricular placement for an identity until an official source establishes the placement; no placeholder year level or semester is acceptable.
5. Preview prerequisite and offering mappings separately. Create no CCNA edge, no “verified none” state, and no identity offering association without authorized evidence.
6. Run idempotence, duplicate-code/different-title, same-program isolation, edge validation, exact OCR/evidence, eligibility fail-closed, and legacy row preservation tests on isolated databases. Perform authenticated Super Admin and student Playwright flows there.
7. Obtain a row-level preview approval before any production data write. Deploy application code in a compatibility phase before using new columns; retain a rollback procedure and a pre-change backup.

## Unresolved academic requirements

- Official historical curriculum year-level placement is absent for the historical catalog identities. 006a offering year/term is not curricular year-level placement.
- The proposed CCNA sequence is not source-confirmed. CCNA 213 still requires an authorized prerequisite decision; CCNA 223/313/323 edges remain proposals until reviewed.
- Exact title/code/unit identity provenance for historical and revised variants must be established from authoritative sources. The 006a SQL is a historical data reference, not a curriculum-placement document.
- No lecture/laboratory split may be inferred from subject titles or 3-unit totals. PAOS/Accounting must keep its existing verified-input rules.
- The existing migration does not provide identity-scoped offering applicability. Academic review must determine which exact identity a legacy global offering supports before identity-specific petition availability is enabled.
- An authenticated isolated Super Admin/student browser setup remains necessary for UI acceptance; the prior audit browser redirected to Employee Login.

## PAOS, Accounting, and approvals protection

No PAOS, Accounting, financial computation, payment, or approval code was changed. Proposed exact identity references are supplemental. Continue using stable `subject_id`, existing financial snapshots, verified academic component requirements, and the server-owned approval sequence. Do not derive fee multipliers or verified academic units from the new identity catalog until an authorized source is recorded.

## Backup preservation

The previously verified full database backup was copied out of the temporary agent directory to a private permanent directory:

- Private backup: [private verified backup](/home/kean/.local/share/evsu_petition_backups/evsu_petition_system_006a_architecture_review_20261201.sql)
- Directory mode: `0700`; backup file mode: `0600`; owner: `kean`.
- SHA-256 of original temporary backup and private copy: `fdd4ddf6d493ad146f4e829bc4b7c8eda46fc66b3b1558ded81ad6613a227e3f`.
- This is byte-identical to the backup previously restored and verified against 43/43 base-table checksums. The copy was hash-verified; no production data was changed.

## Actual implementation and validation results

| Item | Result |
|---|---|
| Read-only code/schema/database architecture review | Completed |
| Private copy of verified backup | Completed; mode and SHA-256 verified |
| This workspace report and identical Obsidian copy | Created; SHA-256 equality verified |
| Subject listing changed to include unanchored subjects | Not implemented in this architecture review |
| New tables/columns or migration file | Not implemented; this report intentionally precedes structural migration design approval |
| Migration 006a | Not rerun |
| Production database rows or schema | No writes |
| Authenticated browser checks | Not run in this review |
| Isolated migration/write acceptance tests | Not run; no migration or application change was made |
| PAOS/Accounting/approval regression | Not run; those files and workflows were not modified |

## Implementation decision

Proceed first with a review of the proposed identity registry, optional curriculum mapping, identity-scoped prerequisite review, and offering association. Once the architecture and authoritative data sources are approved, prepare a concrete migration proposal and isolated-database test plan. Do not implement or execute structural changes until that review is complete.
