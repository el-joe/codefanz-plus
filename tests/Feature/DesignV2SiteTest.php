<?php

use App\Enums\ProjectType;
use App\Models\Industry;
use App\Models\PortfolioProject;
use App\Models\Post;
use App\Models\PostCategory;
use App\Services\SiteImages;
use Illuminate\Support\Facades\File;

/*
| Static site images (docs/DESIGN_V2.md, docs/DESIGN_CINEMATIC_SCREENS.md): committed AVIF/WebP variants (plus v2 JPEG
| fallbacks), the public layout opts into the dark cinematic scope, `-rtl` stills replace their originals in Arabic and
| items without uploads fall back to the cinematic still for their category.
*/

test('every generated site image variant is committed under public/images', function () {
    $missing = array_values(array_filter(SiteImages::expectedFiles(), fn (string $file): bool => ! File::exists(public_path($file))));

    expect($missing)->toBe([]);

    foreach (array_keys(SiteImages::definitions()) as $name) {
        expect(File::exists(SiteImages::sourcePath($name)))->toBeTrue();
    }
});

test('the cinematic set ships avif and webp only while og stays jpeg', function () {
    $cinematic = array_filter(SiteImages::expectedFiles(), fn (string $file): bool => str_starts_with($file, 'images/cinematic/'));
    $formats = collect($cinematic)->map(fn (string $file): string => pathinfo($file, PATHINFO_EXTENSION))->countBy()->all();

    expect($formats)->toBe(['jpg' => 1, 'png' => 1, 'avif' => $formats['avif'], 'webp' => $formats['avif']])
        ->and(SiteImages::OG_IMAGE)->toEndWith('.jpg')
        ->and(SiteImages::fallback('hero-home'))->toBe(['width' => 1024, 'format' => 'webp'])
        ->and(SiteImages::fallback('about-glass-stack'))->toBe(['width' => 960, 'format' => 'jpg']);
});

test('the build command writes variants at their native aspect plus the og image and grain tile', function () {
    $output = storage_path('framework/testing/site-images-'.uniqid());

    $this->artisan('site-images:build', ['--output' => $output, '--only' => 'hero-home-mobile,about-glass-stack'])->assertSuccessful();

    $mobile = getimagesize("{$output}/images/cinematic/hero-home-mobile-640.avif");
    $v2 = getimagesize("{$output}/images/v2/about-glass-stack-960.jpg");
    $og = getimagesize($output.'/'.SiteImages::OG_IMAGE);
    $grain = getimagesize($output.'/'.SiteImages::GRAIN_IMAGE);

    expect([$mobile[0], $mobile[1]])->toBe([640, SiteImages::heightFor('hero-home-mobile', 640)])
        ->and([$v2[0], $v2[1]])->toBe([960, 698])
        ->and([$og[0], $og[1], $og['mime']])->toBe([1200, 630, 'image/jpeg'])
        ->and([$grain[0], $grain[1]])->toBe([128, 128])
        ->and(filesize($output.'/'.SiteImages::GRAIN_IMAGE))->toBeLessThan(6 * 1024)
        ->and(File::exists("{$output}/images/cinematic/hero-home-mobile-864.webp"))->toBeTrue()
        ->and(File::exists("{$output}/images/cinematic/hero-home-mobile-640.jpg"))->toBeFalse();

    File::deleteDirectory($output);
});

test('variant widths never upscale and rtl pages swap in the mirrored stills', function () {
    expect(SiteImages::widths('hero-home'))->toBe([640, 1024, 1440, 2048])
        ->and(SiteImages::widths('hero-home-mobile'))->toBe([640, 864])
        ->and(SiteImages::widths('section-services'))->toBe([640, 1024, 1440, 1920])
        ->and(SiteImages::widths('about-glass-stack'))->toBe([480, 640, 960, 1200])
        ->and(SiteImages::localized('hero-home', 'ar'))->toBe('hero-home-rtl')
        ->and(SiteImages::localized('hero-home', 'en'))->toBe('hero-home')
        ->and(SiteImages::localized('band-cta', 'ar'))->toBe('band-cta')
        ->and(SiteImages::focal('section-services'))->toBe('70% 50%')
        ->and(SiteImages::focal('section-services-rtl'))->toBe('30% 50%');
});

