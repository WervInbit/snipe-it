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
            "lines": [{"text": "Serial: DEMO1234XY", "confidence": 0.99, "box": []}],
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
    assert response.json()["lines"][0]["text"] == "Serial: DEMO1234XY"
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


def test_phone_photo_limits_detection_and_preserves_original_coordinates() -> None:
    class Detector:
        def predict(self, *, input, text_det_limit_type, text_det_limit_side_len):
            assert input.shape == (2048, 1536, 3)
            assert text_det_limit_type == "max"
            assert text_det_limit_side_len == 1536
            return [{
                "rec_texts": ["SN: TEST123"],
                "rec_scores": [0.98],
                "rec_polys": [[[100, 1800], [600, 1800], [600, 1900], [100, 1900]]],
            }]

    image = io.BytesIO()
    Image.new("RGB", (1536, 2048), "white").save(image, format="JPEG")
    engine = main.PaddleOcrEngine()
    engine._ocr = Detector()
    result = engine.recognize(image.getvalue())
    assert result["image"] == {"width": 1536, "height": 2048, "rotation": 0}
    assert result["lines"][0]["box"][2] == [600, 1900]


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


def test_reads_the_token_from_a_secret_file(monkeypatch, tmp_path) -> None:
    secret = tmp_path / "ocr_token"
    secret.write_text("file-token\n", encoding="utf-8")
    monkeypatch.setenv("OCR_PRELOAD", "false")
    monkeypatch.delenv("OCR_SERVICE_TOKEN", raising=False)
    monkeypatch.setenv("OCR_SERVICE_TOKEN_FILE", str(secret))
    monkeypatch.setattr(
        main.engines[0],
        "recognize",
        lambda contents: {"lines": [], "image": {"width": 10, "height": 10, "rotation": 0}},
    )
    with TestClient(main.app) as client:
        wrong = client.post(
            "/v1/ocr",
            headers={"Authorization": "Bearer test-token"},
            files={"image": ("label.png", image_bytes(), "image/png")},
        )
        right = client.post(
            "/v1/ocr",
            headers={"Authorization": "Bearer file-token"},
            files={"image": ("label.png", image_bytes(), "image/png")},
        )

    assert wrong.status_code == 401
    assert right.status_code == 200


def test_refuses_to_start_with_two_token_sources(monkeypatch, tmp_path) -> None:
    secret = tmp_path / "ocr_token"
    secret.write_text("file-token", encoding="utf-8")
    monkeypatch.setenv("OCR_PRELOAD", "false")
    monkeypatch.setenv("OCR_SERVICE_TOKEN", "test-token")
    monkeypatch.setenv("OCR_SERVICE_TOKEN_FILE", str(secret))

    try:
        with TestClient(main.app):
            pass
    except RuntimeError as error:
        assert "not both" in str(error)
    else:
        raise AssertionError("the service started with two token sources")
