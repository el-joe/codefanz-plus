# CodeFanz Cinematic: website screens (phase 2)

> Figma file `gZIo9Cvoi4CNAB2iUYVBMo`, page **"Website — Cinematic"** (`115:17509`).
> Art direction: `docs/DESIGN_CINEMATIC.md` (phase 1). Image catalogue and EN/AR alt text: `resources/images/cinematic/README.md`.
> Status: design complete (2026-11-25). Every screen is a **duplicate of an existing v2 or v1 frame**, with instances detached and restyled. The v1 page (`17:16`), the v2 page (`76:28`) and the component pages were not modified.
> Scope: public website only. Admin and the client portal keep v2.

## 1. Frame list

| # | Frame (page "Website — Cinematic") | Node | Source frame | Notes |
|---|---|---|---|---|
| 1 | Cinematic · Home — Desktop — EN | `115:17510` | v2 `80:17509` | Full home: letterboxed hero, 10 numbered sections, 4 image backdrops, poster cards, stats/CTA bands, textured footer |
| 2 | Cinematic · Home — Desktop — AR | `115:17735` | v2 `80:17697` | True RTL: mirrored hero composition, `-rtl` stills, right-anchored scrims, Cairo type |
| 3 | Cinematic · Home — Mobile — EN | `115:17960` | v2 `80:17885` | 390 wide; portrait still `hero-home-mobile` with an "image window" between copy and CTAs |
| 4 | Cinematic · Home — Mobile — AR | `115:18207` | v2 `80:18085` | RTL mobile |
| 5 | Cinematic · Services — Desktop — EN | `115:18453` | v2 `80:18285` | **Inner page template** (page hero still + numbered sections + CTA + footer) |
| 6 | Cinematic · Services — Mobile — EN | `115:18521` | v1 `22:4627` | Inner page template, mobile |
| 7 | Cinematic · Portfolio — Desktop — EN | `115:18573` | v1 `24:6564` | Title-card hero (no still), featured case + 6 poster cards |
| 8 | Cinematic · Project Detail — Desktop — EN | `115:18639` | v1 `24:8155` | Case-study key-art hero (800 tall), film-strip gallery, glass facts panel, related posters |
| 9 | Cinematic · Blog — Desktop — EN | `115:18859` | v1 `27:11146` | Title-card hero, featured article, covers by category |
| 10 | Cinematic · Article — Desktop — EN | `115:18893` | v1 `27:12367` | Letterboxed key-art cover, dark reading column, glass TOC |
| 11 | Cinematic · About — Desktop — EN | `115:18971` | v1 `22:3012` | `about-story` hero; story visual uses `section-process` |
| 12 | Cinematic · Contact — Desktop — EN | `115:19028` | v1 `28:12984` | `contact` hero (beacon on the end side); dark form |
| 13 | Cinematic · Careers — Desktop — EN | `115:19093` | v1 `30:14624` | `careers` hero, **mirrored for EN** (bright doorway on the end side) |
| 14 | Cinematic · 404 — Desktop — EN | `115:19165` | v2 `80:18327` | Full-viewport letterboxed still `error-404`, gradient code |
| 15 | Cinematic · 500 — Desktop — EN | `115:19182` | v1 `31:17773` | Same layout with `error-500` |
| 16 | Cinematic — States & Motion | `128:45` | v2 board `86:2714` (contents rebuilt from detached copies of the cinematic frames) | Header states, buttons, focus ring, card hover sweep, form fields, motion table with reduced-motion fallbacks |

Layer names carry implementation hints, for example `still · hero-home (1778×764, inline-start offset 40px → monolith at ~76% of viewport)`, `scrim · start-side`, `letterbox · top`, `grain (CSS: 128px noise PNG, 7% overlay)`.

Inner pages that are not drawn (Service detail, Technologies, Products, Product detail, Industries, Quote, AI assistant, FAQ, Testimonials, legal pages) use the **inner page template** (frames 5–6). Their AR versions follow frame 2's mirroring rules.

## 2. Key design decisions

1. **One shot, then calm.** Each page opens on a full-bleed letterboxed still (home and errors) or a page-hero still (inner pages), then cuts to near-black sections. Imagery carries the mood. Copy always sits on the calm, scrimmed start side.
2. **Subject placement by offsetting the still, not by cropping it.** `hero-home` has its monolith at about 59% of the frame, which would collide with the headline. The still is therefore rendered wider than the viewport (1778×764 at 1440) and shifted toward the inline end. This puts the subject at about 76% while the start side falls into the scrim. The same technique is used on project detail (heart at about 80%) and on the 404/500 pages (subject at about 66%). In CSS: `object-fit: cover; object-position: <focal>` on a wrapper that is wider than the viewport, or `inset-inline-start: 3%` with `width: 124%` (see §4.2).
3. **The header lives in the letterbox.** On the home and error pages, the top letterbox bar is exactly the header height (80 desktop, 64 mobile). The header is transparent over it and becomes night glass after 8px of scroll.
4. **Film-slate numbering.** Every home section header gets an eyebrow `01 — OUR SERVICES` … `10 — FAQ` in teal at +18% tracking. Inner pages number their own sections from 01. Arabic keeps the same Latin digits as the stats (v2 AR convention), with 0 tracking. Section headers are **start-aligned** (they sit on the scrimmed side). Testimonials and FAQ stay centred as quiet interludes.
5. **Poster cards.** Project cards are 410×560 (desktop) or 350×460 (mobile) posters. The still fills the card and a bottom scrim holds the copy. The fake "browser window" thumbs are gone.
6. **Radius and border system.** 12 for controls (buttons, inputs, nav CTA), 16 for small media and accordion items, 24 for cards and panels, 28 for bands (CTA, featured cases), and 9999 only for chips and badges. All borders are 1px white at 8–16%. This replaces v2's pill buttons: square-ish controls read more "architectural/filmic".
7. **Glass only over imagery.** Cards that sit on a still (services, technologies chips, process, why-us, promise) are glass: `#0E1124` at 62% plus a 20px backdrop blur. Cards on plain void are solid `#0E1124`.
8. **Warm accent discipline.** Amber appears only as the hero "live" dot and the primary-button hover glint.
9. **No invented content.** All copy is the existing CMS sample copy from v1/v2. The fake dashboard visuals were removed: the v2 hero chart/stat mocks, and the v1 About story card with "120+ / 92%". Gallery slots are labelled as CMS screenshot placeholders.

