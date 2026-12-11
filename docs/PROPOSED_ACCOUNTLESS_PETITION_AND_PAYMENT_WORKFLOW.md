# Proposed Accountless Petition and Payment Workflow

**Project:** Smart Petitioned Subject Management System EVSU – Ormoc Campus  
**Date:** December 11, 2026  
**Document status:** Proposed redesign — agreed direction from discussion; not yet implemented or university-policy approved.  
**Purpose:** Provide a shared functional and UI reference for the project team and Codex agents. This document describes what the revised system should do, not what the current code already does.

## 1. Executive summary

Redesign student access so students can apply for, track, confirm, pay for, and download documents for a petition without creating a student account or using a password. Retain secure temporary access through an application reference and email OTP. Staff continue to use authenticated role-based accounts.

The system prepares the prerequisite OCR results, student information, petition group summary, and instructor preference tally automatically. The Department Head primarily views the summary, assigns the final instructor, and approves the group. Accounting computes and publishes a proposed assessment. Every active petitioner must explicitly accept the same current assessment before payment opens. If a member withdraws before payment, the system notifies the remaining members, Accounting reviews and publishes a revised assessment, and the remaining students confirm again. After all required payments are verified, the Cashier certifies the group, Accounting approves the financial assessment, and the existing institutional approval and PAOS process continues.

**Core principle: Confirm Before Pay.** Do not collect payments while the group membership or assessment is still unsettled.

## 2. Scope and design decisions

| Component | Proposed behavior |
| --- | --- |
| Student account | No registration, username, password, password reset, or profile management required for the new student flow. |
| Student identity | Match official enrollment records and verify access to an authorized student email or another university-approved identity method. A typed student ID or a newly entered email alone is not proof of identity. |
| Student access | Application tracking reference plus email OTP; temporary authenticated session scoped to the verified student's application(s). |
| Failed target subject evidence | Remove the mandatory upload and OCR for the target failed subject. Record a student declaration instead; do not label the failure as academically verified unless supported by an official source. |
| Prerequisite evidence | Retain existing OCR-based prerequisite grade validation for applicable subjects; no upload if no prerequisites are configured. |
| Subject availability | Retain Super Admin's authoritative OPEN/CLOSED subject availability. |
| Instructor preference | Students see qualified candidate instructors when selecting a subject and may suggest one or select no preference. |
| Final instructor | Department Head retains final authority and can accept or override the preference tally. |
| Grouping | Use the exact subject/offering/program/term and applicable batch identity; do not split groups by instructor preference or merge different subject titles sharing a code. |
| Fee confirmation | Notify students of the proposed fee and breakdown; require explicit confirmation or withdrawal. |
| Fee reassessment | Membership or material assessment changes invalidate old confirmations and require a new version and reconfirmation. |
| Payments | PayMongo with GCash as the intended payment channel; secure server-side verification. |
| Cashier | Monitor and reconcile payments; certify group payments, not a petition approver or PAOS signatory. |
| PAOS | Retain existing generation, versioning, approval routing, and final secure download; adapt to the new membership and payment milestones. |

Do not assume existing student rows, user accounts, foreign keys, or payment history can safely be deleted. Accountless access is a change in authentication and application design, not permission to erase historical records.

## 3. End-to-end workflow

