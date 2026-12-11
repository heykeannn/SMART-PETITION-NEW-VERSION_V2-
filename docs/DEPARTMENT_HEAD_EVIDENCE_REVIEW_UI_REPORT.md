# Department Head — Student Applicants & Evidence Review UI Report

**Date:** 3 December 2026  
**Scope:** Department Head petition details page (`department_head/view_petition.php`)  
**Type:** Targeted UI/UX improvement only — no schema, OCR, eligibility, workflow, PAOS, Accounting, or submission logic changes.

---

## 1. Summary

The Student Applicants section previously compressed target evidence, prerequisite evidence, OCR text, verification controls, dropdowns, and review notes into one wide **Submitted Documents** cell. The section has been reorganized into:

1. A compact six-column applicants table.
2. A responsive **Review Evidence** modal with separate academic and prerequisite sections.
3. A derived verification summary based only on existing authorized review records.

All existing POST handlers, authorization checks, CSRF tokens, document URLs, evidence relationships, and approval blockers were reused.

---

## 2. Modified Files

| File | Change |
|---|---|
| `department_head/view_petition.php` | Simplified applicant table, added presentation-only evidence summary, added per-applicant modal markup, linked new assets. Existing handlers and business logic untouched. |
| `assets/css/department_evidence_review.css` | **New.** Scoped EVSU-themed table, status pills, modal, evidence cards, form controls, and responsive rules. |
| `assets/js/department_evidence_review.js` | **New.** Modal open/close, Escape key, focus trap/restore, body scroll lock, prerequisite outcome enable/disable. |
| `docs/screenshots/evidence-review-*.png` | **New.** Before/after and responsive test screenshots. |
| `docs/rollback_department_head_evidence_review_ui.patch` | **New.** Reverse patch for the UI-only change in `view_petition.php`. |

No database columns, tables, migrations, OCR files, prerequisite configuration, approval routing, or payment files were modified.

---

## 3. Implementation Details

### 3.1 Student Applicants table

Final columns:

1. **Student**
2. **Program**
3. **Academic Evidence**
4. **Verification Status**
5. **Petition Status**
6. **Actions**

`Declared Grade` and `Reason` are no longer rendered. Their database columns and historical values remain intact. The `Submitted Documents` cell was removed and replaced by the compact **Academic Evidence** summary and the **Review Evidence** action.

### 3.2 Evidence Review modal

Each applicant gets a responsive modal (`evidence-modal-<petition_id>`) containing:

**Academic Grade Evidence**
- Subject code and title
- Detected grade
- Academic year
- Semester
- OCR confidence
- Evidence verification status
- **View Original Document** (`/document.php?id=…`)
- **Verify** and **Reject** buttons (existing `verify_document` handler and CSRF token)

**Prerequisite Grade Evidence** (only rendered when prerequisite records exist)
- One compact card per prerequisite record
- Subject code and title
- Detected grade
- Academic year
- Semester
- OCR confidence
- Evidence verification status
- Academic record / verified outcome
- **View Original Document** (`/department_head/prerequisite_evidence_file.php?proof_id=…`)
- Decision dropdown, verified outcome dropdown, review notes, and **Record Academic Review**
- Existing `review_prerequisite_evidence` handler, authorization scope check, and CSRF token

The verified outcome field is enabled and marked required only when **Verify evidence** is selected; it is disabled and cleared for rejection.

### 3.3 Verification status derivation

No new database status values were introduced. The displayed summary is computed from actual records:

| Record state | Contribution |
|---|---|
| `petition_documents.status = verified` | Verified |
| `petition_documents.status = rejected` | Rejected |
| Other target document status | Pending |
| Prerequisite proof `verified` + academic record `verified` + `completion_status = passed` | Verified |
| Prerequisite proof/record `rejected`, or verified outcome `failed` / `incomplete` | Rejected |
| Other prerequisite state | Pending |

Summary rules:

- Any rejected record → **Rejected**
- All records verified → **Verified**
- At least one verified, remainder pending → **Partially Verified**
- No verified/rejected records → **Pending Verification**
- No evidence records at all → **No Evidence**

OCR confidence and OCR-detected values are explicitly labelled **preliminary**; successful OCR alone never produces a verified state.

### 3.4 Design and accessibility

- Primary `#800020`; background `#F1F5F9`; cards `#FFFFFF`; borders `#E2E8F0`; primary text `#1E293B`; secondary text `#64748B`.
- Maximum modal width `850px`; modal body scrolls independently; no horizontal modal overflow at 390 px.
- Consistent 34 px action heights (30 px table actions), compact fields, rounded cards, subtle borders.
- Accessible close button with `aria-label`, `role="dialog"`, `aria-modal="true"`, `aria-labelledby`, Escape-to-close, overlay click, focus trap, and focus restoration.
- Prerequisite section is omitted entirely when the applicant has no prerequisite evidence.

---

## 4. Actual Test Results

**Environment:** local XAMPP/Apache, MariaDB, real Department Head session, group `22` (CCNA 323, one applicant, one verified target document, one pending prerequisite proof). Tests used synthetic review submissions and restored all evidence rows afterward.

**Result:** 17/17 checks passed (16 scripted browser checks + 1 additional no-prerequisite rendering check).

