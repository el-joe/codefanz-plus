<?php

use App\Enums\MediaStatus;
use App\Jobs\OptimizeImage;
use App\Models\Media;
use App\Models\PortfolioProject;
use App\Models\Post;
use App\Models\Service;
use App\Models\Testimonial;
use App\Models\User;
use App\Services\Seo\SitemapBuilder;
use App\Services\Settings;
use Illuminate\Support\Facades\Storage;

/**
 * SEO plan (docs/SEO_PLAN.md): structured data authorship and case studies, AVIF in rich-text bodies, image sitemaps,
 * the pagination / filter indexing policy, JPEG share cards and title/description limits.
 */

/**
 * JSON-LD blocks of a response keyed by @type.
 *
 * @return array<string, array<string, mixed>>
 */
function jsonLdByType(string $html): array
{
    preg_match_all('/<script type="application\/ld\+json">(.*?)<\/script>/s', $html, $matches);

    return collect($matches[1])->map(fn (string $json): array => json_decode($json, true, flags: JSON_THROW_ON_ERROR))->keyBy('@type')->all();
}

/**
 * Title, description, canonical, robots, hreflang and og:url of a page.
 *
 * @return array{title: string, description: ?string, canonical: ?string, robots: ?string, alternates: array<string, string>, og_url: ?string}
 */
function headTags(string $html): array
{
    $xpath = htmlXPath($html);
    $attribute = fn (string $query, string $name): ?string => $xpath->query($query)->item(0)?->getAttribute($name);
    $alternates = [];

    foreach ($xpath->query('//link[@rel="alternate"][@hreflang]') as $link) {
        $alternates[$link->getAttribute('hreflang')] = $link->getAttribute('href');
    }

    return [
        'title' => trim($xpath->query('//title')->item(0)?->textContent ?? ''),
        'description' => $attribute('//meta[@name="description"]', 'content'),
        'canonical' => $attribute('//link[@rel="canonical"]', 'href'),
        'robots' => $attribute('//meta[@name="robots"]', 'content'),
        'alternates' => $alternates,
        'og_url' => $attribute('//meta[@property="og:url"]', 'content'),
    ];
}

/**
 * A ready library image with AVIF + WebP variants (and optionally the JPEG share card).
 */
function libraryImage(bool $shareCard = false): Media
{
    $media = Media::factory()->create(['alt' => ['en' => 'Dashboard screenshot', 'ar' => 'لقطة لوحة التحكم']]);

    foreach (['avif', 'webp'] as $format) {
        foreach ([640 => 360, 1280 => 720] as $width => $height) {
            $media->variants()->create(['format' => $format, 'width' => $width, 'height' => $height, 'disk' => 'public', 'path' => "media/{$media->uuid}/{$width}.{$format}", 'size' => 1000]);
        }
    }

    if ($shareCard) {
        $media->variants()->create(['format' => 'jpg', 'width' => 1200, 'height' => 630, 'disk' => 'public', 'path' => "media/{$media->uuid}/share-1200.jpg", 'size' => 3000]);
    }

    return $media;
}

test('articles by the team byline credit the organization, articles by a person credit the person', function () {
    $team = User::factory()->create(['email' => User::TEAM_AUTHOR_EMAIL, 'is_active' => false, 'author_name' => ['en' => 'CodeFanz Team', 'ar' => 'فريق كود فانز']]);
    $person = User::factory()->create(['name' => 'Mona Adel', 'author_title' => ['en' => 'Designer']]);
    Post::factory()->withTranslation('en', ['title' => 'Team article', 'slug' => 'team-article'])->create(['author_id' => $team->id]);
    Post::factory()->withTranslation('en', ['title' => 'Personal article', 'slug' => 'personal-article'])->create(['author_id' => $person->id]);

    $teamSchema = jsonLdByType($this->get('/en/blog/team-article')->assertOk()->getContent())['BlogPosting'];
    $personSchema = jsonLdByType($this->get('/en/blog/personal-article')->assertOk()->getContent())['BlogPosting'];

    expect($teamSchema['author'])->toBe(['@type' => 'Organization', 'name' => 'CodeFanz Team', 'url' => url('/en')])
        ->and($teamSchema['publisher']['@id'])->toBe(url('/en').'#organization')
        ->and($personSchema['author'])->toBe(['@type' => 'Person', 'name' => 'Mona Adel', 'jobTitle' => 'Designer']);
});

