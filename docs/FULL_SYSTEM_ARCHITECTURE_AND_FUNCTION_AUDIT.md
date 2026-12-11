# Full System Architecture and Function Audit

Date: 2026-12-04 (Asia/Manila)  
Scope: read-only source inspection, local runtime checks, and safe test execution. No application logic, production data, migration, account, notification, or PAOS record was changed.

## Executive finding

The current codebase is a PHP/MariaDB petition portal with centralized bootstrap/authentication, role-specific PHP entry points, shared petition/accounting/PAOS services, and server-side approval guards. The implemented official approval sequence is Department Head → Accounting → Campus Director → VPAA → University President. Cashier is not an application role, PayMongo/GCash is not implemented, and there is no Group Payment Certification entity or mock payment provider.

The working tree is not clean: 88 tracked files are modified and 257 paths are untracked before this audit. Those changes were treated as pre-existing user work and preserved. The local HTTP server and MariaDB were stopped; an attempted `/opt/lampp/lampp start` returned “You need to be root”, so live database and authenticated browser findings are explicitly blocked rather than inferred.

## Evidence and method

- Runtime: PHP 8.3.37, MariaDB client 10.11.19, Node 24.22.3, npm 11.19.1, legacy PHPUnit installed but incompatible with PHP 8.3.
- Configuration resolves to `APP_ENV=local`, `APP_URL=http://localhost/SMART-PETITION-BACKUP`, and database `evsu_petition_system`; secrets were not printed.
- PHP syntax lint was run against the application role directories: 113 files, all reported no syntax errors.
- JavaScript syntax checks completed with no output/errors.
- The pure formula/PDF regression [test_paos_financial_computation.php](../tests/test_paos_financial_computation.php) passed.
- Historical isolated test reports were consulted but are labeled historical evidence, not fresh live execution: [PAOS final regression](./PAOS_FINAL_REGRESSION_AND_DEPLOYMENT_READINESS.md) and [Accounting computation report](./ACCOUNTING_SUBJECT_TYPE_AND_FINANCIAL_COMPUTATION_REPORT.md).
- The live database was not queried in this run because MariaDB was unavailable. The canonical schema and historical dump were inspected read-only.

## System architecture

```mermaid
flowchart LR
  Browser[Student / employee browser] --> Routes[PHP entry points]
  Routes --> Bootstrap[app/bootstrap.php]
  Bootstrap --> Auth[app/auth.php]
  Auth --> DB[(MariaDB)]
  Routes --> Petition[app/petitions.php]
  Routes --> Accounting[app/group_accounting.php]
  Routes --> PAOS[app/paos.php]
  PAOS --> PDF[app/paos_pdf.php + TCPDF]
  Routes --> Notifications[app/notifications.php]
  Notifications --> Sink[DB notification inbox]
  Petition --> Uploads[Private UPLOAD_DIR]
  Accounting --> Fees[Assessments + manual OR payments]
  DB --> Audit[audit_logs]
```

The application uses server-rendered PHP pages and forms, with JavaScript for navigation, previews, notification actions, and petition upload/OCR interactions. `app/bootstrap.php` loads configuration, starts strict cookie sessions for HTTP requests, installs CSRF checks for POST requests, and includes authentication. `app/page.php` applies the page role guard and loads the user profile and notifications.

## Module inventory