test('fallback covers follow the category, not the id', function () {
    $health = Industry::factory()->withTranslation('en', ['name' => 'Healthcare', 'slug' => 'healthcare'])->create();
    $clinic = PortfolioProject::factory()->withTranslation('en', ['title' => 'Clinic app'])->create(['industry_id' => $health->id]);
    $shop = PortfolioProject::factory()->withTranslation('en', ['title' => 'Storefront'])->create(['type' => ProjectType::Ecommerce]);
    $fleet = PortfolioProject::factory()->withTranslation('en', ['title' => 'Delivery tracking app'])->create(['type' => ProjectType::Mobile]);
    $other = PortfolioProject::factory()->withTranslation('en', ['title' => 'Realty listings'])->create(['type' => ProjectType::Web]);

    $load = fn (PortfolioProject $project): PortfolioProject => $project->fresh(['translations', 'industry.translations']);

    expect(SiteImages::projectCover($load($clinic)))->toBe('project-health')
        ->and(SiteImages::projectCover($load($shop)))->toBe('project-ecommerce')
        ->and(SiteImages::projectCover($load($fleet)))->toBe('project-logistics')
        ->and(SiteImages::projectCover($load($other)))->toBe('project-fintech');

    $design = PostCategory::query()->create(['sort_order' => 1]);
    $design->translations()->create(['locale' => 'en', 'name' => 'Design', 'slug' => 'design']);
    $post = Post::factory()->create(['post_category_id' => $design->id]);
    $uncategorised = Post::factory()->create(['post_category_id' => null]);

    expect(SiteImages::articleCover($post->fresh('category.translations')))->toBe('blog-design')
        ->and(SiteImages::articleCover($uncategorised->fresh('category.translations')))->toBe('blog-strategy');
});

test('the home hero preloads the still for each viewport and locale with localized alt text', function (string $locale, string $still, string $alt) {
    $response = $this->get("/{$locale}")->assertSuccessful();

    $response->assertSee('class="dark" data-theme="cinematic"', false)
        ->assertSee('text-fg" data-site>', false)
        ->assertSee('data-site-header', false)
        ->assertSee('<link rel="preload" as="image" type="image/avif" fetchpriority="high" media="'.SiteImages::HERO_MOBILE_MEDIA.'"', false)
        ->assertSee('imagesrcset="'.asset('images/cinematic/hero-home-mobile-640.avif').' 640w', false)
        ->assertSee('imagesrcset="'.asset("images/cinematic/{$still}-640.avif").' 640w', false)
        ->assertSee('<source media="'.SiteImages::HERO_MOBILE_MEDIA.'" type="image/avif"', false)
        ->assertSee('<source type="image/avif" srcset="'.asset("images/cinematic/{$still}-640.avif").' 640w', false)
        ->assertSee('alt="'.$alt.'" decoding="sync" loading="eager"', false)
        ->assertSee('fetchpriority="high"', false)
        ->assertSee('width="2048" height="880"', false)
        ->assertDontSee('images/v2/', false)
        ->assertDontSee('Revenue collected')
        ->assertSee('<meta property="og:image" content="'.asset('images/cinematic/og-default.jpg').'">', false);
})->with([
    'english' => ['en', 'hero-home', 'A glowing glass crystal monolith rises from a mirror-black floor in violet fog.'],
    'arabic' => ['ar', 'hero-home-rtl', 'منحوتة كريستالية زجاجية متوهجة ترتفع فوق أرضية سوداء عاكسة وسط ضباب بنفسجي.'],
]);

test('project cards without an uploaded cover use the cinematic poster for their industry', function () {
    $industry = Industry::factory()->withTranslation('en', ['name' => 'Education', 'slug' => 'education'])->create();
    PortfolioProject::factory()->withTranslation('en', ['title' => 'Grid Project'])->create(['industry_id' => $industry->id]);

    $this->get('/en/portfolio')
        ->assertSuccessful()
        ->assertSee(asset('images/cinematic/project-education-640.avif'), false)
        ->assertSee('loading="lazy"', false)
        ->assertSee('data-reveal-stagger', false);
});

test('the 404 page keeps its artwork and its search field has no contact form label or helper', function () {
    $this->get('/en/this-page-does-not-exist')
        ->assertNotFound()
        ->assertSee('data-site', false)
        ->assertSee('data-theme="cinematic"', false)
        ->assertSee(asset('images/v2/not-found-lost-cube-480.avif'), false)
        ->assertSee('aria-label="Search the site"', false)
        ->assertDontSee('Email address')
        ->assertDontSee('We reply within one business day');
});

test('inner page heroes show the image accent unless disabled', function () {
    $this->get('/en/services')->assertSuccessful()->assertSee(asset('images/v2/about-glass-stack-480.avif'), false);

    $this->get('/en/search')->assertSuccessful()->assertDontSee('about-glass-stack', false);
});

test('the admin keeps its own look outside the public cinematic scope', function () {
    $this->get(route('login'))->assertSuccessful()->assertDontSee('data-site', false)->assertDontSee('data-theme="cinematic"', false);
});
