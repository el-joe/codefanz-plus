<?php

namespace Database\Seeders;

use App\Actions\Media\StoreUploadedMedia;
use App\Enums\MediaStatus;
use App\Enums\PostOrigin;
use App\Enums\PostStatus;
use App\Enums\Role;
use App\Jobs\OptimizeImage;
use App\Models\Media;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\Tag;
use App\Models\User;
use App\Services\Blog\PostRevisions;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * CodeFanz's real blog: fifty-one original articles in English and Arabic, each with a ComfyUI cover.
 *
 * Every article lives in database/seeders/content/blog/<english-slug>/: `en.md` and `ar.md` (GitHub-flavoured
 * Markdown, rendered to HTML here and then sanitized by PostTranslation like any editor save), `meta.json` (titles,
 * excerpts, SEO fields, tags, cover alt text) and `cover.jpg`.
 *
 * Runs through SiteContentSeeder (once automatically from DatabaseSeeder on the first deploy) or explicitly, after a
 * super admin exists (they are the reviewer, and the author unless CompanyContentSeeder created the "CodeFanz Team"
 * byline account):
 *
 *     php artisan db:seed --class=BlogContentSeeder
 *
 * Covers go through the real media pipeline on the sync queue, so the AVIF/WebP variants exist when it finishes.
 * Re-running is safe: articles, categories and tags are matched by their English slug, identical files are
 * de-duplicated by checksum and attachments are re-synced. It also moves the DemoContentSeeder `sample-*` articles
 * back to draft (they are kept, not deleted).
 */
class BlogContentSeeder extends Seeder
{
    public const ASSET_DIRECTORY = 'seeders/content/blog';

    public const MEDIA_FOLDER = 'blog';

    /**
     * Publication date of the newest article; each older one is nine days earlier.
     */
    public const NEWEST_PUBLISHED_AT = '2026-11-18 09:00:00';

    /**
     * Publication date of the newest article in the December batch (see recentPosts()); each older one is a day earlier.
     */
    public const RECENT_PUBLISHED_AT = '2026-12-20 09:00:00';

    /**
     * Tags the articles use: key = English slug => [English name, Arabic name, Arabic slug].
     *
     * @var array<string, array{0: string, 1: string, 2: string}>
     */
    public const TAGS = [
        'laravel' => ['Laravel', 'Laravel', 'laravel'],
        'php' => ['PHP', 'PHP', 'php'],
        'api' => ['APIs', 'واجهات API', 'واجهات-api'],
        'performance' => ['Performance', 'الأداء', 'الأداء'],
        'seo' => ['SEO', 'السيو', 'السيو'],
        'flutter' => ['Flutter', 'Flutter', 'flutter'],
        'mobile' => ['Mobile apps', 'تطبيقات الجوال', 'تطبيقات-الجوال'],
        'ai' => ['AI', 'الذكاء الاصطناعي', 'الذكاء-الاصطناعي'],
        'llm' => ['LLMs', 'النماذج اللغوية الكبيرة', 'النماذج-اللغوية-الكبيرة'],
        'payments' => ['Payments', 'المدفوعات', 'المدفوعات'],
        'ecommerce' => ['E-commerce', 'التجارة الإلكترونية', 'التجارة-الإلكترونية'],
        'rtl' => ['RTL', 'دعم RTL', 'دعم-rtl'],
        'arabic' => ['Arabic content', 'المحتوى العربي', 'المحتوى-العربي'],
        'ux' => ['UX design', 'تجربة المستخدم', 'تجربة-المستخدم'],
        'accessibility' => ['Accessibility', 'سهولة الوصول', 'سهولة-الوصول'],
        'saas' => ['SaaS', 'منتجات SaaS', 'منتجات-saas'],
        'project-management' => ['Project management', 'إدارة المشاريع', 'إدارة-المشاريع'],
        'security' => ['Security', 'الأمان', 'الأمان'],
        'architecture' => ['Software architecture', 'هندسة البرمجيات', 'هندسة-البرمجيات'],
        'checklist' => ['Checklists', 'قوائم التحقق', 'قوائم-التحقق'],
        'mena' => ['MENA market', 'أسواق المنطقة العربية', 'أسواق-المنطقة-العربية'],
        'nextjs' => ['Next.js', 'Next.js', 'nextjs'],
        'testing' => ['Testing', 'الاختبارات', 'الاختبارات'],
        'devops' => ['Deployment & DevOps', 'النشر والتشغيل', 'النشر-والتشغيل'],
    ];

