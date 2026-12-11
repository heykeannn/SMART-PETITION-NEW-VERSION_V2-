# Accounting PAOS Document Action Icons Report

**Date:** 2026-12-02  
**Scope:** Actions column in the Accounting PAOS Documents registry

## Modified files

- `paos_documents.php`
- `assets/css/paos.css`
- `assets/icons/accounting/paos-history.svg`
- `assets/icons/accounting/paos-view.svg`
- `assets/icons/accounting/paos-download.svg`
- `assets/icons/accounting/LICENSE`

## Changes performed

- Accounting registry rows now show icon-only Version History, View PAOS, and Download PAOS anchors. Their URLs, group IDs, view target behavior, and download behavior are unchanged.
- The existing `paos_can_view()` gate still controls whether action links are rendered. The generation-failed “last good version” link still points at the current last-good version and now has a descriptive accessible name.
- Non-Accounting roles retain their existing text links and action layout. The superadmin correction action is unchanged.
- The action buttons use 34 × 34px boxes with 18 × 18px icons, 8px spacing, a 6px radius, white background, maroon icon/border styling, maroon hover background, white hover icon, and 150ms transitions.
- `aria-label` and `data-tooltip` labels identify each action. CSS tooltips appear on hover and keyboard focus; `:focus-visible` adds an outline.
- Accounting actions use a non-wrapping flex row. The action cell reserves 146px, enough for three 34px buttons, two 8px gaps, and existing horizontal cell padding; this is narrower than the text links it replaces.
- Icons render from local SVG masks. No new external CDN, icon font, or JavaScript dependency was added.

## Icon assets and sources

No matching Accounting action icons existed, and no existing History/Eye/Download SVGs were reused. The three SVGs were saved in the existing role-folder pattern at `assets/icons/accounting/`.

- `paos-history.svg` uses Lucide’s `timeline` icon, whose official icon page includes “history” as a tag: [Lucide timeline icon](https://lucide.dev/icons/timeline), [official timeline SVG source](https://raw.githubusercontent.com/lucide-icons/lucide/main/icons/timeline.svg).
- `paos-view.svg`: [official Lucide eye SVG](https://raw.githubusercontent.com/lucide-icons/lucide/main/icons/eye.svg).
- `paos-download.svg`: [official Lucide download SVG](https://raw.githubusercontent.com/lucide-icons/lucide/main/icons/download.svg).
- `assets/icons/accounting/LICENSE` preserves the Lucide ISC license and included Feather-derived MIT notice, copied from the project’s existing Lucide icon notice. The upstream license is [Lucide LICENSE](https://github.com/lucide-icons/lucide/blob/main/LICENSE).

## Validation results

- `php -l paos_documents.php`: **PASS** — no syntax errors.
- All three required local SVG files exist and parse as valid XML.
- Local Apache checks returned **HTTP 200** with `image/svg+xml` for all three icon assets. Playwright also observed the History SVG request return HTTP 200.
- Source inspection confirms history/view/download URLs and existing authorization conditions are preserved; non-Accounting text actions remain in their role branch.
- Source inspection confirms the Accounting flex row has `flex-wrap: nowrap` and the specified 8px gap. Its three buttons occupy 118px before cell padding, fitting within the 146px cell minimum.

## Browser validation and limitations

Playwright MCP was available, but there was no authenticated Accounting session. Navigating to `paos_documents.php` redirected to Employee Login, so the rendered registry row could not be inspected. The three icon masks, actual button colors/sizes, tooltip visibility on hover/focus, and action-row alignment were not visually verified in the authenticated page. Desktop/mobile overflow was not measured. No PAOS document was opened, downloaded, generated, or changed.

## Final status

**Implementation complete; authenticated browser visual validation pending.** No permissions, approval logic, financial computation, database records, or PAOS generation behavior were changed.
