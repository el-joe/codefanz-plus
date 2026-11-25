<?php

use App\Enums\MediaStatus;
use App\Enums\Role;
use App\Models\Media;
use App\Models\Mediable;
use App\Models\PortfolioProject;
use App\Models\Product;
use App\Models\Service;
use App\Models\User;

/**
 * A ready library image with one WebP variant, so pages render it in a <picture>.
 */
function localeMediaImage(array $attributes = []): Media
{
    $media = Media::factory()->create($attributes);
    $media->variants()->create(['format' => 'webp', 'width' => 640, 'height' => 360, 'disk' => 'public', 'path' => "media/{$media->uuid}/640.webp", 'size' => 1000]);

    return $media;
}

function localeMediaProject(): PortfolioProject
{
    return PortfolioProject::factory()
        ->withTranslation('en', ['title' => 'Atlas Store', 'slug' => 'atlas-store'])
        ->withTranslation('ar', ['title' => 'متجر أطلس', 'slug' => 'متجر-أطلس'])
        ->create();
}

/**
 * @return array<string, mixed>
 */
function localeMediaProjectPayload(array $overrides = []): array
{
    return array_replace([
        'type' => 'web',
        'visibility' => 'public',
        'sort_order' => 0,
        'translations' => [
            'en' => ['title' => 'Atlas Store', 'slug' => 'atlas-store'],
            'ar' => ['title' => 'متجر أطلس', 'slug' => 'متجر-أطلس'],
        ],
    ], $overrides);
}

test('a project page shows the arabic cover and gallery in arabic and the default images in english', function () {
    [$cover, $arCover, $shotOne, $shotTwo, $arShot] = collect(range(1, 5))->map(fn () => localeMediaImage())->all();
    $project = localeMediaProject();
    $project->syncMediaCollection('cover', [$cover->id]);
    $project->syncMediaCollection('gallery', [$shotOne->id, $shotTwo->id]);
    $project->syncMediaCollection('cover', [$arCover->id], 'ar');
    $project->syncMediaCollection('gallery', [$arShot->id], 'ar');

    $this->get('/en/portfolio/atlas-store')
        ->assertSuccessful()
        ->assertSee("media/{$cover->uuid}/640.webp", false)
        ->assertSee("media/{$shotOne->uuid}/640.webp", false)
        ->assertSee("media/{$shotTwo->uuid}/640.webp", false)
        ->assertDontSee($arCover->uuid)
        ->assertDontSee($arShot->uuid);

    $this->get('/ar/portfolio/'.rawurlencode('متجر-أطلس'))
        ->assertSuccessful()
        ->assertSee('<meta property="og:image" content="'.url("storage/media/{$arCover->uuid}/640.webp").'"', false)
        ->assertSee("media/{$arShot->uuid}/640.webp", false)
        ->assertDontSee($cover->uuid)
        ->assertDontSee($shotOne->uuid);
});

test('arabic pages fall back to the default images when no arabic version is set', function () {
    $cover = localeMediaImage();
    $shot = localeMediaImage();
    $project = localeMediaProject();
    $project->syncMediaCollection('cover', [$cover->id]);
    $project->syncMediaCollection('gallery', [$shot->id]);

    $this->get('/ar/portfolio/'.rawurlencode('متجر-أطلس'))
        ->assertSuccessful()
        ->assertSee("media/{$cover->uuid}/640.webp", false)
        ->assertSee("media/{$shot->uuid}/640.webp", false);

    $this->get('/ar/portfolio')->assertSuccessful()->assertSee("media/{$cover->uuid}/640.webp", false);
});

test('portfolio cards use the arabic cover on the arabic index', function () {
    $cover = localeMediaImage();
    $arCover = localeMediaImage();
    $project = localeMediaProject();
    $project->syncMediaCollection('cover', [$cover->id]);
    $project->syncMediaCollection('cover', [$arCover->id], 'ar');

    $this->get('/ar/portfolio')->assertSuccessful()->assertSee("media/{$arCover->uuid}/640.webp", false)->assertDontSee($cover->uuid);
    $this->get('/en/portfolio')->assertSuccessful()->assertSee("media/{$cover->uuid}/640.webp", false)->assertDontSee($arCover->uuid);
});

test('an editor saves arabic versions of the cover and gallery and can clear them', function () {
    $editor = User::factory()->role(Role::ContentManager)->withConfirmedTwoFactor()->create();
    [$cover, $arCover, $shot, $arShotOne, $arShotTwo] = Media::factory()->count(5)->create()->all();

    $this->actingAs($editor)->post(route('admin.portfolio.store'), localeMediaProjectPayload([
        'cover_media_id' => $cover->id,
        'gallery_media_ids' => [$shot->id],
        'localized_cover_media_id' => ['ar' => $arCover->id],
        'localized_gallery_media_ids' => ['ar' => [$arShotTwo->id, '', $arShotOne->id]],
    ]))->assertSessionHasNoErrors();

    $project = PortfolioProject::query()->with(['cover', 'gallery', 'localeMedia'])->sole();

    expect($project->cover->pluck('id')->all())->toBe([$cover->id])
        ->and($project->gallery->pluck('id')->all())->toBe([$shot->id])
        ->and($project->localeMediaIds('cover'))->toBe(['ar' => [$arCover->id]])
        ->and($project->localeMediaIds('gallery'))->toBe(['ar' => [$arShotTwo->id, $arShotOne->id]]);

    $this->actingAs($editor)->get(route('admin.portfolio.edit', $project))
        ->assertSuccessful()
        ->assertSee('name="localized_cover_media_id[ar]"', false)
        ->assertSee('name="localized_gallery_media_ids[ar][]"', false)
        ->assertSee('<option value="'.$arCover->id.'" selected', false);

    $this->actingAs($editor)->put(route('admin.portfolio.update', $project), localeMediaProjectPayload([
        'lock_version' => $project->lock_version,
        'cover_media_id' => $cover->id,
        'gallery_media_ids' => [$shot->id],
        'localized_cover_media_id' => ['ar' => ''],
        'localized_gallery_media_ids' => ['ar' => ['']],
    ]))->assertSessionHasNoErrors();

    expect(Mediable::query()->whereNotNull('locale')->count())->toBe(0)
        ->and(Mediable::query()->whereNull('locale')->count())->toBe(2);
});

