# Local PaddleOCR service

The service is bound to loopback and accepts authenticated JPEG/PNG requests only. It loads PP-OCRv5 Mobile once per process, uses CPU inference with at most four threads, and parses detected text boxes into preliminary academic rows. It does not make academic verification or eligibility decisions.

## Install only the service layer

Reuse the existing virtual environment at `/home/kean/evsu-ocr/.venv`. PaddlePaddle, PaddleOCR, PaddleX, and model weights are already installed. Only install the lightweight HTTP layer when absent:

```bash
/home/kean/evsu-ocr/.venv/bin/python -m pip install -r ocr_service/requirements-service.txt
```

## Configure and start

Set the same random 64-character hex token in the PHP `.env` and service environment as `PETITION_OCR_TOKEN`. Do not put it in Git.

```bash
cd /opt/lampp/htdocs/SMART-PETITION-BACKUP
export PETITION_OCR_TOKEN='(same token as PHP .env)'
export DISABLE_MODEL_SOURCE_CHECK=True
/home/kean/evsu-ocr/.venv/bin/python -m uvicorn ocr_service.app:app --host 127.0.0.1 --port 8001 --workers 1
```

Run one worker only. It owns the loaded CPU model. The default concurrency is one request, maximum image size is 5 MiB, maximum image area is 24 megapixels, and processing timeout is 120 seconds. Configure `OCR_CPU_THREADS`, `OCR_MAX_CONCURRENT`, `OCR_MAX_BYTES`, `OCR_MAX_PIXELS`, and `OCR_TIMEOUT_SECONDS` only when the server limits need adjustment.

The authenticated health endpoint is `GET http://127.0.0.1:8001/health`; image extraction is `POST http://127.0.0.1:8001/ocr` with multipart field `file` and `Authorization: Bearer <token>`. No endpoint listens on a LAN interface.

To select Paddle after acceptance tests, set `PETITION_OCR_ENGINE=paddle` and `PETITION_OCR_FALLBACK=1` in PHP `.env`. Tesseract remains the local fallback; PDFs with native text keep their current text-extraction path. Set `PETITION_OCR_ENGINE=tesseract` to roll back immediately.
