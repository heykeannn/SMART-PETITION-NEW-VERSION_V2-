# Student All Available Subjects — Final Acceptance and Migration Compatibility

**Run date:** 2026-12-07  
**Status:** The outstanding current-schema prerequisite acceptance and same-group end-to-end workflow acceptance are complete in an isolated disposable candidate environment. Candidate integration remains privately staged; active-database migration and deployment remain intentionally blocked.

## Scope and safeguards

Read the latest relevant project reports: [Student All Available Subjects Implementation Report](./STUDENT_ALL_AVAILABLE_SUBJECTS_IMPLEMENTATION_REPORT.md) and [Phase 9.2 Clean Deployment Candidate Report](./PAYMENT_PHASE_9_2_CLEAN_DEPLOYMENT_CANDIDATE_REPORT.md). The approved searchable subject-card UI and the removal of target academic restrictions were retained. Existing project source changes were preserved. All migration and workflow mutation tests used fresh disposable databases with restricted runtime accounts; no active-database migration, financial-record write, or deployment was performed.

## Migration compatibility

### Active database

The active schema ledger contains versions 34, 35, and 39 but not 36–38. Migration 039 is the student offering migration. The five Phase 9.2 payment/GPC tables are absent: `payment_confirmations`, `group_payment_certification_sequences`, `group_payment_certifications`, `group_payment_certification_members`, and `group_payment_certification_events`. Therefore a schema marker of 39 does not establish that payment migrations 036–038 have been applied.

Repository inspection found no shared migration runner for versions 036–039. `tools/migrate_database.php` only handles versions through 3; readiness checks are feature-specific. The candidate must apply its reviewed SQL migrations explicitly and verify each required object. No max-version comparison should be used to skip 036–038.

The active ledger is a different environment from the Phase 9.2 clean candidate. Its existing marker 39 refers to the student schema, so the production candidate must apply missing 036–038 explicitly and must not replay 039. In the separate demonstration environment, 036–040 already mean isolated mock payments, PayMongo test checkout, GPC, immutable GPC documents, and mock executive approvals. The student schema is assigned 041 there. These identifiers are distinct by environment; the migration files must not be mixed across environments.

### Private clean-candidate rehearsal

A fresh marker-33 clone received 034, 035, candidate 036–038, then the history-safe student 039 migration. The verifier checked 82 conditions individually: all four markers, five tables, every required column, indexes, foreign keys and checks, plus the revised offering column type, nullability, composite identity/term primary key, identity/semester foreign keys, and removal of the old same-term enrollment foreign key. All 82 passed.

The revised private 039 migration skips automatic year-level assignment for any offering referenced by a petition group. In the rehearsal, all 9 group-referenced offering rows retained null year level. The application’s verified enrollment requirement remains enforced independently during offering lookup and final submission. The project’s original migration file was left unchanged; only the private candidate copy was made history-safe.

### Separate demonstration rehearsal

A separate fresh demonstration clone applied 034–035, that environment’s 036–040, and the student migration as 041. Its ledger ended at 41 without reusing an identifier within the same environment. Its mock payment session/event, PayMongo checkout/webhook, GPC, immutable-document, and mock-executive-approval objects remain present. The private presentation app retains the executive-approval hooks. Nine group-referenced offerings in this clone kept their year level null after migration 041.

### Active academic metadata

Read-only inspection found 30 offerings with no year level. Five offerings are referenced by historical petition groups; three of those still have a null year level. No level was guessed or assigned, and no historical offering was rewritten. The 30 pending records remain for authorized Super Admin review.

## Registration test resolution

The failed personal-domain assertion was a test-fixture setup defect. The fresh registration test database did not seed the `require_evsu_email` setting, so the application correctly retained its secure default (university email required). The fixture also omitted the official roster migration needed by its roster assertions, and its OTP-message regex expected an obsolete label. The fixture now seeds the setting, applies the roster migration in its temporary database, and accepts the current OTP label. No university-email or registration security policy was relaxed.

Rerun command:

```sh
LOGIN_TEST_DB_USERNAME=root LOGIN_TEST_DB_PASSWORD= LOGIN_TEST_REGISTRATION_ONLY=1 php tests/login_database.php
```

Result: **82 checks passed**; the temporary database and mail sink were removed by the test.

## Fresh student acceptance

### Passed

