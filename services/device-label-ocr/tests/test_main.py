from __future__ import annotations

import io
import threading
import time
from concurrent.futures import ThreadPoolExecutor

import cv2
import httpx
import numpy as np
import uvicorn
from fastapi.testclient import TestClient
from PIL import Image, ImageDraw, ImageFont
from uvicorn.protocols.http import h11_impl

from app import main
from app.engine import character_certainty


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
            "lines": [{"text": "Serial: DEMO1234XY", "confidence": 0.99, "box": [], "characters": None}],
            "codes": [{"format": "Code128", "text": "DEMO1234XY"}],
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
    assert response.json()["codes"] == [{"format": "Code128", "text": "DEMO1234XY"}]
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


def photo(width: int = 1536, height: int = 2048) -> bytes:
    image = io.BytesIO()
    Image.new("RGB", (width, height), "white").save(image, format="JPEG")
    return image.getvalue()


class Detector:
    """Stands in for PaddleOCR: one prepared result per detection pass."""

    def __init__(self, *results):
        self.results = list(results)
        self.calls = []

    def predict(self, *, input, text_det_limit_type, **settings):
        assert text_det_limit_type == "max"
        self.calls.append({"shape": input.shape, **settings})
        return [self.results[min(len(self.calls), len(self.results)) - 1]]


def line(text, confidence, left, top, right, bottom):
    return text, confidence, [[left, top], [right, top], [right, bottom], [left, bottom]]


def result(*lines, angle=0):
    return {
        "rec_texts": [text for text, _, _ in lines],
        "rec_scores": [confidence for _, confidence, _ in lines],
        "rec_polys": [box for _, _, box in lines],
        "doc_preprocessor_res": {"angle": angle},
    }


def test_phone_photo_limits_detection_and_preserves_original_coordinates(monkeypatch) -> None:
    monkeypatch.delenv("OCR_DETECTION_PASSES", raising=False)
    detector = Detector(result(line("SN: TEST123", 0.98, 100, 1800, 600, 1900)))
    engine = main.PaddleOcrEngine()
    engine._ocr = detector
    result_ = engine.recognize(photo())

    assert [call["shape"] for call in detector.calls] == [(2048, 1536, 3)] * 3
    assert [{k: v for k, v in call.items() if k != "shape"} for call in detector.calls] == [
        {"text_det_limit_side_len": 1536},
        {"text_det_limit_side_len": 2048},
        {"text_det_limit_side_len": 1536, "text_det_thresh": 0.2, "text_det_box_thresh": 0.5},
    ]
    assert result_["image"] == {"width": 1536, "height": 2048, "rotation": 0}
    # Every pass read the same line: it is returned once.
    assert len(result_["lines"]) == 1
    assert result_["lines"][0]["box"][2] == [600, 1900]


def test_passes_add_what_others_missed_and_keep_differing_readings(monkeypatch) -> None:
    monkeypatch.delenv("OCR_DETECTION_PASSES", raising=False)
    engine = main.PaddleOcrEngine()
    engine._ocr = Detector(
        result(line("Model", 0.97, 100, 900, 400, 980)),
        result(
            line("Model", 0.99, 102, 902, 398, 978),
            line("ProdID-2E9F9EA#ABH", 0.96, 100, 300, 900, 380),
        ),
        result(line("ProdID-2E9E9EA#ABH", 0.98, 104, 298, 902, 382)),
    )
    lines = engine.recognize(photo())["lines"]

    # Reading order: both readings of the top line (left to right within the
    # row), then "Model" once, with the better confidence.
    assert [entry["text"] for entry in lines] == [
        "ProdID-2E9F9EA#ABH",
        "ProdID-2E9E9EA#ABH",
        "Model",
    ]
    assert lines[2]["confidence"] == 0.99


def test_a_pass_that_turned_the_photo_differently_is_left_out(monkeypatch) -> None:
    monkeypatch.delenv("OCR_DETECTION_PASSES", raising=False)
    engine = main.PaddleOcrEngine()
    engine._ocr = Detector(
        result(line("SN: TEST123", 0.98, 100, 1800, 600, 1900)),
        result(line("Upside down", 0.90, 10, 10, 200, 60), angle=180),
        result(line("SN: TEST123", 0.97, 100, 1800, 600, 1900)),
    )
    output = engine.recognize(photo())

    assert [entry["text"] for entry in output["lines"]] == ["SN: TEST123"]
    assert output["image"]["rotation"] == 0


