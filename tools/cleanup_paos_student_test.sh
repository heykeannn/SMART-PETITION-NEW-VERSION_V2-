#!/usr/bin/env bash
# Safe teardown for the isolated PAOS temporary-student test environment.
#
# This script ONLY touches the dedicated disposable database, its isolated
# private upload directory, and temporary credential/session artifacts.
# It refuses to run if the target matches the configured production database.
set -euo pipefail

TEST_DB="evsu_paos_student_test_20261201"
TEST_DB_PREFIX="evsu_paos_student_test_"
UPLOAD_DIR="/tmp/opencode/paos-test-uploads"
SESSION_DIR="/tmp/opencode/paos-test-sessions"
CRED_FILE="/tmp/opencode/paos_test_password.txt"
FIXTURE_FILE="/tmp/opencode/paos_test_fixture.json"

ROOT="/opt/lampp/htdocs/SMART-PETITION-BACKUP"

# --- Hard safety guards -------------------------------------------------
if [[ "$TEST_DB" != "$TEST_DB_PREFIX"* ]]; then
  echo "Refusing: '$TEST_DB' is not a disposable test database name." >&2
  exit 1
fi
if [[ "$TEST_DB" == "evsu_petition_system" ]]; then
  echo "Refusing: target is the production database." >&2
  exit 1
fi
if [[ -f "$ROOT/.env" ]]; then
  CONFIGURED_DB="$(grep -E '^DB_DATABASE=' "$ROOT/.env" | head -1 | cut -d= -f2- | tr -d "\"'[:space:]")"
  if [[ -n "${CONFIGURED_DB:-}" && "$CONFIGURED_DB" == "$TEST_DB" ]]; then
    echo "Refusing: target database is the one configured in .env." >&2
    exit 1
  fi
fi

echo "This will permanently remove:"
echo "  - database: $TEST_DB"
echo "  - directory: $UPLOAD_DIR"
echo "  - session dir: $SESSION_DIR"
echo "  - credential/fixture files under /tmp/opencode"
echo
echo "Production database and its PAOS records are NOT touched."

if [[ "${1:-}" == "--dry-run" ]]; then
  echo "[dry-run] No changes made."
  exit 0
fi

# --- Drop the disposable database --------------------------------------
mysql -u root --batch -e "DROP DATABASE IF EXISTS \`$TEST_DB\`;"

# --- Remove isolated files ---------------------------------------------
rm -rf -- "$UPLOAD_DIR" "$SESSION_DIR"
rm -f -- "$CRED_FILE" "$FIXTURE_FILE"
rm -f -- /tmp/opencode/cj_student.txt /tmp/opencode/cj_dh.txt /tmp/opencode/paos-test-server.log
rm -f -- /tmp/opencode/s_*.html /tmp/opencode/s_*.txt /tmp/opencode/dh_*.html /tmp/opencode/dh_*.txt
rm -f -- /tmp/opencode/paos_download.pdf /tmp/opencode/grade_proof.pdf

echo "Cleanup complete. Test database '$TEST_DB' and isolated files removed."
