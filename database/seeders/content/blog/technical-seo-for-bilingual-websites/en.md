Technical SEO for bilingual websites is mostly about one promise: every page exists once per language, at a stable address, and search engines can see exactly how those versions relate. When an Arabic and English site gets this wrong, the usual symptoms are the wrong language showing in search results, Arabic pages that never get indexed, or two versions competing with each other.

This guide covers the decisions that matter for Arabic and English sites: URL structure, hreflang, canonicals, slugs, sitemaps, structured data, and the content work that no markup can replace.

## Choose a clear URL strategy

There are three common patterns: separate domains per country, subdomains (`ar.example.com`), and subfolders (`example.com/ar/`). For a single business serving both languages, subfolders are usually the easiest to run. They share one domain's authority, one deployment and one analytics property, and the language is obvious from the path:

- `example.com/en/services/web-development`
- `example.com/ar/services/تطوير-المواقع`

Whatever you choose, keep it consistent. The language should be decided by the URL, not by a cookie or session. A crawler that fetches `/ar/...` must always get Arabic.

## Hreflang done properly

Hreflang annotations tell search engines which URLs are language versions of each other. Three rules cause most of the bugs:

1. **Reciprocal**: if the English page points to the Arabic one, the Arabic page must point back. One-way annotations may be ignored.
2. **Self-referencing**: each page lists itself as well as its alternates.
3. **x-default**: one URL for users whose language matches none of your versions, often the English page or a language chooser.

In the HTML head it looks like this:

```html
<html lang="en" dir="ltr">
<head>
    <title>Web Development Services | Example</title>
    <link rel="canonical" href="https://example.com/en/services/web-development">
    <link rel="alternate" hreflang="en" href="https://example.com/en/services/web-development">
    <link rel="alternate" hreflang="ar" href="https://example.com/ar/services/%D8%AA%D8%B7%D9%88%D9%8A%D8%B1-%D8%A7%D9%84%D9%85%D9%88%D8%A7%D9%82%D8%B9">
    <link rel="alternate" hreflang="x-default" href="https://example.com/en/services/web-development">
</head>
```

Generate these from your routing layer, not by hand, so a renamed slug updates everywhere. Google's documentation on [localized versions of pages](https://developers.google.com/search/docs/specialty/international/localized-versions) covers the supported formats in detail.

## Canonicals per language

Each language version should be canonical to itself. A common mistake is pointing the Arabic page's canonical at the English page because they "contain the same content". They don't: they are different documents for different readers, and pointing the canonical away tells search engines to drop the Arabic page. Use canonicals for real duplicates within one language, such as tracking parameters or sorting options.

## Slugs, lang and dir

### Translated slugs

Arabic slugs help Arabic readers recognise a link and can match the words they search for. Browsers display them in Arabic, but on the wire they are percent-encoded UTF-8, so a short Arabic slug becomes a long string:

```bash
# What the user sees
/ar/services/تطوير-المواقع
# What is actually sent
/ar/services/%D8%AA%D8%B7%D9%88%D9%8A%D8%B1-%D8%A7%D9%84%D9%85%D9%88%D8%A7%D9%82%D8%B9
```

Keep Arabic slugs short, use hyphens, avoid diacritics and decorative characters, and normalise letter variants (for example, decide once how you write alef forms and stick to it). Store a mapping between each page's slugs in both languages so the switcher and hreflang can find the counterpart.

### The html element

Set `lang` and `dir` on the `<html>` element for every page: `lang="ar" dir="rtl"` for Arabic, `lang="en" dir="ltr"` for English. This helps screen readers, browsers and search engines alike, and it is the foundation your RTL styles build on.

## Sitemaps with alternates

You can declare hreflang in the sitemap instead of, or as well as, the HTML head. Each URL lists all its alternates, including itself:

```xml
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"
        xmlns:xhtml="http://www.w3.org/1999/xhtml">
    <url>
        <loc>https://example.com/en/blog/hello</loc>
        <xhtml:link rel="alternate" hreflang="en" href="https://example.com/en/blog/hello"/>
        <xhtml:link rel="alternate" hreflang="ar" href="https://example.com/ar/blog/%D9%85%D8%B1%D8%AD%D8%A8%D8%A7"/>
    </url>
    <url>
        <loc>https://example.com/ar/blog/%D9%85%D8%B1%D8%AD%D8%A8%D8%A7</loc>
        <xhtml:link rel="alternate" hreflang="en" href="https://example.com/en/blog/hello"/>
        <xhtml:link rel="alternate" hreflang="ar" href="https://example.com/ar/blog/%D9%85%D8%B1%D8%AD%D8%A8%D8%A7"/>
    </url>
</urlset>
```

URLs in XML sitemaps should be fully encoded. Only include pages that exist in both languages as alternates; if an article has no Arabic version yet, list the English URL on its own.

## Structured data per language

Structured data should match the page it sits on. On the Arabic article, the `headline` and `description` are in Arabic and `inLanguage` is `ar`; on the English article they are in English with `inLanguage` set to `en`. Do not output English JSON-LD on Arabic pages just because the template was built in English first.

## Write metadata per language

Titles and meta descriptions should be written for each audience, not run through a translator. An English reader may search "Laravel development company"; an Arabic reader may use entirely different phrasing, word order or a colloquial term. A literal translation often produces Arabic that is grammatical but nobody searches for.

<aside data-callout="tip">

**Tip:** Brief Arabic copywriters with the Arabic search intent, not with the English title. The best Arabic title is often not a translation of the English one at all.

</aside>

### Arabic keyword nuances

- **Dialect versus Modern Standard Arabic**: people often search in a mix. A query might use an Egyptian or Gulf term where a formal article uses MSA. Check both and use the clearer one in headings.
- **Spelling variants**: hamza forms, taa marbuta versus haa, and alef maqsura versus yaa vary between writers. Search engines handle much of this, but your on-page wording should still match what readers type.
- **English loanwords**: many technical terms are searched in Latin script even by Arabic readers, so "SEO" or "API" may outperform an Arabic coinage.

## Don't auto-redirect by language

Redirecting visitors based on IP address or the `Accept-Language` header feels helpful but can hide pages from crawlers, which often fetch without the headers or locations you expect. A crawler that is always redirected to English may never see the Arabic site. Instead, serve every URL as requested, suggest the other language with a visible, non-blocking banner if you like, and provide a clear language switcher that links to the equivalent page, not the homepage.

## Internal linking within each language

Link Arabic pages to Arabic pages and English to English. Navigation, related articles and in-text links should stay in the reader's language, with the switcher as the one deliberate bridge. This keeps each language's site structure coherent for both readers and crawlers.

Performance matters too; our guide to [Core Web Vitals for Laravel sites](/en/blog/core-web-vitals-for-laravel-sites) covers that side, and [bilingual content strategy](/en/blog/bilingual-content-strategy) covers how to plan what you publish in each language.

## Where to start

Audit one page pair end to end: URL, `lang` and `dir`, canonical, hreflang in both directions, sitemap entry and structured data. Then fix the template, not the page. If you are planning a bilingual site, our [web development](/en/services/web-development) team builds these foundations in from the first release.
