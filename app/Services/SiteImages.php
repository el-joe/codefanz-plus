<?php

namespace App\Services;

use App\Models\PortfolioProject;
use App\Models\Post;
use App\Models\Product;

/**
 * Static site image sets, built by `site-images:build` and committed under public/images. File names are deterministic,
 * so pages never read a manifest at runtime.
 *
 * - `v2` (docs/DESIGN_V2.md §5): JPEG sources in resources/images/v2, centre-cropped AVIF + WebP variants and one
 *   JPEG fallback per image in public/images/v2. Kept only for the inner-page images the cinematic set does not cover yet.
 * - `cinematic` (docs/DESIGN_CINEMATIC_SCREENS.md §5): JPEG masters in resources/images/cinematic, AVIF + WebP variants at
 *   their native aspect (no JPEG: WebP is the only fallback) in public/images/cinematic, with a focal point
 *   (`object-position`) per image and `-rtl` mirrors that replace the base file on right-to-left pages.
 */
class SiteImages
{
    /**
     * Candidate variant widths per set; each image also gets a variant at its own (cropped) width.
     *
     * @var array<string, list<int>>
     */
    public const WIDTHS = [
        'v2' => [480, 640, 960, 1280, 1600],
        'cinematic' => [640, 1024, 1440, 2048],
    ];

    /** Widest JPEG fallback of the v2 set (the `<img src>` for browsers without AVIF/WebP). */
    public const FALLBACK_MAX_WIDTH = 960;

    /** Widest WebP used as the cinematic `<img src>` (browsers without `<picture>`/srcset support). */
    public const CINEMATIC_FALLBACK_MAX_WIDTH = 1024;

    /**
     * @var array<string, string>
     */
    public const SOURCE_DIRECTORIES = ['v2' => 'resources/images/v2', 'cinematic' => 'resources/images/cinematic'];

    /**
     * @var array<string, string>
     */
    public const PUBLIC_DIRECTORIES = ['v2' => 'images/v2', 'cinematic' => 'images/cinematic'];

    /** Default OpenGraph image: a 1200×630 JPEG crop of the cinematic home hero (social crawlers do not read AVIF). */
    public const OG_IMAGE = 'images/cinematic/og-default.jpg';

    public const OG_SOURCE = 'hero-home';

    /** 128×128 monochrome noise tile for the film-grain overlay (docs/DESIGN_CINEMATIC_SCREENS.md §3.7). */
    public const GRAIN_IMAGE = 'images/cinematic/grain-128.png';

    /** `sizes` of the desktop home hero still: rendered at 123.5% of the viewport (offset composition, §4.2). */
    public const HERO_SIZES = '124vw';

    /** `sizes` of the mobile home hero still (full-bleed portrait crop below the lg breakpoint). */
    public const HERO_MOBILE_SIZES = '100vw';

    /** Viewports that get the portrait hero art direction (below Tailwind `lg`). */
    public const HERO_MOBILE_MEDIA = '(max-width: 63.99rem)';