- The actual rendered student Apply page showed offerings spanning multiple academic terms and synthetic year levels. The approved searchable card interaction was retained.
- A fresh isolated offering test passed 9 checks: same identity in multiple terms; correct synthetic year levels; cross-program offering hidden and rejected by the final resolver; cross-term offering available to a student with verified enrollment in another term; no enrollment row silently added for the target term; no offerings for a student without verified enrollment; and stale final submission rejected after Super Admin disabled the offering, with no petition row created.
- A fresh no-prerequisite petition was submitted through the rendered student UI and persisted. Its subject identity, offering year level, term ID, academic year, and group association were recorded. The browser workflow’s synthetic offering was `SYN 111`, Year 1, 2023–2024 Second Semester (term 7).

### Not yet accepted

The stale legacy HTTP fixture was not changed or used to alter application policy. Its expected curriculum-subject architecture is obsolete for this acceptance. Instead, fresh synthetic records were created in the current standalone identity/offering schema and configured through the Super Admin prerequisite configuration path. Using the rendered Student Apply page, the target subject evidence contained grade 5.0 and was rejected for failing the target grade requirement. The three configured prerequisite identities accepted real synthetic PDF uploads showing grades 1.0, 2.0, and 3.0; Department Head review marked all three as verified and passed. The petition became ready only after all three passed, then submission succeeded. Repeating the same subject/term application while the first petition was active produced the active-petition and already-awaiting-review denials; the submit control was disabled, and no duplicate petition was created. No OCR grading or prerequisite business rule was changed.

Acceptance ran on fresh synthetic student `SYN-CLOSE-001`, program BSIT, with verified enrollment in term 7 (2023–2024 Second Semester), and fresh CLZ 101/102/103 prerequisite identities plus target CLZ 201. The configured offering was Year 2. The resulting group was 45 (`PET-2026-0001`), identity 85, subject row 87. The actual displayed subject card and the stored petition resolve to this same target and term.

## Downstream workflow compatibility

Prior isolated synthetic workflows were exercised:

1. **Rendered student workflow:** 40 browser checks passed through student submission, Department Head evidence review and instructor assignment, Accounting assessment, Accounting approval, Campus Director, VPAA, President, PAOS V1–V6 generation, student authorization, PDF preview/download, and access-denial checks. The database row and PAOS V1 snapshot retained the selected subject and academic term. This path used the existing direct manual-payment route and did not run Cashier/GPC.
2. **Phase 9.2 Cashier/GPC regression:** the integrated candidate regression passed its 55 acceptance assertions on a separate synthetic group, covering assessment forwarding, Cashier publication, provider-neutral payment confirmations, verified payment records, GPC certification, Accounting approval, Campus Director, VPAA, President, and all six PAOS documents. The six stored PDFs passed SHA-256 integrity checks; the test also verified the historical PAOS snapshot remained unchanged after an assessment-rate update. This group was seeded by the isolated workflow fixture rather than submitted through the student browser.

### Fresh single-group closure acceptance

One new petition submitted through the rendered searchable subject-card interface was carried as group 45 / `PET-2026-0001` through the complete chain:

1. Student submission after target grade and prerequisite evidence validation.
2. Department Head verified four uploaded records (target plus three prerequisites), assigned Synthetic Faculty, and approved the petition group.
3. Accounting saved and forwarded a formula-based assessment: ₱200.44 hourly rate × 3 units × 6 weeks × 1.15 LEC multiplier = ₱4,149.108 unrounded, ₱4,149.11 published total, one petitioner and ₱4,149.11 individual share.
4. Cashier published the unchanged assessment.
5. Accounting recorded the isolated synthetic official receipt for ₱4,149.11; the Cashier payment monitor displayed fully paid, with zero balance.
6. Cashier issued valid GPC `EVSU-GPC-2026-000001` for ₱4,149.11 assessed and ₱4,149.11 verified. Accounting approval passed the GPC evidence gate and recorded the separate accounting-approved event.
7. Accounting, Campus Director, VPAA, and University President each approved through the rendered authenticated workflow pages. The group finished `Approved`, and PAOS `EVSU-PAOS-2026-000004` finished `finalized`, Version 6.

Read-only database verification confirmed group 45, petition 39, subject row 87, program-subject identity 85, term 7, Year 2, AY 2023–2024 Second Semester, group assessment 9, and individual assessment 16. Every PAOS revision snapshot V1–V6 retained `PET-2026-0001`, CLZ 201 / “Synthetic petition target,” term and academic year, group identity, and petitioner; V2–V6 also retained the same hourly rate, units, weeks, multiplier, published assessment, individual share, and later approval timestamps. All five configured approval stages are recorded approved. Assessment identity 85 equals the petition group identity 85.

