# EVSU Smart Petition System — Accountless Redesign Gap Analysis

**Audit date:** 2026-12-11 (Asia/Manila)  
**Scope:** Phase 0 read-only audit of the current repository against [PROPOSED_ACCOUNTLESS_PETITION_AND_PAYMENT_WORKFLOW.md](./PROPOSED_ACCOUNTLESS_PETITION_AND_PAYMENT_WORKFLOW.md)  
**Status:** Audit complete; implementation not authorized and not started  
**Repository:** `/opt/lampp/htdocs/SMART-PETITION-BACKUP`

## 1. Executive conclusion

The current application is a server-rendered PHP/MariaDB system with authenticated student accounts and authenticated staff roles. The proposed accountless student portal is **not implemented**: there is no accountless application route, application-reference/OTP flow, application-scoped session, versioned fee-confirmation decision, or account-independent petition ownership model.

The existing system is nevertheless a substantial baseline that should be preserved. It already has reusable functionality for:

- password-based student registration/login, EVSU email OTP, password reset, sessions, CSRF and rate limits;
- official-roster and verified-term enrollment checks;
- open subject/offering selection, curriculum/prerequisite resolution, private uploads and OCR/manual review;
- petition groups, Department Head instructor assignment and sequential institutional approvals;
- Accounting assessment calculation and centavo allocation;
- manual GCash receipt submission/review, Cashier workflows, test-mode PayMongo primitives, and group-payment certification;
- PAOS version generation, PDF hashing, private storage and role/student access guards.

The redesign is therefore an additive identity and workflow change, not an account deletion exercise. Existing rows and foreign keys make `students.user_id` and authenticated `users` central to current access, notifications, audit actors, payment ownership and document scope. Historical accounts, petitions, payments, receipts, approvals, evidence and PAOS records must remain intact.

### Read-only boundaries observed

No application source, migration, database row, production setting, student account, payment, receipt or PAOS record was changed. No migration was executed, no live provider request was made, and live payments were not enabled. The audit used repository source, canonical schema/migrations and project reports. A live database read was not required to establish the source-level gaps; deployment status must still be confirmed separately against the intended environment before implementation.

## 2. Evidence reviewed

The proposal was read in full. The principal current-state reports reviewed were:

- [EVSU_FULL_SYSTEM_ARCHITECTURE_AUDIT.md](./EVSU_FULL_SYSTEM_ARCHITECTURE_AUDIT.md)
- [FULL_SYSTEM_ARCHITECTURE_AND_FUNCTION_AUDIT.md](./FULL_SYSTEM_ARCHITECTURE_AND_FUNCTION_AUDIT.md)
- [CURRENT_STUDENT_PETITION_APPLICATION_WORKFLOW_AUDIT.md](./CURRENT_STUDENT_PETITION_APPLICATION_WORKFLOW_AUDIT.md)
- [PAYMENT_SYSTEM_COMPREHENSIVE_AUDIT_REPORT.md](./PAYMENT_SYSTEM_COMPREHENSIVE_AUDIT_REPORT.md)
- [PAYMENT_CASHIER_WORKFLOW_READINESS_AUDIT.md](./PAYMENT_CASHIER_WORKFLOW_READINESS_AUDIT.md)
- [PAYMENT_PHASE_3_1_FINAL_ACCEPTANCE_AND_DEPLOYMENT_READINESS_REPORT.md](./PAYMENT_PHASE_3_1_FINAL_ACCEPTANCE_AND_DEPLOYMENT_READINESS_REPORT.md)
- [PAYMENT_PHASE_4_1_PAYMONGO_GCASH_TEST_INTEGRATION_REPORT.md](./PAYMENT_PHASE_4_1_PAYMONGO_GCASH_TEST_INTEGRATION_REPORT.md)
- [PAYMENT_PHASE_5_7_GCASH_FINAL_TEST_REPORT.md](./PAYMENT_PHASE_5_7_GCASH_FINAL_TEST_REPORT.md)
- [PAYMENT_PHASE_6_1_FINAL_CERTIFICATION_ACCEPTANCE_REPORT.md](./PAYMENT_PHASE_6_1_FINAL_CERTIFICATION_ACCEPTANCE_REPORT.md)
- [PAYMENT_PHASE_7_EXECUTIVE_MOCK_APPROVAL_IMPLEMENTATION_REPORT.md](./PAYMENT_PHASE_7_EXECUTIVE_MOCK_APPROVAL_IMPLEMENTATION_REPORT.md)
- [PAYMENT_PHASE_8_DYNAMIC_PAOS_FINALIZATION_AND_RELEASE_REPORT.md](./PAYMENT_PHASE_8_DYNAMIC_PAOS_FINALIZATION_AND_RELEASE_REPORT.md)
- [PAOS_FINAL_IMPLEMENTATION_STATUS.md](./PAOS_FINAL_IMPLEMENTATION_STATUS.md)
- [PADDLEOCR_FINAL_ACCEPTANCE_AND_ACTIVATION_REPORT.md](./PADDLEOCR_FINAL_ACCEPTANCE_AND_ACTIVATION_REPORT.md)
- [STUDENT_PREREQUISITE_WORKFLOW_AUDIT.md](./STUDENT_PREREQUISITE_WORKFLOW_AUDIT.md)