| Module | File path | Functions / responsibilities | Database dependencies | Current status | Known issues or limits |
|---|---|---|---|---|---|
| Configuration/bootstrap | [app/config.php](../app/config.php:1), [app/bootstrap.php](../app/bootstrap.php:1) | dotenv loading, URL helpers, PDO, CSRF, session headers | all application tables; `system_settings` indirectly | Implemented | Live DB not available for runtime validation |
| Authentication | [app/auth.php](../app/auth.php:3), [app/student_auth.php](../app/student_auth.php:20) | employee/student login, OTP, rate limiting, session rotation, role checks | `users`, `employees`, `students`, `student_otps`, `auth_rate_limits`, `audit_logs` | Implemented in source | Employee role enum has no cashier; OTP delivery requires a test sink |
| Petition submission | [app/petitions.php](../app/petitions.php:9), [app/apply_petition.php](../app/apply_petition.php:1) | offering lookup, eligibility, uploads, prerequisite evidence, group/member creation | subjects, offerings, semesters, petitions, groups, members, documents, academic tables | Implemented, source-level | Full browser submission and DB write path blocked |
| Department Head review | [app/petitions.php](../app/petitions.php:427), [app/group_accounting.php](../app/group_accounting.php:117) | document verification, instructor assignment, first approval | documents, groups, approvals, faculty/profile, audit | Implemented | Rate mutation remains Accounting-owned |
| Accounting assessment | [app/group_accounting.php](../app/group_accounting.php:184), [accounting/accounting_assessments.php](../accounting/accounting_assessments.php:1) | exact calculation, draft save, publish, per-student allocation | group assessments, fee assessments, group members, instructor tables | Implemented | No separate Cashier handoff |
| Manual payment verification | [app/group_accounting.php](../app/group_accounting.php:323), [accounting/process_payment.php](../accounting/process_payment.php:1) | record manual official receipt and audit event | payments, fee assessments, audit logs | Implemented as manual OR | No provider abstraction/webhook/reconciliation |
| Official approval chain | [app/petitions.php](../app/petitions.php:313), [workflow.php](../workflow.php:1) | sequential five-stage decisions, role/scope checks, duplicate prevention | approvals, groups, audit | Implemented in source | No Cashier stage by design |
| PAOS registry/versioning | [app/paos.php](../app/paos.php:14), [paos_documents.php](../paos_documents.php:1) | stage snapshots, immutable files, hashes, access checks, retry | PAOS registry/version tables, approvals, assessments | Implemented in source | No distinct `Ready for Signature` state |
| PAOS PDF | [app/paos_pdf.php](../app/paos_pdf.php:6) | EVSU-ACA-F-012 fields, financial text, signatories | PAOS snapshots/private files | Pure PDF path passed | HTTP/storage test blocked |
| Notifications | [app/notifications.php](../app/notifications.php:3), [app/mail.php](../app/mail.php:6) | DB inbox/read state, OTP email | notifications, SMTP | Partial | Payment/GPC events absent; no email sent |
| Super Admin | [superadmin/admin.php](../superadmin/admin.php:1), [superadmin/admin_user_management.php](../superadmin/admin_user_management.php:1) | users/configuration/academic maintenance, logs | administrative and academic tables | Implemented | No instructor-rate authority function found |
| Faculty | [faculty/faculty_dashboard.php](../faculty/faculty_dashboard.php:1) | basic authenticated instructor dashboard | users, employees, faculty profiles | Minimal | No petition approval or assessment action |

## Application entry points and call graph

1. Student pages call `app/bootstrap.php` → `app/page.php` → `require_role('student')`; petition pages then call `student_petitions()`/`student_assessments()`.
2. Employee pages set `$pageRole` and call `app/page.php`; `require_role()` compares the session role against the page role and rejects direct access with HTTP 403.
3. Student submission enters [save_petition()](../app/petitions.php:40), validating offering, enrollment/eligibility, evidence, uploads, and then persisting group, petition, member, and document relationships in a transaction.
4. Department Head calls [assign_group_instructor()](../app/group_accounting.php:117), then [process_group_approval()](../app/petitions.php:462) for sequence 1.
5. Accounting calls [save_group_assessment()](../app/group_accounting.php:212) and [publish_group_assessment()](../app/group_accounting.php:242). Publication inserts issued `fee_assessments`, marks the group assessment issued, and triggers PAOS stage 2 preview generation.
6. Manual payment verification calls [record_assessment_payment()](../app/group_accounting.php:323), inserting `provider='manual_or'`; it does not create an approval row.
7. Approval pages call `process_group_approval()` with the expected role/sequence. The service rejects out-of-order, duplicate, wrong-employee, and unpaid transitions before inserting the approval row.
8. PAOS uses [paos_after_decision()](../app/paos.php:451) and [paos_generate_stage()](../app/paos.php:264) to create a file-backed version snapshot and hash. Student access uses [paos_student_final_document()](../app/paos.php:422).

## Roles and permission matrix

The canonical schema/source define eight roles: `student`, `department_head`, `faculty`, `superadmin`, `accounting`, `campus_director`, `vpaa`, and `university_president`. `cashier` is absent from the enum and dashboard map.

| Role | Current permitted actions | Current restrictions / observations |
|---|---|---|
| Student | submit petition, view own petitions/assessment, access own allowed PAOS | no cross-student payment details; no online checkout |
| Department Head | verify evidence, assign instructor, approve/reject scoped groups | cannot calculate/publish assessment or record payment |
| Accounting | manage rates, calculate/save/publish, record manual OR, sequence-2 approval | rate authority conflicts with target; owns payment verification |
| Campus Director | sequence-3 approval within campus scope | no mock automation |
| VPAA | sequence-4 approval | no mock automation |
| University President | sequence-5 approval/finalization | no mock automation |
| Super Admin | user/configuration/academic administration, monitoring, cancellation, PAOS management visibility | not in approval chain; no rate-management implementation found |
| Faculty | minimal dashboard | not an approval stakeholder |
| Cashier | none | NOT IMPLEMENTED; requires enum, dashboard, provisioning, authorization, audit, navigation, and tests |

