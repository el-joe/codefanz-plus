# SEO Plan

What was audited on the public website (English + Arabic), what was fixed, the measured results, and the work only
the owner can do (accounts, verification, content, reviews). Requested by the owner on 2026-11-26: *"set plan to
optimize SEO and make sure all images into website is AVIF"*.

**Audit environment (2026-11-26):** local site `http://codefanz.loc` (Apache) on the real bilingual content
(`SiteContentSeeder`: 9 services, 11 case studies, 1 product, 30 articles per language). Headless Google Chrome 158
driven over the DevTools protocol (it sends `Accept: image/avif,image/webp,…`), at desktop 1440×900 (DPR 1) and mobile
390×844 (DPR 2). Lighthouse 12.8.2 (`npx lighthouse`, no project dependency), mobile and desktop presets. The
in-app audit (`php artisan seo:audit --sync`) and the Pest suite cover the same rules on every run.

Related docs: `docs/DEPLOYMENT_GUIDE.md` (production setup, Settings → SEO), `docs/QA_CHECKLIST.md`,
`docs/DESIGN_CINEMATIC_SCREENS.md` §5 (image map).

---

## 1. Images: AVIF everywhere

### 1.1 How images reach the page

| Source | Delivered as | Fallback | Notes |
|--------|--------------|----------|-------|
| Media library uploads (covers, galleries, avatars, mockups) | `<x-media.picture>`: AVIF `srcset` first | WebP `srcset` + WebP `<img>` | `OptimizeImage` job: 320/640/960/1280/1920 AVIF + WebP, EXIF stripped, ICC kept |
| Static cinematic stills (`public/images/cinematic`) | `<x-site.image>`: AVIF `srcset` first | WebP | `php artisan site-images:build`; RTL mirrors; art-directed mobile hero |
| Images inside rich-text bodies (articles, pages, services, careers) | **New:** rewritten at render time to the same AVIF `<picture>` (`App\Services\BodyImages`) | WebP | matched by the editor's `data-media-id`, or a `/storage/media/{uuid}/` URL in Markdown; external images get `loading="lazy" decoding="async"` |
| Film-grain overlay (CSS background) | **New:** `image-set()` AVIF first (`grain-128.avif`) | PNG | the only CSS `url()` on the public site |
| Gallery thumb links (no-JavaScript fallback) | **New:** link to the AVIF variant | — | with JavaScript the frame is swapped in place (no navigation) |
| Open Graph / Twitter image | **New:** 1200×630 JPEG share card per upload; `og-default.jpg` otherwise | WebP for media without a card | social crawlers do not read AVIF |
| JSON-LD `image`, image sitemap, RSS | WebP (largest variant) | — | machine-readable metadata read by crawlers of every age |
| Favicons | **New:** `favicon.svg` + `favicon.ico` (16/32/48) + 180×180 `apple-touch-icon.png` | — | the old `favicon.ico` was an empty file requested on every page |

New uploads always get AVIF + WebP + the share card (the job runs on the `media` queue; a worker must be running in
production — see DEPLOYMENT_GUIDE §7.1). `php artisan media:share-cards` backfills share cards for media uploaded
before this change (run once after deploy; safe to re-run, `--force` rebuilds). Originals are never served by the
public site; the only route that streams an original is `social-media/{media}` (Instagram needs a JPEG/PNG URL), left as is.

### 1.2 Crawl results (network log, every raster image actually downloaded)

Both crawls start from the sitemap and follow every internal link (header, footer, mobile menu, cards, pagination,
category/tag links), each URL loaded at desktop and mobile width, scrolled to the bottom so lazy images load.

| | Before (commit 589042f) | After |
|---|---|---|
| Page URLs crawled (EN + AR) | 347 (incl. 136 portfolio filter combinations) | 193 (filters skipped — same templates) |
| Page loads (× 2 viewports) | 694 | 386 |
| Raster image downloads | 4,813 | 2,828 |
| … AVIF | 3,344 (69.5 %) | **2,828 (100 %)** |
| … PNG (grain tile, CSS background) | 693 | 0 |
| … `favicon.ico` (empty file, refetched on every page) | 693 | 0 on pages (1 cached request for the real icon) |
| Unique raster files | 328: 326 AVIF, 1 PNG, 1 ICO | 327: **327 AVIF** |
| Content images (excluding favicons) delivered as AVIF | 81.2 % (the grain was the only non-AVIF content image) | **100 %** |
| Same 378 page loads: image bytes | 22.0 MB | 22.4 MB (+1.8 %: the AVIF grain tile is 0.8 KB larger than the PNG — noise does not compress — and a real favicon) |
| Same 378 page loads: image requests | 3,099 | 2,731 (−12 %) |

