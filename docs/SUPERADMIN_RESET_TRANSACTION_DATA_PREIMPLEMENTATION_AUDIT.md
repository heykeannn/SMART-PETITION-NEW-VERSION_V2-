# Super Admin Reset Transaction Data — Pre-implementation Audit

**Date:** 2026-12-07 (Asia/Manila)

**Scope:** Read-only source, report, filesystem-metadata, and live-schema audit. The only files created for this task are this report and its requested matching copy. No SQL mutation, migration, dump import, payment, or reset test was performed.

## 1. Executive summary

**Verdict: BLOCKED — DATABASE INTEGRITY OR SAFETY ISSUES.** Do not implement or run a transaction reset against the current target. Direct read-only inspection identified the configured active database as `evsu_petition_system` (MariaDB 10.11.19), not an exact disposable demonstration database. The database account used by the app has `SELECT, INSERT, UPDATE, DELETE` privileges on it; the cashier financial workflow flag is enabled. A reset-only flag, exact demo database allowlist, global maintenance lock, recent backup rehearsal, and reset-specific audit protocol do not exist.

The database has 64 InnoDB tables and 2,752 rows. All 136 foreign-key constraints were checked for orphaned rows; none were found. This supports current referential consistency, but not reset safety. The live migration ledger tops out at version 40, while current reports claim version 42 and live objects from migrations 041 and 042 are present. Conversely, the Group Payment Certification service exists in the working tree but its four required tables are absent. The mismatch needs a separately authorized integrity/deployment reconciliation before implementation.

The active payment rows are all manual-OR payments (4 rows, status `paid`); all 5 group assessments and 6 fee assessments are `issued`. HitPay attempt tables exist but contain no attempts. Maya is disabled for the active database by the current sandbox guard. A separate private Maya SQLite store was found with 7 attempts, including 2 pending; it is not the active MySQL ledger and must not be deleted or reset as part of this feature.

## 2. Documentation and source reviewed

Latest relevant reports reviewed include [Student Pay Now Sandbox Integration](./STUDENT_PAY_NOW_SANDBOX_INTEGRATION_REPORT.md), [Phase 9.3.2 Maya Sandbox Acceptance](./PAYMENT_PHASE_9_3_2_FINAL_MAYA_SANDBOX_ACCEPTANCE_REPORT.md), [Active Petition Subjects Synchronization](./ACTIVE_PETITION_SUBJECTS_SYNCHRONIZATION_REPORT.md), [Payment Phase 3.3 Deployment](./PAYMENT_PHASE_3_3_FINANCIAL_WORKFLOW_DEPLOYMENT_REPORT.md), [Group Payment Certification Phase 6.1](./PAYMENT_PHASE_6_1_FINAL_CERTIFICATION_ACCEPTANCE_REPORT.md), [Payment Phase 9.2 Candidate](./PAYMENT_PHASE_9_2_CLEAN_DEPLOYMENT_CANDIDATE_REPORT.md), [Maya Sandbox Integration](./PAYMENT_PHASE_9_3_LARAVEL_MAYA_SANDBOX_INTEGRATION_REPORT.md), [Cashier Workflow Readiness](./PAYMENT_CASHIER_WORKFLOW_READINESS_AUDIT.md), [Current Student Petition Workflow](./CURRENT_STUDENT_PETITION_APPLICATION_WORKFLOW_AUDIT.md), [PAOS Complete Audit](./PAOS_COMPLETE_IMPLEMENTATION_AUDIT.md), [Instructor Rate UI Report](./SUPER_ADMIN_INSTRUCTOR_RATES_UI_IMPROVEMENT_REPORT.md), [AI Restoration Handoff](./AI_RESTORATION_HANDOFF.md), [Database Restoration Verification](./DATABASE_RESTORATION_VERIFICATION.md), and [Full System Restoration Audit](./FULL_SYSTEM_RESTORATION_AUDIT.md).

Historical claims were not treated as current proof. The November 29 restoration/handoff reports document the earlier recovery and verification at 38 tables/version 19, including a read-only integrity check at that time; they do not certify the current schema. The December 5 Phase 3.3 deployment report recorded version 35; a December 7 Active Petition Subjects report claims version 42. The live read-only query on this audit date found 64 tables but a maximum ledger version of 40. No post-restore integrity report matching the current schema-40 live state was located. This inconsistency is itself a blocker. The December 7 Student Pay Now report also records Maya disabled for the institutional database and isolated sandbox use only.

The complete worktree is heavily changed: `git status --porcelain` reported 494 entries (100 modified/deleted tracked entries and 394 untracked entries). All were preserved; no checkout, reset, stash, cleanup, or implementation edit was made.

## 3. Current database integrity and compatibility

| Check | Live read-only result |
|---|---|
| `DATABASE()` | `evsu_petition_system` |
| Server | MariaDB `10.11.19-MariaDB` |
| Storage | 64 base tables; all inspected tables use InnoDB; 2,752 exact rows counted with per-table `COUNT(*)` |
| Schema ledger | 28 rows; versions `1,2,8,10,11,12,13,15,16,17,19,20,21,22,23,24,25,26,27,29,30,31,32,33,34,35,39,40`; maximum 40 |
| Referential integrity | 136 foreign-key constraints across 145 constrained columns; 0 orphaned constraints in anti-join scan |
| Delete rules | 131 `RESTRICT`, 3 `CASCADE`, 2 `SET NULL` constraints |
| Other database objects | 6 triggers (all subject-identity guard/register triggers); no views or routines; FK graph has no cycle |
| GPC objects | `group_payment_certification_sequences`, `group_payment_certifications`, `group_payment_certification_members`, and `group_payment_certification_events` are absent; migration 039 immutable-document changes cannot be active without the base GPC tables |
| Migration 041 objects | `hitpay_payment_attempts` and `hitpay_payment_audit_events` are present, both empty, but marker 41 is absent |
| Migration 042 object | `program_subject_petition_availability` is present with 70 rows, but marker 42 is absent |
| Current source dependency gap | `app/group_payment_certification.php` is present, but required live tables are absent; current-source GPC cannot be assumed deployable against this schema |
| Active workflow risk | `CASHIER_FINANCIAL_WORKFLOW_ENABLED=true`; five group assessments and six fee assessments are issued |
| Maya active-database gate | `maya_is_sandbox_enabled()` returned false for this database. No Maya checkout should be possible through the active institutional identity guard |
| App database account | Has `SELECT, INSERT, UPDATE, DELETE` on `evsu_petition_system` and broad privileges on several named test schemas. No `evsu_phase9_3_demo_*` schema was visible to the current account |

The absence of markers 41/42 despite their objects, and absence of migration 038 GPC tables while current source includes GPC, make the live database/source pairing noncanonical. Do not “repair” ledger rows or run migrations as part of this audit. The exact causal sequence (partial migration, marker loss, restore, or report drift) cannot be determined from read-only current state alone.

### Snapshot of active transaction tables

| Table | Rows | Notes |
|---|---:|---|
| `petition_groups` | 13 | Active/historical group records; retain IDs only if selectively reset after approval |
| `petitions` | 10 | Student applications |
| `petition_group_members` | 10 | Membership links |
| `petition_documents` | 10 | Petition evidence references; all 10 referenced files present |
| `petition_document_ocr_claims` | 3 | OCR claim data keyed to petition documents |
| `petition_prerequisite_evidence` | 2 | Links petitions to academic proofs; proof rows may also be retained academic records |
| `petition_administrative_actions` | 3 | Transaction decisions/actions |
| `petition_approvals` | 16 | Approval workflow rows |
| `group_assessments` | 5 | All status `issued` |
| `group_assessment_workflow_events` | 4 | Cashier/assessment event history |
| `fee_assessments` | 6 | All status `issued` |
| `payments` | 4 | All provider `manual_or`, status `paid`; no reset authorization implied |
| `hitpay_payment_attempts` | 0 | Schema present; no active attempts |
| `hitpay_payment_audit_events` | 0 | Schema present; no events |
| `paos_documents` | 4 | PAOS registry rows |
| `paos_document_versions` | 11 | Versioned PDFs; all 11 file references resolve under the PAOS private subdirectory |
| `notifications` | 12 | Mixed/system and transaction references; classify row-by-row |
| `audit_logs` | 1,411 | Administrative/security history; retain |

