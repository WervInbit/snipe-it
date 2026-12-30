from __future__ import annotations

import json
import os
import threading
from collections.abc import Callable, Sequence
from io import BytesIO
from typing import Any

import cv2
import numpy as np
from PIL import Image, ImageDraw, ImageFont, ImageOps, UnidentifiedImageError

from .codes import read_codes

# How certain the text model is of one character, the next best character, and
# how certain it is of that one.
Certainty = tuple[float, str, float]


class InvalidImageError(ValueError):
    pass


# Detection passes over the same photo; their lines are merged. Etched labels sit
# close to the detector's limits, and once a photo is turned or tilted each
# setting misses different lines: the default reads upright labels, a larger
# working size recovers rotated and tilted ones, and a lower threshold recovers
# faint text. OCR_DETECTION_PASSES=1 keeps only the first pass.
DETECTION_PASSES: tuple[dict[str, float | int], ...] = (
    {"text_det_limit_side_len": 1536},
    {"text_det_limit_side_len": 2048},
    {"text_det_limit_side_len": 1536, "text_det_thresh": 0.2, "text_det_box_thresh": 0.5},
)

# A photo tilted by at least LEVEL_MIN_DEGREES is levelled and read again: the
# detector loses faint etched lines on even a slight tilt, and the orientation
# step can mistake a tilted photo for a quarter turn. Beyond LEVEL_MAX_DEGREES
# the estimate is not trusted.
LEVEL_MIN_DEGREES = 1.0
LEVEL_MAX_DEGREES = 30.0


def character_certainty(table: np.ndarray, alphabet: Sequence[str]) -> list[Certainty]:
    """How certain the text model is of every character of one line.

    `table` holds a probability per position in the line (rows) and character
    (columns). Neighbouring positions with the same best character are one
    character, and column 0 is the gap between characters. Capital and small
    letters count as one: a serial is the same in either.
    """
    columns = {character: column for column, character in enumerate(alphabet)}
    best = table.argmax(axis=1)
    starts = np.flatnonzero((best != 0) & np.r_[True, best[1:] != best[:-1]])
    characters: list[Certainty] = []
    for start in starts:
        row, character = table[start], alphabet[best[start]]
        same = {best[start], columns.get(character.swapcase(), best[start])}
        ranked = np.argpartition(-row, 5)[:6] if row.size > 6 else np.arange(row.size)
        others = [
            column for column in ranked[np.argsort(-row[ranked])]
            if column != 0 and column not in same and not alphabet[column].isspace()
        ]
        certainty = round(min(1.0, float(sum(row[column] for column in same))), 4)
        next_certainty = round(float(row[others[0]]), 4) if others else 0.0
        characters.append((certainty, alphabet[others[0]] if next_certainty else "", next_certainty))
    return characters


