# Super Admin PAOS Actions UI Report

**Date:** 2026-12-06 (Asia/Manila)  
**Status:** Targeted Super Admin registry UI update implemented and verified.

## Changes

- The Super Admin PAOS registry row now uses the existing Accounting-style History, View, and Download icon buttons. It reuses the existing Accounting SVG masks, `paos_icon_button`, `paos_accounting_actions`, and tooltip styles. The three actions remain in one horizontal row.
- The visible `Edit PAOS` row button was removed. The existing hidden correction-request modal, POST handler, audit behavior, and underlying service remain in place; no editing permissions or backend behavior were changed.
- The `Back to Dashboard` link is omitted on the Super Admin PAOS Documents page only. The existing Super Admin sidebar remains in place.
- The Super Admin PAOS page gets a scoped gutter matching Accounting's PAOS layout, so the heading begins at the same inset after removing the Back link. At desktop both use 30px padding; at 390px they use the same `15px 12px 28px` padding.

History, View, and Download continue to use their existing endpoints, group IDs, view/download modes, optional version parameters, and `paos_can_view()` visibility check. View continues opening a new tab with `rel="noopener"`.

The Status column, header, sidebar, search section, registry table, Accounting branch, and other stakeholder branches were not changed by this Super Admin-specific update. No database, PAOS generation/revision, financial, approval, or Phase 9.2 candidate changes were made.

## Modified files

- `paos_documents.php` — role-scoped Super Admin actions, Back-link condition, and page class; existing correction services and modal retained.
- `assets/css/paos.css` — adds only a Super Admin-scoped responsive page gutter rule matching the existing Accounting gutter. Existing Accounting declarations and rules are unchanged.
- `docs/SUPER_ADMIN_PAOS_ACTION_ICONS_UI_REPORT.md` — this report.
- `docs/screenshots/superadmin_paos_actions_synthetic.png` — browser capture using synthetic display data.

## Verification

| Check | Result |
| --- | --- |
| PHP syntax: `paos_documents.php` | Pass |
| Scoped `git diff --check` | Pass |
| Registry markup source check: no `js_edit_paos` button or Edit PAOS button in row markup | Pass |
| Super Admin Back-to-Dashboard condition | Pass; omitted for Super Admin and Accounting, retained for other roles |
| Super Admin page gutter compared with Accounting | Pass; heading inset/padding matches at 1280px and 390px viewports |
| History, View, Download icon count, SVGs, labels, and tooltips | Pass in Playwright fixture |
| Button size, spacing, and row alignment | Pass — 34×34px each, 8px gaps, one horizontal row |
| Icon clicks and preserved URL parameters | Pass in Playwright fixture; expected history, `mode=view`, and `mode=download` targets were captured |
| Search section and Status column presence | Pass in the rendered UI fixture |
| Authenticated Super Admin document requests | Not run; the shared browser did not have an authenticated Super Admin session. Existing authorization checks and endpoint calls remain unchanged. |

Browser checks used a temporary synthetic page with group ID 42 and the actual project styles/icons. The test intercepted clicks to verify target URLs without opening real PAOS records. The temporary page was removed after testing.

## Screenshot

[Super Admin PAOS actions UI](./screenshots/superadmin_paos_actions_synthetic.png) — synthetic group data; SHA-256 `d59ceb3f18e392c45a27dcf82d3f629338beca807d1b502790829c0093b4e2af`.

## Report copy

An identical copy is saved in the Obsidian Development vault at `04 - Development/SUPER_ADMIN_PAOS_ACTION_ICONS_UI_REPORT.md`. Matching report hashes are provided in the completion response.
