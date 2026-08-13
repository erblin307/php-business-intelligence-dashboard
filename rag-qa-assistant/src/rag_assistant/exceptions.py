"""Exception hierarchy for the RAG pipeline.

Every failure the pipeline can produce inherits from :class:`RagError`, so an API
layer can catch one base class and map it to an HTTP status without importing the
internals of every stage.
"""

from __future__ import annotations


class RagError(Exception):
    """Base class for every error raised by this package."""


# --- ingestion ---------------------------------------------------------------


class DocumentError(RagError):
    """Base class for problems with an input document."""


class UnsupportedFormatError(DocumentError):
    """The file extension has no registered loader."""

    def __init__(self, extension: str, supported: tuple[str, ...]) -> None:
        self.extension = extension
        self.supported = supported
        super().__init__(
            f"Unsupported file type {extension!r}. Supported types: "
            f"{', '.join(sorted(supported))}."
        )


class DocumentTooLargeError(DocumentError):
    """The upload exceeds the configured size limit."""

    def __init__(self, size_bytes: int, limit_bytes: int) -> None:
        self.size_bytes = size_bytes
        self.limit_bytes = limit_bytes
        super().__init__(
            f"Document is {size_bytes / 1_048_576:.1f} MB, which exceeds the "
            f"{limit_bytes / 1_048_576:.1f} MB limit."
        )


class DocumentParseError(DocumentError):
    """The file could not be parsed (corrupt, encrypted, or malformed)."""


class EmptyDocumentError(DocumentError):
    """The file parsed correctly but yielded no usable text.

    The usual cause is a scanned PDF that contains images instead of a text
    layer; such a file needs OCR before it can be indexed.
    """


# --- chunking ----------------------------------------------------------------


class ChunkingError(RagError):
    """The document could not be split into chunks."""


# --- configuration -----------------------------------------------------------


class ConfigurationError(RagError):
    """A setting is missing or inconsistent."""
