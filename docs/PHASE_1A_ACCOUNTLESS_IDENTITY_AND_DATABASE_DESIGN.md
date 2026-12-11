# Phase 1A — Accountless Student Identity and Database Compatibility Design

**Date:** 2026-12-11 (Asia/Manila)  
**Status:** Design only; awaiting Phase 1B implementation authorization  
**Scope:** Identity, enrollment, application ownership and compatibility foundation  
**Restrictions observed:** No source edits, migrations, database writes, account changes, staff-auth changes or payment activation

## 1. Executive recommendation

Use one canonical student identity per official student, with an optional password account:

```text
canonical student identity (`students`)
        ├── optional legacy login (`users`)
        ├── verified term enrollment (`student_term_enrollments`)
        ├── accountless portal access/challenges
        └── petitions → assessments → payments → PAOS
```

The recommended foundation is an additive compatibility design with these properties:

1. Preserve the existing `students.student_id` as the identity referenced by petitions, groups, enrollment, academic evidence, assessments, payments and PAOS.
2. Change the student-account relationship from mandatory to optional only after a compatibility audit proves all legacy code paths continue to require a user where appropriate. An accountless student is a real canonical `students` row with `user_id = NULL`, not a fake `users` login.
3. Store the verified accountless email and identity-source metadata on a dedicated identity/access table rather than copying email into multiple domain tables.
4. Keep the existing `users`/password/employee authentication flow unchanged for current students and staff.
5. Reuse the existing `petitions.reference_no` as the tracking reference where policy accepts its format; do not create a second application reference column unless the final reference policy requires it.
6. Add accountless OTP/session and notification records separately from legacy `student_otps`/`notifications` when doing so avoids changing their assumptions. Legacy OTP and in-app notification behavior must remain unchanged.
7. Use a feature flag that defaults off. The accountless path must be a separate route family and must never fall through to `require_role('student')`.

This is the least disruptive design because changing all downstream tables from `student_id` to a new polymorphic applicant ID would require dual ownership logic throughout academic evidence, grouping, fee assessment, payments, certification, approvals, PAOS and every student download. Creating a fake `users` row would preserve foreign keys but violate the requirement to avoid fake login accounts and would create unwanted password/email/session semantics.

## 2. Current database relationship diagram

The following diagram reflects the canonical schema and current source relationships. It is a source/schema design view, not a claim that every listed migration is deployed in the active database.

```mermaid
erDiagram
    users ||--o| students : "user_id"
    users ||--o{ student_otps : "audit/login linkage through student"
    users ||--o{ notifications : receives
    users ||--o{ audit_logs : acts
    users ||--o| employees : "staff account"
    departments ||--o{ employees : contains
    programs ||--o{ students : classifies
    students ||--o{ student_term_enrollments : has
    semesters ||--o{ student_term_enrollments : covers
    students ||--o| student_academic_profiles : has
    students ||--o{ academic_proofs : submits
    academic_proofs ||--o{ academic_proof_records : links
    academic_proofs ||--o{ academic_proof_verifications : reviewed
    students ||--o{ student_subject_records : has
    student_subject_records ||--o{ academic_proof_records : evidences

    official_student_roster {
        string student_number PK
        string email UK
        boolean is_active
    }

    users {
        int user_id PK
        string email UK
        string password_hash
        enum role
        boolean is_active
        int auth_version
        datetime email_verified_at
    }

    students {
        int student_id PK
        int user_id FK "currently NOT NULL"
        string student_number UK
        string first_name
        string last_name
        int program_id FK
        int year_level
        boolean is_deleted
    }

    student_term_enrollments {
        int student_id PK
        int semester_id PK
        datetime verified_at
        enum status
    }

    petitions {
        int petition_id PK
        string reference_no UK
        int group_id FK
        int student_id FK
        int subject_id FK
        int semester_id FK
        enum status
    }

    petition_groups {
        int group_id PK
        string reference_no UK
        int subject_id FK
        int semester_id FK
        int curriculum_subject_id FK
        int assigned_faculty_id FK
        enum status
    }

    petition_group_members {
        int group_id PK
        int student_id PK
        int petition_id UK
    }

    fee_assessments {
        int assessment_id PK
        int petition_id FK
        int group_assessment_id FK
        decimal amount
        int revision_no
        enum status
    }

    payments {
        bigint payment_id PK
        int assessment_id FK
        decimal amount
        string provider
        string provider_transaction_id
        string idempotency_key UK
        enum status
    }

    paos_documents {
        bigint paos_id PK
        int group_id FK
        string control_no UK
        int current_version
        int current_stage
    }

    paos_document_versions {
        bigint paos_version_id PK
        bigint paos_id FK
        int approval_id FK
        int group_assessment_id FK
        string file_key UK
        string sha256
    }

    students ||--o{ petitions : submits
    petition_groups ||--o{ petitions : contains
    petition_groups ||--o{ petition_group_members : groups
    petitions ||--o| petition_group_members : member
    petition_groups ||--o| group_assessments : assessed
    petitions ||--o{ fee_assessments : assessed_per_member
    fee_assessments ||--o{ payments : paid
    petition_groups ||--o| paos_documents : produces
    paos_documents ||--o{ paos_document_versions : versions
    petition_groups ||--o{ petition_approvals : approved
```

