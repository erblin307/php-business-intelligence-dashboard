"""Centralised configuration.

Every tunable knob in the pipeline lives here — nothing is hardcoded in the
stage modules. Values are read from environment variables (or a ``.env`` file)
with the ``RAG_`` prefix, so the same code runs unchanged in a notebook, in the
FastAPI service and in CI.

Example::

    RAG_CHUNK_SIZE=256 RAG_CHUNK_OVERLAP=40 python -m rag_assistant.cli ingest ...
"""

from __future__ import annotations

from functools import lru_cache
from pathlib import Path
from typing import Literal

from pydantic import AliasChoices, Field, SecretStr, model_validator
from pydantic_settings import BaseSettings, SettingsConfigDict

# Repository root: .../rag-qa-assistant (this file is src/rag_assistant/settings.py).
PROJECT_ROOT = Path(__file__).resolve().parents[2]

LengthUnit = Literal["tokens", "characters"]

# Ordered from coarsest to finest semantic boundary. The recursive splitter
# tries each in turn and only falls through to the next when a piece is still
# too large, so it cuts at a paragraph break if it can, a sentence if it must,
# and mid-word only as a last resort.
DEFAULT_SEPARATORS: tuple[str, ...] = (
    "\n\n\n",  # section break
    "\n\n",  # paragraph
    "\n",  # line (bullet lists, slide rows)
    ". ",
    "! ",
    "? ",
    "; ",
    ", ",
    " ",
    "",
)


class Settings(BaseSettings):
    """Runtime configuration, populated from the environment."""

    model_config = SettingsConfigDict(
        env_file=".env",
        env_file_encoding="utf-8",
        env_prefix="RAG_",
        extra="ignore",
        frozen=True,
    )

    # --- paths ---------------------------------------------------------------

    data_dir: Path = Field(
        default=PROJECT_ROOT / "data",
        description="Root directory for all persisted state.",
    )
    raw_subdir: str = Field(default="raw", description="Where uploads are stored.")
    vector_subdir: str = Field(
        default="chroma", description="Where the ChromaDB index lives."
    )

    @property
    def raw_dir(self) -> Path:
        return self.data_dir / self.raw_subdir

    @property
    def vector_dir(self) -> Path:
        return self.data_dir / self.vector_subdir

    def ensure_directories(self) -> None:
        """Create the data directories. Called explicitly at startup, never on
        import — importing a module should not touch the filesystem."""
        self.raw_dir.mkdir(parents=True, exist_ok=True)
        self.vector_dir.mkdir(parents=True, exist_ok=True)

    # --- ingestion -----------------------------------------------------------

    max_upload_bytes: int = Field(
        default=25 * 1024 * 1024,
        gt=0,
        description="Reject uploads larger than this (protects the API process).",
    )
    dehyphenate: bool = Field(
        default=True,
        description=(
            "Rejoin words broken across lines by a hyphen ('informa-\\ntion' -> "
            "'information'). PDF text extraction preserves typographic hyphens "
            "that would otherwise corrupt both embeddings and keyword matching."
        ),
    )

    # --- chunking ------------------------------------------------------------

    chunk_size: int = Field(
        default=400,
        gt=0,
        description=(
            "Target chunk size, measured in `chunk_length_unit`. 400 tokens sits "
            "below the 512-token input limit of the default embedding model and "
            "holds roughly one or two paragraphs / one dense slide."
        ),
    )
    chunk_overlap: int = Field(
        default=60,
        ge=0,
        description=(
            "How much of the previous chunk is repeated at the start of the next "
            "one (~15% of chunk_size). Prevents a definition that straddles a "
            "boundary from being lost by both neighbours."
        ),
    )
    chunk_length_unit: LengthUnit = Field(
        default="tokens",
        description=(
            "Measure chunk size in tokens (matches the embedding model's real "
            "limit) or characters (faster, no tokenizer dependency)."
        ),
    )
    tokenizer_encoding: str = Field(
        default="cl100k_base",
        description=(
            "tiktoken encoding used to *count* tokens while splitting. It is an "
            "approximation of the embedding model's own tokenizer, which is why "
            "chunk_size leaves headroom below the 512-token hard limit."
        ),
    )
    allow_tokenizer_fallback: bool = Field(
        default=True,
        description=(
            "If tiktoken cannot be loaded (no network on first use, air-gapped "
            "host), estimate tokens from character count instead of failing. "
            "Set to false when exact budgeting matters more than uptime."
        ),
    )
    chars_per_token: float = Field(
        default=4.0,
        gt=0,
        description="Characters per token assumed by the offline fallback counter.",
    )
    min_chunk_chars: int = Field(
        default=64,
        ge=0,
        description=(
            "Drop chunks shorter than this. Page headers, footers and stray page "
            "numbers otherwise become chunks that match every query weakly and "
            "dilute the retrieved context."
        ),
    )
    separators: tuple[str, ...] = Field(default=DEFAULT_SEPARATORS)
    page_separator: str = Field(
        default="\n\n",
        description="Inserted between pages when the document is flattened.",
    )

    # --- embeddings (phase 2) ------------------------------------------------

    embedding_model: str = Field(
        default="intfloat/multilingual-e5-small",
        description=(
            "sentence-transformers model. Multilingual by default so Albanian "
            "and English course material can live in the same index."
        ),
    )
    embedding_batch_size: int = Field(default=32, gt=0)
    embedding_query_prefix: str = Field(
        default="query: ",
        description="E5 models are trained with asymmetric query/passage prefixes.",
    )
    embedding_passage_prefix: str = Field(default="passage: ")

    # --- retrieval (phase 3) -------------------------------------------------

    collection_name: str = Field(default="course_documents")
    retrieval_top_k: int = Field(default=5, gt=0)
    retrieval_min_score: float = Field(
        default=0.0,
        ge=0.0,
        le=1.0,
        description="Discard matches below this cosine similarity.",
    )

    # --- generation (phase 4) ------------------------------------------------

    anthropic_api_key: SecretStr | None = Field(
        default=None,
        validation_alias=AliasChoices("ANTHROPIC_API_KEY", "RAG_ANTHROPIC_API_KEY"),
    )
    llm_model: str = Field(default="claude-opus-5")
    llm_max_tokens: int = Field(default=2048, gt=0)
    llm_effort: Literal["low", "medium", "high", "xhigh", "max"] = Field(default="high")

    # --- validation ----------------------------------------------------------

    @model_validator(mode="after")
    def _check_overlap(self) -> Settings:
        if self.chunk_overlap >= self.chunk_size:
            raise ValueError(
                f"chunk_overlap ({self.chunk_overlap}) must be smaller than "
                f"chunk_size ({self.chunk_size}); otherwise chunks never advance."
            )
        return self

    @model_validator(mode="after")
    def _check_separators(self) -> Settings:
        if not self.separators:
            raise ValueError("separators must contain at least one entry.")
        return self


@lru_cache(maxsize=1)
def get_settings() -> Settings:
    """Process-wide settings singleton.

    Cached so that the FastAPI dependency, the CLI and the tests all observe the
    same object. Call ``get_settings.cache_clear()`` in tests that patch the
    environment.
    """
    return Settings()
