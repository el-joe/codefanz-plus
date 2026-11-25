# Cinematic image set

Generated locally with ComfyUI for the cinematic redesign of the public website. Art direction: `docs/DESIGN_CINEMATIC.md`. Figma: page "Cinematic — Image Assets" (`99:21`) in file `gZIo9Cvoi4CNAB2iUYVBMo`, one frame per file named `cinematic/<name>`.

## Shared settings

- **Model:** Z-Image Turbo `z_image_turbo_nvfp4.safetensors`, text encoder `qwen_3_4b_fp8_mixed.safetensors` (CLIPLoader type `lumina2`), VAE `ae.safetensors`.
- **Sampler:** ModelSamplingAuraFlow shift 3, KSampler 9 steps, cfg 1.0, `res_multistep` / `simple`, denoise 1.0. The negative prompt is the default in `tools/comfyui/generate.py`; at cfg 1 it has little effect.
- **Prompt grammar:** `<subject sentence>. <style suffix>`. The style suffix is the same for every image:
  > cinematic anamorphic film still, tech-noir sci-fi product launch mood, deep near-black shadows, dramatic deep indigo-violet key light and cyan-teal rim light, volumetric haze, subtle anamorphic lens flare, 35mm film grain, shallow depth of field, premium teal-and-indigo color grade, photorealistic, purely visual wordless scene, clean unmarked surfaces
- **Reproduce:** `python3 -I tools/comfyui/generate.py --prompt "<subject>. <suffix>" --out x.jpg --width W --height H --seed S`.
- **Post-processing:** none, except: `-rtl` files are horizontal mirrors (Pillow `ImageOps.mirror`); `careers-ltr.jpg` is the mirror of `careers.jpg` (the master is composed for Arabic, doorway on the left; English pages get the pre-mirrored file so no CSS transform is needed); `section-process.jpg` (EN) is the mirror of the render and `section-process-rtl.jpg` is the original; `about-story.jpg` has its background defocused (Gaussian blur radius 14 over the top 62% with a feathered edge) so the background figures stay anonymous.
- **Format:** all finals are PNG, 1.0–1.9 MB each, under the 2.5 MB threshold, so no WebP/JPEG substitutes were needed. The website should serve responsive WebP/AVIF derivatives, not these masters.
- **Content rules:** no readable text, logos or UI; people only as anonymous silhouettes or out-of-focus shapes. Decorative textures (`band-*`, `footer-texture`) use `alt=""`.

## Images

### hero-home

- **Files:** `hero-home.jpg` · RTL: `hero-home-rtl.jpg`
- **Purpose:** Home hero backdrop (desktop/tablet, 21:9). Calm start side for the headline.
- **Page / section:** Home → hero
- **Size:** 2048×880 · **Seed:** 7204
- **Prompt (subject):** Ultra-wide asymmetric cinematic establishing shot, subject placed far off-center at the right edge: a monumental floating crystal monolith made of layered translucent glass slabs standing at the far right of the frame above a mirror-black reflective floor, glowing from within with indigo and teal light, a thin horizontal beam of light, low fog rolling over the floor, the entire left side and center of the frame is calm, empty, dark negative space with soft violet haze
- **Alt (EN):** A glowing glass crystal monolith rises from a mirror-black floor in violet fog.
- **Alt (AR):** منحوتة كريستالية زجاجية متوهجة ترتفع فوق أرضية سوداء عاكسة وسط ضباب بنفسجي.

### hero-home-mobile

- **Files:** `hero-home-mobile.jpg`
- **Purpose:** Home hero backdrop for mobile (9:16). Subject in lower half, calm upper half for the headline.
- **Page / section:** Home → hero (mobile, < 768px)
- **Size:** 864×1536 · **Seed:** 7201
- **Prompt (subject):** Tall vertical cinematic shot: a floating crystal monolith made of layered translucent glass slabs in the lower half of the frame above a mirror-black reflective floor, glowing from within with indigo and teal light, low fog rolling over the floor, the upper half of the frame is calm empty dark negative space with soft violet haze
- **Alt (EN):** A cluster of glowing glass crystals on a reflective floor, wrapped in low violet fog.
- **Alt (AR):** مجموعة بلورات زجاجية متوهجة على أرضية عاكسة يلفّها ضباب بنفسجي منخفض.

### section-services

