"""Codes printed on a device label: HP's small square code and barcodes.

A square code repairs its own damage, so it is read right or not at all. The
check in stripes is weak or missing: on a poor photo a wrong text gets through
now and then. Stripes therefore only count when a second look at the same spot
reads the same text again. This module only reads the codes; the application
decides what they mean.
"""

from __future__ import annotations

import logging
import re
from collections.abc import Iterator
from typing import Any

import cv2
import numpy as np
import zxingcpp

logger = logging.getLogger(__name__)

SQUARE = zxingcpp.BarcodeFormat.DataMatrix
STRIPES = [zxingcpp.BarcodeFormat.Code128, zxingcpp.BarcodeFormat.Code39]

# HP's square code: serial, product number, name and warranty, with commas.
HP_LABEL = re.compile(r"[A-Z0-9]{8,14},[A-Z0-9]{5,8}#[A-Z0-9]{3},")

# A line that announces a serial number. It only decides where to look for
# stripes, so it is wider than the application's own list of wordings.
SERIAL_WORDING = re.compile(
    r"s[eé]ri(?:al|e)|ser\.?\s*n[or]|service\s*tag|(?<![a-z0-9])s\s*[./]?\s*n(?![a-z])",
    re.IGNORECASE,
)

# Stripes are looked for around the serial wording: this many line heights to
# the left, to the right, and above and below it, with the line enlarged or
# reduced to each of these heights in pixels.
LINE_HEIGHTS = (90, 60)
LEFT, RIGHT, ABOVE_AND_BELOW = 3, 14, 5
MAX_SERIAL_LINES = 3

# The second look at stripes: the spot cut out at these widths, and this many
# times the same text.
SPOT_WIDTHS = (900, 1400, 600, 2000)
SPOT_HEIGHT = 60
READ_AGAIN = 2


def read_codes(image: np.ndarray, lines: list[dict[str, Any]]) -> list[dict[str, str]]:
    """Read the codes on a label photo (BGR), in the order they were found.

    `lines` are the text lines read from the same photo, with their boxes in
    its pixels. A failure here never costs the text that was read.
    """
    found: dict[tuple[str, str], None] = {}
    try:
        gray = cv2.cvtColor(image, cv2.COLOR_BGR2GRAY)
        for picture in _whole_photo(gray):
            _collect(found, picture, picture, [SQUARE, *STRIPES])
            if any(HP_LABEL.match(text) for _, text in found):
                # Serial and product number are known; stripes add nothing.
                break
        else:
            for part, height in _around_serials(gray, lines):
                for clean in (_clean_stripes(part, height, 0.25), _clean_stripes(part, height, 0.9)):
                    _collect(found, clean, part, STRIPES)
    except (cv2.error, RuntimeError, ValueError):
        logger.exception("Reading the codes on a label failed")
    return [{"format": code_format, "text": text[:500]} for code_format, text in found][:50]


def _collect(
    found: dict[tuple[str, str], None],
    picture: np.ndarray,
    original: np.ndarray,
    formats: list[zxingcpp.BarcodeFormat],
) -> None:
    """Add the codes in a picture; `original` is the same picture, not cleaned."""
    for code, text in _read(picture, formats):
        key = (code.symbology.name, text)
        if key not in found and (code.symbology == SQUARE or _read_again(original, code, text)):
            found[key] = None


def _read(
    picture: np.ndarray, formats: list[zxingcpp.BarcodeFormat]
) -> Iterator[tuple[zxingcpp.Barcode, str]]:
    for code in zxingcpp.read_barcodes(
        picture, formats=formats, text_mode=zxingcpp.TextMode.Plain, return_errors=SQUARE in formats
    ):
        # HP closes its square code with one mark too many. The reader calls
        # that a format error, although the code's own check has passed. Any
        # other error means the code was not read.
        extra_mark = (
            code.symbology == SQUARE
            and code.error is not None
            and code.error.type == zxingcpp.ErrorType.Format
        )
        text = "".join(character for character in code.text if character.isprintable()).strip()
        if text and (code.valid or extra_mark):
            yield code, text


