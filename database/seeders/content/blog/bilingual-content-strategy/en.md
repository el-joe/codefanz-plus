A bilingual content strategy is not "write it in English, then translate". Arabic and English readers search differently, trust different signals and expect different examples. If you treat one language as the original and the other as a copy, the copy usually shows it: stiff phrasing, keywords nobody types, and pages that quietly fall out of date.

This guide covers the decisions a product or marketing team should make up front so both languages feel native: who writes what first, which register of Arabic to use where, how to keep terminology consistent, and how to structure the CMS so both versions stay in sync.

## Translation vs transcreation

Translation keeps the meaning of each sentence. Transcreation keeps the intent of the whole piece and rewrites whatever does not land in the target language: the headline, the examples, the call to action, sometimes the structure.

Use each where it fits:

- **Translate** legal text, terms of service, technical documentation, error messages and anything where precision matters more than persuasion. Have a qualified reviewer check it.
- **Transcreate** landing pages, campaign copy, onboarding emails, social posts and blog articles. Brief the writer on the goal and the audience, not just the source text.

A useful test: if a sentence only works because of an English idiom, a pun or a cultural reference, it needs transcreation.

## Decide the source language per piece

There is no rule that English must come first. Choose per piece, based on who it is mainly for and who knows the subject best.

- A help article about Arabic invoice formatting is probably best written in Arabic first.
- API documentation for developers may be written in English first, because the code, terms and references are in English anyway.
- A campaign for a Gulf launch should start in Arabic, with the English version adapted from it.

Record the source language in the CMS. When something changes, editors then know which version is authoritative and which one needs to follow.

## Choosing the Arabic register

Modern Standard Arabic (MSA) is understood across the region and is the safe default for most written content. Dialect can feel warmer, but it narrows the audience and can read as unprofessional in the wrong place.

| Surface | Usual choice | Why |
| --- | --- | --- |
| UI microcopy (buttons, labels) | Simple MSA | Short, neutral, works for every market |
| Marketing pages | MSA, light and direct | Wide reach; avoid heavy classical phrasing |
| Social and campaigns | MSA or dialect | Dialect only when the market is clearly one country |
| Support replies | MSA, or the customer's dialect if they use it | Match the customer, keep it polite |
| Legal and policies | Formal MSA | Precision and consistency |

Whatever you choose, write it down. Mixing registers on the same screen is one of the quickest ways to make a product feel unfinished.

## Glossary and style guide

Inconsistent terminology confuses users more than imperfect grammar does. Keep a shared glossary that writers, translators and developers all use, and store it somewhere the whole team can edit.

| Term | English | Arabic | Note |
| --- | --- | --- | --- |
| Account | Account | الحساب | Not «الأكاونت» in UI text |
| Sign in | Sign in | تسجيل الدخول | Use one phrase everywhere |
| Checkout | Checkout | إتمام الطلب | Clearer than a literal translation |
| Subscription | Subscription | الاشتراك | |
| Dashboard | Dashboard | لوحة التحكم | |
| API | API | API | Keep in Latin script for developers |

The style guide sits next to it and answers questions such as: formal or informal "you", masculine default or neutral phrasing, Western or Arabic-Indic digits, and how to write brand and product names in Arabic text.

<aside data-callout="tip">

**Tip:** Export the glossary into your translation files or tooling so developers use the same terms in interface strings as writers use on marketing pages.

</aside>

## Keeping both languages in sync

Content drifts when one language gets updated and the other does not. Agree on a simple workflow:

1. Every piece has a source language and a status per locale (draft, in review, published).
2. Publish both versions together by default.
3. If a piece is intentionally single-language, mark it as such in the CMS and hide it from the other locale. Do not show a half-translated page or an English page inside the Arabic site.
4. When the source changes, flag the other version as outdated until someone reviews it.

This is cheap to build into a CMS and saves a lot of embarrassment later.

## SEO in each language

Do keyword research separately in Arabic. Arabic searchers often use different words from a direct translation, mix in English terms, or use several spellings of the same word. Translating your English keyword list misses most of this.

On the technical side, each locale needs its own URL, its own title and description, and correct `hreflang` links between the versions. We cover that in detail in [technical SEO for bilingual websites](/en/blog/technical-seo-for-bilingual-websites).

## Examples, images and formats

An example that feels natural to one audience can feel foreign to the other. Adapt:

- **Names and scenarios** — use names, cities and situations your Arabic readers recognise.
- **Images** — check that people, clothing, gestures and text in images suit the audience. Images with embedded English text need an Arabic variant.
- **Direction** — screenshots, diagrams and arrows that imply reading order may need mirroring. See the [RTL design checklist](/en/blog/rtl-design-checklist).
- **Numbers, dates and currency** — decide on digit style, date order and currency symbol position per locale, and format them with locale-aware functions rather than string concatenation.

Typography matters too. A good Latin font paired with a weak Arabic fallback undermines careful writing; our article on [Arabic typography on the web](/en/blog/arabic-typography-on-the-web) covers choosing and sizing fonts.

## Native review

Every piece should be reviewed by a native speaker of the target language who understands the subject, not only the language. Give reviewers the glossary, the style guide and the context (where the text appears, how much space there is). For UI strings, review in the running product, not in a spreadsheet: truncation and awkward line breaks only show up on screen.

## CMS structure

The CMS decides how easy all of this is. A structure that works well:

- **Translatable fields** for title, excerpt, body, SEO title, SEO description and image alt text.
- **Per-locale slugs**, so the Arabic URL can be in Arabic and the English one in English.
- **Shared fields** for things that are the same in both languages (publish date, category, author).
- **Per-locale status and source language** to support the sync workflow above.
- **Per-locale images** where the image contains text or culturally specific content.

In a Laravel application this is straightforward to model with JSON columns or a translations table; the important part is deciding the rules before content starts piling up.

## Where to start

Start small: write the glossary, pick the Arabic register for each surface, and add a source-language and per-locale status field to your CMS. Then research keywords in Arabic for your most important pages. If you are building or rebuilding a bilingual site, our [web development team](/en/services/web-development) can help you set up the structure, or you can [request a free estimate](/en/quote).