## 4. Complete live table inventory and proposed disposition

Counts and primary keys below are direct read-only live queries. “Retain” means outside the proposed reset allowlist; “Reset” means a future transaction-only reset candidate, not permission to delete; “Review” requires row-level policy. The live active identity is not eligible for any reset.

| Table | Purpose | Rows | Primary key | Proposed disposition |
|---|---|---:|---|---|
| `academic_proofs` | Student academic evidence files | 2 | `proof_id` | Retain; may support permanent profiles and petition evidence |
| `academic_proof_records` | Proof-to-subject-record links | 2 | `proof_id,record_id` | Retain with academic records |
| `academic_proof_verifications` | Academic evidence decisions | 2 | `verification_id` | Retain |
| `audit_logs` | Security/administrative audit trail | 1,411 | `audit_id` | Retain permanently |
| `auth_rate_limits` | Login/request rate-limit buckets | 95 | `bucket_key` | Review; expire only by bounded policy |
| `curriculums` | Program curriculum records | 1 | `curriculum_id` | Retain |
| `curriculum_academic_notes` | Reviewed academic policy notes | 2 | `note_id` | Retain |
| `curriculum_academic_note_subjects` | Note-to-subject mappings | 0 | `note_id,curriculum_subject_id` | Retain as configuration |
| `curriculum_applicable_cohorts` | Curriculum cohort applicability | 0 | `cohort_id` | Retain as configuration |
| `curriculum_document_imports` | Curriculum source/import provenance | 1 | `import_id` | Retain |
| `curriculum_subjects` | Curriculum subject identities | 52 | `curriculum_subject_id` | Retain |
| `curriculum_subject_definitions` | Curriculum subject definitions | 52 | `definition_id` | Retain |
| `curriculum_subject_requirements` | Curriculum requirements/review state | 52 | `requirement_id` | Retain |
| `departments` | Department configuration | 8 | `department_id` | Retain |
| `employees` | Employee accounts/profile linkage | 15 | `employee_id` | Retain |
| `faculty_profiles` | Instructor profiles and rates | 5 | `faculty_id` | Retain |
| `faculty_subjects` | Faculty-subject assignments | 0 | `faculty_id,subject_id` | Retain |
| `fee_assessments` | Individual payment obligations | 6 | `assessment_id` | Reset candidate only after reconciliation |
| `group_assessments` | Group assessment snapshots | 5 | `group_assessment_id` | Reset candidate only after payment/PAOS reconciliation |
| `group_assessment_workflow_events` | Cashier assessment event log | 4 | `event_id` | Reset candidate; preserve separate admin audit |
| `hitpay_payment_attempts` | HitPay hosted checkout attempts | 0 | `attempt_id` | Review; retain attempt tombstones for callback safety |
| `hitpay_payment_audit_events` | HitPay attempt audit metadata | 0 | `event_id` | Review with attempts; retain security evidence as required |
| `instructor_rate_history` | Rate-change history | 0 | `rate_history_id` | Retain as administrative audit/configuration |
| `notifications` | User notifications | 12 | `notification_id` | Review selectively by transaction key |
| `paos_documents` | PAOS registry/control numbers | 4 | `paos_id` | Reset candidate only after records/files are quarantined |
| `paos_document_versions` | PAOS revision snapshots and PDFs | 11 | `paos_version_id` | Reset candidate only after file quarantine and cross-links |
| `payments` | Verified/manual payment ledger | 4 | `payment_id` | Reset candidate only after financial reconciliation and explicit authorization |
| `petitions` | Student petition applications | 10 | `petition_id` | Reset candidate |
| `petition_administrative_actions` | Petition cancellation/admin actions | 3 | `action_id` | Reset candidate; keep `audit_logs` |
| `petition_approvals` | Department/executive approvals | 16 | `approval_id` | Reset candidate after PAOS version refs |
| `petition_documents` | Petition evidence metadata | 10 | `document_id` | Reset candidate; quarantine files |
| `petition_document_ocr_claims` | OCR extraction/claim payloads | 3 | `document_id` | Reset candidate before parent documents |
| `petition_groups` | Group/batch transaction records | 13 | `group_id` | Reset candidate after all children and cross-links |
| `petition_group_members` | Petition/group/student membership links | 10 | `group_id,student_id` | Reset candidate before petitions |
| `petition_group_reference_sequences` | Monotonic PET reference sequence | 1 | `ref_year` | Retain; never rewind/reuse references |
| `petition_prerequisite_evidence` | Petition-to-academic-proof links | 2 | `petition_id,proof_id` | Reset links selectively; retain `academic_proofs` |
| `programs` | Academic program configuration | 35 | `program_id` | Retain |
| `program_subject_identities` | Canonical program subject identities | 80 | `program_subject_identity_id` | Retain |
| `program_subject_identity_legacy_map` | Legacy-to-canonical subject mapping | 52 | `curriculum_subject_id` | Retain |
| `program_subject_identity_offerings` | Term subject offerings | 61 | `program_subject_identity_id,semester_id` | Retain |
| `program_subject_identity_prerequisite_edges` | Reviewed identity prerequisite edges | 30 | `edge_id` | Retain |
| `program_subject_identity_prerequisite_reviews` | Identity prerequisite review state | 80 | `review_id` | Retain |
| `program_subject_identity_requirements` | Identity prerequisite requirements | 52 | `requirement_id` | Retain |
| `program_subject_petition_availability` | Program/subject open/closed configuration | 70 | `availability_id` | Retain; never clear with transaction rows |
| `program_subject_prerequisite_configurations` | Versioned prerequisite configurations | 13 | `configuration_id` | Retain |
| `program_subject_prerequisite_configuration_edges` | Prerequisite config edges | 9 | `configuration_id,prerequisite_identity_id` | Retain |
| `program_subject_prerequisite_edges` | Legacy prerequisite review edges | 3 | `edge_id` | Retain |
| `program_subject_prerequisite_reviews` | Legacy prerequisite review state | 5 | `review_id` | Retain |
| `role_migration_011_backup` | Role migration preservation snapshot | 1 | `source_table,record_id` | Retain pending explicit archival policy |
| `schema_versions` | Applied migration markers | 28 | `version` | Retain; reconcile separately, never reset |
| `semesters` | Academic term configuration | 10 | `semester_id` | Retain |
| `students` | Student accounts/profile links | 4 | `student_id` | Retain |
| `student_academic_profiles` | Durable academic profile/verification state | 2 | `profile_id` | Retain |
| `student_otps` | Student authentication challenges | 29 | `challenge_id` | Review; preserve unexpired challenges, expire stale ones separately |
| `student_subject_records` | Verified academic subject history | 2 | `record_id` | Retain |
| `student_term_enrollments` | Enrollment verification | 14 | `student_id,semester_id` | Retain |
| `subjects` | Subject catalog | 80 | `subject_id` | Retain |
| `subject_identity_registry` | Canonical subject registry | 92 | `program_id,normalized_code,normalized_title,academic_units` | Retain |
| `subject_master_aliases` | Subject alias mapping | 7 | `alias_subject_id` | Retain |
| `subject_offerings` | Legacy term offerings | 59 | `subject_id,semester_id` | Retain |
| `subject_prerequisites` | Curriculum prerequisite configuration | 27 | `prerequisite_id` | Retain |
| `subject_programs` | Subject/program mapping | 73 | `subject_id,program_id` | Retain |
| `system_settings` | Application configuration | 1 | `setting_key` | Retain |
| `users` | All user accounts/roles/password hashes | 19 | `user_id` | Retain, including account IDs and authentication state |