## 3. Tokens to implement (CSS-ready)

Add to `@theme` in `resources/css/app.css` under a `--cine-*` namespace, scoped to the public layout (for example `.theme-cinematic` on `<body>` of `layouts/public`). Do not change the admin/portal tokens.

### 3.1 Colours

```css
--color-cine-void: #05060D;        /* page bg, letterbox bars */
--color-cine-night: #07091A;       /* alternate bands (products, testimonials, FAQ) */
--color-cine-surface: #0E1124;     /* cards, inputs */
--color-cine-surface-2: #151936;   /* hover, table heads, popovers */
--color-cine-hairline: rgb(255 255 255 / .08);
--color-cine-hairline-strong: rgb(255 255 255 / .16);
--color-cine-indigo: #5A3DF5;      /* primary button, glows */
--color-cine-indigo-press: #4A2FD6;
--color-cine-indigo-hover: #6E56FF;
--color-cine-indigo-300: #9C8CFF;  /* links, icons, focus ring, wordmark "fanz" on dark */
--color-cine-teal: #1AD5C8;        /* eyebrows, check icons, flare */
--color-cine-amber: #FFB45C;       /* live dot + primary hover glint only */
--color-cine-text: #F3F4FA;
--color-cine-text-soft: #C9CDDD;   /* leads and body over imagery */
--color-cine-text-muted: #A3A9C2;  /* secondary copy on solid dark */
--color-cine-placeholder: #8A90A8; /* 5.9:1 on surface */
--color-cine-error: #FDA29B;       /* 9.6:1 on surface */
--color-cine-success: #6CE9A6;
```

### 3.2 Gradients and scrims

All scrims are `#05060D` (void) at the stated alpha. `to inline-end` means you flip the gradient direction with `[dir=rtl]`, or use `to left` in RTL.

```css
--cine-display: linear-gradient(90deg, #9C8CFF 0%, #6E56FF 45%, #1AD5C8 100%);   /* hero h1 accent words, 404/500 code */
--cine-display-light: linear-gradient(90deg, #9C8CFF 0%, #1AD5C8 100%);           /* stat numbers (no dark mid stop) */
/* Home hero */
--cine-scrim-hero: linear-gradient(to right, rgb(5 6 13/.92) 0%, rgb(5 6 13/.60) 40%, rgb(5 6 13/0) 70%);
--cine-scrim-hero-bottom: linear-gradient(to bottom, rgb(5 6 13/0) 60%, rgb(5 6 13/.85) 100%);
/* Inner page heroes (stronger, the copy is wider) */
--cine-scrim-page: linear-gradient(to right, rgb(5 6 13/.94) 0%, rgb(5 6 13/.80) 50%, rgb(5 6 13/.20) 85%, rgb(5 6 13/.10) 100%);
--cine-scrim-page-bottom: linear-gradient(to bottom, rgb(5 6 13/0) 55%, rgb(5 6 13/.95) 100%);
/* Section backdrops (services, technologies, process, why-us) */
--cine-scrim-section: linear-gradient(to right, rgb(5 6 13/.94) 0%, rgb(5 6 13/.78) 45%, rgb(5 6 13/.25) 80%, rgb(5 6 13/.20) 100%);
--cine-scrim-section-blend: linear-gradient(to bottom, rgb(5 6 13/.90) 0%, rgb(5 6 13/0) 18%, rgb(5 6 13/.30) 50%, rgb(5 6 13/1) 100%);
/* Error pages */
--cine-scrim-error: linear-gradient(to right, rgb(5 6 13/.94) 0%, rgb(5 6 13/.75) 45%, rgb(5 6 13/.10) 80%, rgb(5 6 13/.05) 100%);
/* Mobile hero (vertical: copy top, subject middle, CTAs bottom) */
--cine-scrim-hero-mobile: linear-gradient(to bottom, rgb(5 6 13/.78) 0%, rgb(5 6 13/.55) 36%, rgb(5 6 13/.05) 50%, rgb(5 6 13/.20) 66%, rgb(5 6 13/.90) 80%, rgb(5 6 13/1) 100%);
--cine-scrim-section-mobile: linear-gradient(to bottom, rgb(5 6 13/.88) 0%, rgb(5 6 13/.70) 30%, rgb(5 6 13/.60) 60%, rgb(5 6 13/1) 100%);
/* Cards and bands */
--cine-scrim-poster: linear-gradient(to bottom, rgb(5 6 13/0) 20%, rgb(5 6 13/.78) 55%, rgb(5 6 13/.97) 100%);
--cine-scrim-cta: linear-gradient(to right, rgb(5 6 13/.92) 0%, rgb(5 6 13/.72) 55%, rgb(5 6 13/.20) 100%);   /* mobile: to bottom .88 → .75 (60%) → .45 */
--cine-scrim-stats: linear-gradient(to bottom, rgb(5 6 13/.85), rgb(5 6 13/.72) 50%, rgb(5 6 13/.85));
--cine-scrim-footer: linear-gradient(to bottom, rgb(5 6 13/1) 0%, rgb(5 6 13/.78) 45%, rgb(5 6 13/.45) 100%);
--cine-vignette: radial-gradient(ellipse at center, transparent 55%, rgb(5 6 13/.75) 100%); /* page heroes .70, errors 50%→.80 */
--cine-seam-fade: linear-gradient(to right, #05060D, transparent); /* 320–360px wide, on the start edge of an offset still */
--cine-flare: linear-gradient(90deg, transparent, #1AD5C8);         /* 48×1 (32 mobile), box-shadow 0 0 6px #1AD5C8 */
--cine-sweep: linear-gradient(120deg, transparent 38%, rgb(255 255 255/.12) 50%, transparent 62%); /* hover light sweep */
```