    /**
     * Output size, alt text (EN key; Arabic in lang/ar.json; null = decorative), set and focal point (object-position).
     *
     * @return array<string, array{width: int, height: int, alt: string|null, set: string, focal: string}>
     */
    public static function definitions(): array
    {
        $v2 = [
            // 11:8 page-hero accent and About story visual (inner pages until the cinematic page heroes land).
            'about-glass-stack' => ['width' => 1200, 'height' => 873, 'alt' => 'Stacked glass layers representing a product being built'],
            'not-found-lost-cube' => ['width' => 1024, 'height' => 1024, 'alt' => 'A single glass cube drifting away from its grid'],
        ];

        $hero = 'A glowing glass crystal monolith rises from a mirror-black floor in violet fog.';
        $services = 'Glass modules under narrow indigo and teal light strips on a long dark workbench.';
        $technologies = 'Fibre-optic strands glowing teal at their tips against a dark violet surface.';
        $process = 'A row of glowing light platforms recedes through fog like stages of a journey.';
        $promise = 'Two anonymous silhouettes face a wide horizon of teal light in a dark hall.';
        $contact = 'A beacon on a rooftop sends a teal beam over a blurred city at night.';

        $cinematic = [
            'hero-home' => [2048, 880, $hero, '50% 50%'],
            'hero-home-rtl' => [2048, 880, $hero, '50% 50%'],
            'hero-home-mobile' => [864, 1536, 'A cluster of glowing glass crystals on a reflective floor, wrapped in low violet fog.', '50% 62%'],
            'section-services' => [1920, 832, $services, '70% 50%'],
            'section-services-rtl' => [1920, 832, $services, '30% 50%'],
            'section-technologies' => [1920, 832, $technologies, '70% 50%'],
            'section-technologies-rtl' => [1920, 832, $technologies, '30% 50%'],
            'section-process' => [1920, 832, $process, '75% 50%'],
            'section-process-rtl' => [1920, 832, $process, '25% 50%'],
            'section-promise' => [1920, 832, $promise, '80% 60%'],
            'section-promise-rtl' => [1920, 832, $promise, '20% 60%'],
            'band-stats' => [2048, 576, null, '50% 50%'],
            'band-cta' => [2048, 704, null, '50% 80%'],
            'footer-texture' => [2048, 512, null, '50% 100%'],
            'project-fintech' => [1536, 960, 'A heavy vault door opens onto a beam of light with floating glass coins.', '50% 50%'],
            'project-health' => [1536, 960, 'A glass heart sculpture glowing teal floats in a dim laboratory.', '50% 40%'],
            'project-logistics' => [1536, 960, 'A container port at night with light trails streaking between the cranes.', '50% 45%'],
            'project-ecommerce' => [1536, 960, 'Minimal unbranded products under individual spotlights on floating glass shelves.', '50% 50%'],
            'project-education' => [1536, 960, 'A glowing globe of light floats in a library hall, circled by paper cranes of light.', '50% 45%'],
            'project-ai' => [1536, 960, 'A luminous sphere of intertwined light filaments with orbiting rings in darkness.', '50% 50%'],
            'blog-engineering' => [1536, 864, 'Precision gears and machined parts rim-lit in teal on a dark workbench.', '50% 50%'],
            'blog-design' => [1536, 864, 'Layered translucent glass panels refracting indigo and teal light.', '50% 50%'],
            'blog-strategy' => [1536, 864, 'A dark glass chessboard with a few pieces casting long shadows.', '50% 50%'],
            'blog-cloud' => [1536, 864, 'A cloud of glowing teal particles drifts above a dark mountain ridge at night.', '50% 40%'],
            'product-platform' => [1536, 1024, 'A dark rounded cube with indigo edges on a pedestal, framed by a ring of teal light.', '50% 55%'],
            'product-toolkit' => [1536, 1024, 'A stack of floating glass tiles edged with teal light above a violet glow.', '50% 55%'],
            'about-story' => [1920, 1024, 'A lamp-lit studio table at night with notebooks, the room behind softly out of focus.', '60% 50%'],
            'careers' => [1920, 1024, 'Backlit silhouettes walk together toward a bright doorway in a dark loft.', '50% 50%'],
            'contact' => [1920, 1024, $contact, '75% 50%'],
            'contact-rtl' => [1920, 1024, $contact, '25% 50%'],
            'error-404' => [1536, 1024, 'A lone glowing doorway stands in a night desert, leading nowhere.', '55% 50%'],
            'error-500' => [1536, 1024, 'A dark machine core with a glowing teal ring throws off warm sparks in the haze.', '55% 50%'],
        ];

        return [
            ...array_map(fn (array $image): array => [...$image, 'set' => 'v2', 'focal' => '50% 50%'], $v2),
            ...array_map(fn (array $image): array => ['width' => $image[0], 'height' => $image[1], 'alt' => $image[2], 'set' => 'cinematic', 'focal' => $image[3]], $cinematic),
        ];
    }

    /**
     * @return array{width: int, height: int, alt: string|null, set: string, focal: string}
     */
    public static function definition(string $name): array
    {
        return self::definitions()[$name] ?? throw new \InvalidArgumentException("Unknown site image [{$name}].");
    }

    public static function isCinematic(string $name): bool
    {
        return self::definition($name)['set'] === 'cinematic';
    }

    /**
     * The `-rtl` mirror of an image on right-to-left pages (calm side at the reading start), otherwise the image itself.
     */
    public static function localized(string $name, ?string $locale = null): string
    {
        $rtl = "{$name}-rtl";

        return self::isRtl($locale ?? app()->getLocale()) && array_key_exists($rtl, self::definitions()) ? $rtl : $name;
    }

    /**
     * Direction from the configured language list (no database query, so error pages can use it).
     */
    public static function isRtl(string $locale): bool
    {
        return (collect(config('codefanz.languages'))->firstWhere('code', $locale)['direction'] ?? 'ltr') === 'rtl';
    }

    public static function focal(string $name): string
    {
        return self::definition($name)['focal'];
    }

    /**
     * @return list<int>
     */
    public static function widths(string $name): array
    {
        $definition = self::definition($name);
        $width = $definition['width'];

        return [...array_values(array_filter(self::WIDTHS[$definition['set']], fn (int $candidate): bool => $candidate < $width)), $width];
    }

    /**
     * The `<img src>` variant for browsers without `<picture>`: a JPEG for v2, the WebP for the cinematic set.
     *
     * @return array{width: int, format: string}
     */
    public static function fallback(string $name): array
    {
        $cinematic = self::isCinematic($name);
        $limit = $cinematic ? self::CINEMATIC_FALLBACK_MAX_WIDTH : self::FALLBACK_MAX_WIDTH;
        $width = max(array_filter(self::widths($name), fn (int $width): bool => $width <= $limit) ?: [min(self::widths($name))]);

        return ['width' => $width, 'format' => $cinematic ? 'webp' : 'jpg'];
    }

