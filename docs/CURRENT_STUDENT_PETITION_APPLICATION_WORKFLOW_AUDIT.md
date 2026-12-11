# Current Student Petition Application Workflow Audit

> **Superseded workflow direction (2026-12-02):** This audit records the former Apply page and remains historical evidence for active database findings. The approved student flow now uses subject-only selection and in-form preliminary prerequisite evidence. See [the simplified workflow implementation report](./SIMPLIFIED_STUDENT_PETITION_APPLICATION_IMPLEMENTATION_REPORT.md). Its migration, authentication, and acceptance-test limitations still apply.

**Review date:** 2026-12-02 (Asia/Manila)  
**Project:** Smart Petitioned Subject Management System EVSU  
**Scope:** Read-only review of the current Student Apply for Petition workflow, related academic evidence and verification paths, active database schema/state, and selected implementation reports.  
**Final status:** **Partial** — current code and active database were inspected, but an authenticated student browser session was unavailable, so the actual rendered student workflow could not be reviewed end to end.

## 1. Executive summary

The current application is a compact subject-and-term selection form with a required target-subject grade-record upload. It asks the server to extract a record for the selected subject, then rechecks current eligibility. The earlier guided classification/reason steps and in-form prerequisite evidence cards described in historical implementation reports are not present in the current Apply page. A separate subject-record evidence path remains in Student Settings and the authorized Academic Verification workflow.

The active database is `evsu_petition_system`. Its `schema_versions` ledger contains versions 1, 2, 8, 10–13, 15–17, 19–26, 29, 30, and 31. It does not contain 27 or 28. The `petitions.declared_grade` column is currently `NOT NULL`, while the current application deliberately checks that it is nullable before enabling final submission and inserts `NULL`. Thus the final submit button is unavailable against the current database regardless of eligibility.

A second high-priority integrity issue is present in prerequisite configuration: the Migration 029 program-level row for CCNA 223 is marked `VERIFIED_WITH_PREREQUISITES` with a proposal-like source reference, while the Migration 030 identity-level row is `PROPOSED_WITH_PREREQUISITES` and states that authorized confirmation is pending. Current resolver code can prefer the program-level compatibility row when an exact singleton mapping exists. This audit does not determine the correct academic policy or alter either value.

## 2. Evidence labels and method

- **Code-verified:** observed directly in current source files on disk.
- **Database-observed:** observed through read-only queries against the configured active MariaDB database on the review date.
- **Historical:** stated in a past implementation report; not treated as current behavior unless current source/DB independently confirms it.
- **Inferred:** a likely product or usability consequence derived from current code, not a confirmed institutional rule.
- **Untested:** requires a logged-in browser, actual uploaded evidence, or an authorized workflow actor and was not performed.
- **Recommendation:** proposed follow-up for authorized owners; it is not a policy decision or a change made by this audit.

Read-only source review covered `student/student_apply.php`, `assets/js/student_apply.js`, `assets/css/student_apply.css`, `app/apply_petition.php`, `app/petitions.php`, `app/curriculum_management.php`, `app/standalone_subject_prerequisites.php`, `app/petition_grade_record.php`, `app/academic_evidence.php`, `app/student_account_view.php`, `student/student_settings.php`, and `employee/academic_verification.php`, plus the relevant schema and migration ledger. No source code, schema, configuration, or database records were changed. No test suite or mutation-capable action was run.

## 3. Browser and authentication review

- Browser automation: configured Playwright MCP integration.
- Browser engine/version: not reported by the available MCP interface.
- Attempted page: `http://localhost/SMART-PETITION-BACKUP/student/student_apply.php`.
- Result: redirected to `student/student_login.php` (page title: “Student Login | Smart Petitioned Subject Management System”).
- Authentication method: none; no credentials were supplied or guessed, and no browser storage or session data was extracted.
- A logged-in student page, form interactions, responsive viewports, browser console, runtime network requests, OCR response, and successful/blocked submission click were therefore not inspected. No screenshot was captured because the protected page was inaccessible.

This is the primary audit limitation. Earlier isolated Playwright reports used synthetic accounts/databases; those runs are historical evidence, not a substitute for the current live student session.

