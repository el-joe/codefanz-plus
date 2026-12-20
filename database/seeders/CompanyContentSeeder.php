<?php

namespace Database\Seeders;

use App\Actions\Media\StoreUploadedMedia;
use App\Enums\ContentStatus;
use App\Enums\EmploymentType;
use App\Enums\MediaStatus;
use App\Enums\MenuLinkType;
use App\Enums\MenuLocation;
use App\Enums\PageStatus;
use App\Enums\PostStatus;
use App\Enums\PricingModel;
use App\Enums\ProductAvailability;
use App\Enums\Role;
use App\Enums\ServiceTier;
use App\Jobs\OptimizeImage;
use App\Models\Career;
use App\Models\Faq;
use App\Models\FaqCategory;
use App\Models\Industry;
use App\Models\Media;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\PageSection;
use App\Models\PortfolioProject;
use App\Models\Post;
use App\Models\Product;
use App\Models\Service;
use App\Models\Statistic;
use App\Models\Technology;
use App\Models\Testimonial;
use App\Models\User;
use App\Services\MenuResolver;
use App\Services\Settings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * CodeFanz's default public content in English and Arabic: services (with ComfyUI covers), homepage, About and
 * Careers copy, FAQ, honest statistics, products, menus, contact email, draft careers and draft legal pages, and the
 * "CodeFanz Team" blog byline. Everything lands in the database and stays editable in the admin.
 *
 * Copy lives in database/seeders/content/: `services/<english-slug>/` (meta.json, en.md, ar.md, cover.jpg),
 * `company/*.json`, `products/products.json` (images reused from the portfolio assets) and `legal/<slug>/`.
 *
 * Runs through SiteContentSeeder (which also runs the portfolio and blog seeders and is called once by DatabaseSeeder
 * on the first deploy), after a super admin exists:
 *
 *     php artisan db:seed --class=SiteContentSeeder
 *
 * Re-running is safe: records are matched by English slug (or English name/label), images are de-duplicated by
 * checksum and attachments re-synced. Seeded copy overwrites the same records on every run. Leftover demo records
 * (DemoContentSeeder `sample-*` content, sample testimonials/FAQs/statistics, `qa-e2e-*` articles) are moved back
 * to draft, never deleted. Nothing here invents clients, people, prices or numbers.
 */
class CompanyContentSeeder extends Seeder
{
    public const ASSET_DIRECTORY = 'seeders/content';

    public const MEDIA_FOLDER = 'services';

    /**
     * The byline account for articles written by the team. It has no roles, is inactive (cannot sign in) and its
     * password is random and never stored anywhere.
     */
    public const TEAM_AUTHOR_EMAIL = User::TEAM_AUTHOR_EMAIL;

    private string $directory;

    private User $editor;

    public function __construct(private StoreUploadedMedia $storeMedia, private Settings $settings) {}

    /**
     * @param  list<string>|null  $services  Overrides the service list (tests).
     */
    public function run(?string $directory = null, ?array $services = null): void
    {
        $this->editor = User::role(Role::SuperAdmin->value)->orderBy('id')->first()
            ?? throw new RuntimeException('CompanyContentSeeder needs a super admin to attribute the uploads to. Create one first.');
        $this->directory = $directory ?? database_path(self::ASSET_DIRECTORY);

        $queue = config('queue.default');
        config(['queue.default' => 'sync']);

        try {
            $technologies = $this->technologies();
            $this->services($technologies, $services ?? self::serviceSlugs());
            $this->industries();
            $this->products($technologies);
            $this->sections();
            $this->faqs();
            $this->careers();
            $this->legalPages();
            $this->unpublishDemoContent();
            $this->teamAuthor();
            $this->contactSettings();
            $this->menus();
            $this->statistics();
        } finally {
            config(['queue.default' => $queue]);
        }
    }

