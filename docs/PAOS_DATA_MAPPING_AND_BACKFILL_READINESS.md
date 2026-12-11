# Academic mapping and backfill readiness — 2026-12-01

**Status: Blocked for production mapping/backfill.** Objective: identify source gaps before any financial assessment or historical generation. Read-only joins covered groups, subjects, terms, memberships, semester enrollments, student academic profiles, curriculum definitions, instructor assignments, approvals and assessments. New file: this report. No code or database changes in this phase.

|Group / subject|Term; catalog units|Enrolled members / linked student curricula|Assigned employee; approval prefix|Issued amount / PAOS|
|---|---|---:|---|---|
|12 IT 343A, IT Electives|2024–25 second; 3|1 / 0|13; Head only|39,960.00, legacy hourly 54 hours / none|
|13 CCNA 323, Connecting Networks|2024–25 second; 3|2 / 0|10; all five|16,200.00, legacy hourly 36 hours / none|
|21 IT 383A, Systems Integration and Architecture 2|2024–25 second; 3|2 / 0|13; Head only|No assessment / V1|

All three group curriculum subject IDs are NULL. Each instructor assignment records assigning employee 1 and a timestamp. Group 12 remains under review; 13 is approved; 21 remains under review. Groups 4 and 9 are cancelled and are not candidates for new assessments. Enrollment proves term participation, not curriculum membership.

**Conflict:** the 2020 Board Resolution 76 curriculum has an IT 383A entry titled *Mobile Application Development and Emerging Technologies*, with two lecture and three lab hours. Same code, different title, mixed components: this is not a verified classification for Group 21. No exact-code definition was returned for 12 or 13. Do not use catalog units alone, substitute a title match, or pick either multiplier. Authoritative student curriculum assignments, approved subject equivalences and Accounting's mixed-component rule are needed. Existing classification checks reject missing or mixed sources.

**Historical policy:** retain the two issued assessments and committed approval history. For any proposed backfill, first produce a read-only per-group manifest of eligible roster at each event, instructor provenance, actual signing officers/timestamps, issued shares, payment evidence, missing data, existing control and versions. Require Registrar/Accounting approval of provenance, numbering/date and treatment of missing evidence. Dry-run on a clone, check group/control and approval uniqueness, compare existing hashes, require explicit operator authorization and an audit record. An approved historical group is not permission to replay approvals. No historical PAOS generated.