    public function __construct(private StoreUploadedMedia $storeMedia, private PostRevisions $revisions) {}

    /**
     * @param  list<array{0: string, 1: string, 2: string, 3?: bool}>|null  $posts  Overrides the article list (tests).
     */
    public function run(?string $directory = null, ?array $posts = null): void
    {
        $editor = User::role(Role::SuperAdmin->value)->orderBy('id')->first()
            ?? throw new RuntimeException('BlogContentSeeder needs a super admin to author the articles. Create one first.');

        // The public byline is the "CodeFanz Team" account when CompanyContentSeeder has created it.
        $author = User::query()->where('email', CompanyContentSeeder::TEAM_AUTHOR_EMAIL)->first() ?? $editor;
        $directory ??= database_path(self::ASSET_DIRECTORY);
        $categories = $this->categories();
        $tags = $this->tags();
        $newest = CarbonImmutable::parse(self::NEWEST_PUBLISHED_AT);

        $queue = config('queue.default');
        config(['queue.default' => 'sync']);

        try {
            // The December batch has its own dates, so adding it does not move the older articles' publication dates.
            if ($posts === null) {
                $recent = CarbonImmutable::parse(self::RECENT_PUBLISHED_AT);

                foreach (self::recentPosts() as $position => $post) {
                    $this->seedPost($directory, $post, $recent->subDays($position), $editor, $author, $categories, $tags);
                    $this->command?->info("Blog: {$post[0]}");
                }
            }

            foreach ($posts ?? self::posts() as $position => $post) {
                $this->seedPost($directory, $post, $newest->subDays(9 * $position), $editor, $author, $categories, $tags);
                $this->command?->info("Blog: {$post[0]}");
            }
        } finally {
            config(['queue.default' => $queue]);
        }

        $this->unpublishSamples();
    }

    /**
     * @param  array{0: string, 1: string, 2: string, 3?: bool}  $entry
     * @param  array<string, int>  $categories
     * @param  array<string, int>  $tags
     */
    private function seedPost(string $directory, array $entry, CarbonImmutable $publishedAt, User $editor, User $author, array $categories, array $tags): void
    {
        [$slug, $arabicSlug, $category] = $entry;
        $folder = "{$directory}/{$slug}";
        $meta = json_decode(File::get("{$folder}/meta.json"), true, flags: JSON_THROW_ON_ERROR);

        $post = Post::query()
            ->whereHas('translations', fn ($query) => $query->where('locale', 'en')->where('slug', $slug))
            ->first() ?? new Post(['created_by' => $editor->getKey()]);
        $isNew = ! $post->exists;

        $post->fill([
            'author_id' => $author->getKey(),
            'post_category_id' => $categories[$category],
            'status' => PostStatus::Published,
            'origin' => PostOrigin::Human,
            'is_featured' => $entry[3] ?? false,
            'is_single_language' => false,
            'scheduled_for' => null,
            'published_at' => $publishedAt,
            'updated_by' => $editor->getKey(),
        ]);
        $post->forceFill([
            'submitted_by' => $editor->getKey(),
            'submitted_at' => $publishedAt,
            'reviewed_by' => $editor->getKey(),
            'reviewed_at' => $publishedAt,
            'approved_at' => $publishedAt,
            'created_at' => $publishedAt,
            'updated_at' => $publishedAt,
        ]);
        // Seeded articles are not "updated" on every run: keep the timestamps at the publication date.
        $post->timestamps = false;
        $post->save();
        $post->timestamps = true;

        $post->syncTranslations([
            'en' => [...$meta['en'], 'slug' => $slug, 'body' => self::render("{$folder}/en.md")],
            'ar' => [...$meta['ar'], 'slug' => $arabicSlug, 'body' => self::render("{$folder}/ar.md")],
        ], Post::TRANSLATED_FIELDS, 'title');

        $post->tags()->sync(array_values(array_intersect_key($tags, array_flip($meta['tags']))));
        $post->syncMediaCollection('cover', [$this->storeCover($folder, $slug, $meta, $editor)->id]);

        $this->revisions->record($post->load('translations', 'tags'), $editor, $isNew ? 'created' : 'saved');
    }