Reports are historical evidence, not proof of current production deployment. Several payment/Cashier/PAOS reports describe isolated staging or test-only work and explicitly retain deployment gates.

## 3. Architecture and ownership baseline

The application is a monolithic PHP application. Entry points load [app/bootstrap.php](../app/bootstrap.php:1), which loads configuration, starts the `EVSUPETITION` cookie session, sets `HttpOnly`/`SameSite=Lax` cookies, sets security headers and enforces CSRF for POST requests. [app/page.php](../app/page.php:1) calls `require_role()` and `profile()` for protected pages.

The current ownership chain is:

```text
users ──1:1── students ──1:N── petitions ──N:1── petition_groups
   │                 │                    │                 │
   │                 │                    └── fee_assessments ── payments
   │                 └── student_term_enrollments / academic evidence
   └── notifications / audit_logs / authenticated sessions
```

Staff identity is `users` → `employees`; Department Head, Accounting, Campus Director, VPAA and University President are represented by authenticated role accounts. Cashier support exists in current source and migrations, but its actual availability depends on the target database/schema and deployment report being reconciled.

## 4. Feature-by-feature findings

### 4.1 Student registration, login, enrollment verification, OTP and sessions

**Current implementation status: Implemented for the legacy account-based flow; accountless flow missing.**

Relevant source:

- [app/student_auth.php](../app/student_auth.php:7): `student_password()`, `student_number()`, `student_login()`, `begin_student_registration()`, `verify_registration_otp()`, `complete_student_registration()` and password setup.
- [app/auth.php](../app/auth.php:17): `current_user()`, `require_role()`, `profile()`, `login_user()`, `rate_limit()`, `employee_login()`, `request_otp()` and `verify_otp()`.
- [app/bootstrap.php](../app/bootstrap.php:14): session cookie policy, session start and global POST CSRF enforcement.
- [app/academic_setup.php](../app/academic_setup.php:23): `official_roster_matches()`; [app/academic_setup.php](../app/academic_setup.php:29): `student_has_verified_enrollment()` and related enrollment context/import functions.
- [student/student_login.php](../student/student_login.php:1), [student/student_register.php](../student/student_register.php:1), [student/otpVerify.php](../student/otpVerify.php:1), [student/student_forgotpass.php](../student/student_forgotpass.php:1).

**Database/dependencies:** `users`, `students`, `student_otps`, `auth_rate_limits`, `audit_logs`, `official_student_roster` where installed, `student_term_enrollments`, `programs`, `semesters`, and `student_academic_profiles`. `students.user_id` is `NOT NULL` and unique; all protected student pages require a logged-in `users` row.

**Reusable functionality:** HMAC-protected/password-hashed OTP storage, five-minute expiry, five-attempt limit, single-use/revocation, database-backed rate limits, generic responses for unregistered addresses, session regeneration and auth-version invalidation. Official roster matching and verified-term checks are valuable identity/enrollment primitives.

**Required modifications:** Add a parallel, application-scoped access layer. It must verify the student against an authoritative enrollment/identity source and send OTP only to the verified address; it must not treat a typed ID or arbitrary email as proof. Add a short-lived session containing an application/member scope rather than `$_SESSION['user_id']`, with ownership checks on every view, decision, payment, receipt and download. Keep legacy `require_role('student')` routes working during migration.

**Missing:** Accountless landing/apply/track routes, application reference lookup, application OTP purpose, verified recipient binding, scoped session lifecycle, recovery path, generic enumeration-safe responses and a cross-flow duplicate invariant.