### 3.3 Shadows, glows, blur

```css
--shadow-cine-card: 0 24px 48px rgb(5 6 13/.60);
--shadow-cine-card-hover: 0 32px 56px rgb(5 6 13/.70), 0 0 40px rgb(90 61 245/.20);
--shadow-cine-glow: 0 12px 32px rgb(90 61 245/.45), inset 0 1px 0 rgb(255 255 255/.18);  /* primary button */
--shadow-cine-glow-hover: 0 16px 40px rgb(90 61 245/.60), 0 0 18px rgb(255 180 92/.35);  /* + amber glint */
--shadow-cine-band: 0 40px 120px rgb(90 61 245/.18);  /* CTA band */
--shadow-cine-focus: 0 0 0 3px #05060D, 0 0 0 5px #9C8CFF, 0 0 16px 5px rgb(90 61 245/.45);
--blur-cine-glass: 20px;     /* cards over stills; promise card 24px; buttons 12px */
--blur-cine-header: 20px;    /* + saturate(140%) */
--blur-cine-leak: 120px;     /* light-leak blobs: indigo 22–24%, teal 12% */
```

### 3.4 Radii

`--radius-cine-control: 12px` (buttons, inputs, selects, nav CTA) · `--radius-cine-media: 16px` (product covers, accordion items, code blocks) · `--radius-cine-card: 24px` (cards, panels, posters; 20 on mobile) · `--radius-cine-band: 28px` (CTA band, featured cases; 24 on mobile) · `9999px` for chips and badges only.

### 3.5 Type scale

Families are unchanged: Plus Jakarta Sans (EN) and Cairo (AR). **Never apply negative tracking or uppercase to Cairo.**

| Token | EN (size/line, tracking, weight) | AR | Used for |
|---|---|---|---|
| `cinema` | 104/100, −4%, Bold (3 lines max for the current CMS headline) | 84/112, 0, Bold | Home hero h1 (desktop) |
| `display-l` | 72/72, −3.5%, Bold (project detail 80/80) | 60/88 | Inner page h1 |
| `display-m` | 48/48, −3% | 40/60 | Mobile hero h1 |
| `h2` | 56/60, −3% (home) · 48/52 (inner pages) | 46/68 | Section titles, CTA titles |
| `h2-mobile` | 34/38 (home) · 32/36 (inner), −2.5% | 30/46 | |
| `error-code` | 176/160, −5%, `--cine-display` | same, Latin digits | 404 / 500 |
| `stat` | 72/72, −4%, `--cine-display-light` (mobile 44/48) | same | Stats band |
| `slate` | 12/16, +18%, SemiBold, uppercase, teal (mobile 11, +16%) | 13/20 (hero 14/20), 0 | Eyebrows |
| `lead` | 20/32, −0.5% (`text-soft` on stills, `muted` on solid) | 19/34 | Hero/section leads |
| `body-l` (article) | 18/31, `text-soft` | 18/32 | Article body |
| `body` | 16/26 | 16/28 | Unchanged |
| `card-title` | 22/28, −1%, Bold | 22/34 | Poster titles |
| `stat-label` | 12/16, +12%, uppercase, SemiBold, muted | 16/24 | Stat labels |

Line length: hero copy at most 820px (EN) and 820px (AR), leads at most 600–620px, body at most 65ch.

### 3.6 Spacing and grid

12-column grid, 1280 content width, 80px gutters at 1440 (`max-w-[1280px] px-20`), 24px column gap. Mobile uses 20px side padding. Section rhythm: 128px top padding on desktop home (inner pages 96), 56px on mobile. Stats band 104 (mobile 64). CTA band inner padding 96–112 vertical, 64 horizontal. Hero copy stack gap is 32 (mobile 24). Letterbox bars are 80/56 desktop (header-high top bar) and 64/24 mobile.

### 3.7 Grain, vignette, letterbox

- **Letterbox:** solid `--color-cine-void` bars. Home and error pages: top 80px (contains the header), bottom 56px. Mobile: 64/24. A 1px `rgb(255 255 255/.10)` hairline marks the inner edge of each bar. Inner page heroes keep only the top bar and hairline. The article cover is a 1280×600 still with internal 40px bars.
- **Grain:** one fixed `body::after`, `background: url(/images/cinematic/grain-128.png)` (a 128×128 monochrome noise tile, about 2 KB, to be generated), `opacity: .07; mix-blend-mode: overlay; pointer-events: none`. Animated with `steps(6)` translate jitter every 0.4s. Static under reduced motion. Figma can't render a noise effect from the plugin API, so the layer named `grain (…)` is a placeholder.
- **Vignette:** `--cine-vignette` over every hero still, applied as a pseudo-element.
- **Scanlines (errors only):** `repeating-linear-gradient(0deg, rgb(255 255 255/.04) 0 1px, transparent 1px 3px)`, static.

