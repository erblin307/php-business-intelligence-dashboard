from __future__ import annotations

import pytest

from rag_assistant.settings import Settings


@pytest.fixture
def settings(tmp_path) -> Settings:
    """Default settings pointed at a throwaway data directory.

    ``_env_file=None`` keeps a developer's local ``.env`` from leaking into the
    test run and making results machine-dependent.
    """
    return Settings(data_dir=tmp_path, _env_file=None)


@pytest.fixture
def small_chunk_settings(tmp_path) -> Settings:
    """Character-based, deliberately tiny chunks.

    Character units make the assertions in the chunker tests exact and
    readable; token behaviour is covered separately.
    """
    return Settings(
        data_dir=tmp_path,
        chunk_size=120,
        chunk_overlap=30,
        chunk_length_unit="characters",
        min_chunk_chars=10,
        _env_file=None,
    )