## 4. Current student entry points

`student/student_dashboard.php` is the student landing/dashboard. The Apply action opens `student/student_apply.php`. The current Apply page includes:

- academic-year selection;
- semester choices tied to available terms;
- a subject search/list tied to the student’s program, enrollment, offerings, and current petition window;
- required “Academic Grade Evidence” upload for the selected target subject;
- “Detected Academic Information” after a successful target record check;
- an eligibility notice; and
- a final submission section shown only after target extraction and a current positive eligibility response.

The page describes the selection as preparing an application and says eligibility is checked again at submission. It has general guidance for individual petitions, eligibility, and target-grade evidence. Current markup does **not** render student classification fields or a petition-reason field. The petition form context handled by `app/apply_petition.php` is `academic_year`, `semester`, `subject`, and `curriculum_subject_id`.

The current markup does not contain the former prerequisite grade evidence cards, prerequisite upload controls, prerequisite refresh link, or associated UI containers. The corresponding Apply-page prerequisite card workflow is absent from the current `assets/js/student_apply.js` and stylesheet. The general eligibility notice remains. Backend prerequisite handlers have been retained.

## 5. Workflow diagram 1 — current Apply flow

```mermaid
flowchart TD
    A[Student opens Dashboard] --> B[Open Apply for Petition]
    B --> C{Authenticated student session?}
    C -- No --> L[Redirect to Student Login]
    C -- Yes --> D[Load active terms and preparation offerings]
    D --> E[Choose academic year and semester]
    E --> F[Select program subject]
    F --> G[Upload target-subject grade record]
    G --> H[POST check_grade_record]
    H --> I{Record readable and matches selected target?}
    I -- No --> J[Show retry/contact guidance; final section stays hidden]
    I -- Yes --> K[Store bound extraction receipt in session]
    K --> M[Recompute server eligibility]
    M --> N{Prerequisite/config/other requirements eligible?}
    N -- No --> O[Show eligibility block; no final submission]
    N -- Yes --> P[Show Final Submission section]
    P --> Q{submission_available schema gate true?}
    Q -- No --> R[Submit remains disabled: declared_grade must be nullable]
    Q -- Yes --> S[Upload same checked file and POST final submission]
    S --> T[Server rechecks current offering, exact identity, eligibility, receipt, duplicate and group state]
    T --> U[Persist petition, group membership, and private petition document]
```

**Code-verified:** final controls require a matching checked file/subject context, `eligible === true`, and `submission_available === true`. Server validation remains authoritative. The active database currently makes the schema gate false.

## 6. Subject list and eligibility decision

With standalone identity schema active, `student_standalone_petition_subjects()` joins a student’s program to exact program subject identities, exact identity offerings, active terms, and verified enrollment rows. It restricts the list to petition-accepting, non-regular offerings within the UTC petition window. The Apply page requests preparation subjects too, so rows with a blocker can be represented as unavailable/preparation entries instead of being treated as submit-eligible.

For each candidate, server eligibility checks:

1. exact subject identity is verified;
2. prerequisite definition is explicitly verified as none or verified with exact saved prerequisite relationships;
3. each exact prerequisite identity is verified and has a verified passing subject record;
4. subject-specific requirements are reviewed and applicable requirements resolved; and
5. special Fourth Year Standing conditions, where applicable, have verified data.

Missing, pending, failed, incomplete, unverified, ambiguous, contradictory, or unresolved prerequisites/requirements block eligibility. Student-supplied OCR is not completion verification. The submission handler recomputes the candidate and eligibility, checks its exact subject/identity/term and session receipt, rejects active duplicates, checks group state and prior Department Head approval, and only then attempts persistence.

Database aggregate observations at review time: 9 active semester rows; all 9 were within their recorded petition windows according to `UTC_TIMESTAMP()`; 56 current-window identity offering rows were petition-accepting and non-regular; 3 distinct student IDs had an enrolled row for a currently open term. These are global counts, not confirmation that any particular student has an eligible subject. No student-level list or PII was included in this report.

## 7. Workflow diagram 2 — prerequisite and academic eligibility

