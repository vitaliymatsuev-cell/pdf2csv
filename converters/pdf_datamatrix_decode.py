#!/usr/bin/env python3
"""Decode all DataMatrix barcodes from a (possibly multi-page) PDF.

Usage:
  pdf_datamatrix_decode.py <path_to_pdf> [--progress <file>] [--out <json_file>]

Writes progress (<file>) as "processed=<n>&total=<m>" lines and a final JSON
(<out>) with all decoded values. Prints JSON to stdout as well.
"""
import sys
import os
import json
import time
import numpy as np


def decode_pdf_datamatrix(pdf_path: str, progress_path: str = None, out_path: str = None) -> dict:
    import pdfplumber
    from zxingcpp import read_barcodes

    pdf = pdfplumber.open(pdf_path)
    total = len(pdf.pages)
    items = []
    decoded_count = 0

    def write_progress(processed: int):
        if progress_path:
            try:
                with open(progress_path, "w", encoding="utf-8") as f:
                    f.write(f"processed={processed}&total={total}")
            except Exception:
                pass

    write_progress(0)

    for pi, page in enumerate(pdf.pages):
        rects = [r for r in page.rects if r["width"] < 3]
        value = None
        error = None
        if not rects:
            error = "Нет модулей DataMatrix на странице"
        else:
            try:
                xs = sorted(set(round(r["x0"], 2) for r in rects))
                ys = sorted(set(round(r["top"], 2) for r in rects))
                xmap = {v: i for i, v in enumerate(xs)}
                ymap = {v: i for i, v in enumerate(ys)}
                n_cols = len(xs)
                n_rows = len(ys)
                mat = [[0] * n_cols for _ in range(n_rows)]
                for r in rects:
                    mat[ymap[round(r["top"], 2)]][xmap[round(r["x0"], 2)]] = 1

                scale = 10
                quiet = 2
                H = (n_rows + 2 * quiet) * scale
                W = (n_cols + 2 * quiet) * scale
                img = np.full((H, W), 255, dtype=np.uint8)
                for rr in range(n_rows):
                    for c in range(n_cols):
                        if mat[rr][c]:
                            img[(quiet + rr) * scale:(quiet + rr + 1) * scale,
                                (quiet + c) * scale:(quiet + c + 1) * scale] = 0

                results = read_barcodes(img)
                if not results:
                    error = "Код не распознан"
                else:
                    raw = results[0].bytes
                    try:
                        value = raw.decode("utf-8")
                    except Exception:
                        value = raw.decode("latin-1")
                    decoded_count += 1
            except Exception as e:
                error = str(e)

        items.append({
            "page": pi + 1,
            "value": value,
            "error": error,
        })
        write_progress(pi + 1)

    pdf.close()

    result = {
        "ok": True,
        "total": total,
        "decoded": decoded_count,
        "failures": total - decoded_count,
        "items": items,
    }

    if out_path:
        try:
            with open(out_path, "w", encoding="utf-8") as f:
                json.dump(result, f, ensure_ascii=False)
        except Exception:
            pass

    return result


if __name__ == "__main__":
    if len(sys.argv) < 2:
        print(json.dumps({"ok": False, "error": "Usage: pdf_datamatrix_decode.py <path_to_pdf> [--progress <file>] [--out <json_file>]"}))
        sys.exit(1)

    path = sys.argv[1]
    progress_path = None
    out_path = None
    i = 2
    while i < len(sys.argv):
        if sys.argv[i] == "--progress" and i + 1 < len(sys.argv):
            progress_path = sys.argv[i + 1]
            i += 2
        elif sys.argv[i] == "--out" and i + 1 < len(sys.argv):
            out_path = sys.argv[i + 1]
            i += 2
        else:
            i += 1

    try:
        result = decode_pdf_datamatrix(path, progress_path, out_path)
    except Exception as e:
        result = {"ok": False, "error": str(e)}

    sys.stdout.write(json.dumps(result, ensure_ascii=False))
    sys.stdout.flush()
