Arabic typography on the web fails in quiet ways. The page renders, the letters join, nothing throws an error, and yet the text looks cramped, the diacritics are clipped, the bold looks muddy and the English words beside it look like they belong to a different product. Most of these problems come from treating Arabic as Latin text that happens to flow right to left.

This guide covers the decisions that matter in practice: choosing a font from the best Arabic fonts for websites, pairing it with Latin, setting size and line height, the CSS habits to drop, and how to load fonts without slowing the page.

## Choose the right kind of Arabic font

Arabic type has several traditions, and they suit different jobs.

- **Naskh-style fonts** come from the everyday book and print hand. They are the safest choice for body text, long articles and forms, because readers are used to their proportions.
- **Kufi and Kufi-inspired fonts** are more geometric and angular. They work well for headings, logos and short display text, and some contemporary sans designs borrow their structure.
- **Modern UI sans fonts** sit between the two: simplified Naskh structure, even stroke weight, designed for screens.

## Best Arabic fonts for websites

There is no single best Arabic font for a website; there is a best font for your content. The families below are free, open-licensed and served by Google Fonts with an Arabic subset, so you can try them today and self-host them later. We list what each one suits, not a ranking.

| Font | Style | Weights on Google Fonts | Best for |
| --- | --- | --- | --- |
| Noto Naskh Arabic | Naskh | 400–700, variable | Long articles, editorial content |
| Amiri | Classic Naskh | 400 and 700 | Formal, literary or religious text, elegant headings |
| Noto Sans Arabic | Neutral sans | 100–900, variable | Interfaces, dashboards, mixed Arabic and English |
| IBM Plex Sans Arabic | Clean, technical sans | 100–700 | Product UI, pairs with IBM Plex Sans |
| Readex Pro | Open, legibility-focused sans | 160–700, variable | Apps and marketing pages |
| Almarai | Simple modern sans | 300, 400, 700, 800 | UI text and short paragraphs |
| Tajawal | Geometric sans | 200–900 (no 600) | Marketing pages, short paragraphs |
| Cairo | Contemporary, Kufi roots | 200–1000, variable | Headings, short UI text |
| Noto Kufi Arabic | Kufi | 100–900, variable | Headings, labels, signage-like UI |
| Rubik | Rounded sans, Latin first | 300–900, variable | Friendly brands where Latin leads |
| Vazirmatn | Sans, designed with Persian in mind | 100–900, variable | UI text; check Arabic letterforms and digits |

A few notes from using these in real projects:

- **For long reading, start with a Naskh.** Noto Naskh Arabic is the safe default; Amiri has more calligraphic character but needs larger sizes.
- **For product UI, start with a neutral sans.** Noto Sans Arabic and IBM Plex Sans Arabic both come with matching Latin families, which solves pairing for you.
- **Use Kufi-style faces for headings, not body text.** Cairo and Noto Kufi Arabic look strong at large sizes and tire the eye in long paragraphs.
- **Respect the weights that exist.** Tajawal has no 600 and Almarai has only four weights. Ask for a missing weight and the browser fakes it.
- **Variable fonts save requests** when you use many weights, but a static font with two weights can still be the smaller download.

Before committing, test the font with real copy at your actual sizes: a long paragraph, a dense table, a form with error messages, and text with full diacritics. Check the weights you need exist in both Arabic and Latin, and look at the digits.

## Pair Arabic with a Latin font

Most bilingual pages mix scripts constantly: brand names, prices, code, English terms. If the Latin font is chosen separately, the mismatch is obvious.

- **Use a superfamily when you can.** IBM Plex Sans Arabic with IBM Plex Sans, or Noto Sans Arabic with Noto Sans, were designed to sit together.
- **Match visual size, not point size.** Arabic letters usually look smaller than Latin at the same `font-size`. Compare a line of each side by side and judge by the body of the letters.
- **Match weight and contrast.** A light Latin beside a heavy Arabic makes mixed sentences look patchy. Compare regular with regular and bold with bold.

## Size and line height

Arabic generally needs a slightly larger font size and noticeably more generous line height than Latin. The script has tall ascenders, deep descenders and marks above and below the letters, and tight leading makes lines collide.

There is no universal ratio; it depends on the font. Start from your Latin scale, bump Arabic up a step, and tune by eye with real content. Set the rules per language with `:lang()`, so English quotations inside Arabic pages keep their own settings.