```mermaid
flowchart TD
    A[Candidate target exact identity] --> B{Target identity verified?}
    B -- No --> X[Block: exact identity review required]
    B -- Yes --> C[Resolve prerequisite configuration]
    C --> D{Configuration explicitly verified?}
    D -- No --> Y[Block: prerequisite information unverified/proposed/pending]
    D -- Yes --> E{Verified no prerequisites?}
    E -- Yes --> H[Check other reviewed requirements]
    E -- No --> F[Map each direct prerequisite to exact program identity]
    F --> G{Unique exact mapping and verified identity?}
    G -- No --> Z[Block: mapping/identity review required]
    G -- Yes --> I[Find student subject record]
    I --> J{Verification=verified and completion=passed?}
    J -- Yes --> H
    J -- No --> K[Block: missing, pending, rejected, failed, or incomplete]
    H --> L{All requirements resolved/met?}
    L -- No --> M[Block: unmet academic requirement]
    L -- Yes --> N[Eligible subject; submission still rechecks all conditions]
    K --> O[Optional separate Settings evidence path, if exact subject is offered]
    O --> P[Pending proof and pending subject-record claim]
    P --> Q[Authorized Academic Verification review]
    Q --> R{Explicit outcome}
    R -- Rejected --> K
    R -- Verified failed/incomplete --> K
    R -- Verified passed --> I
```

The Settings route is separate from the Apply form. `academic_evidence_subject_options()` offers unresolved direct prerequisite subject records when the exact identity can be resolved under the current rules. It does not allow students to mark themselves passed. After review, the Apply page must be revisited and the target evidence checked again; there is no prerequisite evidence card or refresh action on the current Apply page.

## 8. Classification, reason, and application data

**Code-verified current behavior:** no classification or petition reason inputs are rendered by the current Apply page or submitted in its current form context. `save_petition()` inserts `reason=NULL` and `declared_grade=NULL`. The existing nullable `petitions.reason` column remains in schema, but is not populated by this current page flow.

**Historical reports:** `ADAPTIVE_PETITION_APPLICATION_IMPLEMENTATION_REPORT.md` and `ADAPTIVE_PETITION_APPLICATION_COMPLETION_REPORT.md` describe a five-step guided flow, classification choices, seven reason categories, and reason-specific evidence. Those descriptions do not match the current source. The current removal and OCR UI cleanup reports describe subsequent page changes; current source confirms prerequisite evidence cards are absent. Historical isolated workflow screenshots/tests cannot establish the live page’s current rendering.

**Finding:** if classification and reason selection are still intended user requirements, they are missing from the current workflow and the data submitted by this page. This audit cannot decide whether the earlier guided fields were intentionally retired or should be restored; that is an owner/product decision.

## 9. Workflow diagram 3 — OCR and evidence channels

```mermaid
flowchart LR
    subgraph Apply[Apply target-grade check]
      A[Student selects target + uploads PDF/JPG/PNG <=5 MB] --> B[Server validates MIME, size, image pixels / PDF pages]
      B --> C[Current config selects Paddle primary]
      C --> D[Local PaddleOCR endpoint]
      D -->|failure and fallback enabled| E[Tesseract fallback]
      C -->|not configured as Paddle| E
      E --> F[Parse rows and match selected target]
      D --> F
      F --> G[Return summarized extraction, confidence/ambiguity, and eligibility]
      G --> H[Session receipt bound to student, subject identity, term, year, and file hash]
      H --> I[Final submit requires same checked file and re-upload]
      I --> J[On successful submit, private petition document is stored; OCR remains preliminary]
    end
    subgraph Settings[Separate Student Settings evidence submission]
      K[Student selects Academic Evidence / subject_record] --> L[Upload official evidence]
      L --> M[Store pending academic_proofs row]
      M --> N[Create pending student_subject_records claim and proof link]
      N --> O[Authorized reviewer decides proof and explicit completion outcome]
    end
```

**Database-observed active configuration:** OCR engine is `paddle`; fallback is enabled; local endpoint and token are configured (secret value not read or reported). The Paddle endpoint is constrained by code to loopback `127.0.0.1:8001/ocr`; Tesseract is the fallback. A historical acceptance report names Paddle PP-OCRv5 Mobile, but the actual running model/service health was not queried in this audit. No uploaded file was processed.