def test_one_detection_pass_when_configured(monkeypatch) -> None:
    monkeypatch.setenv("OCR_DETECTION_PASSES", "1")
    detector = Detector(result(line("SN: TEST123", 0.98, 100, 1800, 600, 1900)))
    engine = main.PaddleOcrEngine()
    engine._ocr = detector
    engine.recognize(photo())

    assert len(detector.calls) == 1


def post_label(client: TestClient):
    return client.post(
        "/v1/ocr",
        headers={"Authorization": "Bearer test-token"},
        files={"image": ("label.png", image_bytes(), "image/png")},
    )


def test_photos_are_read_one_at_a_time(monkeypatch) -> None:
    monkeypatch.setenv("OCR_PRELOAD", "false")
    monkeypatch.setenv("OCR_SERVICE_TOKEN", "test-token")
    busy, at_once = [], []

    def read(contents: bytes) -> dict:
        busy.append(True)
        at_once.append(len(busy))
        time.sleep(0.05)
        busy.pop()
        return {"lines": [], "codes": [], "image": {"width": 10, "height": 10, "rotation": 0}}

    assert len(main.engines) == 1
    monkeypatch.setattr(main.engines[0], "recognize", read)
    with TestClient(main.app) as client, ThreadPoolExecutor(4) as people:
        responses = list(people.map(lambda _: post_label(client), range(4)))

    assert [response.status_code for response in responses] == [200] * 4
    assert at_once == [1] * 4


def test_a_photo_whose_sender_left_does_not_hold_up_the_next(monkeypatch) -> None:
    """On a real server, which stops listening to a connection once a large piece of a photo came in."""
    monkeypatch.setenv("OCR_PRELOAD", "false")
    monkeypatch.setenv("OCR_SERVICE_TOKEN", "test-token")
    # From 64 KB on, and only if the last piece is that large. Here: always.
    monkeypatch.setattr(h11_impl, "HIGH_WATER_LIMIT", 0)
    read = []

    def recognize(contents: bytes) -> dict:
        read.append(contents[:1])
        time.sleep(0.6)
        return {"lines": [], "codes": [], "image": {"width": 10, "height": 10, "rotation": 0}}

    monkeypatch.setattr(main.engines[0], "recognize", recognize)
    server = uvicorn.Server(uvicorn.Config(main.app, host="127.0.0.1", port=0, http="h11", log_level="warning"))
    running = threading.Thread(target=server.run)
    running.start()
    try:
        while not server.started:
            assert running.is_alive()
            time.sleep(0.01)
        address = "http://127.0.0.1:%d/v1/ocr" % server.servers[0].sockets[0].getsockname()[1]

        def send(photo: bytes, patience: float) -> int | None:
            try:
                return httpx.post(
                    address,
                    headers={"Authorization": "Bearer test-token"},
                    files={"image": ("label.jpg", photo, "image/jpeg")},
                    timeout=patience,
                ).status_code
            except httpx.ReadTimeout:
                return None

        with ThreadPoolExecutor(3) as people:
            answers = []
            for photo, patience in ((b"1", 10), (b"2", 0.2), (b"3", 10)):
                answers.append(people.submit(send, photo, patience))
                time.sleep(0.1)
            assert [answer.result() for answer in answers] == [200, None, 200]
        assert read == [b"1", b"3"]
    finally:
        server.should_exit = True
        running.join()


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
        lambda contents: {"lines": [], "codes": [], "image": {"width": 10, "height": 10, "rotation": 0}},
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


def tilted_label(angle: float):
    """A photo of level text rows turned by `angle` degrees counter-clockwise.

    Returns the encoded photo and each row's box on it.
    """
    canvas = Image.new("RGB", (1600, 1000), "white")
    drawing = ImageDraw.Draw(canvas)
    font = ImageFont.load_default(size=44)
    rows = []
    for index, text in enumerate(["SERIAL NUMBER 5CD1234567", "PRODUCT 2X8A5EA#ABH", "MODEL PROBOOK 450 G8", "MADE IN TESTLAND 2026"]):
        top = 150 + index * 180
        drawing.text((200, top), text, fill="black", font=font)
        left, upper, right, lower = drawing.textbbox((200, top), text, font=font)
        rows.append([[left, upper], [right, upper], [right, lower], [left, lower]])
    pixels = np.asarray(canvas)[:, :, ::-1]
    height, width = pixels.shape[:2]
    matrix = cv2.getRotationMatrix2D((width / 2, height / 2), angle, 1.0)
    cos, sin = abs(matrix[0, 0]), abs(matrix[0, 1])
    size = (int(height * sin + width * cos + 0.5), int(height * cos + width * sin + 0.5))
    matrix[0, 2] += size[0] / 2 - width / 2
    matrix[1, 2] += size[1] / 2 - height / 2
    turned = cv2.warpAffine(pixels, matrix, size, borderValue=(255, 255, 255))
    boxes = [main.PaddleOcrEngine._affine(row, matrix) for row in rows]
    encoded = io.BytesIO()
    Image.fromarray(turned[:, :, ::-1]).save(encoded, format="PNG")
    return encoded.getvalue(), boxes, size


