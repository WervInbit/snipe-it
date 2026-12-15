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
        lambda contents: {
            "lines": [{"text": "Serial: 5CD142FFM3", "confidence": 0.99, "box": []}],
            "image": {"width": 10, "height": 10, "rotation": 0},
        },
    )
    with TestClient(main.app) as client:
        response = client.post(
            "/v1/ocr",
            headers={"Authorization": "Bearer test-token"},
            files={"image": ("label.png", image_bytes(), "image/png")},
        )

    assert response.status_code == 200
    assert response.json()["lines"][0]["text"] == "Serial: 5CD142FFM3"
    assert response.json()["image"] == {"width": 10, "height": 10, "rotation": 0}
    assert isinstance(response.json()["duration_ms"], int)


def test_boxes_map_back_onto_the_uploaded_photo() -> None:
    # A box at x 10-30, y 5-15 in a straightened 100x40 image.
    box = [[10, 5], [30, 5], [30, 15], [10, 15]]
    to_upload = main.PaddleOcrEngine.to_upload_coordinates

    assert to_upload(box, 0, 100, 40) == [[10, 5], [30, 5], [30, 15], [10, 15]]
    # Upside-down upload, same size.
    assert to_upload(box, 180, 100, 40) == [[90, 35], [70, 35], [70, 25], [90, 25]]
    # Upload turned clockwise: 40 wide, 100 high.
    assert to_upload(box, 90, 40, 100) == [[35, 10], [35, 30], [25, 30], [25, 10]]
    # Upload turned counter-clockwise: 40 wide, 100 high.
    assert to_upload(box, 270, 40, 100) == [[5, 90], [5, 70], [15, 70], [15, 90]]
    # Malformed points are dropped, values are clamped to the photo.
    assert to_upload([[1], "x", [500, -3]], 0, 100, 40) == [[100, 0]]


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
