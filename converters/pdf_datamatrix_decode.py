#!/usr/bin/env python3
"""Decode DataMatrix barcode from PDF (vector rects) and output JSON."""
import sys
import json
import re
import numpy as np

def decode_pdf_datamatrix(pdf_path: str) -> dict:
    import pdfplumber
    from zxingcpp import read_barcodes

    pdf = pdfplumber.open(pdf_path)
    all_rects = []
    for page in pdf.pages:
        all_rects.extend(page.rects)
    pdf.close()

    small_rects = [r for r in all_rects if r["width"] < 3]
    if not small_rects:
        return {"ok": False, "error": "Нет модулей DataMatrix в PDF"}

    xs = sorted(set(round(r["x0"], 2) for r in small_rects))
    ys = sorted(set(round(r["top"], 2) for r in small_rects))

    xmap = {v: i for i, v in enumerate(xs)}
    ymap = {v: i for i, v in enumerate(ys)}
    n_cols = len(xs)
    n_rows = len(ys)

    mat = [[0] * n_cols for _ in range(n_rows)]
    for r in small_rects:
        mat[ymap[round(r["top"], 2)]][xmap[round(r["x0"], 2)]] = 1

    scale = 12
    quiet = 3
    H = (n_rows + 2 * quiet) * scale
    W = (n_cols + 2 * quiet) * scale
    img = np.full((H, W), 255, dtype=np.uint8)
    for r in range(n_rows):
        for c in range(n_cols):
            if mat[r][c]:
                img[(quiet + r) * scale:(quiet + r + 1) * scale,
                    (quiet + c) * scale:(quiet + c + 1) * scale] = 0

    results = read_barcodes(img)
    if not results:
        return {"ok": False, "error": "zxing-cpp не распознал DataMatrix из изображения"}

    raw = results[0].bytes
    try:
        decoded = raw.decode("utf-8")
    except Exception:
        decoded = raw.decode("latin-1")

    return {
        "ok": True,
        "value": decoded,
        "symbol_size": f"{n_cols}x{n_rows}",
    }


if __name__ == "__main__":
    if len(sys.argv) < 2:
        print(json.dumps({"ok": False, "error": "Usage: pdf_datamatrix_decode.py <path_to_pdf>"}))
        sys.exit(1)
    path = sys.argv[1]
    try:
        result = decode_pdf_datamatrix(path)
    except Exception as e:
        result = {"ok": False, "error": str(e)}
    print(json.dumps(result, ensure_ascii=False))
