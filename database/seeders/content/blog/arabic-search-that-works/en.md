A customer types `ايفون` and your store, which lists the product as `آيفون`, says "no results". Another types `شنطه` and misses every `شنطة`. A third searches with Arabic-Indic digits for a model number stored with Latin digits. Each of these is a lost sale, and none of them shows up as an error in your logs. They just look like customers who left.

Arabic search fails in predictable ways, and most of them can be fixed with a normalisation step, a search engine with sensible defaults, a synonym list and a habit of testing with real queries. This article covers each in the order we apply them on Laravel projects.

## Why Arabic search misses

Readers treat many Arabic spellings as the same word; computers compare code points. The usual gaps:

- **Alef forms:** `أ`, `إ`, `آ` and `ٱ` are often typed as a plain `ا`, especially on mobile keyboards.
- **Ta marbuta and ha:** `ة` and `ه` at the end of a word are swapped constantly in casual writing (`شنطة` / `شنطه`).
- **Ya and alef maqsura:** `ي` and `ى` are mixed up, particularly in Egyptian writing (`مستشفى` / `مستشفي`).
- **Diacritics:** harakat, tanween and shadda appear in some product names and never in queries.
- **Tatweel:** the stretching character `ـ` used in titles and logos (`عـروض`) has no meaning for search.
- **Digits:** customers type Arabic-Indic digits (`٠١٢٣`), Eastern Arabic-Indic digits used with Persian and Urdu keyboards (`۰۱۲۳`) or Latin digits, often for the same model number or size.
- **Attached prefixes:** `ال`, `و`, `ب` and `لل` join the word, so `الهاتف`, `هاتف` and `بالهاتف` are different strings.

## Normalise both sides the same way

The core fix is a normalisation function applied to the indexed text and to every incoming query. Store the original text for display; only the search fields are normalised.

Our article on [RAG for Arabic and English content](/en/blog/rag-for-arabic-and-english-content) includes an `ArabicNormalizer::forSearch()` class that removes diacritics and tatweel and unifies alef, ta marbuta and alef maqsura. For product and catalogue search, we extend it with digit folding:

```php
public static function foldDigits(string $text): string
{
    return strtr($text, [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ]);
}
```

These rules deliberately lose a little precision: `ة` folded into `ه` can merge two distinct words. For search that is almost always the right trade, because a missed result costs more than an extra one ranked lower. Write unit tests for the normaliser with pairs that must match and pairs that must not, so nobody "fixes" it later in a way that breaks recall.

<aside data-callout="warning">

**Warning:** Never show normalised text to users or save it over the original. Normalised Arabic is for matching only; displayed, it looks careless and can change meaning.

</aside>

## What MySQL can and cannot do

Many Laravel projects start with `LIKE '%term%'` or MySQL `FULLTEXT`. Both work for small catalogues, with limits you should know:

- **`LIKE` with a leading wildcard** cannot use a normal index, so it scans the table. Fine for a few thousand rows, slow beyond that, and it has no ranking.
- **InnoDB `FULLTEXT`** splits text into words and ignores words shorter than `innodb_ft_min_token_size`, which defaults to 3. Many useful Arabic words are shorter, and changing the value means a server setting and rebuilding the index.
- **No Arabic stemming or prefix handling.** `الهاتف` and `هاتف` are different tokens. Boolean-mode wildcards only extend the end of a word (`هاتف*`), so they do not catch `الهاتف`.
- **No typo tolerance.** One wrong letter means no match.
- **Collations do not normalise reliably for you.** Whether two Arabic letters compare as equal depends on the collation and MySQL version. Do not count on it; store a normalised column and search that instead.

Laravel Scout's built-in `database` engine is a good way to begin, because it gives you Scout's API now and an easy switch later. Mark columns with the `SearchUsingFullText` or `SearchUsingPrefix` attributes on `toSearchableArray()`, and add the matching full-text index in a migration. When the limits above start to hurt, move to a search engine.

## Laravel Scout with a search engine

A dedicated engine such as Meilisearch, Typesense or Algolia adds ranking, typo tolerance, synonyms and faceting. Scout supports all three. We use Meilisearch on many projects because it is open source, can be self-hosted, and its defaults suit product search.

