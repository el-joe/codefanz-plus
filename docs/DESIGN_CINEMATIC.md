# CodeFanz Cinematic: art direction

> Figma file `gZIo9Cvoi4CNAB2iUYVBMo`, page **"Cinematic — Image Assets"** (`99:21`, image library). Website screens follow in phase 2 on new "Cinematic" pages.
> Status: art direction and image set, phase 1 (2026-11-25). This direction replaces the v2 light canvas **on the public website only**. Admin and the client portal keep v2 (`docs/DESIGN_V2.md`).
> Image catalogue, prompts, seeds and EN/AR alt text: `resources/images/cinematic/README.md`.

## 1. Mood and references

**One line:** a tech-noir product launch. The site should feel like the opening minutes of a sci-fi film where the "product" is the client's software, shown with confidence and without clutter.

- **Film language over web language.** Each page opens on a full-bleed, letterboxed "shot", then cuts to calm dark sections. Imagery carries the mood and type carries the message. There is no fake UI, no dashboards and no invented numbers.
- **Reference feel (for mood, not for copying):** the restrained, high-contrast product reveals of Apple and Nothing launch films, the fog and light-gate architecture of *Blade Runner 2049* and *Tron: Legacy*, the volumetric light of *Arrival*, and the dark, glowing hero sections of Linear and Vercel.
- **Restraint is the premium signal.** Use one light source and one idea per image. Large areas of near-black give the eye a place to rest and give the copy a safe place to sit.
- **Honesty rules (owner):** people appear only as anonymous silhouettes, backs or defocused shapes. No identifiable faces are presented as staff or clients. No readable text, logos or UI appear inside images.

## 2. Palette

Light comes **out of** the dark. Brand colors are used as light sources (glows, rims, beams), not as flat fills.

| Role | Token (proposed CSS) | Value | Use |
|---|---|---|---|
| Base / void | `--cine-void` | `#05060D` | Page background, letterbox bars |
| Base / night | `--cine-night` | `#07091A` | Section bands (same as v2 `night`, so dark runs join seamlessly) |
| Surface | `--cine-surface` | `#0E1124` | Cards, inputs on dark |
| Surface raised | `--cine-surface-2` | `#151936` | Hover, popovers |
| Hairline | `--cine-hairline` | `#FFFFFF` @ 10% | Borders on dark |
| Key light / brand | `--cine-indigo` | `#5A3DF5` | Primary buttons, glows, focus halos |
| Indigo, light-on-dark | `--cine-indigo-300` | `#9C8CFF` | Links and icons on dark (AA on `#07091A`: about 7.2:1) |
| Rim light / teal | `--cine-teal` | `#1AD5C8` | Accent lines, highlights, display gradient end (AA as text on void: about 11.0:1) |
| Warm accent | `--cine-amber` | `#FFB45C` | **Sparingly**: one warm rim per image, a "live" status dot, and the hover glint on the primary CTA |
| Text / primary | `--cine-text` | `#F3F4FA` | Headlines and body on dark (about 18:1 on void) |
| Text / muted | `--cine-text-muted` | `#A3A9C2` | Secondary copy (about 8.7:1 on void, about 7.4:1 on `#151936`) |

**Why a warm accent:** a pure indigo/teal grade turns cold and synthetic over a long page. A single amber rim (skin of light on a shoulder, a lamp, a horizon line) adds the human warmth of film stock and gives the eye one warm landing point per shot. Keep amber at 5% of any composition or less, and never use it for body text.

**Display gradient (dark):** `linear-gradient(90deg, #9C8CFF 0%, #6E56FF 45%, #1AD5C8 100%)`. On dark backgrounds the bright teal end is AA, so the v2 `#0A958C` workaround is not needed.

## 3. Type direction

Keep **Plus Jakarta Sans** (EN) and **Cairo** (AR). Change scale and staging, not the families.

| Style | EN | AR | Notes |
|---|---|---|---|
| Cinema Display (home hero) | Bold 104/100, −4% | Bold 84/112, 0 | Desktop 1440. Two lines maximum. |
| Display L (inner hero) | Bold 72/72, −3.5% | Bold 60/88 | |
| Display M (mobile hero) | Bold 48/48, −3% | Bold 40/60 | |
| H2 (section) | Bold 56/60, −3% | Bold 46/68 | |
| Eyebrow / "slate" | SemiBold 12/16, **+18%**, uppercase, teal | SemiBold 13/20, 0 | Reads like a film slate: `01 — SERVICES`. Arabic has no uppercase or tracking. Use Arabic-Indic or Latin digits to match the locale setting. |
| Lead | Regular 20/32, −0.5% | Regular 19/34 | Muted text color |
| Body | Regular 16/26 | Regular 16/28 | Unchanged |

