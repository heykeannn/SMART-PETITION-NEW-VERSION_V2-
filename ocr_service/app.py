"""Private, local-only PaddleOCR service for academic evidence images."""
from __future__ import annotations

import asyncio
import hmac
import io
import os
import re
import threading
import time
from contextlib import asynccontextmanager
from typing import Any

os.environ.setdefault("PADDLE_PDX_DISABLE_MODEL_SOURCE_CHECK", "True")
os.environ.setdefault("DISABLE_MODEL_SOURCE_CHECK", "True")

import numpy as np
from fastapi import FastAPI, File, Header, HTTPException, UploadFile
from PIL import Image, UnidentifiedImageError
from paddleocr import PaddleOCR

MAX_BYTES = int(os.getenv("OCR_MAX_BYTES", str(5 * 1024 * 1024)))
MAX_PIXELS = int(os.getenv("OCR_MAX_PIXELS", "24000000"))
MAX_CONCURRENT = max(1, int(os.getenv("OCR_MAX_CONCURRENT", "1")))
OCR_TIMEOUT_SECONDS = max(60, int(os.getenv("OCR_TIMEOUT_SECONDS", "120")))
TOKEN = os.getenv("PETITION_OCR_TOKEN", "")
OCR: PaddleOCR | None = None
GATE = threading.BoundedSemaphore(MAX_CONCURRENT)


@asynccontextmanager
async def lifespan(_: FastAPI):
    global OCR
    if not TOKEN or len(TOKEN) < 32:
        raise RuntimeError("PETITION_OCR_TOKEN must be configured with at least 32 characters")
    OCR = PaddleOCR(
        device="cpu",
        text_detection_model_name=os.getenv("OCR_DET_MODEL", "PP-OCRv5_mobile_det"),
        text_recognition_model_name=os.getenv("OCR_REC_MODEL", "PP-OCRv5_mobile_rec"),
        use_doc_orientation_classify=False,
        use_doc_unwarping=False,
        use_textline_orientation=False,
        cpu_threads=max(1, min(4, int(os.getenv("OCR_CPU_THREADS", "2")))),
        enable_mkldnn=False,
    )
    yield
    OCR = None


app = FastAPI(title="EVSU Local Academic OCR", version="1.0.0", lifespan=lifespan)


def authorize(authorization: str | None) -> None:
    if not authorization or not authorization.startswith("Bearer ") or not hmac.compare_digest(authorization[7:], TOKEN):
        raise HTTPException(status_code=401, detail="Unauthorized")


def normalize_code(value: str) -> str:
    return re.sub(r"[^A-Z0-9]", "", value.upper())


def semester_from(text: str) -> str:
    m = re.search(r"\b(first|second|third|1st|2nd|3rd|summer|midyear)\s*(?:semester|term|class)?\b", text, re.I)
    if not m:
        m = re.search(r"\bsem(?:ester)?\s*[:.]?\s*([123])\b", text, re.I)
    if not m:
        return ""
    token = m.group(1).lower()
    return {"first":"First Semester", "1st":"First Semester", "1":"First Semester",
            "second":"Second Semester", "2nd":"Second Semester", "2":"Second Semester",
            "third":"Third Semester", "3rd":"Third Semester", "3":"Third Semester",
            "summer":"Summer", "midyear":"Summer"}.get(token, "")


def result_arrays(result: Any) -> tuple[list[str], list[float], list[Any]]:
    data = getattr(result, "json", {})
    if isinstance(data, str):
        import json
        data = json.loads(data)
    if isinstance(data, dict) and isinstance(data.get("res"), dict):
        data = data["res"]
    if not isinstance(data, dict):
        return [], [], []
    texts = data.get("rec_texts", []) or []
    scores = data.get("rec_scores", []) or []
    boxes = data.get("rec_polys", data.get("dt_polys", data.get("rec_boxes", []))) or []
    return [str(x) for x in texts], [float(x) for x in scores], list(boxes)