## 4. Component specs

### 4.1 Header (`Navbar`)
- **Over hero:** transparent, 80px tall (py-20 around 40px controls). Links `#F3F4FA` at 14/20, current link teal underline 2px. Wordmark "code" is `#F3F4FA`, "fanz" is `#9C8CFF`. Client Portal is a link in `#9C8CFF`. The CTA is a primary button at 40px.
- **Scrolled (> 8px):** 64px, `rgb(7 9 26/.72)` + `backdrop-filter: blur(20px) saturate(140%)` + 1px bottom hairline .08 + `--shadow-cine-card` at 50%. 240ms transition. Extend the existing `resources/js/modules/header-scroll.js` (it already toggles `is-scrolled`).
- **Mobile:** 64px, logo + language + menu button. The drawer is night glass.

### 4.2 Home hero
- Structure: `section.hero` (100svh, min 760, max 960 on desktop) > `.letterbox` bars > `picture.still` > `.scrim` layers > `.leak` > copy.
- Still: AVIF `<picture>` with art direction: ≥1024 → `hero-home` / `hero-home-rtl`; <768 → `hero-home-mobile`. Desktop placement: `position:absolute; inset-block: 80px 56px; inset-inline-start: 2.8%; width: 123.5%; object-fit: cover; object-position: center`. This puts the monolith at about 76% of the viewport (24% in RTL with the `-rtl` file).
- Copy column: 820 max. Order: slate eyebrow (48px flare + amber live dot + `SOFTWARE DEVELOPMENT & DIGITAL SOLUTIONS`), h1 `cinema` with `--cine-display` on "Digital Products" (AR: "منتجات رقمية قوية", gradient runs right→left), lead, CTAs (primary 56px + glass secondary), a 600px hairline rule, then the trust row (teal check icons, 14px muted).
- Light leak: an indigo 720×520 ellipse at 22%, blur 120, top inline-start.
- Mobile: copy top, then a 300px "image window" spacer where the crystal shows, then CTAs at full width, then the trust list. Use `min-height: 100svh` and shrink the window to 200px below 700px viewport height (see open issue 6).

### 4.3 Section header (`Section Header`)
`slate` eyebrow `NN — LABEL`, `h2`, optional `lead` (muted). Start-aligned, title max 960. Empty subtitles are removed from the DOM, not left as blank lines. **RTL note:** render the number as `<span dir="ltr">01</span> — خدماتنا` inside the RTL heading, so the number sits at the inline start (right). Figma draws paragraphs LTR, so the AR frames store the visual order `خدماتنا — 01`.

### 4.4 Section backdrops (services, technologies, process, why-us)
An absolute `picture` at the top of the section: height 640 (services), 620 (technologies), 572 (process) or full height (why-us). It uses `object-fit: cover` and `--cine-scrim-section` + `--cine-scrim-section-blend`. RTL uses the `-rtl` files and a mirrored scrim. Desktop parallax is 0.15× (§6). Mobile: the backdrop is 380px tall (460 for why-us), offset 240px toward the inline end, with `--cine-scrim-section-mobile`.

### 4.5 Cards
- **Glass card** (service, process step, why-point, industry, testimonial, TOC, facts): `background: rgb(14 17 36/.62); backdrop-filter: blur(20px); border: 1px solid var(--color-cine-hairline); border-radius: 24px; box-shadow: inset 0 1px 0 rgb(255 255 255/.05)`. Icon tile: indigo at 16% with a 1px indigo-300 border at 40%. Hover: border `rgb(156 140 255/.45)`, background `rgb(21 25 54/.80)`, glow `0 0 32px rgb(90 61 245/.20)`, one sweep.
- **Poster card** (`Card/Project`): a 410×560 `article` that is entirely a link. Layers: `img` (cover) > `--cine-scrim-poster` > body at the bottom with 28px padding: badges, title `card-title`, description muted 14, tech chips, "View case study →" in indigo-300. Hover: image `scale(1.04)` over 500ms, border .10→.22, `translateY(-4px)`, `--shadow-cine-card-hover`, one sweep. Featured case (portfolio): 1280×422, still 720 wide on the start side, copy panel on the end side.
- **Product card:** solid surface, radius 24, padding 32. The cover is 236 tall (180 mobile), radius 16, with a bottom fade into the surface. Icon tile, features (teal checks), actions.
- **Article card:** transparent (no box). Cover 16:9, radius 20, hairline. Category, read-time, title, excerpt, author.
- **Accordion (FAQ):** radius 16, surface at 70%, hairline. The open item is solid surface with an `rgb(156 140 255/.45)` border and a 32px indigo glow at 25%.

### 4.6 Buttons
| Variant | Default | Hover | Pressed | Focus-visible | Disabled |
|---|---|---|---|---|---|
| Primary | `#5A3DF5`, white 16/24 SemiBold, radius 12, 48 (56 hero), `--shadow-cine-glow` | `#6E56FF` + sweep + `--shadow-cine-glow-hover`, `translateY(-2px)` | `#4A2FD6`, small glow | `--shadow-cine-focus` | 40% opacity |
| Glass | `rgb(255 255 255/.06)`, 1px `/.16` border, blur 12, text `#F3F4FA` | bg `/.10`, border `/.28`, sweep | bg `/.04` | focus ring on an opaque surface | 40% |
| Link | indigo-300, arrow nudges 4px toward the inline end | underline | | focus ring | |

