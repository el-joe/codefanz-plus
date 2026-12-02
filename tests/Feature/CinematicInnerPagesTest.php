<?php

use App\Models\Media;
use App\Models\PortfolioProject;
use App\Models\Service;

/*
| Cinematic inner pages (docs/DESIGN_CINEMATIC_SCREENS.md §4.8–§4.10): the page hero holds the assistant launcher
| hand-off target, the project detail opens on its key art with a film strip of real screenshots only, and public
| forms keep their accessible error wiring on the dark field styles.
*/

test('page heroes mark their action row so the launcher can step aside on mobile, and the launcher works without javascript', function () {
    $service = Service::factory()->withTranslation('en', ['title' => 'Web Development', 'slug' => 'web-development'])->create();

    $this->get('/en/services/web-development')
        ->assertSuccessful()
        ->assertSee('data-page-hero', false)
        ->assertSee('data-hero-actions', false)
        ->assertSee('data-assistant-launcher', false)
        ->assertDontSee('data-launcher-away', false)
        ->assertDontSee('inert', false);

    $this->get('/en')->assertSuccessful()->assertSee('data-hero-actions', false);
});

test('the project detail opens on its industry still and shows no gallery placeholders without screenshots', function () {
    PortfolioProject::factory()->withTranslation('en', ['title' => 'Atlas Realty — property listings portal', 'slug' => 'atlas-realty'])->create(['type' => 'web']);

    $this->get('/en/portfolio/atlas-realty')
        ->assertSuccessful()
        ->assertSee('lg:min-h-[50rem]', false)
        ->assertSee('<source type="image/avif" srcset="'.asset('images/cinematic/project-realty-640.avif'), false)
        ->assertSee('seam-fade-cine', false)
        ->assertDontSee('data-gallery', false);
});

test('a project with screenshots gets the film strip with the first frame current', function () {
    [$first, $second] = Media::factory()->count(2)->create()->each(
        fn (Media $media) => $media->variants()->create(['format' => 'webp', 'width' => 640, 'height' => 400, 'disk' => 'public', 'path' => "media/{$media->uuid}/640.webp", 'size' => 1000])
    )->all();
    $project = PortfolioProject::factory()->withTranslation('en', ['title' => 'ClinicFlow', 'slug' => 'clinicflow'])->create();
    $project->syncMediaCollection('gallery', [$first->id, $second->id]);

    $response = $this->get('/en/portfolio/clinicflow')
        ->assertSuccessful()
        ->assertSee('data-gallery', false)
        ->assertSee('data-gallery-main', false)
        ->assertSee('Show image 2 of 2');

    expect(substr_count($response->getContent(), 'data-gallery-thumb'))->toBe(2)
        ->and(substr_count($response->getContent(), 'aria-current="true"'))->toBe(1);
});

test('contact form errors keep aria-invalid and the described-by helper on the dark fields', function () {
    $this->from('/en/contact')->post(route('contact.store', ['locale' => 'en']), [])->assertRedirect('/en/contact');

    $this->get('/en/contact')
        ->assertSuccessful()
        ->assertSee('aria-invalid="true"', false)
        ->assertSee('aria-describedby="name-help"', false)
        ->assertSee('<source type="image/avif" srcset="'.asset('images/cinematic/contact-640.avif'), false);
});
