"""Domain models shared by every stage of the pipeline.

These types are the contract between modules: the loader produces a
:class:`Document`, the chunker turns it into :class:`Chunk` objects, and every
later stage (embedding, storage, retrieval, generation) carries the same
:class:`ChunkMetadata` through unchanged. That metadata is what makes source
citation possible at the end of the pipeline — the page number is attached at
load time and never lost.
"""

from __future__ import annotations

import hashlib
from dataclasses import dataclass
from pathlib import Path

# Metadata values must stay JSON/primitive-typed: ChromaDB only accepts
# str | int | float | bool in a metadata dict.
MetadataValue = str | int | float | bool


@dataclass(frozen=True, slots=True)
class Page:
    """One page of extracted text.

    ``number`` is 1-indexed to match what a human sees in a PDF viewer — a
    citation that says "page 0" is a bug report waiting to happen.
    """

    number: int
    text: str

    def __post_init__(self) -> None:
        if self.number < 1:
            raise ValueError(f"Page numbers are 1-indexed, got {self.number}.")


@dataclass(frozen=True, slots=True)
class Document:
    """A loaded document, normalised into pages of clean text.

    Attributes:
        doc_id: Stable content hash. Re-uploading identical bytes yields the
            same id, which lets the vector store skip duplicate ingestion.
        source_name: Filename shown to the user in citations.
        media_type: Extension of the original file (``.pdf``, ``.txt``, ...).
        pages: Extracted pages, in order. A plain text file yields exactly one.
    """

    doc_id: str
    source_name: str
    media_type: str
    pages: tuple[Page, ...]
    source_path: Path | None = None

    @property
    def page_count(self) -> int:
        return len(self.pages)

    @property
    def char_count(self) -> int:
        return sum(len(page.text) for page in self.pages)

    @staticmethod
    def compute_id(raw_bytes: bytes) -> str:
        """Content-addressed id: same bytes in, same id out."""
        return hashlib.sha256(raw_bytes).hexdigest()[:16]


@dataclass(frozen=True, slots=True)
class ChunkMetadata:
    """Everything needed to cite a chunk and trace it back to its source.

    ``page_start``/``page_end`` are a *range* because a chunk may straddle a
    page boundary: the chunker splits the document as one continuous text and
    then maps character offsets back onto pages, so a paragraph that runs from
    the bottom of page 3 to the top of page 4 stays intact instead of being cut
    at the page break.
    """

    doc_id: str
    source_name: str
    chunk_index: int
    page_start: int
    page_end: int
    char_start: int
    char_end: int
    token_count: int

    @property
    def citation(self) -> str:
        """Human-readable source reference, e.g. ``lecture-03.pdf (p. 4-5)``."""
        if self.page_start == self.page_end:
            pages = f"p. {self.page_start}"
        else:
            pages = f"pp. {self.page_start}-{self.page_end}"
        return f"{self.source_name} ({pages})"

    def as_dict(self) -> dict[str, MetadataValue]:
        """Flat, primitive-only representation for the vector store."""
        return {
            "doc_id": self.doc_id,
            "source_name": self.source_name,
            "chunk_index": self.chunk_index,
            "page_start": self.page_start,
            "page_end": self.page_end,
            "char_start": self.char_start,
            "char_end": self.char_end,
            "token_count": self.token_count,
        }

    @classmethod
    def from_dict(cls, data: dict[str, MetadataValue]) -> ChunkMetadata:
        """Inverse of :meth:`as_dict`, used when reading back from storage."""
        return cls(
            doc_id=str(data["doc_id"]),
            source_name=str(data["source_name"]),
            chunk_index=int(data["chunk_index"]),  # type: ignore[arg-type]
            page_start=int(data["page_start"]),  # type: ignore[arg-type]
            page_end=int(data["page_end"]),  # type: ignore[arg-type]
            char_start=int(data["char_start"]),  # type: ignore[arg-type]
            char_end=int(data["char_end"]),  # type: ignore[arg-type]
            token_count=int(data["token_count"]),  # type: ignore[arg-type]
        )


@dataclass(frozen=True, slots=True)
class Chunk:
    """A retrievable unit of text plus its provenance."""

    chunk_id: str
    text: str
    metadata: ChunkMetadata

    @staticmethod
    def make_id(doc_id: str, chunk_index: int) -> str:
        """Deterministic id, so re-ingesting a document overwrites rather than
        duplicates its chunks in the vector store."""
        return f"{doc_id}:{chunk_index:05d}"
