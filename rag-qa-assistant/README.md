# RAG Q&A Assistant

Ask questions about your own course material — lecture PDFs, notes, slides — and
get answers that are grounded in those documents and carry a citation back to
the page they came from.

The system answers **only** from the uploaded documents. When the documents do
not contain the answer, it says so instead of falling back on the model's own
training data. That constraint is the whole point: an answer you cannot trace to
a source is not useful for studying.

> **Status:** phase 1 of 5 complete (ingestion: loading + chunking). The
> roadmap at the bottom shows what each remaining phase adds.

---

## Architecture

```
                        INGESTION (once per document)
   ┌──────────┐
   │ PDF /txt │
   │  upload  │
   └────┬─────┘
        │  raw bytes
        ▼
   ┌─────────────┐   Document        ┌─────────────┐   list[Chunk]
   │  loader.py  │──(pages of text,──▶│ chunker.py  │──(text + page ──┐
   │             │   page numbers)    │             │   provenance)   │
   └─────────────┘                    └─────────────┘                 │
    pypdf extraction,                  flatten → split on              │
    text normalisation                 semantic boundaries →           │
                                       map offsets back to pages       │
                                                                       ▼
   ┌──────────────┐   vectors + metadata          ┌──────────────────────┐
   │ vectorstore  │◀──────────────────────────────│    embeddings.py     │
   │  .py         │                               │ sentence-transformers│
   │  (ChromaDB,  │                               └──────────────────────┘
   │   persisted) │
   └──────┬───────┘
          │
══════════╪════════════════════════════════════════════════════════════════
          │             QUERYING (once per question)
          │
          │   top-k nearest chunks        ┌──────────────┐
          └──────────────────────────────▶│ retriever.py │
                                          └──────┬───────┘
   ┌──────────┐   question                       │ retrieved chunks
   │   user   │──────────────────────────────────┤ + their citations
   └──────────┘                                  ▼
        ▲                              ┌───────────────────┐
        │                              │   generator.py    │
        │      answer + citations      │  Claude, prompted │
        └──────────────────────────────│  to answer only   │
                                       │  from the context │
                                       └───────────────────┘

   Surfaces:  api.py (FastAPI)  ·  app.py (Streamlit)  ·  cli.py (terminal)
```

Every stage is one module with one job, and the boundary between them is a
plain dataclass (`Document`, `Chunk`, `ChunkMetadata` in `models.py`). Swapping
ChromaDB for pgvector, or sentence-transformers for a hosted embedding API,
touches exactly one file.

### The citation chain

Source attribution is not bolted on at the end — it is carried from the first
stage to the last:

```
loader     Page(number=3, text=...)          page number captured at extraction
chunker    ChunkMetadata(page_start=3, ...)  offsets mapped back onto pages
store      metadata persisted alongside the vector
retriever  metadata returned with the match
generator  "[1] lecture-03.pdf (p. 3)" rendered into the prompt and the answer
```

If page numbers are dropped at load time — which is what happens when a PDF is
concatenated into one string — no amount of prompt engineering later can
recover them.

---

## Project structure

```
rag-qa-assistant/
├── src/rag_assistant/
│   ├── settings.py      centralised config (pydantic-settings, env-driven)
│   ├── models.py        Document, Page, Chunk, ChunkMetadata
│   ├── exceptions.py    one error hierarchy for the whole pipeline
│   ├── tokenizer.py     token counting, with an offline fallback
│   ├── loader.py        stage 1 — bytes → Document
│   ├── chunker.py       stage 2 — Document → list[Chunk]
│   └── cli.py           terminal entry point
├── tests/               pytest suite (no network, no fixtures on disk)
├── data/
│   ├── samples/         a sample document to try the pipeline on
│   ├── raw/             uploaded documents (git-ignored)
│   └── chroma/          persisted vector index (git-ignored)
├── pyproject.toml
└── .env.example
```

---

## Quickstart

```bash
python -m venv .venv && source .venv/bin/activate
pip install -e ".[dev]"
cp .env.example .env          # only needed from phase 4 (generation)

# Load + chunk a document and look at what came out
python -m rag_assistant.cli inspect data/samples/rag-intro.md

# Same document, much smaller chunks — watch the boundaries move
RAG_CHUNK_SIZE=120 RAG_CHUNK_OVERLAP=30 \
  python -m rag_assistant.cli inspect data/samples/rag-intro.md --preview 3

pytest
```