### Current relationship observations

- `official_student_roster` is not a foreign-keyed identity table. Migration 009 defines only `student_number`, `email` and `is_active`; it has no name, program, term, enrollment status or source-record version.
- `student_term_enrollments` requires an existing `students.student_id`; it cannot independently establish enrollment for a person who has no `students` row.
- `students.user_id` is currently `NOT NULL` and unique. `users.email` is the only current student email storage location consumed by most account-based code.
- `student_otps.student_id` is nullable for registration, but its login verifier joins `student_otps → students → users` and therefore cannot authenticate an accountless student as written.
- `petitions.student_id` is `NOT NULL` and is part of active duplicate uniqueness (`active_student_id`, subject, semester). This is valuable for coexistence if accountless submissions resolve to the same canonical `student_id`.
- `notifications.user_id` is `NOT NULL` and is an authenticated in-app inbox, not a general email outbox.
- `audit_logs.actor_user_id` is nullable, so system/accountless events can be recorded with a null actor plus explicit event details, but the audit schema does not identify a student subject independently.
- `fee_assessments` points to a petition, and `payments` points to an assessment. This means downstream financial ownership can remain canonical by `student_id` if the petition row is accountless-capable.
- PAOS rows point to the group and approvals/assessments, while current student distribution functions join through `students.user_id` and `users`.

## 3. Proposed relationship diagram

The design below adds one canonical identity/access layer without duplicating the student in a second domain table. Existing account-based students remain unchanged except that their `user_id` relationship becomes optional at the schema level after compatibility validation.

```mermaid
erDiagram
    users ||--o| students : "optional password account"
    students ||--o| student_identity_profiles : "one verified portal identity"
    official_student_roster ||..o| student_identity_profiles : "source match, no FK"
    students ||--o{ student_term_enrollments : enrolled
    students ||--o{ accountless_otp_challenges : verifies
    students ||--o{ accountless_portal_sessions : scopes
    students ||--o{ petitions : owns
    petitions ||--o{ accountless_notification_outbox : receives
    petition_groups ||--o{ petitions : contains
    petitions ||--o{ fee_assessments : assessed
    fee_assessments ||--o{ payments : paid
    petition_groups ||--o| paos_documents : produces

    student_identity_profiles {
        int student_id PK_FK
        string verified_email
        string identity_source
        string source_reference
        string source_record_hash
        datetime verified_at
        datetime last_checked_at
        enum status
    }

    accountless_otp_challenges {
        char challenge_id PK
        int student_id FK
        int petition_id FK_NULL
        string recipient_email
        enum purpose
        string otp_hash
        int attempts
        datetime expires_at
        datetime consumed_at
        datetime revoked_at
    }

    accountless_portal_sessions {
        char session_hash PK
        int student_id FK
        int petition_id FK_NULL
        datetime expires_at
        datetime last_seen_at
        datetime revoked_at
        string ip_hash
        string user_agent_hash
    }

    accountless_notification_outbox {
        bigint outbox_id PK
        int student_id FK
        int petition_id FK_NULL
        int group_id FK_NULL
        string recipient_email
        string event_key UK
        string notification_type
        enum state
        datetime available_at
        datetime sent_at
    }

    users ||--o{ audit_logs : staff_actor
    students ||--o{ audit_logs : subject_identity_optional
    petitions ||--o{ accountless_otp_challenges : access_scope
    petitions ||--o{ accountless_portal_sessions : access_scope
```