## 5. Foreign-key dependencies and deletion order

The live relationship inventory contains 136 constraints. All constraints currently use `RESTRICT` except three `CASCADE` rules around employee/faculty-subject ownership and two `SET NULL` attribution fields on petition availability. No trigger targets transaction tables; six triggers maintain subject identity consistency. There are no database views/routines. No orphan rows were detected. Full current parent/child relationships are listed in the generated appendix below.

High-risk cross-links requiring a reset plan include: payment → fee assessment; fee assessment → petition and group assessment; group assessment → petition group and faculty; assessment event → group assessment; PAOS version → PAOS registry, approval and group assessment; PAOS registry → petition group; petition → petition group and retained subject/prerequisite identities; petition document OCR claim → document; prerequisite evidence → petition and retained academic proof; notification → user plus optional group/petition; and transaction actions/approvals → petition group plus retained actors. All parent-side deletes are restricted; no blanket cascade can be relied upon.

**Recommended future dependency-aware sequence, only after the blockers are resolved:**

1. Close the demo reset window to new requests; stop or quiesce petition, assessment, payment callback, Cashier, approval, and PAOS writes; acquire a lock honored by every affected write path. Reconcile or explicitly expire provider checkouts first.
2. Create a verified backup and a file quarantine manifest. Copy transaction-specific files into private quarantine and verify size/hash before any DB mutation.
3. Remove transaction-specific notification rows only; retain unrelated/system notices. Do not touch `audit_logs`.
4. Delete payment-provider audit children and attempt rows only after no provider callback can be accepted; then `payments` before `fee_assessments`.
5. Delete `paos_document_versions` before `paos_documents`; retain quarantined PDFs for the recovery window.
6. Delete `group_assessment_workflow_events`, fee/assessment snapshots in FK-safe order, then `group_assessments` after their fee and PAOS references are removed.
7. Delete `petition_document_ocr_claims` before `petition_documents`; remove `petition_prerequisite_evidence` links but retain shared `academic_proofs` and profile references.
8. Delete transaction actions and `petition_approvals`; delete `petition_group_members` before their referenced `petitions`; then petitions, followed by petition groups.
9. Do not clear `petition_group_reference_sequences`; do not delete accounts, academic data, curriculum/configuration, instructor rates, audit logs, or migration markers.
10. Validate retained-row fingerprints, zero orphans, file manifest and app health before releasing the global maintenance lock. If any phase fails, stop and use the verified recovery procedure.

This sequence is a design starting point, not executable SQL. Multi-column references, shared academic evidence, externally persisted callbacks, current inconsistent schema, and external file storage require isolated rehearsal and exact dependency checks first. Never disable foreign-key checks as a shortcut.

## 6. Retention classification matrix

| Class | Tables/records |
|---|---|
| **RETAIN** | `users`, `students`, `employees`, `departments`, `programs`, `semesters`, `subjects`, `subject_offerings`, `subject_programs`, `faculty_profiles`, `faculty_subjects`, `instructor_rate_history`, all curriculum/subject-identity/prerequisite/configuration tables, `student_academic_profiles`, `student_subject_records`, `student_term_enrollments`, `academic_proofs`, proof records/verifications, `system_settings`, `schema_versions`, `audit_logs`, `petition_group_reference_sequences`, and migration backup records until separately reviewed. |
| **RESET candidate** | `petition_groups`, `petitions`, `petition_group_members`, `petition_documents`, OCR claims, petition prerequisite *links*, `petition_administrative_actions`, `petition_approvals`, `group_assessments`, `group_assessment_workflow_events`, `fee_assessments`, `payments`, transaction-specific `paos_documents`/versions, and provider attempts/audit children only after provider reconciliation. No actual deletion is authorized. |
| **REVIEW separately** | `notifications` (transaction-specific rows only), `auth_rate_limits` (expiry policy), `student_otps` (preserve unexpired authentication challenges), `academic_proofs`/sidecars (may be shared with durable profiles), `petition_group_reference_sequences` (must remain monotonic), `program_subject_petition_availability` (durable configuration), `role_migration_011_backup`, provider attempts, and every file with multiple or uncertain references. |

## 7. Uploaded files and document quarantine

The PHP storage helper validates configured `UPLOAD_DIR` as outside the web root. Read-only metadata checks found 10/10 petition document files, 2/2 academic-proof files, and 11/11 PAOS version PDFs present in their respective private roots. The configured root contained 33 regular files at audit time. No file was opened for content or moved. Current GPC tables are absent, and the active upload root had no GPC subdirectory.

Assessment slips and payment verification pages are rendered on demand from database records; no separate assessment-slip file registry or stored receipt files were found in the inspected paths. PAOS revisions are different: each has a `file_key` in `paos_document_versions` and a persisted PDF under the private PAOS subdirectory.

Transaction file candidates include petition evidence blobs and associated OCR/claim sidecars, plus PAOS version PDFs. Academic proofs and their sidecars can be referenced by durable student profiles and must not be deleted as a class. Profile photos, enrollment proofs, logos/system assets, configuration, backups, and recovery evidence are outside the petition transaction root and must remain untouched.

Future quarantine procedure: produce a manifest containing table/row primary key, storage key, resolved source path under the configured private root, byte length, SHA-256, creation time, and all DB references; reject symlinks/path traversal; verify no retained row shares a candidate path; copy (do not remove) to a new owner-only quarantine location; verify copy hash/size and write a signed/hash-checked manifest; only then execute the DB transaction. After commit, keep quarantine for the approved recovery period. On DB rollback, leave originals intact and remove only the new quarantine copies after matching their manifest. Do not recursively remove an upload directory.

## 8. Laravel and Maya Sandbox

- The native PHP database has `hitpay_payment_attempts` and audit tables, currently empty. The active native payment ledger contains four `manual_or` paid rows. No provider credentials were printed or inspected as values.
- Current `maya_is_sandbox_enabled()` returned false for `evsu_petition_system`; current `.env` has Maya settings unset. Current source explicitly requires sandbox/test app environment, sandbox mode, loopback Laravel service, live payments disabled, and a database name matching the exact `evsu_phase9_3_demo_<hex>` pattern.
- A separate private SQLite file at the Maya demo storage location contains 7 attempts: 3 paid, 1 cancelled, 1 failed, and 2 pending. It is a separate payment-attempt store; do not truncate, replace, or include it in a MySQL reset. Pending attempts must be reconciled with Maya using the existing authoritative server-side provider lookup or allowed to reach a verified terminal state before any corresponding demo reset.
- Current reports say no external Maya webhook endpoint/delivery was verified. A delayed callback must be tied to the original immutable attempt reference, assessment ID, group ID, amount, currency, and revision, and must fail closed if the original assessment no longer exists or no longer matches. Never reuse IDs/references or let old callbacks credit a fresh assessment. Preserve attempt tombstones and idempotency keys through the reset/recovery window; do not call provider deletion APIs or alter merchant-wide settings.
- Never change Maya credentials, Laravel `APP_KEY`, webhook settings, or any production payment history during reset work.

## 9. Proposed security architecture

