# Application database

**Use `schema.sql` with the current PHP application.** It is the canonical schema
installed by `tools/setup.php install`, including both student OTP login and
employee password login. See [setup and account instructions](../../docs/SETUP.md).

`schema_legacy.sql` is historical. `schema_v2.sql` is an incompatible design
proposal, not an upgrade or replacement for the running application.

## Current individual-petition policy

An eligible student may submit individually. Participation count does not gate
submission or approval. The existing eligibility checks and six-stage authorized
approval process still apply; submission does not automatically approve a petition.
Screens show actual participant counts only.

For existing installations, apply `migration_004_individual_petitions.sql` to the
application database. It changes only the two legacy `min_petitioners` defaults
to 1 and can be repeated safely. The columns and their historical values remain
for compatibility, but are not used as approval policy. New application-created
groups explicitly store 1, even if the offering retains a historical value of 8.
Fresh installs use the same defaults in `schema.sql`.

The eight-person assumption below belongs only to the historical V2 proposal
and does not apply to the current application.

## V2 proposal notes (historical design review)

`schema_v2.sql` is a separate proposal for a
fresh, empty database, targeting the locally installed XAMPP MariaDB 10.4 engine.
It does not connect the PHP pages, migrate existing records, or seed accounts.
Select a new empty database in your database tool before importing the v2 file.
Do not import both schemas into the same database or run v2 over an existing one.
If v1 already contains data, prepare a separate migration after reviewing v2.

## What changed and why

| Area | Revised model |
| --- | --- |
| Accounts | `users` supports email/username login and a password hash; `auth_challenges` stores expiring, attempt-limited OTP/reset challenges. PHP can continue to manage sessions separately. |
| Academic structure | `departments` and `programs` replace repeated department/program text. `subject_programs` supports subjects shared across programs. |
| Term eligibility | `student_term_enrollments` records verified enrollment. `subject_offerings` records regular availability and whether petitions are allowed for each subject/term. |
| Instructor information | `faculty_profiles` holds rank, rate, and teaching load outside this system. Count current petition classes separately when displaying total load. |
| Petition group | `petitions` represents one shared subject/term group, with its own reference, threshold, and overall status. |
| Individual application | `petition_students` holds each student's grade, reason, eligibility review, and membership status. Duplicate membership is blocked. |
| Grade proof | `petition_requirements` belongs to an individual application, retains upload metadata and grade snapshots, and separates OCR processing from staff verification. |
| Approval workflow | `petition_approvals` records ordered steps, assigned reviewer, actual actor, remarks, and decision time. Pending steps no longer require an actor. |
| Faculty assignment | Assignment history is retained while a unique generated key prevents two current assignments for a group. |
| Fees | `assessments` records a versioned group calculation and snapshots its inputs. `student_assessments` records the exact amount each participating student owes. |
| Payments | Receipts attach to student assessments, so a payment cannot be associated with an unrelated student/group. Multiple receipts allow installments if policy permits. |
| Class formation | One class per petition; composite foreign keys ensure class members belong to that petition. Subject and term are obtained through the petition instead of duplicated. |
| Notifications/history | `notifications` supports persistent read state; `audit_logs` records actions and workflow changes. |

Foreign keys retain history rather than cascading deletion through applications,
payments, or approvals. Deactivate users and subjects, withdraw memberships, or
cancel records instead. Any eventual data-retention purge needs its own process.

## Assumptions to confirm with the team

1. This draft serves one campus, with one role per user, one department per
   employee, one group per subject/term, and one resulting class per group.
   Reopening uses the existing group; multiple rounds/sections need a different
   uniqueness rule. A cross-campus deployment or staff with several roles needs
   additional scope/role tables before implementation.
2. Eight eligible, active petitioners is the provisional minimum shown in the UI.
   The offering holds the configurable value; each group snapshots it. Counts
   must exclude withdrawn or ineligible applications.
3. The workflow screen currently shows Department Head -> Faculty -> Accounting
   -> Cashier -> Campus Director -> VPAA -> University President -> Registrar.
   This is a UI observation, not a confirmed university policy. No approval steps
   are seeded. Confirm order, payment timing, rejection, and resubmission rules.
