#!/usr/bin/env python3
"""Start an isolated synthetic Smart Petition copy on loopback."""

from pathlib import Path
import os
import re
import subprocess
import sys

PRIVATE_ROOT = Path("/home/kean/.local/share/evsu/payment_phase_9_3").resolve()
PROJECT_ROOT = Path(__file__).resolve().parents[1]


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


def apply_public_sandbox_overlay(values: dict[str, str]) -> dict[str, str]:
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
        or overlay["MAYA_PUBLIC_KEY"] == values.get("MAYA_PUBLIC_KEY")
        or overlay["MAYA_SECRET_KEY"] == values.get("MAYA_SECRET_KEY")):
        print("Refused: the private overlay must contain a distinct official sandbox pair and the fixed sandbox endpoint.", file=sys.stderr)
        raise SystemExit(2)
    values.update(overlay)
    return values


def main() -> int:
    demo = Path(os.environ.get("EVSU_MAYA_DEMO_ROOT", "")).resolve()
    env_path = demo / ".env"
    if not demo.is_dir() or not demo.is_relative_to(PRIVATE_ROOT) or not env_path.is_file():
        print("Refused: set EVSU_MAYA_DEMO_ROOT to the private Maya presentation copy.", file=sys.stderr)
        return 2
    values = apply_public_sandbox_overlay(parse_env(env_path))
    if (values.get("APP_ENV") != "test"
        or re.fullmatch(r"evsu_phase9_3_demo_[a-f0-9]{10}", values.get("DB_DATABASE", "")) is None
        or values.get("MAYA_MODE") != "sandbox"
        or values.get("MAYA_ENABLED", "").lower() not in {"true", "1"}
        or values.get("MAYA_LIVE_PAYMENTS_ENABLED", "true").lower() in {"true", "1"}
        or not Path(values.get("UPLOAD_DIR", "")).resolve().is_relative_to(PRIVATE_ROOT)):
        print("Refused: Maya demo requires a separate synthetic database and private upload storage.", file=sys.stderr)
        return 2

    values["APP_URL"] = "http://127.0.0.1:8120"
    values["SESSION_SECURE"] = "0"
    values["GPC_ACCOUNTING_APPROVAL_REQUIRED"] = "1"
    session_dir = demo / "sessions"
    session_dir.mkdir(mode=0o700, exist_ok=True)
    os.chmod(session_dir, 0o700)
    upload_tmp_dir = Path(values["UPLOAD_DIR"]).resolve().parent / "php-upload-tmp"
    if not upload_tmp_dir.is_relative_to(PRIVATE_ROOT) or upload_tmp_dir.is_relative_to(demo):
        print("Refused: PHP upload temporary storage must remain private and outside the app root.", file=sys.stderr)
        return 2
    upload_tmp_dir.mkdir(mode=0o700, parents=True, exist_ok=True)
    os.chmod(upload_tmp_dir, 0o700)
    if upload_tmp_dir.stat().st_mode & 0o077 or not os.access(upload_tmp_dir, os.W_OK):
        print("Refused: PHP upload temporary storage must be owner-only and writable.", file=sys.stderr)
        return 2
    php = "/opt/lampp/bin/php"
    identity_check = [php, "-r", 'require "app/config.php"; $name=(string)db()->query("SELECT DATABASE()")->fetchColumn(); if($name!==env("DB_DATABASE") || !preg_match("/^evsu_phase9_3_demo_[a-f0-9]{10}$/D",$name)){fwrite(STDERR,"identity guard refused\\n"); exit(9);} echo "isolated database identity verified\\n";']
    demo_env = os.environ.copy()
    demo_env.update(values)
    check = subprocess.run(identity_check, cwd=PROJECT_ROOT, env=demo_env, capture_output=True, text=True)
    if check.returncode != 0:
        print("Refused: the demo database identity could not be verified.", file=sys.stderr)
        return 2
    print("Current-source synthetic Smart Petition demo listening on 127.0.0.1:8120; Ctrl+C stops it.", flush=True)
    return subprocess.call([
        php,
        "-d", f"session.save_path={session_dir}",
        "-d", "session.gc_maxlifetime=1800",
        "-d", "session.cookie_httponly=1",
        "-d", "session.cookie_samesite=Lax",
        "-d", f"upload_tmp_dir={upload_tmp_dir}",
        "-S", "127.0.0.1:8120",
        "-t", str(PROJECT_ROOT),
        str(PROJECT_ROOT / "tools/dev_router.php"),
    ], cwd=PROJECT_ROOT, env=demo_env)


if __name__ == "__main__":
    raise SystemExit(main())