**Code-verified safeguards:** files are validated by MIME and size (maximum 5 MiB); images have a pixel bound; PDFs are limited to three pages. OCR output is reduced to a summary and its confidence is preliminary. The target check stores a session-bound receipt, not an academic completion result. Final submission must send the same checked file again; the persisted petition evidence is stored outside the document root using the configured private upload directory. The separate Settings subject-record path writes a pending proof, pending subject record, and relationship row for later review; its evidence does not self-verify.

**Usability risk (inferred):** because the target-subject grade record is required and successful extraction expects a grade for that selected target, an application for a subject with no target-subject grade record may not be completable through this form. Whether that is wrong depends on the institution’s approved application reasons and evidence policy; no alternative policy is assumed here.

## 10. Academic evidence review and authorization

`student_settings.php`/`app/student_account_view.php` provide a separate Academic Evidence interface while the student is editing settings. It supports `subject_record` among other evidence purposes and permits selecting an exact prerequisite subject when it appears in the server-provided options. The file uses the same PDF/JPG/PNG and 5 MiB validation and private upload storage.

The employee Academic Verification page delegates to `academic_foundation_verifier()` and the configured verifier role allowlist. The allowlist value was not read or reported. For subject-record evidence, review requires pending proof, a consistent linked record, an exact in-program identity, and an explicit outcome of `passed`, `failed`, or `incomplete` when verified; rejection cannot set an outcome. Reviewer remarks are required. The code records a verification history row, updates proof state and linked subject-record state, and writes an audit event. This review is a backend workflow; it was not exercised in the browser, and no reviewer action was taken.

## 11. Workflow diagram 4 — authorized academic evidence review

```mermaid
sequenceDiagram
    actor Student
    participant Settings as Student Settings
    participant DB as Academic evidence tables
    participant Reviewer as Authorized verifier
    participant Eligibility as Apply eligibility service

    Student->>Settings: Select subject_record and exact prerequisite
    Settings->>DB: Insert pending proof + pending linked subject record
    Settings-->>Student: Show submitted/pending status in Settings
    Reviewer->>DB: Load pending item and protected evidence file
    Reviewer->>Reviewer: Inspect source and exact subject association
    Reviewer->>DB: Verify/reject with required remarks
    alt Verified
      Reviewer->>DB: Set explicit passed/failed/incomplete + verifier history
    else Rejected
      Reviewer->>DB: Mark proof and claim rejected; no completion outcome
    end
    Student->>Eligibility: Reopen/recheck target application
    Eligibility->>DB: Recompute exact identities, configuration, records, and requirements
    Eligibility-->>Student: Eligible only if every rule is currently satisfied
```

## 12. Database map and observed schema state

The relevant data path is:

- `students` → registered `programs`;
- `subject_programs` and `subjects` → catalog/program relation;
- `program_subject_identities` → exact program subject code/title/units and identity review state;
- `program_subject_identity_offerings` + `semesters` + `student_term_enrollments` → exact offer, petition window, and enrolled-term context;
- `program_subject_identity_prerequisite_reviews` + `program_subject_identity_prerequisite_edges` → Migration 030 identity-scoped prerequisite review and exact edges;
- `program_subject_prerequisite_reviews` + `program_subject_prerequisite_edges` → Migration 029 program/catalog-scoped compatibility review and edges;
- `program_subject_identity_requirements` → reviewed requirement/applicability mapping;
- `student_subject_records` → exact claimed completion and verification outcome;
- `academic_proofs` + `academic_proof_records` + `academic_proof_verifications` → private proof, linked claim, and reviewer history;
- `petitions` + `petition_groups` + `petition_group_members` → student application, shared petition group, and membership;
- `petition_documents` → submitted private target evidence metadata/OCR state;
- `petition_approvals` and notifications → later review/approval workflow.

The active database has 51 tables. The schema ledger and the live `declared_grade` nullability were read directly. Migration 027, which makes `declared_grade` optional, and Migration 028 do not appear in the installed ledger; versions 029–031 do. `DATABASE_SCHEMA_VERSION=12` in the base schema reconciliation code is not the active additive migration maximum and should not be read as the current ledger version.

