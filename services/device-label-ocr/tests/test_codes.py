from __future__ import annotations

from types import SimpleNamespace

import cv2
import numpy as np
import zxingcpp

from app import codes

HP_TEXT = "5CD1234567,2X8A5EA#ABH,HP ProBook 450 G8,1y1y0y"


def drawn(text: str, code_format: zxingcpp.BarcodeFormat, scale: int) -> np.ndarray:
    return np.array(zxingcpp.create_barcode(text, code_format).to_image(scale=scale))


def photo(*parts: tuple[np.ndarray, int, int], size: tuple[int, int] = (1200, 1600)) -> np.ndarray:
    """A light grey photo (BGR) with the given pictures at (left, top)."""
    gray = np.full(size, 225, dtype=np.uint8)
    for part, left, top in parts:
        gray[top:top + part.shape[0], left:left + part.shape[1]] = part
    return cv2.cvtColor(gray, cv2.COLOR_GRAY2BGR)


def test_reads_a_square_code_and_stripes() -> None:
    square = drawn("DEMO-SQUARE", zxingcpp.BarcodeFormat.DataMatrix, 6)
    stripes = drawn("DEMO1234XY", zxingcpp.BarcodeFormat.Code128, 4)[:120]
    old_stripes = drawn("DEMO39", zxingcpp.BarcodeFormat.Code39, 4)[:120]
    found = codes.read_codes(photo((square, 100, 100), (stripes, 100, 500), (old_stripes, 100, 800)), [])

    assert sorted(found, key=lambda code: code["text"]) == [
        {"format": "DataMatrix", "text": "DEMO-SQUARE"},
        {"format": "Code128", "text": "DEMO1234XY"},
        {"format": "Code39", "text": "DEMO39"},
    ]


def test_a_photo_without_codes_gives_none() -> None:
    assert codes.read_codes(photo(), []) == []
    assert codes.read_codes(photo(size=(40, 60)), []) == []


def test_stops_looking_once_hps_square_code_was_read(monkeypatch) -> None:
    calls = []
    read = zxingcpp.read_barcodes
    monkeypatch.setattr(codes.zxingcpp, "read_barcodes", lambda *a, **k: calls.append(1) or read(*a, **k))
    square = drawn(HP_TEXT, zxingcpp.BarcodeFormat.DataMatrix, 6)

    assert codes.read_codes(photo((square, 200, 200)), []) == [{"format": "DataMatrix", "text": HP_TEXT}]
    assert len(calls) == 1


def test_lets_hps_extra_mark_through_but_no_code_that_failed_its_check(monkeypatch) -> None:
    def code(symbology, text, error=None):
        kind = None if error is None else SimpleNamespace(type=error)
        return SimpleNamespace(symbology=symbology, text=text, valid=error is None, error=kind)

    square, stripes = zxingcpp.BarcodeFormat.DataMatrix, zxingcpp.BarcodeFormat.Code128
    monkeypatch.setattr(codes.zxingcpp, "read_barcodes", lambda *a, **k: [
        code(square, HP_TEXT + "\x1e\x04", zxingcpp.ErrorType.Format),
        code(square, "MISREAD,2X8A5EA#ABH,", zxingcpp.ErrorType.Checksum),
        code(stripes, "MISREAD", zxingcpp.ErrorType.Format),
        code(stripes, "MISREAD", zxingcpp.ErrorType.Checksum),
        code(square, "", zxingcpp.ErrorType.Format),
    ])

    assert codes.read_codes(photo(), []) == [{"format": "DataMatrix", "text": HP_TEXT}]


def test_reads_stripes_whichever_way_the_photo_was_taken() -> None:
    stripes = drawn("DEMO1234XY", zxingcpp.BarcodeFormat.Code128, 4)[:120]
    image = photo((stripes, 550, 540))
    for turn in (0, 10, 90, 180, 270):
        matrix = cv2.getRotationMatrix2D((800, 600), turn, 1)
        turned = cv2.warpAffine(image, matrix, (1600, 1200), borderMode=cv2.BORDER_REPLICATE)

        assert codes.read_codes(turned, []) == [{"format": "Code128", "text": "DEMO1234XY"}], turn


