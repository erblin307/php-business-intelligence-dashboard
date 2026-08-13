"""Command line entry point.

Phase 1 exposes a single command, ``inspect``, which runs the ingestion half of
the pipeline (load -> chunk) and prints what it produced. It exists so chunking
decisions can be *seen* — change ``RAG_CHUNK_SIZE`` and watch the boundaries
move — before any embedding or vector store is involved.

    python -m rag_assistant.cli inspect data/samples/rag-intro.md
    RAG_CHUNK_SIZE=120 python -m rag_assistant.cli inspect notes.pdf --preview 3
"""

from __future__ import annotations

import argparse
import logging
import sys
from pathlib import Path

from rag_assistant.chunker import Chunker
from rag_assistant.exceptions import RagError
from rag_assistant.loader import LoaderRegistry
from rag_assistant.models import Chunk
from rag_assistant.settings import get_settings
from rag_assistant.tokenizer import get_length_counter

_PREVIEW_CHARS = 240


def _build_parser() -> argparse.ArgumentParser:
    parser = argparse.ArgumentParser(prog="rag_assistant", description=__doc__)
    parser.add_argument(
        "-v", "--verbose", action="store_true", help="Show debug logging."
    )
    subparsers = parser.add_subparsers(dest="command", required=True)

    inspect = subparsers.add_parser(
        "inspect", help="Load and chunk a document, then print the result."
    )
    inspect.add_argument("path", type=Path, help="Path to a .pdf, .txt or .md file.")
    inspect.add_argument(
        "--preview",
        type=int,
        default=2,
        metavar="N",
        help="Print the first N chunks in full (default: 2).",
    )
    return parser


def _print_preview(chunk: Chunk) -> None:
    text = (
        chunk.text
        if len(chunk.text) <= _PREVIEW_CHARS
        else (chunk.text[:_PREVIEW_CHARS] + " [...]")
    )
    print(f"\n  [{chunk.metadata.chunk_index}] {chunk.metadata.citation}")
    print(
        f"      id={chunk.chunk_id}  tokens={chunk.metadata.token_count}  "
        f"chars={len(chunk.text)}  "
        f"offsets={chunk.metadata.char_start}-{chunk.metadata.char_end}"
    )
    print("      " + text.replace("\n", "\n      "))


def command_inspect(path: Path, preview: int) -> int:
    settings = get_settings()
    document = LoaderRegistry(settings).load_path(path)
    chunks = Chunker(settings).chunk(document)

    token_counts = [chunk.metadata.token_count for chunk in chunks]
    print(f"Document : {document.source_name}  (id={document.doc_id})")
    print(f"Pages    : {document.page_count}")
    print(f"Chars    : {document.char_count}")
    print(
        f"Chunking : size={settings.chunk_size} {settings.chunk_length_unit}, "
        f"overlap={settings.chunk_overlap}, counter={get_length_counter(settings).name}"
    )
    print(
        f"Chunks   : {len(chunks)}  "
        f"(tokens min={min(token_counts)} "
        f"avg={sum(token_counts) // len(token_counts)} max={max(token_counts)})"
    )

    for chunk in chunks[: max(preview, 0)]:
        _print_preview(chunk)
    if preview < len(chunks):
        print(f"\n  ... {len(chunks) - preview} more chunk(s)")
    return 0


def main(argv: list[str] | None = None) -> int:
    args = _build_parser().parse_args(argv)
    logging.basicConfig(
        level=logging.DEBUG if args.verbose else logging.INFO,
        format="%(levelname)-8s %(name)s: %(message)s",
    )

    try:
        if args.command == "inspect":
            return command_inspect(args.path, args.preview)
    except FileNotFoundError as exc:
        print(f"error: {exc}", file=sys.stderr)
        return 2
    except RagError as exc:
        print(f"error: {exc}", file=sys.stderr)
        return 1

    return 0


if __name__ == "__main__":
    raise SystemExit(main())