## Current approval chain

```mermaid
sequenceDiagram
  participant S as Student
  participant D as Department Head
  participant A as Accounting
  participant CD as Campus Director
  participant V as VPAA
  participant P as President
  S->>D: Submit petition group
  D->>D: Verify evidence + assign instructor
  D->>A: Approve sequence 1
  A->>A: Calculate/publish + record manual payments
  A->>CD: Approve sequence 2 after full payment
  CD->>V: Approve sequence 3
  V->>P: Approve sequence 4
  P-->>S: Final PAOS only if distribution policy allows
```

Static demo markup in [superadmin/admin_workflow.php](../superadmin/admin_workflow.php:137) shows Faculty, Cashier, and Registrar steps, but it is not the authoritative approval service; the enum and `PETITION_WORKFLOW` omit those steps.

## Database architecture

The canonical schema is InnoDB MariaDB with foreign keys, checks, unique keys, `DECIMAL(12,2)` money, and `schema_versions`.

```mermaid
erDiagram
  USERS ||--o| STUDENTS : has
  USERS ||--o| EMPLOYEES : has
  EMPLOYEES ||--o| FACULTY_PROFILES : has
  SUBJECTS ||--o{ PETITION_GROUPS : identifies
  SEMESTERS ||--o{ PETITION_GROUPS : schedules
  PETITION_GROUPS ||--o{ PETITIONS : contains
  PETITION_GROUPS ||--o{ PETITION_GROUP_MEMBERS : has
  PETITIONS ||--o{ PETITION_DOCUMENTS : receives
  PETITION_GROUPS ||--o{ PETITION_APPROVALS : records
  PETITION_GROUPS ||--o| GROUP_ASSESSMENTS : has
  GROUP_ASSESSMENTS ||--o{ FEE_ASSESSMENTS : allocates
  PETITIONS ||--o{ FEE_ASSESSMENTS : owes
  FEE_ASSESSMENTS ||--o{ PAYMENTS : receives
  PETITION_GROUPS ||--o| PAOS_DOCUMENTS : registers
  PAOS_DOCUMENTS ||--o{ PAOS_DOCUMENT_VERSIONS : versions
  USERS ||--o{ NOTIFICATIONS : receives
  USERS ||--o{ AUDIT_LOGS : acts
```

Key findings from the canonical schema:

- `petition_groups.reference_no` is unique and separate from numeric `group_id`; the target can add/standardize a human-readable PET reference without replacing the primary key.
- `petitions.reference_no` is separately unique and must not be reused as a payment, GPC, or PAOS control reference.
- `fee_assessments` supports per-petition revisions and one current issued row; `group_assessments` is one row per group.
- `payments` has unique idempotency keys and provider/provider-transaction uniqueness, but no webhook-event ledger, reconciliation state, refund service, or provider-to-user binding.
- `petition_approvals` has unique `(group_id, sequence_no)` and only the five official roles.
- `paos_document_versions` stores JSON snapshots, file metadata, and SHA-256 hashes with unique approval/version links.
- No canonical tables named `cashier`, `payment_transactions`, `group_payment_certifications`, `payment_webhook_events`, or `payment_reconciliation` were found.

The historical `.runtime/evsu_before_group_repair_20261122_2330.sql` contains only schema versions 1 and 2 and is not current-live proof. Existing project reports document later active versions, but the current DB was unreachable; no fresh version claim is made.

## Security findings

Positive controls visible in source include server-side role checks, strict sessions, session rotation/auth-version invalidation, CSRF checks, PDO prepared statements, private upload paths with hashes, transaction-wrapped approval/assessment actions, PAOS path/hash verification, and `.htaccess` restrictions for private paths/extensions.

Target-workflow gaps are Cashier authorization, provider event authenticity/idempotency/reconciliation, refund semantics, test notification sinks, and a distinct release status. Generic `audit()` writes to the DB and could not be runtime-tested while MariaDB was stopped.

## Known limitations

1. No fresh MariaDB schema query, row count, foreign-key check, or production fingerprint was possible.
2. No authenticated browser test or screenshot was captured in this run.
3. Prior isolated reports are historical evidence, not current-run acceptance.
4. Installed PHPUnit is legacy and incompatible with PHP 8.3.
5. Cashier, provider, mock-payment, GPC, and automated VPAA/President features remain unimplemented.

## Audit conclusion

The petition, assessment, approval, and PAOS components are reusable and have meaningful server-side controls. The safest next phase is additive: preserve numeric IDs and five-stage roles, introduce a Cashier financial boundary and provider ledger, move rate authority to Super Admin through a compatibility migration, then add isolated mock payment/approval tests before any production deployment.