def test_tilt_is_measured_to_a_fraction_of_a_degree() -> None:
    for angle in (-6.0, 2.5, 7.0):
        photo_bytes, boxes, _ = tilted_label(angle)
        gray = np.asarray(Image.open(io.BytesIO(photo_bytes)).convert("L"))
        assert abs(main.PaddleOcrEngine.tilt(gray, boxes) + angle) <= 0.3


def test_tilt_needs_text() -> None:
    blank = np.full((400, 600), 255, dtype=np.uint8)
    assert main.PaddleOcrEngine.tilt(blank, [[[10, 10], [300, 10], [300, 40], [10, 40]]]) is None
    assert main.PaddleOcrEngine.tilt(blank, [[[10, 10], [300, 10], [300, 40], [10, 40]], [[10, 80], [300, 80], [300, 110], [10, 110]]]) is None


def boxed(text, confidence, box, angle=0):
    return {"rec_texts": [text], "rec_scores": [confidence], "rec_polys": [box], "doc_preprocessor_res": {"angle": angle}}


def test_a_tilted_photo_is_levelled_and_read_again(monkeypatch) -> None:
    monkeypatch.delenv("OCR_DETECTION_PASSES", raising=False)
    photo_bytes, boxes, (width, height) = tilted_label(6.0)
    first = {
        "rec_texts": ["PRODUCT 2X8A5EA#ABH", "MODEL PROBOOK 450 G8"],
        "rec_scores": [0.97, 0.96],
        "rec_polys": [boxes[1], boxes[2]],
        "doc_preprocessor_res": {"angle": 0},
    }
    # The levelled photo: the serial row is found there only.
    levelled = boxed("SERIAL NUMBER 5CD1234567", 0.95, [[200, 300], [900, 300], [900, 350], [200, 350]])
    detector = Detector(first, first, first, levelled, levelled, levelled)
    engine = main.PaddleOcrEngine()
    engine._ocr = detector
    output = engine.recognize(photo_bytes)

    assert len(detector.calls) == 6
    # The second reading ran on a larger, levelled photo.
    assert detector.calls[3]["shape"][:2] != detector.calls[0]["shape"][:2]
    assert output["image"] == {"width": width, "height": height, "rotation": 0}
    texts = [line["text"] for line in output["lines"]]
    assert sorted(texts) == ["MODEL PROBOOK 450 G8", "PRODUCT 2X8A5EA#ABH", "SERIAL NUMBER 5CD1234567"]
    # Lines of the first reading keep their place on the upload.
    product = next(line for line in output["lines"] if line["text"].startswith("PRODUCT"))
    assert np.allclose(product["box"], boxes[1], atol=1.0)
    # The levelled line lands on the upload, turned with the photo.
    serial = next(line for line in output["lines"] if line["text"].startswith("SERIAL"))
    assert all(0 <= x <= width and 0 <= y <= height for x, y in serial["box"])
    (x0, y0), (x1, y1) = serial["box"][0], serial["box"][1]
    assert abs(np.degrees(np.arctan2(y1 - y0, x1 - x0)) + 6.0) <= 0.5


def test_levelling_drops_a_first_reading_that_had_the_photo_the_wrong_way_round(monkeypatch) -> None:
    monkeypatch.delenv("OCR_DETECTION_PASSES", raising=False)
    photo_bytes, boxes, _ = tilted_label(6.0)
    # The orientation step took the tilted photo for a quarter turn; boxes
    # come back in that turned image, so map them there.
    width, height = Image.open(io.BytesIO(photo_bytes)).size
    turned = [main.PaddleOcrEngine.from_upload_coordinates(box, 270, width, height) for box in boxes]
    wrong = {
        "rec_texts": ["garbage one", "garbage two"],
        "rec_scores": [0.6, 0.6],
        "rec_polys": [turned[1], turned[2]],
        "doc_preprocessor_res": {"angle": 270},
    }
    levelled = boxed("PRODUCT 2X8A5EA#ABH", 0.97, [[200, 300], [900, 300], [900, 350], [200, 350]])
    engine = main.PaddleOcrEngine()
    engine._ocr = Detector(wrong, wrong, wrong, levelled, levelled, levelled)
    output = engine.recognize(photo_bytes)

    assert [line["text"] for line in output["lines"]] == ["PRODUCT 2X8A5EA#ABH"]
    assert output["image"]["rotation"] == 0