    public static function heightFor(string $name, int $width): int
    {
        $definition = self::definition($name);

        return (int) round($width * $definition['height'] / $definition['width']);
    }

    public static function sourcePath(string $name): string
    {
        return base_path(self::SOURCE_DIRECTORIES[self::definition($name)['set']]."/{$name}.jpg");
    }

    public static function path(string $name, int $width, string $format): string
    {
        return self::PUBLIC_DIRECTORIES[self::definition($name)['set']]."/{$name}-{$width}.{$format}";
    }

    public static function url(string $name, int $width, string $format): string
    {
        return asset(self::path($name, $width, $format));
    }

    public static function srcset(string $name, string $format): string
    {
        return collect(self::widths($name))->map(fn (int $width): string => self::url($name, $width, $format).' '.$width.'w')->implode(', ');
    }

    /**
     * Localized alt text, or an empty string for decorative images.
     */
    public static function alt(string $name): string
    {
        $alt = self::definition($name)['alt'];

        return $alt === null ? '' : __($alt);
    }

    /**
     * Fallback poster for a project without an uploaded cover, chosen by meaning (industry, type, then its own slug and
     * title), never by id, so covers stay stable and relevant (§5 cover fallback rule). Expects translations and
     * industry.translations loaded (PortfolioController::cardRelations()).
     */
    public static function projectCover(PortfolioProject $project): string
    {
        $haystack = implode(' ', [
            $project->relationLoaded('industry') ? $project->industry?->exactTranslation('en')?->slug : '',
            $project->type?->value,
            $project->exactTranslation('en')?->slug,
            $project->exactTranslation('en')?->title,
        ]);

        return self::match($haystack, [
            'project-health' => ['health', 'clinic', 'medic', 'patient', 'hospital', 'pharma'],
            'project-ecommerce' => ['commerce', 'retail', 'shop', 'store', 'marketplace'],
            'project-logistics' => ['logistic', 'delivery', 'fleet', 'shipping', 'transport', 'tracking'],
            'project-education' => ['educat', 'learn', 'school', 'lms', 'course', 'training'],
            'project-ai' => ['ai', 'ml', 'intelligence', 'automation', 'docu'],
        ], 'project-fintech');
    }

    /**
     * Fallback cover for an article without an upload, by its category (Engineering, Design, Strategy, Cloud).
     * Expects category.translations loaded (Post::cardRelations()).
     */
    public static function articleCover(Post $post): string
    {
        $category = $post->category?->exactTranslation('en');

        return self::match(implode(' ', [$category?->slug, $category?->name]), [
            'blog-engineering' => ['engineer', 'develop', 'code', 'laravel', 'backend', 'frontend'],
            'blog-design' => ['design', 'ux', 'ui', 'rtl', 'brand'],
            'blog-cloud' => ['cloud', 'performance', 'devops', 'infrastructure', 'hosting', 'security'],
        ], 'blog-strategy');
    }

    /**
     * Fallback cover for a software product: people/HR tools get the toolkit still, platforms (ERP, POS, …) the cube.
     * Expects translations loaded.
     */
    public static function productCover(Product $product): string
    {
        $translation = $product->exactTranslation('en');

        return self::match(implode(' ', [$product->icon, $translation?->slug, $translation?->name]), [
            'product-toolkit' => ['hr', 'talent', 'people', 'users', 'team', 'payroll', 'toolkit', 'kit'],
        ], 'product-platform');
    }

    /**
     * First image whose keywords start a word in the haystack (two-letter keywords such as "ai" must be the whole word).
     *
     * @param  array<string, list<string>>  $map
     */
    private static function match(string $haystack, array $map, string $default): string
    {
        $haystack = mb_strtolower(str_replace(['-', '_'], ' ', $haystack));

        foreach ($map as $image => $keywords) {
            foreach ($keywords as $keyword) {
                $end = mb_strlen($keyword) <= 2 ? '\b' : '';

                if (preg_match('/\b'.preg_quote($keyword, '/').$end.'/u', $haystack) === 1) {
                    return $image;
                }
            }
        }

        return $default;
    }

    /**
     * Every generated file (relative to public/), for the build command and its test.
     *
     * @return list<string>
     */
    public static function expectedFiles(): array
    {
        $files = [self::OG_IMAGE, self::GRAIN_IMAGE];

        foreach (array_keys(self::definitions()) as $name) {
            foreach (self::widths($name) as $width) {
                $files[] = self::path($name, $width, 'avif');
                $files[] = self::path($name, $width, 'webp');
            }

            if (! self::isCinematic($name)) {
                $files[] = self::path($name, self::fallback($name)['width'], 'jpg');
            }
        }

        return $files;
    }
}
