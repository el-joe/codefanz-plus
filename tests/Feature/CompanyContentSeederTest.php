<?php

use App\Enums\ContentStatus;
use App\Enums\PageStatus;
use App\Enums\PostStatus;
use App\Enums\Role;
use App\Models\Career;
use App\Models\Faq;
use App\Models\Industry;
use App\Models\Media;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Post;
use App\Models\Product;
use App\Models\Service;
use App\Models\ServiceTranslation;
use App\Models\Statistic;
use App\Models\Testimonial;
use App\Models\User;
use App\Services\Settings;
use Database\Seeders\BlogContentSeeder;
use Database\Seeders\CompanyContentSeeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * A minimal content folder (one service, one FAQ group, one career, one product, the three legal pages) in a
 * temporary directory, so the test never depends on the real seeder assets.
 */
function companySeederFixture(): string
{
    $directory = storage_path('framework/testing/company-seeder-'.uniqid());
    $json = fn (string $path, array $data) => File::put("{$directory}/{$path}", json_encode($data, JSON_UNESCAPED_UNICODE));
    $row = fn (string $en, string $ar, string $key, string $value): array => ['en' => [$key => $en, $value => "{$en} text."], 'ar' => [$key => $ar, $value => "{$ar} نص."]];

    foreach (['services/web-development', 'company', 'products', 'legal/privacy-policy', 'legal/terms', 'legal/cookie-policy'] as $folder) {
        File::ensureDirectoryExists("{$directory}/{$folder}");
    }

    $json('services/web-development/meta.json', [
        'ar_slug' => 'تطوير-المواقع', 'tier' => 'core', 'icon' => 'globe', 'featured' => true, 'technologies' => [],
        'cover_alt' => ['en' => 'Glass lattice in violet light', 'ar' => 'شبكة زجاجية في ضوء بنفسجي'],
        'en' => ['title' => 'Web Development', 'summary' => 'Custom Laravel platforms.', 'seo_title' => 'Web development', 'seo_description' => 'Laravel platforms.'],
        'ar' => ['title' => 'تطوير المواقع', 'summary' => 'منصات Laravel مخصّصة.', 'seo_title' => 'تطوير المواقع', 'seo_description' => 'منصات Laravel.'],
        'deliverables' => [$row('Admin dashboard', 'لوحة تحكم', 'title', 'description'), $row('Source code', 'الكود المصدري', 'title', 'description')],
        'faqs' => [$row('Do I own the code?', 'هل أملك الكود؟', 'question', 'answer')],
    ]);
    File::put("{$directory}/services/web-development/en.md", "Overview.\n\n## How we work\n\n1. **Discovery.** Scope.\n");
    File::put("{$directory}/services/web-development/ar.md", "نظرة عامة.\n");
    $image = imagecreatetruecolor(64, 36);
    imagejpeg($image, "{$directory}/services/web-development/cover.jpg", 86);
    imagedestroy($image);

    $json('company/sections.json', [
        'home' => ['hero' => ['en' => ['subheading' => 'We build bilingual software.', 'points' => ['You own the code']], 'ar' => ['subheading' => 'نبني برمجيات ثنائية اللغة.']]],
        'about' => ['about_story' => ['en' => ['subheading' => 'What we do.'], 'ar' => ['subheading' => 'ما نفعله.']]],
    ]);
    $json('company/faqs.json', [['name' => ['en' => 'Working with us', 'ar' => 'العمل معنا'], 'match' => [], 'questions' => [
        ['featured' => true, 'en' => ['question' => 'Who owns the code?', 'answer' => 'You do.'], 'ar' => ['question' => 'من يملك الكود؟', 'answer' => 'أنت.']],
    ]]]);
    $json('company/careers.json', [[
        'slug' => 'laravel-developer', 'ar_slug' => 'مطور-laravel', 'employment_type' => 'full_time',
        'en' => ['title' => 'Laravel Developer', 'department' => 'Engineering', 'summary' => 'Build platforms.', 'responsibilities' => ['Build'], 'requirements' => ['Laravel'], 'body' => 'Text.'],
        'ar' => ['title' => 'مطور Laravel', 'department' => 'الهندسة', 'summary' => 'بناء المنصات.', 'responsibilities' => ['البناء'], 'requirements' => ['Laravel'], 'body' => 'نص.'],
    ]]);
    $json('products/products.json', [[
        'slug' => 'store-builder', 'ar_slug' => 'منشئ-المتاجر', 'icon' => 'cart', 'status' => 'published', 'availability' => 'coming_soon',
        'pricing_models' => [], 'portfolio' => 'missing-folder', 'technologies' => [],
        'en' => ['name' => 'Store Builder', 'tagline' => 'Launch a store.', 'description' => 'Text.', 'features' => [['title' => 'Templates', 'description' => null]]],
        'ar' => ['name' => 'منشئ المتاجر', 'tagline' => 'أطلق متجرًا.', 'description' => 'نص.', 'features' => [['title' => 'القوالب', 'description' => null]]],
    ]]);

    foreach (['privacy-policy', 'terms', 'cookie-policy'] as $slug) {
        File::put("{$directory}/legal/{$slug}/en.md", "**Draft for legal review.**\n\n## Scope\n\nText.\n");
        File::put("{$directory}/legal/{$slug}/ar.md", "**مسودة للمراجعة القانونية.**\n\n## النطاق\n\nنص.\n");
    }

    return $directory;
}

