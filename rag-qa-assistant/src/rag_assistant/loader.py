"""Stage 1 — document loading.

Turns raw bytes into a :class:`~rag_assistant.models.Document`: a list of pages
of normalised text plus the metadata needed to cite them later.

Two design decisions are worth defending in an interview:

1. **Loaders take bytes, not paths.** The FastAPI upload endpoint receives an
   in-memory file; forcing every caller to write a temp file first would be
   both slower and harder to test. :func:`load_path` is a thin wrapper for the
   CLI case.
2. **Page structure is preserved, not flattened.** The single most common way
   to lose citation ability is to concatenate a PDF into one string at load
   time. Here the page boundary survives into the chunker, which is what makes
   "according to page 3 of X" possible at the end of the pipeline.
"""

from __future__ import annotations

import io
import logging
import re
from abc import ABC, abstractmethod
from pathlib import Path
from typing import ClassVar, Final

from pypdf import PdfReader
from pypdf.errors import PdfReadError

from rag_assistant.exceptions import (
    DocumentParseError,
    DocumentTooLargeError,
    EmptyDocumentError,
    UnsupportedFormatError,
)
from rag_assistant.models import Document, Page
from rag_assistant.settings import Settings, get_settings

logger = logging.getLogger(__name__)

# Encodings tried in order when a text file has no declared encoding.
_TEXT_ENCODINGS: Final[tuple[str, ...]] = ("utf-8-sig", "utf-8", "cp1252", "latin-1")

_CONTROL_CHARS = re.compile(r"[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]")
_TRAILING_SPACES = re.compile(r"[ \t]+\n")
_EXCESS_BLANK_LINES = re.compile(r"\n{3,}")
_MULTI_SPACE = re.compile(r"[ \t]{2,}")
# "informa-\ntion" -> "information"; requires a letter on both sides so that
# "well-\nknown" style compounds and "12-\n15" ranges are left alone.
_HYPHEN_LINEBREAK = re.compile(r"(\w)-\n(\w)")


def normalise_text(text: str, *, dehyphenate: bool = True) -> str:
    """Clean extracted text without destroying its structure.

    Paragraph breaks are load-bearing — they are the chunker's preferred split
    point — so blank lines are collapsed but never removed.
    """
    text = text.replace("\r\n", "\n").replace("\r", "\n")
    text = _CONTROL_CHARS.sub("", text)
    if dehyphenate:
        text = _HYPHEN_LINEBREAK.sub(r"\1\2", text)
    text = _MULTI_SPACE.sub(" ", text)
    text = _TRAILING_SPACES.sub("\n", text)
    text = _EXCESS_BLANK_LINES.sub("\n\n", text)
    return text.strip()


class DocumentLoader(ABC):
    """Parses one family of file formats into pages."""

    extensions: ClassVar[frozenset[str]]

    def __init__(self, settings: Settings) -> None:
        self.settings = settings

    @abstractmethod
    def parse(self, raw: bytes, source_name: str) -> list[Page]:
        """Extract pages of raw (un-normalised) text."""


class TextLoader(DocumentLoader):
    """Plain text and Markdown. Treated as a single page."""

    extensions: ClassVar[frozenset[str]] = frozenset({".txt", ".md", ".markdown"})

    def parse(self, raw: bytes, source_name: str) -> list[Page]:
        for encoding in _TEXT_ENCODINGS:
            try:
                decoded = raw.decode(encoding)
            except UnicodeDecodeError:
                continue
            logger.debug("Decoded %s as %s.", source_name, encoding)
            return [Page(number=1, text=decoded)]

        # latin-1 decodes any byte sequence, so reaching here means the file is
        # not text at all.
        raise DocumentParseError(
            f"Could not decode {source_name!r} as text with any of "
            f"{', '.join(_TEXT_ENCODINGS)}."
        )