Nothing is hardcoded: every value below is an environment variable, listed with
its default in `.env.example` and documented in `settings.py`.

---

## Design decisions

### Orchestration: LangChain, LlamaIndex, or neither?

**Decision: use `langchain-text-splitters` as a library, and write the
orchestration by hand.**

LlamaIndex is the more RAG-native framework — `VectorStoreIndex(...).as_query_engine()`
gives you retrieval, prompt assembly, synthesis and citation in a single call.
That is exactly the reason not to use it here. This is a project whose purpose
is to demonstrate that I understand each of those steps; hiding the retrieval
policy, the prompt and the citation logic inside a query engine would leave
nothing to explain. LangChain's `Chain`/`Agent` abstractions have the same
problem at a higher cost in indirection.

What a framework *is* genuinely better at is the boring, well-tested parts. So
this project takes the splitter — a small, focused dependency that implements
recursive separator descent correctly — and leaves the pipeline itself as
ordinary Python: about 200 lines that can be read top to bottom.

The trade-off is real: a production system that needs 30 loaders, query
rewriting and re-ranking will get there faster with LlamaIndex, and swapping to
it later would mean rewriting the retrieval and generation stages.

### Embeddings: a local multilingual model, not an API

**Decision: `intfloat/multilingual-e5-small` via sentence-transformers.**

| | local sentence-transformers | OpenAI `text-embedding-3-small` |
|---|---|---|
| cost | free | ~$0.02 / 1M tokens |
| setup | ~120 MB model download | API key, third API dependency |
| privacy | documents never leave the machine | documents sent to a third party |
| offline / reproducible | yes | no |
| quality (English) | good | slightly better |
| non-English | good (multilingual model) | good |

Three reasons for local: a demo that needs no paid key runs on any reviewer's
machine; course notes are private material; and it keeps the project honest
about the fact that the *only* place an external API is needed is generation.

Multilingual matters specifically here — course material is often in Albanian,
sometimes mixed with English terminology. An English-only model such as
`bge-small-en` would embed Albanian text into near-noise, and retrieval would
fail before generation ever ran. E5 models are trained with asymmetric
prefixes (`query: ` / `passage: `); those live in `settings.py` and are applied
in phase 2, because forgetting them measurably degrades retrieval.

### Generation: Claude Opus 5

Chosen for instruction-following on the constraint that matters most in RAG —
staying inside the provided context and abstaining when it is insufficient. The
model id, token limit and effort level are configuration, not code.

---

## Chunking: the decisions and their trade-offs

### Why chunk at all

Three separate limits force it. The embedding model accepts a bounded input
(512 tokens for the default model) and silently truncates beyond it. A single
embedding is one point in space, so the more topics a passage covers the more
its vector drifts toward the average of all of them and matches nothing
strongly. And the retrieved text goes into the prompt, where it costs money and
crowds out other passages.

### Chunk size: small vs large

| | small chunks (~100 tokens) | large chunks (~1000 tokens) |
|---|---|---|
| retrieval precision | **high** — the vector represents one idea | low — one vector averages many ideas |
| answer completeness | **low** — context is cut off mid-argument | **high** — the full reasoning is present |
| dangling references | frequent ("this algorithm", "as shown above") | rare |
| chunks per document | many → more storage, slower search | few |
| prompt cost per question | low per chunk, but you need more of them | high |
| truncation risk | none | real, once past the model's input limit |

The failure modes are opposite and both are silent. Too small: retrieval finds
the right chunk and the answer is still wrong, because the sentence that
qualified the statement was in the neighbouring chunk. Too large: the right
passage exists in the index but never ranks in the top-k, because its embedding
is diluted by three unrelated paragraphs sharing the same vector.

**Default: 400 tokens.** The reasoning:

- The embedding model's hard limit is 512 tokens. 400 leaves ~20% headroom for
  the `passage: ` prefix and for the fact that our token counter
  (`cl100k_base`) is not the model's own tokenizer — an underestimate must not
  turn into silent truncation.
- 400 tokens is roughly 1,600 characters: one or two full paragraphs of lecture
  notes, or one dense slide. That is the granularity at which an explanation in
  course material is actually self-contained.