## 13. Workflow diagram 5 — current data relationship map

```mermaid
erDiagram
    PROGRAMS ||--o{ PROGRAM_SUBJECT_IDENTITIES : defines
    SUBJECTS ||--o{ PROGRAM_SUBJECT_IDENTITIES : catalog_anchor
    PROGRAM_SUBJECT_IDENTITIES ||--o{ PROGRAM_SUBJECT_IDENTITY_OFFERINGS : offered_as
    SEMESTERS ||--o{ PROGRAM_SUBJECT_IDENTITY_OFFERINGS : term
    STUDENTS ||--o{ STUDENT_TERM_ENROLLMENTS : enrollment
    SEMESTERS ||--o{ STUDENT_TERM_ENROLLMENTS : enrolled_for
    PROGRAM_SUBJECT_IDENTITIES ||--o| PROGRAM_SUBJECT_IDENTITY_PREREQUISITE_REVIEWS : exact_review
    PROGRAM_SUBJECT_IDENTITY_PREREQUISITE_REVIEWS ||--o{ PROGRAM_SUBJECT_IDENTITY_PREREQUISITE_EDGES : has_edges
    PROGRAM_SUBJECT_IDENTITIES ||--o{ PROGRAM_SUBJECT_IDENTITY_PREREQUISITE_EDGES : prerequisite_identity
    STUDENTS ||--o{ STUDENT_SUBJECT_RECORDS : has_claims
    PROGRAM_SUBJECT_IDENTITIES ||--o{ STUDENT_SUBJECT_RECORDS : exact_subject
    STUDENTS ||--o{ ACADEMIC_PROOFS : submits
    ACADEMIC_PROOFS ||--o{ ACADEMIC_PROOF_RECORDS : links
    STUDENT_SUBJECT_RECORDS ||--o{ ACADEMIC_PROOF_RECORDS : supported_by
    ACADEMIC_PROOFS ||--o{ ACADEMIC_PROOF_VERIFICATIONS : review_history
    STUDENTS ||--o{ PETITIONS : applies
    PROGRAM_SUBJECT_IDENTITIES ||--o{ PETITIONS : petition_target
    PETITION_GROUPS ||--o{ PETITIONS : groups
    PETITIONS ||--o{ PETITION_DOCUMENTS : evidence
    PETITION_GROUPS ||--o{ PETITION_GROUP_MEMBERS : membership
    PETITION_GROUPS ||--o{ PETITION_APPROVALS : approval_stages
```

The diagram omits columns and foreign-key optionality that differ between legacy curriculum and standalone identity paths. Migration 029’s program/catalog-level review tables are also parallel to the Migration 030 identity-level structures and therefore are described separately above.

## 14. Live prerequisite configuration finding

Database aggregates: `program_subject_identities` has 78 `UNVERIFIED` and 2 `VERIFIED` rows. Identity-scoped prerequisite reviews contain 24 `UNVERIFIED`, 28 `PENDING_CONFIRMATION`, 26 `PROPOSED_WITH_PREREQUISITES`, 1 `VERIFIED_NO_PREREQUISITES`, and 1 `VERIFIED_WITH_PREREQUISITES`. These counts demonstrate that much of the configured academic catalog remains unverified; they do not describe any individual student.

For CCNA 223, read-only lookup found:

| Storage path | Current status | Source reference / edge |
| --- | --- | --- |
| Migration 029 program-level compatibility row | `VERIFIED_WITH_PREREQUISITES` | CCNA 213; “Save as a proposal for academic reviiew” |
| Migration 030 exact-identity row | `PROPOSED_WITH_PREREQUISITES` | CCNA 213; “Proposed CCNA sequence; pending authorized academic confirmation.” |

The resolver can select Migration 029’s program-level row if the target identity is a unique exact catalog match and Migration 029 schema is ready; in that case its returned review state is used even when a Migration 030 row exists. This makes the difference operational, not merely documentary. The source wording in Migration 029 is proposal-like, but this audit does not reinterpret it as official confirmation. Nor does this report decide whether CCNA 213 is or should be a prerequisite. It is an integrity/configuration discrepancy requiring an authorized academic owner’s resolution before relying on that row for eligibility.

