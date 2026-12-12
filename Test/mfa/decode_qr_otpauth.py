#!/usr/bin/env python3
"""Decode Test/mfa/qr_otpauth_test.svg with OpenCV (public RFC test secret only)."""
from __future__ import annotations

import re
import sys
from pathlib import Path

import cv2
import numpy as np
from PIL import Image, ImageDraw

SVG = Path(__file__).resolve().parent / "qr_otpauth_test.svg"
EXPECTED_PREFIX = "otpauth://totp/"


def rasterize(svg_text: str, scale: int = 2) -> np.ndarray:
    m = re.search(r'viewBox="0 0 (\d+) (\d+)"', svg_text)
    if not m:
        raise SystemExit("no viewBox")
    w, h = int(m.group(1)), int(m.group(2))
    img = Image.new("L", (w * scale, h * scale), 255)
    draw = ImageDraw.Draw(img)
    for x, y, rw, rh, fill in re.findall(
        r'<rect x="(\d+)" y="(\d+)" width="(\d+)" height="(\d+)" fill="([^"]+)"/>',
        svg_text,
    ):
        if fill.lower() in ("#ffffff", "white"):
            continue
        x, y, rw, rh = (int(v) * scale for v in (x, y, rw, rh))
        draw.rectangle([x, y, x + rw - 1, y + rh - 1], fill=0)
    return np.array(img)


def main() -> int:
    svg = SVG.read_text(encoding="utf-8")
    arr = rasterize(svg, scale=3)
    Image.fromarray(arr).save(SVG.with_suffix(".png"))
    val, pts, _ = cv2.QRCodeDetector().detectAndDecode(arr)
    print("decoded_prefix=", repr(val[:16] if val else ""))
    print("is_otpauth=", val.startswith(EXPECTED_PREFIX) if val else False)
    print("has_secret_param=", ("secret=" in val) if val else False)
    # Do not print full URI (contains secret).
    if val.startswith(EXPECTED_PREFIX) and "secret=" in val:
        print("OK")
        return 0
    print("FAIL")
    return 1


if __name__ == "__main__":
    sys.exit(main())