class PaddleOcrEngine:
    def __init__(self) -> None:
        self._ocr: Any | None = None
        self._load_lock = threading.Lock()
        # Of the photo being read, by the text and score of each line.
        self._certainty: dict[tuple[str, float], list[Certainty]] = {}

    @property
    def loaded(self) -> bool:
        return self._ocr is not None

    def load(self) -> None:
        if self._ocr is not None:
            return

        with self._load_lock:
            if self._ocr is not None:
                return

            from paddleocr import PaddleOCR

            cpu_threads = max(1, int(os.getenv("OCR_CPU_THREADS", "4")))
            os.environ.setdefault("PADDLE_PDX_CPU_NUM_THREADS", str(cpu_threads))
            detection_model = os.getenv("OCR_DETECTION_MODEL", "PP-OCRv6_small_det")
            recognition_model = os.getenv(
                "OCR_RECOGNITION_MODEL", "PP-OCRv6_medium_rec"
            )
            model_arguments: dict[str, Any] = {}
            if detection_model and recognition_model:
                model_arguments = {
                    "text_detection_model_name": detection_model,
                    "text_recognition_model_name": recognition_model,
                }
            else:
                model_arguments = {
                    "lang": os.getenv("OCR_LANGUAGE", "en"),
                    "ocr_version": os.getenv("OCR_MODEL", "PP-OCRv6"),
                }

            # Orientation: a whole-photo classifier (0/90/180/270 degrees) and a
            # per-line classifier (upright or upside down). The recognition
            # model only reads upright lines. Setting a model variable to an
            # empty value switches that step off. Unwarping is for curved
            # paper pages and stays off.
            orientation_arguments: dict[str, Any] = {"use_doc_unwarping": False}
            for flag, name_argument, variable, default in (
                (
                    "use_doc_orientation_classify",
                    "doc_orientation_classify_model_name",
                    "OCR_DOC_ORIENTATION_MODEL",
                    "PP-LCNet_x1_0_doc_ori",
                ),
                (
                    "use_textline_orientation",
                    "textline_orientation_model_name",
                    "OCR_TEXTLINE_ORIENTATION_MODEL",
                    "PP-LCNet_x1_0_textline_ori",
                ),
            ):
                model_name = os.getenv(variable, default).strip()
                orientation_arguments[flag] = bool(model_name)
                if model_name:
                    orientation_arguments[name_argument] = model_name

            self._ocr = PaddleOCR(
                **model_arguments,
                **orientation_arguments,
                device="cpu",
                enable_hpi=True,
                cpu_threads=cpu_threads,
            )
            self._keep_certainty()

    def _keep_certainty(self) -> None:
        """Keep the certainty of every character.

        PaddleOCR reports one score per line, an average in which a single
        doubtful character disappears among good ones. The certainty per
        character only exists where the model's output becomes text, so it is
        picked up there. A PaddleX without that step stops the image build,
        because the build reads a label (see warm_up).
        """
        pipeline = self._ocr.paddlex_pipeline
        for name in ("_pipeline", "pipeline"):
            pipeline = getattr(pipeline, name, pipeline)
        model = pipeline.text_rec_model
        model.post_op = self._remembering(model.post_op)

    def _remembering(self, decode: Any) -> Callable[..., Any]:
        alphabet = decode.character

        def remember(output: Any, *args: Any, **kwargs: Any) -> Any:
            texts, scores = decode(output, *args, **kwargs)
            for table, text, score in zip(np.asarray(output[0]), texts, scores):
                self._certainty[str(text), float(score)] = character_certainty(table, alphabet)
            return texts, scores

        return remember

    def recognize(self, contents: bytes) -> dict[str, Any]:
        """Read a label photo.

        Returns the text lines, the codes and the photo's size. Each line's box
        is a polygon in the pixel coordinates of the uploaded photo, so a client
        can draw it over the photo it sent, whatever the orientation step did.
        """
        self.load()
        self._certainty.clear()
        image = self._decode(contents)
        height, width = int(image.shape[0]), int(image.shape[1])
        settings = self.detection_passes()
        passes, rotation = self._read(image, settings)
        lines = self.merge_passes(passes) if len(passes) > 1 else (passes or [[]])[0]

        back: np.ndarray | None = None
        frame = (width, height)
        if len(settings) > 1:
            levelled = self._read_levelled(image, lines, rotation, settings)
            if levelled is not None:
                lines, rotation, back, *frame = levelled

        def upload_box(box: Any) -> list[list[float]]:
            points = self.to_upload_coordinates(box, rotation, *frame)
            # Boxes read on the levelled photo go back onto the upload.
            return points if back is None else self._clamp(self._affine(points, back), width, height)

        lines = [
            {
                "text": line["text"][:500],
                "confidence": max(0.0, min(1.0, line["confidence"])),
                "box": upload_box(line["box"]),
                "characters": line["characters"] and line["characters"][:500],
            }
            for line in lines[:250]
        ]
        return {
            "lines": lines,
            "codes": read_codes(image, lines),
            "image": {"width": width, "height": height, "rotation": rotation},
        }

    def _read(
        self, image: np.ndarray, settings: tuple[dict[str, float | int], ...]
    ) -> tuple[list[list[dict[str, Any]]], int]:
        """Run the detection passes; boxes stay in the straightened image."""
        passes: list[list[dict[str, Any]]] = []
        rotation: int | None = None
        # Bound the detector's working set on phone photos. Paddle maps boxes
        # back before cropping the original pixels for text recognition.
        for setting in settings:
            for result in self._ocr.predict(input=image, text_det_limit_type="max", **setting):
                payload = self._result_payload(result)
                turned = self._rotation(payload)
                if rotation is None:
                    rotation = turned
                elif turned != rotation:
                    # Boxes of a pass that turned the photo differently would
                    # not line up with the others.
                    continue
                passes.append(self._straightened_lines(payload))
        return passes, rotation or 0

    def _read_levelled(
        self,
        image: np.ndarray,
        lines: list[dict[str, Any]],
        rotation: int,
        settings: tuple[dict[str, float | int], ...],
    ) -> tuple[list[dict[str, Any]], int, np.ndarray, int, int] | None:
        """Level a tilted photo and read it again.

        Returns the merged lines in the levelled photo's straightened image,
        its rotation, the transform from the levelled photo back to the upload
        and the levelled photo's size; None when the photo is level enough.
        """
        height, width = int(image.shape[0]), int(image.shape[1])
        angle = self.tilt(
            cv2.cvtColor(image, cv2.COLOR_BGR2GRAY),
            [self.to_upload_coordinates(line["box"], rotation, width, height) for line in lines],
        )
        if angle is None or not LEVEL_MIN_DEGREES <= abs(angle) <= LEVEL_MAX_DEGREES:
            return None

        matrix = cv2.getRotationMatrix2D((width / 2, height / 2), angle, 1.0)
        cos, sin = abs(matrix[0, 0]), abs(matrix[0, 1])
        level_width = int(height * sin + width * cos + 0.5)
        level_height = int(height * cos + width * sin + 0.5)
        matrix[0, 2] += level_width / 2 - width / 2
        matrix[1, 2] += level_height / 2 - height / 2
        level = cv2.warpAffine(
            image, matrix, (level_width, level_height),
            flags=cv2.INTER_CUBIC, borderMode=cv2.BORDER_REPLICATE,
        )
        passes, turned = self._read(level, settings)
        if not passes:
            return None
        if turned == rotation:
            # The first reading still adds lines the levelled one missed. When
            # levelling changed the quarter turn, the first reading had the
            # photo the wrong way round and is dropped.
            passes.append([
                dict(line, box=self.from_upload_coordinates(
                    self._affine(self.to_upload_coordinates(line["box"], rotation, width, height), matrix),
                    turned, level_width, level_height,
                ))
                for line in lines
            ])
        return (
            self.merge_passes(passes),
            turned,
            cv2.invertAffineTransform(matrix),
            level_width,
            level_height,
        )

    @staticmethod
    def tilt(gray: np.ndarray, boxes: list[list[list[float]]]) -> float | None:
        """Tilt of the text in degrees (OpenCV's counter-clockwise angle that levels it).

        A rough angle comes from the longest line boxes; the text rows' own
        projection profile then refines it to about 0.1 degrees. Works the same
        whichever quarter turn the text has. None without enough text.
        """
        edges = []
        for box in boxes:
            if len(box) < 4:
                continue
            (_, _), (side_a, side_b), angle = cv2.minAreaRect(np.asarray(box, dtype=np.float32))
            long_side, short_side = max(side_a, side_b), min(side_a, side_b)
            if long_side < 2 * short_side:
                continue
            along = angle if side_a >= side_b else angle - 90
            xs, ys = [point[0] for point in box], [point[1] for point in box]
            edges.append((
                ((along + 45) % 90) - 45,
                long_side,
                abs(np.cos(np.radians(along))) >= np.sqrt(0.5),
                (min(xs), min(ys), max(xs), max(ys)),
            ))
        if len(edges) < 2:
            return None

        longest = sorted(edges, key=lambda edge: -edge[1])[:3]
        rough = sum(edge[0] * edge[1] for edge in longest) / sum(edge[1] for edge in longest)
        horizontal = sum(edge[1] for edge in edges if edge[2]) >= sum(edge[1] for edge in edges if not edge[2])

        height, width = gray.shape[:2]
        left, top = min(edge[3][0] for edge in edges), min(edge[3][1] for edge in edges)
        right, bottom = max(edge[3][2] for edge in edges), max(edge[3][3] for edge in edges)
        margin_x, margin_y = 0.05 * (right - left), 0.05 * (bottom - top)
        crop = gray[
            max(0, int(top - margin_y)):min(height, int(bottom + margin_y)),
            max(0, int(left - margin_x)):min(width, int(right + margin_x)),
        ]
        if crop.size == 0:
            return None
        if not horizontal:
            crop = cv2.rotate(crop, cv2.ROTATE_90_CLOCKWISE)
        scale = 1000 / max(crop.shape)
        if scale < 1:
            crop = cv2.resize(crop, None, fx=scale, fy=scale, interpolation=cv2.INTER_AREA)
        strokes = np.abs(cv2.Sobel(crop.astype(np.float32), cv2.CV_32F, 1, 0, ksize=3))
        rows_height, rows_width = strokes.shape
        best_angle, best_score = None, 0.0
        for candidate in np.arange(rough - 4, rough + 4.001, 0.1):
            turn = cv2.getRotationMatrix2D((rows_width / 2, rows_height / 2), float(candidate), 1.0)
            rows = cv2.warpAffine(strokes, turn, (rows_width, rows_height), flags=cv2.INTER_LINEAR).sum(axis=1)
            score = float(np.square(np.diff(rows)).sum())
            if score > best_score:
                best_angle, best_score = float(candidate), score
        return best_angle

    @staticmethod
    def _affine(box: list[list[float]], matrix: np.ndarray) -> list[list[float]]:
        return [
            [
                float(matrix[0, 0] * x + matrix[0, 1] * y + matrix[0, 2]),
                float(matrix[1, 0] * x + matrix[1, 1] * y + matrix[1, 2]),
            ]
            for x, y in box
        ]

    @staticmethod
    def _clamp(box: list[list[float]], width: int, height: int) -> list[list[float]]:
        return [[round(min(max(x, 0.0), width), 1), round(min(max(y, 0.0), height), 1)] for x, y in box]

    @staticmethod
    def from_upload_coordinates(
        box: list[list[float]], rotation: int, width: int, height: int
    ) -> list[list[float]]:
        """The reverse of to_upload_coordinates, for the same upload size."""
        points = []
        for x, y in box:
            if rotation == 90:
                x, y = y, width - x
            elif rotation == 180:
                x, y = width - x, height - y
            elif rotation == 270:
                x, y = height - y, x
            points.append([x, y])
        return points

    @staticmethod
    def detection_passes() -> tuple[dict[str, float | int], ...]:
        try:
            count = int(os.getenv("OCR_DETECTION_PASSES", str(len(DETECTION_PASSES))))
        except ValueError:
            count = len(DETECTION_PASSES)
        return DETECTION_PASSES[: max(1, min(count, len(DETECTION_PASSES)))]

    def _straightened_lines(self, payload: dict[str, Any]) -> list[dict[str, Any]]:
        """Lines of one pass, boxes in the straightened image's coordinates."""
        texts = payload.get("rec_texts") or []
        scores = payload.get("rec_scores") or []
        boxes = payload.get("rec_polys") or payload.get("dt_polys") or []
        lines: list[dict[str, Any]] = []
        for index, raw_text in enumerate(texts):
            raw_text = str(raw_text)
            text = raw_text.strip()
            if not text:
                continue
            score = float(scores[index]) if index < len(scores) else 0.0
            characters = self._certainty.get((raw_text, score))
            if characters is not None:
                start = raw_text.index(text)
                characters = characters[start:start + len(text)] if len(characters) == len(raw_text) else None
            box = boxes[index] if index < len(boxes) else []
            if hasattr(box, "tolist"):
                box = box.tolist()
            lines.append(
                {
                    "text": text,
                    "confidence": score,
                    "box": box if isinstance(box, list) else [],
                    "characters": characters,
                }
            )
        return lines

    @classmethod
    def merge_passes(cls, passes: list[list[dict[str, Any]]]) -> list[dict[str, Any]]:
        """Merge the lines of several passes into one list in reading order.

        A later pass's line that repeats a kept one (same place, same text) only
        raises its confidence; everything else is added.
        """
        merged = [dict(line) for line in passes[0]]
        for extra in passes[1:]:
            for line in extra:
                twin = next((kept for kept in merged if cls._same_reading(kept, line)), None)
                if twin is None:
                    merged.append(dict(line))
                elif line["confidence"] > twin["confidence"]:
                    twin.update(line)
        return cls._reading_order(merged)

    @staticmethod
    def _bounds(box: Any) -> tuple[float, float, float, float] | None:
        try:
            xs = [float(point[0]) for point in box]
            ys = [float(point[1]) for point in box]
        except (TypeError, ValueError, IndexError):
            return None
        if not xs:
            return None
        return min(xs), min(ys), max(xs), max(ys)

    @classmethod
    def _same_reading(cls, first: dict[str, Any], second: dict[str, Any]) -> bool:
        a, b = cls._bounds(first["box"]), cls._bounds(second["box"])
        if a is None or b is None:
            return False
        overlap_x = min(a[2], b[2]) - max(a[0], b[0])
        overlap_y = min(a[3], b[3]) - max(a[1], b[1])
        smaller = min((a[2] - a[0]) * (a[3] - a[1]), (b[2] - b[0]) * (b[3] - b[1]))
        if overlap_x <= 0 or overlap_y <= 0 or smaller <= 0 or overlap_x * overlap_y < 0.5 * smaller:
            return False
        # Only exact repeats merge. Two passes can read the same code slightly
        # differently, and the more confident reading is not always the right
        # one; both stay so the catalogue and the operator can tell them apart.
        return " ".join(first["text"].split()).casefold() == " ".join(second["text"].split()).casefold()

    @classmethod
    def _reading_order(cls, lines: list[dict[str, Any]]) -> list[dict[str, Any]]:
        """Top to bottom, left to right within a row, as PaddleOCR orders lines."""
        def corner(line: dict[str, Any]) -> tuple[float, float]:
            box = line["box"]
            try:
                return float(box[0][0]), float(box[0][1])
            except (TypeError, ValueError, IndexError):
                return float("inf"), float("inf")

        ordered = sorted(lines, key=lambda line: corner(line)[::-1])
        for index in range(len(ordered) - 1):
            for position in range(index, -1, -1):
                (x1, y1), (x2, y2) = corner(ordered[position]), corner(ordered[position + 1])
                if abs(y2 - y1) < 10 and x2 < x1:
                    ordered[position], ordered[position + 1] = ordered[position + 1], ordered[position]
                else:
                    break
        return ordered

    @staticmethod
    def _rotation(payload: dict[str, Any]) -> int:
        """Degrees the orientation step turned the photo before reading it."""
        preprocess = payload.get("doc_preprocessor_res")
        if not isinstance(preprocess, dict):
            return 0
        try:
            angle = int(preprocess.get("angle") or 0)
        except (TypeError, ValueError):
            return 0
        return angle if angle in (0, 90, 180, 270) else 0

    @staticmethod
    def to_upload_coordinates(
        box: Any, rotation: int, width: int, height: int
    ) -> list[list[float]]:
        """Map a polygon from the straightened image back onto the upload.

        `width` and `height` are the uploaded photo's. The orientation step
        reports the angle it detected: 90 means the upload was turned 90
        degrees clockwise, 270 counter-clockwise, and the boxes come back in the
        coordinates of the straightened image.
        """
        points: list[list[float]] = []
        if not isinstance(box, (list, tuple)):
            return points
        for point in box:
            if not isinstance(point, (list, tuple)) or len(point) < 2:
                continue
            try:
                x, y = float(point[0]), float(point[1])
            except (TypeError, ValueError):
                continue
            if rotation == 90:
                x, y = width - y, x
            elif rotation == 180:
                x, y = width - x, height - y
            elif rotation == 270:
                x, y = y, height - x
            points.append([round(min(max(x, 0.0), width), 1), round(min(max(y, 0.0), height), 1)])
        return points

    def warm_up(self) -> None:
        image = Image.new("RGB", (960, 320), "white")
        drawing = ImageDraw.Draw(image)
        drawing.text(
            (40, 100),
            "SERIAL NUMBER: OCR-WARMUP-123456",
            fill="black",
            font=ImageFont.load_default(size=42),
        )
        output = BytesIO()
        image.save(output, format="PNG")
        lines = self.recognize(output.getvalue())["lines"]
        if not lines or any(line["characters"] is None for line in lines):
            raise RuntimeError("The text model gave no certainty per character")

    @staticmethod
    def _decode(contents: bytes) -> np.ndarray:
        try:
            with Image.open(BytesIO(contents)) as source:
                width, height = source.size
                if width < 1 or height < 1 or width * height > 40_000_000:
                    raise InvalidImageError("Image dimensions are invalid or too large.")
                source.load()
                # Phone cameras often store the picture sideways with an
                # EXIF "rotate" tag; apply it so the pixels match the photo.
                upright = ImageOps.exif_transpose(source)
                # PaddleOCR treats arrays as OpenCV BGR.
                return np.ascontiguousarray(np.asarray(upright.convert("RGB"))[:, :, ::-1])
        except (UnidentifiedImageError, OSError) as exception:
            raise InvalidImageError("The upload is not a readable raster image.") from exception

    @staticmethod
    def _result_payload(result: Any) -> dict[str, Any]:
        payload: Any = None

        if isinstance(result, dict):
            payload = result
        else:
            json_value = getattr(result, "json", None)
            if callable(json_value):
                json_value = json_value()
            if json_value is not None:
                payload = json_value

        if isinstance(payload, str):
            payload = json.loads(payload)
        if not isinstance(payload, dict):
            try:
                payload = dict(result)
            except (TypeError, ValueError):
                payload = {}

        nested = payload.get("res")
        return nested if isinstance(nested, dict) else payload
