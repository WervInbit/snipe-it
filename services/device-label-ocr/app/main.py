from __future__ import annotations

import asyncio
import hmac
import os
import time
from contextlib import asynccontextmanager

from fastapi import Depends, FastAPI, File, Header, HTTPException, UploadFile, status

from .engine import InvalidImageError, PaddleOcrEngine

MAX_UPLOAD_BYTES = 5 * 1024 * 1024
ALLOWED_CONTENT_TYPES = {"image/jpeg", "image/png", "image/gif"}

CONCURRENCY = max(1, int(os.getenv("OCR_CONCURRENCY", "2")))
engines = [PaddleOcrEngine() for _ in range(CONCURRENCY)]
available_engines: asyncio.Queue[PaddleOcrEngine] = asyncio.Queue()


@asynccontextmanager
async def lifespan(_: FastAPI):
    if not os.getenv("OCR_SERVICE_TOKEN", "").strip():
        raise RuntimeError("OCR_SERVICE_TOKEN is required")

    should_preload = os.getenv("OCR_PRELOAD", "true").lower() in {
        "1",
        "true",
        "yes",
        "on",
    }
    while not available_engines.empty():
        available_engines.get_nowait()
    for engine in engines:
        if should_preload:
            await asyncio.to_thread(engine.warm_up)
        available_engines.put_nowait(engine)
    yield


app = FastAPI(
    title="Device Label OCR",
    version="1.0.0",
    docs_url=None,
    redoc_url=None,
    openapi_url=None,
    lifespan=lifespan,
)


def authorize(authorization: str | None = Header(default=None)) -> None:
    expected = os.getenv("OCR_SERVICE_TOKEN", "").strip()
    if not expected:
        raise HTTPException(
            status_code=status.HTTP_503_SERVICE_UNAVAILABLE,
            detail="Service token is not configured",
        )

    supplied = authorization or ""
    wanted = f"Bearer {expected}"
    if not hmac.compare_digest(supplied.encode(), wanted.encode()):
        raise HTTPException(status_code=status.HTTP_401_UNAUTHORIZED, detail="Unauthorized")


@app.get("/health")
async def health() -> dict[str, bool | int]:
    return {
        "ok": True,
        "model_loaded": all(engine.loaded for engine in engines),
        "workers": len(engines),
    }


@app.post("/v1/ocr", dependencies=[Depends(authorize)])
async def recognize(image: UploadFile = File(...)) -> dict:
    if image.content_type not in ALLOWED_CONTENT_TYPES:
        raise HTTPException(status_code=422, detail="JPEG, PNG, or GIF required")

    contents = await image.read(MAX_UPLOAD_BYTES + 1)
    if not contents or len(contents) > MAX_UPLOAD_BYTES:
        raise HTTPException(status_code=413, detail="Image is empty or larger than 5 MB")

    started = time.perf_counter()
    engine = await available_engines.get()
    try:
        recognized = await asyncio.to_thread(engine.recognize, contents)
    except InvalidImageError as exception:
        raise HTTPException(status_code=422, detail=str(exception)) from exception
    finally:
        available_engines.put_nowait(engine)

    return {
        "lines": recognized["lines"],
        "image": recognized["image"],
        "duration_ms": round((time.perf_counter() - started) * 1000),
    }
