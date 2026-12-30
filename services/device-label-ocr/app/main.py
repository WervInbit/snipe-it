from __future__ import annotations

import asyncio
import hmac
import os
import time
from contextlib import asynccontextmanager

from fastapi import Depends, FastAPI, File, Header, HTTPException, Request, UploadFile, status

from .engine import InvalidImageError, PaddleOcrEngine

MAX_UPLOAD_BYTES = 5 * 1024 * 1024
ALLOWED_CONTENT_TYPES = {"image/jpeg", "image/png", "image/gif"}

# Photos are read one at a time; the others wait their turn, first come, first
# served. Every extra engine holds on to about 2 GB more.
CONCURRENCY = max(1, int(os.getenv("OCR_CONCURRENCY", "1")))
engines = [PaddleOcrEngine() for _ in range(CONCURRENCY)]


def service_token() -> str:
    """The bearer token: OCR_SERVICE_TOKEN, or the file OCR_SERVICE_TOKEN_FILE names (a Docker secret)."""
    value = os.getenv("OCR_SERVICE_TOKEN", "").strip()
    path = os.getenv("OCR_SERVICE_TOKEN_FILE", "").strip()
    if value and path:
        raise RuntimeError("Set only OCR_SERVICE_TOKEN or OCR_SERVICE_TOKEN_FILE, not both")
    if path:
        with open(path, encoding="utf-8") as handle:
            return handle.read().strip()
    return value


@asynccontextmanager
async def lifespan(application: FastAPI):
    if not service_token():
        raise RuntimeError("OCR_SERVICE_TOKEN or OCR_SERVICE_TOKEN_FILE is required")

    should_preload = os.getenv("OCR_PRELOAD", "true").lower() in {
        "1",
        "true",
        "yes",
        "on",
    }
    application.state.available_engines = asyncio.Queue()
    for engine in engines:
        if should_preload:
            await asyncio.to_thread(engine.warm_up)
        application.state.available_engines.put_nowait(engine)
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
    try:
        expected = service_token()
    except (OSError, RuntimeError):
        expected = ""
    if not expected:
        raise HTTPException(
            status_code=status.HTTP_503_SERVICE_UNAVAILABLE,
            detail="Service token is not configured",
        )

    supplied = authorization or ""
    wanted = f"Bearer {expected}"
    if not hmac.compare_digest(supplied.encode(), wanted.encode()):
        raise HTTPException(status_code=status.HTTP_401_UNAUTHORIZED, detail="Unauthorized")


async def sender_left(request: Request) -> bool:
    """Whether the app stopped waiting for this photo.

    After a photo-sized upload the server isn't listening to the connection any
    more. The first question makes it listen, the second one gets the answer.
    """
    if await request.is_disconnected():
        return True
    await asyncio.sleep(0.05)
    return await request.is_disconnected()


@app.get("/health")
async def health() -> dict[str, bool | int]:
    return {
        "ok": True,
        "model_loaded": all(engine.loaded for engine in engines),
        "workers": len(engines),
    }


@app.post("/v1/ocr", dependencies=[Depends(authorize)])
async def recognize(request: Request, image: UploadFile = File(...)) -> dict:
    if image.content_type not in ALLOWED_CONTENT_TYPES:
        raise HTTPException(status_code=422, detail="JPEG, PNG, or GIF required")

    contents = await image.read(MAX_UPLOAD_BYTES + 1)
    if not contents or len(contents) > MAX_UPLOAD_BYTES:
        raise HTTPException(status_code=413, detail="Image is empty or larger than 5 MB")

    started = time.perf_counter()
    available_engines = request.app.state.available_engines
    engine = await available_engines.get()
    try:
        if await sender_left(request):
            # Don't let the next photo wait for one that nobody waits for.
            raise HTTPException(status_code=499, detail="Client closed the request")
        recognized = await asyncio.to_thread(engine.recognize, contents)
    except InvalidImageError as exception:
        raise HTTPException(status_code=422, detail=str(exception)) from exception
    finally:
        available_engines.put_nowait(engine)

    return {
        "lines": recognized["lines"],
        "codes": recognized["codes"],
        "image": recognized["image"],
        "duration_ms": round((time.perf_counter() - started) * 1000),
    }