    /**
     * Markdown body → HTML. Raw HTML is allowed only for the `<aside data-callout>` blocks the articles use; the
     * result is sanitized again by PostTranslation, which also builds the table of contents and reading time.
     */
    public static function render(string $path): string
    {
        return Str::markdown(File::get($path), ['html_input' => 'allow', 'allow_unsafe_links' => false]);
    }

    /**
     * Store the cover through the media pipeline (de-duplicated by checksum) and set its EN/AR alt text.
     *
     * @param  array<string, mixed>  $meta
     */
    private function storeCover(string $folder, string $slug, array $meta, User $editor): Media
    {
        $file = new UploadedFile("{$folder}/cover.jpg", "blog-{$slug}.jpg", 'image/jpeg', null, true);
        $media = $this->storeMedia->handle($file, $editor, self::MEDIA_FOLDER)->refresh();

        if ($media->status !== MediaStatus::Ready) {
            OptimizeImage::dispatchSync($media);
            $media->refresh();
        }

        $media->forceFill([
            'alt' => $meta['cover_alt'],
            'caption' => ['en' => 'Illustrative artwork.', 'ar' => 'عمل فني توضيحي.'],
            'folder' => self::MEDIA_FOLDER,
        ])->save();

        return $media;
    }

    /**
     * Blog categories, matched by English slug; names and descriptions are kept in sync with this list.
     *
     * @return array<string, int>
     */
    private function categories(): array
    {
        $catalog = [
            'web-development' => ['Web Development', 'تطوير الويب', 'تطوير-الويب', 'Laravel platforms, APIs, performance and technical SEO.', 'منصات Laravel وواجهات API والأداء والسيو التقني.'],
            'mobile-apps' => ['Mobile Apps', 'تطبيقات الجوال', 'تطبيقات-الجوال', 'Flutter apps for iOS and Android, from architecture to store release.', 'تطبيقات Flutter لنظامي iOS وAndroid، من البنية حتى النشر على المتاجر.'],
            'ai-integration' => ['AI Integration', 'الذكاء الاصطناعي', 'الذكاء-الاصطناعي', 'Scoping, building and evaluating AI features people can trust.', 'تحديد نطاق ميزات الذكاء الاصطناعي وبناؤها وتقييمها بطريقة يثق بها الناس.'],
            'ecommerce-payments' => ['E-commerce & Payments', 'التجارة الإلكترونية والمدفوعات', 'التجارة-الإلكترونية-والمدفوعات', 'Stores, marketplaces, checkout and payment gateways in the Middle East and North Africa.', 'المتاجر والأسواق الإلكترونية وصفحات الدفع وبوابات الدفع في الشرق الأوسط وشمال أفريقيا.'],
            'bilingual-ux' => ['Bilingual UX & Design', 'التصميم ثنائي اللغة', 'التصميم-ثنائي-اللغة', 'Arabic and English interfaces: RTL, typography, accessibility and content.', 'واجهات عربية وإنجليزية: الاتجاه من اليمين لليسار والخطوط وسهولة الوصول والمحتوى.'],
            'product-delivery' => ['Product & Delivery', 'المنتج وإدارة المشاريع', 'المنتج-وإدارة-المشاريع', 'Briefs, MVP scope, contracts, SaaS billing and handover.', 'موجز المشروع ونطاق النسخة الأولى والتعاقد وفوترة SaaS والتسليم.'],
        ];

        $ids = [];

        foreach (array_keys($catalog) as $position => $slug) {
            [$en, $ar, $arabicSlug, $enDescription, $arDescription] = $catalog[$slug];
            $category = $this->findBySlug(PostCategory::class, $slug) ?? new PostCategory;
            $category->fill(['sort_order' => $position])->save();
            $category->syncTranslations([
                'en' => ['name' => $en, 'slug' => $slug, 'description' => $enDescription],
                'ar' => ['name' => $ar, 'slug' => $arabicSlug, 'description' => $arDescription],
            ], PostCategory::TRANSLATED_FIELDS, 'name');
            $ids[$slug] = $category->id;
        }

        return $ids;
    }

