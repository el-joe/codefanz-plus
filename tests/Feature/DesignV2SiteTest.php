<?php

use App\Enums\ProjectType;
use App\Models\Industry;
use App\Models\PortfolioProject;
use App\Models\Post;
use App\Models\PostCategory;
use App\Services\SiteImages;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;

/*
| Static site images (docs/DESIGN_CINEMATIC_SCREENS.md): committed AVIF/WebP variants, the public layout opts into the
| dark cinematic scope, `-rtl` / `-ltr` stills replace their originals by direction and items without uploads fall back
| to the cinematic still for their category.
*/

test('every generated site image variant is committed under public/images', function () {
    $missing = array_values(array_filter(SiteImages::expectedFiles(), fn (string $file): bool => ! File::exists(public_path($file))));

    expect($missing)->toBe([]);

    foreach (array_keys(SiteImages::definitions()) as $name) {
        expect(File::exists(SiteImages::sourcePath($name)))->toBeTrue();
    }
});

test('the site images ship avif and webp only while og stays jpeg, and the v2 set is gone', function () {
    $files = SiteImages::expectedFiles();
    $formats = collect($files)->map(fn (string $file): string => pathinfo($file, PATHINFO_EXTENSION))->countBy()->all();

    // One extra AVIF: the grain tile, whose PNG is the image-set() fallback.
    expect($formats)->toBe(['jpg' => 1, 'png' => 1, 'avif' => $formats['webp'] + 1, 'webp' => $formats['webp']])
        ->and($files)->toContain(SiteImages::GRAIN_AVIF)
        ->and(collect($files)->every(fn (string $file): bool => str_starts_with($file, 'images/cinematic/')))->toBeTrue()
        ->and(SiteImages::OG_IMAGE)->toEndWith('.jpg')
        ->and(SiteImages::fallback('hero-home'))->toBe(['width' => 1024, 'format' => 'webp'])
        ->and(File::exists(public_path('images/v2')))->toBeFalse()
        ->and(File::exists(resource_path('images/v2')))->toBeFalse();
});

test('the build command writes variants at their native aspect plus the og image and grain tile', function () {
    $output = storage_path('framework/testing/site-images-'.uniqid());

    $this->artisan('site-images:build', ['--output' => $output, '--only' => 'hero-home-mobile,project-realty'])->assertSuccessful();

    $mobile = getimagesize("{$output}/images/cinematic/hero-home-mobile-640.avif");
    $realty = getimagesize("{$output}/images/cinematic/project-realty-1536.avif");
    $og = getimagesize($output.'/'.SiteImages::OG_IMAGE);
    $grain = getimagesize($output.'/'.SiteImages::GRAIN_IMAGE);

    expect([$mobile[0], $mobile[1]])->toBe([640, SiteImages::heightFor('hero-home-mobile', 640)])
        ->and([$realty[0], $realty[1]])->toBe([1536, 960])
        ->and([$og[0], $og[1], $og['mime']])->toBe([1200, 630, 'image/jpeg'])
        ->and([$grain[0], $grain[1]])->toBe([128, 128])
        ->and(filesize($output.'/'.SiteImages::GRAIN_IMAGE))->toBeLessThan(6 * 1024)
        ->and(substr((string) File::get($output.'/'.SiteImages::GRAIN_AVIF), 4, 8))->toBe('ftypavif')
        ->and(filesize($output.'/'.SiteImages::GRAIN_AVIF))->toBeLessThan(8 * 1024)
        ->and(File::exists("{$output}/images/cinematic/hero-home-mobile-864.webp"))->toBeTrue()
        ->and(File::exists("{$output}/images/cinematic/hero-home-mobile-640.jpg"))->toBeFalse();

    File::deleteDirectory($output);
});

test('variant widths never upscale and rtl pages swap in the mirrored stills', function () {
    expect(SiteImages::widths('hero-home'))->toBe([640, 1024, 1440, 2048])
        ->and(SiteImages::widths('hero-home-mobile'))->toBe([640, 864])
        ->and(SiteImages::widths('section-services'))->toBe([640, 1024, 1440, 1920])
        ->and(SiteImages::localized('hero-home', 'ar'))->toBe('hero-home-rtl')
        ->and(SiteImages::localized('careers', 'en'))->toBe('careers-ltr')
        ->and(SiteImages::localized('careers', 'ar'))->toBe('careers')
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
    $realty = PortfolioProject::factory()->withTranslation('en', ['title' => 'Atlas Realty — property listings portal'])->create(['type' => ProjectType::Web]);
    $other = PortfolioProject::factory()->withTranslation('en', ['title' => 'Payments wallet'])->create(['type' => ProjectType::Web]);

    $load = fn (PortfolioProject $project): PortfolioProject => $project->fresh(['translations', 'industry.translations']);

    expect(SiteImages::projectCover($load($clinic)))->toBe('project-health')
        ->and(SiteImages::projectCover($load($shop)))->toBe('project-ecommerce')
        ->and(SiteImages::projectCover($load($fleet)))->toBe('project-logistics')
        ->and(SiteImages::projectCover($load($realty)))->toBe('project-realty')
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

test('the 404 page opens on the letterboxed error still and its search field has no contact form label or helper', function () {
    $this->get('/en/this-page-does-not-exist')
        ->assertNotFound()
        ->assertSee('data-site', false)
        ->assertSee('data-theme="cinematic"', false)
        ->assertSee('<source type="image/avif" srcset="'.asset('images/cinematic/error-404-640.avif'), false)
        ->assertSee('Error <span dir="ltr">404</span>', false)
        ->assertSee('aria-label="Search the site"', false)
        ->assertDontSee('Email address')
        ->assertDontSee('We reply within one business day');
});

test('the 500 page uses the error-500 still', function () {
    config(['app.debug' => false]);
    Route::get('/_test/cinematic-500', fn () => throw new RuntimeException('boom'));

    $this->get('/_test/cinematic-500')->assertInternalServerError()
        ->assertSee(asset('images/cinematic/error-500-640.avif'), false)
        ->assertDontSee('images/v2/', false);
});

test('inner page heroes open on their cinematic still, mirrored by direction, or on the title card', function (string $path, ?string $still) {
    $response = $this->get($path)->assertSuccessful()
        ->assertSee('data-page-hero', false)
        ->assertDontSee('images/v2/', false);

    if ($still) {
        $response->assertSee('<source type="image/avif" srcset="'.asset("images/cinematic/{$still}-640.avif"), false)
            ->assertSee('fetchpriority="high"', false);
    } else {
        $response->assertDontSee('fetchpriority="high"', false);
    }
})->with([
    'services' => ['/en/services', 'section-services'],
    'services ar' => ['/ar/services', 'section-services-rtl'],
    'technologies' => ['/en/technologies', 'section-technologies'],
    'about' => ['/en/about', 'about-story'],
    'contact ar' => ['/ar/contact', 'contact-rtl'],
    'careers en (pre-mirrored)' => ['/en/careers', 'careers-ltr'],
    'careers ar (original)' => ['/ar/careers', 'careers'],
    'portfolio (title card)' => ['/en/portfolio', null],
    'search (title card)' => ['/en/search', null],
]);

test('the admin keeps its own look outside the public cinematic scope', function () {
    $this->get(route('login'))->assertSuccessful()->assertDontSee('data-site', false)->assertDontSee('data-theme="cinematic"', false);
});