The `student_identity_profiles` name is conceptual. It must be reconciled against the existing naming conventions and actual deployment before a migration is written.

## 4. Architecture options considered

| Option | Description | Benefits | Risks/compatibility cost | Decision |
|---|---|---|---|---|
| A. Fake user account | Create a `users` row with null/placeholder password for every accountless applicant | Minimal FK changes | Fake login identities, email uniqueness conflicts, confusing audit/notification semantics, password-reset risk, violates requirement | Reject |
| B. Separate applicant graph | Add `applicants` and replace or dual-track `student_id` across petitions, academic evidence, fees, payments, PAOS and reports | Clean theoretical separation | Large polymorphic/dual-FK change; high risk of split identity and historical query regressions | Reject for Phase 1 |
| C. Nullable `students.user_id` plus portal profile | Keep `students.student_id` canonical; allow no password account; add verified identity/access records | Preserves downstream FKs, no fake login, one active-duplicate key, smallest bounded change | Requires audit of all `JOIN users` assumptions and new notification/access paths | Recommended |
| D. Accountless-only staging identity then merge | Keep temporary applicant rows and merge into `students` later | Avoids immediate student-table change | Merge ambiguity, duplicate petitions, payment/PAOS reassignment and audit loss | Reject |
| E. Accountless only for existing students | Require a pre-existing `students` row; no new canonical identity creation | Very low schema risk | Does not serve students absent from current student table; fails if roster is not preloaded | Safe interim fallback |

### Recommendation

Implement Option C, with Option E as the initial rollout restriction if the authoritative source cannot supply enough data to safely create a canonical `students` row. Do not create a new accountless student record until the official source provides at least a unique student number, verified email, legal/display name, program and applicable term/enrollment. A student number/email-only roster is not sufficient to prove current term enrollment.

## 5. Authoritative identity and enrollment assessment

### Existing sources

1. **`official_student_roster`** — [assets/database/migrations/009_official_student_roster.sql](../assets/database/migrations/009_official_student_roster.sql:26) defines a unique active student-number/email pair. [app/academic_setup.php](../app/academic_setup.php:9) checks that the table exists and [app/academic_setup.php](../app/academic_setup.php:23) matches the pair. This is an identity/contact source, not a term-enrollment source.
2. **`student_term_enrollments`** — [app/academic_setup.php](../app/academic_setup.php:29) and [app/academic_setup.php](../app/academic_setup.php:34) use verified enrolled rows. The table requires `student_id`, `semester_id`, `verified_at` and status. It is authoritative only after a canonical student row exists.
3. **`students` + `users`** — [app/academic_setup.php](../app/academic_setup.php:55) resolves display identity and email by joining both tables. This is the current application account source, not a suitable accountless identity source because the account may not exist.
4. **`student_academic_profiles`** — stores curriculum/cohort/standing verification and is useful for eligibility, but it also requires `student_id` and does not replace term enrollment.

### Is secure accountless verification possible with existing data?

**Not for a new person in all cases. Partially, for an existing canonical student.**

The current roster can confirm that a submitted student number corresponds to a particular email, and the current enrollment table can confirm a term only for a pre-existing `students.student_id`. But the roster alone cannot establish the student’s name, program or current petition term. A newly entered ID plus email is therefore not enough to create a secure accountless identity unless the institution designates the roster as a complete authoritative identity source and adds the missing enrollment/program data.

The safe decision is:

- If a verified roster match resolves to one existing canonical `students` row and that row has a current `student_term_enrollments` record, accountless access can proceed without creating a new student identity.
- If no canonical student row exists, require an enriched official source or an authorized staff import that creates the canonical `students` row with `user_id = NULL` and a verified identity profile. Do not accept the student’s typed name/program/year as authoritative.
- If the email is missing, changed, shared or ambiguous, stop and route to an approved registrar/recovery process. Do not send OTP to a newly supplied arbitrary address.

## 6. Accountless authentication workflow design

### 6.1 Apply for Petition

1. Public accountless landing page presents **Apply for Petition** and **Track Petition & Pay**.
2. Student enters student number and a contact hint only as lookup input. The server performs a generic, rate-limited lookup against the authoritative identity source.
3. Server resolves exactly one canonical `student_id`, verified email, active/non-deleted status, and eligible current term enrollment. It does not trust typed name, program, email or subject eligibility.
4. Server creates a short-lived accountless verification challenge. No `users` row is created.
5. OTP is sent only to the verified email already held by the authoritative source. The response is generic whether the student number exists, is inactive, or is not eligible.
6. After OTP verification, create an application-scope session that can submit only for the verified student and current eligible terms.
7. Reuse the existing subject catalog/eligibility pipeline, prerequisite-only evidence flow and group creation under a new accountless adapter.
8. On successful submission, retain the canonical `student_id`, generate the existing unique petition reference, and record the accountless access mode/declaration metadata.

### 6.2 Student identity and enrollment verification

The server-side predicate should require all of:

- exact authoritative student-number match;
- exact verified email match in the source, without accepting a new email as proof;
- canonical student identity is active and not soft-deleted;
- current target semester is present in `student_term_enrollments` with status `enrolled`;
- program/curriculum/subject eligibility passes the existing academic resolver;
- no active petition already exists for the same canonical student, exact subject identity and term;
- no ambiguity in identity-source mapping or curriculum identity.

The predicate should return a safe reason internally and a generic message externally. Do not disclose whether a student number exists or which condition failed to an unauthenticated requester.

### 6.3 Verified email OTP

Use a separate accountless challenge service rather than changing the legacy `request_otp()`/`verify_otp()` behavior in place. Challenge requirements:

- 256-bit random challenge identifier;
- six-digit OTP generated server-side;
- only a password/HMAC-derived hash stored, never the OTP;
- five-minute expiry, five attempts, per-IP/per-student/per-email limits and resend cooldown;
- single-use consumption and revocation of earlier active challenges;
- purpose bound to `apply` or `track`, canonical student, optional petition and recipient email;
- generic responses and no email/student enumeration;
- audit event with no OTP, raw email or sensitive source data;
- session regeneration after successful verification.

The existing `student_otps` implementation demonstrates the hashing, expiry, attempt and revocation pattern, but its current verifier joins to `users` and only permits `login`/`password_reset`. Reuse the primitives, not the account-bound query contract.

### 6.4 Temporary authenticated session

The accountless session must contain only a random session handle and server-side scope, for example:

```text
student_id = canonical identity
petition_id(s) = explicitly authorized applications, if tracking
scope = apply | track
issued_at / expires_at / last_seen_at
csrf token
```

Recommended controls:

- 20–30 minute idle timeout and short absolute lifetime, subject to policy approval;
- `HttpOnly`, `Secure` under HTTPS, `SameSite=Lax` or stricter cookie;
- session ID regeneration after OTP and privilege/scope changes;
- explicit **Exit** action that revokes/deletes the server-side scope and clears the cookie;
- no session reuse across student number, petition reference or email changes;
- every route rechecks `student_id`/`petition_id` ownership server-side;
- no provider checkout, receipt or PAOS URL is authorized by the tracking reference alone.

### 6.5 Tracking reference and Track Petition & Pay

Use the unique existing `petitions.reference_no` as the application tracking reference if the institution accepts its current generated format. The reference is an identifier, not a secret. Track flow:

1. Student enters the reference.
2. Server returns a generic response and sends OTP only to the email bound to that petition’s canonical identity profile.
3. Successful OTP creates a session scoped to that petition and, if policy permits, the verified student’s other authorized applications.
4. Dashboard reads only the scoped petition, own assessment/payment/receipt records and privacy-safe group aggregates.
5. Payment appears only after the proposed assessment is finalized and the current version is explicitly accepted.
6. PAOS/document endpoints enforce the same scope plus final release/distribution policy.