### 4.7 Bands and footer
- **Stats:** void + `band-stats` (CSS background, decorative) + `--cine-scrim-stats`. Hairlines top and bottom, and a 1px start-border per stat column with 28px start padding. Numbers `stat` in `--cine-display-light`, labels `stat-label`. Count-up per §6.
- **CTA band:** 1280 wide, radius 28, `band-cta` cover + `--cine-scrim-cta` (mirror in RTL), border .10, `--shadow-cine-band`. Title `h2`, body `text-soft` 20/32, primary + glass (WhatsApp) actions.
- **Footer:** void + `footer-texture` (bottom-anchored cover) + `--cine-scrim-footer`, 1px top hairline. The content is unchanged from v2.

### 4.8 Page hero (inner template)
- 600 tall (Services, Careers), 620 (About), 560 (Contact), 520 (Portfolio), 560 (Blog), 800 (Project detail). Content is bottom-aligned with 72px bottom padding (a title card at the foot of the shot).
- It has the top letterbox bar only (80, holds the header), a still with `--cine-scrim-page` + `--cine-scrim-page-bottom` + vignette, a breadcrumb (14, muted, current item `#F3F4FA`), a flare + slate, h1 `display-l` (max 1000), and a lead in `text-soft`.
- Pages without a dedicated still (Portfolio, Blog, others) use the **title-card** variant: void with an indigo leak top-start at 24%, a teal leak bottom-end at 12%, and a faint radial grid.
- Project detail: the still is offset to the end (`inset-inline-start: 44%; width: 89%`) with a 360px `--cine-seam-fade` on its start edge. Badges are glass chips. Links are primary + glass buttons.

### 4.9 Forms on dark
Field: surface fill, 1px `/.14` border, radius 12, height 48, text `#F3F4FA`, placeholder `#8A90A8`, leading icon muted. Label is SemiBold 14 `#F3F4FA`, helper is 13 muted. Hover border `/.24`. Focus: border `#9C8CFF` + `--shadow-cine-focus`. Error: border and helper `#FDA29B` (with `aria-invalid` and `aria-describedby`). Disabled: 40%. Checkbox: 20px, radius 6, checked indigo. The submit button is primary.

### 4.10 Error pages
1440×(100svh): letterbox 80/56, still offset to the end (`inset-inline-start: 25%; width: 83%`), seam fade, `--cine-scrim-error`, vignette, scanlines. Copy column is start-aligned, max 640: slate (`ERROR 404`), code `error-code`, title h2 56/60 (max 640), body `text-soft` (max 560), actions, then the search field (404) or the reference chip and status line (500), then quick-link chips (glass). **Fix in Blade:** the v2 404 search field still carried the contact form's label/helper ("Email address" / "We reply within one business day."). They are hidden in the cinematic frame. Use `aria-label="__('Search the site')"` instead.

## 5. Image map

All files are in `resources/images/cinematic/`. Per the owner's image rule, serve them **AVIF first** (WebP/JPEG fallback in `<picture>`), with `width`/`height`, `fetchpriority="high"` on the first still, and `loading="lazy"` elsewhere. Decorative textures are CSS backgrounds with no alt. Focal point = `object-position`.

