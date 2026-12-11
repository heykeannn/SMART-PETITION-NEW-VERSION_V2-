# Student Final PAOS view and download

Date: 2026-12-03

## Status

Implemented the two conditional icon links and passed focused authenticated synthetic browser tests. **Live student acceptance and institutional privacy authorization remain blocked.** Production release has not been enabled without authorization.

## Changes

- [My Petitions](../student/student_myPetition.php): replaced the existing authorized final-document text links with Eye and Download SVG icon links beside the unchanged Open button. Added descriptive native tooltips, accessible names, and decorative image semantics. View opens a new tab; Download uses the existing attachment endpoint.
- [Page stylesheet](../assets/css/student_myPetition.css): scoped compact icon padding and visible keyboard focus; existing table, columns, Open styling, header, sidebar, typography and layout rules remain intact.
- Added [Eye icon](../assets/icons/student/view_paos.svg) and [Download icon](../assets/icons/student/download_paos.svg).
- Added [focused browser fixture test](../tests/test_student_final_paos_browser.js). Its synthetic IDs, credentials and ports are test fixtures only; application behavior contains no subject, student or petition-specific conditions.

No changes to database schema, approval routing, financial calculations, prerequisite/OCR processing, PAOS generation, stored documents or document authorization services.

## Existing authorization and privacy policy

The warning is caused by the existing `PAOS_STUDENT_FULL_DOCUMENT_DISTRIBUTION` deployment setting defaulting to `0`, rather than a missing icon or incomplete approval. The application requires the literal value `1` before releasing full-group PAOS documents to students.

A temporary loopback-only, random-header-protected diagnostic verified the **actual localhost XAMPP runtime**: `sapi=apache2handler`, database `evsu_petition_system`, `student_full_group_release=false`. The diagnostic was removed immediately. Both new SVG assets return HTTP 200 from Apache and match their source bytes.

The unchanged [PAOS service](../app/paos.php) requires an active student account, matching petition/group membership, approved petition and group, enrolled term, all five committed approval stages, paid group, finalized registry at V6/stage 5, and an intact stored PDF. The unchanged [document endpoint](../paos_document.php) independently enforces authorization for both modes and rejects student requests for historical revisions. Responses are private/no-store and document access is audited.

No full-group institutional release authorization has been provided during this task. A request for that authorization is pending. No approved student-specific release mode was identified in the existing service; no redacted document or policy exception was invented. The warning therefore remains in production until authorized release is configured. Once the existing policy permits release, the icons replace it automatically on subsequent requests.

## Actual test results

Tests used a new isolated database, `evsu_student_final_paos_20261203`, cloned from the prior synthetic approval fixture, with private copied document storage and separate sessions. No production approvals or payments were created.

| Check | Result |
| --- | --- |
| Authenticated Playwright MCP suite | **36 passed**, no JavaScript exceptions |
| Actual Eye click | New browser tab; HTTP 200; application/pdf; inline disposition |
| Actual Download click | PDF attachment, `PAOS-EVSU-PAOS-2026-000003-FINAL.pdf` |
| Existing six columns and Open | Preserved; two icons occupy the existing Action cell only |
| Dynamic batch handling | Two independently finalized groups, different student members, both authorized without application special cases |
| Pending/rejected petitions | No icons; pending final-document requests return HTTP 404 |
| Cross-student/group access | View and Download denied, HTTP 404 |
| Historical V1/V5 access | HTTP 404 for students |
| Anonymous request | HTTP 303 requiring login |
| Policy disabled | No icons; existing warning retained; both endpoints deny even a valid member with HTTP 404 |
| Additional mobile/keyboard checks | 3 passed: existing horizontal table scrolling exposes icons; Tab reaches Download; Enter downloads the PDF |
| Download integrity/content | 15 checks passed: stored hash and byte length match; PDF contains control number, V6, subject, units/formula amounts, instructor and all five recorded stakeholder names |
| Syntax/editor diagnostics | PHP syntax valid; no reported diagnostics in changed PHP, CSS or test script |
| Production integrity | Before/after fingerprints unchanged for groups, petitions, membership, approvals, PAOS registry/revisions, group assessments and payments |

The downloaded synthetic V6 hash is `0ba832a6f8ffa2d1e1bc61949cc0bce699620c4551280abceaa88c3bb40f6a4a` (140100 bytes), identical to its stored revision. No PDF was regenerated. The existing official renderer prints student names/numbers and allocations; it does not add email addresses. This task does not expand historical document content or disclose additional personal information.

Production regression observation: group 22 is approved, its registry is finalized at V6/stage 5. That observation alone is not claimed as successful student access. The available localhost Playwright tab redirects to Student Login; no authenticated production student View/Download click has been performed.

## Screenshot evidence

These first four screenshots are **authenticated isolated synthetic** sessions, not production acceptance evidence:

- [Desktop authorized icons](screenshots/student_final_paos/01_authorized_desktop.png)
- [Mobile existing table layout](screenshots/student_final_paos/02_authorized_mobile.png)
- [Policy-disabled warning](screenshots/student_final_paos/03_policy_disabled_desktop.png)
- [Mobile Action icons and keyboard focus](screenshots/student_final_paos/04_mobile_action_icons.png)
- [Actual localhost login requirement](screenshots/student_final_paos/05_localhost_login_required.png) — unauthenticated; input values masked.

Mobile retains the existing horizontally scrollable table; this task does not redesign its responsive behavior.

## Remaining acceptance steps

1. An authorized institutional administrator must confirm whether students may receive the complete group PDF containing other students' information. Only after explicit authorization, set `PAOS_STUDENT_FULL_DOCUMENT_DISTRIBUTION=1` through the existing administrator-controlled environment and verify the Apache runtime value. If policy disallows this, an approved student-specific release approach is required before access can be enabled.
2. Log in as a member student in the shared localhost tab; do not share the password in chat.
3. Open My Petitions. An approved, authorized V6 row should show Open, Eye and Download. Click Eye and verify the existing official V6 opens in a new tab; click Download and verify the final PDF attachment.
4. Confirm pending rows expose neither icon and another student's group URL is rejected. Preserve the existing institutional privacy decision during acceptance.

## Rollback

Revert only this task's two anchor replacements and scoped icon CSS; remove its two SVG assets if no longer referenced. Preserve prior working-tree changes in the same page. Do not reset entire files from Git. Protected pre-change copies are retained in the task's private directory under `/home/kean/evsu-student-final-paos-rmp0ro3s/source-before/`. No production database or document rollback is needed. No production release-policy setting was changed.

The isolated test servers are stopped after verification. Private synthetic downloads and test artifacts remain outside the web root. This report has an identical copy in `/home/kean/Documents/EVSU_Knowledge/`.