- **Files:** `section-services.jpg` · RTL: `section-services-rtl.jpg`
- **Purpose:** Section backdrop behind the services header.
- **Page / section:** Home → services; Services index → page hero
- **Size:** 1920×832 · **Seed:** 7201
- **Prompt (subject):** Wide cinematic shot of an abstract workshop of light: precise glass blocks and brushed metal modules arranged on a long dark table, lit by narrow indigo and teal light strips from above, deep shadows, the left half of the frame is empty dark negative space fading to black
- **Alt (EN):** Glass modules under narrow indigo and teal light strips on a long dark workbench.
- **Alt (AR):** وحدات زجاجية تحت شرائط ضوء نيلية وفيروزية على طاولة عمل داكنة طويلة.

### section-technologies

- **Files:** `section-technologies.jpg` · RTL: `section-technologies-rtl.jpg`
- **Purpose:** Section backdrop for the technologies / stack section.
- **Page / section:** Home → technologies; Technologies page hero
- **Size:** 1920×832 · **Seed:** 7201
- **Prompt (subject):** Wide cinematic macro shot of glowing fiber-optic strands and luminous circuit-like light paths flowing in parallel lines across a black surface toward the right side, indigo and teal light pulses, extreme shallow depth of field with large soft bokeh, left half of the frame is dark and calm
- **Alt (EN):** Fibre-optic strands glowing teal at their tips against a dark violet surface.
- **Alt (AR):** ألياف ضوئية تتوهج أطرافها بالفيروزي على سطح بنفسجي داكن.

### section-process

- **Files:** `section-process.jpg` · RTL: `section-process-rtl.jpg`
- **Purpose:** Section backdrop for the process / how-we-work section. EN file is the mirrored render so the gates recede toward the inline end.
- **Page / section:** Home → process; Service detail → process
- **Size:** 1920×832 · **Seed:** 7202
- **Prompt (subject):** Wide cinematic shot of a long dark corridor of evenly spaced glowing indigo and teal light gates receding into deep fog toward a vanishing point on the right side, polished black floor reflecting the light, symmetrical rhythm of stages, left side of frame in darkness
- **Alt (EN):** A row of glowing light platforms recedes through fog like stages of a journey.
- **Alt (AR):** صف من المنصات المضيئة يمتد عبر الضباب كمراحل متتالية في رحلة.

### section-promise

- **Files:** `section-promise.jpg` · RTL: `section-promise-rtl.jpg`
- **Purpose:** Backdrop for the why-us / delivery promise section.
- **Page / section:** Home → why us / delivery promise
- **Size:** 1920×832 · **Seed:** 7201
- **Prompt (subject):** Wide cinematic shot of a single anonymous silhouetted figure seen from behind, standing small on the right side of a vast dark hall facing a tall soft glowing horizon of teal and indigo light, warm amber rim light on the shoulder edge, atmospheric fog, the left two thirds are empty dark space
- **Alt (EN):** Two anonymous silhouettes face a wide horizon of teal light in a dark hall.
- **Alt (AR):** شخصان مجهولان يظهران كظلال أمام أفق واسع من الضوء الفيروزي في قاعة مظلمة.

### band-stats

- **Files:** `band-stats.jpg`
- **Purpose:** Decorative texture for the stats band (use as CSS background, alt empty).
- **Page / section:** Home → stats band
- **Size:** 2048×576 · **Seed:** 7202
- **Prompt (subject):** Extreme wide panoramic abstract shot of horizontal anamorphic light streaks and soft glowing lines in indigo and teal drifting across a black void, fine particles of dust in the light, very dark and minimal, even low contrast across the frame
- **Alt (EN):** (decorative, use alt="")
- **Alt (AR):** (زخرفية، استخدم alt="")

### band-cta

- **Files:** `band-cta.jpg`
- **Purpose:** Decorative backdrop for the CTA band: a dawn glow on a dark planet horizon.
- **Page / section:** All pages → CTA band
- **Size:** 2048×704 · **Seed:** 7202
- **Prompt (subject):** Extreme wide cinematic shot of a dawn-like glow rising behind a dark curved horizon of a planet-sized surface, indigo atmosphere fading into a thin teal and warm amber line of light at the horizon, black starless sky above, minimal and epic, center of the frame calm and dark
- **Alt (EN):** (decorative, use alt="")
- **Alt (AR):** (زخرفية، استخدم alt="")

### footer-texture

