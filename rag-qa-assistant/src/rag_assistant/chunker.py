"""Stage 2 — chunking.

Splits a :class:`~rag_assistant.models.Document` into overlapping
:class:`~rag_assistant.models.Chunk` objects that are small enough to embed and
self-contained enough to answer from.

**The core idea.** Naive implementations chunk page by page, because that is the
easy way to keep page numbers. The cost is that every paragraph spanning a page
break gets cut in half, and half a definition retrieves poorly. This chunker
does the opposite: it flattens the document into one continuous text, records
where each page starts and ends in that text, splits the text on semantic
boundaries, and then maps each chunk's character offsets *back* onto pages. A
chunk that straddles a break stays whole and is cited as ``pp. 3-4``.

**Splitting strategy.** A recursive character splitter walks a list of
separators from coarsest to finest (section break -> paragraph -> line ->
sentence -> word -> character) and only descends when a piece is still over
budget. So the split lands on a paragraph boundary whenever one is available,
and mid-word only when a single "word" is longer than a whole chunk.

Size is measured in *tokens*, not characters, because the constraint that
actually matters is the embedding model's input limit (512 tokens for the
default model). Characters are a proxy that varies by a factor of ~2 between
prose and code.
"""

from __future__ import annotations

import bisect
import logging
from dataclasses import dataclass

from langchain_text_splitters import RecursiveCharacterTextSplitter

from rag_assistant.exceptions import ChunkingError
from rag_assistant.models import Chunk, ChunkMetadata, Document
from rag_assistant.settings import Settings, get_settings
from rag_assistant.tokenizer import get_length_counter, get_token_counter

logger = logging.getLogger(__name__)

# How many leading characters of a chunk are used to re-anchor it in the source
# text if an exact match fails (see `_locate`).
_ANCHOR_LENGTH = 48


@dataclass(frozen=True, slots=True)
class _PageSpan:
    """Half-open character range ``[start, end)`` a page occupies in the
    flattened document text."""

    page_number: int
    start: int
    end: int


class Chunker:
    """Splits documents into page-aware, overlapping chunks."""

    def __init__(self, settings: Settings | None = None) -> None:
        self.settings = settings or get_settings()
        self._length_counter = get_length_counter(self.settings)
        self._token_counter = get_token_counter(self.settings)
        self._splitter = RecursiveCharacterTextSplitter(
            chunk_size=self.settings.chunk_size,
            chunk_overlap=self.settings.chunk_overlap,
            length_function=self._length_counter.count,
            separators=list(self.settings.separators),
            # "end" keeps the separator attached to the piece it terminates, so
            # sentences retain their punctuation *and* the concatenation of all
            # pieces reproduces the source exactly — which is what makes the
            # offset lookup in `_locate` reliable.
            keep_separator="end",
            strip_whitespace=True,
        )

    # --- public API ----------------------------------------------------------

    def chunk(self, document: Document) -> list[Chunk]:
        """Split ``document`` into chunks, preserving page provenance.

        Raises:
            ChunkingError: the document produced no usable chunks.
        """
        full_text, spans = self._flatten(document)
        if not full_text.strip():
            raise ChunkingError(f"{document.source_name!r} has no text to chunk.")

        pieces = self._splitter.split_text(full_text)
        chunks: list[Chunk] = []
        cursor = 0

        # The minimum-length filter targets *split residue* — page numbers and
        # running headers that end up alone after a cut. A document that was
        # never split is kept whole however short it is, because a two-line note
        # is legitimate content, not residue.
        drop_short = len(pieces) > 1

        for piece in pieces:
            text = piece.strip()
            if drop_short and len(text) < self.settings.min_chunk_chars:
                logger.debug(
                    "Dropping %d-char fragment from %s (below min_chunk_chars=%d).",
                    len(text),
                    document.source_name,
                    self.settings.min_chunk_chars,
                )
                continue

            start = self._locate(full_text, text, cursor)
            end = start + len(text)
            cursor = start + 1

            page_start, page_end = self._pages_for_range(spans, start, end)
            index = len(chunks)
            chunks.append(
                Chunk(
                    chunk_id=Chunk.make_id(document.doc_id, index),
                    text=text,
                    metadata=ChunkMetadata(
                        doc_id=document.doc_id,
                        source_name=document.source_name,
                        chunk_index=index,
                        page_start=page_start,
                        page_end=page_end,
                        char_start=start,
                        char_end=end,
                        token_count=self._token_counter.count(text),
                    ),
                )
            )

        if not chunks:
            raise ChunkingError(
                f"{document.source_name!r} produced no chunks longer than "
                f"min_chunk_chars={self.settings.min_chunk_chars}."
            )

        logger.info(
            "Chunked %s into %d chunk(s) (target %d %s, overlap %d).",
            document.source_name,
            len(chunks),
            self.settings.chunk_size,
            self.settings.chunk_length_unit,
            self.settings.chunk_overlap,
        )
        return chunks

    def chunk_many(self, documents: list[Document]) -> list[Chunk]:
        """Chunk several documents, keeping per-document ids independent."""
        return [chunk for document in documents for chunk in self.chunk(document)]

    # --- internals -----------------------------------------------------------

    def _flatten(self, document: Document) -> tuple[str, list[_PageSpan]]:
        """Concatenate pages into one text and record each page's char range."""
        separator = self.settings.page_separator
        parts: list[str] = []
        spans: list[_PageSpan] = []
        offset = 0

        for position, page in enumerate(document.pages):
            if position > 0:
                parts.append(separator)
                offset += len(separator)
            spans.append(
                _PageSpan(
                    page_number=page.number,
                    start=offset,
                    end=offset + len(page.text),
                )
            )
            parts.append(page.text)
            offset += len(page.text)

        return "".join(parts), spans

    @staticmethod
    def _locate(haystack: str, needle: str, cursor: int) -> int:
        """Find where ``needle`` starts in ``haystack``, at or after ``cursor``.

        The splitter returns pieces in document order, so a forward-only search
        is both correct and cheap. The fallbacks matter because whitespace
        stripping can make a piece differ from the source by a few leading
        characters; losing the offset would mean losing the page citation, so we
        degrade to an approximate anchor rather than failing the ingest.
        """
        index = haystack.find(needle, cursor)
        if index != -1:
            return index

        anchor = needle[:_ANCHOR_LENGTH]
        index = haystack.find(anchor, cursor)
        if index != -1:
            return index

        logger.warning(
            "Could not locate a chunk in its source text; falling back to the "
            "previous offset. Page citations for this chunk may be approximate."
        )
        return cursor

    @staticmethod
    def _pages_for_range(
        spans: list[_PageSpan], start: int, end: int
    ) -> tuple[int, int]:
        """Map a character range onto the page(s) it overlaps.

        ``spans`` is sorted and non-overlapping, so a binary search finds the
        first candidate page in O(log n) instead of scanning every page of a
        300-page PDF for every chunk.
        """
        if not spans:
            return (1, 1)

        starts = [span.start for span in spans]
        first = max(0, bisect.bisect_right(starts, start) - 1)

        page_start = spans[first].page_number
        page_end = page_start
        for span in spans[first:]:
            if span.start >= end:
                break
            page_end = span.page_number
        return (page_start, max(page_start, page_end))


def chunk_document(document: Document, settings: Settings | None = None) -> list[Chunk]:
    """Convenience wrapper around :meth:`Chunker.chunk`."""
    return Chunker(settings).chunk(document)
