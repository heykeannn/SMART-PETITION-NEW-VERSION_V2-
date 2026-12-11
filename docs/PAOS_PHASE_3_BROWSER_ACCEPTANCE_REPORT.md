# PAOS Phase 3 — authenticated browser acceptance, 2026-12-01

**Status: Partial.** Document access, downloaded bytes, role boundaries and the six-revision workflow passed. A clean browser console/network run and full visual acceptance were not established.

## Environment and scope

Firefox 146.0.1 headless, controlled through WebDriver BiDi, accessed a loopback PHP staging server on port 18766. A newly named v24 restore received 025/026 after a database identity check. The web connection used a clone-scoped database user. Private uploads, PHP sessions, Firefox profile and downloads were separate from production. Cookies referenced server-side staging sessions for the cloned users; the browser exercised the real application authorization and HTTP endpoints. Password login and student OTP were not tested. Production remained at v24 with one version row on final read-only inspection. The temporary databases used for this run, user, processes and private browser artifacts were cleaned up.

## Files and regression

Reviewed the five preceding repair, consistency, workflow, mapping and final status reports. Tested `paos_document.php`, `paos_documents.php`, `department_head/view_petition.php`, `accounting/accounting_assessments.php`, shared PAOS assets and the existing workflow fixture through `tools/dev_router.php`. A private copy of `tests/test_paos_full_workflow_regression.php` deferred cleanup so the browser could inspect its result. The fixture passed on schema 26: Group 22 retained `EVSU-PAOS-2026-000002` from Head V1 through publication V2, paid Accounting approval V3, Campus Director V4, VPAA V5 and President V6. All six registered files passed their SHA-256 checks. Original Group 21 retained `EVSU-PAOS-2026-000001`, V1. No production workflow events or historical generation. Only this report was added to the project.

## Browser results by role

|Authenticated role|Group 21 (Head-approved)|Group 22 (finalized)|Additional browser evidence|
|---|---|---|---|
|Department Head|200 PDF|200 PDF|Registry, V1 PDF viewer and saved download passed|
|Accounting|200 PDF|200 PDF|Registry, V1 PDF viewer and saved download passed|
|Super Admin|200 PDF|200 PDF|Registry and correction request dialog opened and closed without submission|
|Campus Director, VPAA, President (each)|404|200 PDF|Endpoint withheld ineligible group and served finalized group|
|Student, Faculty (each)|403|403|No PDF content type returned|

## Desktop, mobile, PDF and controls

At **1440 × 850** and **390 × 850**, the registry for all three registry roles showed the searched control and twelve version-specific links (View and Download for six revisions). Document scroll width equaled viewport width on each registry, the Head review page and the Accounting assessment page. Both Close buttons hid their own notice at both widths. The Super Admin modal opened and closed at both widths. Profile dropdowns opened on both employee review pages. These are viewport and DOM measurements; button tap targets, visual contrast, every navigation link and physical-device readability were not manually reviewed.

Firefox loaded the Group 21 PDF viewer (`application/pdf`, PDF.js viewer container present) at both widths for Head and Accounting. An immediate navigation after a Download click initially interrupted the request; repeating the click without navigating saved both files successfully. Each was **139,803 bytes** with SHA-256 `005c365c4d03433f33d0aaabc4b05fa8032778322f5a2d7d2a932b250002828d`, matching the registered original. Both browser responses specified `attachment` with the V1 filename. PDF viewer initialization was tested; no pixel-level comparison of the official form was performed.

## Storage and authorization

The private tree is outside the document root. ACL inspection showed `daemon:-wx` on the PAOS directory (generation requires creation; directory listing is denied), `daemon:r--` on the existing PDF and no group/other access. The earlier report documents traverse-only parent ACLs. Directory write necessarily allows entry removal by the generator; the current shared Apache identity is not a read-only file vault. The public `/uploads/paos/<registered-key>` path returned 404 on Apache. No public mapping or permissive chmod was added. Browser denials and downloaded hashes support retention of the existing access and integrity checks. Error-body path disclosure was not separately asserted for every failure mode.

## Console, network and defects

BiDi recorded an external Font Awesome solid webfont fetch failure and a downloadable-font console error. It also reported interrupted logo, favicon and download requests during navigation. The staging server independently logged HTTP 200 for the logo; the download rerun is described above. Expected 403/404 responses from the authorization matrix are not asset failures. No confirmed missing local PAOS CSS/JS or module defect justified changing application code. A zero-error browser run is **not** claimed. No account design or permission changes were made.

## Production readiness and next phase

Core staging document access passed. Keep production migration gated on separate authorization, backup/restore verification and academic data readiness. Before signing off on browser presentation, repeat on the deployment network with font loading complete, review icons and button placement on a physical mobile device, and exercise sidebar navigation and role dashboards with normal interactive login. If external fonts consistently fail, evaluate an approved local font asset before changing styling.