- **Files:** `footer-texture.jpg`
- **Purpose:** Decorative footer texture: faint perspective grid with a teal horizon.
- **Page / section:** All pages → footer
- **Size:** 2048×512 · **Seed:** 7202
- **Prompt (subject):** Very dark minimal abstract texture: a faint perspective grid of thin indigo lines on a black floor fading into darkness, a soft teal glow on the far horizon, heavy film grain, extremely subtle and low contrast
- **Alt (EN):** (decorative, use alt="")
- **Alt (AR):** (زخرفية، استخدم alt="")

### project-fintech

- **Files:** `project-fintech.jpg`
- **Purpose:** Portfolio / case-study cover: fintech mood.
- **Page / section:** Portfolio cards and case-study hero (fintech)
- **Size:** 1536×960 · **Seed:** 7202
- **Prompt (subject):** Cinematic still: a heavy black metal vault door slightly open in a dark room, a sharp beam of indigo and teal light spilling out through the gap, floating translucent glass coins and geometric glass shards suspended in the beam, polished black floor, mysterious and secure mood
- **Alt (EN):** A heavy vault door opens onto a beam of light with floating glass coins.
- **Alt (AR):** باب خزنة ثقيل ينفتح على حزمة ضوء تطفو فيها عملات زجاجية.

### project-health

- **Files:** `project-health.jpg`
- **Purpose:** Portfolio / case-study cover: health mood.
- **Page / section:** Portfolio cards and case-study hero (health)
- **Size:** 1536×960 · **Seed:** 7201
- **Prompt (subject):** Cinematic still: a delicate translucent glass sculpture of a human heart shape made of soft glowing teal light and fine filaments, floating in a dark clean laboratory space, gentle pulse of light, calm clinical precision, soft indigo ambient glow, macro lens
- **Alt (EN):** A glass heart sculpture glowing teal floats in a dim laboratory.
- **Alt (AR):** منحوتة قلب زجاجية تتوهج بالفيروزي وتطفو في مختبر خافت الإضاءة.

### project-logistics

- **Files:** `project-logistics.jpg`
- **Purpose:** Portfolio / case-study cover: logistics mood.
- **Page / section:** Portfolio cards and case-study hero (logistics)
- **Size:** 1536×960 · **Seed:** 7202
- **Prompt (subject):** Cinematic aerial night shot of a vast dark container port, long-exposure light trails in teal and indigo tracing curved routes between stacked containers, cranes as dark silhouettes, wet asphalt reflections, fog, sense of motion and flow
- **Alt (EN):** A container port at night with light trails streaking between the cranes.
- **Alt (AR):** ميناء حاويات ليلاً تمتد فيه خطوط الضوء بين الرافعات.

### project-ecommerce

- **Files:** `project-ecommerce.jpg`
- **Purpose:** Portfolio / case-study cover: e-commerce mood.
- **Page / section:** Portfolio cards and case-study hero (e-commerce)
- **Size:** 1536×960 · **Seed:** 7201
- **Prompt (subject):** Cinematic still of a dark minimalist boutique: plain unbranded products as simple geometric objects on floating glass shelves, each one lit by its own narrow spotlight, indigo and teal accent light, a single warm amber glow, polished black floor reflections, luxury product launch mood
- **Alt (EN):** Minimal unbranded products under individual spotlights on floating glass shelves.
- **Alt (AR):** منتجات بسيطة بلا علامات تجارية تحت أضواء مركّزة على رفوف زجاجية معلّقة.

### project-education

- **Files:** `project-education.jpg`
- **Purpose:** Portfolio / case-study cover: education mood.
- **Page / section:** Portfolio cards and case-study hero (education)
- **Size:** 1536×960 · **Seed:** 7203
- **Prompt (subject):** Cinematic still of a dark vast library hall with tall shelves of dark leather-bound volumes fading into fog, a floating glowing sphere of teal and indigo light in the center, dozens of small luminous origami paper cranes made of light circling around it, dust particles in light shafts, wonder and discovery mood
- **Alt (EN):** A glowing globe of light floats in a library hall, circled by paper cranes of light.
- **Alt (AR):** كرة أرضية مضيئة تطفو في قاعة مكتبة تحيط بها طيور ورقية من الضوء.

### project-ai

- **Files:** `project-ai.jpg`
- **Purpose:** Portfolio / case-study cover: AI mood.
- **Page / section:** Portfolio cards and case-study hero (AI)
- **Size:** 1536×960 · **Seed:** 7201
- **Prompt (subject):** Cinematic still of an abstract artificial intelligence core: a luminous sphere of intertwined glowing filaments and neural light threads suspended in a black void, indigo and teal energy, thin orbiting rings of light, particles, mysterious and powerful mood
- **Alt (EN):** A luminous sphere of intertwined light filaments with orbiting rings in darkness.
- **Alt (AR):** كرة مضيئة من خيوط ضوئية متشابكة تدور حولها حلقات في الظلام.