def test_stripes_only_count_when_a_second_look_reads_the_same(monkeypatch) -> None:
    corners = {name: SimpleNamespace(x=x, y=y) for name, x, y in (
        ("top_left", 400, 500), ("top_right", 900, 500), ("bottom_right", 900, 560), ("bottom_left", 400, 560),
    )}

    def reader(*looks: str):
        """Finds stripes in the photo, and reads `looks` one by one when it looks again at their spot."""
        looks = iter(looks)

        def read(picture, **settings):
            text = next(looks, "") if picture.shape[0] == codes.SPOT_HEIGHT else "DEMO1234XY"
            return [SimpleNamespace(
                symbology=zxingcpp.BarcodeFormat.Code128, text=text, valid=True, error=None,
                position=SimpleNamespace(**corners),
            )]

        return read

    monkeypatch.setattr(codes, "_whole_photo", lambda gray: iter([gray]))
    for looks, counts in (
        (("DEMO1234XY", "DEMO1234XY"), True),
        (("", "DEMO1234XY", "DEMO1234XZ", "DEMO1234XY"), True),
        (("DEMO1234XY",), False),
        (("DEMO1234XZ", "DEMO1234XZ"), False),
        ((), False),
    ):
        monkeypatch.setattr(codes.zxingcpp, "read_barcodes", reader(*looks))

        assert codes.read_codes(photo(), []) == ([{"format": "Code128", "text": "DEMO1234XY"}] if counts else []), looks


def poor_photo(turn: float) -> tuple[np.ndarray, list[list[float]]]:
    """Faint, grainy stripes under a serial line, turned by `turn` degrees; also the line's box."""
    stripes = drawn("DEMO1234XY", zxingcpp.BarcodeFormat.Code128, 4)[:90].astype(np.float32)
    clean = np.full((1200, 1600), 150, dtype=np.float32)
    clean[620:710, 500:500 + stripes.shape[1]] = 90 + stripes * 60 / 255
    matrix = cv2.getRotationMatrix2D((800, 600), turn, 1)
    turned = cv2.warpAffine(clean, matrix, (1600, 1200), borderMode=cv2.BORDER_REPLICATE)
    grain = np.random.default_rng(3).normal(0, 22, turned.shape)
    gray = np.clip(cv2.GaussianBlur(turned, (0, 0), 1.2) + grain, 0, 255).astype(np.uint8)
    box = cv2.transform(np.float32([[[500, 550], [900, 550], [900, 590], [500, 590]]]), matrix)[0]
    return cv2.cvtColor(gray, cv2.COLOR_GRAY2BGR), box.tolist()


def test_reads_faint_tilted_stripes_beside_the_serial_line_only() -> None:
    # Too slanted to read from the whole photo.
    for turn in (25, -20, 110):
        image, box = poor_photo(turn)
        serial = {"text": "S/N: DEM01234XY", "confidence": 0.9, "box": box}

        assert codes.read_codes(image, []) == [], turn
        assert codes.read_codes(image, [dict(serial, text="Made in Testland")]) == [], turn
        assert codes.read_codes(image, [serial]) == [{"format": "Code128", "text": "DEMO1234XY"}], turn


def test_serial_wordings_point_at_stripes() -> None:
    for text in ("Serial: X", "SERIAL NO.", "S/N: X", "SN X", "S.N. X", "Ser. No. X", "Serie nr X", "Serienummer X",
                 "Seriennummer X", "N° de série X", "Service Tag X", "SN5CD1234567"):
        assert codes.SERIAL_WORDING.search(text), text
    for text in ("HSN-Q27C", "P/N: X", "Made in China", "Snapdragon"):
        assert not codes.SERIAL_WORDING.search(text), text


def test_odd_line_boxes_are_skipped() -> None:
    for box in ([], [[1, 1]] * 4, [[1, 1], [2, 1], [2, 1], [1, 1]], [[0, 0], [1500, 0], [1500, 1], [0, 1]]):
        assert codes.read_codes(photo(), [{"text": "SN: X", "confidence": 0.9, "box": box}]) == []


def test_a_failure_keeps_the_text_that_was_read(monkeypatch, caplog) -> None:
    def broken(*arguments, **settings):
        raise RuntimeError("reader failed")

    monkeypatch.setattr(codes.zxingcpp, "read_barcodes", broken)

    assert codes.read_codes(photo(), []) == []
    assert "Reading the codes on a label failed" in caplog.text
