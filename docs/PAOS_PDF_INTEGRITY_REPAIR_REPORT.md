# Group 21 PDF access repair — 2026-12-01

**Status: Partial (storage repaired and verified; production browser acceptance outstanding).** Scope: restore access to the registered V1 without generating another revision.

Apache logged a Group 21 `RuntimeException` at 02:54:25. CLI ran as `kean`; Apache is configured as `daemon`. The home directory was 0750; `evsu`, `uploads` and `paos` were owner-only 0700, and the file was 0600 without a daemon ACL. Even a legitimate read called the directory creation/writability checks. This explains the runtime difference. No missing backup or Windows path was involved.

The selected row is Group 21, `EVSU-PAOS-2026-000001`, current revision 1 in `evsu_petition_system`. The resolved private file is `/home/kean/.local/share/evsu/uploads/paos/c5e23b86244d702f4ca16981d12e7f0943813e30fa55130c.pdf`. `pdfinfo` parsed one 612 × 1008 pt page. Its 139,803 bytes hash to the registered `005c365c4d03433f33d0aaabc4b05fa8032778322f5a2d7d2a932b250002828d`.

**Changes:** `app/petitions.php` preserves the default writable upload check but allows resolution without a write requirement. `app/paos.php` separates opening existing storage from creation, retains containment and checksum checks, and rejects a redirected PAOS directory. On this host, named ACLs allow daemon traversal only on `/home/kean`, `.../share/evsu` and `uploads`, write/traverse in `uploads/paos` for generation, and read only on the registered PDF. Other users were not granted access. No production database writes or document changes. This report is the only new phase file.

**Verification:** A temporary localhost-only diagnostic (removed) ran the application lookup and file verifier through Apache: `uid=1 db=evsu_petition_system bytes=139803 match=yes`. Production unauthenticated endpoint returned 303. Successful production endpoint requests write audit rows, so authorized requests were tested against a disposable v24 restore with private session and PDF copies. Actual HTTP GETs for Accounting, Department Head and Super Admin returned 200 and byte-identical bodies, `application/pdf`, inline/attachment respectively, revision-specific filename and matching `X-PAOS-SHA256`. Student and Faculty each received 403 for both modes.

**Next:** verify presentation in an authorized browser during normal use. Preserve ACLs in storage backup/restore; run future generation under the service identity. A PDF newly created by an unrelated CLI owner with mode 0600 will need an explicit service-read ACL. Do not grant public access or regenerate V1.