4. Every final eligibility/evidence decision in this draft has a staff reviewer.
   OCR can suggest a grade; it does not establish document authenticity or student
   enrollment. Confirm whether fully automatic acceptance is actually required.
5. Fee formulas, rounding, eligible grades (including the displayed `4.00`),
   withdrawals after assessment, installments, and refund handling need agreement.
   Do not infer teaching hours from units without an approved formula.
6. Regular availability is currently tracked by subject/term across the campus.
   If eligibility depends on a student's specific program/block, extend offerings
   to that scope before implementing the regular-offering check.
7. A receipt number is globally unique and applies to one student assessment.
   If one receipt covers several subjects, or receipt numbering repeats by year
   or office, use receipt headers/allocation rows and the appropriate unique key.
8. Student accounts are provisioned before OTP login. Open signup would need a
   separate identity/onboarding process; an EVSU email alone does not prove term
   enrollment. Only one active term is expected by the current UI; enforce that
   in the term-management transaction if the team adopts that rule.

## Backend rules still required

Database constraints do not replace authorization or business logic:

- Check active accounts, role, department scope, and ownership on each request.
  Verify employee/student profile types match the account role. Use prepared
  statements, password hashing, server-side validation, and CSRF protection.
- Use server time for OTP expiration; hash tokens, rate-limit requests and
  resends, revoke older challenges, and consume a valid challenge atomically.
  The attempt counter applies to one challenge, not a global request limit.
- Validate active term, petition window, verified enrollment, subject/program,
  regular availability, grade policy, and verified proof before eligibility.
- Create the group and initiating membership together in a transaction. Joining
  an existing group must handle concurrent requests and uniqueness conflicts.
- Upload documents to private storage, check actual type/size, generate storage
  names, and authorize every download. A filename or OCR match is not validation.
- Progress only the next permitted approval, verify the actor's role, require
  rejection remarks, and update the group, next step, notifications, and audit
  log in the same transaction. This draft allows one decision per role/group;
  a formal appeal cycle would need versioned approval rounds.
- Issue assessments only after verifying the approved calculation, assignment,
  and eligible participant list. Shares must sum exactly to the group total,
  including rounding. Issued financial amounts must remain immutable.
- Derive each balance from its amount due minus verified receipts. Never trust
  a browser-supplied amount or count rejected/pending/voided receipts as paid.
  Prevent overpayment during a locked transaction. Do not supersede an assessment
  with existing payments until a credit/refund/transfer policy is implemented.
- Activate a class only when the agreed approval/payment conditions are met;
  verify active eligible membership and the accepted instructor assignment.
- Store times consistently in UTC; configure every backend database connection
  accordingly. The SQL import setting does not configure later PHP connections.
- Keep audit events append-only in application/database permissions. Record
  status changes and corrections without storing passwords or document contents.

## Integration with existing screens

This proposal changes the data contract. `users.password` becomes
`password_hash`; student program and employee department text become foreign
keys. Payment ownership now comes through `student_assessments`. Evidence comes
through `petition_students`. Class subject/semester come through `petitions`.

The student form must submit a real `semester_id`, including academic year,
instead of only `1st`/`2nd`. Load subjects through `subject_offerings` and
`subject_programs`. Map `descriptive_title` to `subjects.subject_name`, and
map display labels such as `FULLY APPROVED` to stored status values deliberately.
Use joins/aliases to provide the templates' `subject_title`, `reference_no`,
`current_petitioners`, `my_share`, instructor name, and other display values.
Replace all hardcoded names, totals, workflow stages, and sample rows with queries.

## Validation performed

Validated with the local MariaDB 10.4.32 executable in bootstrap mode against an
isolated temporary data directory, without connecting to an existing server:

- All 24 tables imported successfully.
- Synthetic records inserted successfully across every table, including retained
  assignment history and two partial receipts for one student assessment.
- Seven invalid operations were rejected: duplicate membership, assessment for
  a nonmember, class membership from another group, negative payment, approval
  without an actor, a second current instructor, and duplicate receipt number.

These checks validate SQL creation and selected constraints. They do not validate
the university's business rules, concurrency in PHP, or frontend integration.
