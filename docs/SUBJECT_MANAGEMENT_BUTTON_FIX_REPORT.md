# Subject Management Button Fix

Date: 2026-12-03. **Permission correction applied. Authenticated XAMPP Apache click tests passed using isolated synthetic records. Exact production-account acceptance remains pending login.**

## Exact root cause

The new [advanced-review template](../superadmin/components/subject_identity_advanced_review.php) had permission **0600**, owner `kean:kean`. XAMPP Apache runs PHP as **daemon:daemon**, so it could not read this required file.

The active production Apache log recorded `require(.../superadmin/components/subject_identity_advanced_review.php): Failed to open stream: Permission denied` at the management page's line 154. That include occurs after the table/modal markup but **before** the management data and JavaScript tags. Rendering stopped, leaving visible buttons without initialized listeners. Because output had already started, the exception handler could not change the response status: the reproduced response was **HTTP 200 with truncated HTML**, ending in the service-unavailable message.

The earlier port-8093 tests ran PHP as the file owner and therefore did not expose this Apache-specific failure. The file was created under a restrictive shell umask while preparing protected task files. This was a source-template permission mistake, not a JavaScript selector/cache defect.

## Smallest correction

Executed:

```bash
chmod 0644 /opt/lampp/htdocs/SMART-PETITION-BACKUP/superadmin/components/subject_identity_advanced_review.php
```

Ownership remains `kean:kean`; Apache receives read access, not write access. The template's direct-request 404/role guard remains intact. No PHP, JavaScript or CSS contents were changed. Before/after checksums matched for the page/templates/assets and batch, offering/prerequisite, petition, PAOS and Accounting services. No database schema, business rules, OCR, eligibility or design changes were made.

## Actual XAMPP reproduction and verification

Opened the requested production URL in Playwright MCP. It redirected to Employee Login; manual Super Admin sign-in was requested without requesting passwords in chat. That tab remained unauthenticated at report creation.

For state-changing tests, temporarily reused the existing protected Apache harness at `http://localhost/EVSU-SUBMISSION-SMOKE-d4ed7c2a92/`. It uses **the actual XAMPP Apache/PHP handler and the same project PHP/JS/CSS**, with isolated synthetic database/accounts/storage. No port-8093 server was used for this task.

| Check | Actual browser result |
| --- | --- |
| Before correction | Authenticated Manage Subject click opened **0** dialogs. Management script tags: **0**; `window.subjectManagementData`: **undefined**. Response 200, truncated before scripts. No duplicate IDs. |
| After correction | Response 200, management script tag **1**, data object present, ordinary Manage Subject click opened its modal. |
| Offering / Petition Batches / Prerequisites tabs | Each actual click changed the selected tab and visible panel. |
| Save Offering | Normal button POST returned **303**; synthetic identity 81/term 12 persisted minimum **5**, then **3**, confirmed by MariaDB. Term 13 remained minimum 8. |
| Create Open Batch | Actual button created synthetic batch **44** for term 13, minimum 8. |
| Cancel Empty Batch | Actual button cancelled batch 44. Historical approved batch 35 stayed approved/minimum 7; collecting batch 36 remained pending/minimum 3. |
| View Petitioners | Actual summary click expanded the database member list. View application opened existing authorized petition detail for synthetic petition 35. |
| Edit Prerequisites | Actual click opened the existing editor; Cancel returned to management. Prerequisite configuration was not modified by this task. |
| Close Modal / reopen | Actual Close click closed the modal; Manage Subject reopened it. |
| Script / console | Management JavaScript request returned **200** with the existing versioned path. No duplicate IDs or application JavaScript console errors were found. The script had been missing from HTML before the fix, rather than failing to download. |

The temporary harness initially lacked its mapping for the existing View application page; adding that **test-only mapping** resolved its 404 and the authenticated click passed. The active application's detail page itself needed no change. All temporary public harness mappings were removed after testing.

Evidence: [authenticated Apache modal](./screenshots/subject-management-button-apache-fixed.png). Protected before/after browser traces, incident log excerpts, ACL snapshots and source checksums are in `/home/kean/evsu-subject-button-fix-20261203-jNOseP/`.

## Remaining blocker and manual acceptance

The filesystem defect is corrected on the active project. **The exact production URL has not yet received an authenticated read-only click check in this session**, because its browser tab remains at login. Consequently this report does not declare complete production user acceptance based on the synthetic tests.

Sign in as Super Admin in the opened production tab, then reload Subject & Prerequisite Management and click Manage Subject. Check the three tabs, Edit Prerequisites and Close. State-changing click tests have already passed under the actual Apache handler with isolated records; production offering/batch records should only be changed intentionally by the authorized administrator.

## Files and rollback

- Runtime correction: only the permission of [subject_identity_advanced_review.php](../superadmin/components/subject_identity_advanced_review.php), **0600 → 0644**.
- Documentation: this report and its identical `/home/kean/Documents/EVSU_Knowledge/SUBJECT_MANAGEMENT_BUTTON_FIX_REPORT.md` copy.
- Temporary test entry points were removed; no production application/database configuration was edited.

The original ACL is saved in `advanced-review-acl.before` under the protected evidence directory. Restoring it would reintroduce the unreadable-template failure, so no source rollback is required. Normal source deployment must retain Apache-readable permissions for this PHP template while keeping credentials/backups private.