## 15. Financial, enrollment, and final persistence implications

This is a student application audit, not an Accounting/PAOS audit. No assessment, payment, or PAOS generation actions were performed. Existing code creates a petition group/membership and target document only after submission. It checks for an active duplicate and group state; it does not accept an application when the selected exact subject is not currently eligible.

The current active schema blocks the final insert path: `app/apply_petition.php` sets `submission_available` only when `petitions.declared_grade` is nullable; current DB reports `NO`. `assets/js/student_apply.js` leaves the submit button disabled if that flag is false. `app/petitions.php` inserts the current no-grade petition with `declared_grade=NULL`; the nullability precondition prevents that code path from being enabled prematurely. No petition was attempted or created.

## 16. Findings and severity

Severity describes operational impact observed in this application state. It does not assign academic policy.

| ID | Severity | Finding | Evidence / impact | Recommended corrective action |
| --- | --- | --- | --- | --- |
| F-01 | **High / release blocker** | Final petition submission is disabled by the active database schema. | `declared_grade` is `NOT NULL`; the page derives `submission_available=false`, disables submit, and current insert uses `NULL`. No database migration was run. | Have the authorized schema owner review whether grade may be optional. If approved, apply the prepared schema change through normal deployment and validate against a disposable database before production rollout. Keep the existing fail-closed behavior until then. |
| F-02 | **High / academic-data integrity** | Conflicting Migration 029 and 030 prerequisite decisions can be consumed by the active resolver. | For CCNA 223, M029 says verified-with-prerequisites with proposal-like source text, while M030 says proposed/pending confirmation. Resolver prefers qualifying M029 singleton mapping. | An authorized academic owner should resolve the official source/status and approve one authoritative configuration path. Add a migration/data integrity rule or resolver conflict check so inconsistent parallel rows do not silently override one another. Do not infer policy from the current source text. |
| F-03 | **High / potential workflow mismatch** | Target-subject grade evidence is required for every application, with no current classification/reason branch. | Apply form requires target record; final path requires extracted grade. A target not previously taken may have no row to upload. Whether all petitions require this evidence is unconfirmed. | Confirm approved application categories and evidence requirements with academic owners. Then update acceptance criteria and implementation accordingly; do not assume failed-subject-only or other reason policy. |
| F-04 | **Medium / workflow gap** | Current Apply page has no classification or reason entry even though earlier reports document both. | Current markup/request fields omit them; persistence sends `reason=NULL`. Historical adaptive implementation report describes them. | Product/academic owner should decide whether those fields were intentionally withdrawn. If still required, restore them with validated values and define persistence/reporting semantics before implementation. |
| F-05 | **Medium / recovery gap** | OCR failure offers no in-form manual transcription/review path. | Server returns a generic `manual_review_required` extraction response, but the current page has no manual data entry or prerequisite upload controls; successful target check is needed to proceed. | Define an authorized fallback for unreadable evidence that preserves reviewer-only verification and does not allow OCR or student-entered grades to establish credit. |
| F-06 | **Medium / catalog readiness** | Most exact subject identities and prerequisite definitions are not verified in the active data. | DB aggregate counts show 78 of 80 exact identity rows unverified; 78 of 80 identity prerequisite review rows are unverified/proposed/pending (including statuses above). | Continue source-backed academic identity and prerequisite review through authorized workflows before relying on those offerings. Review coverage by program/term without weakening fail-closed eligibility. |
| F-07 | **Unrated / visual validation outstanding** | Current live rendering, responsive behavior, console/network health, OCR service response, and post-review refresh behavior were not validated. | Playwright landed on Student Login; no authenticated student session was available. | Repeat browser review with an authorized student and verifier session after F-01/F-02 are addressed or against a safe isolated fixture. Capture sanitized screenshots and browser/network evidence. |

## 17. Current workflow versus review recommendations