**Risk:** Removing or bypassing `users` would break `notifications.user_id`, `audit_logs.actor_user_id`, existing foreign keys, profile lookup, student payment ownership, PAOS student access and legacy reports. Do not delete or merge accounts based only on name, email or student number.

### 4.2 Database tables and student-account dependencies

**Current implementation status: Mature relational schema, but designed around registered students and several deployment-version dependencies.**

Canonical definitions are in [assets/database/schema/current_schema.sql](../assets/database/schema/current_schema.sql:390), [assets/database/schema/current_schema.sql](../assets/database/schema/current_schema.sql:449), [assets/database/schema/current_schema.sql](../assets/database/schema/current_schema.sql:481), [assets/database/schema/current_schema.sql](../assets/database/schema/current_schema.sql:630), [assets/database/schema/current_schema.sql](../assets/database/schema/current_schema.sql:742), [assets/database/schema/current_schema.sql](../assets/database/schema/current_schema.sql:761), [assets/database/schema/current_schema.sql](../assets/database/schema/current_schema.sql:794), and [assets/database/schema/current_schema.sql](../assets/database/schema/current_schema.sql:1021).

Key relationships:

- `students.user_id` → `users.user_id`; `students.program_id` → `programs.program_id`.
- `petitions.student_id` → `student_term_enrollments(student_id, semester_id)` and `petitions.group_id/subject_id/semester_id` → `petition_groups`.
- `petition_group_members` references the petition/group/student composite identity.
- `fee_assessments` belongs to an individual petition and optionally points to one `group_assessments` row.
- `payments.assessment_id` points to an individual fee assessment; current payment rows do not directly point to an accountless application/member or immutable assessment version.
- `petition_approvals` records group-level decisions and employee approvers.
- `notifications` points to `users`, and `audit_logs` points to `users` for actors.

The schema has useful additive safeguards: active petition uniqueness through `active_student_id`, group/offering uniqueness, private evidence storage keys and payment idempotency/provider uniqueness. It does not have accountless identity/application records, OTP/session scope records for applications, confirmation versions/decisions, withdrawal events, assessment membership snapshots, notification outbox records, or provider-event allocation tables for the proposed workflow.

**Important deployment risk:** the canonical schema includes later Cashier/payment/PAOS columns and tables, while project reports identify schema-marker drift and migrations that are intentionally unapplied in some environments. Before any implementation, compare `information_schema`, `schema_versions`, actual grants, active code feature flags and the intended database. Do not infer live availability from `current_schema.sql` or reports alone.

### 4.3 Petition application, subject availability and failed-subject evidence

**Current implementation status: Implemented account-based application with authoritative offering checks; conflicts with the proposed evidence policy.**

Relevant source:

- [app/apply_petition.php](../app/apply_petition.php:1): account-bound application endpoint, prerequisite upload/check API and final submission handling.
- [app/petitions.php](../app/petitions.php:9): `available_offerings()`, `petition_submission_schema_ready()`, `petition_submission_blocker()` and `save_petition()`.
- [app/active_petition_subjects.php](../app/active_petition_subjects.php:13): schema readiness, open-term checks, active subject catalog, representative identity and open-batch management.
- [app/petition_grade_record.php](../app/petition_grade_record.php:11): file validation, OCR/PaddleOCR/native-PDF parsing, grade matching and preliminary outcomes.
- [app/academic_evidence.php](../app/academic_evidence.php:131): application/offering resolution and prerequisite evidence functions.
- [student/student_apply.php](../student/student_apply.php:1), [assets/js/student_apply.js](../assets/js/student_apply.js:1), [assets/css/student_apply.css](../assets/css/student_apply.css:1).

**Current behavior:** the server resolves a logged-in student, verifies term enrollment and applicable subject identity, checks current offering/batch availability, blocks duplicates, validates uploaded target-subject evidence and stores private evidence. The current `process_group_approval()` path still requires each active petition's target document to be present and verified before Department Head approval ([app/petitions.php](../app/petitions.php:546)).

**Database/dependencies:** `subject_offerings`, `semesters`, `subjects`, `programs`, `curriculums`, `curriculum_subjects`, standalone subject identity/configuration tables, `petitions`, `petition_groups`, `petition_group_members`, `petition_documents`, `academic_proofs`, `academic_proof_records`, `academic_proof_verifications`, `student_subject_records` and `student_term_enrollments`.

**Reusable functionality:** exact subject identity normalization, server-side open/closed checks, batch locking, duplicate-active unique key, private upload directory, MIME/size/hash validation, OCR claim storage and authorized evidence review.