    /**
     * Descriptions for every technology (the demo seeder left "Sample description." on some). Technologies that no
     * published project or service uses are hidden rather than claimed.
     *
     * @return array<string, int>
     */
    private function technologies(): array
    {
        $descriptions = [
            'php' => ['Server-side language behind every Laravel project we ship.', 'لغة الخادم التي تقوم عليها كل مشاريع Laravel التي نسلّمها.'],
            'javascript' => ['Lightweight, framework-free interactivity for server-rendered pages.', 'تفاعلية خفيفة للصفحات المعروضة من الخادم دون أطر عمل ثقيلة.'],
            'typescript' => ['Typed JavaScript for larger front-end codebases.', 'JavaScript بأنواع بيانات صارمة لمشاريع الواجهات الكبيرة.'],
            'laravel' => ['Our main framework for web platforms, APIs and admin dashboards.', 'إطار العمل الرئيسي لدينا لمنصات الويب وواجهات API ولوحات التحكم.'],
            'livewire' => ['Reactive Laravel interfaces without a separate front-end app.', 'واجهات تفاعلية في Laravel دون تطبيق واجهة منفصل.'],
            'nextjs' => ['React framework for fast, SEO-friendly customer websites.', 'إطار React لمواقع عملاء سريعة وملائمة لمحركات البحث.'],
            'flutter' => ['Cross-platform mobile apps for iOS and Android from one codebase.', 'تطبيقات جوال لنظامي iOS وAndroid من كود واحد.'],
            'mysql' => ['Relational database for transactional business data.', 'قاعدة بيانات علائقية لبيانات الأعمال والمعاملات.'],
            'redis' => ['In-memory store for caching, queues and realtime features.', 'مخزن بيانات في الذاكرة للتخزين المؤقت وقوائم المهام والميزات الفورية.'],
            'tailwindcss' => ['Utility-first CSS for consistent, right-to-left-ready interfaces.', 'تنسيقات CSS بنهج الأدوات لواجهات متسقة تدعم الاتجاه من اليمين لليسار.'],
            'react' => ['Component-based UI library used with Next.js.', 'مكتبة واجهات قائمة على المكوّنات نستخدمها مع Next.js.'],
            'alpinejs' => ['Small declarative behaviour layer for server-rendered dashboards.', 'طبقة سلوك صغيرة للوحات التحكم المعروضة من الخادم.'],
            'python' => ['General-purpose language for scripts, data processing and AI tooling.', 'لغة متعددة الاستخدامات للبرامج النصية ومعالجة البيانات وأدوات الذكاء الاصطناعي.'],
            'django' => ['Python web framework.', 'إطار عمل ويب مبني على Python.'],
        ];
        $hidden = ['python', 'django'];

        $ids = [];

        foreach (Technology::query()->with('translations')->get() as $technology) {
            $ids[$technology->key] = $technology->id;

            if (! isset($descriptions[$technology->key])) {
                continue;
            }

            [$en, $ar] = $descriptions[$technology->key];
            $name = $technology->exactTranslation('en')?->name ?? Str::headline($technology->key);

            $technology->syncTranslations([
                'en' => ['name' => $name, 'description' => $en],
                'ar' => ['name' => $technology->exactTranslation('ar')?->name ?? $name, 'description' => $ar],
            ], Technology::TRANSLATED_FIELDS, 'name');

            if (in_array($technology->key, $hidden, true)) {
                $technology->forceFill(['is_visible' => false])->save();
            }
        }

        return $ids;
    }

    /**
     * Services with full detail pages: body (overview, fit, process), deliverables, FAQ, stack and a cover.
     *
     * @param  array<string, int>  $technologies
     * @param  list<string>  $slugs
     */
    private function services(array $technologies, array $slugs): void
    {
        foreach ($slugs as $position => $slug) {
            $folder = "{$this->directory}/services/{$slug}";
            $meta = $this->json("{$folder}/meta.json");

            $service = $this->findBySlug(Service::class, $slug) ?? new Service(['created_by' => $this->editor->getKey()]);
            $service->fill([
                'parent_id' => null,
                'tier' => ServiceTier::from($meta['tier']),
                'icon' => $meta['icon'],
                'status' => ContentStatus::Published,
                'is_featured' => $meta['featured'],
                'sort_order' => $position,
                'updated_by' => $this->editor->getKey(),
            ]);
            $service->published_at ??= now();
            $service->save();

            $service->syncTranslations([
                'en' => [...$meta['en'], 'slug' => $slug, 'body' => File::get("{$folder}/en.md")],
                'ar' => [...$meta['ar'], 'slug' => $meta['ar_slug'], 'body' => File::get("{$folder}/ar.md")],
            ], Service::TRANSLATED_FIELDS, 'title');

            $this->syncRows($service->features(), $meta['deliverables'], ['title', 'description'], 'title');
            $this->syncRows($service->faqs(), $meta['faqs'], ['question', 'answer'], 'question');

            $service->technologies()->sync(array_values(array_intersect_key($technologies, array_flip($meta['technologies']))));
            $service->syncMediaCollection('cover', [$this->storeImage("{$folder}/cover.jpg", "service-{$slug}.jpg", $meta['cover_alt'], self::MEDIA_FOLDER, caption: ['en' => 'Illustrative artwork.', 'ar' => 'عمل فني توضيحي.'])->id]);

            $this->command?->info("Service: {$slug}");
        }
    }

