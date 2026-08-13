from __future__ import annotations

from itertools import pairwise

import pytest

from rag_assistant.chunker import Chunker
from rag_assistant.exceptions import ChunkingError
from rag_assistant.models import Document, Page
from rag_assistant.tokenizer import get_token_counter

PARAGRAPH = (
    "Retrieval augmented generation combines a retriever and a generator so "
    "that the model answers from supplied documents instead of its own "
    "parameters. "
)


def make_document(pages: list[str], doc_id: str = "doc123") -> Document:
    return Document(
        doc_id=doc_id,
        source_name="lecture.pdf",
        media_type=".pdf",
        pages=tuple(Page(number=i, text=t) for i, t in enumerate(pages, start=1)),
    )


# --- basic splitting ---------------------------------------------------------


def test_short_document_yields_one_chunk(settings):
    document = make_document(["A single short paragraph about vector search."])

    chunks = Chunker(settings).chunk(document)

    assert len(chunks) == 1
    assert chunks[0].text == document.pages[0].text
    assert chunks[0].metadata.chunk_index == 0


def test_long_document_is_split_into_several_chunks(small_chunk_settings):
    document = make_document([PARAGRAPH * 8])

    chunks = Chunker(small_chunk_settings).chunk(document)

    assert len(chunks) > 1


def test_chunks_stay_within_the_configured_size(small_chunk_settings):
    document = make_document([PARAGRAPH * 8])

    chunks = Chunker(small_chunk_settings).chunk(document)

    assert all(len(chunk.text) <= small_chunk_settings.chunk_size for chunk in chunks)


def test_token_budget_is_respected_in_token_mode(settings):
    document = make_document([PARAGRAPH * 40])

    chunks = Chunker(settings).chunk(document)

    assert len(chunks) > 1
    assert all(chunk.metadata.token_count <= settings.chunk_size for chunk in chunks)


def test_token_count_metadata_matches_the_tokenizer(settings):
    counter = get_token_counter(settings)
    chunks = Chunker(settings).chunk(make_document([PARAGRAPH * 3]))

    for chunk in chunks:
        assert chunk.metadata.token_count == counter.count(chunk.text)


def test_consecutive_chunks_overlap(small_chunk_settings):
    """Overlap is what keeps a definition split across a boundary retrievable."""
    document = make_document([PARAGRAPH * 8])

    chunks = Chunker(small_chunk_settings).chunk(document)

    overlapping = [
        later.metadata.char_start < earlier.metadata.char_end
        for earlier, later in pairwise(chunks)
    ]
    assert any(overlapping), "expected at least some overlap between neighbours"


def test_chunk_boundaries_prefer_paragraph_breaks(small_chunk_settings):
    """The recursive splitter should cut at the blank line rather than
    mid-sentence, because a paragraph is a self-contained unit of meaning."""
    first = "A" * 90
    second = "B" * 90
    document = make_document([f"{first}\n\n{second}"])

    chunks = Chunker(small_chunk_settings).chunk(document)

    assert [chunk.text for chunk in chunks] == [first, second]


# --- offsets and page attribution --------------------------------------------


def test_char_offsets_point_back_at_the_source_text(small_chunk_settings):
    document = make_document([PARAGRAPH * 6, PARAGRAPH * 6])
    chunker = Chunker(small_chunk_settings)
    full_text, _ = chunker._flatten(document)

    for chunk in chunker.chunk(document):
        start, end = chunk.metadata.char_start, chunk.metadata.char_end
        assert full_text[start:end] == chunk.text


def test_page_number_follows_the_content(settings):
    document = make_document(
        [
            "Introduction to the course. " * 20,
            "Sorting algorithms explained. " * 20,
            "UNIQUEMARKER appears only here. " * 20,
        ]
    )

    chunks = Chunker(settings).chunk(document)
    marked = [chunk for chunk in chunks if "UNIQUEMARKER" in chunk.text]

    assert marked
    assert all(chunk.metadata.page_start == 3 for chunk in marked)


def test_chunk_spanning_a_page_break_is_cited_as_a_range(small_chunk_settings):
    """The whole point of flattening before splitting: a paragraph that runs
    across a page break stays intact and reports both pages."""
    document = make_document(["Ends here alpha beta", "gamma delta starts here"])

    chunks = Chunker(small_chunk_settings).chunk(document)

    assert len(chunks) == 1
    assert (chunks[0].metadata.page_start, chunks[0].metadata.page_end) == (1, 2)
    assert chunks[0].metadata.citation == "lecture.pdf (pp. 1-2)"


def test_single_page_citation_format(settings):
    chunks = Chunker(settings).chunk(make_document(["Only one page of content."]))

    assert chunks[0].metadata.citation == "lecture.pdf (p. 1)"


# --- filtering and ids -------------------------------------------------------


def test_tiny_fragments_are_dropped(small_chunk_settings):
    """A stray page number must not become a chunk that matches every query."""
    # Overlap is disabled here so the assertion isolates the length filter:
    # with overlap on, the tail of the previous chunk is repeated by design.
    settings = small_chunk_settings.model_copy(update={"chunk_overlap": 0})
    body = "A" * 120
    document = make_document([f"{body}\n\n7"])

    chunks = Chunker(settings).chunk(document)

    assert [chunk.text for chunk in chunks] == [body]


def test_chunk_indices_are_contiguous_after_filtering(small_chunk_settings):
    document = make_document([PARAGRAPH * 8])

    chunks = Chunker(small_chunk_settings).chunk(document)

    assert [chunk.metadata.chunk_index for chunk in chunks] == list(range(len(chunks)))


def test_chunk_ids_are_deterministic(settings):
    document = make_document([PARAGRAPH * 4])

    first = Chunker(settings).chunk(document)
    second = Chunker(settings).chunk(document)

    assert [chunk.chunk_id for chunk in first] == [chunk.chunk_id for chunk in second]
    assert first[0].chunk_id == "doc123:00000"


def test_ids_are_namespaced_per_document(settings):
    chunks_a = Chunker(settings).chunk(make_document([PARAGRAPH], doc_id="aaa"))
    chunks_b = Chunker(settings).chunk(make_document([PARAGRAPH], doc_id="bbb"))

    assert not set(c.chunk_id for c in chunks_a) & set(c.chunk_id for c in chunks_b)


# --- error handling ----------------------------------------------------------


def test_whitespace_only_document_raises(settings):
    document = Document(
        doc_id="empty",
        source_name="blank.txt",
        media_type=".txt",
        pages=(Page(number=1, text="   "),),
    )

    with pytest.raises(ChunkingError):
        Chunker(settings).chunk(document)


def test_short_document_is_kept_whole_rather_than_filtered_away(settings):
    """min_chunk_chars removes split residue, not legitimately short files."""
    document = make_document(["A short note."])

    chunks = Chunker(settings).chunk(document)

    assert [chunk.text for chunk in chunks] == ["A short note."]


def test_overlap_must_be_smaller_than_chunk_size():
    """An overlap larger than the chunk size makes the window never advance."""
    from rag_assistant.settings import Settings

    with pytest.raises(ValueError, match="chunk_overlap"):
        Settings(chunk_size=100, chunk_overlap=999, _env_file=None)


def test_chunk_many_keeps_documents_independent(settings):
    documents = [
        make_document([PARAGRAPH * 2], doc_id="one"),
        make_document([PARAGRAPH * 2], doc_id="two"),
    ]

    chunks = Chunker(settings).chunk_many(documents)

    assert {chunk.metadata.doc_id for chunk in chunks} == {"one", "two"}
    assert all(chunk.metadata.chunk_index == 0 for chunk in chunks)