| # | Check | Result |
|---|---|---|
| 1 | Authenticated Department Head login | PASS |
| 2 | Before screenshot captured from untouched HEAD copy | PASS |
| 3 | After table screenshot captured | PASS |
| 4 | Table headers: Student, Program, Academic Evidence, Verification Status, Petition Status, Actions | PASS |
| 5 | Declared Grade / Reason / Submitted Documents no longer in table presentation | PASS |
| 6 | Verification summary derived as **Partially Verified** (1 of 2 verified) | PASS |
| 7 | **Review Evidence** opens the modal | PASS |
| 8 | Academic and prerequisite sections show all required labels | PASS |
| 9 | Target original-document link preserved (`document.php?id=13`) | PASS |
| 10 | Prerequisite original-document link preserved (`prerequisite_evidence_file.php?proof_id=1`) | PASS |
| 11 | Decision dropdown enables/disables verified outcome correctly | PASS |
| 12 | Escape key closes the modal | PASS |
| 13 | Reject submission persists status and review notes; summary becomes **Rejected** | PASS |
| 14 | Verify + Passed submission persists evidence, record, and outcome; summary becomes **Verified** | PASS |
| 15 | Department Head approval remains blocked while prerequisite is unverified | PASS — group stayed `pending`, no approval row created |
| 16 | Modal has no horizontal overflow at 390 px | PASS — document `0px`, modal `0px` |
| 17 | Prerequisite section hidden when no prerequisites are required (group 12) | PASS |

No schema or OCR files were changed (confirmed with `git status` and a review of the diff).

**State restoration:** test proof `1` was returned to `pending`; academic record `1` returned to `pending / not_started`; synthetic `academic_proof_verifications` rows and audit rows created during the test were deleted. The temporary test password hash was restored to its original value.

---

## 5. Screenshots

### Before — cluttered Submitted Documents cell

![Before](screenshots/evidence-review-before.png)

### After — simplified applicants table

![After table](screenshots/evidence-review-table-after.png)

### After — evidence review modal

![After modal](screenshots/evidence-review-modal-after.png)

### After — verified summary state

![Verified state](screenshots/evidence-review-verified-table.png)

### Responsive — 390 px viewport

![Mobile modal](screenshots/evidence-review-modal-mobile.png)

### No prerequisite records — section hidden

![No prerequisites](screenshots/evidence-review-no-prerequisite.png)

---

## 6. Preserved Functionality

- Target evidence verification and rejection use the existing `verify_document` action.
- Prerequisite academic review uses the existing `review_prerequisite_evidence` action and department scope check.
- Review notes are submitted through the existing `remarks` field and persisted by `academic_evidence_review()`.
- All forms retain `csrf_field()`.
- Original documents remain protected by the existing authorized viewers.
- Multiple prerequisite records render independently with unique control IDs.
- Verification status recomputes after the redirect/reload.
- Department Head approval remains blocked by the existing `process_group_approval()` checks until target evidence is verified and every prerequisite is verified/passed. This was exercised through the actual approval form and confirmed the prerequisite blocker.

---

## 7. Remaining Limitations

1. **Multiple target documents:** each upload renders as its own academic evidence card inside the modal; the table shows the first document's code/grade plus a “+N more” count.
2. **Verified negative outcome:** a prerequisite evidence review that is verified but records `failed` or `incomplete` is summarized as **Rejected** because it cannot satisfy Department Head approval. The card still shows the exact record/outcome values.
3. **Reviewed remarks history:** already-reviewed prerequisite cards show the recorded evidence/outcome state but do not display prior review remarks on this page; the remarks remain stored in `academic_proof_verifications` and audit logs.
4. **Small-screen table:** below 820 px the applicants table keeps a 720 px minimum width and uses the existing horizontal scroll container. The modal itself never overflows horizontally.
5. **Legacy inline CSS:** unused rules such as `.btn_verify_doc`, `.btn_reject_doc`, and `.reason_cell` remain in the page's existing `<style>` block. They are harmless and were left to avoid unrelated churn.

---

## 8. Rollback Instructions

The change is presentation-only and can be reversed without touching data.

### Option A — reverse patch (preserves unrelated working-tree changes)

```bash
cd /opt/lampp/htdocs/SMART-PETITION-BACKUP
git apply docs/rollback_department_head_evidence_review_ui.patch
rm assets/css/department_evidence_review.css
rm assets/js/department_evidence_review.js
```

The patch only reverts `department_head/view_petition.php` to its pre-UI state (including previously existing working-tree changes). It does not touch database rows.

### Option B — manual

1. Delete `assets/css/department_evidence_review.css` and `assets/js/department_evidence_review.js`.
2. Remove their `<link>`/`<script>` references from `department_head/view_petition.php`.
3. Remove the `$evidenceSummary` closure.
4. Restore the original Student Applicants table markup (the reverse patch contains the exact original block).

No SQL rollback is required.

---

## 9. Restrictions Compliance

| Restriction | Status |
|---|---|
| No database schema changes | Complied |
| No OCR functionality changes | Complied |
| No prerequisite eligibility changes | Complied |
| No Super Admin configuration changes | Complied |
| No petition submission changes | Complied |
| No PAOS generation/calculation changes | Complied |
| No Accounting/payment changes | Complied |
| No downstream approval routing changes | Complied |
| No header/sidebar redesign | Complied |
| No security controls removed | Complied — CSRF and authorization checks reused |
| No hardcoded CCNA subject codes | Complied — values are data-driven |
| Unrelated working-tree changes preserved | Complied — file reconstructed to pre-UI state for the rollback patch |