The crawler also opened 53 gallery "full image" links (the no-JavaScript fallback): before they served the 1920 px
WebP, now the 1920 px AVIF. SVG (logo, icons, one inline data-URI on the quote form) is unchanged and fine.

**Exceptions (by design):** Open Graph/Twitter cards (JPEG — social crawlers), `favicon.ico`/`apple-touch-icon.png`
(formats required by browsers and iOS), JSON-LD/sitemap/RSS image URLs (WebP — machine-readable metadata, not
rendered), emails, and the Instagram `social-media/{media}` original. None of these is rendered on a page.

### 1.3 Delivery quality checks

| Check | Result |
|-------|--------|
| Oversized downloads (natural width > 1.6 × rendered width × DPR) | **0** at both widths (every `srcset` has `sizes`; mobile DPR 2 picks the 640/960 variants) |
| `width`/`height` on every `<img>` | yes (CLS 0–0.001 in Lighthouse) |
| `decoding="async"` | every image except cinematic-still heroes (`decoding="sync"` + `fetchpriority="high"` on purpose; media-library heroes use `async` + `high`) |
| `loading="lazy"` below the fold | yes; the only "lazy within the first viewport" cases are the first card row starting at 610–720 px on index pages — Chrome loads those immediately (its lazy threshold is ≥ 1,250 px), and none is the LCP element |
| `fetchpriority="high"` | never more than one per page (page loads with one: 235 of 694 before, 228 of 386 after; text-only heroes have none) |
| LCP preload | home only (`<link rel=preload as=image type=image/avif imagesrcset … media=…>`, per viewport and direction); other heroes are the first `<img>` in the HTML with `fetchpriority=high`, which Lighthouse's *LCP request discovery* passes |
| Cache headers on images | before: none on `/images` and `/storage/media` locally; after: see §1.4 |

### 1.4 Server configuration (MIME type + caching)

| Path | Cache-Control | Why |
|------|---------------|-----|
| `/build/assets/*` | `public, max-age=31536000, immutable` | Vite content-hashed names |
| `/storage/media/*` | `public, max-age=31536000, immutable` (was 30 days in the production configs, none locally) | every upload has its own uuid folder that is never reused |
| `/images/*` | `public, max-age=2592000, stale-while-revalidate=86400` | deterministic names that `site-images:build` can overwrite; give a changed still a new name when returning visitors must see it at once |
| `/favicon.ico`, `/favicon.svg`, `/apple-touch-icon.png` | `public, max-age=604800` | |
| HTML | `no-cache, private` (app) | personalised CSRF/session |

- `public/.htaccess` now sets `AddType image/avif .avif` / `image/webp .webp` and the headers above. It applies at
  once on any Apache with `AllowOverride All` (local `codefanz.loc` and the production Apache vhost) — verified on
  `codefanz.loc` without a reload.
- `deploy/production/nginx/codefanz-site.conf`: new `location ^~ /images/` block, media raised to one year;
  `codefanz-http.conf` adds `types { image/avif avif; }` for older `mime.types` files (`nginx -t` may warn about a
  duplicate extension on newer ones — harmless).
- `deploy/production/apache/codefanz-ssl.conf` and `deploy/local/codefanz.loc.conf`: same policy.
- **Owner action:** the installed local vhost (`/etc/apache2/sites-available/codefanz.loc.conf`) is older than the
  repo copy (it lacks the `/build` immutable block and DEFLATE). `.htaccess` covers caching now, but to pick up
  compression re-run `sudo deploy/local/setup-codefanz-loc.sh` (or copy the file) and `sudo systemctl reload apache2`.
  On production, re-render the Nginx/Apache configs with `deploy/production/render.sh`, then `nginx -t && systemctl reload nginx`.

---

## 2. SEO audit and fixes

### 2.1 What was checked, per locale and template

Home, services index + 9 services, technologies, industries, portfolio index (+ pagination, filters) + 11 case
studies, products index + product, blog index (+ pagination, categories, tags, search) + 30 articles, careers, FAQ,
testimonials, about, contact, quote, assistant, search, error pages — EN and AR. Checked: `<title>` and meta
description (unique, length), canonical, hreflang `en`/`ar`/`x-default` (reciprocal), `lang`/`dir`, one `h1`,
heading order, Open Graph + Twitter, robots meta, JSON-LD, sitemaps, robots.txt, internal links, redirects, status
codes, RSS, Arabic slug encoding.