**Required modifications:** introduce the accountless application identity/member model without weakening the existing account path; move target-failure from mandatory uploaded evidence to a separately versioned declaration/status for new submissions; retain prerequisite evidence/OCR only where configured. Recheck open availability, eligibility and duplicate activity atomically at submission.

**Missing/conflicting:** proposed failed-target declaration is absent; current approval logic treats target evidence verification as mandatory; no application-level duplicate rule spanning account and accountless identities; no accountless student data prefill from an authoritative source.

**Risk:** simply removing the upload field in the UI would leave the server-side Department Head guard inconsistent. Simply making target evidence optional globally could weaken historical/account flow validation. Existing evidence and OCR claims must remain immutable and accessible to authorized reviewers.

### 4.4 Prerequisite OCR and academic validation

**Current implementation status: Partially implemented/implemented for prerequisite evidence, with strong review gates; not yet mapped to accountless access.**

Relevant source: [app/academic_evidence.php](../app/academic_evidence.php:247) (`academic_evidence_submit()`), [app/academic_evidence.php](../app/academic_evidence.php:328) (`academic_evidence_review()`), [app/petition_grade_record.php](../app/petition_grade_record.php:110) (`petition_paddle_ocr()`), [app/petition_grade_record.php](../app/petition_grade_record.php:220) (`petition_record_match_paddle()`), [app/petition_grade_record.php](../app/petition_grade_record.php:608) (`petition_extract_grade_record()`), and [department_head/prerequisite_evidence_file.php](../department_head/prerequisite_evidence_file.php:1).

The source distinguishes preliminary OCR from authorized verification and does not treat unclear/mismatched results as passing. The configured passing range is enforced by grade parsing/eligibility logic and final approval checks require verified prerequisite evidence and a passed `student_subject_records` row.

**Reusable:** exact prerequisite identity resolution, evidence hash/private storage, OCR claims, manual review, verification status and reviewer audit trail.

**Required:** bind evidence and OCR claims to the accountless application/member and exact prerequisite identity; keep target-failure declaration separate from prerequisite proof; preserve an authorized exception/review path. No upload should be rendered or required when no prerequisites are configured.

**Risk:** identity mismatch, ambiguous curriculum variants, stale OCR results and accidental reuse of evidence from another application. Store an immutable binding to student/application, subject identity, term and file hash.

### 4.5 Petition grouping and instructor assignment

**Current implementation status: Implemented group/batch model and final instructor assignment; proposed preference-tally workflow missing.**

Relevant source:

- [app/petitions.php](../app/petitions.php:43): `save_petition()` joins/creates the authorized group and member row.
- [app/active_petition_subjects.php](../app/active_petition_subjects.php:235): `active_petition_ensure_open_batch()`.
- [app/group_accounting.php](../app/group_accounting.php:81): qualification availability and [eligible_group_instructors](../app/group_accounting.php:94).
- [app/group_accounting.php](../app/group_accounting.php:106): `group_instructor_valid()`; [app/group_accounting.php](../app/group_accounting.php:117): `assign_group_instructor()`.
- [department_head/departHead_petition_groups.php](../department_head/departHead_petition_groups.php:1), [department_head/view_petition.php](../department_head/view_petition.php:1), [department_head/add_instructor_process.php](../department_head/add_instructor_process.php:1).

**Database/dependencies:** `petition_groups`, `petition_group_members`, `petitions`, `subject_offerings`, `curriculum_subjects`, `faculty_profiles`, `faculty_subjects`, `employees`, `departments`, `petition_approvals` and `audit_logs`.

Current grouping is keyed to subject/offering/semester/curriculum identity and uses an assigned faculty ID. The schema does not contain per-member instructor preference, preference tally, tie state, assignment override reason or assignment-history entity.

**Reusable:** authoritative Super Admin/open-batch controls, qualified faculty filtering, department scope, final assignment guard, group reference and audit events.

**Required:** collect one optional preference/no-preference per application; calculate only qualified active-member preferences; show ties explicitly; record final assignment, override reason, actor and timestamp. Do not group by preference or subject code alone. Keep late joins behind the same approved group process.

**Risk:** a preference column added directly to `petitions` must not become an assignment authority; withdrawn members must be excluded from tallies without deleting their history; changing group identity after assessment can invalidate financial and PAOS snapshots.

### 4.6 Department Head approval workflow

**Current implementation status: Implemented sequential group approval, but currently coupled to account-based members and target-document verification.**