- It keeps a 5-chunk context window at ~2,000 tokens, which is cheap enough to
  send on every question.

This is a starting point, not a universal answer. Dense mathematical text or
slide decks with short bullets do better at 200–256; narrative textbook prose
does better at 600–800. The value is one environment variable, so it can be
tuned against a real evaluation set rather than argued about.

### Overlap: 60 tokens (15%)

Splitting is a guess about where meaning ends, and it is sometimes wrong. If a
definition begins two lines before a boundary, a zero-overlap split leaves both
neighbours holding half of it, and neither retrieves well. Repeating the tail of
each chunk at the head of the next means the definition survives whole in at
least one of them.

The cost is duplication: 15% overlap means ~15% more chunks to store, embed and
search, and the chance of two near-identical chunks both appearing in the same
top-k result (deduplication in the retriever, phase 3, handles that). Common
practice is 10–20%; below that the guarantee weakens, above it the redundancy
stops paying for itself.

One honest detail: overlap is applied at *split granularity*. If a single
paragraph already fills an entire chunk, the splitter has no finer piece to
carry over, and two neighbouring chunks may not overlap at all. Overlap is a
best-effort safety net, not an invariant — which is exactly what the test suite
asserts.

### Where to cut: recursive separator descent

The splitter tries separators from coarsest to finest and only descends when a
piece is still over budget:

```
"\n\n\n"  section break     ─┐  prefer these: a paragraph is a unit of meaning
"\n\n"    paragraph          │
"\n"      line (bullets)     │
". "      sentence          ─┘
", " " "  clause, word       ┐  accept these: better than losing the text
""        character         ─┘  last resort — only for a "word" longer than a chunk
```

The alternative — a fixed-width window — is one line of code and cuts through
the middle of sentences, producing chunks that start mid-clause and embed
poorly.

### Measuring size in tokens, not characters

The constraint that actually binds is the embedding model's token limit.
Characters are a proxy that varies by roughly a factor of two between prose and
code, so a character-based limit is either wasteful or occasionally
truncating. `tiktoken` counts tokens exactly; `chunk_length_unit=characters` is
available for deployments that want no tokenizer dependency.

`tiktoken` downloads its table on first use. On a machine without network
access, `tokenizer.py` falls back to a ~4 characters/token estimate and logs a
warning rather than failing the ingest — set
`RAG_ALLOW_TOKENIZER_FALLBACK=false` to make it a hard error instead.

### Page boundaries: flatten first, map back afterwards

The obvious way to keep page numbers is to chunk each page separately. It is
also wrong: every paragraph that crosses a page break gets cut in half, and PDFs
break pages mid-sentence constantly.

This chunker flattens the document into one continuous text, records the
character range each page occupies, splits the text, and then maps each chunk's
offsets back onto pages via binary search. A chunk that spans a break stays
intact and reports `pp. 3-4`. The extra machinery is about thirty lines and it
is the difference between "some of my citations are wrong" and citations that
are always right.

### What gets thrown away

Chunks shorter than `min_chunk_chars` (64) are dropped — running headers, page
numbers and footer fragments that would otherwise become retrievable chunks
matching every query weakly. The filter applies only to *split residue*: a
document that was never split is kept whole no matter how short, because a
two-line note is content, not noise.

---

## Testing

```bash
pytest                      # 35 tests, no network, no binary fixtures
pytest --cov=rag_assistant
```

The PDF tests build valid PDFs in memory (`tests/pdf_fixture.py`) rather than
committing binary files, so the fixtures are readable and reviewable in the
diff. The suite asserts the behaviours that are easy to break silently: page
attribution survives chunking, chunk offsets point back at the real source
text, overlap exists, tiny fragments are filtered, ids are deterministic, and a
scanned PDF is reported rather than indexed as empty.

---

## Roadmap

| Phase | Scope | Modules | Status |
|---|---|---|---|
| 1 | Loading and chunking | `loader.py`, `chunker.py`, `tokenizer.py` | done |
| 2 | Embeddings and vector storage | `embeddings.py`, `vectorstore.py` | next |
| 3 | Retrieval (top-k, dedup, thresholds) | `retriever.py` | |
| 4 | Generation and prompt design | `generator.py`, `prompts.py` | |
| 5 | HTTP API and UI | `api.py`, `app.py` | |

## License

MIT