### 2.2 Issues found and fixed

| # | Issue | Fix | Test |
|---|-------|-----|------|
| 1 | 14 titles over 60 characters, 8 of them "… \| CodeFanz · CodeFanz" (the SEO title already named the brand and the layout appended it again) | Base layout adds " · CodeFanz" only when the title does not contain the brand and is ≤ 49 characters; two seeded SEO titles shortened | `SeoOptimizationTest` |
| 2 | 3 meta descriptions over 160 characters (home, AI integration, UI/UX) | Layout cuts descriptions at a word boundary at 160; home uses the hero subheading only when ≤ 160; two seeded descriptions shortened | `SeoOptimizationTest` |
| 3 | 14 titles under 30 / 4 descriptions under 70 (`seo:audit` notices): Blog, Careers, Contact, Quote, FAQ | Descriptive titles ("Blog: engineering, design and AI guides", "Contact CodeFanz about your software project", …) and longer FAQ/blog descriptions, EN + AR | `seo:audit` |
| 4 | QA leftover in the dev database: About (EN) SEO override "About CodeFanz — QA mwekw95u" | Override title/description cleared (defaults apply). Check the production database for the same row before launch | — |
| 5 | Articles by the shared "CodeFanz Team" byline emitted `author: Person` | `Organization` when the author is the team account (`User::isTeamAuthor()`), `Person` for staff; `publisher` references `#organization` | `SeoOptimizationTest` |
| 6 | Case studies had no structured data of their own | `CreativeWork` (name, headline, description, image, genre, dateCreated, inLanguage, creator → `#organization`); clients are not exposed | `SeoOptimizationTest` |
| 7 | `?page=2` listings canonicalised to page 1 and repeated page 1's title/description | Self-canonical `?page=N`, "– Page N" title and description, no hreflang (the other language paginates differently); out-of-range pages answer 404 instead of an empty 200 | `SeoOptimizationTest` |
| 8 | Filtered/search listings (`?q=`, `?category=`, `?industry=`, `?technology=`) only noindexed on the blog search | Any non-tracking query string → `noindex, follow`, canonical to the unfiltered page; `utm_*`, `gclid`, `fbclid`, `msclkid` ignored | `SeoOptimizationTest` |
| 9 | Sitemaps had no image entries | `xmlns:image` + one `<image:image>` per URL with its (locale-specific) cover | `SeoOptimizationTest` |
| 10 | The testimonials page (no consented testimonial is published yet) was indexable and in the sitemap with only a "coming soon" note | `noindex, follow` and left out of the sitemap while empty; reappears automatically when one is published | `SeoOptimizationTest` |
| 11 | Open Graph image was a WebP (LinkedIn and several messengers ignore WebP) and had no type; Twitter tags only `twitter:card` | JPEG share card + `og:image:type`; `twitter:title/description/image/image:alt` | `SeoOptimizationTest` |
| 12 | Empty `favicon.ico` (a wasted request and no icon in results/bookmarks) | Real icons, linked from every layout | — |

Already correct (verified, no change): `lang`/`dir` per locale, exactly one `h1` on every page, reciprocal hreflang
with `x-default` = English, Organization + WebSite (+ SearchAction → `/{locale}/search?q=`) on every page, Service,
Product (no fake offers or ratings), BreadcrumbList, FAQPage where FAQs render, JobPosting on open careers, robots.txt
(private areas + search disallowed, sitemap announced; `Disallow: /` while Settings → SEO blocks indexing, the default
outside production), `X-Robots-Tag: noindex` when blocked, sitemap index → per-type/per-language children with
`lastmod` and hreflang alternates, drafts/unlisted/closed/noindex/canonicalised-away items excluded, percent-encoded
Arabic slugs, `/` → 302 language negotiation, `/en/` → 301 `/en`, unknown pages 404 in both languages, managed 301s
on slug changes (one hop), RSS 2.0 feeds per language (valid XML, 20 items).

### 2.3 Crawl summary