| Page → slot | File (RTL file) | Desktop crop / focal | Mobile crop / focal | Alt EN | Alt AR |
|---|---|---|---|---|---|
| Home → hero | `hero-home.jpg` (`hero-home-rtl.jpg`) | 1778×764 offset (§4.2), subject at 76% (24% RTL) | `hero-home-mobile.jpg`, cover, 50% 62% | A glowing glass crystal monolith rises from a mirror-black floor in violet fog. | منحوتة كريستالية زجاجية متوهجة ترتفع فوق أرضية سوداء عاكسة وسط ضباب بنفسجي. |
| Home → hero (mobile) | `hero-home-mobile.jpg` | — | cover 390×(hero−88), 50% 62% | A cluster of glowing glass crystals on a reflective floor, wrapped in low violet fog. | مجموعة بلورات زجاجية متوهجة على أرضية عاكسة يلفّها ضباب بنفسجي منخفض. |
| Home → services backdrop; Services → page hero | `section-services.jpg` (`-rtl`) | cover 1440×640, 70% 50% | 630×380 offset −240, 75% 50% | Glass modules under narrow indigo and teal light strips on a long dark workbench. | وحدات زجاجية تحت شرائط ضوء نيلية وفيروزية على طاولة عمل داكنة طويلة. |
| Home → technologies backdrop | `section-technologies.jpg` (`-rtl`) | cover 1440×620, 70% 50% | as above | Fibre-optic strands glowing teal at their tips against a dark violet surface. | ألياف ضوئية تتوهج أطرافها بالفيروزي على سطح بنفسجي داكن. |
| Home → process backdrop; About → story visual | `section-process.jpg` (`-rtl`) | cover 1440×572, 75% 50%; About 520×400 center | as above | A row of glowing light platforms recedes through fog like stages of a journey. | صف من المنصات المضيئة يمتد عبر الضباب كمراحل متتالية في رحلة. |
| Home → why-us backdrop | `section-promise.jpg` (`-rtl`) | cover full section, 80% 60% | 630×460, 80% 60% | Two anonymous silhouettes face a wide horizon of teal light in a dark hall. | شخصان مجهولان يظهران كظلال أمام أفق واسع من الضوء الفيروزي في قاعة مظلمة. |
| Home → stats band | `band-stats.jpg` | CSS bg cover, center | same | (decorative, `alt=""`) | (زخرفية) |
| All → CTA band | `band-cta.jpg` | CSS bg cover, 50% 80% (horizon) | same | (decorative) | (زخرفية) |
| All → footer | `footer-texture.jpg` | CSS bg cover, 50% 100% | same | (decorative) | (زخرفية) |
| Poster: ClinicFlow; Project detail hero + gallery placeholders | `project-health.jpg` | poster cover 50% 40%; hero offset (§4.8) subject at 80% | poster 350×460, 50% 40% | A glass heart sculpture glowing teal floats in a dim laboratory. | منحوتة قلب زجاجية تتوهج بالفيروزي وتطفو في مختبر خافت الإضاءة. |
| Poster: Souq Express | `project-ecommerce.jpg` | 50% 50% | same | Minimal unbranded products under individual spotlights on floating glass shelves. | منتجات بسيطة بلا علامات تجارية تحت أضواء مركّزة على رفوف زجاجية معلّقة. |
| Poster: FleetPulse | `project-logistics.jpg` | 50% 45% (max 1200px wide, see phase-1 note) | same | A container port at night with light trails streaking between the cranes. | ميناء حاويات ليلاً تمتد فيه خطوط الضوء بين الرافعات. |
| Poster: LearnHub | `project-education.jpg` | 50% 45% | same | A glowing globe of light floats in a library hall, circled by paper cranes of light. | كرة أرضية مضيئة تطفو في قاعة مكتبة تحيط بها طيور ورقية من الضوء. |
| Poster: DocuSense | `project-ai.jpg` | 50% 50% | same | A luminous sphere of intertwined light filaments with orbiting rings in darkness. | كرة مضيئة من خيوط ضوئية متشابكة تدور حولها حلقات في الظلام. |
| Poster: Atlas Realty (real estate) | `project-realty.jpg` | 50% 45% | same | A glass residential tower glows at night behind a still pool where a key of teal light floats. | برج سكني زجاجي يتوهج ليلاً خلف بركة ساكنة يطفو فوقها مفتاح من الضوء الفيروزي. |
| Poster: fintech / other | `project-fintech.jpg` | 50% 50% | same | A heavy vault door opens onto a beam of light with floating glass coins. | باب خزنة ثقيل ينفتح على حزمة ضوء تطفو فيها عملات زجاجية. |
| Products → FanzERP | `product-platform.jpg` | cover 16:6.4 (236 tall), 50% 55% | 180 tall | A dark rounded cube with indigo edges on a pedestal, framed by a ring of teal light. | مكعب داكن مستدير الحواف بإطار نيلي على منصة تحيط به حلقة من الضوء الفيروزي. |
| Products → TalentDesk | `product-toolkit.jpg` | same | same | A stack of floating glass tiles edged with teal light above a violet glow. | مجموعة بلاطات زجاجية معلّقة بحواف فيروزية فوق توهج بنفسجي. |
| Blog: Engineering (Laravel vs Node, Human-in-the-loop AI) | `blog-engineering.jpg` | 16:9, 50% 50% | same | Precision gears and machined parts rim-lit in teal on a dark workbench. | تروس وقطع ميكانيكية دقيقة تضيئها حواف فيروزية على طاولة عمل داكنة. |
| Blog: Design (Arabic-first, MVP vs buy) | `blog-design.jpg` | 16:9, center | same | Layered translucent glass panels refracting indigo and teal light. | ألواح زجاجية شفافة متراكبة تكسر الضوء النيلي والفيروزي. |
| Blog: Strategy (AI scoping = featured + article hero, Milestone payments) | `blog-strategy.jpg` | 16:9, center; article cover 1280×600 with 40px bars | same | A dark glass chessboard with a few pieces casting long shadows. | رقعة شطرنج زجاجية داكنة عليها بضع قطع تلقي ظلالاً طويلة. |
| Blog: Cloud/performance (Core Web Vitals) | `blog-cloud.jpg` | 16:9, 50% 40% | same | A cloud of glowing teal particles drifts above a dark mountain ridge at night. | سحابة من جزيئات فيروزية متوهجة تنساب فوق سلسلة جبلية داكنة ليلاً. |
| About → page hero | `about-story.jpg` | cover 1440×540, 60% 50% (keep ≤1440 wide, see phase-1 note) | cover, 70% 50% | A lamp-lit studio table at night with notebooks, the room behind softly out of focus. | طاولة في استوديو ليلاً تضيئها مصباح ودفاتر، والغرفة خلفها ضبابية. |
| Careers → page hero | `careers-ltr.jpg` (EN, pre-mirrored) · `careers.jpg` (AR, original) | cover 1440×520, doorway on the end side | cover, 30% 50% | Backlit silhouettes walk together toward a bright doorway in a dark loft. | ظلال أشخاص يسيرون معاً نحو باب مضيء في مساحة صناعية مظلمة. |
| Contact → page hero | `contact.jpg` (`contact-rtl.jpg`) | cover 1440×480, beacon at 75% | cover, 75% 50% | A beacon on a rooftop sends a teal beam over a blurred city at night. | منارة على سطح مبنى ترسل شعاعاً فيروزياً فوق مدينة ضبابية ليلاً. |
| 404 | `error-404.jpg` | 1200×800 offset, subject at 66% | cover, 55% 50%, copy below | A lone glowing doorway stands in a night desert, leading nowhere. | باب مضيء وحيد يقف في صحراء ليلية ولا يؤدي إلى أي مكان. |
| 500 | `error-500.jpg` | 1200×800 offset, subject at 66% | same | A dark machine core with a glowing teal ring throws off warm sparks in the haze. | قلب آلة داكن بحلقة فيروزية متوهجة يتطاير منه شرر دافئ وسط الضباب. |