    /**
     * Tags the articles use (key = English slug).
     *
     * @return array<string, int>
     */
    private function tags(): array
    {

        $ids = [];

        foreach (self::TAGS as $slug => [$en, $ar, $arabicSlug]) {
            $tag = $this->findBySlug(Tag::class, $slug) ?? Tag::query()->create();
            $tag->syncTranslations([
                'en' => ['name' => $en, 'slug' => $slug],
                'ar' => ['name' => $ar, 'slug' => $arabicSlug],
            ], Tag::TRANSLATED_FIELDS, 'name');
            $ids[$slug] = $tag->id;
        }

        return $ids;
    }

    /**
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $model
     * @return TModel|null
     */
    private function findBySlug(string $model, string $slug): ?Model
    {
        return $model::query()->whereHas('translations', fn ($query) => $query->where('locale', 'en')->where('slug', $slug))->first();
    }

    private function unpublishSamples(): void
    {
        Post::query()
            ->where('status', PostStatus::Published)
            ->whereHas('translations', fn ($query) => $query->where('locale', 'en')->where('slug', 'like', 'sample-%'))
            ->get()
            ->each(fn (Post $post) => $post->forceFill(['status' => PostStatus::Draft, 'is_featured' => false, 'approved_at' => null])->save());
    }

    /**
     * The December 2026 batch, newest first: [English slug, Arabic slug, category, featured].
     *
     * @return list<array{0: string, 1: string, 2: string, 3?: bool}>
     */
    public static function recentPosts(): array
    {
        return [
            ['paymob-integration-in-laravel', 'ربط-paymob-مع-لارافيل', 'ecommerce-payments', true],
            ['ai-agents-in-business-workflows', 'وكلاء-الذكاء-الاصطناعي-في-سير-العمل', 'ai-integration'],
            ['audit-trails-in-laravel', 'سجل-تدقيق-غير-قابل-للتعديل-في-لارافيل', 'web-development'],
            ['double-entry-ledger-for-marketplaces', 'دفتر-قيد-مزدوج-للأسواق-الإلكترونية', 'ecommerce-payments'],
            ['dates-numbers-currencies-in-arabic-ui', 'التواريخ-والأرقام-والعملات-في-الواجهات-العربية', 'bilingual-ux'],
            ['flutter-push-notifications', 'إشعارات-فلاتر-مع-firebase', 'mobile-apps'],
            ['requirements-for-clinic-software', 'متطلبات-برمجيات-العيادات', 'product-delivery'],
            ['predictable-llm-costs', 'التحكم-في-تكلفة-النماذج-اللغوية', 'ai-integration'],
            ['laravel-security-checklist', 'قائمة-تحقق-أمان-تطبيقات-لارافيل', 'web-development'],
            ['cash-on-delivery-without-losses', 'الدفع-عند-الاستلام-دون-خسائر', 'ecommerce-payments'],
            ['arabic-search-that-works', 'بحث-عربي-يجد-النتائج', 'bilingual-ux'],
            ['secure-sign-in-in-flutter', 'تسجيل-دخول-آمن-في-فلاتر', 'mobile-apps'],
            ['estimating-a-software-project', 'تقدير-مشروع-برمجي', 'product-delivery'],
            ['arabic-support-assistant', 'مساعد-دعم-عملاء-بالعربية', 'ai-integration'],
            ['nextjs-frontend-for-laravel-api', 'واجهة-nextjs-أمام-api-لارافيل', 'web-development'],
            ['preventing-overselling', 'منع-بيع-مخزون-غير-موجود', 'ecommerce-payments'],
            ['bilingual-notifications', 'إشعارات-ورسائل-ثنائية-اللغة', 'bilingual-ux'],
            ['fast-flutter-apps', 'تطبيقات-فلاتر-سريعة', 'mobile-apps'],
            ['after-launch-maintenance-plan', 'خطة-الصيانة-بعد-الإطلاق', 'product-delivery'],
            ['zero-downtime-laravel-deployments', 'نشر-لارافيل-دون-توقف', 'web-development'],
            ['what-to-test-in-laravel', 'ماذا-تختبر-في-تطبيق-لارافيل', 'web-development'],
        ];
    }