```mermaid
flowchart TD
    A([Start]) --> B[Open Student Petition Portal]
    B --> C[Enter and verify student information]
    C --> D[Select an open petition subject]
    D --> E[View candidate instructors and suggest one or no preference]
    E --> F{Prerequisites configured?}
    F -->|Yes| G[Upload prerequisite evidence only]
    G --> H[OCR and prerequisite validation]
    H --> I{All prerequisites passed?}
    I -->|Yes| J[Review declaration and submit]
    I -->|Unclear or missing| K[Correct evidence or authorized review]
    K --> H
    I -->|Confirmed failed| X[Not eligible]
    F -->|No| J
    J --> L[Issue tracking reference and group application]
    L --> M[Prepare student summary and instructor preference tally]
    M --> N[Department Head views summary]
    N --> O[Assign final instructor and approve group]
    O --> P[Accounting computes and publishes proposed assessment]
    P --> Q[Email each active student assessment and confirmation link]
    Q --> R{Student decision}
    R -->|Confirm| S[Record acceptance for current assessment version]
    R -->|Do not continue| T[Record withdrawal and notify group]
    R -->|No response| U[Reminder and deadline review]
    U --> R
    T --> V{Group remains viable?}
    V -->|Yes| W[Accounting reviews revised fee and membership]
    W --> P
    V -->|No| Y[Authorized group review or cancellation]
    S --> Z{All active students confirmed current version?}
    Z -->|No| Q
    Z -->|Yes| AA[Finalize and lock assessment]
    AA --> AB[Enable individual GCash payments via PayMongo]
    AB --> AC[Verify transactions and record receipts]
    AC --> AD{All active members fully paid?}
    AD -->|No| AE[Monitor outstanding balances and deadlines]
    AE --> AC
    AD -->|Yes| AF[Cashier certifies group payments]
    AF --> AG[Accounting approves financial assessment]
    AG --> AH[Campus Director approval]
    AH --> AI[VPAA approval]
    AI --> AJ[University President approval]
    AJ --> AK[Final PAOS available for secure download]
    AK --> AL[Collect required wet signatures]
    AL --> AM([End])
```

VPAA and University President mock approvals, if currently used, are for testing only; do not introduce mock approvals into production. The existing institutional approval order is retained. The diagram is logical; reminders must be rate-limited and are not sent continuously as the arrows might imply.

## 4. Student application and eligibility

### 4.1 Landing page

Two main entry points:
- **Apply for Petition** — begin a new application without creating an account.
- **Track Petition & Pay** — access a submitted application, confirm fees, pay, or download documents.

### 4.2 Application form

Use a simple, responsive, single-page form consistent with the existing EVSU design. Collect only necessary student information (student ID, name, program, year level, relevant AY/semester, email) and match it against authoritative enrollment information. Prefer prefilled verified details where available. Verify identity before allowing sensitive access or submission.

Display only subjects currently open and applicable to the student's program/term. When a subject is selected, show its code, title, units where relevant, prerequisite list, and eligible instructor candidates. Allow an optional single preferred instructor per petition, or **No preference**. Show the notice: “Your preferred instructor is a suggestion only. The Department Head will determine the final instructor assignment.”

If prerequisites exist, require only the corresponding prerequisite grade evidence and retain the OCR validation flow. Validate each exact prerequisite subject and passing grade (current configured rule: 1.0–3.0). Unclear OCR, missing records, or identity mismatch must not be treated as passing; provide correction or an authorized exception review. A confirmed failed prerequisite prevents an eligible submission. If there are no prerequisites, skip evidence upload entirely.

Do not require a screenshot, PDF, DOCX, or OCR proof of the failed target subject. Instead, present a declaration before submission:

> I certify that I have failed the subject I am applying to petition and that the information I have provided is accurate. I understand that my application is subject to university policies and academic eligibility requirements.

The declaration is proposed wording, not an approved legal form. Record its accepted version and timestamp. It is a self-declaration, not official verification of the failed grade. If official verification is required, use authorized academic records or a designated academic-record reviewer, preferably with automated matching, rather than burdening the Department Head with routine manual checks. Do not report a student as fully academically verified based on the declaration alone.

Prevent duplicate active applications for the same student and exact petition subject/offering/term, regardless of whether the application originated from an existing account or the new accountless flow. Recheck subject availability and eligibility on the server before submission.

### 4.3 Successful submission

Generate an individual tracking reference (example: EVSU-PET-2026-000125; use the actual existing numbering policy where applicable). Display a submission acknowledgment and send the reference to the verified student email. Join the correct petition group and mark the application pending Department Head approval. Keep an application record independent of password-based account login.

## 5. Department Head workflow

The Department Head's normal workflow should be limited to:

**View Details → Assign Instructor → Approve Petition Group.**

Prepare the group summary automatically. It includes subject code/title, program, term, group reference, number of applicants, prerequisite passed / not applicable / for review counts, student identities and enrollment status, individual prerequisite results, target-failure declaration or verified-record status, and instructor preferences. Flag exceptions clearly instead of hiding them.