Do not allow an email typed into the Track form to replace the stored verified recipient. Do not display peer names, grades, withdrawal reasons, individual payment status or unprotected PAOS attachments.

## 7. Coexistence and duplicate-active-petition rules

Existing and accountless applicants must resolve to the same canonical `students.student_id` whenever they represent the same official student. The existing active uniqueness key is then reusable:

```text
canonical student_id + exact subject identity + semester_id + active status
```

Required server transaction:

1. Resolve/lock canonical identity.
2. Lock target enrollment and current offering/batch rows.
3. Check active petition uniqueness across all access modes.
4. Recheck subject/prerequisite eligibility.
5. Insert the petition and member in one transaction.
6. Commit the access/audit/outbox event only after petition creation succeeds.

Do not use email or student number alone as a duplicate key if an existing canonical identity is available. Do not create a second `students` row for an existing student because that would split academic evidence, payments, PAOS ownership and reporting.

For a legacy accountless transition, add an explicit identity-link uniqueness rule such as unique `student_number` and unique active verified email on the new profile/source mapping. Any conflict must fail closed for authorized review; never auto-merge by name.

## 8. Proposed schema change plan

This is a design plan, not executable DDL. Exact SQL depends on a read-only inspection of the target schema, storage engine, existing indexes and migration ledger.

### 8.1 Compatibility changes to existing tables

**`students`**

- Change `user_id` from `NOT NULL` to nullable only after a full source audit and isolated regression run.
- Preserve the existing unique index; it continues to prevent one user from owning two student identities.
- Do not add a duplicate email as the primary identity field. Store accountless verified email in the new identity profile below.
- Keep `student_number` unique and `is_deleted` behavior unchanged.
- Audit every `JOIN users` and every call to `profile()` because inner joins will intentionally exclude accountless identities from legacy account-only pages.

**`petitions`**

- Keep `student_id` non-null and unchanged so existing FKs, duplicate protection and downstream services remain canonical.
- Add a small access/source discriminator only if needed for reporting (`legacy_account`/`accountless_portal`), with a safe default for historical rows.
- Reuse `reference_no` as tracking reference; do not introduce a second reference unless required by approved numbering policy.
- Add target-failure declaration version/timestamp/status only through an additive, policy-approved design. Do not overload `declared_grade` as proof.

**`student_otps`**

- Prefer a separate accountless challenge table to avoid changing the legacy enum and verifier behavior. If reuse is later selected, add purpose/scope fields and implement a separate verifier with no `users` join.

**`notifications`**

- Leave the legacy in-app table unchanged because `user_id` is required and its event uniqueness is account-based.
- Use the outbox table below for accountless email/status messages. If staff needs an in-app copy, insert the existing user notification only for staff recipients.

**`audit_logs`**

- Keep nullable `actor_user_id` for system/accountless events.
- Add an optional `student_id`/`petition_id` subject reference only if approved after checking existing audit consumers; otherwise record non-sensitive subject IDs in structured details. Never log OTPs, raw tokens or full sensitive grade evidence.

### 8.2 New additive tables

**`student_identity_profiles`** — one row per canonical student identity requiring portal source/contact metadata.

Suggested fields:

```text
student_id PK/FK students
verified_email
identity_source
source_reference
source_record_hash
status (pending/verified/suspended)
verified_at
verified_by_employee_id nullable
last_checked_at
created_at / updated_at
```

Unique constraints should prevent two active profiles from claiming the same official student number/source reference or verified email where policy requires it. Do not store raw source documents unless retention and privacy are approved.

**`accountless_otp_challenges`** — ephemeral access challenges, separate from legacy account OTP.

Suggested fields:

```text
challenge_id PK
student_id FK
petition_id FK nullable
recipient_email
purpose (apply/track)
otp_hash
attempts
expires_at
consumed_at / revoked_at
request_ip_hash / created_at
```

