Retrieval-augmented generation lets a language model answer from your own documents instead of from whatever it absorbed during training. Building RAG for Arabic and English content adds a layer that most tutorials skip: two scripts, different spelling conventions, mixed-language queries, and search behaviour that changes the moment a user types without hamzas.

This guide covers the decisions that matter in a bilingual pipeline, from chunking to citations, and where Arabic needs special care.

## What RAG actually does

A RAG system has two halves:

1. **Retrieval:** given a user's question, find the few passages from your content most likely to contain the answer.
2. **Generation:** send those passages to the model along with the question, and ask it to answer using only that context, citing where each claim came from.

The model is only as good as what retrieval hands it. When a RAG feature gives a wrong answer, the cause is usually that the right passage was never retrieved, not that the model misread it. That is why most of the engineering effort belongs on the retrieval side.

## Chunking bilingual content

Documents are split into chunks small enough to retrieve precisely but large enough to make sense on their own.

### Keep one language per chunk

If an article exists in both Arabic and English, index each version separately and tag each chunk with its locale. Mixing languages inside one chunk muddies both keyword and vector matching, and makes it harder to show the user a source in the language they asked in.

### Carry headings as context

A paragraph that says "the fee is waived for annual plans" is meaningless without its section title. Prefix each chunk with its document title and heading path, for example `Billing > Refunds > Annual plans`, both in the stored text used for embeddings and in the metadata. This small step often improves retrieval more than any model change.

### Respect structure

Split on headings and paragraphs first, and only fall back to fixed sizes for very long sections. Keep tables, lists and code blocks intact where possible, and allow a small overlap between neighbouring chunks so a sentence is not cut in half.

## Arabic normalisation for keyword search

Keyword search compares characters, and Arabic has many characters that readers treat as equivalent. A user searching for `اسعار` expects to find `أسعار`. Common issues:

- **Alef and hamza variants:** `أ`, `إ`, `آ` and `ٱ` are often typed as a plain `ا`.
- **Taa marbuta and haa:** `ة` and `ه` at the end of words are frequently interchanged in casual writing.
- **Alef maqsura and yaa:** `ى` and `ي` are mixed up, especially in Egyptian usage.
- **Diacritics:** short vowels and shadda appear in some texts and not others.
- **Tatweel:** the decorative stretching character `ـ` has no meaning for search.

Normalise both the indexed text and the incoming query with the same function. Store the original text for display; only the search field is normalised.

```php
<?php

namespace App\Support;

final class ArabicNormalizer
{
    public static function forSearch(string $text): string
    {
        // Strip diacritics (tanween, harakat, shadda, sukun, dagger alef)
        $text = preg_replace('/[\x{064B}-\x{0652}\x{0670}]/u', '', $text);

        // Remove tatweel
        $text = str_replace("\u{0640}", '', $text);

        // Unify alef variants
        $text = preg_replace('/[\x{0622}\x{0623}\x{0625}\x{0671}]/u', "\u{0627}", $text);

        // Taa marbuta -> haa, alef maqsura -> yaa
        $text = str_replace(["\u{0629}", "\u{0649}"], ["\u{0647}", "\u{064A}"], $text);

        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $text)));
    }
}
```

These rules trade a little precision for much better recall, which is usually the right trade for search. If you use a search engine with built-in Arabic analysers, check its documentation for which normalisations and stemming it already applies, so you do not apply them twice in conflicting ways.

<aside data-callout="warning">

**Warning:** Never apply search normalisation to text you show users or send to the model as the source of truth. Normalised Arabic is for matching only; quoting it back looks careless and can change meaning.

</aside>

## Embeddings across languages

Vector search turns each chunk and each query into an embedding, then finds the closest chunks by meaning rather than exact words. For bilingual content, the key question is whether your embedding model was trained to place Arabic and English text with the same meaning near each other.

- Check the provider's documentation for explicit multilingual support, and whether Arabic is listed.
- Test it yourself: take pairs of equivalent Arabic and English sentences and confirm they retrieve each other.
- Test dialect and transliterated queries too, since real users rarely type textbook Arabic.
- Use the same model for indexing and querying, and re-embed everything when you change models.

Do not assume a model handles Arabic well because it handles English well. Measure it on your own content.

## Hybrid search

Keyword and vector search fail in different ways. Keyword search is precise for product codes, names and exact phrases, but misses paraphrases. Vector search catches meaning, but can miss a specific SKU or a rare term. Running both and merging the results usually beats either alone.

A simple, well-known way to merge is reciprocal rank fusion: each result scores `1 / (k + rank)` in each list, and the scores are summed. It needs no tuning of raw scores, which are not comparable between the two systems anyway.

### Metadata filters

Filter before ranking, not after. Typical filters:

- **Locale:** search the user's language first, and fall back to the other only if nothing relevant is found.
- **Tenant:** in a multi-tenant product, every query must be scoped to the tenant's own documents. Treat this as an access control rule, not a relevance hint.
- **Status and date:** exclude drafts, archived pages or expired policies.

## Citing sources back to the user

Every answer should show where it came from. Pass each chunk to the model with a short identifier, ask it to reference those identifiers, and then render them as links to the original document in the user's language. If the model cites an identifier that was not in the context, treat the answer as unreliable.

Citations also give users a way to check the answer themselves, which matters more than polish when the topic is billing, policy or anything with consequences.

## Evaluating a bilingual RAG system

Evaluate retrieval and generation separately:

- **Retrieval:** for a set of real questions in both languages, does the correct passage appear in the top results?
- **Answers:** is the answer supported by the retrieved passages, in the right language, with correct citations?
- **Cross-language cases:** Arabic questions about content that only exists in English, and the reverse.
- **Messy input:** missing hamzas, dialect, Arabizi, typos and mixed scripts.

Keep this set under version control and run it after every change to chunking, normalisation or models. Our guide to [evaluating LLM output](/en/blog/evaluating-llm-output) explains how to structure it, and [scoping AI features](/en/blog/scoping-ai-features) covers what to decide before retrieval work starts.

## Where to start

Index one well-maintained content source in both languages, add normalisation and locale filters, and build a small evaluation set before adding more sources. If you are planning a bilingual assistant or search feature, our [AI integration service](/en/services/ai-integration) can help you design the pipeline, or you can [get in touch](/en/contact) to talk it through.
