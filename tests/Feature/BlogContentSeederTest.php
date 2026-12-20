<?php

use App\Enums\PostStatus;
use App\Enums\Role;
use App\Models\Media;
use App\Models\Mediable;
use App\Models\Post;
use App\Models\PostTranslation;
use App\Models\User;
use Database\Seeders\BlogContentSeeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * A one-article content folder (Markdown bodies, meta.json and a tiny JPEG cover) in a temporary directory, so the
 * test never depends on the real seeder assets.
 */
function blogSeederFixture(): string
{
    $directory = storage_path('framework/testing/blog-seeder-'.uniqid());
    File::ensureDirectoryExists("{$directory}/caching-in-laravel");

    File::put("{$directory}/caching-in-laravel/meta.json", json_encode([
        'tags' => ['laravel', 'performance'],
        'cover_alt' => ['en' => 'Glass prism in indigo light', 'ar' => 'منشور زجاجي في ضوء نيلي'],
        'en' => ['title' => 'Caching in Laravel the Practical Way', 'excerpt' => 'A short excerpt.', 'seo_title' => 'Caching in Laravel', 'seo_description' => 'How to cache in Laravel.', 'focus_keyword' => 'caching'],
        'ar' => ['title' => 'التخزين المؤقت في Laravel عمليًا', 'excerpt' => 'مقتطف قصير.', 'seo_title' => 'التخزين المؤقت في Laravel', 'seo_description' => 'كيف تستخدم التخزين المؤقت.', 'focus_keyword' => 'التخزين المؤقت'],
    ], JSON_UNESCAPED_UNICODE));
    File::put("{$directory}/caching-in-laravel/en.md", "Caching intro with a [service link](/en/services/web-development).\n\n## Cache plain arrays\n\n```php\nCache::remember('key', 60, fn (): array => []);\n```\n\n<aside data-callout=\"tip\">\n\n**Tip:** keep it simple.\n\n</aside>\n\n### Tags\n\nText.\n");
    File::put("{$directory}/caching-in-laravel/ar.md", "مقدمة عن التخزين المؤقت.\n\n## خزّن المصفوفات البسيطة\n\nنص.\n");

    $image = imagecreatetruecolor(64, 36);
    imagejpeg($image, "{$directory}/caching-in-laravel/cover.jpg", 86);
    imagedestroy($image);

    return $directory;
}

test('the blog seeder publishes bilingual articles with a cover and is safe to re-run', function () {
    Storage::fake('local');
    Storage::fake('public');
    $admin = User::factory()->role(Role::SuperAdmin)->create();
    $sample = Post::factory()->create(['status' => PostStatus::Published, 'published_at' => now()->subDay()]);
    $sample->translations()->create(['locale' => 'en', 'title' => 'Sample article title here', 'slug' => 'sample-article']);
    $directory = blogSeederFixture();
    $posts = [['caching-in-laravel', 'التخزين-المؤقت-في-لارافيل', 'web-development', true]];

    app(BlogContentSeeder::class)->run($directory, $posts);
    app(BlogContentSeeder::class)->run($directory, $posts);

    $translation = PostTranslation::query()->where('slug', 'caching-in-laravel')->sole();
    $post = $translation->post;

    expect(PostTranslation::query()->where('slug', 'caching-in-laravel')->count())->toBe(1)
        ->and($post->status)->toBe(PostStatus::Published)
        ->and($post->is_featured)->toBeTrue()
        ->and($post->author_id)->toBe($admin->id)
        ->and($post->published_at->toDateTimeString())->toBe(BlogContentSeeder::NEWEST_PUBLISHED_AT)
        ->and($post->category->exactTranslation('en')->slug)->toBe('web-development')
        ->and($post->tags()->count())->toBe(2)
        ->and($translation->toc)->toEqual([
            ['level' => 2, 'id' => 'cache-plain-arrays', 'text' => 'Cache plain arrays'],
            ['level' => 3, 'id' => 'tags', 'text' => 'Tags'],
        ])
        ->and($translation->body)->toContain('<code class="language-php">')
        ->and($translation->body)->toContain('data-callout="tip"')
        ->and($post->exactTranslation('ar')->slug)->toBe('التخزين-المؤقت-في-لارافيل')
        ->and(Media::query()->count())->toBe(1)
        ->and(Mediable::query()->where('mediable_id', $post->id)->where('collection', 'cover')->count())->toBe(1)
        ->and(Media::query()->sole()->alt)->toEqual(['en' => 'Glass prism in indigo light', 'ar' => 'منشور زجاجي في ضوء نيلي'])
        ->and($post->revisions()->count())->toBe(1)
        ->and($sample->refresh()->status)->toBe(PostStatus::Draft);

    $this->get('/en/blog/caching-in-laravel')->assertSuccessful()->assertSee('Caching in Laravel the Practical Way');

    File::deleteDirectory($directory);
});

test('every listed article ships both bodies, valid metadata, a cover and known tags', function () {
    $entries = [...BlogContentSeeder::recentPosts(), ...BlogContentSeeder::posts()];
    $slugs = array_column($entries, 0);

    expect($slugs)->toBe(array_unique($slugs))
        ->and(array_column($entries, 1))->toBe(array_unique(array_column($entries, 1)));

    foreach ($entries as [$slug]) {
        $folder = database_path(BlogContentSeeder::ASSET_DIRECTORY."/{$slug}");

        foreach (['en.md', 'ar.md', 'meta.json', 'cover.jpg'] as $file) {
            expect(File::exists("{$folder}/{$file}"))->toBeTrue("{$slug}/{$file} is missing");
        }

        $meta = json_decode(File::get("{$folder}/meta.json"), true, flags: JSON_THROW_ON_ERROR);

        expect(array_diff($meta['tags'], array_keys(BlogContentSeeder::TAGS)))->toBe([], "{$slug} uses an unknown tag")
            ->and($meta['cover_alt']['en'])->not->toBeEmpty()
            ->and($meta['cover_alt']['ar'])->not->toBeEmpty();

        foreach (['en', 'ar'] as $locale) {
            foreach (['title', 'excerpt', 'seo_title', 'seo_description'] as $field) {
                expect($meta[$locale][$field] ?? '')->not->toBeEmpty("{$slug} {$locale}.{$field} is empty");
            }
        }
    }
});