Index a normalised field next to the original, and normalise the query the same way:

```php
public function toSearchableArray(): array
{
    return [
        'id' => $this->id,
        'name_ar' => $this->getTranslation('name', 'ar'),
        'name_en' => $this->getTranslation('name', 'en'),
        'search_ar' => ArabicNormalizer::forSearch(ArabicNormalizer::foldDigits($this->getTranslation('name', 'ar'))),
        'sku' => $this->sku,
        'brand' => $this->brand?->name,
    ];
}

$results = Product::search(
    ArabicNormalizer::forSearch(ArabicNormalizer::foldDigits($request->string('q')))
)->paginate(24);
```

`getTranslation()` stands for however your project stores translated names. Configure the index in `config/scout.php` under the `meilisearch` key's `index-settings`, and run `php artisan scout:sync-index-settings` as part of each deployment so settings never drift between environments.

### Typo tolerance

Meilisearch enables typo tolerance by default: no typos for words under five characters, one typo from five characters, two from nine. Many Arabic words are short, so a three- or four-letter query must still be spelt correctly; normalisation does more for Arabic than typo tolerance does. You can adjust the thresholds with `minWordSizeForTypos`, and turn typos off for fields such as SKUs with `disableOnAttributes`, so `A1234` does not match `A1235`.

Meilisearch's documentation also lists Arabic-specific processing: segmentation of the `ال` article, digit conversion and removal of non-spacing marks. Check the documentation for the version you run, and keep your own normalisation anyway: it makes results consistent with any database queries and other engines you use.

<aside data-callout="tip">

**Tip:** Set `disableOnNumbers` to `true` if customers search by sizes, model numbers or years. Otherwise a search for `2024` can return `2025`.

</aside>

## Brand names across scripts

Customers write English brands in Arabic and Arabic names in Latin letters: `سامسونج` for Samsung, `ايفون` for iPhone, `shanta` for `شنطة`. No normaliser can guess these; you need a synonym list.

```php
'synonyms' => [
    'iphone' => ['ايفون'],
    'ايفون' => ['iphone'],
    'samsung' => ['سامسونج', 'سامسونغ'],
    'سامسونج' => ['samsung', 'سامسونغ'],
],
```

In Meilisearch, a synonym is one-way unless you list both directions, as above. Write the Arabic side already normalised (`ايفون`, not `آيفون`), because your indexed field and queries are normalised. Build the list from data rather than imagination: your brand table, the product names your team enters in both languages, and above all the searches that returned nothing.

Transliteration rules that convert Latin to Arabic letters automatically sound attractive, but Arabizi spelling varies too much and produces odd matches. A curated list of the few hundred terms that matter usually beats a clever algorithm.

## Test with real customer queries

Search quality is decided by what customers type, not by what the team tests in a demo.

- **Log every search** with its normalised form, the number of results and whether the customer clicked or bought. Do not log personal data that customers paste into the search box.
- **Review zero-result searches weekly.** Each one becomes a synonym, a normalisation rule, a missing product or a content fix.
- **Keep a regression set** of real queries with the products they must return, including dialect spellings, Arabizi, mixed scripts and digits. Run it whenever you change the normaliser, synonyms or engine settings.
- **Test on mobile keyboards.** Many spelling variants come from autocorrect and keyboard layouts, not from customers.

Search results also need the right layout and direction in bilingual interfaces; our [RTL design checklist](/en/blog/rtl-design-checklist) covers mixed-direction text in result lists.

## Where to start

- Add a normalised search field for Arabic text, with digit folding, and normalise queries the same way.
- Unit test the normaliser with pairs that must and must not match.
- Start with Scout's database engine; move to Meilisearch or another engine when you need typo tolerance and synonyms.
- Disable typos on SKUs and numbers; check the engine's Arabic handling in its docs.
- Build a two-way synonym list for brands and transliterations from real searches.
- Log searches, review zero-result queries weekly and keep a regression set.

If your store's search is losing customers, our [web development team](/en/services/web-development) can review and fix it.