The stored PAOS revision SHA-256 values were recomputed from their private PDF files and matched all six database hashes:

| Revision | Workflow stage | SHA-256 | Integrity |
| --- | --- | --- | --- |
| V1 | Department Head | `fe202e05909f6862c7038db106c45155a1219656a769d102c33803c2e4ce52ca` | Pass |
| V2 | Cashier publication | `94ef745c99912f9e796d8407bfa85d96aa5c8d286fe8f8f8102ab340410ce1fb` | Pass |
| V3 | Accounting | `3322b21e74c617154836e0cd375a26bef3f5d14d07dd3b95dfdfb0c51c1fb881` | Pass |
| V4 | Campus Director | `60a42457ad537cf676b0bb03637a4e386d91bd5cb15d9ab27d55aeae292e50d5` | Pass |
| V5 | VPAA | `f03dd924fd62cb8d0af0deb1efd0fac506bd1bc92394faaab0b4839b1bf46b34` | Pass |
| V6 | University President | `cd484f3d347871ded24bef0b480cfc0809a9858b0c0e8c3e25556005eb21da0a` | Pass |

The immutable GPC PDF hash also matched its stored bytes (`88ffdc7e55f0c9a007b3f13507ddcb83bfb2e2e27022f119efe84ab0183f05ea`); the certification snapshot hash was `5a312f9aad682cdfaf78b9f382387a7ac47e935cbe4fd09063e05f7d210eef7a`. This was one synthetic group in an isolated Phase 9.2 candidate clone with its own restricted test database and uploads. It did not modify active financial records, deployment artifacts, or application source.

## Private deployment candidate and presentation compatibility

The approved student revision was integrated into a private Phase 9.2 candidate copy and a separate demonstration copy. Candidate focused acceptance included rendered-browser checks and the Cashier/GPC regression. The production candidate retains provider-neutral payment support; the demonstration copy retains isolated mock payment and VPAA/President auto-approval behavior. The candidate watermark source was not changed; the original candidate report’s watermark SHA-256 remains `b52ab43e42c57ebe8dc520b9694ef6c3f9b004bada3b699a9cfb5b1947eecb03`.

A sanitized private bundle was generated at `/home/kean/.local/share/evsu/phase3_staging/phase9_2-student-final-20261206/release-artifacts.zip`. Its SHA-256 is `1c05d0e829c9488069fb638f5c5432282d465a6354a3fc3040a53e4461b21ff4`. Included component hashes:

- Original Phase 9.2 payment candidate patch: `212df9219a74fc82fb427d8d253b831dd7508dfbb9ab9cf016ee7571fe94169a`.
- History-safe candidate migration 039: `81568647933f9084f965213e47f903131f2ca73f6182bc412bab2cdfc36b484b`.
- Separate presentation migration 041: `a4f3f965abd4b1a658ef66b5d60cd7ab71434562693f6e8055fd32382b714bd3`.
- Candidate migrations 036, 037, and 038: `c6999a3c5f5f9d7849b0bf46305087ca63b9f9f3f5dc763f95e829c5081cbf9b`, `c764771e6fdb5075d5d7efe884f543822b362ef5c434a7cc81ace204ee0a0d35`, and `ff3f3706e254e9a331e56c9840e9a82248da01d2964954c8307ff05aa66cd642`.

The bundle is a private staging artifact only; it is not deployed or an authorization to deploy. No active payment data or migration state was changed.

## Integrity observations and limitations

The isolated test harness compares a full active-table baseline before cleanup. During this run, that comparison found a difference in `audit_logs` only; the other table hashes matched. All acceptance mutations were directed to disposable databases, and no active-database write was issued by this run. The audit-log difference’s provenance is not established here, so the active baseline cannot be described as wholly unchanged. Disposable environments were retained rather than cleaned up when the harness detected this difference.

The acceptance items requested for this closure are complete. The earlier harness recorded an `audit_logs` baseline difference whose provenance was not established; that unrelated historical discrepancy remains a limitation of the old harness cleanup comparison. This closure used a separate restricted disposable database and did not issue any active-database write. Keep the 30 missing year levels pending Super Admin review; do not infer them from historical records.

No Phase 10 work was started. No active database migration or deployment was performed.