| Check | Before | After |
|-------|--------|-------|
| Sitemap URLs | 130 (65 per language) | 128 — the empty testimonials page left out |
| Image entries in sitemaps | 0 | 102 (every service, case study, product and article URL) |
| Internal links checked | 522 unique | 318 unique (filter URLs skipped) |
| Broken internal links | 0 (1 transient 500 caused by a half-saved file during this work) | **0** |
| Titles > 60 / duplicate | 14 / 0 | **0 / 0** |
| Descriptions > 160 / duplicate | 3 / 0 | **0 / 0** |
| `seo:audit` (health, issues) | 100, 18 notices | 100, **2 notices** (two short Arabic titles, 26–28 characters: "أعمال تُطلق وتنمو", "الأسئلة الشائعة" — acceptable) |
| Pages with ≠ 1 `h1`, skipped heading levels, wrong `lang`/`dir` | 0 | 0 |
| Pages without OG + Twitter image | Twitter image on 0 pages (only `twitter:card`) | 0 |
| JSON-LD blocks that fail to parse | 0 | 0 |
| Redirects | `/` → 302 `/en` (language negotiation), `/en/` → 301 `/en`: single hop | unchanged |
| 404s | `/en/nope`, `/ar/nope`, unknown article, `/fr`, `/EN` → 404; `/en/blog?page=99` → **200 empty** | `?page` past the end → **404** |
| RSS | `/en/blog/feed`, `/ar/blog/feed`: well-formed RSS 2.0, 20 items each | unchanged |

### 2.4 Lighthouse (before → after)

Lighthouse 12.8.2, default mobile (Moto G Power, slow 4G, 4× CPU) and desktop presets, one run per page, local
Apache. Settings → SEO indexing was set to *Allow* for the runs (and unset again afterwards) — otherwise the SEO
category fails *is-crawlable* by design. Scores are Performance / Accessibility / Best Practices / SEO.

| Page | Lang | Mobile P / A / BP / SEO (before → after) | Mobile LCP after | Desktop P / A / BP / SEO (before → after) |
|---|---|---|---|---|
| Home | EN | 99 / 100 / 76 / 100 → 99 / 100 / 76 / 100 | 2.0 s | 100 / 100 / 75 / 100 → 100 / 100 / 75 / 100 |
| Home | AR | 99 / 100 / 76 / 100 → 99 / 100 / 76 / 100 | 2.0 s | 100 / 100 / 75 / 100 → 100 / 100 / 75 / 100 |
| Services index | EN | 100 / 100 / 76 / 100 → 100 / 100 / 76 / 100 | 1.7 s | 100 / 100 / 75 / 100 → 100 / 100 / 75 / 100 |
| Services index | AR | 99 / 100 / 76 / 100 → 99 / 100 / 76 / 100 | 2.0 s | 100 / 100 / 75 / 100 → 100 / 100 / 75 / 100 |
| Service (Web development) | EN | 99 / 100 / 76 / 100 → 99 / 100 / 76 / 100 | 2.0 s | 100 / 100 / 75 / 100 → 100 / 100 / 75 / 100 |
| Service (Web development) | AR | 99 / 100 / 76 / 100 → 99 / 100 / 76 / 100 | 2.0 s | 100 / 100 / 75 / 100 → 100 / 100 / 75 / 100 |
| Portfolio index | EN | 99 / 100 / 76 / 100 → 99 / 100 / 76 / 100 | 1.9 s | 100 / 100 / 75 / 100 → 100 / 100 / 75 / 100 |
| Portfolio index | AR | 99 / 100 / 76 / 100 → 99 / 100 / 76 / 100 | 2.0 s | 100 / 100 / 75 / 100 → 100 / 100 / 75 / 100 |
| Case study (Gaming Digital Store) | EN | 99 / 100 / 76 / 100 → 99 / 100 / 76 / 100 | 2.0 s | 100 / 100 / 75 / 100 → 100 / 100 / 75 / 100 |
| Case study (Gaming Digital Store) | AR | 98 / 100 / 76 / 100 → 99 / 100 / 76 / 100 | 2.1 s | 100 / 100 / 75 / 100 → 100 / 100 / 75 / 100 |
| Blog index | EN | 99 / 100 / 76 / 100 → 99 / 100 / 76 / 100 | 1.9 s | 100 / 100 / 75 / 100 → 100 / 100 / 75 / 100 |
| Blog index | AR | 99 / 100 / 76 / 100 → 99 / 100 / 76 / 100 | 1.9 s | 100 / 100 / 75 / 100 → 100 / 100 / 75 / 100 |
| Article (Scoping an AI feature) | EN | 99 / 100 / 76 / 100 → 99 / 100 / 76 / 100 | 1.8 s | 100 / 100 / 75 / 100 → 100 / 100 / 75 / 100 |
| Article (Scoping an AI feature) | AR | 99 / 100 / 76 / 100 → 99 / 100 / 76 / 100 | 1.8 s | 100 / 100 / 75 / 100 → 100 / 100 / 75 / 100 |
| About | EN | 100 / 100 / 76 / 100 → 100 / 100 / 76 / 100 | 1.7 s | 100 / 100 / 75 / 100 → 100 / 100 / 75 / 100 |
| About | AR | 99 / 100 / 76 / 100 → 99 / 100 / 76 / 100 | 1.8 s | 100 / 100 / 75 / 100 → 100 / 100 / 75 / 100 |
| Contact | EN | 100 / 100 / 76 / 100 → 100 / 100 / 76 / 100 | 1.7 s | 100 / 100 / 75 / 100 → 100 / 100 / 75 / 100 |
| Contact | AR | 99 / 100 / 76 / 100 → 99 / 100 / 76 / 100 | 1.8 s | 100 / 100 / 75 / 100 → 100 / 100 / 75 / 100 |

