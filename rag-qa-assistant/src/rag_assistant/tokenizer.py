"""Token counting.

Chunk size is measured in tokens because that is the unit the embedding model
actually limits (512 for the default model), and because characters are a poor
proxy — the same 1000 characters can be 150 tokens of English prose or 400
tokens of code.

Two counters are provided behind one interface:

* :class:`TiktokenCounter` — accurate, but ``tiktoken`` downloads its BPE table
  on first use, so it needs network access (or a warmed
  ``TIKTOKEN_CACHE_DIR``) once per machine.
* :class:`HeuristicTokenCounter` — ``len(text) / chars_per_token``. Less exact,
  but dependency-free and offline.

The factory prefers the accurate one and falls back with a warning, so an
air-gapped deployment degrades in quality rather than crashing at ingest time.
Set ``RAG_ALLOW_TOKENIZER_FALLBACK=false`` to make that situation a hard error
instead — the right choice when exact budgeting matters more than uptime.

Note that even the accurate counter is an *approximation of the embedding
model's* tokenizer: ``cl100k_base`` is not the tokenizer sentence-transformers
uses. That is deliberate and cheap — it is why ``chunk_size`` is set to 400
rather than 512, leaving headroom so an underestimate cannot cause silent
truncation.
"""

from __future__ import annotations

import logging
from functools import lru_cache
from typing import Protocol, runtime_checkable

from rag_assistant.exceptions import ConfigurationError
from rag_assistant.settings import Settings, get_settings

logger = logging.getLogger(__name__)


@runtime_checkable
class TokenCounter(Protocol):
    """Counts tokens in a string."""

    name: str

    def count(self, text: str) -> int: ...


class TiktokenCounter:
    """Exact BPE token counts via ``tiktoken``."""

    def __init__(self, encoding_name: str) -> None:
        import tiktoken  # imported lazily: the heuristic path must not need it

        self.encoding_name = encoding_name
        self.name = f"tiktoken:{encoding_name}"
        self._encoding = tiktoken.get_encoding(encoding_name)

    def count(self, text: str) -> int:
        # disallowed_special=() stops tiktoken raising on text that happens to
        # contain a special-token literal such as "<|endoftext|>" — user
        # documents are arbitrary text, not prompts.
        return len(self._encoding.encode(text, disallowed_special=()))


class HeuristicTokenCounter:
    """Offline approximation: ``ceil(len(text) / chars_per_token)``."""

    def __init__(self, chars_per_token: float) -> None:
        if chars_per_token <= 0:
            raise ConfigurationError("chars_per_token must be positive.")
        self.chars_per_token = chars_per_token
        self.name = f"heuristic:{chars_per_token}"

    def count(self, text: str) -> int:
        return -(-len(text) // int(self.chars_per_token)) if text else 0


class CharacterCounter:
    """Identity counter, used when ``chunk_length_unit='characters'``."""

    name = "characters"

    def count(self, text: str) -> int:
        return len(text)


@lru_cache(maxsize=4)
def _build_token_counter(
    encoding_name: str,
    chars_per_token: float,
    allow_fallback: bool,
) -> TokenCounter:
    try:
        return TiktokenCounter(encoding_name)
    except Exception as exc:  # ImportError, or a network failure on first use
        if not allow_fallback:
            raise ConfigurationError(
                f"Could not load the {encoding_name!r} tokenizer ({exc}). Install "
                "tiktoken and warm its cache, or set "
                "RAG_ALLOW_TOKENIZER_FALLBACK=true to use the character-based "
                "estimate instead."
            ) from exc
        logger.warning(
            "Tokenizer %r unavailable (%s); falling back to a ~%.1f chars/token "
            "estimate. Chunk sizes will be approximate.",
            encoding_name,
            exc,
            chars_per_token,
        )
        return HeuristicTokenCounter(chars_per_token)


def get_token_counter(settings: Settings | None = None) -> TokenCounter:
    """Return the token counter, cached per configuration.

    Always token-based: chunk *metadata* records a token count even when the
    splitter itself is configured to measure length in characters, so the
    figure means the same thing in every deployment.
    """
    settings = settings or get_settings()
    return _build_token_counter(
        settings.tokenizer_encoding,
        settings.chars_per_token,
        settings.allow_tokenizer_fallback,
    )


def get_length_counter(settings: Settings | None = None) -> TokenCounter:
    """Return the counter the splitter uses to measure ``chunk_size``."""
    settings = settings or get_settings()
    if settings.chunk_length_unit == "characters":
        return CharacterCounter()
    return get_token_counter(settings)


def count_tokens(text: str, settings: Settings | None = None) -> int:
    """Convenience wrapper around :meth:`TokenCounter.count`."""
    return get_token_counter(settings).count(text)