def _read_again(picture: np.ndarray, code: zxingcpp.Barcode, text: str) -> bool:
    """Whether the spot of a code, cut out level and in other sizes, reads the same."""
    corners = [code.position.top_left, code.position.top_right, code.position.bottom_right, code.position.bottom_left]
    first, second, third, fourth = np.float32([(corner.x, corner.y) for corner in corners])
    along = (second - first + third - fourth) / 2
    down = (fourth - first + third - second) / 2
    if np.linalg.norm(down) < np.linalg.norm(along) * 0.12:
        # Found on a few rows only: take a strip around them.
        middle = (first + second + third + fourth) / 4
        down = np.float32([-along[1], along[0]]) * 0.12
        first = middle - along / 2 - down / 2
    corner = first - along * 0.1
    source = np.float32([corner, corner + along * 1.2, corner + down])
    times = 0
    for width in SPOT_WIDTHS:
        size = int(width * 1.2), SPOT_HEIGHT
        target = np.float32([[0, 0], [size[0], 0], [0, size[1]]])
        spot = cv2.warpAffine(
            picture, cv2.getAffineTransform(source, target), size,
            flags=cv2.INTER_CUBIC, borderMode=cv2.BORDER_REPLICATE,
        )
        for look in (spot, _clean_stripes(spot, SPOT_HEIGHT, 0.9)):
            times += any(again == text for _, again in _read(look, STRIPES))
            if times == READ_AGAIN:
                return True
    return False


def _whole_photo(gray: np.ndarray) -> Iterator[np.ndarray]:
    """The photo in the sizes and softness that read the most codes, best first."""
    half = cv2.resize(gray, None, fx=0.5, fy=0.5, interpolation=cv2.INTER_AREA) if min(gray.shape) >= 200 else gray
    yield half
    yield gray
    yield cv2.resize(gray, None, fx=0.75, fy=0.75, interpolation=cv2.INTER_AREA)
    # A little blur takes away the grain of a dark photo or an etched label.
    yield cv2.GaussianBlur(half, (0, 0), 1.5)
    yield cv2.GaussianBlur(gray, (0, 0), 2)


def _around_serials(gray: np.ndarray, lines: list[dict[str, Any]]) -> Iterator[tuple[np.ndarray, int]]:
    """The surroundings of the lines that announce a serial, level, with the line's height."""
    serials = [line for line in lines if SERIAL_WORDING.search(line["text"]) and len(line["box"]) == 4]
    serials.sort(key=lambda line: -line["confidence"])
    for line in serials[:MAX_SERIAL_LINES]:
        for line_height in LINE_HEIGHTS:
            part = _straight_part(gray, np.float32(line["box"]), line_height)
            if part is not None:
                yield part, line_height


def _straight_part(gray: np.ndarray, box: np.ndarray, line_height: int) -> np.ndarray | None:
    """The photo around a text line, turned so the line is level."""
    width = (np.linalg.norm(box[1] - box[0]) + np.linalg.norm(box[2] - box[3])) / 2
    height = (np.linalg.norm(box[3] - box[0]) + np.linalg.norm(box[2] - box[1])) / 2
    along = box[1] - box[0] + box[2] - box[3]
    length = np.linalg.norm(along)
    if length < 1 or height < 1:
        return None
    along /= length
    down = np.float32([-along[1], along[0]])
    if np.dot(box[3] - box[0], down) < 0:
        down = -down
    corner = box.mean(axis=0) - along * (width / 2 + LEFT * height) - down * (0.5 + ABOVE_AND_BELOW) * height
    part_width, part_height = width + (LEFT + RIGHT) * height, (1 + 2 * ABOVE_AND_BELOW) * height
    scale = line_height / height
    size = int(part_width * scale), int(part_height * scale)
    if size[0] > 6000:
        return None
    source = np.float32([corner, corner + along * part_width, corner + down * part_height])
    target = np.float32([[0, 0], [size[0], 0], [0, size[1]]])
    return cv2.warpAffine(
        gray, cv2.getAffineTransform(source, target), size,
        flags=cv2.INTER_CUBIC, borderMode=cv2.BORDER_REPLICATE,
    )


def _clean_stripes(part: np.ndarray, line_height: int, along: float) -> np.ndarray:
    """Average along the stripes, even out light and dark, and sharpen."""
    average = cv2.blur(part.astype(np.float32), (1, int(line_height * along)))
    reach = int(line_height * 1.6)
    dark = cv2.blur(cv2.erode(average, np.ones((1, reach))), (reach, 1))
    light = cv2.blur(cv2.dilate(average, np.ones((1, reach))), (reach, 1))
    level = np.clip((average - dark) / np.maximum(light - dark, 12) * 255, 0, 255)
    sharp = level + 1.2 * (level - cv2.GaussianBlur(level, (0, 0), line_height * 0.06))
    return np.clip(sharp, 0, 255).astype(np.uint8)