Provide an instructor preference tally and highlight the most preferred qualified candidate. A tie should be shown as a tie, not resolved arbitrarily. The Department Head can choose another qualified and available instructor; record the final assignment and, when overriding, a brief reason. Consider teaching qualifications, department, availability, and workload. Instructor preference is advisory and does not reserve a seat or guarantee an assignment.

Only approve members meeting the institution's configured eligibility rules. Unresolved exceptions must be handled by authorized staff before they can be counted as eligible. Keep the final approval and instructor assignment audit trail. Proceed to Accounting after group approval. Re-review group viability only when a material exception requires it (e.g., below the approved minimum group size, assignment no longer valid, or cancellation).

## 6. Accounting assessment and Confirm Before Pay

### 6.1 Proposed assessment

Accounting computes the group cost using the existing approved fee computation rules, the final instructor, the applicable subject units/contact hours, rate, weeks, lecture/laboratory factors, and eligible membership. Verify the existing authoritative formula and do not infer or change it from sample amounts. Publish a **proposed**, versioned assessment; do not enable payment yet.

Each student receives an individual email showing:
- Subject and group reference, assigned instructor, and number of active eligible petitioners.
- Total group fee, readable calculation/fee breakdown, and the individual share payable.
- Assessment version, confirmation deadline, and secure link to review the assessment.
- The choices **Confirm Participation** and **Do Not Continue** on the verified portal.

