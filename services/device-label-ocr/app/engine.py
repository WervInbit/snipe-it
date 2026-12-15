from __future__ import annotations

import json
import os
import threading
from io import BytesIO
from typing import Any

import numpy as np
from PIL import Image, ImageDraw, ImageFont, ImageOps, UnidentifiedImageError


class InvalidImageError(ValueError):
    pass


class PaddleOcrEngine:
    def __init__(self) -> None:
        self._ocr: Any | None = None
        self._load_lock = threading.Lock()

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

    def recognize(self, contents: bytes) -> dict[str, Any]:
        """Read a label photo.

        Returns the text lines and the photo's size. Each line's box is a
        polygon in the pixel coordinates of the uploaded photo, so a client can
        draw it over the photo it sent, whatever the orientation step did.
        """
        self.load()
        image = self._decode(contents)
        height, width = int(image.shape[0]), int(image.shape[1])
        # Bound the detector's working set on phone photos. Paddle maps boxes
        # back before cropping the original pixels for text recognition.
        results = self._ocr.predict(
            input=image,
            text_det_limit_type="max",
            text_det_limit_side_len=1536,
        )
        lines: list[dict[str, Any]] = []
        rotation = 0

        for result in results:
            payload = self._result_payload(result)
            texts = payload.get("rec_texts") or []
            scores = payload.get("rec_scores") or []
            boxes = payload.get("rec_polys") or payload.get("dt_polys") or []
            rotation = self._rotation(payload)

            for index, raw_text in enumerate(texts):
                text = str(raw_text).strip()
                if not text:
                    continue

                score = float(scores[index]) if index < len(scores) else 0.0
                box = boxes[index] if index < len(boxes) else []
                if hasattr(box, "tolist"):
                    box = box.tolist()
                box = self.to_upload_coordinates(box, rotation, width, height)

                lines.append(
                    {
                        "text": text[:500],
                        "confidence": max(0.0, min(1.0, score)),
                        "box": box,
                    }
                )

        return {
            "lines": lines[:250],
            "image": {"width": width, "height": height, "rotation": rotation},
        }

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
        self.recognize(output.getvalue())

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