test('a case study carries CreativeWork structured data created by the organization', function () {
    $project = PortfolioProject::factory()->withTranslation('en', ['title' => 'Clinic Booking', 'slug' => 'clinic-booking', 'summary' => 'Online booking for a clinic chain.'])->create();
    $media = libraryImage();
    $project->syncMediaCollection('cover', [$media->id]);

    $schemas = jsonLdByType($this->get('/en/portfolio/clinic-booking')->assertOk()->getContent());

    expect($schemas['CreativeWork'])->toMatchArray([
        'name' => 'Clinic Booking',
        'description' => 'Online booking for a clinic chain.',
        'url' => url('/en/portfolio/clinic-booking'),
        'image' => url("/storage/media/{$media->uuid}/1280.webp"),
        'inLanguage' => 'en',
        'genre' => $project->type->label(),
        'creator' => ['@id' => url('/en').'#organization'],
    ])->and($schemas)->toHaveKey('BreadcrumbList');
});

test('library images inside a rich-text body are delivered as AVIF pictures; other images load lazily', function () {
    $media = libraryImage();
    Post::factory()->withTranslation('en', [
        'title' => 'Images in the body',
        'slug' => 'images-in-the-body',
        'body' => '<p>Intro</p><img src="/storage/media/'.$media->uuid.'/1280.webp" alt="Our dashboard" data-media-id="'.$media->id.'"><p>More</p><img src="https://example.com/chart.png" alt="External chart">',
    ])->create();

    $this->get('/en/blog/images-in-the-body')
        ->assertOk()
        ->assertSee('<source type="image/avif" srcset="'.url("/storage/media/{$media->uuid}/640.avif").' 640w, '.url("/storage/media/{$media->uuid}/1280.avif").' 1280w"', false)
        ->assertSee('alt="Our dashboard"', false)
        ->assertSee('loading="lazy"', false)
        ->assertSee('<img decoding="async" loading="lazy" src="https://example.com/chart.png"', false)
        ->assertDontSee('<img src="/storage/media/'.$media->uuid, false);
});

test('Markdown bodies that link a media variant by URL also get the AVIF picture', function () {
    $media = libraryImage();
    Service::factory()->withTranslation('en', ['title' => 'Web Development', 'slug' => 'web', 'body' => "Intro\n\n![Delivery app](/storage/media/{$media->uuid}/640.webp)"])->create();

    $this->get('/en/services/web')
        ->assertOk()
        ->assertSee('<source type="image/avif" srcset="'.url("/storage/media/{$media->uuid}/640.avif"), false)
        ->assertSee('alt="Delivery app"', false);
});

test('content sitemaps list each page cover as an image entry', function () {
    $media = libraryImage();
    $service = Service::factory()->withTranslation('en', ['title' => 'Web Development', 'slug' => 'web'])->withTranslation('ar', ['title' => 'تطوير الويب', 'slug' => 'تطوير-الويب'])->create();
    $service->syncMediaCollection('cover', [$media->id]);
    SitemapBuilder::flush();

    $xml = $this->get('/sitemaps/services-en.xml')->assertOk()->getContent();
    $document = simplexml_load_string($xml);
    $document->registerXPathNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');
    $document->registerXPathNamespace('image', 'http://www.google.com/schemas/sitemap-image/1.1');

    expect((string) $document->xpath('//s:url/image:image/image:loc')[0])->toBe(url("/storage/media/{$media->uuid}/1280.webp"))
        ->and($this->get('/sitemaps/static-en.xml')->getContent())->not->toContain('<image:image>');
});