test('the company content seeder publishes bilingual default content, unpublishes demo records and is safe to re-run', function () {
    Storage::fake('local');
    Storage::fake('public');
    User::factory()->role(Role::SuperAdmin)->create();
    $sampleQuote = Testimonial::factory()->featured()->create(['author_name' => 'Sample client A']);
    $sampleStatistic = Statistic::factory()->withTranslation('en', ['label' => 'Sample: projects delivered'])->create();
    $qaArticle = Post::factory()->create(['status' => PostStatus::Published, 'published_at' => now()->subDay()]);
    $qaArticle->translations()->create(['locale' => 'en', 'title' => 'QA E2E article abc', 'slug' => 'qa-e2e-article-abc']);
    $directory = companySeederFixture();

    app(CompanyContentSeeder::class)->run($directory, ['web-development']);
    $menuItems = MenuItem::query()->count();
    app(CompanyContentSeeder::class)->run($directory, ['web-development']);

    $service = ServiceTranslation::query()->where('slug', 'web-development')->sole()->service;
    $author = User::query()->where('email', CompanyContentSeeder::TEAM_AUTHOR_EMAIL)->sole();

    expect(Service::query()->count())->toBe(1)
        ->and($service->status)->toBe(ContentStatus::Published)
        ->and($service->exactTranslation('ar')->slug)->toBe('تطوير-المواقع')
        ->and($service->features()->count())->toBe(2)
        ->and($service->faqs()->count())->toBe(1)
        ->and($service->cover()->sole()->alt)->toEqual(['en' => 'Glass lattice in violet light', 'ar' => 'شبكة زجاجية في ضوء بنفسجي'])
        ->and(Media::query()->count())->toBe(1)
        ->and(MenuItem::query()->count())->toBe($menuItems)
        ->and(Faq::query()->published()->count())->toBe(1)
        ->and(Product::query()->published()->sole()->pricing_models)->toBeEmpty()
        ->and(Career::query()->sole()->status)->toBe(ContentStatus::Draft)
        ->and(Page::query()->where('template', 'legal')->pluck('status')->unique()->all())->toEqual([PageStatus::Published])
        ->and(Page::query()->count())->toBe(3)
        ->and($sampleQuote->refresh()->status)->toBe(ContentStatus::Draft)
        ->and($sampleStatistic->refresh()->status)->toBe(ContentStatus::Draft)
        ->and($qaArticle->refresh()->status)->toBe(PostStatus::Draft)
        // No published case studies or articles in this database, so every computed figure stays a draft.
        ->and(Statistic::query()->published()->count())->toBe(0)
        ->and($author->is_active)->toBeFalse()
        ->and($author->roles()->count())->toBe(0)
        ->and($author->authorName('ar'))->toBe('فريق كود فانز')
        ->and(app(Settings::class)->get('contact', 'email'))->toBe(config('codefanz.support_email'))
        ->and(app(Settings::class)->get('contact', 'whatsapp'))->toBe('+201558099183');

    $this->get('/en/services/web-development')->assertSuccessful()->assertSee('Web Development')->assertSee('Admin dashboard');
    $this->get('/ar/faq')->assertSuccessful()->assertSee('من يملك الكود؟');
    $this->post('/login', ['email' => CompanyContentSeeder::TEAM_AUTHOR_EMAIL, 'password' => 'anything'])->assertSessionHasErrors();

    File::deleteDirectory($directory);
});

