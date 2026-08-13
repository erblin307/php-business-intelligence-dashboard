from __future__ import annotations

import pytest

from rag_assistant.exceptions import (
    DocumentParseError,
    DocumentTooLargeError,
    EmptyDocumentError,
    UnsupportedFormatError,
)
from rag_assistant.loader import LoaderRegistry, normalise_text
from rag_assistant.models import Document
from tests.pdf_fixture import build_pdf

# --- normalisation -----------------------------------------------------------


def test_normalise_collapses_windows_newlines_and_control_chars():
    assert normalise_text("a\r\nb\x00c") == "a\nbc"


def test_normalise_rejoins_hyphenated_line_breaks():
    assert normalise_text("informa-\ntion retrieval") == "information retrieval"


def test_normalise_keeps_hyphen_when_dehyphenation_is_off():
    assert normalise_text("informa-\ntion", dehyphenate=False) == "informa-\ntion"


def test_normalise_preserves_paragraph_breaks():
    """Paragraph breaks are the chunker's preferred split point."""
    assert normalise_text("one\n\n\n\n\ntwo") == "one\n\ntwo"


def test_normalise_strips_trailing_whitespace_per_line():
    assert normalise_text("line   \nnext") == "line\nnext"


# --- text loading ------------------------------------------------------------


def test_loads_plain_text_as_single_page(settings):
    document = LoaderRegistry(settings).load_bytes(b"Hello course.", "notes.txt")

    assert document.page_count == 1
    assert document.pages[0].number == 1
    assert document.pages[0].text == "Hello course."
    assert document.media_type == ".txt"
    assert document.source_name == "notes.txt"


def test_loads_utf8_and_markdown(settings):
    document = LoaderRegistry(settings).load_bytes(
        "# Hyrje\n\nAlgoritmet janë të rëndësishme.".encode(), "leksion.md"
    )
    assert "Algoritmet janë" in document.pages[0].text


def test_decodes_latin1_fallback(settings):
    document = LoaderRegistry(settings).load_bytes("café".encode("cp1252"), "notes.txt")
    assert "caf" in document.pages[0].text


# --- pdf loading -------------------------------------------------------------


def test_loads_pdf_preserving_page_numbers(settings):
    raw = build_pdf(["Chapter one text", "Chapter two text", "Chapter three text"])

    document = LoaderRegistry(settings).load_bytes(raw, "lectures.pdf")

    assert document.page_count == 3
    assert [page.number for page in document.pages] == [1, 2, 3]
    assert "Chapter two" in document.pages[1].text


def test_pdf_with_no_text_layer_is_reported_not_silently_indexed(settings):
    raw = build_pdf([" "])

    with pytest.raises(EmptyDocumentError, match="OCR"):
        LoaderRegistry(settings).load_bytes(raw, "scan.pdf")


def test_corrupt_pdf_raises_parse_error(settings):
    with pytest.raises(DocumentParseError):
        LoaderRegistry(settings).load_bytes(b"%PDF-1.4\nnot really a pdf", "broken.pdf")


# --- registry behaviour ------------------------------------------------------


def test_unsupported_extension_lists_the_supported_ones(settings):
    with pytest.raises(UnsupportedFormatError) as excinfo:
        LoaderRegistry(settings).load_bytes(b"data", "slides.pptx")

    assert ".pdf" in str(excinfo.value)
    assert excinfo.value.extension == ".pptx"


def test_empty_upload_is_rejected(settings):
    with pytest.raises(EmptyDocumentError):
        LoaderRegistry(settings).load_bytes(b"", "empty.txt")


def test_oversized_upload_is_rejected_before_parsing(settings):
    registry = LoaderRegistry(settings.model_copy(update={"max_upload_bytes": 10}))

    with pytest.raises(DocumentTooLargeError):
        registry.load_bytes(b"x" * 11, "big.txt")


def test_load_path_records_the_source_and_rejects_missing_files(settings, tmp_path):
    path = tmp_path / "syllabus.txt"
    path.write_text("Week 1: introduction.", encoding="utf-8")

    document = LoaderRegistry(settings).load_path(path)
    assert document.source_path == path

    with pytest.raises(FileNotFoundError):
        LoaderRegistry(settings).load_path(tmp_path / "missing.txt")


# --- identity ----------------------------------------------------------------


def test_doc_id_is_content_addressed(settings):
    registry = LoaderRegistry(settings)

    first = registry.load_bytes(b"identical content", "a.txt")
    same_bytes = registry.load_bytes(b"identical content", "b.txt")
    different = registry.load_bytes(b"other content", "c.txt")

    assert first.doc_id == same_bytes.doc_id
    assert first.doc_id != different.doc_id
    assert first.doc_id == Document.compute_id(b"identical content")