### blog-engineering

- **Files:** `blog-engineering.jpg`
- **Purpose:** Blog / article cover: engineering.
- **Page / section:** Blog cards and article hero (engineering topics)
- **Size:** 1536×864 · **Seed:** 7201
- **Prompt (subject):** Cinematic close-up of precise mechanical parts and glass gears interlocking on a dark workbench, rim-lit by teal and indigo light, warm amber reflection on brushed steel, macro lens shallow depth of field, craftsmanship mood
- **Alt (EN):** Precision gears and machined parts rim-lit in teal on a dark workbench.
- **Alt (AR):** تروس وقطع ميكانيكية دقيقة تضيئها حواف فيروزية على طاولة عمل داكنة.

### blog-design

- **Files:** `blog-design.jpg`
- **Purpose:** Blog / article cover: design.
- **Page / section:** Blog cards and article hero (design topics)
- **Size:** 1536×864 · **Seed:** 7201
- **Prompt (subject):** Cinematic still of translucent colored glass panels and prisms layered at different depths, refracting indigo and teal light beams into soft rainbow edges on a black backdrop, minimal and elegant composition
- **Alt (EN):** Layered translucent glass panels refracting indigo and teal light.
- **Alt (AR):** ألواح زجاجية شفافة متراكبة تكسر الضوء النيلي والفيروزي.

### blog-strategy

- **Files:** `blog-strategy.jpg`
- **Purpose:** Blog / article cover: strategy and business.
- **Page / section:** Blog cards and article hero (strategy topics)
- **Size:** 1536×864 · **Seed:** 7202
- **Prompt (subject):** Cinematic overhead shot of a dark chessboard-like plane made of black glass tiles, a few simple geometric pieces casting long shadows, lit by a low indigo light from one side and a teal glow from the other, strategic calm mood
- **Alt (EN):** A dark glass chessboard with a few pieces casting long shadows.
- **Alt (AR):** رقعة شطرنج زجاجية داكنة عليها بضع قطع تلقي ظلالاً طويلة.

### blog-cloud

- **Files:** `blog-cloud.jpg`
- **Purpose:** Blog / article cover: cloud and infrastructure.
- **Page / section:** Blog cards and article hero (cloud topics)
- **Size:** 1536×864 · **Seed:** 7202
- **Prompt (subject):** Cinematic wide shot of glowing teal and indigo data clouds made of soft volumetric light and tiny particles drifting above a dark mountain ridge at night, starless black sky, ethereal and vast
- **Alt (EN):** A cloud of glowing teal particles drifts above a dark mountain ridge at night.
- **Alt (AR):** سحابة من جزيئات فيروزية متوهجة تنساب فوق سلسلة جبلية داكنة ليلاً.

### product-platform

- **Files:** `product-platform.jpg`
- **Purpose:** Product cover #1 (platform-type product).
- **Page / section:** Products index card and product hero
- **Size:** 1536×1024 · **Seed:** 7202
- **Prompt (subject):** Cinematic product hero shot: a sleek dark matte rounded cube with glowing indigo edges resting on a black reflective pedestal, a halo ring of teal light behind it, smoke on the floor, studio lighting, premium product reveal mood
- **Alt (EN):** A dark rounded cube with indigo edges on a pedestal, framed by a ring of teal light.
- **Alt (AR):** مكعب داكن مستدير الحواف بإطار نيلي على منصة تحيط به حلقة من الضوء الفيروزي.

### product-toolkit

- **Files:** `product-toolkit.jpg`
- **Purpose:** Product cover #2 (toolkit / modular product).
- **Page / section:** Products index card and product hero
- **Size:** 1536×1024 · **Seed:** 7202
- **Prompt (subject):** Cinematic product hero shot: a set of floating modular dark glass tiles assembling into a stack in mid-air, each tile edged with teal light, an indigo glow beneath, black studio backdrop with soft haze, premium launch mood
- **Alt (EN):** A stack of floating glass tiles edged with teal light above a violet glow.
- **Alt (AR):** مجموعة بلاطات زجاجية معلّقة بحواف فيروزية فوق توهج بنفسجي.

### about-story