1. Separate `DEMO_TRANSACTION_RESET_ENABLED=false` flag, deny-by-default and independent from cashier/payment flags.
2. Exact immutable allowlist of one freshly provisioned disposable DB identity (including prefix and clone ID); explicit rejection of `evsu_petition_system` and all non-demo schemas. A name prefix alone is insufficient.
3. Server-side `require_role('superadmin')`, authenticated actor, normal session protections, bootstrap-wide POST CSRF check, typed confirmation phrase, and recent password re-authentication against that account’s stored hash. Existing reusable pieces include `require_role()`, `check_csrf()`/`csrf_field()`, `current_user()`, `audit()`, and `password_verify()` patterns; there is no dedicated reset re-authentication helper or global maintenance-lock service today.
4. Rate-limited authorization attempts and a read-only preview showing the exact target database identity, allowlisted tables, counts, excluded/retained tables, pending-provider counts and file candidates. Preview must not reveal student PII.
5. Verified encrypted backup and restore rehearsal gate, filesystem manifest/quarantine integrity gate, and mandatory no-pending-payment gate.
6. A maintenance lock that every relevant petition, accounting, Cashier, payment callback, approval, and PAOS writer checks. An advisory lock used only by the reset handler does **not** prevent concurrent business writes unless every writer participates. A maintenance window with app traffic quiesced and an independently verified DB lock is required.
7. Dependency-ordered transaction for supported InnoDB rows; fail on any unexpected table/object/FK, lock timeout, unrecognized provider state, or non-allowlisted data. No foreign-key-check disabling.
8. Revalidate table/object inventory, retained row fingerprints, FK orphans, amounts, accounts, settings, and migrations after reset. Record durable actor, timestamp, target DB identity, confirmation/backup/manifest digests, counts per table, result, and recovery reference in `audit_logs` (or a separately durable audit system).

Current reset-safety blockers: active institutional database identity; reset flag/allowlist absent; active cashier workflow enabled; app DB user can mutate target; no global maintenance lock; migration/schema mismatch; missing GPC backing tables; pending independent Maya checkouts; no fresh reset-specific backup/restore rehearsal; and no reset-specific dry-run/isolated acceptance evidence.

## 10. Settings UI and proposed implementation boundary

Proposed location is Super Admin → Settings → Data Maintenance → Danger Zone. Current [superadmin/settings.php](../superadmin/settings.php) contains registration-email settings; no Data Maintenance or reset section is present. Reuse its existing card/form structure, shared employee theme, existing session/CSRF behavior, and familiar status/confirmation components. Keep Clear Cache (if later exposed) strictly limited to regenerable cache files; never present it as transaction reset.

Possible future files, subject to a separate implementation authorization and resolving blockers:

- `superadmin/settings.php` — preview/reset section and confirmation UI only.
- `app/transaction_data_reset.php` — database identity guard, preview allowlist, re-auth, locking, dependency plan, transaction and verification service.
- A private reset/quarantine service or CLI helper for backup and file manifest operations; must not accept arbitrary paths or table names from HTTP input.
- A shared maintenance-lock check integrated into every relevant writer, if a global operational lock cannot safely quiesce all writes.
- Isolated synthetic tests and acceptance report; migrations only if a reviewed lock/audit design proves existing storage insufficient.

The current `app/system_settings.php`/Settings flow is not a substitute for a strict immutable database allowlist or the maintenance lock. Do not add the reset button to the live active database.

## 11. Future acceptance plan

Run only against a newly created disposable synthetic database and synthetic file tree. Demonstrate all 16 requested checks:

1. Super Admin previews exact target records and counts without PII.
2. Other roles cannot access preview or execution endpoints.
3. Wrong password, stale re-authentication, or incorrect confirmation text blocks execution.
4. `evsu_petition_system` and every non-allowlisted identity are rejected before any mutation.
5. Missing/invalid backup or restore rehearsal prevents execution.
6. Concurrent petition/payment/approval writers are blocked by the shared maintenance lock.
7. All explicitly approved synthetic transaction rows are removed; unapproved/reference rows fail closed.
8. Every retained account ID, password hash, role, relationship, and authentication setting remains unchanged.
9. Programs, curricula, identities, offerings, prerequisites, availability, enrollment, and instructor rates remain unchanged.
10. No FK orphan remains and expected schema/object/migration versions reconcile.
11. Transaction files are quarantined with verified hashes and an auditable manifest; DB failure restores/reconciles safely.
12. Profile, enrollment, academic-proof, system, backup, and recovery files remain intact.
13. Old Maya/HitPay attempt IDs and callbacks cannot credit new assessments; pending attempts are reconciled or reset is denied.
14. Injected DB failure rolls back transactional rows and leaves a clear quarantine recovery path.
15. A fresh synthetic petition-to-payment-to-Cashier/GPC/approval/PAOS workflow succeeds afterward.
16. A permanent audit record captures actor, target identity, counts, digests and outcome, including failure/rollback.

Never perform destructive acceptance tests against the active database or provider.

## 12. Risks, blockers, scope, and feasibility

**Risks/blockers:** active DB is not an approved disposable demo; active financial workflow and CRUD privileges make accidental data loss actionable; migration ledger disagrees with live objects and current reports; GPC implementation/schema mismatch; pending Maya sandbox attempts exist in a separate store; transaction and retained records share academic evidence/notifications; external files cannot join a DB transaction; no global maintenance lock or fresh current-schema restore rehearsal; reset must retain audit history and PET sequence values.

**Estimated future scope:** medium-to-large cross-cutting change. It requires a dedicated safety service, immutable target identity provisioning, write-path maintenance-lock integration, backup/restore rehearsal automation, per-row notification/evidence policy, dependency-safe database transaction, file quarantine/manifest/recovery, Maya callback tombstones, protected UI, audit logging, and destructive isolated acceptance with injected failures. It should not be treated as a small Settings-page-only feature.

**Final verdict: BLOCKED — DATABASE INTEGRITY OR SAFETY ISSUES.** The live rows currently pass referential orphan checks, but the migration/source deployment mismatch and the non-demo active database identity make a reset unsafe and unsupported. Reconcile the live schema through the normal authorized deployment/integrity process, provision and verify a separate disposable reset target, and complete a fresh isolated backup/restore rehearsal before seeking authorization to implement the feature. Stop here; no reset feature has been implemented.



### Full live foreign-key edge inventory

For each table, `Outgoing` lists its parent table references and constrained columns; `Incoming` lists child constraints that reference it. A dash means no declared FK edge. Composite FK columns are shown as an ordered tuple. Each edge records its live `ON DELETE` rule.