def parse_rows(words: list[dict[str, Any]]) -> list[dict[str, Any]]:
    if not words:
        return []
    heights = sorted(max(1, w["bottom"] - w["top"]) for w in words)
    tolerance = max(3, min(18, int(heights[len(heights)//2] * .6)))
    words.sort(key=lambda w: (w["cy"], w["left"]))
    lines: list[dict[str, Any]] = []
    for word in words:
        if lines and abs(word["cy"] - lines[-1]["cy"]) <= tolerance:
            line = lines[-1]
            line["words"].append(word)
            centers = sorted(w["cy"] for w in line["words"])
            line["cy"] = centers[len(centers)//2]
            line["top"] = min(line["top"], word["top"])
        else:
            lines.append({"cy": word["cy"], "top": word["top"], "words": [word]})
    for line in lines:
        line["words"].sort(key=lambda w: w["left"])
        line["text"] = " ".join(w["text"] for w in line["words"])

    headers = []
    for i, line in enumerate(lines):
        cols: dict[str, float] = {}
        for word in line["words"]:
            token = re.sub(r"[^a-z.]", "", word["text"].lower())
            key = {"grade":"grade", "comp":"completion", "comp.":"completion", "code":"code",
                   "sec":"section", "sec.":"section", "description":"description"}.get(token)
            if key:
                cols[key] = word["cx"]
        if all(k in cols for k in ("grade", "code", "description")) and cols["grade"] < cols["code"] < cols["description"]:
            headers.append({"line": i, **cols})
    if not headers:
        return []

    year = semester = ""
    context: list[tuple[str, str]] = []
    for line in lines:
        found_year = re.search(r"\b(20\d{2}\s*[-–/]\s*20\d{2})\b", line["text"])
        found_semester = semester_from(line["text"])
        if found_year:
            year = re.sub(r"\s+", "", found_year.group(1)).replace("–", "-").replace("/", "-")
        if found_semester:
            semester = found_semester
        context.append((year, semester))

    rows: list[dict[str, Any]] = []
    active = [h for h in headers]
    for i, line in enumerate(lines):
        header = next((h for h in reversed(active) if h["line"] < i), active[0])
        x_grade_code = (header["grade"] + header["code"]) / 2
        x_code_section = (header["code"] + header.get("section", header["description"])) / 2
        x_section_desc = ((header.get("section", header["code"]) + header["description"]) / 2)
        buckets: dict[str, list[dict[str, Any]]] = {k: [] for k in ("grade", "completion", "code", "section", "description")}
        has_comp = "completion" in header
        for word in line["words"]:
            x = word["cx"]
            if has_comp and x < (header["grade"] + header["completion"]) / 2:
                buckets["grade"].append(word)
            elif has_comp and x < (header["completion"] + header["code"]) / 2:
                buckets["completion"].append(word)
            elif not has_comp and x < x_grade_code:
                buckets["grade"].append(word)
            elif x < x_code_section:
                buckets["code"].append(word)
            elif "section" in header and x < x_section_desc:
                buckets["section"].append(word)
            else:
                buckets["description"].append(word)
        code = " ".join(w["text"] for w in buckets["code"]).strip()
        compact = normalize_code(code)
        if not re.search(r"[A-Z]", code, re.I) or not re.search(r"\d", code) or len(compact) < 3:
            continue
        grade_values = [re.sub(r",", ".", m.group(0)).upper() for w in buckets["grade"]
                        for m in [re.match(r"^(?:\d{1,3}(?:[.,]\d{1,2})?|INC|DRP|PASS(?:ED)?|FAIL(?:ED)?)$", w["text"], re.I)] if m]
        # Portal course/term banners can be bucketed as a long code when a
        # table header is cropped. They are not academic records; retain
        # incomplete course rows unless the line itself identifies metadata.
        is_term_metadata = (re.search(r"\b(?:course|AY)\b", line["text"], re.I) is not None
                            and re.search(r"\b(?:sem(?:ester)?|term)\b", line["text"], re.I) is not None)
        if is_term_metadata and not grade_values:
            continue
        unique_grades = sorted(set(grade_values))
        confidence = sum(w["confidence"] for k in buckets for w in buckets[k]) / max(1, sum(len(v) for v in buckets.values()))
        yr, sem = context[i]
        rows.append({"academic_year": yr, "semester": sem,
                     "grade": unique_grades[0] if len(unique_grades) == 1 else "",
                     "completion_grade": " ".join(w["text"] for w in buckets["completion"]).strip(),
                     "subject_code": code, "section": " ".join(w["text"] for w in buckets["section"]).strip(),
                     "subject_description": " ".join(w["text"] for w in buckets["description"]).strip(),
                     "confidence": round(confidence * 100, 1),
                     "review_status": "pending_authorized_review" if len(unique_grades) == 1 and buckets["description"] else "incomplete_or_ambiguous"})
    return rows


def infer(image: np.ndarray) -> dict[str, Any]:
    started = time.perf_counter()
    assert OCR is not None
    result = list(OCR.predict(image))
    words: list[dict[str, Any]] = []
    for page in result:
        texts, scores, boxes = result_arrays(page)
        for i, text in enumerate(texts):
            if i >= len(boxes):
                continue
            points = np.asarray(boxes[i]).reshape(-1, 2)
            left, top = points.min(axis=0).tolist()
            right, bottom = points.max(axis=0).tolist()
            words.append({"text": text, "confidence": scores[i] if i < len(scores) else 0.0,
                          "left": left, "top": top, "right": right, "bottom": bottom,
                          "cx": (left+right)/2, "cy": (top+bottom)/2})
    rows = parse_rows(words)
    return {"engine": "PaddleOCR PP-OCRv5 Mobile", "text_regions": len(words),
            "processing_seconds": round(time.perf_counter()-started, 3), "rows": rows,
            "text": "\n".join(w["text"] for w in sorted(words, key=lambda w: (w["top"], w["left"])))}


@app.get("/health")
def health(authorization: str | None = Header(default=None)) -> dict[str, Any]:
    authorize(authorization)
    return {"ok": OCR is not None, "engine": "PP-OCRv5_mobile", "device": "cpu", "concurrency": MAX_CONCURRENT}


@app.post("/ocr")
async def ocr_image(file: UploadFile = File(...), authorization: str | None = Header(default=None)) -> dict[str, Any]:
    authorize(authorization)
    if file.content_type not in ("image/jpeg", "image/png"):
        raise HTTPException(status_code=415, detail="Only JPEG and PNG images are supported")
    data = await file.read(MAX_BYTES + 1)
    if not data or len(data) > MAX_BYTES:
        raise HTTPException(status_code=413, detail="File is empty or exceeds the configured size limit")
    try:
        with Image.open(io.BytesIO(data)) as image:
            if image.format not in ("JPEG", "PNG"):
                raise HTTPException(status_code=415, detail="File content is not JPEG or PNG")
            width, height = image.size
            if width < 1 or height < 1 or width * height > MAX_PIXELS:
                raise HTTPException(status_code=413, detail="Image dimensions exceed the configured limit")
            image.verify()
        with Image.open(io.BytesIO(data)) as image:
            array = np.asarray(image.convert("RGB"))
    except UnidentifiedImageError:
        raise HTTPException(status_code=415, detail="Image content could not be decoded")
    acquired = await asyncio.to_thread(GATE.acquire, True, 0)
    if not acquired:
        raise HTTPException(status_code=429, detail="OCR capacity is busy; retry shortly")
    release_here = True
    try:
        task = asyncio.create_task(asyncio.to_thread(infer, array))
        try:
            return await asyncio.wait_for(asyncio.shield(task), timeout=OCR_TIMEOUT_SECONDS)
        except asyncio.TimeoutError:
            # A Python worker thread cannot be cancelled. Keep its slot reserved until it exits.
            release_here = False
            task.add_done_callback(lambda _: GATE.release())
            raise HTTPException(status_code=504, detail="OCR processing timed out")
    finally:
        if release_here:
            GATE.release()
