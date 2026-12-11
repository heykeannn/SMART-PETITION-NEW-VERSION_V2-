#!/usr/bin/env python3
"""Start the loopback-only Laravel Maya sandbox service from a private demo env."""

from pathlib import Path
import os
import re
import subprocess
import sys

PROJECT = Path(__file__).resolve().parents[1]
LARAVEL = PROJECT / "laravel"
PRIVATE_ROOT = Path("/home/kean/.local/share/evsu/payment_phase_9_3").resolve()


def parse_env(path: Path) -> dict[str, str]:
    values: dict[str, str] = {}
    for raw_line in path.read_text().splitlines():
        line = raw_line.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        key, value = line.split("=", 1)
        value = value.strip()
        if len(value) >= 2 and value[0] == value[-1] and value[0] in "\"'":
            value = value[1:-1]
        values[key.strip()] = value
    return values


def apply_public_sandbox_overlay(source: dict[str, str]) -> dict[str, str]:
    overlay_path = Path(os.environ.get("EVSU_MAYA_CREDENTIALS_FILE", "")).resolve()
    if not overlay_path.is_file() or not overlay_path.is_relative_to(PRIVATE_ROOT):
        print("Refused: set EVSU_MAYA_CREDENTIALS_FILE to a private Maya shared-sandbox overlay.", file=sys.stderr)
        raise SystemExit(2)
    if overlay_path.stat().st_mode & 0o077:
        print("Refused: Maya credential overlay permissions must be owner-only.", file=sys.stderr)
        raise SystemExit(2)
    overlay = parse_env(overlay_path)
    if (overlay.get("MAYA_ENABLED", "").lower() not in {"true", "1"}
        or overlay.get("MAYA_MODE") != "sandbox"
        or overlay.get("MAYA_BASE_URL") != "https://pg-sandbox.paymaya.com"
        or overlay.get("MAYA_LIVE_PAYMENTS_ENABLED", "true").lower() in {"true", "1"}
        or not overlay.get("MAYA_PUBLIC_KEY", "").startswith("pk-")
        or not overlay.get("MAYA_SECRET_KEY", "").startswith("sk-")
        or overlay["MAYA_PUBLIC_KEY"] == source.get("MAYA_PUBLIC_KEY")
        or overlay["MAYA_SECRET_KEY"] == source.get("MAYA_SECRET_KEY")):
        print("Refused: the private overlay must contain a distinct official sandbox pair and the fixed sandbox endpoint.", file=sys.stderr)
        raise SystemExit(2)
    source.update(overlay)
    return source


def main() -> int:
    env_path = Path(os.environ.get("EVSU_MAYA_DEMO_ENV", "")).resolve()
    if not env_path.is_file() or not env_path.is_relative_to(PRIVATE_ROOT):
        print("Refused: set EVSU_MAYA_DEMO_ENV to a private synthetic demo .env.", file=sys.stderr)
        return 2

    source = apply_public_sandbox_overlay(parse_env(env_path))
    secret = source.get("MAYA_SERVICE_SHARED_SECRET", "")
    public_key = source.get("MAYA_PUBLIC_KEY", "")
    secret_key = source.get("MAYA_SECRET_KEY", "")
    attempt_database = Path(source.get("MAYA_ATTEMPT_DATABASE", "")).resolve()
    if (source.get("APP_ENV") != "test"
        or re.fullmatch(r"evsu_phase9_3_demo_[a-f0-9]{10}", source.get("DB_DATABASE", "")) is None
        or source.get("MAYA_MODE") != "sandbox"
        or source.get("MAYA_ENABLED", "").lower() not in {"true", "1"}
        or source.get("MAYA_LIVE_PAYMENTS_ENABLED", "true").lower() in {"true", "1"}
        or not public_key.startswith("pk-") or not secret_key.startswith("sk-")
        or len(secret) < 32 or not attempt_database.is_relative_to(PRIVATE_ROOT)
        or attempt_database.is_relative_to(PROJECT)):
        print("Refused: Maya service requires sandbox-only credentials and private demo storage.", file=sys.stderr)
        return 2

    attempt_database.parent.mkdir(parents=True, exist_ok=True, mode=0o700)
    os.chmod(attempt_database.parent, 0o700)
    service_env = os.environ.copy()
    service_env.update({
        "APP_ENV": "local",
        "APP_URL": "http://127.0.0.1:8131",
        "APP_DEBUG": "false",
        "LOG_CHANNEL": "stderr",
        "CACHE_STORE": "file",
        "SESSION_DRIVER": "file",
        "DB_CONNECTION": "sqlite",
        "DB_DATABASE": str(PRIVATE_ROOT / "laravel-unused.sqlite"),
        "MAYA_ENABLED": "true",
        "MAYA_MODE": "sandbox",
        "MAYA_LIVE_PAYMENTS_ENABLED": "false",
        "MAYA_PUBLIC_KEY": public_key,
        "MAYA_SECRET_KEY": secret_key,
        "MAYA_SERVICE_SHARED_SECRET": secret,
        "MAYA_RETURN_URL": "http://127.0.0.1:8120/student/maya_return.php",
        "MAYA_ATTEMPT_DATABASE": str(attempt_database),
    })
    migrate = ["/opt/lampp/bin/php", "artisan", "migrate", "--database=maya_attempts", "--force", "--no-interaction"]
    try:
        subprocess.run(migrate, cwd=LARAVEL, env=service_env, check=True)
    except subprocess.CalledProcessError:
        print("Refused: isolated Maya attempt-store migration failed.", file=sys.stderr)
        return 1
    if attempt_database.exists():
        os.chmod(attempt_database, 0o600)

    print("Maya sandbox Laravel service listening on 127.0.0.1:8131; Ctrl+C stops it.", flush=True)
    return subprocess.call([
        "/opt/lampp/bin/php", "artisan", "serve", "--host=127.0.0.1", "--port=8131", "--no-reload",
    ], cwd=LARAVEL, env=service_env)


if __name__ == "__main__":
    raise SystemExit(main())