Cover fallback rule (projects/articles without an upload): map by **category** (Health→health, Commerce→ecommerce, Real estate→realty, Logistics→logistics, Education→education, AI→ai, Fintech/other→fintech; articles: Engineering→engineering, Design→design, Business/Strategy→strategy, Cloud/Performance→cloud). Do not map by id, so covers stay meaningful.

## 6. Motion spec

Only `transform` and `opacity` (plus `filter: blur` on reveal) are animated. Use vanilla modules in `resources/js/modules/`: extend `reveal.js` and `header-scroll.js`, and add `cinematic.js` for the letterbox, Ken Burns, parallax and count-up. Content is fully visible without JS. Hidden pre-states are applied only after a module initialises.

| Effect | Default | `prefers-reduced-motion: reduce` |
|---|---|---|
| Letterbox open (home hero) | Bars 12vh → 6vh (desktop 80/56px end state), 900ms `cubic-bezier(.65,0,.35,1)`. Headline reveals 200ms later | Bars at the end state, no animation |
| Ken Burns (hero and page-hero stills) | `scale(1)→scale(1.08)` + translateX 1.5% toward the inline end over 20s, ease-out, once | Static |
| Blur-fade reveal | opacity 0→1, blur 8px→0, translateY 24px→0, 600ms `cubic-bezier(.2,.7,.2,1)`, 80ms stagger (max 6), IO threshold .15, once | Opacity only, 150ms |
| Backdrop parallax (≥1024px) | translateY 0.15× scroll, clamped ±60px, rAF-throttled, paused off-screen | Disabled |
| Anamorphic flare | Gradient position sweeps once over 1.2s on enter | Static |
| Light sweep (button/card hover) | `::after` with `--cine-sweep`, translateX −120%→120%, 700ms (buttons) / 900ms (cards), ease-out, once per hover. Not on touch | None; colour/border change in 150ms |
| Card hover | Image `scale(1.04)` over 500ms, card `translateY(-4px)` over 240ms | Border/vignette change only |
| Header | Transparent → glass after 8px, 240ms background/border/height | Instant switch |
| Grain | `steps(6)` jitter every 0.4s | Static |
| Stat count-up | 0 → value over 1.2s ease-out on enter. The final value is in the HTML; JS animates from 0 only after init | Final value shown |
| Focus | Ring appears instantly | Same |

## 7. Contrast checks (worst pixel, not average)

Method: each still was composited in Python (Pillow) exactly as placed in Figma: offset, cover crop, every scrim, the vignette, the light leak (as added light) and the scanlines. The **brightest pixel** under each text box was then measured against the text colour. Script: `scratchpad/cinematic-figma/py/contrast3.py`, not committed. **59/59 pass AA** (4.5:1 normal, 3:1 large ≥24px or ≥18.66px bold).

| Text | Worst | Need |
|---|---|---|
| Home EN hero h1 `#F3F4FA` / gradient darkest stop `#6E56FF` | 12.96 / 3.01 | 3.0 |
| Home EN lead `#A3A9C2` 20px / trust row 14px | 6.13 / 8.47 | 4.5 |
| Home AR hero h1 / gradient / lead 19px | 13.96 / 3.25 / 5.10 | 3 / 3 / 4.5 |
| Home mobile EN/AR h1 / lead `#C9CDDD` / trust | 17.7 / 12.4 / 7.8 | |
| Services / Technologies / Process / Why backdrops: subtitle `#A3A9C2` | 7.22 / 4.87 / 7.71 / 6.98 | 4.5 |
| Why-us point body 14px | 6.33 | 4.5 |
| Inner heroes h1 (Services / About / Contact / Careers / Project) | 5.02 / 8.92 / 8.45 / 4.65 / 16.98 | 3.0 |
| Inner hero leads `#C9CDDD` (lowest: Contact) | 9.02 | 4.5 |
| 404 / 500 title, body, code gradient | 17.5 / 12.1 / 4.14 · 8.6 / 11.9 | |
| Poster card description 14px (brightest still: logistics) | 7.05 | 4.5 |
| CTA band body / Stats labels 12px / Stats numbers (`#9C8CFF` stop) | 7.08 / 5.86 / 5.18 | |
| Footer links 14px | 6.82 | 4.5 |

Solid-surface pairs: `#F3F4FA` on `#05060D` 18.4:1; `#A3A9C2` on `#0E1124` 8.0:1; `#9C8CFF` on `#05060D` 7.3:1; `#8A90A8` placeholder on `#0E1124` 5.9:1; `#FDA29B` on `#0E1124` 9.6:1; white on `#5A3DF5` 6.1:1; `#1AD5C8` on `#05060D` 11.0:1. The first pass failed on 8 items (technologies subtitle, why-points, Services/Careers/Project h1, 500 body, CTA body, stats band). Scrims were strengthened, stills were offset further, and stat numbers moved to the 2-stop gradient. The values in §3.2 are the passing ones. **Rule for devs:** do not weaken a scrim or move copy without re-running the check. The gradient h1 accent (3.01) has no headroom, so never put it on the lighter `section-*` stills.