Use a unique active-challenge strategy in application transactions; do not rely only on a nullable timestamp index.

**`accountless_portal_sessions`** — optional explicit server-side scope/revocation record. If PHP session storage is selected instead, retain equivalent scope/expiry/revocation guarantees and do not store raw session tokens in the database.

Suggested fields:

```text
session_hash PK
student_id FK
petition_id FK nullable
scope
issued_at / last_seen_at / expires_at / revoked_at
ip_hash / user_agent_hash
```

**`accountless_notification_outbox`** — durable email delivery/deduplication without requiring a `users` row.

Suggested fields:

```text
outbox_id PK
student_id FK
petition_id/group_id nullable
recipient_email
notification_type
event_key UNIQUE
payload_json or approved template fields
state (queued/sending/sent/failed/suppressed)
attempt_count / available_at / sent_at / last_error_safe
```

Do not store sensitive grade evidence or full PAOS content in email payloads.

### 8.3 Optional later tables, not required for the identity foundation

The following belong to later phases and should not be mixed into Phase 1A/1B:

- group-wide assessment version/confirmation tables;
- preference/assignment-history records;
- provider checkout/event ledger extensions for accountless ownership;
- accountless member-specific document grants;
- withdrawal/reassessment event history.

Phase 1B should only add the minimum identity/access records and compatibility columns needed to prove secure application ownership.

## 9. Exact affected source files

### Core authentication and access

- [app/bootstrap.php](../app/bootstrap.php:14) — session cookie setup and POST CSRF hook; add no accountless bypass.
- [app/auth.php](../app/auth.php:17) — preserve legacy `current_user()`, `require_role()`, `profile()`, `request_otp()` and `verify_otp()`; add separate accountless service/include rather than changing their contracts.
- [app/student_auth.php](../app/student_auth.php:20) — preserve account login/registration/password reset.
- [app/academic_setup.php](../app/academic_setup.php:9) — extend through a new source adapter only after authoritative data decisions.
- [app/config.php](../app/config.php:19) and [app/system_settings.php](../app/system_settings.php:1) — feature flag/configuration names and safe defaults.
- [app/mail.php](../app/mail.php:1) and [app/notifications.php](../app/notifications.php:1) — reuse transport/template conventions; do not make accountless email depend on `notifications.user_id`.

### Petition and identity ownership

- [app/apply_petition.php](../app/apply_petition.php:1) — legacy account route; accountless route should call shared validation services, not duplicate eligibility logic.
- [app/petitions.php](../app/petitions.php:9) — `petition_submission_blocker()`, `save_petition()`, `student_petitions()` and ownership queries need adapters/compatibility predicates.
- [app/active_petition_subjects.php](../app/active_petition_subjects.php:13) — reuse open subject/catalog/batch functions.
- [app/academic_evidence.php](../app/academic_evidence.php:131) — bind evidence to canonical student/application scope.
- [app/petition_grade_record.php](../app/petition_grade_record.php:608) — reuse OCR; do not use target declaration as OCR proof.
- [app/group_accounting.php](../app/group_accounting.php:150) — update member display queries to tolerate `students.user_id IS NULL` for staff views without weakening staff scope.
- [app/group_payments.php](../app/group_payments.php:60) — add accountless ownership adapter later; no payment implementation in Phase 1A.

### PAOS and downstream ownership

- [app/paos.php](../app/paos.php:397) — final notifications currently join `students` to `users`; add accountless outbox path later.
- [app/paos.php](../app/paos.php:428) — `paos_can_view()` currently uses authenticated user ownership; accountless scoped view must be a separate predicate.
- [app/paos_view.php](../app/paos_view.php:10), [paos_document.php](../paos_document.php:1) — retain role/download guards; add no public reference-only access.

### UI/components to reuse, not modify yet