```css
body {
  font-family: "Brand Sans", system-ui, sans-serif;
  font-size: 1rem;
  line-height: 1.6;
}

body:lang(ar) {
  font-size: 1.0625rem;
  line-height: 1.85;
}

:lang(ar) :is(h1, h2, h3) {
  line-height: 1.4;
}

:lang(ar) {
  letter-spacing: normal;
  font-synthesis: none;
}
```

Headings can be tighter than body text, but test them with diacritics and with two-line wraps before you settle on a value.

## Habits to drop from Latin typography

### No letter-spacing

Arabic is a connected script. Adding `letter-spacing` either breaks the joins between letters or gets ignored, depending on the browser, and neither is what you wanted. Reset it to `normal` for Arabic, including inside utility classes like tracking-wide that a design system may apply globally. If you need to stretch a word for display, that is the job of the font's own features or of a designer, not of CSS spacing.

### No all-caps or italic equivalents

Arabic has no uppercase, so `text-transform: uppercase` does nothing useful. It also has no true italic; browsers will happily slant the glyphs artificially, which looks like a rendering bug. Turning off `font-synthesis` prevents fake bold and fake italic, and for emphasis you should use weight, colour or a highlight instead.

### Be careful with bold

Many Arabic fonts get dense and hard to read at heavy weights, especially at small sizes where counters close up. Use semibold or bold for headings and short labels, and keep body emphasis moderate. Make sure the font actually ships the weights you use; otherwise you get synthesized bold.

### Watch for clipped diacritics

Harakat and other marks sit above and below the line. They get cut off when line height is too tight, when a container uses `overflow: hidden`, or when buttons and inputs have a fixed height. Test with fully vocalized text, such as classical poetry or educational content, even if your product rarely uses diacritics.

<aside data-callout="warning">

**Warning:** Fixed-height buttons are the most common place for clipped marks. Use vertical padding and let the height follow the text.

</aside>

## Load fonts efficiently

Arabic fonts are larger than Latin ones because they carry many contextual forms and ligatures. Loading them carefully matters for both performance and layout stability.

- **Self-host WOFF2** or use a provider that serves split subsets. Google Fonts already splits families by script and applies `unicode-range` for you.
- **Subset** to the scripts you actually use. If a page is Arabic only, it does not need Cyrillic or Vietnamese.
- **Use `font-display: swap`** so text is visible while the font loads, and pick a fallback with similar proportions to limit layout shift.
- **Preload only what is above the fold**, usually the regular weight of the primary script.

### Split Latin and Arabic with unicode-range

Declaring the same family twice with different `unicode-range` values lets the browser download each file only when the page contains characters from that range. An English page never pays for the Arabic file, and an Arabic page with a few English words loads the Latin file only when needed.

```css
@font-face {
  font-family: "Brand Sans";
  src: url("/fonts/plex-sans-arabic-400.woff2") format("woff2");
  font-weight: 400;
  font-display: swap;
  unicode-range: U+0600-06FF, U+0750-077F, U+08A0-08FF, U+FB50-FDFF, U+FE70-FEFF;
}

@font-face {
  font-family: "Brand Sans";
  src: url("/fonts/plex-sans-400.woff2") format("woff2");
  font-weight: 400;
  font-display: swap;
  unicode-range: U+0000-00FF, U+2000-206F, U+20AC;
}
```

The [MDN reference for unicode-range](https://developer.mozilla.org/en-US/docs/Web/CSS/@font-face/unicode-range) explains the syntax and how browsers pick a face.

## Test like a reader

A short review loop catches most issues:

1. A long article paragraph at mobile width.
2. A table with numbers, dates and English product names.
3. A form with labels, placeholders and error messages.
4. Headings that wrap to two lines.
5. Fully vocalized text.

Typography is only one part of a good Arabic interface. Our [RTL design checklist](/en/blog/rtl-design-checklist) covers mirroring, numerals and mixed-direction text, and the guide to [CSS logical properties](/en/blog/css-logical-properties-for-rtl) covers layout.

## Where to start

Pick one Arabic font and one Latin partner, set `:lang(ar)` rules for size, line height and letter-spacing, and test the five cases above before styling anything else. If you are building a bilingual site and want help getting the type right from the first release, our [web development team](/en/services/web-development) can help; [tell us about the project](/en/contact).