test('paginated listings are self-canonical numbered pages; filtered views are noindex; pages past the end are 404', function () {
    app(Settings::class)->set('seo', 'block_indexing', 'allow');
    Post::factory()->count(11)->withTranslation('en')->create();

    $page2 = headTags($this->get('/en/blog?page=2')->assertOk()->getContent());

    expect($page2['canonical'])->toBe(url('/en/blog').'?page=2')
        ->and($page2['og_url'])->toBe(url('/en/blog').'?page=2')
        ->and($page2['title'])->toContain('Page 2')
        ->and($page2['robots'])->toBeNull()
        ->and($page2['alternates'])->toBe([]);

    $filtered = headTags($this->get('/en/blog?q=anything')->assertOk()->getContent());

    expect($filtered['robots'])->toBe('noindex, follow')
        ->and($filtered['canonical'])->toBe(url('/en/blog'));

    expect(headTags($this->get('/en/blog?utm_source=newsletter')->getContent())['robots'])->toBeNull();

    $this->get('/en/blog?page=9')->assertNotFound();
    $this->get('/en/portfolio?page=5')->assertNotFound();
});

test('the share card JPEG is the OpenGraph and Twitter image when the cover has one', function () {
    $media = libraryImage(shareCard: true);
    $service = Service::factory()->withTranslation('en', ['title' => 'Web Development', 'slug' => 'web'])->create();
    $service->syncMediaCollection('cover', [$media->id]);

    $this->get('/en/services/web')
        ->assertOk()
        ->assertSee('<meta property="og:image" content="'.url("/storage/media/{$media->uuid}/share-1200.jpg").'">', false)
        ->assertSee('<meta property="og:image:width" content="1200">', false)
        ->assertSee('<meta property="og:image:height" content="630">', false)
        ->assertSee('<meta property="og:image:type" content="image/jpeg">', false)
        ->assertSee('<meta name="twitter:image" content="'.url("/storage/media/{$media->uuid}/share-1200.jpg").'">', false)
        ->assertSee('<meta name="twitter:title" content="Web Development">', false);
});

test('uploads get a 1200x630 JPEG share card, and the backfill command adds missing ones', function () {
    Storage::fake('local');
    Storage::fake('public');
    $image = new Imagick;
    $image->newImage(1600, 900, new ImagickPixel('#5a3df5'));
    $image->setImageFormat('jpeg');

    $uploaded = Media::factory()->create(['status' => MediaStatus::Processing]);
    Storage::disk('local')->put($uploaded->original_path, $image->getImagesBlob());
    (new OptimizeImage($uploaded))->handle();

    $card = $uploaded->fresh()->load('variants')->largestVariant('jpg');
    [$width, $height, $type] = getimagesizefromstring(Storage::disk('public')->get($card->path));

    expect([$width, $height, $type])->toBe([1200, 630, IMAGETYPE_JPEG]);

    $legacy = Media::factory()->create();
    Storage::disk('local')->put($legacy->original_path, $image->getImagesBlob());

    $this->artisan('media:share-cards')->assertSuccessful();

    expect($legacy->variants()->where('format', 'jpg')->count())->toBe(1)
        ->and($uploaded->variants()->where('format', 'jpg')->count())->toBe(1);
});

test('titles carry the brand once and descriptions are cut to 160 characters', function () {
    Service::factory()->withTranslation('en', [
        'title' => 'AI integration',
        'slug' => 'ai',
        'seo_title' => 'AI integration for business software | CodeFanz',
        'seo_description' => str_repeat('Practical AI features for Arabic and English products. ', 3),
    ])->create();

    $head = headTags($this->get('/en/services/ai')->assertOk()->getContent());

    expect($head['title'])->toBe('AI integration for business software | CodeFanz')
        ->and(mb_strlen((string) $head['description']))->toBeLessThanOrEqual(161)
        ->and($head['description'])->toEndWith('…');
});

test('an empty testimonials page is noindex and left out of the sitemap until a testimonial is published', function () {
    app(Settings::class)->set('seo', 'block_indexing', 'allow');
    SitemapBuilder::flush();

    expect(headTags($this->get('/en/testimonials')->assertOk()->getContent())['robots'])->toBe('noindex, follow')
        ->and($this->get('/sitemaps/static-en.xml')->getContent())->not->toContain(url('/en/testimonials'));

    Testimonial::factory()->withTranslation('en')->create();

    expect(headTags($this->get('/en/testimonials')->assertOk()->getContent())['robots'])->toBeNull()
        ->and($this->get('/sitemaps/static-en.xml')->getContent())->toContain('<loc>'.url('/en/testimonials').'</loc>');
});