| Area | Current behavior | Recommended decision/check |
| --- | --- | --- |
| Student setup | Year, term, subject, required target-grade file | Confirm whether target-grade evidence is required for every approved application category. |
| Reasons/classification | Not collected by current page; `reason` remains null | Decide whether historical guided fields remain part of approved requirements. |
| Prerequisite evidence | No in-form cards; a separate Settings evidence path remains | Decide whether Settings is the intended student route; provide clear return/recheck guidance if retained. |
| OCR | Paddle primary by current environment configuration, Tesseract fallback; preliminary extraction only | Validate service health and a safe current synthetic run separately; retain authorized manual evidence review. |
| Eligibility | Server recomputes exact identity, offering, prerequisites, enrollment, requirements, duplicates/group state | Resolve parallel M029/M030 conflicts and continue official catalog review. |
| Final persistence | UI/server schema gate expects nullable `declared_grade`; active DB is NOT NULL | Only an authorized migration can enable this path; no bypass is appropriate. |
| Browser evidence | Protected route redirects without a student session | Repeat using authorized accounts at desktop/mobile sizes; record only sanitized evidence. |

## 18. Historical project and knowledge-base reports reviewed

The following project reports were consulted to establish prior expectations and to distinguish older isolated evidence from current behavior:

- `docs/ADAPTIVE_PETITION_APPLICATION_IMPLEMENTATION_REPORT.md`
- `docs/ADAPTIVE_PETITION_APPLICATION_COMPLETION_REPORT.md`
- `docs/DYNAMIC_PREREQUISITE_EVIDENCE_UPLOAD_IMPLEMENTATION_REPORT.md`
- `docs/STUDENT_APPLICATION_LAYOUT_AND_FINAL_SUBMISSION_UX_FIX_REPORT.md`
- `docs/PADDLEOCR_FINAL_ACCEPTANCE_AND_ACTIVATION_REPORT.md`
- `docs/STUDENT_OCR_RESULT_UI_CLEANUP_REPORT.md`
- `docs/STUDENT_OCR_MANUAL_REVIEW_UI_REMOVAL_REPORT.md`
- `docs/PREREQUISITE_CONFIRMATION_WORKFLOW_FIX_REPORT.md`
- `docs/STUDENT_PREREQUISITE_EVIDENCE_UI_CLEANUP_REPORT.md`
- `docs/STUDENT_PREREQUISITE_GRADE_EVIDENCE_REMOVAL_REPORT.md`
- selected prerequisite integration/Phase 5 reports and the Migration 024, 027, 029, 030, and 031 materials.

Matching copies for the major adaptive, completion, dynamic prerequisite, layout, Phase 5.5, and PaddleOCR reports were found in `/home/kean/Documents/EVSU_Knowledge/04 - Development/` and had matching content hashes at review time. Historical reports state that isolated synthetic Playwright and/or test workflows were used, but also record production blockers. Those results were not repeated here. The current source and active DB state control this report’s findings.

## 19. Screenshots and evidence artifacts

No screenshot was captured. The student-only route redirected to login, and there was no authenticated student session that could safely expose the real form. No real student names, IDs, grades, uploaded files, credentials, tokens, or session values are included in this report.

Playwright evidence: navigation result showing `student/student_apply.php` redirected to `student/student_login.php`. The MCP snapshot was kept in the tool’s output area; it is not represented as a screenshot or saved as an audit artifact.

## 20. Production readiness and limitations

**Current student petition submission is not ready for live use** because the active schema gate disables final submission. The conflicting prerequisite review rows also need an authorized source-backed resolution before depending on the affected configuration. The UI and catalog readiness cannot be fully judged without an authenticated student browser session. Historical isolated reports provide useful implementation context, but not current live acceptance evidence.

This review did not inspect any student’s profile or evidence, did not submit or review evidence, did not approve or publish a petition, did not record a payment, did not run OCR, and did not query authentication secrets. No code, database, schema, migration, or application configuration was changed. The only deliverables are this report, its identical knowledge-base copy, and the detached checksum manifest.

## 21. Final status

**PARTIAL.** Current code and active database were inspected, and the central submission/schema and prerequisite-data discrepancies are documented. The authenticated student browser workflow, current visual layout, runtime console/network behavior, real OCR service response, and submission after authorized schema migration remain unverified. Do not treat prior synthetic screenshots or runs as proof that the current live Apply page is complete or production-ready.