- **Letterboxed headlines:** the hero headline sits inside the image's negative space, between two thin hairlines (top and bottom, 1px white at 10%, 64–96px apart). It reads like a title card between letterbox bars.
- **Tight tracking is for EN only.** Arabic always keeps 0 tracking and the taller line heights shown above. Never apply negative letter-spacing to Cairo.
- **Line length:** hero copy has a maximum width of 12ch per line (EN) and 14ch (AR). Body copy stays at about 65ch.
- **Contrast on images:** text never sits on a bright part of an image. Every hero has a start-side scrim (see 4.6). Check AA against the brightest pixel under the text block, not the average.

## 4. Graphic devices

All devices are CSS-only (pseudo-elements, gradients, one tiny tiled noise PNG). There are no new dependencies and no canvas/WebGL.

1. **Letterbox bars.** Use solid `--cine-void` bars of 6vh (desktop) or 3vh (mobile) at the top and bottom of the home hero and 404/500 art. On load they can "open" from 12vh to 6vh (see motion). The header floats inside the top bar.
2. **Film grain.** A 128×128 monochrome noise PNG, tiled at 6–8% opacity with `mix-blend-mode: overlay` on a fixed full-page pseudo-element. With reduced motion it stays static. Otherwise it shifts with a 6-frame `steps()` animation at 0.4s.
3. **Vignette.** `radial-gradient(ellipse at center, transparent 55%, rgba(5,6,13,.75) 100%)` over every full-bleed image.
4. **Light leaks.** Large blurred radial blobs (indigo at the top on the start side, teal at the bottom on the end side, about 20% opacity, 120px blur) behind section headers. Mirror them in RTL using logical inset properties.
5. **Anamorphic flares.** A 1px-tall horizontal line with a `linear-gradient(90deg, transparent, #1AD5C8 50%, transparent)` and a 12px blur halo. Use it as a section divider and under the hero eyebrow. Use at most one per viewport.
6. **Start-side scrim.** `linear-gradient(to inline-end, rgba(5,6,13,.92) 0%, rgba(5,6,13,.6) 40%, transparent 70%)`, implemented with `[dir=rtl]` flipping the gradient direction. It guarantees AA for hero text whatever the image.
7. **Scanline / grid.** A 64px grid of hairlines in `--cine-indigo` at 6% opacity, radially masked, behind stats and CTA bands. An optional 2px horizontal scanline pattern goes over error-page art only, at 4%.

## 5. Motion ideas

All motion uses `transform` and `opacity` only, is driven by vanilla JS modules in `resources/js/modules/*` (IntersectionObserver plus `requestAnimationFrame`), and has a reduced-motion fallback.

| Idea | Spec | `prefers-reduced-motion: reduce` |
|---|---|---|
| **Ken Burns** (hero and page-hero images) | scale 1.0 → 1.08 plus a 1.5% drift toward the inline end over 20s, `ease-out`, once (no loop) | Static image at scale 1.0 |
| **Letterbox open** (home hero) | Bars go from 12vh to 6vh in 900ms `cubic-bezier(.65,0,.35,1)`, then the headline reveals | Bars start at 6vh with no animation |
| **Blur-fade reveal** (section headers, cards) | opacity 0→1, `filter: blur(8px)`→0, translateY 24px→0, 600ms `cubic-bezier(.2,.7,.2,1)`, 80ms stagger (6 items max) | Opacity only, 150ms |
| **Parallax** (section backdrops) | Background translateY at 0.15× scroll speed, clamped to ±60px, rAF-throttled, desktop only (≥1024px) | Disabled |
| **Flare sweep** (dividers) | The flare's gradient position travels once across 1.2s when it enters the viewport | Static flare |
| **Grain** | 6-frame step shift every 0.4s | Static |
| **Cover hover** | Image scale 1.04, vignette lightens 10%, 500ms | Vignette change only |

Content must be fully visible with no JS. Hidden pre-reveal states are added only after the module has initialised.

## 6. Image style guide

### 6.1 Camera and look
- **Lens:** a 35mm/40mm anamorphic look with gently oval bokeh and horizontal flares. Use macro for detail shots such as blog and technology images.
- **Lighting:** low-key. One indigo key light, one teal rim light, volumetric haze or ground fog, and at most one warm amber kicker.
- **Grade:** blacks crushed to about `#05060D`, highlights rolled off, teal-and-indigo split toning, natural film grain. No neon oversaturation.
- **Subjects:** architectural light (gates, monoliths, corridors), glass and refraction, fibre and particles, landscapes at night, and anonymous silhouettes. Industry covers are **mood metaphors** (vault for fintech, glass heart for health, light trails for logistics, and so on), never fake app screenshots.
- **Forbidden:** readable text, letters, numbers, logos, watermarks, UI with labels, identifiable faces, hands in close-up (artifact risk), brand-coloured flat cartoons.