- **SEO 100 and Accessibility 100 on all 36 runs, before and after** (Lighthouse's axe-core checks: 0 violations).
  The SEO fixes in §2.2 are things Lighthouse does not score (title length and branding, pagination/filter policy,
  structured data types, image sitemaps, share-card format); they are covered by `seo:audit` and Pest instead.
- **Performance 98–100 mobile, 100 desktop** (target ≥ 90). Mobile LCP 1.7–2.1 s (the hero still under slow 4G),
  CLS ≤ 0.001, TBT ≤ 90 ms. No render-blocking or unused-JavaScript findings; fonts are self-hosted WOFF2 with
  locale-aware preloads. Nothing further was worth changing; the remaining point on mobile is LCP network time.
- **Best Practices 75–76 locally is an artefact of plain HTTP**, not of the code: the only failing audits are
  *is-on-https* (weight 5), *redirects-http* (1) and *errors-in-console*, whose single entry is Chrome ignoring the
  `Cross-Origin-Opener-Policy` header on a non-HTTPS origin. Re-run with Chrome treating `codefanz.loc` as a secure
  origin: the console error disappears and only the two HTTPS audits remain. On production HTTPS (Nginx 301 http →
  https, HSTS) these pass, so Best Practices is expected at 100 — confirm after launch (§3.8).


---

## 3. Owner actions (cannot be done from the codebase)

The steps use `codefanz.com` as the production domain; substitute yours. Do these after it is live on HTTPS and **Admin → Settings → SEO → Search engine indexing = Allow**
(otherwise robots.txt says `Disallow: /`).

### 3.1 Google Search Console
1. Go to <https://search.google.com/search-console>, *Add property* → **Domain** → `codefanz.com` (covers http/https/www).
2. Add the TXT record Google shows at your DNS provider; wait for propagation; *Verify*. (DNS verification needs no
   code; keep the record forever.)
3. *Sitemaps* → submit `https://codefanz.com/sitemap.xml` (the index lists all 10 child sitemaps, EN + AR).
4. *URL inspection* → request indexing for `/en`, `/ar`, `/en/services`, `/ar/services`, and the top 3 case studies.
5. Settings → *Users and permissions*: add a second owner (not only one personal account).
6. Connect it to the admin dashboard: Admin → Settings → Integrations → Google service account, and the Search
   Console site URL (`sc-domain:codefanz.com`); give the service account *Restricted* access in Search Console →
   Users. The daily `analytics:sync` (06:00) fills Admin → Analytics.
7. Weekly: *Pages* (why not indexed), *Core Web Vitals*, *Enhancements* (Breadcrumbs, FAQ, Review snippets must stay at 0 errors).

### 3.2 Bing Webmaster Tools (also feeds DuckDuckGo, Yahoo, Copilot)
1. <https://www.bing.com/webmasters> → *Import from Google Search Console* (fastest; imports verification and sitemaps),
   or add the site and verify with the DNS CNAME/TXT Bing shows.
2. Submit `https://codefanz.com/sitemap.xml` if it was not imported.
3. Optional: enable IndexNow in Bing (no code needed for the dashboard; automatic pings can be added later).

### 3.3 Google Analytics 4
1. <https://analytics.google.com> → Admin → *Create property* "CodeFanz" (your reporting time zone and currency)
   → Web data stream `https://codefanz.com` → copy the **Measurement ID** (`G-…`).
2. In the stream: *Measurement Protocol API secrets* → create one (used for server-side lead events).
3. Admin → Settings → Integrations: paste the Measurement ID, the API secret and the numeric GA4 property ID (for the
   dashboard; the service account needs *Viewer* on the property). GA4 loads **only after a visitor accepts
   analytics cookies** (consent banner, consent mode defaults to denied) and never on admin/portal pages.
4. In GA4 mark `generate_lead` as a **key event**; link GA4 ↔ Search Console (Admin → Product links).
5. Data retention → 14 months; Google signals off unless you need it (privacy).

### 3.4 Google Business Profile
1. <https://business.google.com> → add "CodeFanz" as a **service-area business** (hide the street address if you do not
   receive clients on site). Primary category *Software company*; add *Website designer*, *Mobile app developer*.
