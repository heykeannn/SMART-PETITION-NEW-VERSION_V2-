# Super Admin Instructor Rates UI Improvement

## Implementation

- Kept the six requested table columns and replaced each inline rate form with a compact **Edit** text button.
- Added one centered, responsive Edit Instructor Rate dialog with instructor details, current rate, prefilled new rate, optional reason, Cancel, Save Rate, and close control. The dialog uses the existing maroon modal header and button styling.
- Aligned search and Search Rates on desktop, stacked them on mobile, and kept wide tables scrollable inside their cards. Rate Change History remains in place with readable cell spacing.
- Kept the existing `save_instructor_rate()` service, authorization, CSRF check, amount validation, transaction, and audit history. A failed server validation reopens the dialog with the entered values and error. No formulas, schemas, payment history, PAOS documents, or published assessments were changed.

## Verification

Authenticated Chromium tests used a cloned **synthetic** database (`evsu_instructor_rates_ui_20261206`), separate from ongoing acceptance data:

- At 1440 × 900, 375 × 667, and 320 × 480, the modal was centered. The 320 × 480 dialog fit inside the viewport and scrolled internally. Search was horizontal on desktop and stacked on mobile; page content had no horizontal overflow.
- Negative input was blocked by browser validation. A value with three decimal places was rejected by the server, and the dialog reopened with the error and draft value.
- Saving `₱245.67` showed the new table rate and one Rate Change History row. Saving the same value again left history at one row. The isolated database contained one matching `instructor_rate_updated` audit row.
- An authenticated Accounting view displayed `₱245.67` as read-only, with no Edit button or rate update form.

Screenshots are stored at `/home/kean/.local/share/evsu/instructor_rates_ui_20261206/desktop_modal.png` and `mobile_modal.png`.