| Table | Outgoing (parent references) | Incoming (child references) |
|---|---|---|
| `academic_proofs` | fk_academic_proofs_student (student_id → students.student_id; ON DELETE RESTRICT) | academic_proof_records.fk_academic_proof_records_proof (proof_id; ON DELETE RESTRICT); academic_proof_verifications.fk_academic_proof_verifications_proof (proof_id; ON DELETE RESTRICT); petition_prerequisite_evidence.fk_petition_prerequisite_proof (proof_id; ON DELETE RESTRICT); student_academic_profiles.fk_sap_admission_evidence (admission_evidence_proof_id; ON DELETE RESTRICT); student_academic_profiles.fk_sap_standing_evidence (standing_evidence_proof_id; ON DELETE RESTRICT) |
| `academic_proof_records` | fk_academic_proof_records_proof (proof_id → academic_proofs.proof_id; ON DELETE RESTRICT); fk_academic_proof_records_record (record_id → student_subject_records.record_id; ON DELETE RESTRICT) | — |
| `academic_proof_verifications` | fk_academic_proof_verifications_proof (proof_id → academic_proofs.proof_id; ON DELETE RESTRICT); fk_academic_proof_verifications_verifier (verified_by → employees.employee_id; ON DELETE RESTRICT) | — |
| `audit_logs` | audit_logs_ibfk_1 (actor_user_id → users.user_id; ON DELETE RESTRICT) | — |
| `auth_rate_limits` | — | — |
| `curriculums` | fk_curriculums_program (program_id → programs.program_id; ON DELETE RESTRICT) | curriculum_academic_notes.fk_curriculum_academic_note_curriculum (curriculum_id; ON DELETE RESTRICT); curriculum_applicable_cohorts.fk_applicable_cohort_curriculum_program (curriculum_id,program_id; ON DELETE RESTRICT); curriculum_document_imports.fk_curriculum_document_import_curriculum (curriculum_id; ON DELETE RESTRICT); curriculum_subjects.fk_curriculum_subjects_curriculum (curriculum_id; ON DELETE RESTRICT); curriculum_subject_definitions.fk_curriculum_subject_definition_curriculum (curriculum_id; ON DELETE RESTRICT); curriculum_subject_requirements.fk_curriculum_requirement_curriculum (curriculum_id; ON DELETE RESTRICT); student_academic_profiles.fk_student_academic_profile_curriculum (curriculum_id; ON DELETE RESTRICT); subject_prerequisites.fk_subject_prereq_curriculum (curriculum_id; ON DELETE RESTRICT) |
| `curriculum_academic_notes` | fk_curriculum_academic_note_curriculum (curriculum_id → curriculums.curriculum_id; ON DELETE RESTRICT); fk_curriculum_academic_note_reviewed_by (reviewed_by → employees.employee_id; ON DELETE RESTRICT) | curriculum_academic_note_subjects.fk_academic_note_subject_note (note_id,curriculum_id; ON DELETE RESTRICT) |
| `curriculum_academic_note_subjects` | fk_academic_note_subject_identity (curriculum_subject_id,curriculum_id → curriculum_subjects.curriculum_subject_id,curriculum_id; ON DELETE RESTRICT); fk_academic_note_subject_note (note_id,curriculum_id → curriculum_academic_notes.note_id,curriculum_id; ON DELETE RESTRICT) | — |
| `curriculum_applicable_cohorts` | fk_applicable_cohort_curriculum_program (curriculum_id,program_id → curriculums.curriculum_id,program_id; ON DELETE RESTRICT); fk_applicable_cohort_verifier (verified_by → employees.employee_id; ON DELETE RESTRICT) | — |
| `curriculum_document_imports` | fk_curriculum_document_import_curriculum (curriculum_id → curriculums.curriculum_id; ON DELETE RESTRICT); fk_curriculum_document_import_program (program_id → programs.program_id; ON DELETE RESTRICT); fk_curriculum_document_import_user (imported_by → users.user_id; ON DELETE RESTRICT) | — |
| `curriculum_subjects` | fk_curriculum_subjects_curriculum (curriculum_id → curriculums.curriculum_id; ON DELETE RESTRICT); fk_curriculum_subjects_subject (subject_id → subjects.subject_id; ON DELETE RESTRICT); fk_curriculum_subject_document_reviewed_by (document_reviewed_by → employees.employee_id; ON DELETE RESTRICT); fk_curriculum_subject_prereq_verified_by (prerequisite_verified_by → employees.employee_id; ON DELETE RESTRICT) | curriculum_academic_note_subjects.fk_academic_note_subject_identity (curriculum_subject_id,curriculum_id; ON DELETE RESTRICT); curriculum_subject_definitions.fk_curriculum_subject_definition_mapping (curriculum_subject_id; ON DELETE RESTRICT); curriculum_subject_requirements.fk_curriculum_requirement_subject (curriculum_subject_id; ON DELETE RESTRICT); petitions.fk_petitions_curriculum_subject (curriculum_subject_id; ON DELETE RESTRICT); petition_groups.fk_petition_groups_curriculum_subject (curriculum_subject_id; ON DELETE RESTRICT); petition_prerequisite_evidence.fk_petition_prerequisite_curriculum_subject (curriculum_subject_id; ON DELETE RESTRICT); program_subject_identity_legacy_map.fk_identity_legacy_map_curriculum_subject (curriculum_subject_id; ON DELETE RESTRICT); student_subject_records.fk_student_subject_records_curriculum_subject (curriculum_subject_id; ON DELETE RESTRICT); subject_prerequisites.fk_subject_prereq_prereq (prerequisite_curriculum_subject_id; ON DELETE RESTRICT); subject_prerequisites.fk_subject_prereq_target (target_curriculum_subject_id; ON DELETE RESTRICT) |
| `curriculum_subject_definitions` | fk_curriculum_subject_definition_curriculum (curriculum_id → curriculums.curriculum_id; ON DELETE RESTRICT); fk_curriculum_subject_definition_mapping (curriculum_subject_id → curriculum_subjects.curriculum_subject_id; ON DELETE RESTRICT) | — |
| `curriculum_subject_requirements` | fk_curriculum_requirement_curriculum (curriculum_id → curriculums.curriculum_id; ON DELETE RESTRICT); fk_curriculum_requirement_reviewed_by (reviewed_by → employees.employee_id; ON DELETE RESTRICT); fk_curriculum_requirement_subject (curriculum_subject_id → curriculum_subjects.curriculum_subject_id; ON DELETE RESTRICT) | — |
| `departments` | — | employees.employees_ibfk_2 (department_id; ON DELETE RESTRICT); programs.programs_ibfk_1 (department_id; ON DELETE RESTRICT); subjects.subjects_ibfk_1 (department_id; ON DELETE RESTRICT) |
| `employees` | employees_ibfk_1 (user_id → users.user_id; ON DELETE RESTRICT); employees_ibfk_2 (department_id → departments.department_id; ON DELETE RESTRICT) | academic_proof_verifications.fk_academic_proof_verifications_verifier (verified_by; ON DELETE RESTRICT); curriculum_academic_notes.fk_curriculum_academic_note_reviewed_by (reviewed_by; ON DELETE RESTRICT); curriculum_applicable_cohorts.fk_applicable_cohort_verifier (verified_by; ON DELETE RESTRICT); curriculum_subjects.fk_curriculum_subject_document_reviewed_by (document_reviewed_by; ON DELETE RESTRICT); curriculum_subjects.fk_curriculum_subject_prereq_verified_by (prerequisite_verified_by; ON DELETE RESTRICT); curriculum_subject_requirements.fk_curriculum_requirement_reviewed_by (reviewed_by; ON DELETE RESTRICT); faculty_profiles.faculty_profiles_ibfk_1 (faculty_id; ON DELETE CASCADE); fee_assessments.fee_assessments_ibfk_2 (issued_by; ON DELETE RESTRICT); group_assessments.group_assessments_ibfk_3 (prepared_by; ON DELETE RESTRICT); group_assessments.group_assessments_ibfk_4 (published_by; ON DELETE RESTRICT); petition_approvals.petition_approvals_ibfk_2 (approver_id; ON DELETE RESTRICT); petition_documents.petition_documents_ibfk_2 (verified_by; ON DELETE RESTRICT); program_subject_identities.fk_program_subject_identity_reviewer (reviewed_by; ON DELETE RESTRICT); program_subject_identity_requirements.fk_identity_requirement_reviewer (reviewed_by; ON DELETE RESTRICT); program_subject_prerequisite_configurations.fk_prerequisite_configuration_actor (configured_by; ON DELETE RESTRICT); student_academic_profiles.fk_sap_curriculum_assignment_verifier (curriculum_assignment_verified_by; ON DELETE RESTRICT); student_academic_profiles.fk_sap_standing_verifier (standing_verified_by; ON DELETE RESTRICT); student_subject_records.fk_student_subject_records_verified_by (verified_by; ON DELETE RESTRICT) |
| `faculty_profiles` | faculty_profiles_ibfk_1 (faculty_id → employees.employee_id; ON DELETE CASCADE) | faculty_subjects.faculty_subjects_ibfk_1 (faculty_id; ON DELETE CASCADE); group_assessments.group_assessments_ibfk_2 (faculty_id; ON DELETE RESTRICT); instructor_rate_history.fk_rate_history_faculty (faculty_id; ON DELETE RESTRICT); petition_groups.fk_group_faculty (assigned_faculty_id; ON DELETE RESTRICT) |
| `faculty_subjects` | faculty_subjects_ibfk_1 (faculty_id → faculty_profiles.faculty_id; ON DELETE CASCADE); faculty_subjects_ibfk_2 (subject_id → subjects.subject_id; ON DELETE CASCADE) | — |
| `fee_assessments` | fee_assessments_ibfk_1 (petition_id → petitions.petition_id; ON DELETE RESTRICT); fee_assessments_ibfk_2 (issued_by → employees.employee_id; ON DELETE RESTRICT); fk_fee_group_assessment (group_assessment_id → group_assessments.group_assessment_id; ON DELETE RESTRICT) | hitpay_payment_attempts.fk_hitpay_assessment (assessment_id; ON DELETE RESTRICT); payments.payments_ibfk_1 (assessment_id; ON DELETE RESTRICT) |
| `group_assessments` | fk_group_assessment_program_subject_identity (program_subject_identity_id → program_subject_identities.program_subject_identity_id; ON DELETE RESTRICT); group_assessments_ibfk_1 (group_id → petition_groups.group_id; ON DELETE RESTRICT); group_assessments_ibfk_2 (faculty_id → faculty_profiles.faculty_id; ON DELETE RESTRICT); group_assessments_ibfk_3 (prepared_by → employees.employee_id; ON DELETE RESTRICT); group_assessments_ibfk_4 (published_by → employees.employee_id; ON DELETE RESTRICT) | fee_assessments.fk_fee_group_assessment (group_assessment_id; ON DELETE RESTRICT); group_assessment_workflow_events.fk_assessment_workflow_assessment (group_assessment_id; ON DELETE RESTRICT); paos_document_versions.fk_paos_version_assessment (group_assessment_id; ON DELETE RESTRICT) |
| `group_assessment_workflow_events` | fk_assessment_workflow_actor (actor_user_id → users.user_id; ON DELETE RESTRICT); fk_assessment_workflow_assessment (group_assessment_id → group_assessments.group_assessment_id; ON DELETE RESTRICT) | — |
| `hitpay_payment_attempts` | fk_hitpay_assessment (assessment_id → fee_assessments.assessment_id; ON DELETE RESTRICT); fk_hitpay_group (group_id → petition_groups.group_id; ON DELETE RESTRICT); fk_hitpay_petition (petition_id → petitions.petition_id; ON DELETE RESTRICT); fk_hitpay_student (student_id → students.student_id; ON DELETE RESTRICT) | hitpay_payment_audit_events.fk_hitpay_audit_attempt (attempt_id; ON DELETE RESTRICT) |
| `hitpay_payment_audit_events` | fk_hitpay_audit_attempt (attempt_id → hitpay_payment_attempts.attempt_id; ON DELETE RESTRICT) | — |
| `instructor_rate_history` | fk_rate_history_actor (actor_user_id → users.user_id; ON DELETE RESTRICT); fk_rate_history_faculty (faculty_id → faculty_profiles.faculty_id; ON DELETE RESTRICT) | — |
| `notifications` | notifications_ibfk_1 (user_id → users.user_id; ON DELETE RESTRICT); notifications_ibfk_2 (group_id → petition_groups.group_id; ON DELETE RESTRICT); notifications_ibfk_3 (petition_id → petitions.petition_id; ON DELETE RESTRICT) | — |
| `paos_documents` | fk_paos_closed_by (closed_by_user_id → users.user_id; ON DELETE RESTRICT); fk_paos_group (group_id → petition_groups.group_id; ON DELETE RESTRICT) | paos_document_versions.fk_paos_version_document (paos_id; ON DELETE RESTRICT) |
| `paos_document_versions` | fk_paos_version_actor (actor_user_id → users.user_id; ON DELETE RESTRICT); fk_paos_version_approval (approval_id → petition_approvals.approval_id; ON DELETE RESTRICT); fk_paos_version_assessment (group_assessment_id → group_assessments.group_assessment_id; ON DELETE RESTRICT); fk_paos_version_document (paos_id → paos_documents.paos_id; ON DELETE RESTRICT) | — |
| `payments` | payments_ibfk_1 (assessment_id → fee_assessments.assessment_id; ON DELETE RESTRICT) | — |
| `petitions` | fk_petitions_curriculum_subject (curriculum_subject_id → curriculum_subjects.curriculum_subject_id; ON DELETE RESTRICT); fk_petitions_program_subject_identity (program_subject_identity_id → program_subject_identities.program_subject_identity_id; ON DELETE RESTRICT); fk_petition_prerequisite_configuration (prerequisite_configuration_id → program_subject_prerequisite_configurations.configuration_id; ON DELETE RESTRICT); petitions_ibfk_1 (group_id,subject_id,semester_id → petition_groups.group_id,subject_id,semester_id; ON DELETE RESTRICT) | fee_assessments.fee_assessments_ibfk_1 (petition_id; ON DELETE RESTRICT); hitpay_payment_attempts.fk_hitpay_petition (petition_id; ON DELETE RESTRICT); notifications.notifications_ibfk_3 (petition_id; ON DELETE RESTRICT); petition_documents.petition_documents_ibfk_1 (petition_id; ON DELETE RESTRICT); petition_group_members.petition_group_members_ibfk_1 (petition_id,group_id,student_id; ON DELETE RESTRICT); petition_prerequisite_evidence.fk_petition_prerequisite_petition (petition_id; ON DELETE RESTRICT) |
| `petition_administrative_actions` | petition_administrative_actions_ibfk_1 (group_id → petition_groups.group_id; ON DELETE RESTRICT); petition_administrative_actions_ibfk_2 (actor_user_id → users.user_id; ON DELETE RESTRICT) | — |
| `petition_approvals` | petition_approvals_ibfk_1 (group_id → petition_groups.group_id; ON DELETE RESTRICT); petition_approvals_ibfk_2 (approver_id → employees.employee_id; ON DELETE RESTRICT) | paos_document_versions.fk_paos_version_approval (approval_id; ON DELETE RESTRICT) |
| `petition_documents` | petition_documents_ibfk_1 (petition_id → petitions.petition_id; ON DELETE RESTRICT); petition_documents_ibfk_2 (verified_by → employees.employee_id; ON DELETE RESTRICT) | petition_document_ocr_claims.fk_petition_document_ocr_claim_document (document_id; ON DELETE RESTRICT) |
| `petition_document_ocr_claims` | fk_petition_document_ocr_claim_document (document_id → petition_documents.document_id; ON DELETE RESTRICT) | — |
| `petition_groups` | fk_group_faculty (assigned_faculty_id → faculty_profiles.faculty_id; ON DELETE RESTRICT); fk_petition_groups_curriculum_subject (curriculum_subject_id → curriculum_subjects.curriculum_subject_id; ON DELETE RESTRICT); fk_petition_groups_program_subject_identity (program_subject_identity_id → program_subject_identities.program_subject_identity_id; ON DELETE RESTRICT); fk_petition_group_catalog_subject (subject_id → subjects.subject_id; ON DELETE RESTRICT); fk_petition_group_exact_offering (program_subject_identity_id,semester_id → program_subject_identity_offerings.program_subject_identity_id,semester_id; ON DELETE RESTRICT); fk_petition_group_exact_subject (program_subject_identity_id,subject_id → program_subject_identities.program_subject_identity_id,subject_id; ON DELETE RESTRICT); fk_petition_group_term (semester_id → semesters.semester_id; ON DELETE RESTRICT) | group_assessments.group_assessments_ibfk_1 (group_id; ON DELETE RESTRICT); hitpay_payment_attempts.fk_hitpay_group (group_id; ON DELETE RESTRICT); notifications.notifications_ibfk_2 (group_id; ON DELETE RESTRICT); paos_documents.fk_paos_group (group_id; ON DELETE RESTRICT); petitions.petitions_ibfk_1 (group_id,subject_id,semester_id; ON DELETE RESTRICT); petition_administrative_actions.petition_administrative_actions_ibfk_1 (group_id; ON DELETE RESTRICT); petition_approvals.petition_approvals_ibfk_1 (group_id; ON DELETE RESTRICT) |
| `petition_group_members` | petition_group_members_ibfk_1 (petition_id,group_id,student_id → petitions.petition_id,group_id,student_id; ON DELETE RESTRICT) | — |
| `petition_group_reference_sequences` | — | — |
| `petition_prerequisite_evidence` | fk_petition_prerequisite_curriculum_subject (curriculum_subject_id → curriculum_subjects.curriculum_subject_id; ON DELETE RESTRICT); fk_petition_prerequisite_identity (program_subject_identity_id → program_subject_identities.program_subject_identity_id; ON DELETE RESTRICT); fk_petition_prerequisite_petition (petition_id → petitions.petition_id; ON DELETE RESTRICT); fk_petition_prerequisite_proof (proof_id → academic_proofs.proof_id; ON DELETE RESTRICT) | — |
| `programs` | programs_ibfk_1 (department_id → departments.department_id; ON DELETE RESTRICT) | curriculums.fk_curriculums_program (program_id; ON DELETE RESTRICT); curriculum_document_imports.fk_curriculum_document_import_program (program_id; ON DELETE RESTRICT); program_subject_identities.fk_program_subject_identity_program (program_id; ON DELETE RESTRICT); program_subject_petition_availability.fk_pspa_program (program_id; ON DELETE RESTRICT); program_subject_prerequisite_reviews.fk_program_subject_prereq_review_program (program_id; ON DELETE RESTRICT); students.students_ibfk_2 (program_id; ON DELETE RESTRICT); subject_identity_registry.fk_subject_identity_registry_program (program_id; ON DELETE RESTRICT); subject_master_aliases.fk_subject_master_alias_program (program_id; ON DELETE RESTRICT); subject_programs.subject_programs_ibfk_2 (program_id; ON DELETE RESTRICT) |
| `program_subject_identities` | fk_program_subject_identity_program (program_id → programs.program_id; ON DELETE RESTRICT); fk_program_subject_identity_reviewer (reviewed_by → employees.employee_id; ON DELETE RESTRICT); fk_program_subject_identity_subject (subject_id → subjects.subject_id; ON DELETE RESTRICT) | group_assessments.fk_group_assessment_program_subject_identity (program_subject_identity_id; ON DELETE RESTRICT); petitions.fk_petitions_program_subject_identity (program_subject_identity_id; ON DELETE RESTRICT); petition_groups.fk_petition_groups_program_subject_identity (program_subject_identity_id; ON DELETE RESTRICT); petition_groups.fk_petition_group_exact_subject (program_subject_identity_id,subject_id; ON DELETE RESTRICT); petition_prerequisite_evidence.fk_petition_prerequisite_identity (program_subject_identity_id; ON DELETE RESTRICT); program_subject_identity_legacy_map.fk_identity_legacy_map_identity (program_subject_identity_id; ON DELETE RESTRICT); program_subject_identity_offerings.fk_identity_offering_identity (program_subject_identity_id; ON DELETE RESTRICT); program_subject_identity_prerequisite_edges.fk_identity_prerequisite_edge_subject (prerequisite_identity_id; ON DELETE RESTRICT); program_subject_identity_prerequisite_reviews.fk_identity_prerequisite_review_target (program_subject_identity_id; ON DELETE RESTRICT); program_subject_identity_requirements.fk_identity_requirement_prerequisite (resolved_prerequisite_identity_id; ON DELETE RESTRICT); program_subject_identity_requirements.fk_identity_requirement_target (program_subject_identity_id; ON DELETE RESTRICT); program_subject_prerequisite_configurations.fk_prerequisite_configuration_identity (program_subject_identity_id; ON DELETE RESTRICT); program_subject_prerequisite_configuration_edges.fk_prerequisite_configuration_edge_identity (prerequisite_identity_id; ON DELETE RESTRICT); student_subject_records.fk_student_record_program_subject_identity (program_subject_identity_id; ON DELETE RESTRICT) |
| `program_subject_identity_legacy_map` | fk_identity_legacy_map_curriculum_subject (curriculum_subject_id → curriculum_subjects.curriculum_subject_id; ON DELETE RESTRICT); fk_identity_legacy_map_identity (program_subject_identity_id → program_subject_identities.program_subject_identity_id; ON DELETE RESTRICT) | — |
| `program_subject_identity_offerings` | fk_identity_offering_identity (program_subject_identity_id → program_subject_identities.program_subject_identity_id; ON DELETE RESTRICT); fk_identity_offering_semester (semester_id → semesters.semester_id; ON DELETE RESTRICT) | petition_groups.fk_petition_group_exact_offering (program_subject_identity_id,semester_id; ON DELETE RESTRICT) |
| `program_subject_identity_prerequisite_edges` | fk_identity_prerequisite_edge_review (review_id → program_subject_identity_prerequisite_reviews.review_id; ON DELETE RESTRICT); fk_identity_prerequisite_edge_subject (prerequisite_identity_id → program_subject_identities.program_subject_identity_id; ON DELETE RESTRICT) | — |
| `program_subject_identity_prerequisite_reviews` | fk_identity_prerequisite_review_target (program_subject_identity_id → program_subject_identities.program_subject_identity_id; ON DELETE RESTRICT) | program_subject_identity_prerequisite_edges.fk_identity_prerequisite_edge_review (review_id; ON DELETE RESTRICT) |
| `program_subject_identity_requirements` | fk_identity_requirement_prerequisite (resolved_prerequisite_identity_id → program_subject_identities.program_subject_identity_id; ON DELETE RESTRICT); fk_identity_requirement_reviewer (reviewed_by → employees.employee_id; ON DELETE RESTRICT); fk_identity_requirement_target (program_subject_identity_id → program_subject_identities.program_subject_identity_id; ON DELETE RESTRICT) | — |
| `program_subject_petition_availability` | fk_pspa_closed_by (closed_by → users.user_id; ON DELETE SET NULL); fk_pspa_opened_by (opened_by → users.user_id; ON DELETE SET NULL); fk_pspa_program (program_id → programs.program_id; ON DELETE RESTRICT); fk_pspa_semester (semester_id → semesters.semester_id; ON DELETE RESTRICT); fk_pspa_subject (subject_id → subjects.subject_id; ON DELETE RESTRICT) | — |
| `program_subject_prerequisite_configurations` | fk_prerequisite_configuration_actor (configured_by → employees.employee_id; ON DELETE RESTRICT); fk_prerequisite_configuration_identity (program_subject_identity_id → program_subject_identities.program_subject_identity_id; ON DELETE RESTRICT) | petitions.fk_petition_prerequisite_configuration (prerequisite_configuration_id; ON DELETE RESTRICT); program_subject_prerequisite_configuration_edges.fk_prerequisite_configuration_edge_version (configuration_id; ON DELETE RESTRICT) |
| `program_subject_prerequisite_configuration_edges` | fk_prerequisite_configuration_edge_identity (prerequisite_identity_id → program_subject_identities.program_subject_identity_id; ON DELETE RESTRICT); fk_prerequisite_configuration_edge_version (configuration_id → program_subject_prerequisite_configurations.configuration_id; ON DELETE RESTRICT) | — |
| `program_subject_prerequisite_edges` | fk_program_subject_prereq_edge_review (review_id → program_subject_prerequisite_reviews.review_id; ON DELETE RESTRICT); fk_program_subject_prereq_edge_subject (prerequisite_subject_id → subjects.subject_id; ON DELETE RESTRICT) | — |
| `program_subject_prerequisite_reviews` | fk_program_subject_prereq_review_program (program_id → programs.program_id; ON DELETE RESTRICT); fk_program_subject_prereq_review_target (target_subject_id → subjects.subject_id; ON DELETE RESTRICT) | program_subject_prerequisite_edges.fk_program_subject_prereq_edge_review (review_id; ON DELETE RESTRICT) |
| `role_migration_011_backup` | — | — |
| `schema_versions` | — | — |
| `semesters` | — | petition_groups.fk_petition_group_term (semester_id; ON DELETE RESTRICT); program_subject_identity_offerings.fk_identity_offering_semester (semester_id; ON DELETE RESTRICT); program_subject_petition_availability.fk_pspa_semester (semester_id; ON DELETE RESTRICT); student_term_enrollments.student_term_enrollments_ibfk_2 (semester_id; ON DELETE RESTRICT); subject_offerings.subject_offerings_ibfk_2 (semester_id; ON DELETE RESTRICT) |
| `students` | students_ibfk_1 (user_id → users.user_id; ON DELETE RESTRICT); students_ibfk_2 (program_id → programs.program_id; ON DELETE RESTRICT) | academic_proofs.fk_academic_proofs_student (student_id; ON DELETE RESTRICT); hitpay_payment_attempts.fk_hitpay_student (student_id; ON DELETE RESTRICT); student_academic_profiles.fk_student_academic_profile_student (student_id; ON DELETE RESTRICT); student_otps.student_otps_ibfk_1 (student_id; ON DELETE RESTRICT); student_subject_records.fk_student_subject_records_student (student_id; ON DELETE RESTRICT); student_term_enrollments.student_term_enrollments_ibfk_1 (student_id; ON DELETE RESTRICT) |
| `student_academic_profiles` | fk_sap_admission_evidence (admission_evidence_proof_id → academic_proofs.proof_id; ON DELETE RESTRICT); fk_sap_curriculum_assignment_verifier (curriculum_assignment_verified_by → employees.employee_id; ON DELETE RESTRICT); fk_sap_standing_evidence (standing_evidence_proof_id → academic_proofs.proof_id; ON DELETE RESTRICT); fk_sap_standing_verifier (standing_verified_by → employees.employee_id; ON DELETE RESTRICT); fk_student_academic_profile_curriculum (curriculum_id → curriculums.curriculum_id; ON DELETE RESTRICT); fk_student_academic_profile_student (student_id → students.student_id; ON DELETE RESTRICT) | — |
| `student_otps` | student_otps_ibfk_1 (student_id → students.student_id; ON DELETE RESTRICT) | — |
| `student_subject_records` | fk_student_record_program_subject_identity (program_subject_identity_id → program_subject_identities.program_subject_identity_id; ON DELETE RESTRICT); fk_student_subject_records_curriculum_subject (curriculum_subject_id → curriculum_subjects.curriculum_subject_id; ON DELETE RESTRICT); fk_student_subject_records_student (student_id → students.student_id; ON DELETE RESTRICT); fk_student_subject_records_verified_by (verified_by → employees.employee_id; ON DELETE RESTRICT) | academic_proof_records.fk_academic_proof_records_record (record_id; ON DELETE RESTRICT) |
| `student_term_enrollments` | student_term_enrollments_ibfk_1 (student_id → students.student_id; ON DELETE RESTRICT); student_term_enrollments_ibfk_2 (semester_id → semesters.semester_id; ON DELETE RESTRICT) | — |
| `subjects` | subjects_ibfk_1 (department_id → departments.department_id; ON DELETE RESTRICT) | curriculum_subjects.fk_curriculum_subjects_subject (subject_id; ON DELETE RESTRICT); faculty_subjects.faculty_subjects_ibfk_2 (subject_id; ON DELETE CASCADE); petition_groups.fk_petition_group_catalog_subject (subject_id; ON DELETE RESTRICT); program_subject_identities.fk_program_subject_identity_subject (subject_id; ON DELETE RESTRICT); program_subject_petition_availability.fk_pspa_subject (subject_id; ON DELETE RESTRICT); program_subject_prerequisite_edges.fk_program_subject_prereq_edge_subject (prerequisite_subject_id; ON DELETE RESTRICT); program_subject_prerequisite_reviews.fk_program_subject_prereq_review_target (target_subject_id; ON DELETE RESTRICT); subject_identity_registry.fk_subject_identity_registry_subject (canonical_subject_id; ON DELETE RESTRICT); subject_master_aliases.fk_subject_master_alias_canonical (canonical_subject_id; ON DELETE RESTRICT); subject_master_aliases.fk_subject_master_alias_source (alias_subject_id; ON DELETE RESTRICT); subject_offerings.subject_offerings_ibfk_1 (subject_id; ON DELETE RESTRICT); subject_programs.subject_programs_ibfk_1 (subject_id; ON DELETE RESTRICT) |
| `subject_identity_registry` | fk_subject_identity_registry_program (program_id → programs.program_id; ON DELETE RESTRICT); fk_subject_identity_registry_subject (canonical_subject_id → subjects.subject_id; ON DELETE RESTRICT) | — |
| `subject_master_aliases` | fk_subject_master_alias_canonical (canonical_subject_id → subjects.subject_id; ON DELETE RESTRICT); fk_subject_master_alias_program (program_id → programs.program_id; ON DELETE RESTRICT); fk_subject_master_alias_source (alias_subject_id → subjects.subject_id; ON DELETE RESTRICT) | — |
| `subject_offerings` | subject_offerings_ibfk_1 (subject_id → subjects.subject_id; ON DELETE RESTRICT); subject_offerings_ibfk_2 (semester_id → semesters.semester_id; ON DELETE RESTRICT) | — |
| `subject_prerequisites` | fk_subject_prereq_curriculum (curriculum_id → curriculums.curriculum_id; ON DELETE RESTRICT); fk_subject_prereq_prereq (prerequisite_curriculum_subject_id → curriculum_subjects.curriculum_subject_id; ON DELETE RESTRICT); fk_subject_prereq_target (target_curriculum_subject_id → curriculum_subjects.curriculum_subject_id; ON DELETE RESTRICT) | — |
| `subject_programs` | subject_programs_ibfk_1 (subject_id → subjects.subject_id; ON DELETE RESTRICT); subject_programs_ibfk_2 (program_id → programs.program_id; ON DELETE RESTRICT) | — |
| `system_settings` | system_settings_ibfk_1 (updated_by → users.user_id; ON DELETE RESTRICT) | — |
| `users` | — | audit_logs.audit_logs_ibfk_1 (actor_user_id; ON DELETE RESTRICT); curriculum_document_imports.fk_curriculum_document_import_user (imported_by; ON DELETE RESTRICT); employees.employees_ibfk_1 (user_id; ON DELETE RESTRICT); group_assessment_workflow_events.fk_assessment_workflow_actor (actor_user_id; ON DELETE RESTRICT); instructor_rate_history.fk_rate_history_actor (actor_user_id; ON DELETE RESTRICT); notifications.notifications_ibfk_1 (user_id; ON DELETE RESTRICT); paos_documents.fk_paos_closed_by (closed_by_user_id; ON DELETE RESTRICT); paos_document_versions.fk_paos_version_actor (actor_user_id; ON DELETE RESTRICT); petition_administrative_actions.petition_administrative_actions_ibfk_2 (actor_user_id; ON DELETE RESTRICT); program_subject_petition_availability.fk_pspa_closed_by (closed_by; ON DELETE SET NULL); program_subject_petition_availability.fk_pspa_opened_by (opened_by; ON DELETE SET NULL); students.students_ibfk_1 (user_id; ON DELETE RESTRICT); system_settings.system_settings_ibfk_1 (updated_by; ON DELETE RESTRICT) |