    /**
     * Articles, newest first: [English slug, Arabic slug, category, featured].
     *
     * @return list<array{0: string, 1: string, 2: string, 3?: bool}>
     */
    public static function posts(): array
    {
        return [
            ['scoping-ai-features', 'تحديد-نطاق-ميزات-الذكاء-الاصطناعي', 'ai-integration'],
            ['laravel-queues-in-production', 'طوابير-لارافيل-في-بيئة-الإنتاج', 'web-development'],
            ['choosing-a-payment-gateway-egypt-gulf', 'اختيار-بوابة-الدفع-في-مصر-والخليج', 'ecommerce-payments'],
            ['rtl-design-checklist', 'قائمة-تحقق-تصميم-الواجهات-من-اليمين-لليسار', 'bilingual-ux'],
            ['flutter-or-native', 'فلاتر-أم-التطوير-الأصلي', 'mobile-apps'],
            ['writing-a-software-project-brief', 'كتابة-موجز-مشروع-برمجي', 'product-delivery'],
            ['rag-for-arabic-and-english-content', 'الاسترجاع-المعزز-للمحتوى-العربي-والإنجليزي', 'ai-integration'],
            ['laravel-api-design-checklist', 'قائمة-تحقق-تصميم-واجهات-api-في-لارافيل', 'web-development'],
            ['payment-webhooks-in-laravel', 'معالجة-إشعارات-الدفع-في-لارافيل', 'ecommerce-payments'],
            ['arabic-typography-on-the-web', 'الخطوط-العربية-على-الويب', 'bilingual-ux'],
            ['flutter-state-management', 'إدارة-الحالة-في-فلاتر', 'mobile-apps'],
            ['scoping-a-saas-mvp', 'تحديد-نطاق-النسخة-الأولى-من-منتج-saas', 'product-delivery'],
            ['adding-llm-features-to-laravel-safely', 'إضافة-ميزات-النماذج-اللغوية-إلى-لارافيل-بأمان', 'ai-integration'],
            ['core-web-vitals-for-laravel-sites', 'مؤشرات-أداء-الويب-الأساسية-لمواقع-لارافيل', 'web-development'],
            ['designing-checkout-for-mena', 'تصميم-صفحة-الدفع-لأسواق-المنطقة-العربية', 'ecommerce-payments'],
            ['css-logical-properties-for-rtl', 'خصائص-css-المنطقية-لدعم-rtl', 'bilingual-ux'],
            ['building-rtl-apps-in-flutter', 'بناء-تطبيقات-عربية-في-فلاتر', 'mobile-apps'],
            ['fixed-price-vs-time-and-materials', 'السعر-الثابت-أم-الوقت-والمواد', 'product-delivery'],
            ['human-in-the-loop-ai-workflows', 'سير-عمل-الذكاء-الاصطناعي-بإشراف-بشري', 'ai-integration'],
            ['multi-tenancy-in-laravel', 'تعدد-المستأجرين-في-لارافيل', 'web-development'],
            ['multi-vendor-marketplace-architecture', 'بنية-الأسواق-الإلكترونية-متعددة-البائعين', 'ecommerce-payments'],
            ['bilingual-content-strategy', 'استراتيجية-المحتوى-ثنائي-اللغة', 'bilingual-ux'],
            ['app-store-release-checklist', 'قائمة-تحقق-نشر-التطبيقات-على-المتاجر', 'mobile-apps'],
            ['subscription-billing-for-saas', 'الفوترة-بالاشتراك-لمنتجات-saas', 'product-delivery'],
            ['evaluating-llm-output', 'تقييم-مخرجات-النماذج-اللغوية', 'ai-integration'],
            ['technical-seo-for-bilingual-websites', 'السيو-التقني-للمواقع-ثنائية-اللغة', 'web-development'],
            ['ecommerce-launch-checklist', 'قائمة-تحقق-إطلاق-المتجر-الإلكتروني', 'ecommerce-payments'],
            ['accessible-bilingual-forms', 'نماذج-إدخال-ثنائية-اللغة-سهلة-الوصول', 'bilingual-ux'],
            ['offline-first-flutter-apps', 'تطبيقات-فلاتر-تعمل-دون-اتصال', 'mobile-apps'],
            ['software-handover-checklist', 'قائمة-تحقق-تسليم-المشروع-البرمجي', 'product-delivery'],
        ];
    }
}