2. Verify (video or postcard, as Google offers). Use exactly the same name, phone and email as Admin → Settings →
   Contact (the site's Organization schema reads those values — fill phone/WhatsApp/address there too).
3. Add the services (same names as the site), the website URL `https://codefanz.com/en` (and `/ar` in the Arabic
   description), opening hours, logo and real team/office photos (no stock or AI people).
4. Post monthly (a case study or article link). Answer every review.

### 3.5 Reviews and testimonials
- Ask every client at handover: a Google review (Business Profile → *Ask for reviews* link) and, with written consent,
  a testimonial for the site. Enter it in Admin → Testimonials with **consent confirmed**; the testimonials page then
  becomes indexable and appears in the sitemap automatically.
- Never write or buy reviews; never add `AggregateRating` markup for your own reviews (Google ignores self-serving
  review markup and it can trigger a manual action). The site emits none.
- Clutch, GoodFirms and DesignRush profiles are worth creating (they rank for "software company Egypt" queries) and
  each gives a backlink.

### 3.6 Content calendar (first 6 months)
| Cadence | What | Notes |
|---------|------|-------|
| 2 articles / month, EN + AR | One technical guide (Laravel, Flutter, SaaS billing, AI features) + one business guide (costs, timelines, choosing a partner) | Each links to 1 service page and 1 case study; Arabic written natively, not machine-translated; fill SEO title (≤ 60), description (≤ 160), focus keyword in Admin → Blog |
| 1 case study / month | New or deepened project with real screenshots (upload as media so AVIF is generated) | Results in numbers only when the client approves them |
| Quarterly | Refresh the top 5 articles (Search Console → *Performance*, sort by impressions) and the services pages | Updating content bumps `lastmod` in the sitemap |
| Monthly | `php artisan seo:audit` result in Admin → SEO → Audits: keep health ≥ 95, 0 errors | Weekly run is scheduled (Mondays 05:00) |

Keyword themes to cover (each in both languages): "software development company Egypt / Saudi", "Laravel
development", "Flutter app development", "multi-vendor marketplace development", "ERP development", "Arabic RTL UI
design", "AI integration for business", "SaaS development cost".

### 3.7 Backlinks (white-hat only)
1. Directories: Clutch, GoodFirms, DesignRush, Sortlist, Crunchbase, LinkedIn company page, GitHub organization
   (link the site in each profile).
2. Clients: ask for a "Built by CodeFanz" footer link or a mention on their about/partners page (`rel` is their choice).
3. Guest articles / talks: Laravel Egypt, Flutter Egypt and local tech communities; publish slides and link the article.
4. Open-source: publish small useful packages (e.g. Arabic RTL helpers) with the site in the README.
5. Never buy links or join link exchanges; disavow only if Search Console shows a manual action.

### 3.8 Before launch checklist
- [ ] HTTPS on the canonical host, `APP_URL=https://codefanz.com`, www → apex 301 (Nginx config already does it).
- [ ] Settings → SEO → indexing **Allow**; `https://codefanz.com/robots.txt` shows the sitemap line, not `Disallow: /`.
- [ ] `php artisan media:share-cards` once; queue worker for the `media` queue running.
- [ ] Settings → Contact: phone, WhatsApp and address (they feed Organization schema and the footer).
- [ ] Remove the QA SEO override if it exists in production (Admin → SEO → Meta → About EN).
- [ ] Re-run Lighthouse on production (HTTPS removes the 3 local-only Best Practices failures; see §2.4).