    /**
     * Replace a service's child rows (deliverables or FAQ) with the seeded list, keeping existing row ids.
     *
     * @param  HasMany<covariant Model, covariant Model>  $relation
     * @param  list<array{en: array<string, string|null>, ar: array<string, string|null>}>  $rows
     * @param  list<string>  $fields
     */
    private function syncRows($relation, array $rows, array $fields, string $required): void
    {
        $existing = $relation->get()->values();

        foreach ($rows as $order => $row) {
            $model = $existing->get($order) ?? $relation->create(['sort_order' => $order]);
            $model->forceFill(['sort_order' => $order])->save();
            $model->syncTranslations(['en' => $row['en'], 'ar' => $row['ar']], $fields, $required);
        }

        $existing->slice(count($rows))->each->delete();
    }

    /**
     * Neutral copy for the two DemoContentSeeder industries. Both stay published: education has Daraja and healthcare
     * has Kanaf (see PortfolioContentSeeder).
     */
    private function industries(): void
    {
        $summaries = [
            'healthcare' => ['Clinic booking, patient apps and healthcare operations.', 'حجز العيادات وتطبيقات المرضى وعمليات الرعاية الصحية.'],
            'education' => ['Learning platforms and school management systems.', 'منصات التعلم وأنظمة إدارة المدارس.'],
        ];

        foreach ($summaries as $slug => [$en, $ar]) {
            $industry = $this->findBySlug(Industry::class, $slug);

            if ($industry === null) {
                continue;
            }

            $industry->translations()->where('locale', 'en')->update(['summary' => $en]);
            $industry->translations()->where('locale', 'ar')->update(['summary' => $ar]);
        }
    }

