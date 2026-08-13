"""RAG Q&A Assistant.

Retrieval-augmented question answering over course documents, with citations.

The package is organised as one module per pipeline stage so that each stage can be
read, tested and swapped independently:

    loader.py      raw bytes  -> Document (pages of clean text)
    chunker.py     Document   -> list[Chunk] (page-aware, overlapping)
    embeddings.py  Chunk      -> vector          (phase 2)
    vectorstore.py vector     -> persisted index (phase 2)
    retriever.py   question   -> relevant chunks (phase 3)
    generator.py   chunks     -> cited answer    (phase 4)
"""

from rag_assistant.__version__ import __version__

__all__ = ["__version__"]