Relevant source: [app/petitions.php](../app/petitions.php:338) defines the server-owned `PETITION_WORKFLOW`; [app/petitions.php](../app/petitions.php:435) contains `verify_petition_document()`; [app/petitions.php](../app/petitions.php:470) contains `process_group_approval()`; [department_head/view_petition.php](../department_head/view_petition.php:1) is the principal UI.

The current sequence is Department Head → Accounting → Campus Director → VPAA → University President. The server validates role/sequence, department scope, assigned faculty, faculty eligibility, group membership and evidence before approval. Accounting and later approvals currently also require all issued student assessments to be fully paid ([app/petitions.php](../app/petitions.php:520)).

**Reusable:** server-owned role/sequence guards, department scope, instructor validation, approval uniqueness and audit logging.

**Required:** add a consolidated summary of identity/enrollment, prerequisite result, target-failure declaration/official verification state, preference tally and exceptions. Make declaration-only status visibly different from official failed-grade verification. Allow only authorized staff to resolve exceptions. Preserve the final assignment/override audit.

**Missing:** accountless member display/ownership, preference tally/tie handling, explicit exception state and redesigned “view details → assign instructor → approve group” summary experience.

**Risk:** changing `process_group_approval()` can affect every existing group and PAOS stage. Build a compatibility predicate first, then introduce a feature-flagged path with regression tests for legacy accounts.

### 4.7 Accounting fee computation and approval

**Current implementation status: Computation and assessment publication are implemented; proposed Confirm Before Pay/versioned confirmation is missing.**

Relevant source:

- [app/group_accounting.php](../app/group_accounting.php:185): `assessment_total()`; [app/group_accounting.php](../app/group_accounting.php:164): `assessment_allocate_shares()`.
- [app/group_accounting.php](../app/group_accounting.php:212): `save_group_assessment()`; [app/group_accounting.php](../app/group_accounting.php:246): `publish_group_assessment_cashier()`; [app/group_accounting.php](../app/group_accounting.php:393): `publish_group_assessment()`.
- [app/accounting_table.php](../app/accounting_table.php:1), [app/accounting_assessment_view.php](../app/accounting_assessment_view.php:1), [accounting/accounting_assessments.php](../accounting/accounting_assessments.php:1), [accounting/accounting_payment.php](../accounting/accounting_payment.php:1).
- [app/cashier_workflow.php](../app/cashier_workflow.php:22): `validate_assessment_snapshot()` and [app/cashier_workflow.php](../app/cashier_workflow.php:41): forwarding.

The source snapshots rate, subject units/type, weeks, multiplier, unrounded and rounded totals, student count and individual fee assessments. It supports deterministic cent allocation and Accounting/Cashier draft-forward-return-publish states where the required schema exists.

**Database/dependencies:** `group_assessments`, `fee_assessments`, `faculty_profiles`, `petition_groups`, `petitions`, `employees`, `group_assessment_workflow_events` and `schema_versions`.

**Reusable:** formula and exact-cent allocator; immutable-ish group assessment snapshot; Cashier handoff event history; separate individual `fee_assessments` rows.

**Required:** add immutable assessment versions with member snapshots, publication/deadline state, explicit current-version decisions and supersession. Accounting must not finalize/enable payment until every active eligible member confirms the same version. Withdrawal must invalidate old confirmations and publish a new version. Confirmations must record amount, version, policy/declaration version, actor scope and timestamp.

**Missing:** proposed assessment version/confirmation tables and atomic finalization gate. Existing `fee_assessments.revision_no` is per petition and is not a group-wide student acceptance round; it cannot by itself implement the proposal.

**Risk:** changing an issued assessment or recomputing membership after payment can create wrong balances, duplicate obligations or PAOS inconsistencies. Existing issued rows, receipts and snapshots must be immutable; use additive records and forward repair.

### 4.8 Cashier payment verification, OR generation and payment records

**Current implementation status: Manual GCash verification and Cashier/group certification are present in source; PayMongo is test-mode-only; official OR generation is not established.**

Relevant source:

- [app/gcash_receipt.php](../app/gcash_receipt.php:123): upload/OCR/reference extraction; [student/gcash_validate_payment.php](../student/gcash_validate_payment.php:9): validate/submit flow.
- [app/gcash_cashier.php](../app/gcash_cashier.php:12): pending payments; [app/gcash_cashier.php](../app/gcash_cashier.php:36): `cashier_decide_gcash_payment()`; [cashier/GCash_verification.php](../cashier/GCash_verification.php:1).
- [app/group_payments.php](../app/group_payments.php:7): payment summaries/history; [cashier/payment_monitor.php](../cashier/payment_monitor.php:1).
- [app/group_payment_certification.php](../app/group_payment_certification.php:33): evidence; [app/group_payment_certification.php](../app/group_payment_certification.php:138): `gpc_certify()`; [app/group_payment_certification.php](../app/group_payment_certification.php:193): `gpc_accounting_gate()`.
- [app/paymongo.php](../app/paymongo.php:15): test-only config; [app/paymongo.php](../app/paymongo.php:462): `paymongo_start_checkout()`; [app/paymongo.php](../app/paymongo.php:630): webhook processing; [student/paymongo_webhook.php](../student/paymongo_webhook.php:1).

**Current behavior:** GCash is a student-submitted receipt/reference workflow. A submitted row remains pending until Cashier review; reference matching/OCR is explicitly not proof of funds. PayMongo primitives validate hosted checkout, amount/currency/reference, signed webhook, event ID and idempotency, but `paymongo_config()` hard-disables the provider and limits configuration to isolated test mode/disposable databases. Browser redirects do not mark payments paid.

**Database/dependencies:** `payments` has provider, transaction/reference, idempotency, status, amount, currency, receipt path/hash, rejection reason and verification timestamps. Test-mode tables are introduced by migration 046; GCash settings/receipt columns by migrations 047–049; group certification tables/documents by 043–044. `group_payment_certifications` is explicitly not an official university receipt.

**Reusable:** server-side ownership checks, private receipt storage, duplicate reference prevention, Cashier review, verified-paid ledger predicates, provider event validation, group certification snapshot/hash, Accounting gate and private certification PDF.

**Required:** tie a checkout/payment attempt to an immutable accountless application/member and locked assessment version; expose only the student's own transaction; keep aggregate group progress privacy-safe; implement provider reconciliation and late-event handling; establish an institution-approved OR/official receipt policy. PayMongo/GCash merchant onboarding and webhook authorization remain prerequisites.

**Missing:** live-authorized provider integration, accountless payment scope, proposed pre-payment confirmation gate and a verified official OR-number generation/issuance workflow. The current payment `receipt_reference` is not proof that it is an official OR number.

**Risk:** enabling `PAYMONGO_LIVE_PAYMENTS_ENABLED` or using real credentials would violate the current test-only safety model; never do so in this phase. Do not let a screenshot, browser redirect or typed reference mark a payment paid. Late successful events and post-payment withdrawals require reconciliation, not silent repricing/refunds.

### 4.9 Institutional approvals, PAOS generation and secure downloads

**Current implementation status: Implemented staged PAOS generation and secure delivery, with privacy/test gates; accountless membership integration missing.**

Relevant source:

- [app/paos.php](../app/paos.php:237): registry creation; [app/paos.php](../app/paos.php:264): `paos_generate_stage()`; [app/paos.php](../app/paos.php:350): `paos_after_stage()`; [app/paos.php](../app/paos.php:371): student distribution flag; [app/paos.php](../app/paos.php:375): final verification.
- [app/paos_view.php](../app/paos_view.php:10): document URLs and [app/paos_view.php](../app/paos_view.php:21): role-aware actions.
- [paos_document.php](../paos_document.php:1), [app/paos_pdf.php](../app/paos_pdf.php:1), [student/view_petition.php](../student/view_petition.php:1), [student/download_assessment.php](../student/download_assessment.php:1).
- [app/petitions.php](../app/petitions.php:338): approval chain and [app/petitions.php](../app/petitions.php:470): approval transaction.

The five institutional stages are sequential and PAOS versions are generated from committed approval/assessment snapshots. PDFs are stored under private upload storage, have SHA-256 metadata, and are served through authenticated/authorized routes. Student full-document distribution is explicitly controlled by `PAOS_STUDENT_FULL_DOCUMENT_DISTRIBUTION`; mock executive approvals are marked test-only in [app/mock_executive_approvals.php](../app/mock_executive_approvals.php:1).

**Database/dependencies:** `paos_documents`, `paos_document_versions`, `petition_approvals`, `group_assessments`, `fee_assessments`, `payments`, `petition_groups`, private storage and audit logs.

**Reusable:** sequential approval guards, snapshot/versioning, PDF integrity validation, private path containment, role/student ownership checks, retry after generation failure and notification gating.

