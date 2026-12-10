from __future__ import annotations

import io

from fastapi.testclient import TestClient
from PIL import Image

from app import main


def image_bytes() -> bytes:
    output = io.BytesIO()
    Image.new("RGB", (10, 10), "white").save(output, format="PNG")
    return output.getvalue()


def test_ocr_contract(monkeypatch) -> None:
    monkeypatch.setenv("OCR_PRELOAD", "false")
    monkeypatch.setenv("OCR_SERVICE_TOKEN", "test-token")
    monkeypatch.setattr(
        main.engines[0],
        "recognize",
        lambda contents: [{"text": "Serial: 5CD142FFM3", "confidence": 0.99, "box": []}],
    )
    with TestClient(main.app) as client:
        response = client.post(
            "/v1/ocr",
            headers={"Authorization": "Bearer test-token"},
            files={"image": ("label.png", image_bytes(), "image/png")},
        )

    assert response.status_code == 200
    assert response.json()["lines"][0]["text"] == "Serial: 5CD142FFM3"
    assert isinstance(response.json()["duration_ms"], int)


def test_rejects_non_image(monkeypatch) -> None:
    monkeypatch.setenv("OCR_PRELOAD", "false")
    monkeypatch.setenv("OCR_SERVICE_TOKEN", "test-token")
    with TestClient(main.app) as client:
        response = client.post(
            "/v1/ocr",
            headers={"Authorization": "Bearer test-token"},
            files={"image": ("label.txt", b"not an image", "text/plain")},
        )

    assert response.status_code == 422


def test_requires_bearer_token(monkeypatch) -> None:
    monkeypatch.setenv("OCR_PRELOAD", "false")
    monkeypatch.setenv("OCR_SERVICE_TOKEN", "test-token")
    with TestClient(main.app) as client:
        response = client.post(
            "/v1/ocr",
            files={"image": ("label.png", image_bytes(), "image/png")},
        )

    assert response.status_code == 401