class PdfLoader(DocumentLoader):
    """PDF via pypdf's text-layer extraction.

    Note the limitation this implies: a *scanned* PDF is a bag of images with no
    text layer, so extraction returns empty strings. That is detected and
    reported rather than silently indexing an empty document — the fix is OCR,
    which is out of scope for this project.
    """

    extensions: ClassVar[frozenset[str]] = frozenset({".pdf"})

    def parse(self, raw: bytes, source_name: str) -> list[Page]:
        try:
            reader = PdfReader(io.BytesIO(raw))
            if reader.is_encrypted:
                # Many PDFs are "encrypted" only with an empty owner password.
                if reader.decrypt("") == 0:
                    raise DocumentParseError(
                        f"{source_name!r} is password-protected and cannot be read."
                    )
            pages = [
                Page(number=index, text=page.extract_text() or "")
                for index, page in enumerate(reader.pages, start=1)
            ]
        except DocumentParseError:
            raise
        except (PdfReadError, OSError, ValueError) as exc:
            raise DocumentParseError(
                f"Failed to parse {source_name!r} as a PDF: {exc}"
            ) from exc

        if not pages:
            raise EmptyDocumentError(f"{source_name!r} contains no pages.")
        return pages


class LoaderRegistry:
    """Maps file extensions to loaders and applies the shared load pipeline.

    Adding a format (``.docx``, ``.pptx``, HTML) means writing one
    :class:`DocumentLoader` and registering it — no other module changes.
    """

    def __init__(self, settings: Settings | None = None) -> None:
        self.settings = settings or get_settings()
        self._loaders: dict[str, DocumentLoader] = {}
        for loader_cls in (TextLoader, PdfLoader):
            self.register(loader_cls(self.settings))

    def register(self, loader: DocumentLoader) -> None:
        for extension in loader.extensions:
            self._loaders[extension.lower()] = loader

    @property
    def supported_extensions(self) -> tuple[str, ...]:
        return tuple(sorted(self._loaders))

    def loader_for(self, source_name: str) -> DocumentLoader:
        extension = Path(source_name).suffix.lower()
        try:
            return self._loaders[extension]
        except KeyError:
            raise UnsupportedFormatError(extension, self.supported_extensions) from None

    def load_bytes(self, raw: bytes, source_name: str) -> Document:
        """Load a document from an in-memory upload.

        Raises:
            UnsupportedFormatError: no loader is registered for the extension.
            DocumentTooLargeError: the payload exceeds ``max_upload_bytes``.
            DocumentParseError: the file is corrupt, encrypted or undecodable.
            EmptyDocumentError: parsing succeeded but produced no usable text.
        """
        if len(raw) > self.settings.max_upload_bytes:
            raise DocumentTooLargeError(len(raw), self.settings.max_upload_bytes)
        if not raw:
            raise EmptyDocumentError(f"{source_name!r} is empty.")

        loader = self.loader_for(source_name)
        raw_pages = loader.parse(raw, source_name)

        pages = []
        for page in raw_pages:
            cleaned = normalise_text(page.text, dehyphenate=self.settings.dehyphenate)
            if cleaned:
                pages.append(Page(number=page.number, text=cleaned))
            else:
                # Keep the gap visible in the logs but do not renumber the rest:
                # page numbers must keep matching the original file.
                logger.debug("Page %d of %s is empty.", page.number, source_name)

        if not pages:
            raise EmptyDocumentError(
                f"No extractable text in {source_name!r}. If this is a scanned "
                "document, it needs OCR before it can be indexed."
            )

        document = Document(
            doc_id=Document.compute_id(raw),
            source_name=source_name,
            media_type=Path(source_name).suffix.lower(),
            pages=tuple(pages),
        )
        logger.info(
            "Loaded %s (id=%s): %d page(s), %d characters.",
            document.source_name,
            document.doc_id,
            document.page_count,
            document.char_count,
        )
        return document

    def load_path(self, path: str | Path) -> Document:
        """Load a document from disk.

        Raises:
            FileNotFoundError: the path does not exist or is not a file.
            RagError: see :meth:`load_bytes`.
        """
        path = Path(path)
        if not path.is_file():
            raise FileNotFoundError(f"No such document: {path}")
        document = self.load_bytes(path.read_bytes(), path.name)
        return Document(
            doc_id=document.doc_id,
            source_name=document.source_name,
            media_type=document.media_type,
            pages=document.pages,
            source_path=path,
        )


def load_document(path: str | Path, settings: Settings | None = None) -> Document:
    """Convenience wrapper around :meth:`LoaderRegistry.load_path`."""
    return LoaderRegistry(settings).load_path(path)