def test_one_pass_never_levels(monkeypatch) -> None:
    monkeypatch.setenv("OCR_DETECTION_PASSES", "1")
    photo_bytes, boxes, _ = tilted_label(6.0)
    first = {"rec_texts": ["A ROW", "B ROW"], "rec_scores": [0.9, 0.9], "rec_polys": [boxes[1], boxes[2]], "doc_preprocessor_res": {"angle": 0}}
    detector = Detector(first)
    engine = main.PaddleOcrEngine()
    engine._ocr = detector
    engine.recognize(photo_bytes)

    assert len(detector.calls) == 1


def test_upload_coordinates_round_trip() -> None:
    box = [[120.0, 40.0], [520.0, 60.0], [510.0, 140.0], [110.0, 120.0]]
    for rotation in (0, 90, 180, 270):
        straightened = main.PaddleOcrEngine.from_upload_coordinates(box, rotation, 800, 600)
        assert main.PaddleOcrEngine.to_upload_coordinates(straightened, rotation, 800, 600) == box


ALPHABET = ["blank", *"0123456789ABCabc -"]


def positions(*rows):
    """The text model's output for one line: per position the certainty of the characters named."""
    table = np.zeros((len(rows), len(ALPHABET)), dtype=np.float32)
    for index, row in enumerate(rows):
        for character, certainty in row.items():
            table[index, ALPHABET.index(character)] = certainty
    return table


def test_every_character_has_its_own_certainty_and_next_best() -> None:
    table = positions(
        {"blank": 0.99},
        {"6": 0.70, "5": 0.29},
        # The same character over two positions, then a gap and the same character again.
        {"1": 0.98, "7": 0.01},
        {"1": 0.99, "7": 0.01},
        {"blank": 0.97},
        {"1": 0.96, "A": 0.03},
    )
    assert character_certainty(table, ALPHABET) == [(0.7, "5", 0.29), (0.98, "7", 0.01), (0.96, "A", 0.03)]


def test_capital_and_small_letters_count_as_one_and_a_space_is_no_reading() -> None:
    table = positions({"C": 0.60, "c": 0.38, "0": 0.01}, {"8": 0.80, " ": 0.15, "B": 0.05})
    assert character_certainty(table, ALPHABET) == [(0.98, "0", 0.01), (0.8, "B", 0.05)]


def test_an_empty_line_has_no_characters() -> None:
    assert character_certainty(positions({"blank": 1.0}, {"blank": 1.0}), ALPHABET) == []


class Decode:
    """Stands in for PaddleX's step from model output to text."""

    character = ALPHABET

    def __call__(self, output, **settings):
        return self.texts, self.scores


def test_lines_carry_the_certainty_of_their_characters(monkeypatch) -> None:
    monkeypatch.setenv("OCR_DETECTION_PASSES", "1")
    engine = main.PaddleOcrEngine()
    decode = Decode()
    decode.texts, decode.scores = [" A6"], [0.85]
    table = positions({" ": 0.9}, {"A": 1.0}, {"6": 0.7, "5": 0.3})

    class Reader(Detector):
        def predict(self, **settings):
            engine._remembering(decode)([np.stack([table])])
            return super().predict(**settings)

    engine._ocr = Reader(result(line(" A6", 0.85, 100, 100, 300, 160), line("not decoded", 0.9, 100, 300, 300, 360)))
    lines = engine.recognize(photo())["lines"]

    # The space the text was cut off with is not in the characters either.
    assert lines[0]["text"] == "A6"
    assert lines[0]["characters"] == [(1.0, "", 0.0), (0.7, "5", 0.3)]
    assert lines[1]["characters"] is None


def test_a_photo_does_not_keep_the_certainty_of_the_one_before(monkeypatch) -> None:
    monkeypatch.setenv("OCR_DETECTION_PASSES", "1")
    engine = main.PaddleOcrEngine()
    engine._certainty["A6", 0.85] = [(1.0, "", 0.0), (0.7, "5", 0.3)]
    engine._ocr = Detector(result(line("A6", 0.85, 100, 100, 300, 160)))

    assert engine.recognize(photo())["lines"][0]["characters"] is None


def test_the_service_does_not_start_without_certainty_per_character(monkeypatch) -> None:
    engine = main.PaddleOcrEngine()
    engine._ocr = Detector(result(line("SERIAL NUMBER", 0.99, 40, 100, 600, 150)))

    try:
        engine.warm_up()
    except RuntimeError as error:
        assert "certainty" in str(error)
    else:
        raise AssertionError("the service started without certainty per character")