The initial assessment is not a receipt. A receipt is available only after a verified successful payment (and official receipt issuance must follow the university's accounting rules).

### 6.2 Student decision

Require explicit confirmation through the secure portal; simply opening an email must never confirm or withdraw an application. Show the amount and assessment version at the point of confirmation. Use a deliberate final submit action.

Proposed confirmation wording: “I confirm that I wish to continue with this petition and accept the individual assessment of PHP [amount] for Assessment Version [version], subject to the applicable university policies.”

Proposed withdrawal wording: “I do not wish to continue with this petition. I understand that my withdrawal may affect the fees of the remaining petitioners.”

Record the student/application identity, decision, amount, assessment version, policy/declaration version, and timestamp. Store the evidence of acceptance securely. This is a documented electronic acceptance; its legal effect, any binding payment obligation, and required notices must be approved by EVSU before use. It does not authorize an automatic charge. Withdrawal reason may be optional before payment; no public disclosure of personal reasons.

### 6.3 Withdrawal before payment

1. A verified student selects Do Not Continue and confirms the action. Record the withdrawal; do not delete the application or its history.
2. Close/supersede the current confirmation round and keep payment locked.
3. Notify the remaining active students that a member or members have withdrawn and that the group fee will be reviewed. Do not identify the withdrawn students or reveal their grades or reasons to peers.
4. Check the minimum group requirements and any impact on instructor assignment or group viability. Route exceptions to the authorized staff member; do not invent a minimum count.
5. Accounting recomputes/reviews and publishes a new proposed assessment version based on the remaining approved eligible members.
6. Notify all remaining members of the previous and revised individual fees and new deadline.
7. Require every remaining active member, including those who already confirmed an older version, to accept the new current version. Repeat if another student withdraws.

### 6.4 Illustrative reassessment (fixed group cost)

| Item | Assessment V1 | Assessment V2 |
| --- | ---: | ---: |
| Total group cost | PHP 12,500.00 | PHP 12,500.00 |
| Eligible active petitioners | 10 | 8 |
| Individual share | PHP 1,250.00 | PHP 1,562.50 |
| Increase per remaining student | — | PHP 312.50 |
| Withdrawn members | 0 | 2 |

These are illustrative UI/test data, not actual EVSU rates. Actual reassessment must use approved computation rules. Allocate centavo rounding deterministically so individual shares sum exactly to the group total.

### 6.5 Confirmation deadline and payment lock

Have separate confirmation and payment deadlines configurable under approved policy. Send reasonable reminders to unconfirmed students. No response is not consent; after the deadline, flag for authorized withdrawal/extension review. Do not leave the group indefinitely locked or silently remove a paid student.

Only finalize the assessment when all active eligible students have explicitly confirmed the same current version and no unresolved membership/assessment change exists. Perform this validation atomically on the server. Accounting finalizes/locks the assessment, and the system enables the individual payment action. Any material fee, membership, or instructor change before payment requires a revised version and reconfirmation, even if some students had already accepted the old amount. Do not allow late joins to bypass confirmation; route them through an approved reopening or separate group process.

## 7. Accountless student payment

### 7.1 Access and individual checkout

The student opens Track Petition & Pay, provides the tracking reference, and receives an OTP through the verified application email. On successful verification, the server creates a short-lived application-scoped session. No persistent password-based account is required.

When the assessment is locked and the student has accepted the current version, display Pay with GCash (PayMongo). The server creates a checkout associated with the exact individual application/member and locked assessment version. Do not trust the amount or payment status from browser inputs. Use unique transaction references and idempotency/duplicate prevention. Display pending status while a transaction is awaiting verified results; do not create another payable checkout while the earlier one is unresolved without checking the provider state.

Verify payment events server-side using the provider's supported signature validation, transaction identity, currency, amount, assessment association, and event idempotency. A browser redirect, screenshot, or student claim is not proof of payment. Reconcile missed or delayed events through authorized provider queries/reconciliation. Store verified transactions and issue payment acknowledgment/receipt with the proper reference. Do not expose other members' payment records; only aggregate group progress is visible to a student.

### 7.2 Cashier certification and approvals

Cashier monitors verified payments, resolves reconciliation exceptions, and certifies the group only when each current eligible active member has fully paid the required assessment and the group ledger reconciles. Accounting then approves financials; the Campus Director, VPAA, and University President approvals follow in order. Keep Cashier outside the petition approval chain and PAOS signatories.

### 7.3 Late withdrawal and nonpayment

The fee confirmation stage reduces but cannot eliminate backouts. After payment opens, do not automatically remove students, change fees, charge remaining members, or issue refunds. Hold new payment activity if needed and route the case to authorized Accounting/Cashier review. Reconcile any in-flight checkout/webhook, preserve settled transactions, and determine group viability and approved refund/adjustment rules. If an authorized revised assessment is needed, preserve existing credits, obtain renewed student acceptance, and collect only valid outstanding balances or process approved refunds. Cancel or expire superseded checkout attempts when supported; still reconcile late successful events. After final approval, use formal administrative review. Never alter payment history or previously issued receipts silently.

## 8. Proposed UI design reference

All screens below are low-fidelity specifications, not screenshots or implemented pages. Preserve the existing EVSU maroon branding, consistent employee dashboard components, accessible contrast, readable tables, responsive layouts, and mobile usability. Use status labels plus icons rather than color alone. Reuse existing components where possible. The proposed primary actions are maroon; GCash payment may use its recognizable blue treatment with provider-approved branding. No unnecessary account/profile menus on the student side.

### 8.1 Student landing page

```text
+----------------------------------------------------+
| EVSU – Ormoc Campus                                |
| Smart Petitioned Subject Management System         |
+----------------------------------------------------+
|                 Student Petition Portal            |
|      No student account or password required       |
|                                                    |
|  [ Apply for Petition ]   [ Track Petition & Pay ]   |
|  Submit an application    Check status and pay     |
+----------------------------------------------------+
```

### 8.2 Student application

```text
Student information (verified)
Student ID | Full name | Program | Year | AY/Sem | Email

Petition Subject: [ CCNA 323 - subject title            v ]
Prerequisite: CCNA 313 | Required grade: 1.0–3.0

Preferred Instructor (optional)
( ) Instructor A   ( ) Instructor B   ( ) Instructor C
( ) No preference
Final assignment is decided by the Department Head.

Prerequisite Evidence [ Upload ]   OCR result: Passed (2.8)
[ ] Student declaration (failed target subject)
[ Review and Submit Petition ]
```

Show prerequisite upload only when required; no target-failed-subject upload field. Disable submission on unresolved required validation. On successful submission, show tracking reference and a Track Petition action.

### 8.3 Track Petition & Pay verification

```text
Track Petition & Pay
Tracking reference [ EVSU-PET-2026-000125 ]
Email (if required for lookup) [ student@example.com ]
[ Send Verification Code ]
Verification code [ ______ ]   [ Verify and Continue ]
```

Use generic lookup/OTP responses to prevent reference or email enumeration. Send only to the already verified address on the application, not an arbitrary newly typed address. Provide a secure session exit action and an authorized recovery path for inaccessible email.

### 8.4 Student dashboard after OTP verification

```text
EVSU Petition Portal                                 [ Exit ]
Welcome, Student | BSIT | Student ID (masked as appropriate)

[ Overview ] [ Petition ] [ Payment ] [ Documents ]

+--------------------+--------------------+
| Active petition    | Individual fee     |
| 1                  | PHP 1,250.00       |
+--------------------+--------------------+
| Fee confirmation   | PAOS               |
| Action required    | In progress        |
+--------------------+--------------------+

MY PETITION: CCNA 323
Reference: EVSU-PET-2026-000125
Assigned instructor: Instructor A
Group members: 10 | Confirmation: 7 of 10
Current status: Awaiting fee confirmation
[ View Petition Details ] [ Review and Confirm Fee ]

NOTIFICATIONS
Accounting has published your proposed assessment.
```

Overview shows the most important next action, not a confusing list of disabled buttons. A verified session may show additional applications only if each is securely associated with the verified identity and authorized scope. If access is single-application, the active-petition count may be omitted.

| Menu | Content |
| --- | --- |
| Overview | Current status, primary action, amount, notifications, aggregate group confirmation/payment progress. |
| Petition | Subject, prerequisite OCR summary, preferred vs assigned instructor, tracking reference, and full approval timeline. |
| Payment | Proposed/revised fee, confirmation decisions, confirmation progress/deadline, locked payment state, GCash checkout when allowed, verified transaction history, withdrawal action subject to policy. |
| Documents | Submission acknowledgment, assessment breakdown, verified payment acknowledgment/receipt, final PAOS after all approvals. |

### 8.5 Student fee confirmation screen

```text
PETITION FEE CONFIRMATION                     Assessment V1
CCNA 323 | Instructor A
Total group fee                 PHP 12,500.00
Active petitioners                         10
[ View Fee Computation Breakdown ]
YOUR INDIVIDUAL FEE              PHP 1,250.00
Confirmation deadline: [ configured date/time ]

( ) Confirm Participation
( ) Do Not Continue
[ Submit Decision ]

Group confirmation: 7 / 10
Payment: Locked until all active members confirm.
```

Require intentional submission and show a success/decision receipt screen. If revised, show previous fee, revised fee, amount difference, withdrawn count (not names), revised membership, and a clear **Reconfirmation Required** state. Old confirmations are displayed in history only.

### 8.6 Student payment screen after finalization

```text
PAYMENT ASSESSMENT                           Finalized V2
CCNA 323 | EVSU-GRP-2026-0012
Group fee                       PHP 12,500.00
Confirmed petitioners                      8
Individual amount                PHP 1,562.50
Payment deadline: [ configured date/time ]
Status: Unpaid
[ Pay with GCash ]
Powered by PayMongo

Transaction History | Payment Receipt (available after verification)
Group payment progress: 5 / 8
```

UI states: pending assessment; confirmation required; waiting for group; reconfirmation required; locked/finalized and unpaid; checkout pending; paid; financial review/hold; withdrawn. Hide or disable the payment action when ineligible, not confirmed, unlocked, superseded, on hold, or already fully paid. Server-side authorization is mandatory regardless of UI state.

### 8.7 Department Head dashboard

```text
PETITION GROUP DETAILS                  For Approval
CCNA 323 | BSIT | AY/Sem | Group Reference
Applicants: 10 | Prerequisites passed: 10 | For review: 0

Student ID | Name | Enrollment | Prerequisite | Declaration/Record | Preference
...        | ...  | Verified   | 2.8 Passed  | Declared           | Instructor A

INSTRUCTOR PREFERENCES
Instructor A  [======    ] 6 (60%)
Instructor B  [===       ] 3 (30%)
Instructor C  [=         ] 1 (10%)
Suggested: Instructor A (advisory only)
Final assignment [ Instructor A v ]
Override reason [ if applicable ]
[ Assign Instructor & Approve Petition ]
```

All details are consolidated. Staff can expand a student row for authorized details or exception evidence. Do not show “eligible” as synonymous with fully verified failed-target evidence if only the declaration is available. Do not count withdrawn members in active preferences or approval denominators.

### 8.8 Accounting dashboard

```text
FEE CONFIRMATION MONITORING              Assessment V2
Original applicants: 10 | Active eligible: 8 | Withdrawn: 2
Confirmed current V2: 6 | Pending current V2: 2
Progress: 6 / 8
Group amount: PHP 12,500.00 | Individual: PHP 1,562.50
Confirmation deadline: [ configured date/time ]

[ View Member Confirmation Status ] [ Review Fee Breakdown ]
[ Publish Revised Assessment ] (when required)
[ Finalize Assessment & Enable Payment ] (locked until 8/8)
```

Authorized Accounting staff can review decision history, assessment versions, fee differences, pending/expired cases, and withdrawal impacts. Finalization must be disabled until the server validates all required current-version acceptances. After payments and Cashier certification, Accounting performs the existing financial approval action.

### 8.9 Cashier dashboard

```text
GROUP PAYMENT MONITORING                Finalized V2
CCNA 323 | Group Reference
Active eligible: 8 | Paid: 5 | Unpaid: 3
Progress: 5 / 8
Expected: PHP 12,500.00 | Collected: PHP 7,812.50
Outstanding: PHP 4,687.50

Student | Assessed | Verified Paid | Balance | Transaction Reference | Status
...
[ View Transactions ] [ Reconcile Exceptions ]
[ Certify Group Payment ] (locked until fully reconciled)
```

Cashier must see real verified ledger totals, not student-submitted screenshot totals. Display only necessary student information under role-based authorization.

## 9. Notification specifications

### Initial fee confirmation email

**Subject:** EVSU Petition Fee Confirmation – [Subject Code]

Dear [Student Name],

Your petition group has been approved by the Department Head. Please review the proposed assessment before deciding whether to continue.

- Subject: [code and title]
- Group reference: [reference]
- Assigned instructor: [name]
- Active petitioners: [count]
- Total group fee: PHP [total]
- Your individual fee: PHP [amount]
- Assessment version: [version]
- Confirmation deadline: [date/time, Philippine time]

[Review Assessment and Confirm Participation]

You may confirm participation or choose not to continue through the secure petition portal. No payment is required yet. Payment will open after all active eligible members accept the final assessment.

### Group withdrawal and revised assessment email

**Subject:** EVSU Petition Group Update – Reconfirmation Required

[Number] member(s) of your petition group have decided not to continue. Accounting has reviewed the revised assessment.

Previous group size: [count]; new active group size: [count]. Previous individual fee: PHP [old]; revised individual fee: PHP [new]. Assessment version: [version]. New confirmation deadline: [date/time].

[Review Revised Assessment]

Please confirm whether you wish to continue under the revised assessment. Your previous confirmation does not apply to this new version. Payment remains locked until all active eligible members confirm.

Send an immediate membership-change notice if reassessment is not yet complete; do not present a new amount as final before Accounting publishes it. Send separate notifications for finalized payment availability, verified payment, reminders, approved withdrawal/refund outcome, and final PAOS availability. Do not email sensitive grade evidence, peer identities, or the full PAOS as an unsecured attachment. Rate-limit notifications and prevent duplicate sends; email failure must not undo a committed financial or workflow state.

## 10. Logical data and state requirements (not a prescribed migration)

Audit actual tables and relationships before selecting names or migrations. Reuse existing canonical records where appropriate. The following capabilities must exist logically:

| Record | Required information |
| --- | --- |
| Student identity / enrollment | Stable student identity independent of password login; verified contact method; program/term associations. |
| Petition application / membership | Exact subject/offering/group, student identity, tracking reference, declared target failure, eligibility state, instructor preference, active/withdrawn status and dates. |
| Prerequisite evidence | Exact prerequisite identity, uploaded evidence reference, OCR result, validation and authorized review history. |
| Group and instructor assignment | Final instructor, candidate eligibility, approval, assignment/override history, active membership. |
| Assessment version | Group, version, inputs, member snapshot, fee breakdown, individual shares, deadline, status, publication/finalization history. |
| Fee confirmation | Application/member, assessment version, accepted amount, decision, timestamp, policy/declaration version, audit details. Unique current decision per member/version with preserved event history. |
| Payment transaction / ledger | Application and assessment association, provider reference, amount/currency, verified status, unique event IDs, allocation/credit/refund history. |
| Withdrawal / reassessment | Actor, reason where applicable, timestamps, membership change, financial review and resolution. |
| Access verification | Expiring OTP/session data, verified recipient, scope, attempt limits and audit events; no plaintext OTP storage. |
| Notifications | Type, recipient, related application/version, deduplication key, delivery/retry state. |

Suggested logical states (map to existing implementation rather than blindly adding enums):
- Application: submitted, under review, approved, rejected, withdrawn.
- Academic validation: passed, not applicable, needs review, failed; target-failure declaration and official verification separately represented.
- Assessment: draft, awaiting confirmation, superseded, finalized, on hold, cancelled.
- Confirmation per version: pending, confirmed, declined, expired/for review.
- Payment: unpaid, pending, paid, failed/expired, reconciliation required, refunded/partially refunded as applicable.
- Group: departmental review, assessment, confirmation, payment, certification, financial approval, institutional approvals, completed/cancelled.

Financial and group transitions must be atomic and concurrency-safe. In particular, a simultaneous withdrawal and finalization must not enable an invalid payment. Superseded versions remain immutable for audit. Preserve approved historical transactions, PAOS records, and old applications.

## 11. Security, privacy, and deployment safeguards

- No student password is required; OTP-based access still requires strong authentication and server-side ownership checks for every view, mutation, download, and checkout.
- Use unpredictable access tokens where relevant, short OTP expiry, hashed/protected OTP storage, attempt limits, rate limiting, single-use codes, secure sessions/cookies, HTTPS, CSRF protection, generic error messages, and safe email recovery. Tracking reference is an identifier, not a secret or authorization credential.
- Validate uploads, restrict access to grade evidence, store files outside public access where feasible, and apply authorized retention/deletion rules. Do not disclose peer names, grades, or individual payment status in student group notices.
- Maintain employee role boundaries and department scope; Super Admin retains subject/prerequisite and existing instructor-rate authority. Preserve all server-side approval and payment guards.
- Payment keys and webhook secrets stay server-side; never include real secrets in documentation or logs. Use test-mode credentials and isolated data for development. Provider onboarding and university merchant authorization must be complete before live payments.
- Electronic acceptance wording, privacy notices, deadlines, no-response handling, minimum group size, late withdrawal/refunds, official receipt rules, and data retention require EVSU policy approval. Do not claim this proposal establishes a legally enforceable contract.

## 12. Implementation approach for Codex (audit first)

This is a requirements handoff, not authorization to implement automatically.

1. Read the latest relevant reports in the project's `docs/` directory. Establish the actual baseline and current status of student login, prerequisites/OCR, active subjects, grouping, instructor assignment, accounting, cashier, payment provider integration, PAOS, and approvals.
2. Inspect only the relevant code, migrations, schema and tests. Identify dependencies on `users`/student account IDs, existing email/contact verification, payment associations, group membership, assessment/version history, and current UI components.
3. Produce a gap analysis: existing / partially implemented / missing / conflicting behavior, with exact verified file paths and schema references. Distinguish the proposal from implementation facts. Do not infer deployment status from old documentation alone.
4. Propose an incremental implementation plan: (a) accountless access and identity, (b) student application/prerequisite OCR and instructor preference, (c) Department Head summary, (d) assessment confirmation and withdrawal/reassessment, (e) secure payment/Cashier integration, (f) PAOS/approval consistency, (g) tests and controlled rollout. Identify migration/backfill/rollback risks and dependencies.
5. Prioritize backward compatibility and preserve the existing authenticated staff workflows, historical student records, payment and PAOS data. Do not delete accounts, reset production data, run live payment tests, or deploy without explicit authorization.
6. Keep changes compatible with the current PHP/MariaDB/JS/HTML/CSS/XAMPP architecture unless a framework change is explicitly requested. Reuse components and existing services where practical. Avoid duplicate workflows or unnecessary dependencies.
7. Once implementation is separately approved, use isolated test data and validate each phase before continuing. Save final implementation/audit reports in project `docs/` and the established Obsidian report location, when accessible.

Suggested project document path: `docs/PROPOSED_ACCOUNTLESS_PETITION_AND_PAYMENT_WORKFLOW.md`.

## 13. Acceptance criteria for future implementation

- A valid student can submit a petition without creating a password account, and an unauthorized person cannot access another student's application or payment.
- Only open, applicable subjects appear; closed/duplicate applications are blocked server-side.
- Failed-target evidence upload is absent; the declaration is recorded separately from verified prerequisites. Applicable prerequisite OCR passes, unclear results, failures, and no-prerequisite cases behave correctly.
- Student sees eligible instructor candidates, can suggest one or no preference, and Department Head sees an accurate summary/tally and can override with recorded reason.
- Accounting publishes a versioned fee breakdown, students receive the correct email, and the portal records explicit version-specific decisions.
- Payment remains unavailable until all active eligible members confirm the same current version and Accounting finalizes the assessment.
- If 2 of 10 students withdraw from a fixed PHP 12,500 group, the illustrative revised assessment becomes PHP 1,562.50 each for 8 members, with all old confirmations invalidated and correct notifications sent. Test actual formula separately.
- Expired/no-response cases do not become automatic consent; minimum-size or other policy exceptions are routed to authorized review.
- Concurrent withdrawal/finalization, duplicate checkout, forged webhook, wrong amount, repeated event, late event, and reassessment edge cases do not create incorrect payment or certification states.
- Paid/withdrawn transactions remain traceable; no automatic unauthorized charge, deletion, or refund. Cashier certifies only after every active member is fully paid and ledger reconciles.
- The existing Accounting → Campus Director → VPAA → University President sequence is retained; PAOS reflects authorized current data and final download is access-controlled.
- Desktop/mobile UI is readable and consistent with existing branding; status, next actions, confirmation and payment locks are clear. Test real browser behavior in addition to backend checks.

## 14. Open decisions requiring confirmation

The direction is agreed in the project discussion, but the following are not yet established institutional rules or technical facts:
- Available official student identity/email and academic-record sources, and who handles eligibility exceptions without adding routine work to the Department Head.
- Exact minimum group size, confirmation/payment deadlines, reminder cadence, nonresponse and late-join policy.
- Approved declaration/electronic acceptance text, policy on binding commitments, withdrawal/refund procedure, official payment receipt issuance, data retention and privacy notices.
- Actual fee formula and rounding policy from the current approved implementation; instructor candidate source and assignment constraints.
- Availability of a production-authorized PayMongo merchant account/GCash channel, secure email delivery, and public HTTPS webhook endpoint.
- Actual schema and implementation gaps, migration strategy, and compatibility with existing student accounts and historical records.

## 15. Copy-ready Codex handoff prompt

> Read `docs/PROPOSED_ACCOUNTLESS_PETITION_AND_PAYMENT_WORKFLOW.md` as the proposed functional and UI requirements for our EVSU Smart Petitioned Subject Management System. Read the latest relevant project reports in `docs/` before inspecting the necessary source files, schema, migrations, and tests. Understand the complete accountless student application, prerequisite-only OCR, optional instructor preference, Department Head consolidated summary and final assignment, Accounting assessment, Confirm Before Pay, withdrawal/reassessment/reconfirmation, PayMongo/GCash payment, Cashier certification, existing approval chain, and PAOS workflow. Include every proposed UI screen in the analysis. Compare these requirements against the actual implementation and produce a documentation-based gap analysis and phased implementation plan, citing verified file paths and database dependencies. Clearly separate implemented features from proposed features and unresolved policy decisions. Preserve existing staff roles, historical records, security controls, and project architecture. Do not modify code, run migrations, change production data, delete student accounts, enable live payments, or implement features yet. This task is for understanding and planning only. Await separate implementation authorization. Save the audit report under `docs/` and copy it to the established Obsidian vault if accessible.

---

**End of proposed requirements.** The design does not establish current implementation status. All sample names, references, counts, fees, and screens are illustrative.
