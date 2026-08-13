# Lecture 1 — Retrieval-Augmented Generation

## 1. Why retrieval at all

A large language model stores what it learned during training in its weights.
That knowledge is frozen at the training cutoff, it cannot be audited, and the
model has no way to tell you where a claim came from. For a question about a
specific course, a specific textbook, or an internal document, none of that is
acceptable: the answer must come from the material, and the student must be able
to check it.

Retrieval-Augmented Generation (RAG) addresses this by separating *knowing* from
*reasoning*. The documents remain outside the model in a searchable index. At
question time the system retrieves the passages that are most likely to contain
the answer and places them in the prompt. The model's job is reduced to reading
those passages and writing an answer grounded in them.

## 2. The pipeline

Ingestion happens once per document:

1. **Loading.** Extract text from the source format, keeping page structure so
   answers can be cited later.
2. **Chunking.** Split the text into passages small enough to embed and
   self-contained enough to answer from.
3. **Embedding.** Map each chunk to a vector such that semantically similar
   texts land close together.
4. **Storage.** Persist the vectors together with their metadata.

Querying happens once per question:

5. **Retrieval.** Embed the question with the same model and find the nearest
   chunks by cosine similarity.
6. **Generation.** Put those chunks in the prompt with an instruction to answer
   only from them, and to say so when they are insufficient.

## 3. Why chunk size is the first real decision

Chunks that are too small retrieve precisely but answer badly: a single sentence
often lacks the context that makes it meaningful, and the pronoun in it refers to
something two sentences earlier. Chunks that are too large retrieve badly but
answer well: one embedding has to represent several topics at once, so its vector
sits in the average of all of them and matches no specific question strongly.

The usual compromise is a chunk of roughly one to three paragraphs with a small
overlap between neighbours, so that a definition sitting exactly on a boundary is
still fully present in at least one chunk.

## 4. Failure modes to expect

Retrieval failures dominate. If the correct passage is not in the retrieved set,
no amount of prompting will produce a correct answer — the generator simply
cannot see it. Measure retrieval separately from generation, otherwise a bad
answer is impossible to diagnose.

The second failure mode is the model answering from its own parameters when the
context is insufficient. The system prompt must make abstention the expected
behaviour, and the answer must carry citations so that an ungrounded claim is
visible to the reader.
