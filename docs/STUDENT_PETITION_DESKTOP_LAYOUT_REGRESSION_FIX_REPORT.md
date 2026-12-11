# Student Petition Desktop Layout Regression Fix Report

**Date:** 2026-12-01  
**Status:** Source-level layout fix applied; authenticated live acceptance is blocked.  
**Resolution:** **NOT CONFIRMED — do not close the desktop regression until live authenticated verification passes.**

## Summary

The real PHP template placed the instructional `<aside>` outside the `.apply_form` grid. The grid therefore contained only the application card; the aside was its following sibling and naturally rendered after the entire form. The earlier 72/28 Playwright preview did not reproduce that PHP parent-child structure, so its measurement was not evidence about the real page. This report supersedes that preview's layout acceptance claim.

The PHP hierarchy has now been corrected so the application card and guidance aside are sibling grid items inside `.apply_form`. A container-width breakpoint, minimum-width safeguards, compact submission button, and empty-readiness-message rule were added. The route requested for live verification redirects to Student Login in the available browser; no authenticated student session was available. Therefore this is a source fix, **not a verified live UI resolution**.

## Confirmed root cause

Before this correction, `student/student_apply.php` was effectively structured as:

```html
<div class="petition_form">
  <div class="apply_form">       <!-- CSS grid -->
    <div class="application_card">…form…</div>
  </div>
  <aside class="petition_guidance">…cards…</aside>
</div>
```

The CSS grid rules applied to `.apply_form`, but `.petition_guidance` was not a child of that grid. It was laid out after the grid in normal block flow. The issue was a **parent-child structure error**, not a selector precedence or cache problem.

Corrected source structure (`student/student_apply.php:50-51,52-52,137-162`):

```html
<div class="petition_form">
  <div class="apply_form">       <!-- CSS grid -->
    <div class="application_card">…single-page form…</div>
    <aside class="petition_guidance">…three cards…</aside>
  </div>
</div>
```

The present stylesheet sets `.apply_form` to `minmax(0, 2.6fr) minmax(0, 1fr)` with an 18px gap. Its parent `.petition_form` is a named inline-size container, allowing the columns to stack when the actual available content width is 900px or less. This accounts for the fixed sidebar and content padding better than a viewport-only breakpoint.

## CSS, loading order, and width checks

- `student/student_apply.php:14` cache-busts `student_apply.css` using its modification time. This makes stale browser cache an unlikely cause, although the authenticated browser's stylesheet request could not be inspected.
- `assets/css/auth.css` contains authentication/notification presentation rules and has no `.apply_form`, `.petition_form`, or `.petition_guidance` layout override.
- `assets/css/student_layout.css` sets the shell and `.content` scroll behavior, including `min-width:0` and horizontal overflow clipping. It does not override the petition grid.
- The guidance is now a true grid item. Both grid columns use zero-minimum sizing and the cards have `min-width:0`, avoiding intrinsic minimum widths forcing overflow.
- The container query at `assets/css/student_apply.css` near the final layout rules stacks the columns at narrow actual petition widths, including a desktop viewport constrained by the sidebar.
- `#submission_readiness:empty` is hidden through `.adaptive_notice:empty`; the blank initial live region no longer reserves empty alert padding.
- The submit button is compact and remains in the existing final-submission section.

## Modified files

| File | Change |
|---|---|
| `student/student_apply.php` | Moved the guidance aside inside `.apply_form`, as a sibling of `.application_card`. Existing IDs, controls, form action, script includes and backend fields remain. |
| `assets/css/student_apply.css` | Uses content-width responsive grid; adds `min-width:0` protection, hides an empty adaptive notice, and compacts the final submit button. Existing EVSU colors and upload progress styles remain. |
| `docs/STUDENT_PETITION_COMPACT_LAYOUT_IMPLEMENTATION_REPORT.md` | Added a correction explaining that its prior static fixture did not match the PHP DOM and its 72/28 measurement was not live acceptance evidence. |
| `docs/STUDENT_PETITION_DESKTOP_LAYOUT_REGRESSION_FIX_REPORT.md` | This source diagnosis and blocked verification report. |

No JavaScript, backend handler, database schema or record, academic policy, prerequisite rule, PAOS, Accounting, payment or approval workflow was changed.

## Actual browser verification

The requested URL was opened with Playwright:

```text
http://localhost/SMART-PETITION-BACKUP/student/student_apply.php
```

Playwright landed at `/student/student_login.php` with title `Student Login | Smart Petitioned Subject Management System`. The student form was therefore not rendered in an authenticated context. No student credentials or account data were available to this task. The unauthenticated login page cannot supply measurements for the application and is not used as a substitute screenshot.

| Required check | Result |
|---|---|
| Authenticated page DOM / computed styles | **Blocked:** route redirects to Student Login. |
| Desktop widths 1280, 1366, 1440, 1536, 1920 | **Not run on the student page.** |
| Tablet/mobile layout on authenticated page | **Not run on the student page.** |
| Three cards visible at right; top coordinates and widths | **Not measured live.** Source hierarchy and CSS now target this result; it is not claimed as observed. |
| Horizontal overflow / fixed shell | **Not measured live on Apply page.** Existing shell CSS remains unchanged. |
| Actual field interaction, OCR, uploads and petition submit | **Not run.** |
| Authenticated before/after screenshots | **Unavailable.** No live Apply page screenshot was taken. Earlier static-fixture screenshots are not valid regression evidence. |

## Checks run

```text
php -l student/student_apply.php                         PASS
node --check assets/js/student_apply.js                  PASS
node --check assets/js/student_upload_progress.js        PASS
git diff --check -- student/student_apply.php assets/css/student_apply.css docs/STUDENT_PETITION_COMPACT_LAYOUT_IMPLEMENTATION_REPORT.md  PASS
```

The upload and OCR JavaScript files were not modified. The existing upload progress report records prior isolated browser tests; those tests were not rerun here, and they do not establish authenticated live layout behavior.

## Database, security, and protected behavior

Database impact: **none**. No database connection or mutation was attempted. Existing authentication, CSRF, server-side eligibility, upload validation, private storage, OCR matching, prerequisite evidence, cancel/retry and progress modules remain unchanged. This task did not assert that upload or OCR behavior works against the current live server.

## Remaining blocker and next acceptance step

An authorized authenticated student browser session is required to complete the acceptance criteria. With that session, inspect the real rendered page and computed bounding boxes at 1280px, 1366px, 1440px, 1536px, 1920px, plus tablet and mobile widths. Confirm the application card and aside are sibling grid items, their top coordinates align, all three cards appear to the right on wide screens and stack at narrow content widths, and the page does not overflow. Then test subject selection, evidence controls, upload progress, OCR response and final submission without changing records except in an isolated authorized environment. Capture actual authenticated screenshots.

## Final status

**Source-level cause corrected; live layout issue remains unverified. Do not mark resolved.** The code now places both intended columns in the same grid. The original defect was reproduced from source structure, but actual authenticated desktop/mobile layout, field behavior, upload/OCR behavior, and screenshots remain blocked by the login redirect.