- **Files:** `about-story.jpg`
- **Purpose:** About page story visual. Background was additionally defocused in post (Gaussian blur, feathered mask) so the figures stay anonymous.
- **Page / section:** About → our story
- **Size:** 1920×1024 · **Seed:** 7202
- **Prompt (subject):** Cinematic wide shot of a quiet dark modern studio at night, long wooden table with blank notebooks and a few out-of-focus anonymous silhouettes of people in the background, large window with blurred city lights bokeh in indigo and teal, a warm amber desk lamp glow, intimate and focused mood
- **Alt (EN):** A lamp-lit studio table at night with notebooks, the room behind softly out of focus.
- **Alt (AR):** طاولة في استوديو ليلاً تضيئها مصباح ودفاتر، والغرفة خلفها ضبابية.

### careers

- **Files:** `careers.jpg` (Arabic) · LTR: `careers-ltr.jpg` (English, pre-mirrored)
- **Purpose:** Careers page hero. The doorway sits on the inline end in both directions.
- **Page / section:** Careers → hero
- **Size:** 1920×1024 · **Seed:** 7202
- **Prompt (subject):** Cinematic wide shot from behind of a few anonymous silhouetted people walking together toward a bright doorway of teal and indigo light at the end of a dark industrial loft, figures out of focus and backlit, long shadows, hopeful mood
- **Alt (EN):** Backlit silhouettes walk together toward a bright doorway in a dark loft.
- **Alt (AR):** ظلال أشخاص يسيرون معاً نحو باب مضيء في مساحة صناعية مظلمة.

### project-realty

- **Files:** `project-realty.jpg`
- **Purpose:** Portfolio / case-study cover: real-estate mood (replaces the `project-fintech` fallback for Atlas Realty and other property projects; design open issue 1).
- **Page / section:** Portfolio cards and case-study hero (real estate, property listings, rentals)
- **Size:** 1536×960 · **Seed:** 7205
- **Prompt (subject):** Cinematic still: a minimal modern glass residential tower at night seen from a low angle across a still reflecting pool, a few warm windows glowing, a single floating key made of glowing teal light hovering above the water in the foreground, soft indigo fog, polished dark stone plaza
- **Alt (EN):** A glass residential tower glows at night behind a still pool where a key of teal light floats.
- **Alt (AR):** برج سكني زجاجي يتوهج ليلاً خلف بركة ساكنة يطفو فوقها مفتاح من الضوء الفيروزي.

### contact

- **Files:** `contact.jpg` · RTL: `contact-rtl.jpg`
- **Purpose:** Contact page hero. Beacon on the end side; calm sky on the start side.
- **Page / section:** Contact → hero
- **Size:** 1920×1024 · **Seed:** 7202
- **Prompt (subject):** Cinematic wide shot of a dark rooftop at night overlooking a city of soft out-of-focus lights in indigo and teal bokeh, a single glowing beacon of light on the right side sending a thin beam into the hazy sky, the left half calm and dark
- **Alt (EN):** A beacon on a rooftop sends a teal beam over a blurred city at night.
- **Alt (AR):** منارة على سطح مبنى ترسل شعاعاً فيروزياً فوق مدينة ضبابية ليلاً.

### error-404

- **Files:** `error-404.jpg`
- **Purpose:** 404 page art.
- **Page / section:** 404 page
- **Size:** 1536×1024 · **Seed:** 7202
- **Prompt (subject):** Cinematic still of an empty dark desert at night with a lone glowing indigo doorway frame standing in the sand leading to nowhere, teal light spilling onto the ground, footprints fading away, vast black sky, surreal lost mood
- **Alt (EN):** A lone glowing doorway stands in a night desert, leading nowhere.
- **Alt (AR):** باب مضيء وحيد يقف في صحراء ليلية ولا يؤدي إلى أي مكان.

### error-500

- **Files:** `error-500.jpg`
- **Purpose:** 500 page art.
- **Page / section:** 500 page
- **Size:** 1536×1024 · **Seed:** 7203
- **Prompt (subject):** Cinematic still of a massive smooth dark unmarked machine core with a broken glowing teal ring, sparks and drifting embers of warm amber light, smoke and haze, indigo emergency glow, plain black background, dramatic but calm, surreal repair-in-progress mood
- **Alt (EN):** A dark machine core with a glowing teal ring throws off warm sparks in the haze.
- **Alt (AR):** قلب آلة داكن بحلقة فيروزية متوهجة يتطاير منه شرر دافئ وسط الضباب.

> Masters converted from PNG to JPEG (quality 92, 4:4:4 chroma) to keep the repository small; the site build generates AVIF/WebP from these.
