#!/usr/bin/env bash
# EVSU Smart Petitioned Subject Management System - Linux development server.
# Starts PHP's built-in server with a private, user-writable session store so
# CSRF tokens and logins survive between requests (the XAMPP /opt/lampp/temp
# directory is daemon:daemon 0700 and is not writable by the desktop user).
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PHP_BIN="${PHP_BIN:-/opt/lampp/bin/php}"
HOST="${EVSU_HOST:-127.0.0.1}"
PORT="${EVSU_PORT:-3000}"
SESSION_DIR="${EVSU_SESSION_DIR:-$HOME/.local/share/evsu/sessions}"
IDLE_SECONDS="${EVSU_SESSION_IDLE:-1800}"

if [ "$(id -u)" -eq 0 ]; then
  echo "Refusing to run the PHP development server as root." >&2
  exit 1
fi

if [ ! -x "$PHP_BIN" ]; then
  echo "PHP executable not found: $PHP_BIN" >&2
  exit 1
fi

mkdir -p "$SESSION_DIR"
chmod 700 "$SESSION_DIR"

if [ ! -f "$ROOT/.env" ]; then
  echo "Missing $ROOT/.env - restore it before starting the server." >&2
  exit 1
fi

# The application enforces this too; fail early with a clear message.
if ! "$PHP_BIN" -r '
  $env = [];
  foreach (file($argv[1], FILE_IGNORE_NEW_LINES) as $line) {
    $line = trim($line);
    if ($line === "" || $line[0] === "#" || !str_contains($line, "=")) continue;
    [$k, $v] = explode("=", $line, 2);
    $env[trim($k)] = trim($v, " \t\"\x27");
  }
  $dir = $env["UPLOAD_DIR"] ?? "";
  if ($dir === "" || !is_dir($dir) || !is_writable($dir)) {
    fwrite(STDERR, "UPLOAD_DIR is missing, not a directory, or not writable: $dir\n");
    exit(1);
  }
' "$ROOT/.env"; then
  echo "Fix UPLOAD_DIR in .env before starting." >&2
  exit 1
fi

if ! (exec 3<>/dev/tcp/127.0.0.1/3306) 2>/dev/null; then
  echo "WARNING: MariaDB is not reachable on 127.0.0.1:3306." >&2
  echo "         Start it with: sudo /opt/lampp/lampp start" >&2
fi

echo "EVSU dev server: http://localhost:${PORT}"
echo "Project root:    ${ROOT}"
echo "Session store:   ${SESSION_DIR}"
echo "Press Ctrl+C to stop."

exec "$PHP_BIN" \
  -d "session.save_path=${SESSION_DIR}" \
  -d "session.gc_maxlifetime=${IDLE_SECONDS}" \
  -d "session.cookie_httponly=1" \
  -d "session.cookie_samesite=Lax" \
  -S "${HOST}:${PORT}" \
  -t "$ROOT" \
  "$ROOT/tools/dev_router.php"
