"""Builds tiny, valid PDFs in memory so the loader can be tested without
committing binary fixtures to the repository.

This is deliberately the smallest PDF that pypdf will extract text from: a
catalog, a page tree, one Helvetica font, and one content stream per page.
"""

from __future__ import annotations

_HEADER = b"%PDF-1.4\n"


def _escape(text: str) -> str:
    return text.replace("\\", r"\\").replace("(", r"\(").replace(")", r"\)")


def _content_stream(lines: list[str]) -> bytes:
    parts = ["BT", "/F1 12 Tf", "72 720 Td"]
    for position, line in enumerate(lines):
        if position > 0:
            parts.append("0 -16 Td")
        parts.append(f"({_escape(line)}) Tj")
    parts.append("ET")
    return "\n".join(parts).encode("latin-1")


def build_pdf(pages: list[str]) -> bytes:
    """Return the bytes of a PDF whose *i*-th page contains ``pages[i]``.

    Each page's string may contain newlines; every line becomes its own text
    object so that extraction preserves the line structure.
    """
    if not pages:
        raise ValueError("A PDF needs at least one page.")

    page_object_ids = [4 + 2 * index for index in range(len(pages))]
    content_object_ids = [5 + 2 * index for index in range(len(pages))]

    objects: list[bytes] = [
        b"<< /Type /Catalog /Pages 2 0 R >>",
        (
            "<< /Type /Pages /Kids ["
            + " ".join(f"{object_id} 0 R" for object_id in page_object_ids)
            + f"] /Count {len(pages)} >>"
        ).encode("latin-1"),
        b"<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>",
    ]

    for index, page_text in enumerate(pages):
        objects.append(
            (
                "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] "
                "/Resources << /Font << /F1 3 0 R >> >> "
                f"/Contents {content_object_ids[index]} 0 R >>"
            ).encode("latin-1")
        )
        stream = _content_stream(page_text.split("\n"))
        objects.append(
            f"<< /Length {len(stream)} >>\nstream\n".encode("latin-1")
            + stream
            + b"\nendstream"
        )

    body = bytearray(_HEADER)
    offsets: list[int] = []
    for index, payload in enumerate(objects, start=1):
        offsets.append(len(body))
        body += f"{index} 0 obj\n".encode("latin-1") + payload + b"\nendobj\n"

    xref_offset = len(body)
    body += f"xref\n0 {len(objects) + 1}\n".encode("latin-1")
    body += b"0000000000 65535 f \n"
    for offset in offsets:
        body += f"{offset:010d} 00000 n \n".encode("latin-1")
    body += (
        f"trailer\n<< /Size {len(objects) + 1} /Root 1 0 R >>\n"
        f"startxref\n{xref_offset}\n%%EOF\n"
    ).encode("latin-1")

    return bytes(body)