**Required:** make the PAOS snapshot use the final confirmed/active membership and assessment version; preserve the existing approval order; gate final PAOS on verified payments/certification and Accounting approval; add accountless ownership checks for any student download without weakening legacy checks.

**Risk:** PAOS is a historical/administrative artifact. Changing membership or overwriting a snapshot can make prior versions untraceable. Never delete or rewrite old PAOS versions; create a new controlled version or route to authorized correction.

### 4.10 Existing security controls and responsive UI

**Current implementation status: Strong baseline controls and role-specific responsive components; redesign screens missing.**

Security evidence is centralized in [app/bootstrap.php](../app/bootstrap.php:14), [app/auth.php](../app/auth.php:49), [app/config.php](../app/config.php:82), [app/petitions.php](../app/petitions.php:20), [app/paos.php](../app/paos.php:375), and [app/gcash_receipt.php](../app/gcash_receipt.php:61). The current source uses PDO prepared statements, `e()` escaping, CSRF, session hardening, password hashing, OTP hashing, database rate limits, private upload storage, file hashes and role/department guards.

Reusable UI assets include [assets/css/student_apply.css](../assets/css/student_apply.css:1), [assets/css/student_dashboard.css](../assets/css/student_dashboard.css:1), [assets/css/student_payment.css](../assets/css/student_payment.css:1), [assets/css/department_groups.css](../assets/css/department_groups.css:1), [assets/css/accounting_assessment.css](../assets/css/accounting_assessment.css:1), [assets/css/cashier_ui.css](../assets/css/cashier_ui.css:1), and [assets/js/student_apply.js](../assets/js/student_apply.js:1). Existing reports record desktop/mobile and authenticated-browser acceptance for portions of the current UI.

**Required:** add a separate accountless portal that reuses branding and accessible status patterns; use generic lookup responses, short scoped sessions, CSRF for decisions, rate limits and no sensitive peer data. UI locks must be backed by server predicates. Test mobile layout, keyboard use, upload failures, OTP expiry, stale assessment versions and cross-application access.

**Risk:** adding accountless URLs to existing student pages could accidentally fall through to `require_role('student')`, reveal enumeration signals or allow an application reference to act as a bearer secret. Keep the new namespace explicit and default-deny.

## 5. Proposed-to-current gap matrix

| Proposed capability | Current source status | Gap severity |
|---|---|---|
| No student registration/password | Legacy registration/password required | Critical |
| Official identity/enrollment match | Roster and verified enrollment exist for accounts | Critical integration gap |
| Application reference + email OTP | OTP exists only for registered `users/students` | Critical |
| Application-scoped session | Session is user/account scoped | Critical |
| Target failed-subject declaration | Target document upload/OCR is current gate | High/conflicting |
| Prerequisite-only OCR | Prerequisite evidence/OCR exists | Medium adaptation |
| Open applicable subjects | Existing offering/catalog checks | Low reuse gap |
| Optional instructor preference | No preference/tally schema or flow found | High |
| Exact grouping identity | Existing group/batch uniqueness | Medium: verify accountless joins |
| Consolidated DH summary | Existing group/detail approval | High UI/data-summary gap |
| Versioned proposed assessment | Group assessment and per-petition revisions exist | Critical workflow gap |
| Explicit Confirm Before Pay | No confirmation decision/version model found | Critical |
| Withdrawal/reassessment/reconfirmation | Administrative cancellation exists; no proposed member decision loop | Critical |
| Payment locked until all confirm | Current issued assessments can be paid; no confirmation gate | Critical |
| PayMongo GCash | Test-only PayMongo primitives; manual GCash receipt flow | High / live integration not authorized |
| Cashier certification | Group certification source exists where schema is installed | Medium deployment/schema gap |
| Official OR generation | Internal references/payment confirmations only; official OR policy not verified | Critical policy gap |
| Existing approval order | Implemented sequentially | Low, preserve |
| PAOS and secure download | Implemented with privacy/test gates | Medium accountless membership gap |
| Responsive UI | Existing role-specific CSS/JS and reports | Medium new portal gap |

## 6. Safest implementation sequence after authorization

The following is a recommended order only. No phase is authorized by this audit.

