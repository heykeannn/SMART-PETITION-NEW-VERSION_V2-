# Super Admin Edit Subject Modal Position Fix

## Change

The dashboard's universal `margin: 0` reset overrode the native auto margins of the `#editDialog` dialog, placing it at the viewport's upper-left corner. Added scoped CSS for `.edit-dialog` to use fixed viewport positioning, zero insets, and auto margins. Kept its existing 720 px width, header, colors, fields, buttons, and spacing. Limited the dialog and form to the dynamic viewport height and made only the body scroll; the header and footer remain visible.

The editor remains a separate native dialog opened with `showModal()` after the Manage Subject dialog, so its backdrop and content stay above the parent dialog. No prerequisite logic, subject management behavior, or subject/prerequisite records were changed.

## Rendered verification

Using an isolated synthetic Super Admin fixture, opened **Manage Subject → Prerequisites → Edit Prerequisites** in Chromium and checked the rendered dialog:

| Viewport | Editor bounds | Result |
| --- | --- | --- |
| 1440 × 900 | x=360, y=42, 720 × 816 | Centered; full form visible |
| 375 × 667 | x=19, y=15, 337 × 637 | Centered; body scrolls, header/footer visible |
| 320 × 568 | x=19, y=15, 282 × 538 | Centered; body scrolls, header/footer visible |
| 900 × 400 | x=90, y=15, 720 × 370 | Centered; body scrolls, header/footer visible |

Both dialogs matched `:modal`; the editor was the topmost hit target over the parent backdrop. Screenshots: `/home/kean/.local/share/evsu/all_available_subjects_20261206/edit_subject_modal_desktop.png` and `edit_subject_modal_mobile.png` in the same directory.
