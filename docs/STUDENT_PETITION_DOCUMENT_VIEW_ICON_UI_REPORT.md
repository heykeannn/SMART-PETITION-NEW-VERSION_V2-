# Student Petition Document View Icon UI Report

**Date:** 2026-12-06 (Asia/Manila)  
**Status:** Targeted UI change implemented; isolated preview rendering and file validation passed.

## Change

Only the Submitted Documents action inside the Student Petition Details modal changed. The Download text link is replaced by a compact eye-icon button that opens a protected preview in a new tab. It has the exact accessible label, native title, and hover/focus tooltip **“View Document”**.

The icon uses the existing Accounting View SVG (`assets/icons/accounting/paos-view.svg`) and the Accounting action button treatment: 34×34px button, maroon icon, maroon hover background, visible keyboard focus, and tooltip. No modal dimensions, layout, status badge, spacing, or other controls were changed.

## Secure preview and preserved download

- `document.php` keeps its existing role and ownership checks before handling either response mode. Student access still requires that the document's petition belongs to the authenticated student; Department Head access retains its department check.
- The default `document.php?id=…` behavior remains the existing octet-stream attachment download for other modules.
- The new `view=1` mode uses the same authorized document row and private storage path. It responds inline only for a supported PDF, PNG, or JPG whose database MIME type, detected MIME type, extension, stored size, SHA-256, and file structure agree.
- Inline responses use a fixed filename, `X-Content-Type-Options: nosniff`, a restrictive sandbox Content Security Policy, same-origin resource policy, no referrer, and private no-store caching. PDF headers/trailer and image dimensions are checked; image previews retain the existing 24-megapixel limit.
- HTML/text disguised as a supported file, unsupported extensions, malformed files, and hash/size mismatches are rejected. The original download endpoint path and response branch were not removed or changed for callers that do not request `view=1`.

## Modified files

- `app/petition_detail_fragment.php` — changes only the modal document action to the accessible new-tab preview link.
- `assets/css/student_myPetition.css` — adds compact Accounting-style eye button, icon mask, focus state, and tooltip styling.
- `document.php` — adds the opt-in inline preview response after the pre-existing authorization checks; ordinary downloads stay unchanged.
- `app/document_preview.php` — validates supported stored files and streams the constrained inline response.
- `tests/test_document_preview.php` — checks accepted PDF/PNG/JPG files and rejected active text disguised as PDF, hash mismatch, and unsupported file type.
- `docs/STUDENT_PETITION_DOCUMENT_VIEW_ICON_UI_REPORT.md` — this report.
- `docs/screenshots/student_petition_document_view_icon_synthetic.png` and `docs/screenshots/student_petition_document_preview_synthetic.png` — synthetic browser evidence.

No schema, petition workflow, OCR, payment, PAOS, or approval changes were made.

## Verification

| Check | Result |
| --- | --- |
| PHP syntax: `document.php`, `app/document_preview.php`, modal fragment, preview test | Pass |
| `php tests/test_document_preview.php` | Pass — valid PDF, PNG, JPG accepted; disguised active text, mismatched SHA-256, and unsupported type rejected |
| Eye icon asset and CSS mask in same-origin browser page | Pass — Accounting eye SVG loaded, button measured 34×34px |
| Accessible label/title/tooltip values | Pass — each is `View Document`; hover tooltip became visible |
| View button opens new browser tab | Pass — Playwright opened the preview in a separate tab |
| Inline preview HTTP headers | Pass — HTTP 200, `application/pdf`, `Content-Disposition: inline`, sandbox CSP, `nosniff`, no-store, fixed filename |
| PDF browser rendering | Pass — Chromium's PDF viewer rendered the generated synthetic PDF in the new tab |
| Existing download behavior | Preserved in the default `document.php?id=…` branch; no other module's download link or route was changed |
| Authenticated student/cross-student document test | Not run — shared browser had no authenticated student session; existing role, ownership, and department authorization checks remain before preview dispatch |

The browser preview used a generated synthetic PDF and the same validation/streaming helper used by `document.php`. It did not use a live student's petition or file. The authenticated route's cross-student denial was source-checked but not exercised in a signed-in browser during this pass.

## Screenshots

- [Submitted Documents with View icon](./screenshots/student_petition_document_view_icon_synthetic.png) — synthetic filename only; SHA-256 `860d613058d0f30e312d253a97f026e8a75ef35d91df4d96275d874047ad5dec`.
- [Secure inline PDF preview](./screenshots/student_petition_document_preview_synthetic.png) — generated synthetic PDF; SHA-256 `19ed104a13ab6fd836a93f081413f6de4b28c9b7dd5ba07a965390ac61f46e32`.

## Report copy

An identical copy is saved in the Obsidian Development vault at `04 - Development/STUDENT_PETITION_DOCUMENT_VIEW_ICON_UI_REPORT.md`. Both report hashes are included in the completion response.