- [student/student_apply.php](../student/student_apply.php:1), [assets/css/student_apply.css](../assets/css/student_apply.css:1), [assets/js/student_apply.js](../assets/js/student_apply.js:1) — layout, responsive controls and upload progress patterns.
- [student/student_payment.php](../student/student_payment.php:1), [assets/css/student_payment.css](../assets/css/student_payment.css:1) — later payment/status components only.
- [assets/css/student_layout.css](../assets/css/student_layout.css:1), [assets/css/student_dashboard.css](../assets/css/student_dashboard.css:1) — branding and responsive shell.
- [department_head/view_petition.php](../department_head/view_petition.php:1), [assets/css/department_evidence_review.css](../assets/css/department_evidence_review.css:1) — authorized evidence/status presentation.

## 10. Feature flags and schema compatibility

The repository contains source and migrations beyond the historical active schema. Relevant examples include migration 009 for the optional roster, migration 018 for soft delete, 019–034 for academic/group foundations, 035 for Cashier handoff, 041–042 for payment/active subjects, 043–044 for group certification, 045 for isolated mock approvals, 046 for test PayMongo checkout and 047–049 for GCash settings/receipt metadata.

The canonical schema snapshot includes later objects, but project reports document environments where the active database was at an earlier marker and later migrations were intentionally unapplied. The report history also records isolated databases, DML-only grants and provider guards. Therefore Phase 1B must begin with read-only checks of:

- `SELECT DATABASE()` and exact expected database name;
- `schema_versions` rows and `information_schema` columns/indexes/FKs;
- actual application DB grants, with no `CREATE`/`ALTER` assumed;
- `.env`/environment flags by key name only, without printing secrets;
- `APP_ENV`, accountless flag, `PAOS_STUDENT_FULL_DOCUMENT_DISTRIBUTION`, `PAYMONGO_LIVE_PAYMENTS_ENABLED`, `PAYMONGO_MODE`, provider test-database allowlist and mail delivery mode;
- isolated test database/storage/mail availability and test fixtures.

No migration should be selected or run until this matrix is reconciled. The accountless feature flag must default to disabled, and provider/live flags must remain disabled.

## 11. Backward compatibility and migration strategy

### Before migration

1. Take and verify a backup through the approved operational process.
2. Inventory `users`, `students`, active petitions, `student_term_enrollments`, payments, PAOS, evidence and orphan/duplicate candidates using read-only queries.
3. Audit all inner joins from the affected source-file list.
4. Build an isolated clone with synthetic accounts and both legacy/accountless identity fixtures.
5. Prove the current staff authentication and legacy student flow without changing code or data.

### Additive migration sequence after approval

1. Add new identity profile, accountless challenge, scoped session/outbox tables in an isolated schema.
2. Add nullable compatibility metadata/columns only where needed, with defaults preserving all existing rows.
3. Backfill only deterministic mappings from existing `students` and official source records; do not merge ambiguous records.
4. Make `students.user_id` nullable only after the isolated code compatibility suite passes. Existing rows remain unchanged.
5. Enable accountless apply for a synthetic allowlist/isolated test cohort.
6. Validate cross-flow duplicate protection and all downstream read paths.
7. Roll out behind a disabled-by-default feature flag and separate route family.

### Rollback

- Disable accountless routes/flag immediately.
- Revoke accountless sessions and stop new outbox sends.
- Preserve all accountless identity, petition, challenge and audit rows for investigation/forward repair.
- Do not delete new petitions, payments, evidence or PAOS records as rollback cleanup.
- Leave existing user accounts, staff authentication, reports and legacy routes unchanged.
- If a schema defect exists, use a reviewed forward repair or restore only in a disposable environment; production restoration requires separate authorization.

## 12. Security acceptance tests for Phase 1B

### Identity and enumeration

- Unknown, inactive, deleted and valid student numbers produce indistinguishable public responses.
- A valid student number cannot use an arbitrary email to receive OTP.
- Roster email mismatch, duplicate source match and missing enrollment fail closed.
- A canonical student already owning an active legacy petition cannot create a duplicate through accountless apply.
- An existing accountless identity cannot create a second canonical `students` row.

### OTP and session

- OTP is never stored or logged in plaintext.
- Expired, consumed, revoked, wrong-purpose, wrong-student and over-attempt OTPs fail.
- Resend revokes earlier challenges; per-IP/per-student/email throttles work.
- Successful OTP rotates session identity and creates only the intended scope.
- Idle/absolute expiry, explicit Exit, revocation and browser-cookie clearing work.
- A session cannot change student number, petition reference or email and gain another scope.

