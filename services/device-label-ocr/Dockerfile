# Internal device-label OCR service for Snipe-IT. See docs/device-label-ocr.md.
#
# Public-repository rules for this file: no secrets, hostnames, addresses or
# site tuning. The bearer token (OCR_SERVICE_TOKEN) and all tuning arrive as
# environment variables at runtime.
#
# The OCR models are downloaded and converted while the image is built, so the
# running container needs no network access, no writable model volume and no
# first-start download. A given image therefore always runs the same models,
# which keeps label qualification results reproducible.

# Pinned to the base the qualified image was built from.
ARG PYTHON_IMAGE=python:3.12-slim-bookworm@sha256:44cf1793efa7c7a476bb0f2cff81443f4a072c90c1cb127e2924933daa3e8c64
FROM ${PYTHON_IMAGE}

ARG OCR_DETECTION_MODEL=PP-OCRv6_small_det
ARG OCR_RECOGNITION_MODEL=PP-OCRv6_medium_rec
# Orientation classifiers (whole photo, and per text line). An empty value
# leaves that step out of the image and switches it off.
ARG OCR_DOC_ORIENTATION_MODEL=PP-LCNet_x1_0_doc_ori
ARG OCR_TEXTLINE_ORIENTATION_MODEL=PP-LCNet_x1_0_textline_ori

# Telemetry and phone-home switches are set below; the runtime network is
# isolated as well (see docker-compose.yml).
ENV PYTHONDONTWRITEBYTECODE=1 \
    PYTHONUNBUFFERED=1 \
    PIP_NO_CACHE_DIR=1 \
    PIP_DISABLE_PIP_VERSION_CHECK=1 \
    HOME=/opt/device-label-ocr \
    PADDLE_PDX_CACHE_HOME=/opt/device-label-ocr/paddlex \
    OCR_DETECTION_MODEL=${OCR_DETECTION_MODEL} \
    OCR_RECOGNITION_MODEL=${OCR_RECOGNITION_MODEL} \
    OCR_DOC_ORIENTATION_MODEL=${OCR_DOC_ORIENTATION_MODEL} \
    OCR_TEXTLINE_ORIENTATION_MODEL=${OCR_TEXTLINE_ORIENTATION_MODEL} \
    DO_NOT_TRACK=1 \
    HF_HUB_DISABLE_TELEMETRY=1 \
    PADDLE_PDX_DISABLE_MODEL_SOURCE_CHECK=True

# OpenMP runtime for Paddle; GLib and libGL for OpenCV pulled in by PaddleX.
RUN apt-get update \
    && apt-get install -y --no-install-recommends libgomp1 libglib2.0-0 libgl1 \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /srv/device-label-ocr

COPY requirements.in requirements.lock ./
# Every pip run in this build, including the ones PaddleX and the model
# converter start on their own, may install only the versions in
# requirements.lock.
ENV PIP_CONSTRAINT=/srv/device-label-ocr/requirements.lock
# Paddle2ONNX must be installed before the CPU high-performance plugin
# (OpenVINO / ONNX Runtime backends); both come through the PaddleX CLI.
RUN pip install -r requirements.in \
    && yes | paddlex --install paddle2onnx \
    && yes | paddlex --install hpi-cpu \
    && (command -v opt_in_out >/dev/null 2>&1 && opt_in_out --opt_out || true)

COPY app ./app

# Download, convert and warm the models once, at build time.
# Then prove the image holds exactly the locked package set: the conversion
# step is where unpinned packages used to slip in.
RUN mkdir -p /opt/device-label-ocr \
    && python -c "from app.engine import PaddleOcrEngine; PaddleOcrEngine().warm_up()" \
    && chmod -R a+rX /opt/device-label-ocr \
    && pip check \
    && pip freeze | LC_ALL=C sort -f > /opt/device-label-ocr-pip-freeze.txt \
    && grep -v -e '^#' -e '^$' requirements.lock | LC_ALL=C sort -f > /tmp/locked.txt \
    && diff -u /tmp/locked.txt /opt/device-label-ocr-pip-freeze.txt \
    && rm /tmp/locked.txt

# Runtime: no downloads, no hub access.
ENV HF_HUB_OFFLINE=1

RUN useradd --system --uid 10001 --no-create-home --home-dir /opt/device-label-ocr ocr
USER ocr
EXPOSE 8000

HEALTHCHECK --interval=30s --timeout=5s --start-period=180s --retries=3 \
    CMD ["python", "-c", "import json,sys,urllib.request; d=json.load(urllib.request.urlopen('http://127.0.0.1:8000/health', timeout=4)); sys.exit(0 if d.get('model_loaded') else 1)"]

# One process: the OCR engines live in-process and are shared through a queue.
CMD ["uvicorn", "app.main:app", "--host", "0.0.0.0", "--port", "8000", "--workers", "1", "--no-server-header"]