### 6.2 Composition
- **Negative space for copy.** Heroes and section backdrops keep the **start half** (left in EN) calm and dark. Covers keep the subject centred, with a darker lower third for card captions.
- **RTL:** strongly directional compositions get a mirrored `-rtl` file (Pillow `ImageOps.mirror`), so the calm side is always the reading start. Non-directional images are shared.
- **Aspect ratios (generated natively, not upscaled):** hero 2048×880 (≈21:9), mobile hero 864×1536 (9:16), section backdrops 1920×832 (≈21:9), bands 2048×576/704/512, covers 1536×960 (16:10), blog 1536×864 (16:9), product and error art 1536×1024 (3:2), about/careers/contact 1920×1024.
- **Safe crop:** keep the subject inside the central 70% vertically, so `object-fit: cover` crops at other breakpoints never cut it.

### 6.3 Prompt grammar and seeds
Every prompt is `[subject + composition sentence]. [shared style suffix]`. The style suffix is fixed:

> cinematic anamorphic film still, tech-noir sci-fi product launch mood, deep near-black shadows, dramatic deep indigo-violet key light and cyan-teal rim light, volumetric haze, subtle anamorphic lens flare, 35mm film grain, shallow depth of field, premium teal-and-indigo color grade, photorealistic, purely visual wordless scene, clean unmarked surfaces

- **Never mention words such as text, headline, title, sign, screen or monitor in the positive prompt**, not even negated. Z-Image Turbo runs at cfg 1, so the negative prompt has almost no effect. Naming "text" invites glyphs. The first calibration render, which said "space for headline text", painted gibberish words into the frame.
- **Describe negative space as "calm, empty, dark negative space with soft haze"**, not "space for copy".
- **Seeds:** first pass `7201` and `7202` for every image. Re-rolls use `7203`, `7204` and up. The winning seed is recorded per image, so re-rendering with the same prompt, size and seed reproduces it exactly.
- **Pipeline:** ComfyUI, Z-Image Turbo `z_image_turbo_nvfp4`, CLIP `qwen_3_4b_fp8_mixed` (lumina2), VAE `ae.safetensors`, ModelSamplingAuraFlow shift 3, KSampler 9 steps, cfg 1, `res_multistep`/`simple`. Use the repo script `tools/comfyui/generate.py`.

### 6.4 Delivery
- Masters are PNG in `resources/images/cinematic/`. The website should ship them as responsive WebP/AVIF derivatives (for example through Vite or a build step with intervention/image), with `width`/`height` attributes and `loading="lazy"` except on the hero (`fetchpriority="high"`).
- Alt text: use the EN/AR pairs in the README. Purely decorative bands (stats, CTA, footer texture) use `alt=""` or a CSS background.

## 7. Image map (summary)

See `resources/images/cinematic/README.md` for the full per-image table (purpose, prompt, seed, size, alt text).

| Page / section | Image |
|---|---|
| Home hero (desktop EN / AR) | `hero-home.png` / `hero-home-rtl.png` |
| Home hero (mobile) | `hero-home-mobile.png` |
| Services | `section-services.png` (+ `-rtl`) |
| Technologies | `section-technologies.png` (+ `-rtl`) |
| Process / how we work | `section-process.png` (+ `-rtl`) |
| Why us / delivery promise | `section-promise.png` (+ `-rtl`) |
| Stats band | `band-stats.png` |
| CTA band | `band-cta.png` |
| Footer | `footer-texture.png` |
| Portfolio covers | `project-fintech`, `project-health`, `project-logistics`, `project-ecommerce`, `project-education`, `project-ai` |
| Blog covers | `blog-engineering`, `blog-design`, `blog-strategy`, `blog-cloud` |
| Products | `product-platform`, `product-toolkit` |
| About / Careers / Contact | `about-story`, `careers`, `contact` (+ `contact-rtl`) |
| Errors | `error-404`, `error-500` |

**Totals:** 26 final scenes, 32 files (6 with an `-rtl` mirror: hero-home, section-services, section-technologies, section-process, section-promise, contact). All are PNG, 1.0–1.9 MB each (about 45 MB in all). None exceeded the 2.5 MB threshold, so no WebP/JPEG substitutes were kept in the repo.

## 8. Production notes and lessons

- **Renders:** 64 in total (3 calibration, 52 first-pass at seeds 7201/7202, 9 targeted re-rolls) for 26 finals.
- **Rejected for artifacts:** gibberish words from a prompt that mentioned "headline text" (calibration); pseudo-text lines on floating book pages (education, first pass); a human hand (blog-engineering 7202); glyph-like marks on a machine stand (error-500 7202); labelled-looking monitors and a semi-visible face profile (about-story re-rolls, and 7201).
- **Re-rolled with prompt changes:** hero-home (subject was centred, so the prompt now says "far off-center at the right edge"), project-education (books' pages replaced with "origami paper cranes made of light"), error-500 ("smooth unmarked machine core").
- **Known soft spots:** `project-logistics` has tiny, illegible marks on cranes and containers at full size, which is acceptable at card size. `about-story` relies on a post-blur for anonymity. Re-check both if they are ever shown larger than 1200px wide.