### Ownership and authorization

- Accountless student A cannot view student B’s application, evidence, fee, payment, receipt, notification, assessment or PAOS.
- Changing a URL ID/reference, POST ID, hidden field or JSON field does not cross the ownership boundary.
- Legacy logged-in students retain current access and cannot use accountless session state to broaden access.
- Staff role/department scope remains unchanged.

### Data integrity and concurrency

- Concurrent duplicate submissions produce one active petition.
- Accountless submission rechecks enrollment, offering, prerequisites and identity after locks.
- Failed transaction leaves no orphan petition/member/access record or private file.
- Outbox event keys deduplicate retries and email failure does not roll back a committed petition.
- Audit events contain actor/source/time/scope without OTPs or sensitive evidence.

### Operational safety

- Accountless flag off means no new portal routes can create records.
- Live payment/provider flags remain disabled and no external payment request is made.
- Target production database selection is rejected by isolated test/provider guards.
- Schema readiness failure fails closed and does not partially submit an application.

## 13. Unresolved technical and institutional decisions

1. Is `official_student_roster` authoritative for identity only, or may it be expanded/declared authoritative for program and term enrollment?
2. What official source supplies names, programs, current term, curriculum/cohort and the verified student email for students without existing `students` rows?
3. May the application create a canonical `students` row with `user_id = NULL`, and who may correct or suspend it?
4. Is an accountless student allowed to have multiple concurrent applications, and may one OTP session show all of them?
5. What is the approved access recovery process when the official email is inaccessible or outdated?
6. What data retention period applies to identity-source snapshots, OTP metadata, session records and email outbox logs?
7. What accountless student notification channel is institutionally approved, and may email-only delivery be relied upon?
8. What exact tracking-reference numbering policy should be used, and may existing `petitions.reference_no` be reused publicly?
9. What policy approves the target-failure declaration and its distinction from official academic verification?
10. What privacy scope applies to accountless students viewing final PAOS documents?

## 14. Phase 1B implementation checklist — pending authorization

Phase 1B should not start until this design is approved and the identity/enrollment decisions above are resolved.

- [ ] Confirm authoritative identity/enrollment/email source and obtain a synthetic fixture.
- [ ] Confirm Option C (`students.user_id` optional) or explicitly approve a different architecture.
- [ ] Produce reviewed additive migration DDL in a disposable database only.
- [ ] Add feature flag defaulting to off and confirm provider/live flags remain off.
- [ ] Implement separate accountless route namespace and scoped access service.
- [ ] Implement source match, enrollment predicate, generic responses and safe failure handling.
- [ ] Implement accountless OTP challenge storage, rate limits, expiry, revocation and audit events.
- [ ] Implement session scope, renewal, expiration and Exit/revocation.
- [ ] Reuse the existing offering/eligibility pipeline through shared service functions.
- [ ] Implement petition insertion using canonical `student_id` and existing active duplicate constraints.
- [ ] Add accountless outbox notification path without changing staff authentication or legacy inbox semantics.
- [ ] Add negative tests for cross-student access, duplicate identity, duplicate active petition and stale sessions.
- [ ] Run legacy student/staff regression tests and accountless synthetic tests in isolation.
- [ ] Review source diff, migration checksum, backup/restore and rollback procedure.
- [ ] Stop before fee confirmation, payment provider integration, Cashier changes or live rollout unless separately authorized.

## 15. Final recommendation for review

Approve the canonical optional-account identity direction only if EVSU confirms that a verified official source can establish current student identity, email and term enrollment. If the current roster remains only student-number/email, initially restrict accountless access to existing canonical students with verified term enrollment, or wait for an enriched authoritative source. Do not create fake login accounts, do not create duplicate student identities, and do not alter staff authentication.

Phase 1B should implement only the identity/access compatibility foundation behind a disabled feature flag. Assessment confirmation, withdrawal/reassessment, payments, Cashier certification, PAOS distribution changes and live provider work remain later phases.