## 8. Implementation checklist (frontend developer)

1. **Theme scope.** Add the `--cine-*` tokens (§3) to `resources/css/app.css` and apply them only under the public layout (`.theme-cinematic` on `<body>` in the public layout). Admin and portal stay v2.
2. **Images.** Add `resources/images/cinematic/*.jpg` to the site-images build so that AVIF + WebP derivatives exist at 640/1024/1440/2048 widths. Create a `<x-cine.still>` Blade component (props: `name`, `rtl`, `focal`, `alt`, `priority`, `offset`). It renders `<picture>` with AVIF first, `width`/`height`, `fetchpriority`/`loading`, and the `-rtl` source when `app()->getLocale()==='ar'`. Alt text via `__()` with the `lang/ar.json` entries from §5. OG images stay JPEG.
3. **Grain tile.** Generate a 128×128 monochrome noise PNG (≤3 KB) into `public/images/cinematic/grain-128.png` (or the build pipeline), plus the `body::after` rule (§3.7).
4. **Header.** Restyle `layouts` header to transparent-over-hero with the letterbox height. Extend `header-scroll.js` for the glass state (§4.1). Recolour the wordmark for dark backgrounds.
5. **Home hero.** Build the letterbox, offset still, scrims, vignette, leak, slate eyebrow (flare + amber dot), `cinema` h1 with a gradient span, lead, CTAs, rule and trust row (§4.2). Add mobile art direction with the image window. Remove the v2 dashboard mock markup and the chat-bubble chip from the hero (the AI assistant stays reachable from the header and the floating launcher).
6. **Section header component.** Add the `number` prop, the `slate` style, start alignment, and `<span dir="ltr">` for numbers in AR (§4.3).
7. **Section backdrops.** Add a `backdrop` slot or prop to home sections (services, technologies, process, why-us) with the scrims from §3.2 and mobile offsets (§4.4).
8. **Cards.** Glass card, poster card (replace the project card markup; the whole card is a link with a visible focus ring), product cover, article cover, accordion open state (§4.5). Apply the category cover fallback rule (§5).
9. **Buttons and links.** Change the `x-ui.button` radius to 12 on the public theme. Add the primary glow and hover glint, the glass secondary, the sweep pseudo-element, and the focus ring token (§4.6). Keep pill radius for chips and badges.
10. **Bands and footer.** Stats band with `--cine-display-light` and count-up; CTA band with `band-cta` and a mirrored scrim; textured footer (§4.7).
11. **Inner page template.** Extend the page-hero component with a still variant (offset/focal props) and a title-card variant (§4.8). Roll it out to all inner pages. Mirror the careers still for EN (`scale: -1 1` on the `img`, or better, add a pre-mirrored `careers-ltr.jpg`; see open issue 2).
12. **Project detail.** Case-study hero (800 tall, offset key art), film-strip gallery (active thumb with an indigo-300 2px border), glass facts panel, related posters.
13. **Blog and article.** Title-card blog hero, featured article, category covers. Article cover 1280×600 with 40px internal letterbox bars, 18/31 body in `text-soft`, glass sticky TOC, code blocks on void with a hairline.
14. **Forms.** Dark field styles plus error/focus/disabled states for `x-ui.input|select|textarea|checkbox` on the public theme (§4.9).
15. **Errors.** Rebuild `errors/404` and `errors/500` per §4.10. Fix the 404 search field's leftover label/helper.
16. **Motion.** Implement §6 in `reveal.js`, `header-scroll.js` and a new `cinematic.js`. Every effect needs its reduced-motion branch, and nothing hides content before JS runs.
17. **RTL pass.** Compare against `115:17735` and `115:18207`. Mirror scrims, leaks, offsets and arrow nudges with logical properties. Do **not** mirror gradient text direction for Latin digits, the logo, or the stat numbers.
18. **QA.** Re-run worst-pixel contrast on real renders (§7), check keyboard focus on every card and control, no CLS from stills (fixed aspect boxes), Lighthouse ≥ 90 performance on mobile with AVIF, and a no-JS render. Run `npm run build` and the full Pest suite.

## 9. Open issues

1. ~~**No real-estate still.**~~ Resolved (slice 2): `project-realty` generated (seed 7205, see the image README) and mapped by keyword (real estate, realty, property, listings, rental).
2. ~~**Careers EN is a mirrored still.**~~ Resolved (slice 2): `careers-ltr.jpg` (Pillow mirror of the master); `SiteImages::localized()` serves `-ltr` files on left-to-right pages.
3. **Sample figures to confirm.** Stats band (120+, 9, 98%, 24/7) and the project-detail results (−38%, 3×, 7) are existing CMS sample copy from v1/v2, not invented here. They must come from the CMS and be real before launch. The v1 About visual with "120+ / 92% retention" was removed.
4. **Gallery placeholders.** Project-detail gallery slots show crops of the key art labelled as placeholders. In production they show the project's uploaded screenshots.
5. **Grain** can't be previewed in Figma (no plugin-API noise effect). The grain is specified for CSS only.
6. **Mobile hero height.** It is about 1100px with the image window, so the CTAs fall below an 844px viewport. Shrink the window on short screens (§4.2), or move the CTAs above it if analytics show low engagement.
7. **AR inner pages and mobile inner pages** (other than Services mobile) are not drawn. They follow the template and the RTL rules from the home AR frames.
8. **Display gradient headroom.** The darkest stop `#6E56FF` passes at 3.01:1 on the home hero. If the hero still is ever changed, re-check or switch to `--cine-display-light`.