    /**
     * CodeFanz's own SaaS products. Only removed-project is published: the portfolio copy calls the store builder "our"
     * product. removed-project (its predecessor), Mohaaseb and HRM Plus stay drafts until the owner confirms them.
     * No prices or licensing models are stored (the licensing block would promise hosting terms nobody has set);
     * images are the portfolio mockups (same files, so the media is shared).
     *
     * @param  array<string, int>  $technologies
     */
    private function products(array $technologies): void
    {
        foreach ($this->json("{$this->directory}/products/products.json") as $position => $entry) {
            $product = $this->findBySlug(Product::class, $entry['slug']) ?? new Product(['created_by' => $this->editor->getKey()]);
            $isPublished = $entry['status'] === ContentStatus::Published->value;

            $product->fill([
                'icon' => $entry['icon'],
                'pricing_models' => array_map(fn (string $model): PricingModel => PricingModel::from($model), $entry['pricing_models']),
                'availability' => ProductAvailability::from($entry['availability']),
                'demo_enabled' => false,
                'docs_url' => null,
                'status' => ContentStatus::from($entry['status']),
                'sort_order' => $position,
                'updated_by' => $this->editor->getKey(),
            ]);
            $product->published_at = $isPublished ? ($product->published_at ?? now()) : null;
            $product->save();

            $product->syncTranslations([
                'en' => [...$entry['en'], 'slug' => $entry['slug']],
                'ar' => [...$entry['ar'], 'slug' => $entry['ar_slug']],
            ], Product::TRANSLATED_FIELDS, 'name');
            $product->technologies()->sync(array_values(array_intersect_key($technologies, array_flip($entry['technologies']))));

            $this->attachProductImages($product, $entry);
            $this->command?->info("Product: {$entry['slug']} ({$entry['status']})");
        }
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function attachProductImages(Product $product, array $entry): void
    {
        $folder = "{$this->directory}/portfolio/{$entry['portfolio']}";

        if (! File::isDirectory($folder)) {
            return;
        }

        $names = ['en' => $entry['en']['name'], 'ar' => $entry['ar']['name']];
        $upload = function (string $file) use ($folder, $entry, $names): ?int {
            if (! File::exists("{$folder}/{$file}")) {
                return null;
            }

            $isArabic = str_ends_with($file, '-ar.jpg');
            $suffix = $isArabic ? [' (Arabic interface)', ' (الواجهة العربية)'] : ['', ''];
            $alt = str_starts_with($file, 'cover')
                ? ['en' => "{$names['en']} on laptop, tablet and phone mockups{$suffix[0]}", 'ar' => "{$names['ar']} على حاسوب محمول وجهاز لوحي وهاتف{$suffix[1]}"]
                : ['en' => "{$names['en']} in a laptop mockup{$suffix[0]}", 'ar' => "{$names['ar']} على حاسوب محمول{$suffix[1]}"];

            return $this->storeImage("{$folder}/{$file}", "portfolio-{$entry['portfolio']}-{$file}", $alt, PortfolioContentSeeder::MEDIA_FOLDER, keepAlt: true, caption: ['en' => 'Screenshot of the running product in a device mockup.', 'ar' => 'لقطة شاشة من المنتج الفعلي داخل إطار جهاز.'])->id;
        };
        $screens = fn (string $suffix): array => collect(File::files($folder))
            ->map(fn ($file): string => $file->getFilename())
            ->filter(fn (string $file): bool => str_starts_with($file, 'desktop-') && str_ends_with($file, $suffix.'.jpg') && ($suffix !== '' || ! str_ends_with($file, '-ar.jpg')))
            ->sortBy(fn (string $file): string => (str_starts_with($file, 'desktop-home') ? '0' : '1').$file)
            ->map($upload)->filter()->values()->all();

        $product->syncMediaCollection('cover', array_filter([$upload('cover.jpg')]));
        $product->syncLocaleMediaCollections('cover', ['ar' => array_values(array_filter([$upload('cover-ar.jpg')]))]);
        $product->syncMediaCollection('screenshots', $screens(''));
        $product->syncLocaleMediaCollections('screenshots', ['ar' => $screens('-ar')]);
    }

    /**
     * Homepage, About and Careers copy (content/company/sections.json). Fields left out fall back to the built-in
     * wording, so the translated defaults keep working.
     */
    private function sections(): void
    {
        foreach ($this->json("{$this->directory}/company/sections.json") as $page => $types) {
            PageSection::ensureSections($page);

            foreach ($types as $type => $locales) {
                $section = PageSection::query()->where('page', $page)->where('type', $type)->first();

                if ($section === null) {
                    continue;
                }

                foreach ($locales as $locale => $values) {
                    $section->translations()->updateOrCreate(
                        ['locale' => $locale],
                        array_replace(array_fill_keys(PageSection::TRANSLATED_FIELDS, null), $values),
                    );
                }
            }
        }
    }

    /**
     * FAQ groups (content/company/faqs.json). Categories are matched by English name, questions by English text;
     * the demo "Sample:" questions go back to draft.
     */
    private function faqs(): void
    {
        foreach ($this->json("{$this->directory}/company/faqs.json") as $position => $group) {
            $names = [$group['name']['en'], ...$group['match']];
            $category = FaqCategory::query()->whereHas('translations', fn ($query) => $query->where('locale', 'en')->whereIn('name', $names))->orderBy('id')->first()
                ?? FaqCategory::create(['sort_order' => $position]);
            $category->forceFill(['sort_order' => $position])->save();
            $category->syncTranslations(['en' => ['name' => $group['name']['en']], 'ar' => ['name' => $group['name']['ar']]], FaqCategory::TRANSLATED_FIELDS, 'name');

            foreach ($group['questions'] as $order => $question) {
                $faq = Faq::query()->whereHas('translations', fn ($query) => $query->where('locale', 'en')->where('question', $question['en']['question']))->first()
                    ?? new Faq(['created_by' => $this->editor->getKey()]);
                $faq->fill([
                    'faq_category_id' => $category->id,
                    'status' => ContentStatus::Published,
                    'is_featured' => $question['featured'],
                    'sort_order' => $order,
                    'updated_by' => $this->editor->getKey(),
                ]);
                $faq->published_at ??= now();
                $faq->save();
                $faq->syncTranslations(['en' => $question['en'], 'ar' => $question['ar']], Faq::TRANSLATED_FIELDS, 'question');
            }
        }
    }

    /**
     * Realistic roles, saved as drafts: the owner decides when (and where) to open them.
     */
    private function careers(): void
    {
        foreach ($this->json("{$this->directory}/company/careers.json") as $position => $entry) {
            $career = $this->findBySlug(Career::class, $entry['slug']) ?? new Career(['created_by' => $this->editor->getKey()]);
            $career->fill([
                'employment_type' => EmploymentType::from($entry['employment_type']),
                'is_remote' => false,
                'status' => ContentStatus::Draft,
                'closes_at' => null,
                'published_at' => null,
                'sort_order' => $position,
                'updated_by' => $this->editor->getKey(),
            ])->save();

            $career->syncTranslations([
                'en' => [...$entry['en'], 'slug' => $entry['slug']],
                'ar' => [...$entry['ar'], 'slug' => $entry['ar_slug']],
            ], Career::TRANSLATED_FIELDS, 'title');
        }
    }

    /**
     * Privacy Policy, Terms and Cookie Policy, written from what the site actually does, published (the forms link to
     * the Privacy Policy). A legal review is still advised.
     */
    private function legalPages(): void
    {
        $pages = [
            'privacy-policy' => [['Privacy Policy', 'سياسة الخصوصية'], 'سياسة-الخصوصية'],
            'terms' => [['Terms & Conditions', 'الشروط والأحكام'], 'الشروط-والأحكام'],
            'cookie-policy' => [['Cookie Policy', 'سياسة ملفات تعريف الارتباط'], 'سياسة-ملفات-تعريف-الارتباط'],
        ];

        foreach ($pages as $slug => [$titles, $arSlug]) {
            $folder = "{$this->directory}/legal/{$slug}";
            $page = $this->findBySlug(Page::class, $slug) ?? Page::create(['template' => 'legal', 'status' => PageStatus::Draft, 'created_by' => $this->editor->getKey()]);

            if ($page->status !== PageStatus::Published) {
                $page->forceFill(['template' => 'legal', 'status' => PageStatus::Published, 'published_at' => now()])->save();
            }

            foreach (['en' => [$titles[0], $slug], 'ar' => [$titles[1], $arSlug]] as $locale => [$title, $localeSlug]) {
                $page->translations()->updateOrCreate(['locale' => $locale], [
                    'title' => $title,
                    'slug' => $localeSlug,
                    'body' => File::get("{$folder}/{$locale}.md"),
                ]);
            }
        }
    }

    /**
     * Demo and QA records that are still public go back to draft (kept, never deleted).
     */
    private function unpublishDemoContent(): void
    {
        $sampleSlug = fn ($query) => $query->where('locale', 'en')->where('slug', 'like', 'sample-%');

        Service::query()->whereHas('translations', $sampleSlug)->update(['status' => ContentStatus::Draft]);
        Product::query()->whereHas('translations', $sampleSlug)->update(['status' => ContentStatus::Draft]);
        Career::query()->whereHas('translations', $sampleSlug)->update(['status' => ContentStatus::Draft]);
        PortfolioProject::query()->whereHas('translations', $sampleSlug)->update(['status' => ContentStatus::Draft, 'is_featured' => false]);

        Post::query()
            ->where('status', PostStatus::Published)
            ->whereHas('translations', fn ($query) => $query->where('locale', 'en')->where(fn ($slug) => $slug->where('slug', 'like', 'sample-%')->orWhere('slug', 'like', 'qa-e2e-%')))
            ->get()
            ->each(fn (Post $post) => $post->forceFill(['status' => PostStatus::Draft, 'is_featured' => false, 'approved_at' => null])->save());

        // Testimonials: none are real yet, so every demo quote is unpublished and the section stays hidden.
        Testimonial::query()->where('author_name', 'like', 'Sample client%')->update(['status' => ContentStatus::Draft, 'is_featured' => false]);

        Faq::query()->whereHas('translations', fn ($query) => $query->where('locale', 'en')->where('question', 'like', 'Sample%'))->update(['status' => ContentStatus::Draft, 'is_featured' => false]);
        Statistic::query()->whereHas('translations', fn ($query) => $query->where('locale', 'en')->where('label', 'like', 'Sample%'))->update(['status' => ContentStatus::Draft]);
    }

    /**
     * The "CodeFanz Team" byline: an inactive account with no roles and an unusable random password, so it can
     * author articles but never sign in.
     */
    private function teamAuthor(): void
    {
        $author = User::query()->withTrashed()->where('email', self::TEAM_AUTHOR_EMAIL)->first() ?? new User(['email' => self::TEAM_AUTHOR_EMAIL]);

        $author->forceFill([
            'name' => 'CodeFanz Team',
            'password' => Str::password(64),
            'is_active' => false,
            'author_name' => ['en' => 'CodeFanz Team', 'ar' => 'فريق كود فانز'],
            'author_title' => ['en' => 'Engineering, design and product', 'ar' => 'الهندسة والتصميم والمنتج'],
            'author_bio' => [
                'en' => 'Written by the people who design, build and support CodeFanz projects, from what we learn on real work.',
                'ar' => 'يكتبها الفريق الذي يصمّم مشاريع CodeFanz ويبنيها ويدعمها، مما نتعلمه من العمل الحقيقي.',
            ],
            'deleted_at' => null,
        ])->save();

        $author->syncRoles([]);
    }

    /**
     * The contact email from the config default, and the owner's WhatsApp and phone number. Values already set in
     * Settings → Contact are kept.
     */
    private function contactSettings(): void
    {
        $defaults = [
            'email' => (string) config('codefanz.support_email'),
            'whatsapp' => '+201558099183',
            'phone' => '+20 155 809 9183',
        ];

        foreach ($defaults as $key => $value) {
            if (! $this->settings->has('contact', $key)) {
                $this->settings->set('contact', $key, $value, user: $this->editor);
            }
        }
    }

    /**
     * Header and footer menus pointing at published content only (rebuilt on every run). The legal menu stays
     * empty: it falls back to the published legal pages.
     */
    private function menus(): void
    {
        $route = fn (string $name, string $en, string $ar): array => ['link_type' => MenuLinkType::Route, 'route_name' => $name, 'labels' => ['en' => $en, 'ar' => $ar]];
        $serviceLink = fn (Service $service): array => [
            'link_type' => MenuLinkType::Linkable, 'linkable_type' => 'service', 'linkable_id' => $service->id,
            'labels' => $service->translations->pluck('title', 'locale')->all(),
        ];
        $core = Service::query()->published()->whereNull('parent_id')->where('tier', ServiceTier::Core)->with('translations')->ordered()->get();

        $menus = [
            MenuLocation::Header->value => array_values(array_filter([
                [...$route('services.index', 'Services', 'الخدمات'), 'children' => $core->map($serviceLink)->all()],
                $route('portfolio.index', 'Portfolio', 'أعمالنا'),
                $route('pricing', 'Pricing', 'الأسعار'),
                $route('blog.index', 'Blog', 'المدونة'),
                $route('about', 'About', 'من نحن'),
                $route('contact', 'Contact', 'تواصل معنا'),
            ])),
            MenuLocation::FooterServices->value => [...$core->map($serviceLink)->all(), $route('services.index', 'All services', 'كل الخدمات')],
            MenuLocation::FooterCompany->value => [
                $route('about', 'About Us', 'من نحن'),
                $route('portfolio.index', 'Portfolio', 'أعمالنا'),
                $route('pricing', 'Pricing', 'الأسعار'),
                $route('careers.index', 'Careers', 'الوظائف'),
                $route('contact', 'Contact', 'تواصل معنا'),
            ],
            MenuLocation::FooterResources->value => array_values(array_filter([
                $route('blog.index', 'Blog', 'المدونة'),
                $route('technologies.index', 'Technologies', 'التقنيات'),
                $route('industries.index', 'Industries', 'القطاعات'),
                $route('faq.index', 'FAQ', 'الأسئلة الشائعة'),
            ])),
        ];

        DB::transaction(function () use ($menus): void {
            foreach ($menus as $location => $items) {
                $menu = Menu::for(MenuLocation::from($location));
                // Children first: the parent_id foreign key would otherwise block deleting their parents.
                MenuItem::query()->where('menu_id', $menu->id)->whereNotNull('parent_id')->delete();
                MenuItem::query()->where('menu_id', $menu->id)->delete();

                foreach ($items as $position => $item) {
                    $parent = $this->menuItem($menu, $item, $position, null);

                    foreach ($item['children'] ?? [] as $order => $child) {
                        $this->menuItem($menu, $child, $order, $parent->id);
                    }
                }
            }
        });

        MenuResolver::flush();
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function menuItem(Menu $menu, array $item, int $position, ?int $parentId): MenuItem
    {
        $menuItem = MenuItem::create([
            'menu_id' => $menu->id,
            'parent_id' => $parentId,
            'link_type' => $item['link_type'],
            'route_name' => $item['route_name'] ?? null,
            'linkable_type' => $item['linkable_type'] ?? null,
            'linkable_id' => $item['linkable_id'] ?? null,
            'sort_order' => $position,
        ]);
        $menuItem->syncTranslations(collect($item['labels'])->map(fn (string $label): array => ['label' => $label])->all(), MenuItem::TRANSLATED_FIELDS, 'label');

        return $menuItem;
    }

    /**
     * Statistics computed from the database, never typed in: published case studies, the industries and
     * technologies behind them, and published articles. A figure of zero is kept as a draft. Labels are phrased
     * so Arabic reads correctly for any number. SiteContentSeeder calls this again after the portfolio and blog.
     */
    public function statistics(): void
    {
        $projects = PortfolioProject::query()->publiclyListed();
        $figures = [
            ['Published case studies', 'دراسات الحالة المنشورة', (clone $projects)->count()],
            ['Industries in our portfolio', 'القطاعات في أعمالنا', (clone $projects)->whereNotNull('industry_id')->distinct()->count('industry_id')],
            ['Technologies used in delivered projects', 'التقنيات المستخدمة في مشاريعنا المنجزة', Technology::query()->where('is_visible', true)->whereHas('portfolioProjects', fn ($query) => $query->publiclyListed())->count()],
            ['Articles on our blog', 'المقالات في مدونتنا', Post::query()->published()->count()],
        ];

        foreach ($figures as $position => [$en, $ar, $value]) {
            $statistic = Statistic::query()->whereHas('translations', fn ($query) => $query->where('locale', 'en')->where('label', $en))->first() ?? new Statistic;
            $statistic->fill([
                'value' => $value,
                'status' => $value > 0 ? ContentStatus::Published : ContentStatus::Draft,
                'sort_order' => $position,
            ])->save();
            $statistic->syncTranslations(['en' => ['label' => $en], 'ar' => ['label' => $ar]], Statistic::TRANSLATED_FIELDS, 'label');
        }
    }

    /**
     * Store an image through the media pipeline (de-duplicated by checksum) with its EN/AR alt text.
     *
     * @param  array{en: string, ar: string}  $alt
     * @param  array{en: string, ar: string}|null  $caption
     */
    private function storeImage(string $path, string $name, array $alt, string $folder, bool $keepAlt = false, ?array $caption = null): Media
    {
        $media = $this->storeMedia->handle(new UploadedFile($path, $name, 'image/jpeg', null, true), $this->editor, $folder)->refresh();

        if ($media->status !== MediaStatus::Ready) {
            OptimizeImage::dispatchSync($media);
            $media->refresh();
        }

        if (! $keepAlt || blank($media->alt)) {
            $media->forceFill(['alt' => $alt, 'caption' => $caption ?? $media->caption])->save();
        }

        return $media;
    }

    /**
     * @return array<mixed>
     */
    private function json(string $path): array
    {
        return json_decode(File::get($path), true, flags: JSON_THROW_ON_ERROR);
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

    /**
     * Service order: core first (featured on the homepage), then specialist.
     *
     * @return list<string>
     */
    public static function serviceSlugs(): array
    {
        return ['web-development', 'mobile-app-development', 'ai-integration', 'saas-development', 'ecommerce-development', 'api-development', 'ui-ux-design', 'cloud-devops', 'maintenance-support'];
    }
}