test('the company content seeder keeps healthcare and education published, replacing the sample copy of both', function () {
    Storage::fake('local');
    Storage::fake('public');
    User::factory()->role(Role::SuperAdmin)->create();
    $directory = companySeederFixture();

    foreach (['healthcare', 'education'] as $slug) {
        Industry::factory()->withTranslation('en', ['name' => ucfirst($slug), 'slug' => $slug, 'summary' => 'Sample content'])->create(['status' => ContentStatus::Published]);
    }

    app(CompanyContentSeeder::class)->run($directory, ['web-development']);

    $industry = fn (string $slug): Industry => Industry::query()->whereHas('translations', fn ($query) => $query->where('slug', $slug))->firstOrFail();

    expect($industry('healthcare')->status)->toBe(ContentStatus::Published)
        ->and($industry('healthcare')->exactTranslation('en')->summary)->toBe('Clinic booking, patient apps and healthcare operations.')
        ->and($industry('education')->status)->toBe(ContentStatus::Published)
        ->and($industry('education')->exactTranslation('en')->summary)->toBe('Learning platforms and school management systems.');

    File::deleteDirectory($directory);
});

test('the blog seeder credits articles to the CodeFanz Team byline when it exists', function () {
    Storage::fake('local');
    Storage::fake('public');
    $admin = User::factory()->role(Role::SuperAdmin)->create();
    $team = User::factory()->create(['email' => CompanyContentSeeder::TEAM_AUTHOR_EMAIL, 'is_active' => false, 'author_name' => ['en' => 'CodeFanz Team', 'ar' => 'فريق كود فانز']]);
    $directory = storage_path('framework/testing/team-byline-'.uniqid());
    File::ensureDirectoryExists("{$directory}/caching-in-laravel");
    File::put("{$directory}/caching-in-laravel/meta.json", json_encode([
        'tags' => [], 'cover_alt' => ['en' => 'Glass prism', 'ar' => 'منشور زجاجي'],
        'en' => ['title' => 'Caching in Laravel', 'excerpt' => 'Excerpt.'], 'ar' => ['title' => 'التخزين المؤقت في Laravel', 'excerpt' => 'مقتطف.'],
    ], JSON_UNESCAPED_UNICODE));
    File::put("{$directory}/caching-in-laravel/en.md", "Text.\n");
    File::put("{$directory}/caching-in-laravel/ar.md", "نص.\n");
    $image = imagecreatetruecolor(64, 36);
    imagejpeg($image, "{$directory}/caching-in-laravel/cover.jpg", 86);
    imagedestroy($image);

    app(BlogContentSeeder::class)->run($directory, [['caching-in-laravel', 'التخزين-المؤقت-في-لارافيل', 'web-development']]);

    $post = Post::query()->sole();

    expect($post->author_id)->toBe($team->id)
        ->and($post->reviewed_by)->toBe($admin->id);

    $this->get('/ar/blog/التخزين-المؤقت-في-لارافيل')->assertSuccessful()->assertSee('فريق كود فانز');

    File::deleteDirectory($directory);
});
