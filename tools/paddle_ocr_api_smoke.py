"""Local-only HTTP benchmark; prints aggregates, never OCR text or grade values."""
from __future__ import annotations

import json
import os
import secrets
import subprocess
import sys
import time
import urllib.error
import urllib.request

import psutil


def request(url: str, token: str, method: str = "GET", body: bytes | None = None,
            content_type: str | None = None) -> tuple[int, dict]:
    headers = {"Authorization": f"Bearer {token}"}
    if content_type:
        headers["Content-Type"] = content_type
    req = urllib.request.Request(url, data=body, headers=headers, method=method)
    try:
        with urllib.request.urlopen(req, timeout=180) as response:
            return response.status, json.loads(response.read())
    except urllib.error.HTTPError as error:
        return error.code, {}


def multipart(payload: bytes, filename: str, mime: str) -> tuple[bytes, str]:
    boundary = "----paddle-" + secrets.token_hex(12)
    body = (f"--{boundary}\r\nContent-Disposition: form-data; name=\"file\"; filename=\"{filename}\"\r\n"
            f"Content-Type: {mime}\r\n\r\n").encode() + payload + f"\r\n--{boundary}--\r\n".encode()
    return body, f"multipart/form-data; boundary={boundary}"


def main() -> int:
    image_path = os.path.abspath(sys.argv[1])
    token = secrets.token_hex(32)
    env = os.environ.copy()
    env.update({"PETITION_OCR_TOKEN": token, "DISABLE_MODEL_SOURCE_CHECK": "True",
                "OCR_CPU_THREADS": "4", "OCR_MAX_CONCURRENT": "1"})
    cmd = [sys.executable, "-m", "uvicorn", "ocr_service.app:app", "--host", "127.0.0.1",
           "--port", "8001", "--workers", "1", "--no-access-log"]
    with open(os.devnull, "w") as quiet:
        process = subprocess.Popen(cmd, env=env, stdout=quiet, stderr=quiet)
        start = time.perf_counter()
        child = psutil.Process(process.pid)
        try:
            health = None
            while time.perf_counter() - start < 180:
                if process.poll() is not None:
                    raise RuntimeError("OCR service failed to start; details suppressed to protect documents")
                try:
                    status, health = request("http://127.0.0.1:8001/health", token)
                    if status == 200:
                        break
                except urllib.error.URLError:
                    pass
                time.sleep(.25)
            else:
                raise RuntimeError("OCR service model initialization exceeded 180 seconds")
            cold_start = time.perf_counter() - start
            unauthorized_status, _ = request("http://127.0.0.1:8001/health", "incorrect-token")
            invalid_body, invalid_type = multipart(b"invalid", "invalid.txt", "text/plain")
            invalid_status, _ = request("http://127.0.0.1:8001/ocr", token, "POST", invalid_body, invalid_type)
            large_body, large_type = multipart(b"x" * (5 * 1024 * 1024 + 1), "large.png", "image/png")
            large_status, _ = request("http://127.0.0.1:8001/ocr", token, "POST", large_body, large_type)

            def send_image() -> dict:
                name = os.path.basename(image_path)
                mime = "image/png" if name.lower().endswith(".png") else "image/jpeg"
                with open(image_path, "rb") as source:
                    data = source.read(5 * 1024 * 1024 + 1)
                if len(data) > 5 * 1024 * 1024:
                    raise RuntimeError("Fixture exceeds the service size ceiling")
                body, content_type = multipart(data, "fixture", mime)
                status, payload = request("http://127.0.0.1:8001/ocr", token, "POST", body,
                                          content_type)
                if status != 200:
                    raise RuntimeError(f"OCR endpoint returned HTTP {status}")
                return payload

            child.cpu_percent(None)
            before = child.memory_info().rss
            first = send_image()
            first_cpu_times = child.cpu_times()
            first_cpu = first_cpu_times.user + first_cpu_times.system
            first_wall = time.perf_counter()
            second = send_image()
            second_cpu_times = child.cpu_times()
            second_cpu = second_cpu_times.user + second_cpu_times.system
            second_wall = time.perf_counter()
            rows = first.get("rows", [])
            summary = {
                "service_authenticated": health.get("ok") is True,
                "invalid_token_status": unauthorized_status,
                "invalid_media_status": invalid_status,
                "oversize_status": large_status,
                "cold_start_seconds": round(cold_start, 2),
                "first_request_seconds": first.get("processing_seconds"),
                "warm_request_seconds": second.get("processing_seconds"),
                "text_regions": first.get("text_regions"),
                "parsed_rows": len(rows),
                "rows_with_grade": sum(bool(r.get("grade")) for r in rows),
                "rows_with_code_and_description": sum(bool(r.get("subject_code") and r.get("subject_description")) for r in rows),
                "rows_with_year_and_semester": sum(bool(r.get("academic_year") and r.get("semester")) for r in rows),
                "rss_before_first_request_mib": round(before / 1048576, 1),
                "rss_after_requests_mib": round(child.memory_info().rss / 1048576, 1),
                "cpu_utilization_two_requests_percent_one_core": round(max(0, (second_cpu-first_cpu) / max(.001, second_wall-first_wall) * 100), 1),
                "private_ocr_text_emitted": False,
            }
            print(json.dumps(summary, sort_keys=True))
            return 0
        finally:
            process.terminate()
            try:
                process.wait(timeout=10)
            except subprocess.TimeoutExpired:
                process.kill()
                process.wait()


if __name__ == "__main__":
    try:
        raise SystemExit(main())
    except Exception as error:
        print(f"benchmark_failed={type(error).__name__}", file=sys.stderr)
        raise SystemExit(1)