1. **Environment and policy lock.** Create a disposable database/storage/mail environment. Confirm authoritative student identity/email source, minimum group size, deadlines, no-response and late-join policy, declaration/e-acceptance wording, refund/receipt/OR rules, data retention, provider merchant authority and PAOS privacy policy. Reconcile live schema markers, grants and feature flags.
2. **Compatibility data model.** Design additive application/member, identity-link, OTP/session, preference, confirmation/version, withdrawal/reassessment, notification-outbox and provider-event records. Map every new FK to existing `students`, `petitions`, `groups`, assessments, payments and PAOS. Prove no legacy report or download depends on a new nullable value. Do not delete or backfill destructively.
3. **Accountless identity/access only.** Implement feature-flagged landing, verified enrollment/contact match, application reference, OTP and scoped session. Leave legacy student login unchanged. Security gate: cross-student access, reference enumeration, OTP replay, rate limits, session expiry, CSRF and download ownership.
4. **Accountless application and academic validation.** Reuse subject availability, curriculum identity and prerequisite OCR services. Add target-failure declaration separately, optional instructor preference and exact duplicate protection across both flows. Keep the legacy target-evidence path until a deliberate compatibility decision is approved.
5. **Department Head summary and grouping.** Add preference tally/tie display, exception states, final qualified assignment and override audit. Validate active members and group identity under transaction locks. Do not connect payment yet.
6. **Assessment versions and Confirm Before Pay.** Snapshot group inputs/members/shares, publish proposed versions, record explicit current-version decisions, implement withdrawal/reassessment/reconfirmation, deadline/reminder outbox and atomic finalization. Add concurrency tests for withdrawal versus finalization and stale decisions. Payment must remain unavailable until this gate passes.
7. **Provider-neutral payment ledger and Cashier.** First test with synthetic provider events. Associate every attempt with application/member/version, validate amount/currency/reference/signature/idempotency and reconcile pending/late/refunded cases. Reuse GCash review/PayMongo test primitives only after adapting ownership. Keep live provider disabled.
8. **Certification and Accounting/institutional approvals.** Verify Cashier certification against the locked version and exact ledger; retain the existing Accounting → Campus Director → VPAA → President order. Keep Cashier outside petition approval and PAOS signatory roles.
9. **PAOS integration and controlled rollout.** Generate PAOS from the final authorized snapshot, retain historical versions/hashes, add accountless scoped download and notifications, run browser/mobile/security/regression tests, backup/restore rehearsal, staff UAT and policy signoff. Live payment and production rollout require separate authorization.

## 7. Migration, rollback and record-safety rules

- Prefer additive tables/columns and compatibility reads. Do not repurpose `students.user_id`, delete accounts or rewrite historical petition/payment/PAOS rows.
- Treat issued assessments, verified payments, receipt references, audit events, approval records, evidence hashes and PAOS versions as append-only history.
- A rollback must disable new accountless entry points and preserve new records for forward repair; it must not delete financial or identity history.
- Use explicit feature flags that default off. Test the production-database deny guard before any provider code can run.
- Use transactions and a consistent lock order for membership, assessment version, confirmation finalization, checkout reservation, webhook/event claim and Cashier certification.
- Validate actual deployment schema before selecting migrations. The repository contains migrations 035, 041, 043–049 and corresponding source, but project reports identify isolated/staging and unapplied migration states; do not apply them during Phase 0.

## 8. Open decisions blocking implementation

1. Authoritative enrollment/identity/contact source and exception reviewer.
2. Whether accountless applications may coexist with or link to existing student accounts, and how duplicate active applications are recognized without unsafe identity merges.
3. Minimum group size, confirmation/payment deadlines, reminder cadence, no-response handling and late joins.
4. Approved target-failure declaration and electronic fee-acceptance wording, legal effect, privacy notice and retention period.
5. Exact Accounting formula, instructor qualification/availability source and deterministic rounding policy.
6. Post-payment withdrawal, refund, credit and assessment-change policy.
7. Official receipt/OR-number authority and whether the system may generate an OR or only store an authorized reference.
8. PayMongo merchant/GCash authorization, webhook endpoint, test/live separation and reconciliation ownership.
9. PAOS student distribution scope and whether accountless students may download the complete final document or only member-specific documents.

## 9. Final recommendation

Do not begin implementation from the proposal alone. First approve the policy blockers and complete an isolated environment/schema reconciliation. The safest technical path is a parallel accountless access layer plus additive application and assessment records, while preserving the existing authenticated staff workflow and legacy student flow until parity, security and financial reconciliation are proven. The next authorized task should be a design/schema compatibility review in a disposable environment—not a migration, account conversion, data reset or payment activation.