test('arabic image fields are validated', function (array $input, string $field) {
    $editor = User::factory()->role(Role::ContentManager)->withConfirmedTwoFactor()->create();
    $processing = Media::factory()->create(['status' => MediaStatus::Processing]);
    array_walk_recursive($input, function (&$value) use ($processing): void {
        $value = $value === 'processing' ? $processing->id : $value;
    });

    $this->actingAs($editor)->post(route('admin.portfolio.store'), localeMediaProjectPayload($input))->assertSessionHasErrors($field);
})->with([
    'unknown language' => [['localized_cover_media_id' => ['fr' => 1]], 'localized_cover_media_id'],
    'image still processing' => [['localized_cover_media_id' => ['ar' => 'processing']], 'localized_cover_media_id.ar'],
    'missing gallery image' => [['localized_gallery_media_ids' => ['ar' => [999999]]], 'localized_gallery_media_ids.ar.0'],
]);

test('a service shows its arabic cover only on the arabic page', function () {
    $editor = User::factory()->role(Role::ContentManager)->withConfirmedTwoFactor()->create();
    $service = Service::factory()
        ->withTranslation('en', ['title' => 'Web Development', 'slug' => 'web-development'])
        ->withTranslation('ar', ['title' => 'تطوير المواقع', 'slug' => 'تطوير-المواقع'])
        ->create();
    $cover = localeMediaImage();
    $arCover = localeMediaImage();

    $this->actingAs($editor)->put(route('admin.services.update', $service), [
        'tier' => 'core',
        'sort_order' => 0,
        'lock_version' => $service->lock_version,
        'cover_media_id' => $cover->id,
        'localized_cover_media_id' => ['ar' => $arCover->id],
        'translations' => [
            'en' => ['title' => 'Web Development', 'slug' => 'web-development'],
            'ar' => ['title' => 'تطوير المواقع', 'slug' => 'تطوير-المواقع'],
        ],
    ])->assertSessionHasNoErrors();

    $this->get('/en/services/web-development')->assertSuccessful()->assertSee($cover->uuid)->assertDontSee($arCover->uuid);
    $this->get('/ar/services/'.rawurlencode('تطوير-المواقع'))->assertSuccessful()->assertSee($arCover->uuid)->assertDontSee($cover->uuid);
});

test('product screenshots fall back to the default set without an arabic one', function () {
    $product = Product::factory()
        ->withTranslation('en', ['title' => 'Atlas ERP', 'slug' => 'atlas-erp'])
        ->withTranslation('ar', ['title' => 'أطلس', 'slug' => 'أطلس'])
        ->create();
    $shot = localeMediaImage();
    $product->syncMediaCollection('screenshots', [$shot->id]);

    $this->get('/ar/products/'.rawurlencode('أطلس'))->assertSuccessful()->assertSee($shot->uuid);

    $arShot = localeMediaImage();
    $product->syncMediaCollection('screenshots', [$arShot->id], 'ar');

    $this->get('/ar/products/'.rawurlencode('أطلس'))->assertSuccessful()->assertSee($arShot->uuid)->assertDontSee($shot->uuid);
    $this->get('/en/products/atlas-erp')->assertSuccessful()->assertSee($shot->uuid)->assertDontSee($arShot->uuid);
});

test('media captions are edited per language and shown under the project gallery', function () {
    $manager = User::factory()->role(Role::ContentManager)->withConfirmedTwoFactor()->create();
    $first = localeMediaImage();
    $second = localeMediaImage();

    $this->actingAs($manager)->patch(route('admin.media.update', $first), [
        'alt' => ['en' => 'Home page', 'ar' => 'الصفحة الرئيسية'],
        'caption' => ['en' => 'Real screenshot', 'ar' => 'لقطة شاشة حقيقية'],
    ])->assertSessionHasNoErrors();

    expect($first->refresh()->caption)->toEqual(['en' => 'Real screenshot', 'ar' => 'لقطة شاشة حقيقية']);

    $project = localeMediaProject();
    $project->syncMediaCollection('gallery', [$first->id, $second->id]);

    $this->get('/en/portfolio/atlas-store')->assertSee('data-gallery-caption', false)->assertSee('Real screenshot');
    $this->get('/ar/portfolio/'.rawurlencode('متجر-أطلس'))->assertSee('لقطة شاشة حقيقية');
});
