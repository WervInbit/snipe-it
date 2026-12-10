from __future__ import annotations

import json
import os
import threading
from io import BytesIO
from typing import Any

import numpy as np
from PIL import Image, ImageDraw, ImageFont, UnidentifiedImageError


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
            model_arguments: dict[str, str] = {}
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

            self._ocr = PaddleOCR(
                **model_arguments,
                device="cpu",
                enable_hpi=True,
                cpu_threads=cpu_threads,
                use_doc_orientation_classify=False,
                use_doc_unwarping=False,
                use_textline_orientation=False,
            )

    def recognize(self, contents: bytes) -> list[dict[str, Any]]:
        self.load()
        image = self._decode(contents)
        results = self._ocr.predict(input=image)
        lines: list[dict[str, Any]] = []

        for result in results:
            payload = self._result_payload(result)
            texts = payload.get("rec_texts") or []
            scores = payload.get("rec_scores") or []
            boxes = payload.get("rec_polys") or payload.get("dt_polys") or []

            for index, raw_text in enumerate(texts):
                text = str(raw_text).strip()
                if not text:
                    continue

                score = float(scores[index]) if index < len(scores) else 0.0
                box = boxes[index] if index < len(boxes) else []
                if hasattr(box, "tolist"):
                    box = box.tolist()

                lines.append(
                    {
                        "text": text[:500],
                        "confidence": max(0.0, min(1.0, score)),
                        "box": box,
                    }
                )

        return lines[:250]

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
                source.load()
                width, height = source.size
                if width < 1 or height < 1 or width * height > 40_000_000:
                    raise InvalidImageError("Image dimensions are invalid or too large.")
                return np.asarray(source.convert("RGB"))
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
