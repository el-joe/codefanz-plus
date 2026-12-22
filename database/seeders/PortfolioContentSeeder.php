<?php

namespace Database\Seeders;

use App\Actions\Media\StoreUploadedMedia;
use App\Enums\ContentStatus;
use App\Enums\MediaStatus;
use App\Enums\ProjectType;
use App\Enums\ProjectVisibility;
use App\Enums\Role;
use App\Enums\TechnologyProficiency;
use App\Jobs\OptimizeImage;
use App\Models\Industry;
use App\Models\Media;
use App\Models\PortfolioCategory;
use App\Models\PortfolioProject;
use App\Models\Service;
use App\Models\Technology;
use App\Models\TechnologyCategory;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * CodeFanz's real portfolio: fifteen case studies (EN + AR), each with presentation mockups of the running product
 * built from a private demo environment (fictional data and brands).
 *
 * Runs through SiteContentSeeder (DatabaseSeeder calls that once, on the first deploy) or explicitly, after a super
 * admin exists (the uploads are attributed to them):
 *
 *     php artisan db:seed --class=PortfolioContentSeeder
 *
 * Images go through the real media pipeline (StoreUploadedMedia → OptimizeImage), forced onto the sync queue so the
 * AVIF/WebP variants exist when the seeder finishes. Re-running is safe: projects are matched by their English slug,
 * identical files are de-duplicated by checksum, and attachments are re-synced rather than added.
 * It also deletes the retired case studies (see RETIRED_SLUGS) and the DemoContentSeeder `sample-*` ones. The migration
 * `refresh_portfolio_content` runs it, so `php artisan migrate` loads this data and clears the old.
 */
class PortfolioContentSeeder extends Seeder
{
    public const ASSET_DIRECTORY = 'seeders/content/portfolio';

    public const MEDIA_FOLDER = 'portfolio';

    /**
     * Publication date of the first case study in projects(); each later one is a day earlier, so lists (newest first)
     * follow the order of projects().
     */
    public const NEWEST_PUBLISHED_AT = '2026-12-21 09:00:00';

    /**
     * Case studies replaced by newer ones (Noon Plus became MarketX, the old marketplace became Nawy), and the store
     * builder (removed-project, then removed-project), which is no longer part of the portfolio.
     *
     * @var list<string>
     */
    public const RETIRED_SLUGS = ['removed-project', 'multi-country-marketplace', 'noon-plus', 'removed-project'];

    public function __construct(private StoreUploadedMedia $storeMedia) {}

    public function run(): void
    {
        $editor = User::role(Role::SuperAdmin->value)->orderBy('id')->first()
            ?? throw new RuntimeException('PortfolioContentSeeder needs a super admin to attribute the uploads to. Create one first.');

        $technologies = $this->technologies();
        $industries = $this->industries();
        $categories = $this->categories();
        $services = Service::query()->published()->with('translations')->get()
            ->mapWithKeys(fn (Service $service): array => [(string) $service->exactTranslation('en')?->slug => $service->id]);

        $queue = config('queue.default');
        config(['queue.default' => 'sync']);

        try {
            foreach (self::projects() as $position => $project) {
                $this->seedProject($project, $position, $editor, $technologies, $industries, $categories, $services);
                $this->command?->info("Portfolio: {$project['slug']}");
            }
        } finally {
            config(['queue.default' => $queue]);
        }

        $this->removeOldProjects();
    }

    /**
     * @param  array<string, mixed>  $project
     * @param  array<string, int>  $technologies
     * @param  array<string, int>  $industries
     * @param  array<string, int>  $categories
     * @param  Collection<string, int>  $services
     */
    private function seedProject(array $project, int $position, User $editor, array $technologies, array $industries, array $categories, Collection $services): void
    {
        $model = PortfolioProject::query()
            ->whereHas('translations', fn ($query) => $query->where('locale', 'en')->where('slug', $project['slug']))
            ->first() ?? new PortfolioProject(['created_by' => $editor->getKey()]);

        $model->fill([
            'portfolio_category_id' => $categories[$project['category']],
            'industry_id' => $industries[$project['industry']],
            'type' => $project['type'],
            'client_name' => $project['client'] ?? null,
            'is_client_public' => isset($project['client']),
            'is_featured' => $project['featured'] ?? false,
            ...(isset($project['live_url']) ? ['live_url' => $project['live_url']] : []),
            'visibility' => ProjectVisibility::Public,
            'status' => ContentStatus::Published,
            'sort_order' => $position,
            'updated_by' => $editor->getKey(),
        ]);
        $model->published_at = CarbonImmutable::parse(self::NEWEST_PUBLISHED_AT)->subDays($position);
        $model->save();

        $model->syncTranslations([
            'en' => [...$project['en'], 'slug' => $project['slug']],
            'ar' => [...$project['ar'], 'slug' => $project['ar_slug']],
        ], PortfolioProject::TRANSLATED_FIELDS, 'title');

        $model->technologies()->sync(array_values(array_intersect_key($technologies, array_flip($project['technologies']))));
        $model->services()->sync($services->only($project['services'])->values()->all());

        $this->attachImages($model, $project, $editor);
    }

    /**
     * Default (English) cover and gallery, plus Arabic-interface versions where AR mockups exist.
     *
     * @param  array<string, mixed>  $project
     */
    private function attachImages(PortfolioProject $model, array $project, User $editor): void
    {
        $directory = database_path(self::ASSET_DIRECTORY.'/'.$project['slug']);
        $files = collect(File::files($directory))
            ->map(fn ($file): string => $file->getFilename())
            ->filter(fn (string $name): bool => str_ends_with($name, '.jpg'));

        [$arabic, $default] = $files->partition(fn (string $name): bool => str_ends_with($name, '-ar.jpg'));
        $isCover = fn (string $name): bool => str_starts_with($name, 'cover');
        $upload = fn (string $name): int => $this->storeImage($directory, $name, $project, $editor)->id;
        $gallery = fn (Collection $names): array => $names->reject($isCover)->sortBy(fn (string $name): string => self::galleryRank($name))->map($upload)->values()->all();

        $model->syncMediaCollection('cover', $default->filter($isCover)->map($upload)->values()->all());
        $model->syncMediaCollection('gallery', $gallery($default));
        $model->syncLocaleMediaCollections('cover', ['ar' => $arabic->filter($isCover)->map($upload)->values()->all()]);
        $model->syncLocaleMediaCollections('gallery', ['ar' => $gallery($arabic)]);
    }

    private static function galleryRank(string $name): string
    {
        $rank = match (true) {
            str_starts_with($name, 'desktop-home') => 0,
            str_starts_with($name, 'desktop-') => 1,
            str_starts_with($name, 'tablet-') => 2,
            str_starts_with($name, 'mobile') => 3,
            default => 4,
        };

        return $rank.$name;
    }

    /**
     * Store one asset through the media pipeline (de-duplicated by checksum) and set its EN/AR alt text and caption.
     *
     * @param  array<string, mixed>  $project
     */
    private function storeImage(string $directory, string $name, array $project, User $editor): Media
    {
        $file = new UploadedFile("{$directory}/{$name}", "portfolio-{$project['slug']}-{$name}", 'image/jpeg', null, true);
        $media = $this->storeMedia->handle($file, $editor, self::MEDIA_FOLDER)->refresh();

        if ($media->status !== MediaStatus::Ready) {
            OptimizeImage::dispatchSync($media);
            $media->refresh();
        }

        [$alt, $caption] = self::describe($name, $project);
        $media->forceFill(['alt' => $alt, 'caption' => $caption, 'folder' => self::MEDIA_FOLDER])->save();

        return $media;
    }

    /**
     * Alt text and caption for an asset, derived from its file name (cover, desktop-<page>, tablet-home, mobile, scene).
     *
     * @param  array<string, mixed>  $project
     * @return array{0: array{en: string, ar: string}, 1: array{en: string, ar: string}}
     */
    private static function describe(string $name, array $project): array
    {
        $isArabic = str_ends_with($name, '-ar.jpg');
        $base = preg_replace('/(-ar)?\.jpg$/', '', $name);
        $title = ['en' => $project['en']['title'], 'ar' => $project['ar']['title']];
        $interface = $isArabic ? [' (Arabic interface)', ' (الواجهة العربية)'] : ['', ''];
        $pages = [...['home' => ['home page', 'الصفحة الرئيسية']], ...($project['pages'] ?? [])];

        if ($project['illustrative'] ?? false) {
            return [
                ['en' => "Illustrative artwork for {$title['en']}", 'ar' => "عمل فني توضيحي لمشروع {$title['ar']}"],
                ['en' => 'Illustrative artwork, not a product screenshot.', 'ar' => 'عمل فني توضيحي، وليس لقطة شاشة من المنتج.'],
            ];
        }

        $page = $pages[str_replace(['desktop-', 'tablet-', 'mobile-'], '', $base)] ?? $pages['home'];

        $alt = match (true) {
            $base === 'cover' => ["{$title['en']} on laptop, tablet and phone mockups", "{$title['ar']} على حاسوب محمول وجهاز لوحي وهاتف"],
            str_starts_with($base, 'desktop-') => ["{$title['en']}: {$page[0]} in a laptop mockup", "{$title['ar']}: {$page[1]} على حاسوب محمول"],
            str_starts_with($base, 'tablet-') => ["{$title['en']}: {$page[0]} in a tablet mockup", "{$title['ar']}: {$page[1]} على جهاز لوحي"],
            str_starts_with($base, 'mobile-') => ["{$title['en']}: {$page[0]} on phone screens", "{$title['ar']}: {$page[1]} على شاشات هاتف"],
            default => ["{$title['en']} on two phone screens", "{$title['ar']} على شاشتي هاتف"],
        };

        return [
            ['en' => $alt[0].$interface[0], 'ar' => $alt[1].$interface[1]],
            ['en' => 'Screenshot of the running product in a device mockup.', 'ar' => 'لقطة شاشة من المنتج الفعلي داخل إطار جهاز.'],
        ];
    }

    /**
     * Technologies the case studies use. Existing records (matched by key) are left untouched.
     *
     * @return array<string, int>
     */
    private function technologies(): array
    {
        $categories = [
            'languages' => ['Programming languages', 'لغات البرمجة'],
            'frameworks' => ['Frameworks', 'أطر العمل'],
            'databases' => ['Databases', 'قواعد البيانات'],
            'frontend' => ['Front-end', 'الواجهات الأمامية'],
        ];

        $catalog = [
            'php' => ['languages', 'PHP', TechnologyProficiency::Expertise, 'Server-side language behind every Laravel project we ship.', 'لغة الخادم التي تقوم عليها كل مشاريع Laravel التي نسلّمها.'],
            'javascript' => ['languages', 'JavaScript', TechnologyProficiency::Expertise, 'Lightweight, framework-free interactivity for server-rendered pages.', 'تفاعلية خفيفة للصفحات المعروضة من الخادم دون أطر عمل ثقيلة.'],
            'typescript' => ['languages', 'TypeScript', TechnologyProficiency::Expertise, 'Typed JavaScript for larger front-end codebases.', 'JavaScript بأنواع بيانات صارمة لمشاريع الواجهات الكبيرة.'],
            'python' => ['languages', 'Python', TechnologyProficiency::Supported, 'Services for AI work, automation and data processing beside our Laravel apps.', 'خدمات الذكاء الاصطناعي والأتمتة ومعالجة البيانات إلى جانب تطبيقات Laravel.'],
            'laravel' => ['frameworks', 'Laravel', TechnologyProficiency::Expertise, 'Our main framework for web platforms, APIs and admin dashboards.', 'إطار العمل الرئيسي لدينا لمنصات الويب وواجهات API ولوحات التحكم.'],
            'livewire' => ['frameworks', 'Livewire', TechnologyProficiency::Supported, 'Reactive Laravel interfaces without a separate front-end app.', 'واجهات تفاعلية في Laravel دون تطبيق واجهة منفصل.'],
            'nextjs' => ['frameworks', 'Next.js', TechnologyProficiency::Supported, 'React framework for fast, SEO-friendly customer websites.', 'إطار React لمواقع عملاء سريعة وملائمة لمحركات البحث.'],
            'flutter' => ['frameworks', 'Flutter', TechnologyProficiency::Supported, 'Cross-platform mobile apps from one codebase.', 'تطبيقات جوال لعدة أنظمة من كود واحد.'],
            'mysql' => ['databases', 'MySQL', TechnologyProficiency::Expertise, 'Relational database for transactional business data.', 'قاعدة بيانات علائقية لبيانات الأعمال والمعاملات.'],
            'redis' => ['databases', 'Redis', TechnologyProficiency::Supported, 'In-memory store for caching, queues and realtime features.', 'مخزن بيانات في الذاكرة للتخزين المؤقت وقوائم المهام والميزات الفورية.'],
            'tailwindcss' => ['frontend', 'Tailwind CSS', TechnologyProficiency::Expertise, 'Utility-first CSS for consistent, right-to-left-ready interfaces.', 'تنسيقات CSS بنهج الأدوات لواجهات متسقة تدعم الاتجاه من اليمين لليسار.'],
            'react' => ['frontend', 'React', TechnologyProficiency::Supported, 'Component-based UI library used with Next.js.', 'مكتبة واجهات قائمة على المكوّنات نستخدمها مع Next.js.'],
            'alpinejs' => ['frontend', 'Alpine.js', TechnologyProficiency::Supported, 'Small declarative behaviour layer for server-rendered dashboards.', 'طبقة سلوك صغيرة للوحات التحكم المعروضة من الخادم.'],
        ];

        $categoryIds = [];

        foreach (array_keys($categories) as $position => $key) {
            $category = TechnologyCategory::query()->firstOrCreate(['key' => $key], ['sort_order' => $position]);

            if ($category->wasRecentlyCreated) {
                $category->syncTranslations(['en' => ['name' => $categories[$key][0]], 'ar' => ['name' => $categories[$key][1]]], ['name'], 'name');
            }

            $categoryIds[$key] = $category->id;
        }

        $ids = [];

        foreach (array_keys($catalog) as $order => $key) {
            [$category, $name, $proficiency, $en, $ar] = $catalog[$key];

            $technology = Technology::query()->firstOrCreate(['key' => $key], [
                'technology_category_id' => $categoryIds[$category],
                'proficiency' => $proficiency,
                'is_visible' => true,
                'sort_order' => 10 + $order,
            ]);

            if ($technology->wasRecentlyCreated) {
                $technology->syncTranslations(['en' => ['name' => $name, 'description' => $en], 'ar' => ['name' => $name, 'description' => $ar]], Technology::TRANSLATED_FIELDS, 'name');
            }

            $ids[$key] = $technology->id;
        }

        return $ids;
    }

    /**
     * Industries of the case studies (published, bilingual). Existing ones are matched by English slug and kept as is.
     *
     * @return array<string, int>
     */
    private function industries(): array
    {
        $industries = [
            'retail-ecommerce' => ['cart', ['Retail & e-commerce', 'التجزئة والتجارة الإلكترونية'], 'التجزئة-والتجارة-الإلكترونية',
                ['Online stores, marketplaces and the operations behind them: catalogues, checkout, inventory and fulfilment.', 'متاجر إلكترونية وأسواق متعددة البائعين والعمليات التي تقف خلفها: الكتالوج وإتمام الشراء والمخزون والتنفيذ.'],
                [['Online stores', 'Multi-vendor marketplaces', 'Store-builder SaaS'], ['المتاجر الإلكترونية', 'الأسواق متعددة البائعين', 'منصات إنشاء المتاجر']]],
            'gaming-digital-goods' => ['monitor', ['Gaming & digital goods', 'الألعاب والمنتجات الرقمية'], 'الألعاب-والمنتجات-الرقمية',
                ['Stores that sell gift cards, game top-ups and subscriptions, with instant and secure code delivery.', 'متاجر لبيع بطاقات الهدايا وشحن الألعاب والاشتراكات مع تسليم فوري وآمن للأكواد.'],
                [['Digital code stores', 'Wallets and top-ups'], ['متاجر الأكواد الرقمية', 'المحافظ والشحن']]],
            'marketing-affiliates' => ['trending-up', ['Marketing & affiliates', 'التسويق والعمولة'], 'التسويق-والعمولة',
                ['Coupon, deals and affiliate platforms with click tracking, attribution and SEO tooling.', 'منصات الكوبونات والعروض والتسويق بالعمولة مع تتبع النقرات ونسب العمولات وأدوات SEO.'],
                [['Coupon and deals sites', 'Affiliate programmes'], ['مواقع الكوبونات والعروض', 'برامج التسويق بالعمولة']]],
            'human-resources' => ['users', ['Human resources', 'الموارد البشرية'], 'الموارد-البشرية',
                ['HR platforms for attendance, leave, payroll and employee self-service, on the web and mobile.', 'منصات موارد بشرية للحضور والإجازات والرواتب والخدمة الذاتية للموظفين على الويب والجوال.'],
                [['HR management systems', 'Employee self-service apps'], ['أنظمة إدارة الموارد البشرية', 'تطبيقات الخدمة الذاتية للموظفين']]],
            'accounting-erp' => ['layers', ['Accounting & ERP', 'المحاسبة وتخطيط الموارد'], 'المحاسبة-وتخطيط-الموارد',
                ['Cloud ERP and accounting software that brings sales, stock, finance and staff together.', 'برمجيات محاسبة وتخطيط موارد سحابية تجمع المبيعات والمخزون والمالية والموظفين في نظام واحد.'],
                [['Cloud ERP', 'Point of sale'], ['أنظمة ERP سحابية', 'نقاط البيع']]],
            'logistics-mobility' => ['send', ['Logistics & mobility', 'النقل والخدمات اللوجستية'], 'النقل-والخدمات-اللوجستية',
                ['Ride-hailing, delivery and shipping platforms with dispatch, live tracking and driver management.', 'منصات طلب الرحلات والتوصيل والشحن مع توزيع الطلبات والتتبع المباشر وإدارة السائقين.'],
                [['Ride-hailing and delivery apps', 'Fleet and dispatch dashboards'], ['تطبيقات الرحلات والتوصيل', 'لوحات إدارة الأساطيل والتوزيع']]],
            'travel-tourism' => ['globe', ['Travel & tourism', 'السفر والسياحة'], 'السفر-والسياحة',
                ['Booking platforms for trips, transfers and stays, with flexible pricing and partner commissions.', 'منصات حجز للرحلات والتنقلات والإقامة بتسعير مرن وعمولات للشركاء.'],
                [['Tour booking sites', 'Partner portals'], ['مواقع حجز الرحلات', 'بوابات الشركاء']]],
            'education' => ['graduation-cap', ['Education', 'التعليم'], 'التعليم',
                ['Learning platforms and school management systems.', 'منصات التعلم وأنظمة إدارة المدارس.'],
                [['LMS', 'School ERP'], ['منصات التعلم', 'أنظمة المدارس']]],
            'media-entertainment' => ['video', ['Media & entertainment', 'الإعلام والترفيه'], 'الإعلام-والترفيه',
                ['Video, live streaming and creator platforms with virtual gifts and creator earnings.', 'منصات الفيديو والبث المباشر وصنّاع المحتوى، مع الهدايا الافتراضية وأرباح المبدعين.'],
                [['Short-video and live streaming app', 'Creator economy with virtual gifts'], ['تطبيق فيديو قصير وبث مباشر', 'اقتصاد مبدعين بهدايا افتراضية']]],
            'healthcare' => ['heart-pulse', ['Healthcare', 'الرعاية الصحية'], 'الرعاية-الصحية',
                ['Clinic booking, patient apps and healthcare operations.', 'حجز العيادات وتطبيقات المرضى وعمليات الرعاية الصحية.'],
                [['Clinic management', 'Patient apps'], ['إدارة العيادات', 'تطبيقات المرضى']]],
        ];

        $ids = [];

        foreach (array_keys($industries) as $position => $slug) {
            [$icon, $names, $arSlug, $summaries, $solutions] = $industries[$slug];

            $industry = Industry::query()->whereHas('translations', fn ($query) => $query->where('locale', 'en')->where('slug', $slug))->first();

            if ($industry === null) {
                $industry = Industry::create(['icon' => $icon, 'status' => ContentStatus::Published, 'published_at' => now(), 'sort_order' => 10 + $position]);
                $industry->syncTranslations([
                    'en' => ['name' => $names[0], 'slug' => $slug, 'summary' => $summaries[0], 'typical_solutions' => $solutions[0]],
                    'ar' => ['name' => $names[1], 'slug' => $arSlug, 'summary' => $summaries[1], 'typical_solutions' => $solutions[1]],
                ], Industry::TRANSLATED_FIELDS, 'name');
            } elseif (in_array($slug, ['education', 'healthcare'], true) && $industry->status === ContentStatus::Draft) {
                // Hidden while no case study stood behind them. Daraja (education) and Kanaf (healthcare) do now.
                $industry->forceFill(['status' => ContentStatus::Published])->save();
            }

            $ids[$slug] = $industry->id;
        }

        return $ids;
    }

    /**
     * Portfolio categories (matched by English slug; existing names are kept).
     *
     * @return array<string, int>
     */
    private function categories(): array
    {
        $categories = [
            'e-commerce' => ['E-commerce', 'التجارة الإلكترونية', 'التجارة-الإلكترونية'],
            'saas' => ['SaaS', 'برمجيات سحابية', 'برمجيات-سحابية'],
            'marketplaces' => ['Marketplaces', 'الأسواق الإلكترونية', 'الأسواق-الإلكترونية'],
            'business-systems' => ['Business systems', 'أنظمة الأعمال', 'أنظمة-الأعمال'],
            'booking-platforms' => ['Booking platforms', 'منصات الحجز', 'منصات-الحجز'],
        ];

        $ids = [];

        foreach (array_keys($categories) as $position => $slug) {
            [$en, $ar, $arSlug] = $categories[$slug];

            $category = PortfolioCategory::query()->whereHas('translations', fn ($query) => $query->where('locale', 'en')->where('slug', $slug))->first();

            if ($category === null) {
                $category = PortfolioCategory::create(['sort_order' => 10 + $position]);
                $category->syncTranslations(['en' => ['name' => $en, 'slug' => $slug], 'ar' => ['name' => $ar, 'slug' => $arSlug]], PortfolioCategory::TRANSLATED_FIELDS, 'name');
            }

            $ids[$slug] = $category->id;
        }

        return $ids;
    }

    /**
     * The DemoContentSeeder case studies say "Sample" in every field; once the real projects exist they go back to
     * draft (kept for design reviews, never deleted).
     */
    /**
     * Removes the retired case studies and the DemoContentSeeder `sample-*` ones, with their translations and media links.
     */
    private function removeOldProjects(): void
    {
        PortfolioProject::query()
            ->withTrashed()
            ->whereHas('translations', fn ($query) => $query->where('locale', 'en')->where(fn ($slugs) => $slugs->whereIn('slug', self::RETIRED_SLUGS)->orWhere('slug', 'like', 'sample-%')))
            ->get()
            ->each(fn (PortfolioProject $project) => $project->forceDelete());
    }

    /**
     * Case-study copy. Facts come from each project's own repository (README, routes, composer/package files);
     * no client names, metrics, dates or testimonials are claimed.
     *
     * @return list<array<string, mixed>>
     */
    public static function projects(): array
    {
        return [
            [
                'slug' => 'zahw',
                'ar_slug' => 'زهو-منصة-فيديو-قصير-وبث-مباشر',
                'category' => 'saas',
                'industry' => 'media-entertainment',
                'type' => ProjectType::Mobile,
                'technologies' => ['php', 'laravel', 'mysql', 'redis', 'nextjs', 'react', 'typescript', 'tailwindcss', 'flutter'],
                'services' => ['web-development', 'mobile-app-development', 'api-development', 'ui-ux-design'],
                'pages' => [
                    'live' => ['a live room with chat and gifts', 'غرفة بث مباشر بدردشة وهدايا'],
                    'admin' => ['admin dashboard', 'لوحة الإدارة'],
                    'money' => ['double-entry ledger', 'دفتر القيد المزدوج'],
                    'studio' => ['Creator Studio', 'استوديو المبدع'],
                    'viewer' => ['explore, feed and live room', 'الاستكشاف والخلاصة وغرفة البث'],
                    'gifts' => ['gifts, a gift in a live room and the wallet', 'الهدايا وهدية داخل البث والمحفظة'],
                ],
                'en' => ['title' => 'Zahw', 'summary' => 'An Arabic-first social platform for short video and live streaming: a ranked feed, live rooms with real-time chat and virtual gifts, and a coin wallet on a double-entry ledger, with a Flutter app, a website and an admin dashboard.',
                    'challenge' => 'A short-video and live streaming app is three hard problems in one product. Video has to start at once on a phone and keep playing on a weak connection. A live room has to carry real video, chat and gifts to everyone in the same moment. And the gifts are money: a viewer buys coins, sends a gift, and the creator earns from it, so one double tap, one replayed request or one price sent by the phone must never create or lose value.',
                    'solution' => "- **A feed that plays at once**: uploads are converted to adaptive streaming, the next video is loaded ahead, and a ranker orders the feed by engagement and freshness.\n- **Live rooms**: video and audio go through LiveKit, a media server made for it. Chat, viewer count and gifts travel on a separate real-time channel, so the two never slow each other down.\n- **Virtual gifts**: 14 gifts in four tiers with animations, a gift sheet with the live balance, and a top supporters list for every live.\n- **A ledger that cannot be edited**: coins and creator gems are double-entry records. Prices and the creator share are read on the server only, every send carries a key so a repeat is not charged twice, and gifts are limited to adults.\n- **Creator earnings**: gems wait through a hold period, then the creator requests a payout that a team member approves or rejects.\n- **Safety**: reports, blocking, suspension, rate limits and an audit log of every admin action.\n- **Admin dashboard**: users, videos, live rooms, reports, gifts, coin packages, economy settings, ledger, payments and payout requests.\n- **Arabic first**: Arabic is the default language with true right-to-left layouts, and English is one tap away, in the app and on the website.",
                    'results' => "### What was built\n- A Laravel API with 69 routes, a Next.js website with Creator Studio and an admin dashboard, and a Flutter app\n- Live streaming from the browser and from the app, watched on both, with chat and gifts arriving in real time\n- 46 automated API tests, 8 app tests and a 26-step browser test that hosts a live, watches it, chats, sends a gift and checks the wallet\n- The app was run on an Android emulator: feed playback, upload, going live, gifts and both languages\n\n### Status\nThe platform is built and tested locally, and is not launched yet. Coin purchases run through a test provider: app-store billing and a payment gateway are not connected yet, and no real money has moved. Payout approval is a ledger decision only. Live streaming was tested on one machine with a development media server, and the iOS app has not been built. \"Zahw\" is a working name.\n\nThe screenshots come from the running platform with invented data. The creators, clips, gift art, logo and backdrops are AI-made.",
                    'key_facts' => [['label' => 'Idea', 'value' => 'Watch, go live, send a gift'], ['label' => 'Languages', 'value' => 'Arabic first, and English'], ['label' => 'Platform', 'value' => 'Flutter app + website + admin dashboard'], ['label' => 'Stack', 'value' => 'Laravel 13 · Next.js 16 · Flutter · LiveKit · MySQL']],
                    'seo_title' => 'Zahw: short video and live streaming platform | Case study', 'seo_description' => 'How CodeFanz built an Arabic-first short-video and live streaming platform: LiveKit live rooms, virtual gifts on a double-entry ledger and a Flutter app.'],
                'ar' => ['title' => 'زهو Zahw', 'summary' => 'منصة اجتماعية عربية للفيديو القصير والبث المباشر: خلاصة مرتّبة، وغرف بث بدردشة وهدايا افتراضية لحظية، ومحفظة عملات بدفتر قيد مزدوج، مع تطبيق Flutter وموقع ولوحة إدارة.',
                    'challenge' => 'تطبيق الفيديو القصير والبث المباشر ثلاث مشكلات صعبة في منتج واحد. يجب أن يبدأ الفيديو فورًا على الهاتف وأن يستمر على اتصال ضعيف. ويجب أن تنقل غرفة البث الفيديو والدردشة والهدايا إلى الجميع في اللحظة نفسها. والهدايا مال: يشتري المشاهد عملات ويرسل هدية ويربح منها المبدع، فلا يجوز أن تُنشئ ضغطة مكررة أو طلب معاد أو سعر مرسل من الهاتف قيمةً أو تُضيعها.',
                    'solution' => "- **خلاصة تعمل فورًا**: يُحوَّل كل فيديو مرفوع إلى بث متكيف الجودة، ويُحمَّل الفيديو التالي مسبقًا، وترتّب الخلاصة حسب التفاعل والحداثة.\n- **غرف البث**: الصوت والصورة يمران عبر LiveKit، وهو خادم وسائط مخصص لذلك. أما الدردشة وعدد المشاهدين والهدايا فتسير على قناة لحظية منفصلة، فلا يُبطئ أحدهما الآخر.\n- **الهدايا الافتراضية**: 14 هدية في أربعة مستويات بحركات، وقائمة هدايا تعرض الرصيد لحظيًا، وقائمة أكبر الداعمين لكل بث.\n- **دفتر حسابات لا يمكن تعديله**: العملات وجواهر المبدعين قيود مزدوجة. الأسعار ونسبة المبدع تُقرأ من الخادم فقط، ولكل إرسال مفتاح يمنع الخصم مرتين، والهدايا للبالغين فقط.\n- **أرباح المبدعين**: تنتظر الجواهر فترة حجز، ثم يطلب المبدع السحب فيعتمده أحد أفراد الفريق أو يرفضه.\n- **الأمان**: بلاغات وحظر وإيقاف حسابات وحدود للطلبات وسجل تدقيق لكل إجراء إداري.\n- **لوحة الإدارة**: المستخدمون والفيديوهات وغرف البث والبلاغات والهدايا وباقات العملات وإعدادات الاقتصاد والدفتر والمدفوعات وطلبات السحب.\n- **العربية أولًا**: العربية هي اللغة الافتراضية باتجاه حقيقي من اليمين لليسار، والإنجليزية بضغطة واحدة، في التطبيق والموقع.",
                    'results' => "### ما تم بناؤه\n- واجهة Laravel بـ69 مسارًا، وموقع Next.js باستوديو للمبدع ولوحة إدارة، وتطبيق Flutter\n- بث مباشر من المتصفح ومن التطبيق، يُشاهد على الاثنين، مع دردشة وهدايا تصل لحظيًا\n- 46 اختبارًا آليًا للواجهة البرمجية و8 اختبارات للتطبيق، واختبار في المتصفح من 26 خطوة يبدأ بثًا ويشاهده ويدردش ويرسل هدية ويتحقق من المحفظة\n- جُرّب التطبيق على محاكي أندرويد: تشغيل الخلاصة والرفع وبدء البث والهدايا واللغتان\n\n### حالة المشروع\nالمنصة مبنية ومختبرة محليًا ولم تُطلق بعد. شراء العملات يتم عبر مزوّد تجريبي: لم يُربط الدفع داخل المتاجر ولا بوابة دفع حتى الآن، ولم تتحرك أي أموال حقيقية. واعتماد السحب قرار في الدفتر فقط. واختُبر البث المباشر على جهاز واحد بخادم وسائط تجريبي، ولم يُبنَ تطبيق iOS بعد. و«زهو» اسم مؤقت.\n\nاللقطات من المنصة نفسها ببيانات افتراضية. والمبدعون والمقاطع ورسوم الهدايا والشعار والخلفيات مولّدة بالذكاء الاصطناعي.",
                    'key_facts' => [['label' => 'الفكرة', 'value' => 'شاهد، ابدأ البث، أرسل هدية'], ['label' => 'اللغات', 'value' => 'العربية أولًا، والإنجليزية'], ['label' => 'المنصة', 'value' => 'تطبيق Flutter وموقع ولوحة إدارة'], ['label' => 'التقنيات', 'value' => 'Laravel 13 · Next.js 16 · Flutter · LiveKit · MySQL']],
                    'seo_title' => 'زهو: منصة فيديو قصير وبث مباشر | دراسة حالة', 'seo_description' => 'كيف بنت CodeFanz منصة عربية للفيديو القصير والبث المباشر: غرف بث عبر LiveKit، وهدايا افتراضية بدفتر قيد مزدوج، وتطبيق Flutter ولوحة إدارة.'],
            ],
            [
                'slug' => 'kanaf',
                'ar_slug' => 'كنف-نظام-إدارة-العيادات',
                'category' => 'saas',
                'industry' => 'healthcare',
                'type' => ProjectType::Saas,
                'client' => 'Kanaf',
                'technologies' => ['php', 'laravel', 'mysql', 'redis', 'nextjs', 'react', 'typescript', 'tailwindcss', 'flutter'],
                'services' => ['saas-development', 'web-development', 'mobile-app-development', 'api-development', 'ui-ux-design'],
                'pages' => [
                    'home' => ["the day's appointments", 'مواعيد اليوم'],
                    'visit' => ['signed visit note', 'ملاحظة زيارة موقّعة'],
                    'lab' => ['lab order with a critical result', 'طلب تحاليل بنتيجة حرجة'],
                    'billing' => ['invoice split between insurer and patient', 'فاتورة مقسّمة بين التأمين والمريض'],
                    'reports' => ['owner reports', 'تقارير صاحب العيادة'],
                    'patient' => ['patient app', 'تطبيق المريض'],
                    'languages' => ['patient app in English and Arabic', 'تطبيق المريض بالإنجليزية والعربية'],
                ],
                'en' => [
                    'title' => 'Kanaf',
                    'summary' => 'An Arabic-first clinic management platform: reception, doctors, laboratory, billing and insurance work on one system, and patients follow their care on the web or an Android app.',
                    'challenge' => "Private clinics run on paper files, spreadsheets and WhatsApp. The front desk cannot see a doctor's free time, the doctor cannot find the last visit's note, the cashier re-types what reception already typed, and insurance paperwork is done twice. Medical records also need strict rules: one clinic must never see another clinic's patients, every look at a record must leave a trace, and the software must record what clinicians decide without pretending to advise them.",
                    'solution' => "- **One record per patient**: registered once, with duplicate detection, allergies and consent.\n- **Front desk**: bookings, walk-ins, check-in and a live waiting queue for each branch, with every doctor's hours and slots.\n- **Visit notes**: vital signs, history, examination, coded diagnoses and plan. A signed note can only be amended. Prescriptions print in Arabic or English, after an allergy warning.\n- **Laboratory**: orders, specimen collection, results against reference ranges, and critical values the doctor must acknowledge.\n- **Billing and insurance**: invoices, receipts, refunds and voids with a reason; cover checks, pre-authorization, claims and remittance on the same invoice.\n- **Patient portal and Flutter app**: appointments, booking, prescriptions, released results and bills.\n- **Isolation and audit**: each clinic's data is separated in the data layer, and every view of a patient record goes into an audit trail that cannot be edited.\n- **Platform**: subscription plans with limits and modules, free trials, and two-step sign-in.",
                    'results' => "### What was built\n- A Laravel API, a Next.js web app with a public landing page, and a Flutter patient app\n- Arabic and English on every screen, with true right-to-left layouts\n- 78 automated backend tests, type, lint and translation checks for the web app, and 13 tests for the mobile app\n- Every main journey walked through in the browser, in Arabic and English\n- The patient app run on an Android emulator, with release builds\n\n### Status\nThe platform is built and tested locally, and is not launched yet. It has not been deployed to a public server, security-tested or load-tested, and it makes no regulatory or compliance claim. The insurer and card-payment connections are simulated.\n\nThe screenshots come from the running platform with a demo clinic and invented patients. The backdrops are AI-made.",
                    'key_facts' => [
                        ['label' => 'Idea', 'value' => 'One clinic day, one system'],
                        ['label' => 'Languages', 'value' => 'Arabic first, and English'],
                        ['label' => 'Platform', 'value' => 'Web app + patient portal + Flutter app'],
                        ['label' => 'Stack', 'value' => 'Laravel 13 · Next.js 16 · Flutter · MySQL'],
                    ],
                    'seo_title' => 'Kanaf: clinic management software | Case study',
                    'seo_description' => 'How CodeFanz built an Arabic-first clinic management platform for reception, doctors, laboratory, billing and insurance, with a Flutter patient app.',
                ],
                'ar' => [
                    'title' => 'كنف Kanaf',
                    'summary' => 'منصة عربية لإدارة العيادات: يعمل الاستقبال والأطباء والمعمل والحسابات والتأمين على نظام واحد، ويتابع المريض رعايته من الويب أو تطبيق أندرويد.',
                    'challenge' => 'تعمل العيادات الخاصة بملفات ورقية وجداول وواتساب. لا يرى الاستقبال أوقات الطبيب المتاحة، ولا يجد الطبيب ملاحظة الزيارة السابقة، ويعيد موظف الحسابات كتابة ما كتبه الاستقبال، وتُنجز أوراق التأمين مرتين. والسجلات الطبية تحتاج قواعد صارمة: لا يجوز أن ترى عيادة مرضى عيادة أخرى، ويجب أن يترك كل اطّلاع على ملف أثرًا، وأن يسجّل البرنامج ما يقرره الأطباء دون أن يدّعي تقديم النصيحة الطبية.',
                    'solution' => "- **ملف واحد لكل مريض**: يُسجَّل مرة واحدة، مع كشف التكرار والحساسية والموافقة.\n- **الاستقبال**: حجز وحضور بدون موعد وتسجيل وصول وقائمة انتظار مباشرة لكل فرع، مع مواعيد عمل وفترات كل طبيب.\n- **ملاحظة الزيارة**: العلامات الحيوية والتاريخ المرضي والفحص والتشخيص بأكواده والخطة. الملاحظة الموقّعة يُضاف إليها تعديل فقط، والوصفة تُطبع بالعربية أو الإنجليزية بعد تنبيه الحساسية.\n- **المعمل**: طلبات وسحب عينات ونتائج مقابل المدى المرجعي، وقيم حرجة يجب أن يؤكد الطبيب اطّلاعه عليها.\n- **الحسابات والتأمين**: فواتير وإيصالات واسترداد وإلغاء بسبب مكتوب، والتحقق من التغطية والموافقة المسبقة والمطالبة والسداد على الفاتورة نفسها.\n- **بوابة المريض وتطبيق Flutter**: المواعيد والحجز والوصفات والنتائج المعتمدة والفواتير.\n- **العزل والتدقيق**: بيانات كل عيادة مفصولة في طبقة البيانات، وكل اطّلاع على ملف مريض يُسجَّل في سجل تدقيق لا يمكن تعديله.\n- **المنصة**: خطط اشتراك بحدود ووحدات، وفترات تجربة، وتسجيل دخول بخطوتين.",
                    'results' => "### ما تم بناؤه\n- واجهة Laravel، وتطبيق ويب بـ Next.js مع صفحة تعريفية عامة، وتطبيق Flutter للمريض\n- العربية والإنجليزية في كل شاشة، مع اتجاه حقيقي من اليمين لليسار\n- 78 اختبارًا آليًا للخادم، وفحص الأنواع والكود والترجمة لتطبيق الويب، و13 اختبارًا لتطبيق الجوال\n- كل الرحلات الرئيسية جُرّبت في المتصفح بالعربية والإنجليزية\n- تطبيق المريض جُرّب على محاكي أندرويد مع نسخ إصدار\n\n### حالة المشروع\nالمنصة مكتملة ومختبرة محليًا ولم تُطلق بعد. لم تُنشر على خادم عام، ولم تخضع لاختبار اختراق أو ضغط، ولا تدّعي أي اعتماد تنظيمي. والربط مع شركات التأمين والدفع بالبطاقة تجريبي.\n\nاللقطات من المنصة نفسها بعيادة تجريبية ومرضى افتراضيين، والخلفيات مولّدة بالذكاء الاصطناعي.",
                    'key_facts' => [
                        ['label' => 'الفكرة', 'value' => 'يوم العيادة كله في نظام واحد'],
                        ['label' => 'اللغات', 'value' => 'العربية أولًا، والإنجليزية'],
                        ['label' => 'المنصة', 'value' => 'تطبيق ويب وبوابة للمريض وتطبيق Flutter'],
                        ['label' => 'التقنيات', 'value' => 'Laravel 13 · Next.js 16 · Flutter · MySQL'],
                    ],
                    'seo_title' => 'كنف: برنامج إدارة العيادات | دراسة حالة',
                    'seo_description' => 'كيف بنت CodeFanz منصة عربية لإدارة العيادات تجمع الاستقبال والأطباء والمعمل والحسابات والتأمين، مع تطبيق Flutter للمريض.',
                ],
            ],
            [
                'slug' => 'daraja',
                'ar_slug' => 'درجة-منصة-دورات-ومحاضرات-مباشرة',
                'category' => 'saas',
                'industry' => 'education',
                'type' => ProjectType::Saas,
                'client' => 'Daraja',
                'technologies' => ['php', 'laravel', 'mysql', 'redis', 'nextjs', 'react', 'typescript', 'tailwindcss'],
                'services' => ['saas-development', 'web-development', 'api-development', 'ui-ux-design'],
                'pages' => [
                    'home' => ['live lecture control room and the student view', 'غرفة التحكم في المحاضرة المباشرة وشاشة الطالب'],
                    'instructor' => ['course editor', 'محرر الدورة'],
                    'company' => ['company training report', 'تقرير تدريب موظفي الشركة'],
                    'admin' => ['platform admin overview', 'نظرة عامة لإدارة المنصة'],
                    'learner' => ['learner pages', 'صفحات المتعلم'],
                    'certificate' => ['certificate and its public check page', 'الشهادة وصفحة التحقق العامة'],
                    'languages' => ['home page in English and Arabic', 'الصفحة الرئيسية بالإنجليزية والعربية'],
                ],
                'en' => [
                    'title' => 'Daraja',
                    'summary' => 'An Arabic-first learning platform that sells online courses, runs live lectures and trains company staff, all in one place.',
                    'challenge' => 'Playing a video is the easy part. The hard part is one question asked at every lesson: may this person open it right now? They may have bought the course, subscribed to the library, or be covered by an employer. A bought course must stay after a subscription ends or a job is lost, a company must never see another company\'s people, and a recorded lecture must never become public by accident.',
                    'solution' => "- **One access engine** on the server decides who may open every course, video, live room and chat.\n- **Live lectures** with chat, questions, polls and attendance. The recording becomes a locked lesson by itself.\n- **Protected video**: signed links that expire, a moving watermark with the viewer's name, and two devices at most.\n- **Instructor studio**: units, videos, texts, files, quizzes, manual grading and a review before publishing.\n- **Company training**: seats, departments, seven roles, import from a file, assignments and progress reports.\n- **Payments**: purchases, subscriptions, bundles, coupons, refunds and company invoices. Access opens only after a signed message from the payment provider.\n- **Certificates**: a PDF with a QR code and a public page where anyone can check it.",
                    'results' => "### What was built\n- A website with learner, instructor, company and admin areas on one Laravel API\n- Arabic and English on every page, with true right-to-left layouts, for phone and desktop, in light and dark\n- 68 automated API tests for access, payments, live lectures and data isolation\n- 16 browser tests that follow complete journeys, from sign-up to certificate\n- An automatic accessibility scan of 21 pages with no violations found\n\n### Status\nThe platform is built and tested locally, and is not launched yet. The Paymob and Mux connections follow their documentation and were not run with real accounts.\n\nThe screenshots come from the running platform with fictional data. The photos and backdrops are AI-made.",
                    'key_facts' => [
                        ['label' => 'Idea', 'value' => 'Learn a skill, step by step'],
                        ['label' => 'Languages', 'value' => 'Arabic first, and English'],
                        ['label' => 'Platform', 'value' => 'Website + learner, instructor, company and admin areas'],
                        ['label' => 'Stack', 'value' => 'Laravel 13 · Next.js 16 · React 19 · MySQL'],
                    ],
                    'seo_title' => 'Daraja: online courses, live lectures and LMS | Case study',
                    'seo_description' => 'How CodeFanz built an Arabic-first platform for online courses, live lectures and company training with Laravel and Next.js.',
                ],
                'ar' => [
                    'title' => 'درجة Daraja',
                    'summary' => 'منصة تعليم إلكتروني عربية تبيع الدورات، وتبث المحاضرات المباشرة، وتدرّب موظفي الشركات، في مكان واحد.',
                    'challenge' => 'عرض الفيديو هو الجزء السهل. الصعب سؤال يتكرر مع كل درس: هل يحق لهذا الشخص أن يفتحه الآن؟ فقد يكون اشترى الدورة، أو اشترك في المكتبة، أو دفعت عنه شركته. وما اشتراه يجب أن يبقى له بعد انتهاء الاشتراك أو ترك العمل، ولا يجوز أن ترى شركة موظفي شركة أخرى، ولا أن يصبح تسجيل محاضرة متاحًا للجميع بالخطأ.',
                    'solution' => "- **محرك وصول واحد** على الخادم يقرر من يفتح كل دورة وفيديو وغرفة بث ودردشة.\n- **محاضرات مباشرة** مع دردشة وأسئلة وتصويت وحضور، ويتحول التسجيل تلقائيًا إلى درس مقفل.\n- **فيديو محمي**: روابط موقّعة تنتهي صلاحيتها، وعلامة مائية متحركة باسم المشاهد، وجهازان كحد أقصى.\n- **لوحة المحاضر**: وحدات وفيديو ونصوص وملفات واختبارات وتصحيح يدوي ومراجعة قبل النشر.\n- **تدريب الشركات**: مقاعد وأقسام وسبعة أدوار واستيراد من ملف وإسناد دورات وتقارير تقدم.\n- **المدفوعات**: شراء واشتراكات وحقائب وكوبونات واسترداد وفواتير للشركات، ولا يُفتح الوصول إلا برسالة موقّعة من بوابة الدفع.\n- **الشهادات**: ملف PDF برمز QR وصفحة عامة يتحقق منها أي شخص.",
                    'results' => "### ما تم بناؤه\n- موقع مع لوحات للمتعلم والمحاضر والشركة والإدارة على واجهة Laravel واحدة\n- العربية والإنجليزية في كل صفحة، باتجاه حقيقي من اليمين لليسار، للهاتف والحاسوب، وبالوضعين الفاتح والداكن\n- 68 اختبارًا آليًا للوصول والمدفوعات والبث وعزل البيانات\n- 16 اختبارًا في المتصفح لرحلات كاملة، من التسجيل حتى الشهادة\n- فحص آلي لسهولة الوصول على 21 صفحة دون مخالفات\n\n### حالة المشروع\nالمنصة مكتملة ومختبرة محليًا ولم تُطلق بعد. الربط مع Paymob وMux مكتوب وفق توثيقهما ولم يُجرَّب بحسابات حقيقية.\n\nاللقطات من المنصة نفسها ببيانات افتراضية، والصور والخلفيات مولّدة بالذكاء الاصطناعي.",
                    'key_facts' => [
                        ['label' => 'الفكرة', 'value' => 'تعلّم مهارة، درجة بعد درجة'],
                        ['label' => 'اللغات', 'value' => 'العربية أولًا، والإنجليزية'],
                        ['label' => 'المنصة', 'value' => 'موقع ولوحات للمتعلم والمحاضر والشركة والإدارة'],
                        ['label' => 'التقنيات', 'value' => 'Laravel 13 · Next.js 16 · React 19 · MySQL'],
                    ],
                    'seo_title' => 'درجة: منصة دورات ومحاضرات مباشرة | دراسة حالة',
                    'seo_description' => 'كيف بنت CodeFanz منصة عربية للدورات والمحاضرات المباشرة وتدريب الشركات باستخدام Laravel وNext.js.',
                ],
            ],
            [
                'slug' => 'uhda',
                'ar_slug' => 'عهدة-منصة-توصيل-وشحن-دولي',
                'category' => 'saas',
                'industry' => 'logistics-mobility',
                'type' => ProjectType::Saas,
                'client' => 'Uhda',
                'technologies' => ['php', 'laravel', 'mysql', 'redis', 'nextjs', 'react', 'typescript', 'tailwindcss', 'flutter'],
                'services' => ['saas-development', 'web-development', 'mobile-app-development', 'api-development', 'ui-ux-design'],
                'pages' => [
                    'home' => ['live operations dashboard', 'لوحة العمليات المباشرة'],
                    'freight' => ['freight shipment with its customs papers', 'شحنة دولية مع أوراقها الجمركية'],
                    'finance' => ['finance page with the ledger balances', 'صفحة المالية وأرصدة دفتر الحسابات'],
                    'customer' => ['customer app', 'تطبيق العميل'],
                    'merchant' => ['merchant app', 'تطبيق المتجر'],
                    'courier' => ['courier app', 'تطبيق المندوب'],
                    'languages' => ['customer app in English and Arabic', 'تطبيق العميل بالعربية والإنجليزية'],
                ],
                'en' => [
                    'title' => 'Uhda',
                    'summary' => 'An Arabic-first delivery platform for Saudi Arabia that joins shop orders, city-to-city parcels and international freight with customs, and always answers one question: who has it right now?',
                    'challenge' => 'Moving a dot on a map is the easy part. The hard part is that no item and no riyal goes missing between the shop, the courier, the warehouse and customs. Couriers lose signal, two people buy the last item at the same moment, payment messages arrive twice, and a shipment can stop at the border because of one missing paper.',
                    'solution' => "- **Three Flutter apps** for customers, merchants and couriers.\n- **A website and five portals** for merchants, carriers, freight agents, customs brokers and the platform team.\n- **Custody at every step**: each handover is recorded with a scan, a photo or a code, so every screen shows who holds the item.\n- **Offline courier work**: steps are saved on the phone and sent once the signal returns.\n- **Freight and customs**: air, sea and road, shared containers, and a customs file that lists missing papers before the goods arrive.\n- **Money**: a double-entry ledger that cannot be edited, and payouts that one person prepares and another approves.\n- **Maps**: a free map by default, with a switch to Google Maps.\n- **For developers**: an API and signed webhooks to connect shops.",
                    'results' => "### What was built\n- Three Flutter apps, a website and five portals on one Laravel API\n- Arabic and English on every screen, with true right-to-left layouts\n- 36 automated API tests for money, permissions and complete journeys\n- A test with 100,000 orders: 95% of read requests answered in under 0.3 seconds on the development machine\n- Twelve buyers at the same moment for the last item, and it is sold once\n\n### Status\nThe platform is built and tested locally, and is not launched yet. The payment and carrier connections are sandboxes, and the apps were tested on an Android emulator.\n\nThe screenshots come from the running platform with fictional data. The backdrops are AI-made.",
                    'key_facts' => [
                        ['label' => 'Idea', 'value' => 'Know who has it, right now'],
                        ['label' => 'Languages', 'value' => 'Arabic first, and English'],
                        ['label' => 'Platform', 'value' => '3 Flutter apps + website + 5 portals'],
                        ['label' => 'Stack', 'value' => 'Laravel 13 · Next.js 16 · Flutter · MySQL'],
                    ],
                    'seo_title' => 'Uhda: delivery, parcel and freight platform | Case study',
                    'seo_description' => 'How CodeFanz built an Arabic-first platform for shop orders, parcels and international freight with customs, with three Flutter apps and one Laravel API.',
                ],
                'ar' => [
                    'title' => 'عهدة Uhda',
                    'summary' => 'منصة توصيل عربية موجّهة للسوق السعودي، تجمع طلبات المتاجر والطرود بين المدن والشحن الدولي مع التخليص الجمركي، وتجيب دائمًا عن سؤال واحد: في عهدة من الغرض الآن؟',
                    'challenge' => 'رسم نقطة تتحرك على الخريطة هو الجزء السهل. الصعب ألا يضيع غرض أو ريال بين المتجر والمندوب والمستودع والجمارك. فالمندوب قد يفقد الإنترنت، وقد يشتري شخصان آخر قطعة في اللحظة نفسها، وقد تصل رسالة الدفع مرتين، وقد تتوقف شحنة على الحدود بسبب ورقة واحدة ناقصة.',
                    'solution' => "- **ثلاثة تطبيقات Flutter** للعميل والمتجر والمندوب.\n- **موقع وخمس لوحات تحكم** للمتاجر وشركات الشحن ووكلاء الشحن الدولي والمخلّصين الجمركيين وإدارة المنصة.\n- **عهدة واضحة في كل خطوة**: يُسجَّل كل تسليم بمسح أو صورة أو رمز، فتعرض كل شاشة من يحمل الغرض.\n- **عمل المندوب دون إنترنت**: تُحفظ الخطوات على الهاتف وتُرسل مرة واحدة عند عودة الاتصال.\n- **الشحن الدولي والجمارك**: جوي وبحري وبري، وحاويات مشتركة، وملف جمركي يبيّن الأوراق الناقصة قبل وصول البضاعة.\n- **الأموال**: دفتر حسابات بقيد مزدوج لا يمكن تعديله، وتسويات يعدّها موظف ويعتمدها آخر.\n- **الخرائط**: خريطة مجانية، مع إمكانية التحويل إلى خرائط Google.\n- **للمطورين**: واجهة برمجية وWebhooks موقّعة لربط المتاجر.",
                    'results' => "### ما تم بناؤه\n- ثلاثة تطبيقات Flutter وموقع وخمس لوحات تحكم على واجهة Laravel واحدة\n- العربية والإنجليزية في كل شاشة، مع اتجاه حقيقي من اليمين لليسار\n- 36 اختبارًا آليًا للأموال والصلاحيات والرحلات الكاملة\n- تجربة على 100 ألف طلب: 95% من طلبات القراءة في أقل من 0.3 ثانية على جهاز التطوير\n- اثنا عشر مشتريًا في اللحظة نفسها على آخر قطعة، وتُباع مرة واحدة فقط\n\n### حالة المشروع\nالمنصة مكتملة ومختبرة محليًا ولم تُطلق بعد. الدفع وشركات الشحن فيها تجريبية، وجُرّبت التطبيقات على محاكي أندرويد.\n\nاللقطات من المنصة نفسها ببيانات افتراضية، والخلفيات مولّدة بالذكاء الاصطناعي.",
                    'key_facts' => [
                        ['label' => 'الفكرة', 'value' => 'اعرف من يحمل غرضك الآن'],
                        ['label' => 'اللغات', 'value' => 'العربية أولًا، والإنجليزية'],
                        ['label' => 'المنصة', 'value' => '3 تطبيقات Flutter وموقع و5 لوحات تحكم'],
                        ['label' => 'التقنيات', 'value' => 'Laravel 13 · Next.js 16 · Flutter · MySQL'],
                    ],
                    'seo_title' => 'عهدة: منصة توصيل وشحن دولي وتخليص جمركي | دراسة حالة',
                    'seo_description' => 'كيف بنت CodeFanz منصة عربية تجمع طلبات المتاجر والطرود والشحن الدولي مع التخليص الجمركي، بثلاثة تطبيقات Flutter وواجهة Laravel واحدة.',
                ],
            ],
            [
                'slug' => 'luqento',
                'ar_slug' => 'لوكينتو-منصة-بناء-المواقع-بالذكاء-الاصطناعي',
                'category' => 'saas',
                'industry' => 'retail-ecommerce',
                'type' => ProjectType::Ai,
                'client' => 'Luqento',
                'technologies' => ['php', 'laravel', 'mysql', 'redis', 'python', 'nextjs', 'react', 'typescript', 'tailwindcss', 'flutter'],
                'services' => ['saas-development', 'ai-integration', 'web-development', 'mobile-app-development', 'api-development', 'ui-ux-design'],
                'pages' => [
                    'home' => ['project workspace with chat and live preview', 'مساحة العمل بالمحادثة والمعاينة الحية'],
                    'engine' => ['build and test log', 'سجل البناء والاختبارات'],
                    'identity' => ['three logo and identity ideas', 'ثلاث أفكار للشعار والهوية'],
                    'studio' => ['customer dashboard', 'لوحة العميل'],
                    'billing' => ['plans, credits and ways to pay', 'الخطط والأرصدة ووسائل الدفع'],
                ],
                'en' => [
                    'title' => 'Luqento',
                    'summary' => 'An Arabic-first AI platform where a business owner writes one sentence and gets a working website with its admin panel, an Android app, a brand identity and a marketing campaign, with the price shown before anything starts.',
                    'challenge' => 'AI can write code quickly, but a small business owner cannot tell good code from broken code, and most AI builders treat Arabic as an afterthought. The platform had to run code written by an AI safely, prove that the result works before the customer sees it, keep the cost of every run under control, and feel natural in Arabic from the first screen.',
                    'solution' => "- **A build engine that checks itself**: Claude writes the project inside an isolated container with no internet. The engine then builds it, runs its tests and opens every page in a real browser, with up to three automatic repairs.\n- **Chat and live preview**: the customer asks for a change in plain words, watches the steps and gets a new saved version.\n- **Android apps**: the same project becomes a Flutter app with a signed APK that uses the website's own services and bookings.\n- **Identity and campaigns**: three logo ideas with the reason behind each, a full brand guide, and posts and ads in the customer's dialect.\n- **Fair credits**: a top price is reserved before the run, the difference comes back, and a failed run costs nothing. The ledger is append-only.\n- **Payments by country**: Paymob, PayTabs, Stripe and PayPal behind one interface, with fees shown before paying.\n- **Publishing** to a ready address or the customer's own domain, plus a full code download.",
                    'results' => "### What was built\n- An Arabic and English website, customer dashboard and admin panel\n- A build engine for Laravel, Python, Node.js and plain HTML projects\n- Working apps made inside the platform, including a pet salon booking app with its control panel, built in about nine minutes\n- Flutter Android apps installed and used on an emulator\n- Automated tests for money, permissions, builds and every page\n\n### Status\nRelease 1 is built and tested, and is being prepared for launch. The payment gateways have been tested in practice mode.\n\nThe screenshots come from the running platform in a demo environment. The businesses shown are fictional.",
                    'key_facts' => [
                        ['label' => 'Idea', 'value' => 'One sentence to a working business'],
                        ['label' => 'Languages', 'value' => 'Arabic first, and English'],
                        ['label' => 'AI', 'value' => 'Claude, with other providers for media'],
                        ['label' => 'Stack', 'value' => 'Laravel 13 · Next.js 16 · Python · Flutter'],
                    ],
                    'seo_title' => 'Luqento: Arabic AI website and app builder | Case study',
                    'seo_description' => 'How CodeFanz built an Arabic-first AI platform that turns one sentence into a tested website, admin panel, Android app and brand identity.',
                ],
                'ar' => [
                    'title' => 'لوكينتو Luqento',
                    'summary' => 'منصة عربية بالذكاء الاصطناعي: يكتب صاحب المشروع جملة واحدة، فيحصل على موقع يعمل بلوحة تحكم وتطبيق أندرويد وهوية بصرية وحملة تسويقية، ويعرف السعر قبل أن يبدأ أي شيء.',
                    'challenge' => 'يكتب الذكاء الاصطناعي الكود بسرعة، لكن صاحب المشروع الصغير لا يستطيع تمييز الكود السليم من المعطّل، وأغلب أدوات البناء تعامل العربية كإضافة لاحقة. كان على المنصة أن تشغّل كودًا كتبه الذكاء الاصطناعي بأمان، وتثبت أن النتيجة تعمل قبل أن يراها العميل، وتضبط تكلفة كل عملية، وتكون العربية فيها طبيعية من أول شاشة.',
                    'solution' => "- **محرك بناء يفحص نفسه**: يكتب Claude المشروع داخل حاوية معزولة بلا إنترنت، ثم يبنيه المحرك ويشغّل اختباراته ويفتح كل صفحة في متصفح حقيقي، مع إصلاح تلقائي حتى ثلاث مرات.\n- **محادثة ومعاينة حية**: يطلب العميل التعديل بكلامه العادي، ويتابع الخطوات، ويحصل على نسخة جديدة محفوظة.\n- **تطبيقات أندرويد**: يتحول المشروع نفسه إلى تطبيق Flutter بملف APK موقّع يعمل بخدمات الموقع وحجوزاته.\n- **الهوية والحملات**: ثلاث أفكار للشعار مع سبب كل فكرة، ودليل هوية كامل، ومنشورات وإعلانات بلهجة العميل.\n- **أرصدة عادلة**: يُحجز أعلى سعر قبل البدء ويعود الفرق، والعملية الفاشلة مجانية، وسجل الأرصدة لا يُعدَّل.\n- **دفع حسب الدولة**: Paymob وPayTabs وStripe وPayPal في واجهة واحدة، مع إظهار الرسوم قبل الدفع.\n- **النشر** على عنوان جاهز أو نطاق العميل، مع تنزيل الكود كاملًا.",
                    'results' => "### ما تم بناؤه\n- موقع ولوحة عميل ولوحة إدارة بالعربية والإنجليزية\n- محرك بناء لمشاريع Laravel وPython وNode.js وHTML\n- تطبيقات تعمل صُنعت داخل المنصة، منها تطبيق حجز لصالون حيوانات أليفة بلوحة تحكمه، بُني في نحو تسع دقائق\n- تطبيقات أندرويد بـ Flutter ثُبّتت وجُرّبت على محاكي هاتف\n- اختبارات آلية للأموال والصلاحيات والبناء وكل الصفحات\n\n### حالة المشروع\nاكتمل الإصدار الأول واختُبر، ويجري تجهيزه للإطلاق. وجُرّبت بوابات الدفع في الوضع التجريبي.\n\nاللقطات من المنصة نفسها في بيئة تجريبية، والأنشطة الظاهرة فيها افتراضية.",
                    'key_facts' => [
                        ['label' => 'الفكرة', 'value' => 'من جملة واحدة إلى مشروع يعمل'],
                        ['label' => 'اللغات', 'value' => 'العربية أولًا، والإنجليزية'],
                        ['label' => 'الذكاء الاصطناعي', 'value' => 'Claude، ومزوّدون آخرون للوسائط'],
                        ['label' => 'التقنيات', 'value' => 'Laravel 13 · Next.js 16 · Python · Flutter'],
                    ],
                    'seo_title' => 'لوكينتو: منصة عربية لبناء المواقع بالذكاء الاصطناعي | دراسة حالة',
                    'seo_description' => 'كيف بنت CodeFanz منصة عربية تحوّل جملة واحدة إلى موقع مختبَر ولوحة تحكم وتطبيق أندرويد وهوية بصرية بالذكاء الاصطناعي.',
                ],
            ],
            [
                'slug' => 'gaming-digital-store',
                'ar_slug' => 'متجر-ألعاب-رقمي',
                'category' => 'e-commerce',
                'industry' => 'gaming-digital-goods',
                'type' => ProjectType::Ecommerce,
                'featured' => true,
                'technologies' => ['php', 'laravel', 'mysql', 'tailwindcss', 'flutter'],
                'services' => ['web-development', 'mobile-app-development', 'api-development', 'ecommerce-development'],
                'pages' => ['products' => ['product catalogue', 'كتالوج المنتجات']],
                'en' => [
                    'title' => 'Gaming Digital Store',
                    'summary' => 'A bilingual storefront for gift cards, game top-ups and subscriptions that delivers digital codes instantly, with multi-currency pricing, three payment gateways and a Flutter customer app.',
                    'challenge' => "Selling digital codes is not like shipping boxes. Every product has a region, a currency and a supplier behind it, and a code must reach the right customer the moment payment clears, without ever being exposed to anyone else.\n\nThe store also had to serve customers in many countries while supporting local payment in Egypt, in both English and Arabic.",
                    'solution' => "We built the store on Laravel 13 and organised the code by business domain: catalogue, payments, fulfilment, suppliers, affiliates, promotions, CMS and SEO.\n\n- **Catalogue** browsable by category, brand and platform, with search and an Arabic twin of every page under `/ar`.\n- **Checkout** with Stripe, PayPal and Paymob, and prices shown per country and currency.\n- **Digital fulfilment**: purchased codes stay sealed in the customer's account until they choose to reveal them.\n- **Customer account** with orders, wallet, wishlist and reviews.\n- **Growth tools**: affiliates, promotions, a blog and structured SEO.\n- A **Flutter customer app** that shares the same backend.",
                    'results' => "### What was delivered\n- English and Arabic storefront with full right-to-left layouts\n- Three payment gateways behind one checkout\n- Sealed digital-code delivery and a customer wallet\n- A domain-organised Laravel codebase ready for new suppliers and markets\n- Automation hooks (an MCP server and n8n workflows) for the operations team",
                    'key_facts' => [
                        ['label' => 'Platform', 'value' => 'Web store + Flutter app'],
                        ['label' => 'Languages', 'value' => 'English & Arabic'],
                        ['label' => 'Payments', 'value' => 'Stripe, PayPal, Paymob'],
                        ['label' => 'Stack', 'value' => 'Laravel 13 · Tailwind CSS 4 · MySQL'],
                    ],
                    'seo_title' => 'Gaming Digital Store: gift cards & top-ups | Case study',
                    'seo_description' => 'How CodeFanz built a bilingual gaming store that sells gift cards and top-ups, delivers sealed digital codes and takes Stripe, PayPal and Paymob payments.',
                ],
                'ar' => [
                    'title' => 'متجر ألعاب رقمي',
                    'summary' => 'متجر ثنائي اللغة لبطاقات الهدايا وشحن الألعاب والاشتراكات، يسلّم الأكواد الرقمية فور الدفع، مع تسعير بعدة عملات وثلاث بوابات دفع وتطبيق للعملاء مبني بـ Flutter.',
                    'challenge' => "بيع الأكواد الرقمية يختلف تمامًا عن شحن المنتجات. فلكل منتج منطقة وعملة ومورّد، ويجب أن يصل الكود إلى العميل الصحيح لحظة تأكيد الدفع دون أن يطّلع عليه أحد غيره.\n\nوكان على المتجر أن يخدم عملاء من دول كثيرة، وأن يدعم في الوقت نفسه وسائل الدفع المحلية في مصر، باللغتين العربية والإنجليزية.",
                    'solution' => "بنينا المتجر على Laravel 13 وقسّمنا الكود حسب مجالات العمل: الكتالوج، والمدفوعات، والتسليم، والموردين، والتسويق بالعمولة، والعروض، وإدارة المحتوى، وتحسين الظهور في محركات البحث.\n\n- **كتالوج** يمكن تصفّحه حسب الفئة والعلامة التجارية والمنصة، مع بحث سريع ونسخة عربية من كل صفحة تحت المسار `/ar`.\n- **إتمام شراء** عبر Stripe وPayPal وPaymob، مع عرض الأسعار حسب الدولة والعملة.\n- **تسليم رقمي** تبقى فيه الأكواد مختومة داخل حساب العميل حتى يختار كشفها.\n- **حساب للعميل** يضم الطلبات والمحفظة وقائمة الرغبات والتقييمات.\n- **أدوات نمو** تشمل التسويق بالعمولة والعروض والمدونة وبيانات SEO منظّمة.\n- **تطبيق للعملاء بـ Flutter** يعمل على الخادم نفسه.",
                    'results' => "### ما تم تسليمه\n- واجهة متجر بالعربية والإنجليزية مع تخطيط كامل من اليمين لليسار\n- ثلاث بوابات دفع خلف صفحة إتمام شراء واحدة\n- تسليم آمن للأكواد الرقمية ومحفظة للعميل\n- كود Laravel منظّم حسب مجالات العمل وجاهز لإضافة موردين وأسواق جديدة\n- أدوات أتمتة (خادم MCP وسير عمل n8n) لفريق التشغيل",
                    'key_facts' => [
                        ['label' => 'المنصة', 'value' => 'متجر ويب + تطبيق Flutter'],
                        ['label' => 'اللغات', 'value' => 'العربية والإنجليزية'],
                        ['label' => 'الدفع', 'value' => 'Stripe وPayPal وPaymob'],
                        ['label' => 'التقنيات', 'value' => 'Laravel 13 · Tailwind CSS 4 · MySQL'],
                    ],
                    'seo_title' => 'متجر ألعاب رقمي: بطاقات هدايا وشحن ألعاب | دراسة حالة',
                    'seo_description' => 'كيف بنت CodeFanz متجر ألعاب ثنائي اللغة يبيع بطاقات الهدايا وشحن الألعاب، ويسلّم الأكواد الرقمية بأمان، ويقبل الدفع عبر Stripe وPayPal وPaymob.',
                ],
            ],
            [
                'slug' => '3alraf',
                'featured' => true,
                'live_url' => 'https://3alraf.com',
                'ar_slug' => 'متجر-ع-الرف',
                'category' => 'e-commerce',
                'industry' => 'retail-ecommerce',
                'type' => ProjectType::Ecommerce,
                'technologies' => ['php', 'laravel', 'mysql', 'tailwindcss', 'javascript'],
                'services' => ['web-development', 'api-development', 'ai-integration', 'ecommerce-development'],
                'pages' => ['gift' => ['Gift Finder', 'باحث الهدايا'], 'brands' => ['brands directory', 'دليل الماركات']],
                'en' => [
                    'title' => '3alraf Online Store',
                    'summary' => 'An Arabic-first online shop for an Egyptian retailer, with a Gift Finder quiz, bundles, an affiliate programme, built-in inventory tools and a mobile API, all in Arabic and English.',
                    'challenge' => "The shop needed more than a product catalogue. Shoppers often arrive looking for a gift without knowing what to buy, the business wanted partners to promote products for a commission, and the team had to manage stock, suppliers and branches from the same system.\n\nEverything had to feel natural in Arabic first, with English as an equal second language.",
                    'solution' => "- **Storefront** with categories, brands, tags, search suggestions, bundles, wishlist, cart and a multi-step checkout with PDF invoices.\n- **Gift Finder**: a short quiz that suggests products within the shopper's budget, with shareable result links.\n- **Affiliate portal** with tiers, commissions, payouts and QR codes.\n- **Payments** prepared for cash on delivery, Paymob, Fawry and Stripe.\n- **Operations**: suppliers, purchase orders, stock transfers and adjustments, branches and expenses.\n- **Integrations**: WhatsApp messaging, Google sign-in, a mobile API and an integration API for other systems.\n- **AI tools** for product imagery, visual similarity search and marketing suggestions.",
                    'results' => "### What was delivered\n- Arabic-first storefront with language-prefixed URLs (`/ar`, `/en`)\n- Gift Finder quiz and bundles\n- An affiliate programme with its own portal\n- Inventory and purchasing tools in the same admin panel\n- A versioned mobile API for future apps",
                    'key_facts' => [
                        ['label' => 'Market', 'value' => 'Egypt'],
                        ['label' => 'Languages', 'value' => 'Arabic & English'],
                        ['label' => 'Platform', 'value' => 'Web store + mobile API'],
                        ['label' => 'Stack', 'value' => 'Laravel 13 · Tailwind CSS 4 · MySQL'],
                    ],
                    'seo_title' => '3alraf: an Arabic-first online store | Case study',
                    'seo_description' => 'An Arabic-first e-commerce store for Egypt with a Gift Finder quiz, bundles, an affiliate portal, inventory tools and a mobile API, built with Laravel 13.',
                ],
                'ar' => [
                    'title' => 'متجر ع الرف',
                    'summary' => 'متجر إلكتروني عربي أولًا لتاجر تجزئة في مصر، يضم باحثًا عن الهدايا وباقات منتجات وبرنامجًا للتسويق بالعمولة وأدوات للمخزون وواجهة API لتطبيقات الجوال، بالعربية والإنجليزية.',
                    'challenge' => "لم يكن المطلوب مجرد كتالوج منتجات. فكثير من الزوار يبحثون عن هدية دون أن يعرفوا ماذا يشترون، والنشاط التجاري أراد شركاء يروّجون للمنتجات مقابل عمولة، وفريق العمل يحتاج إلى إدارة المخزون والموردين والفروع من النظام نفسه.\n\nوكان لا بد أن تبدو التجربة طبيعية بالعربية أولًا، مع الإنجليزية لغةً ثانية بالمستوى نفسه.",
                    'solution' => "- **واجهة متجر** بالأقسام والماركات والوسوم واقتراحات البحث والباقات وقائمة الرغبات والسلة، وإتمام شراء على عدة خطوات مع فواتير PDF.\n- **باحث الهدايا**: أسئلة قصيرة تقترح منتجات ضمن ميزانية الزائر، مع رابط لمشاركة النتيجة.\n- **بوابة للمسوّقين بالعمولة** بمستويات وعمولات ومدفوعات ورموز QR.\n- **وسائل دفع** مجهّزة للدفع عند الاستلام وPaymob وفوري وStripe.\n- **أدوات تشغيل**: الموردون وأوامر الشراء وتحويلات المخزون وتسوياته والفروع والمصروفات.\n- **تكاملات**: رسائل واتساب، وتسجيل الدخول بحساب Google، وواجهة API للجوال، وواجهة تكامل للأنظمة الأخرى.\n- **أدوات ذكاء اصطناعي** لصور المنتجات والبحث بالصور المتشابهة والاقتراحات التسويقية.",
                    'results' => "### ما تم تسليمه\n- متجر عربي أولًا بروابط حسب اللغة (`/ar` و`/en`)\n- باحث الهدايا والباقات\n- برنامج تسويق بالعمولة ببوابة مستقلة\n- أدوات المخزون والمشتريات داخل لوحة التحكم نفسها\n- واجهة API بإصدارات لتطبيقات الجوال مستقبلًا",
                    'key_facts' => [
                        ['label' => 'السوق', 'value' => 'مصر'],
                        ['label' => 'اللغات', 'value' => 'العربية والإنجليزية'],
                        ['label' => 'المنصة', 'value' => 'متجر ويب + واجهة API للجوال'],
                        ['label' => 'التقنيات', 'value' => 'Laravel 13 · Tailwind CSS 4 · MySQL'],
                    ],
                    'seo_title' => 'متجر ع الرف: متجر إلكتروني عربي أولًا | دراسة حالة',
                    'seo_description' => 'متجر إلكتروني عربي أولًا في مصر يضم باحث الهدايا والباقات وبوابة للتسويق بالعمولة وأدوات للمخزون وواجهة API للجوال، مبني على Laravel 13.',
                ],
            ],
            [
                'slug' => 'mohaaseb',
                'ar_slug' => 'محاسب-نظام-erp-سحابي',
                'category' => 'saas',
                'industry' => 'accounting-erp',
                'type' => ProjectType::Saas,
                'technologies' => ['php', 'laravel', 'mysql', 'redis', 'tailwindcss', 'alpinejs'],
                'services' => ['web-development', 'api-development', 'saas-development'],
                'pages' => ['pricing' => ['pricing page', 'صفحة الأسعار']],
                'en' => [
                    'title' => 'Mohaaseb Cloud ERP',
                    'summary' => 'A multi-tenant cloud ERP for businesses in the Middle East: point of sale, purchasing, inventory, accounting, HR and bookings, unlocked by subscription plan, with a bilingual marketing site and self-service sign-up.',
                    'challenge' => "Small and mid-sized businesses in the region often run sales, stock, accounts and staff on separate tools that don't talk to each other, and many of those tools treat Arabic as an afterthought.\n\nMohaaseb had to give every company its own isolated workspace, let it start from the pricing page in minutes, and adapt to each country's tax and invoicing rules.",
                    'solution' => "- **A database per company** with stancl/tenancy; each tenant gets its own subdomain and data.\n- **Modules** for POS and sales, purchases, inventory, accounting, HR, contracting, bookings and reports, enabled by plan.\n- **Self-service sign-up** from the public site, with subdomain checks and online payment (Stripe, PayPal, Paymob).\n- **Country packs** for the chart of accounts and tax settings, with e-invoicing adapters planned per country.\n- **Employee portal** and an API for a mobile app.\n- **Audit trail**, backups and a media library built in.",
                    'results' => "### What was delivered\n- Bilingual marketing site with pricing, features, blog and FAQ\n- Sign-up and subscription checkout that provisions a tenant\n- Plan-based module access inside each tenant\n- Accounting, inventory and HR data in one system",
                    'key_facts' => [
                        ['label' => 'Model', 'value' => 'Multi-tenant SaaS'],
                        ['label' => 'Languages', 'value' => 'Arabic & English'],
                        ['label' => 'Modules', 'value' => 'POS, inventory, accounting, HR, bookings'],
                        ['label' => 'Stack', 'value' => 'Laravel 13 · Tailwind CSS 4 · MySQL · Redis'],
                    ],
                    'seo_title' => 'Mohaaseb: multi-tenant cloud ERP | Case study',
                    'seo_description' => 'A bilingual cloud ERP with POS, inventory, accounting, HR and bookings, a tenant per company and self-service sign-up, built by CodeFanz on Laravel 13.',
                ],
                'ar' => [
                    'title' => 'محاسب: نظام ERP سحابي',
                    'summary' => 'نظام ERP سحابي متعدد المستأجرين للشركات في الشرق الأوسط: نقاط البيع والمشتريات والمخزون والمحاسبة والموارد البشرية والحجوزات، تُفعَّل حسب باقة الاشتراك، مع موقع تعريفي ثنائي اللغة وتسجيل ذاتي.',
                    'challenge' => "كثير من الشركات الصغيرة والمتوسطة في المنطقة تدير المبيعات والمخزون والحسابات والموظفين بأدوات منفصلة لا تتواصل فيما بينها، وكثير من هذه الأدوات لا يعطي العربية حقّها.\n\nكان على «محاسب» أن يمنح كل شركة مساحة عمل معزولة خاصة بها، وأن يتيح لها البدء من صفحة الأسعار خلال دقائق، وأن يتكيّف مع قواعد الضرائب والفوترة في كل دولة.",
                    'solution' => "- **قاعدة بيانات مستقلة لكل شركة** باستخدام stancl/tenancy، ولكل شركة نطاق فرعي وبيانات خاصة بها.\n- **وحدات** لنقاط البيع والمبيعات والمشتريات والمخزون والمحاسبة والموارد البشرية والمقاولات والحجوزات والتقارير، تُفعَّل حسب الباقة.\n- **تسجيل ذاتي** من الموقع العام مع التحقق من النطاق الفرعي والدفع الإلكتروني (Stripe وPayPal وPaymob).\n- **حزم خاصة بكل دولة** لدليل الحسابات وإعدادات الضرائب، مع خطة لربط الفوترة الإلكترونية في كل دولة.\n- **بوابة للموظفين** وواجهة API لتطبيق جوال.\n- **سجل تدقيق** ونسخ احتياطي ومكتبة وسائط مدمجة.",
                    'results' => "### ما تم تسليمه\n- موقع تعريفي ثنائي اللغة يضم الأسعار والمزايا والمدونة والأسئلة الشائعة\n- تسجيل واشتراك إلكتروني ينشئ مساحة الشركة تلقائيًا\n- وحدات تُفعَّل حسب الباقة داخل كل مساحة\n- بيانات المحاسبة والمخزون والموارد البشرية في نظام واحد",
                    'key_facts' => [
                        ['label' => 'النموذج', 'value' => 'SaaS متعدد المستأجرين'],
                        ['label' => 'اللغات', 'value' => 'العربية والإنجليزية'],
                        ['label' => 'الوحدات', 'value' => 'نقاط البيع، المخزون، المحاسبة، الموارد البشرية، الحجوزات'],
                        ['label' => 'التقنيات', 'value' => 'Laravel 13 · Tailwind CSS 4 · MySQL · Redis'],
                    ],
                    'seo_title' => 'محاسب: نظام ERP سحابي متعدد المستأجرين | دراسة حالة',
                    'seo_description' => 'نظام ERP سحابي ثنائي اللغة يضم نقاط البيع والمخزون والمحاسبة والموارد البشرية والحجوزات، بمساحة مستقلة لكل شركة وتسجيل ذاتي، من تطوير CodeFanz.',
                ],
            ],
            [
                'slug' => 'hrm-plus',
                'featured' => true,
                'ar_slug' => 'منصة-hrm-plus-للموارد-البشرية',
                'category' => 'business-systems',
                'industry' => 'human-resources',
                'type' => ProjectType::Web,
                'technologies' => ['php', 'laravel', 'mysql', 'tailwindcss', 'flutter'],
                'services' => ['web-development', 'mobile-app-development', 'api-development'],
                'pages' => ['home' => ['admin dashboard', 'لوحة تحكم الإدارة'], 'employees' => ['employee directory', 'دليل الموظفين']],
                'en' => [
                    'title' => 'HRM Plus',
                    'summary' => 'A human-resources platform with an admin dashboard, an employee self-service portal and a Flutter employee app, covering attendance, leave, payroll, requests, performance and recruitment in Arabic and English.',
                    'challenge' => "HR teams juggle attendance devices, leave balances, payroll rules and a steady stream of employee requests. When all of that lives in spreadsheets and chat threads, managers lose visibility and employees wait for answers.\n\nThe platform had to give HR a single source of truth, let employees serve themselves, and stay flexible enough for company-specific rules.",
                    'solution' => "- **Admin dashboard** for attendance and scheduling, leave, payroll, HR requests, disciplinary records, performance, training, assets and announcements.\n- **Role-based access** with data scopes, so branch and department managers only see their own people.\n- **Employee portal** and a **Flutter app** for requests, balances and notifications.\n- **Reports** exported to PDF and Excel.\n- **Mobile API** documented with OpenAPI.\n- Fingerprint, face-verification and push integrations sit behind adapters, ready to connect to the devices a company uses.",
                    'results' => "### What was delivered\n- Arabic-first admin dashboard with English as a second language\n- A self-service portal and a Flutter app on one API\n- Payroll, leave and attendance in the same system\n- An extensive automated test suite for the backend and the app",
                    'key_facts' => [
                        ['label' => 'Platform', 'value' => 'Web dashboard + portal + Flutter app'],
                        ['label' => 'Languages', 'value' => 'Arabic & English'],
                        ['label' => 'Modules', 'value' => 'Attendance, leave, payroll, recruitment'],
                        ['label' => 'Stack', 'value' => 'Laravel 13 · Flutter · MySQL'],
                    ],
                    'seo_title' => 'HRM Plus: HR platform with an employee app | Case study',
                    'seo_description' => 'An Arabic-first HR platform with attendance, leave, payroll, recruitment, an employee portal and a Flutter app, built by CodeFanz on Laravel 13.',
                ],
                'ar' => [
                    'title' => 'منصة HRM Plus للموارد البشرية',
                    'summary' => 'منصة للموارد البشرية تضم لوحة تحكم للإدارة وبوابة خدمة ذاتية للموظفين وتطبيقًا للموظفين بـ Flutter، وتغطي الحضور والإجازات والرواتب والطلبات وتقييم الأداء والتوظيف بالعربية والإنجليزية.',
                    'challenge' => "تتعامل فرق الموارد البشرية مع أجهزة الحضور وأرصدة الإجازات وقواعد الرواتب وسيل لا يتوقف من طلبات الموظفين. وحين يتوزع كل ذلك بين جداول البيانات ومحادثات الدردشة، يفقد المديرون الرؤية الواضحة وينتظر الموظفون الردود طويلًا.\n\nكان المطلوب مرجعًا واحدًا موثوقًا لفريق الموارد البشرية، وخدمة ذاتية للموظفين، ومرونة تستوعب قواعد كل شركة.",
                    'solution' => "- **لوحة تحكم** للحضور والجداول والإجازات والرواتب وطلبات الموظفين والجزاءات والأداء والتدريب والعُهد والإعلانات.\n- **صلاحيات حسب الدور** مع نطاقات للبيانات، فلا يرى مدير الفرع أو القسم إلا موظفيه.\n- **بوابة للموظفين** و**تطبيق Flutter** للطلبات والأرصدة والإشعارات.\n- **تقارير** تُصدَّر بصيغتي PDF وExcel.\n- **واجهة API للجوال** موثّقة بمعيار OpenAPI.\n- تكاملات البصمة والتحقق بالوجه والإشعارات مبنية خلف محوّلات جاهزة للربط بالأجهزة التي تستخدمها الشركة.",
                    'results' => "### ما تم تسليمه\n- لوحة تحكم عربية أولًا مع الإنجليزية لغةً ثانية\n- بوابة خدمة ذاتية وتطبيق Flutter على واجهة API واحدة\n- الرواتب والإجازات والحضور في نظام واحد\n- مجموعة واسعة من الاختبارات الآلية للخادم والتطبيق",
                    'key_facts' => [
                        ['label' => 'المنصة', 'value' => 'لوحة تحكم + بوابة + تطبيق Flutter'],
                        ['label' => 'اللغات', 'value' => 'العربية والإنجليزية'],
                        ['label' => 'الوحدات', 'value' => 'الحضور، الإجازات، الرواتب، التوظيف'],
                        ['label' => 'التقنيات', 'value' => 'Laravel 13 · Flutter · MySQL'],
                    ],
                    'seo_title' => 'HRM Plus: منصة موارد بشرية مع تطبيق للموظفين | دراسة حالة',
                    'seo_description' => 'منصة موارد بشرية عربية أولًا تضم الحضور والإجازات والرواتب والتوظيف وبوابة للموظفين وتطبيق Flutter، من تطوير CodeFanz على Laravel 13.',
                ],
            ],
            [
                'slug' => 'coupixeg',
                'featured' => true,
                'live_url' => 'https://coupixeg.com',
                'ar_slug' => 'كوبيكسيج',
                'category' => 'e-commerce',
                'industry' => 'marketing-affiliates',
                'type' => ProjectType::Web,
                'technologies' => ['php', 'laravel', 'mysql', 'redis', 'tailwindcss', 'javascript'],
                'services' => ['web-development', 'api-development', 'ai-integration'],
                'pages' => ['coupons' => ['coupons listing', 'صفحة الكوبونات'], 'stores' => ['stores A–Z', 'دليل المتاجر']],
                'en' => [
                    'title' => 'Coupixeg',
                    'summary' => 'A coupon and deals site for shoppers in Egypt that aggregates offers from affiliate networks, tracks every outbound click and gives the editorial team SEO and analytics tools in one dashboard.',
                    'challenge' => 'Coupon sites live or die on freshness and trust: expired codes frustrate shoppers, and every click has to be attributed to the right network to earn a commission. The team also needed to publish quickly and see which pages bring traffic.',
                    'solution' => "- **Storefront** with stores A–Z, coupons, deals, trending and exclusive offers, categories and a blog.\n- **Coupon reveal and copy**, “did it work?” voting, problem reports, saved coupons and favourite stores.\n- **Tracked redirects** with background click logging and daily stats.\n- **Affiliate network sync**, including an Awin adapter and feed imports.\n- **SEO and analytics**: sitemaps, redirects, and Google Search Console and GA4 metrics in the admin.\n- **Newsletter** with double opt-in, a REST API and an MCP server for automation.",
                    'results' => "### What was delivered\n- Fast server-rendered storefront with plain JavaScript\n- Click tracking and affiliate attribution pipeline\n- Arabic and English admin dashboard for the editorial team\n- Automation through n8n workflows and MCP tools",
                    'key_facts' => [
                        ['label' => 'Market', 'value' => 'Egypt'],
                        ['label' => 'Storefront', 'value' => 'English'],
                        ['label' => 'Admin', 'value' => 'Arabic & English'],
                        ['label' => 'Stack', 'value' => 'Laravel 13 · Tailwind CSS 4 · MySQL · Redis'],
                    ],
                    'seo_title' => 'Coupixeg: coupons & affiliate deals site | Case study',
                    'seo_description' => 'A coupon and deals platform for Egypt with affiliate network sync, tracked redirects, voting on codes and built-in SEO analytics, built by CodeFanz.',
                ],
                'ar' => [
                    'title' => 'كوبيكسيج',
                    'summary' => 'موقع كوبونات وعروض للمتسوقين في مصر يجمع العروض من شبكات التسويق بالعمولة، ويتتبّع كل نقرة خارجية، ويمنح فريق التحرير أدوات SEO وتحليلات في لوحة تحكم واحدة.',
                    'challenge' => 'نجاح مواقع الكوبونات يعتمد على حداثة العروض وثقة الزوار؛ فالكود المنتهي يُحبط المتسوق، وكل نقرة يجب أن تُنسب إلى الشبكة الصحيحة لتُحتسب العمولة. كما احتاج الفريق إلى النشر بسرعة ومعرفة الصفحات التي تجلب الزيارات.',
                    'solution' => "- **واجهة الموقع**: المتاجر من الألف إلى الياء، والكوبونات، والعروض، والأكثر رواجًا، والعروض الحصرية، والأقسام، والمدونة.\n- **كشف الكود ونسخه**، والتصويت على نجاحه، والإبلاغ عن المشكلات، وحفظ الكوبونات والمتاجر المفضلة.\n- **روابط خروج متتبَّعة** مع تسجيل النقرات في الخلفية وإحصاءات يومية.\n- **مزامنة شبكات التسويق بالعمولة**، ومنها محوّل لشبكة Awin واستيراد ملفات العروض.\n- **SEO وتحليلات**: خرائط الموقع والتحويلات ومؤشرات Google Search Console وGA4 داخل لوحة التحكم.\n- **نشرة بريدية** بتأكيد مزدوج، وواجهة REST API، وخادم MCP للأتمتة.",
                    'results' => "### ما تم تسليمه\n- واجهة سريعة تُعرض من الخادم مع JavaScript خفيف\n- مسار متكامل لتتبع النقرات ونسب العمولات\n- لوحة تحكم بالعربية والإنجليزية لفريق التحرير\n- أتمتة عبر سير عمل n8n وأدوات MCP",
                    'key_facts' => [
                        ['label' => 'السوق', 'value' => 'مصر'],
                        ['label' => 'واجهة الموقع', 'value' => 'الإنجليزية'],
                        ['label' => 'لوحة التحكم', 'value' => 'العربية والإنجليزية'],
                        ['label' => 'التقنيات', 'value' => 'Laravel 13 · Tailwind CSS 4 · MySQL · Redis'],
                    ],
                    'seo_title' => 'كوبيكسيج: موقع كوبونات وعروض | دراسة حالة',
                    'seo_description' => 'منصة كوبونات وعروض في مصر تزامن شبكات التسويق بالعمولة وتتتبع النقرات وتتيح التصويت على الأكواد مع تحليلات SEO مدمجة، من تطوير CodeFanz.',
                ],
            ],
            [
                'slug' => 'marketx',
                'ar_slug' => 'ماركت-إكس',
                'category' => 'marketplaces',
                'industry' => 'retail-ecommerce',
                'type' => ProjectType::Ecommerce,
                'pages' => ['storefront' => ['storefront', 'واجهة المتجر'], 'shipping' => ['shipping dashboard', 'لوحة الشحن']],
                'technologies' => ['php', 'laravel', 'mysql', 'redis', 'nextjs', 'react', 'typescript', 'flutter'],
                'services' => ['web-development', 'mobile-app-development', 'api-development', 'ecommerce-development'],
                'en' => [
                    'title' => 'MarketX',
                    'summary' => 'A multi-market commerce and services platform for eight countries: shopping, deals and gift cards alongside travel, property, classifieds and live media, with dedicated panels for partners, marketers, couriers and agencies.',
                    'challenge' => 'The goal was one platform where customers in eight Gulf and Arab markets can shop, book and browse services, while partners, marketers, delivery agents, carriers and travel agencies each work in their own tools. Every market has its own language, currency and payment providers.',
                    'solution' => "- **A central database plus one database per country**, so each market scales and complies independently.\n- **Business domains** for catalogue, cart, orders, payments, finance, marketers, campaigns, classifieds, travel, real estate, live media, advertising, gift cards, membership, delivery and warranty.\n- **Double-entry ledger and wallets** behind a payment-gateway contract with Thawani, Tabby and Tamara.\n- **Six role panels**: admin, partner, marketer, delivery, carrier and travel agency.\n- **Next.js 16 website** with market-and-language URLs such as `/uae-en` and `/uae-ar`.\n- Flutter app projects for the different roles in the same codebase.",
                    'results' => "### Status\nThe backend domains, role panels and automated test suite are in place, and the customer website is built on Next.js. The platform is being delivered in phases.",
                    'key_facts' => [
                        ['label' => 'Markets', 'value' => '8 countries'],
                        ['label' => 'Languages', 'value' => 'Arabic & English'],
                        ['label' => 'Payments', 'value' => 'Thawani, Tabby, Tamara'],
                        ['label' => 'Stack', 'value' => 'Laravel 13 · Next.js 16 · MySQL'],
                    ],
                    'seo_title' => 'MarketX: multi-market commerce platform | Case study',
                    'seo_description' => 'An eight-market commerce and services platform with per-country databases, a double-entry ledger, six role panels and a Next.js website, built by CodeFanz.',
                ],
                'ar' => [
                    'title' => 'ماركت إكس',
                    'summary' => 'منصة تجارة وخدمات متعددة الأسواق في ثماني دول: التسوق والعروض وبطاقات الهدايا إلى جانب السفر والعقارات والإعلانات المبوبة والبث المباشر، مع لوحات مخصصة للشركاء والمسوّقين والمندوبين والوكالات.',
                    'challenge' => 'كان الهدف منصة واحدة يتسوّق فيها العملاء في ثمانية أسواق خليجية وعربية ويحجزون الخدمات ويتصفحونها، بينما يعمل الشركاء والمسوّقون ومندوبو التوصيل وشركات الشحن ووكالات السفر كلٌّ بأدواته الخاصة. ولكل سوق لغته وعملته ومزوّدو الدفع فيه.',
                    'solution' => "- **قاعدة بيانات مركزية وقاعدة لكل دولة**، ليتوسع كل سوق ويلتزم بأنظمته على حدة.\n- **مجالات عمل** للكتالوج والسلة والطلبات والمدفوعات والمالية والمسوّقين والحملات والإعلانات المبوبة والسفر والعقارات والبث المباشر والإعلانات وبطاقات الهدايا والعضويات والتوصيل والضمان.\n- **دفتر قيود مزدوج ومحافظ** خلف واجهة موحدة لبوابات الدفع مع ثواني وتابي وتمارا.\n- **ست لوحات حسب الدور**: الإدارة، والشركاء، والمسوّقون، والتوصيل، والشحن، ووكالات السفر.\n- **موقع مبني بـ Next.js 16** بروابط تجمع السوق واللغة مثل `/uae-en` و`/uae-ar`.\n- مشاريع تطبيقات Flutter للأدوار المختلفة ضمن الكود نفسه.",
                    'results' => "### حالة المشروع\nاكتملت مجالات الخادم ولوحات الأدوار ومجموعة الاختبارات الآلية، وموقع العملاء مبني على Next.js. ويجري تسليم المنصة على مراحل.",
                    'key_facts' => [
                        ['label' => 'الأسواق', 'value' => '8 دول'],
                        ['label' => 'اللغات', 'value' => 'العربية والإنجليزية'],
                        ['label' => 'الدفع', 'value' => 'ثواني وتابي وتمارا'],
                        ['label' => 'التقنيات', 'value' => 'Laravel 13 · Next.js 16 · MySQL'],
                    ],
                    'seo_title' => 'ماركت إكس: منصة تجارة متعددة الأسواق | دراسة حالة',
                    'seo_description' => 'منصة تجارة وخدمات في ثمانية أسواق بقاعدة بيانات لكل دولة ودفتر قيود مزدوج وست لوحات للأدوار وموقع مبني بـ Next.js، من تطوير CodeFanz.',
                ],
            ],
            [
                'slug' => 'nawy-marketplace',
                'ar_slug' => 'ناوي-سوق-إلكتروني-متعدد-البائعين',
                'category' => 'marketplaces',
                'industry' => 'retail-ecommerce',
                'type' => ProjectType::Ecommerce,
                'featured' => true,
                'technologies' => ['php', 'laravel', 'mysql', 'redis', 'nextjs', 'react', 'typescript', 'tailwindcss', 'flutter'],
                'services' => ['web-development', 'mobile-app-development', 'api-development', 'ecommerce-development'],
                'pages' => ['storefront' => ['product page', 'صفحة المنتج'], 'vendors' => ['vendors management', 'إدارة البائعين']],
                'en' => [
                    'title' => 'Nawy Marketplace',
                    'summary' => 'A multi-vendor, multi-country marketplace that brings shops, classifieds, travel packages and affiliate marketing together, with an Arabic and English storefront and a separate dashboard for admins, vendors, carriers, travel agencies and marketers.',
                    'challenge' => 'A marketplace has many parties with different needs: shoppers want one cart across several sellers, vendors want to run their own shop, carriers need assignments and proof of delivery, and the owner needs commissions, payouts and reports in more than one country and currency. Classifieds and travel add contracts and approvals on top of normal orders.',
                    'solution' => "- **Next.js storefront** in Arabic and English with rich product pages, standard and express delivery options, deals, classifieds, travel packages and live streams.\n- **One order, many vendors**: a main order split into a sub-order per seller, each with its own shipping deadline and status.\n- **Five role dashboards**: admin, vendor, carrier, travel agency and marketer, each with its own navigation and permissions.\n- **Finance**: commissions, vendor payouts, wallets, a general ledger and per-country financial reports.\n- **Marketing tools**: coupons, banners, flash sales, paid ads and gift cards.\n- **Digital contracts** for vendors and classified listings, with approval before anything goes live.",
                    'results' => "### What was delivered\n- Arabic and English storefront with multi-seller orders\n- Admin, vendor, carrier, travel-agency and marketer dashboards\n- Delivery assignments with a live map and agents\n- Commissions, payouts, wallets and a ledger\n- Classifieds, travel packages, coupons and flash sales\n\nThe screenshots come from a demo environment with fictional data and brands.",
                    'key_facts' => [
                        ['label' => 'Model', 'value' => 'Multi-vendor, multi-country'],
                        ['label' => 'Languages', 'value' => 'Arabic & English'],
                        ['label' => 'Dashboards', 'value' => 'Admin, vendor, carrier, travel, marketer'],
                        ['label' => 'Stack', 'value' => 'Laravel 13 · Next.js 16 · MySQL'],
                    ],
                    'seo_title' => 'Nawy: multi-vendor marketplace platform | Case study',
                    'seo_description' => 'A multi-vendor, multi-country marketplace with classifieds, travel packages, commissions and five role dashboards, built with Laravel 13 and Next.js by CodeFanz.',
                ],
                'ar' => [
                    'title' => 'ناوي: سوق إلكتروني متعدد البائعين',
                    'summary' => 'سوق إلكتروني متعدد البائعين والدول يجمع المتاجر والإعلانات المبوبة وباقات السفر والتسويق بالعمولة، بمتجر عربي وإنجليزي ولوحة تحكم مستقلة للإدارة والبائعين وشركات الشحن ووكالات السفر والمسوّقين.',
                    'challenge' => 'في السوق الإلكتروني أطراف كثيرة باحتياجات مختلفة: المشتري يريد سلة واحدة من عدة بائعين، والبائع يريد إدارة متجره بنفسه، وشركة الشحن تحتاج تعيينات وإثبات تسليم، وصاحب المنصة يحتاج عمولات ومدفوعات وتقارير في أكثر من دولة وعملة. وتضيف الإعلانات المبوبة والسفر عقودًا وموافقات فوق الطلبات المعتادة.',
                    'solution' => "- **متجر Next.js** بالعربية والإنجليزية بصفحات منتج غنية وخيارات توصيل قياسي وسريع وعروض وإعلانات مبوبة وباقات سفر وبث مباشر.\n- **طلب واحد وعدة بائعين**: طلب رئيسي يُقسَّم إلى طلب فرعي لكل بائع بمهلة شحن وحالة مستقلة.\n- **خمس لوحات للأدوار**: الإدارة والبائع وشركة الشحن ووكالة السفر والمسوّق، لكلٍّ قوائمه وصلاحياته.\n- **المالية**: عمولات ومدفوعات للبائعين ومحافظ ودفتر أستاذ وتقارير مالية لكل دولة.\n- **أدوات التسويق**: كوبونات وبانرات وعروض فلاش وإعلانات مدفوعة وبطاقات هدايا.\n- **عقود رقمية** للبائعين والإعلانات المبوبة، مع موافقة قبل النشر.",
                    'results' => "### ما تم تسليمه\n- متجر بالعربية والإنجليزية بطلبات متعددة البائعين\n- لوحات الإدارة والبائع وشركة الشحن ووكالة السفر والمسوّق\n- تعيينات توصيل بخريطة مباشرة ومناديب\n- عمولات ومدفوعات ومحافظ ودفتر أستاذ\n- إعلانات مبوبة وباقات سفر وكوبونات وعروض فلاش\n\nاللقطات من بيئة تجريبية ببيانات وعلامات تجارية افتراضية.",
                    'key_facts' => [
                        ['label' => 'النموذج', 'value' => 'متعدد البائعين والدول'],
                        ['label' => 'اللغات', 'value' => 'العربية والإنجليزية'],
                        ['label' => 'اللوحات', 'value' => 'إدارة وبائع وشحن وسفر ومسوّق'],
                        ['label' => 'التقنيات', 'value' => 'Laravel 13 · Next.js 16 · MySQL'],
                    ],
                    'seo_title' => 'ناوي: منصة سوق إلكتروني متعدد البائعين | دراسة حالة',
                    'seo_description' => 'سوق إلكتروني متعدد البائعين والدول بإعلانات مبوبة وباقات سفر وعمولات وخمس لوحات للأدوار، مبني بـ Laravel 13 وNext.js من CodeFanz.',
                ],
            ],
            [
                'slug' => 'boxcards',
                'ar_slug' => 'بوكسكاردز',
                'category' => 'e-commerce',
                'industry' => 'gaming-digital-goods',
                'type' => ProjectType::Ecommerce,
                'technologies' => ['php', 'laravel', 'mysql', 'tailwindcss', 'flutter'],
                'services' => ['web-development', 'mobile-app-development', 'api-development', 'ecommerce-development'],
                'pages' => ['catalogue' => ['gift card catalogue', 'كتالوج بطاقات الهدايا'], 'orders' => ['orders management', 'إدارة الطلبات']],
                'en' => [
                    'title' => 'Boxcards',
                    'summary' => 'A store for gift cards and game top-ups with an admin dashboard and a Flutter app on the same backend: browse by category and region, pay with a wallet or card, and receive the code instantly.',
                    'challenge' => "Gift cards and game credit sell fast and are easy to abuse. The store had to show only what is available in the buyer's region, deliver codes the moment payment clears, keep stock and suppliers in sync, and give the team clear control over orders, payments and permissions.",
                    'solution' => "- **Storefront** with a catalogue by category and region, product pages with denominations, a cart and a secure checkout.\n- **Customer account and wallet** with order history and balance.\n- **Admin dashboard** with sales and revenue indicators, order tracking from payment to delivery, and card-code stock.\n- **Payments** through several gateways, including Stripe, with transaction records and refunds.\n- **Suppliers and catalogue** management, and roles and permissions for the team.\n- **Flutter app** on the same API, so the web and mobile stores never drift apart.",
                    'results' => "### What was delivered\n- Arabic and English storefront with a gift-card catalogue\n- Instant code delivery after payment\n- Admin dashboard with orders, payments, suppliers and roles\n- A Flutter app on the same backend\n\nThe screenshots come from a demo environment with fictional data.",
                    'key_facts' => [
                        ['label' => 'Platform', 'value' => 'Web store + Flutter app'],
                        ['label' => 'Languages', 'value' => 'Arabic & English'],
                        ['label' => 'Payments', 'value' => 'Stripe and more'],
                        ['label' => 'Stack', 'value' => 'Laravel 13 · Flutter · MySQL'],
                    ],
                    'seo_title' => 'Boxcards: gift card & game top-up store | Case study',
                    'seo_description' => 'A gift card and game top-up store with instant code delivery, an admin dashboard and a Flutter app, built with Laravel 13 by CodeFanz.',
                ],
                'ar' => [
                    'title' => 'بوكسكاردز',
                    'summary' => 'متجر لبطاقات الهدايا وشحن الألعاب بلوحة إدارة وتطبيق Flutter على نفس الخادم: تصفّح حسب الفئة والمنطقة، وادفع بالمحفظة أو البطاقة، واستلم الكود فورًا.',
                    'challenge' => 'بطاقات الهدايا ورصيد الألعاب تُباع بسرعة ويسهل إساءة استخدامها. كان على المتجر أن يعرض فقط ما يتوفر في منطقة المشتري، ويسلّم الأكواد لحظة نجاح الدفع، ويُبقي المخزون والموردين متزامنين، ويمنح الفريق تحكمًا واضحًا في الطلبات والمدفوعات والصلاحيات.',
                    'solution' => "- **متجر** بكتالوج حسب الفئة والمنطقة وصفحات منتج بفئات الأسعار وسلة وإتمام شراء آمن.\n- **حساب العميل والمحفظة** مع سجل الطلبات والرصيد.\n- **لوحة إدارة** بمؤشرات المبيعات والإيرادات ومتابعة الطلب من الدفع حتى التسليم ومخزون الأكواد.\n- **مدفوعات** عبر عدة بوابات منها Stripe، مع سجل المعاملات والاسترداد.\n- **إدارة الموردين والكتالوج**، وأدوار وصلاحيات للفريق.\n- **تطبيق Flutter** على نفس واجهة API فلا يختلف المتجر على الويب عن الجوال.",
                    'results' => "### ما تم تسليمه\n- متجر بالعربية والإنجليزية بكتالوج بطاقات هدايا\n- تسليم فوري للأكواد بعد الدفع\n- لوحة إدارة للطلبات والمدفوعات والموردين والأدوار\n- تطبيق Flutter على نفس الخادم\n\nاللقطات من بيئة تجريبية ببيانات افتراضية.",
                    'key_facts' => [
                        ['label' => 'المنصة', 'value' => 'متجر ويب + تطبيق Flutter'],
                        ['label' => 'اللغات', 'value' => 'العربية والإنجليزية'],
                        ['label' => 'الدفع', 'value' => 'Stripe وغيرها'],
                        ['label' => 'التقنيات', 'value' => 'Laravel 13 · Flutter · MySQL'],
                    ],
                    'seo_title' => 'بوكسكاردز: متجر بطاقات هدايا وشحن ألعاب | دراسة حالة',
                    'seo_description' => 'متجر بطاقات هدايا وشحن ألعاب بتسليم فوري للأكواد ولوحة إدارة وتطبيق Flutter، مبني بـ Laravel 13 من CodeFanz.',
                ],
            ],
            [
                'slug' => 'tiremax',
                'ar_slug' => 'تايرماكس',
                'category' => 'e-commerce',
                'industry' => 'retail-ecommerce',
                'type' => ProjectType::Ecommerce,
                'technologies' => ['php', 'laravel', 'mysql', 'nextjs', 'react', 'tailwindcss', 'flutter'],
                'services' => ['web-development', 'mobile-app-development', 'api-development', 'ecommerce-development'],
                'pages' => ['catalogue' => ['tyre catalogue', 'كتالوج الإطارات'], 'booking' => ['service booking', 'حجز الصيانة']],
                'en' => [
                    'title' => 'TireMax',
                    'summary' => 'An e-commerce platform for tyres and batteries with maintenance booking across several branches: a Next.js store, a Flutter app and an Arabic admin dashboard on one Laravel API.',
                    'challenge' => 'Buying a tyre is a fitment problem: the right size for the right vehicle. The business also wanted to sell batteries, book installation and maintenance at a branch with limited capacity, and run offers, all from one place and on both web and mobile.',
                    'solution' => "- **Catalogue** of tyres and batteries with filters, search and detailed product pages including installation information.\n- **Vehicles and sizes**: products linked to the vehicles they fit, so customers find the right size.\n- **Service booking** by branch, date and capacity, with branch hours and services.\n- **Offers**: coupons and flash discounts, plus articles that help customers choose.\n- **Admin dashboard** in Arabic for products, orders, bookings, branches and offers, with sales and order indicators.\n- **Flutter app** and **Next.js store** on the same Laravel API with token-based authentication.",
                    'results' => "### What was delivered\n- A Next.js store, a Flutter app and an Arabic admin dashboard\n- Fitment-based product search by vehicle and size\n- Branch maintenance booking with capacity\n- Coupons, flash offers and articles\n\nThe screenshots come from a demo environment with fictional brands and data.",
                    'key_facts' => [
                        ['label' => 'Platform', 'value' => 'Next.js store + Flutter app'],
                        ['label' => 'Booking', 'value' => 'Branches, dates and capacity'],
                        ['label' => 'Admin', 'value' => 'Arabic dashboard'],
                        ['label' => 'Stack', 'value' => 'Laravel 13 · Next.js · Flutter · MySQL'],
                    ],
                    'seo_title' => 'TireMax: tyre & battery store with booking | Case study',
                    'seo_description' => 'A tyre and battery e-commerce platform with fitment search, branch maintenance booking, a Flutter app and an Arabic admin dashboard, built by CodeFanz.',
                ],
                'ar' => [
                    'title' => 'تايرماكس',
                    'summary' => 'منصة تجارة إلكترونية للإطارات والبطاريات مع حجز الصيانة في عدة فروع: متجر Next.js وتطبيق Flutter ولوحة إدارة عربية على واجهة Laravel API واحدة.',
                    'challenge' => 'شراء الإطار مسألة مقاس: المقاس الصحيح للمركبة الصحيحة. كما أرادت الشركة بيع البطاريات وحجز التركيب والصيانة في فرع بسعة محدودة وإدارة العروض، من مكان واحد وعلى الويب والجوال.',
                    'solution' => "- **كتالوج** للإطارات والبطاريات بفلاتر وبحث وصفحات منتج تفصيلية تشمل معلومات التركيب.\n- **المركبات والمقاسات**: ربط المنتجات بالمركبات المناسبة ليجد العميل المقاس الصحيح.\n- **حجز الصيانة** حسب الفرع والموعد والسعة، مع مواعيد الفروع وخدماتها.\n- **العروض**: كوبونات وتخفيضات خاطفة، ومقالات تساعد العميل على الاختيار.\n- **لوحة إدارة** بالعربية للمنتجات والطلبات والحجوزات والفروع والعروض، بمؤشرات المبيعات والطلبات.\n- **تطبيق Flutter** و**متجر Next.js** على نفس واجهة Laravel API بمصادقة بالرموز.",
                    'results' => "### ما تم تسليمه\n- متجر Next.js وتطبيق Flutter ولوحة إدارة بالعربية\n- بحث بالمركبة والمقاس\n- حجز صيانة في الفروع بحسب السعة\n- كوبونات وعروض خاطفة ومقالات\n\nاللقطات من بيئة تجريبية بعلامات تجارية وبيانات افتراضية.",
                    'key_facts' => [
                        ['label' => 'المنصة', 'value' => 'متجر Next.js + تطبيق Flutter'],
                        ['label' => 'الحجز', 'value' => 'فروع ومواعيد وسعة'],
                        ['label' => 'الإدارة', 'value' => 'لوحة عربية'],
                        ['label' => 'التقنيات', 'value' => 'Laravel 13 · Next.js · Flutter · MySQL'],
                    ],
                    'seo_title' => 'تايرماكس: متجر إطارات وبطاريات مع حجز صيانة | دراسة حالة',
                    'seo_description' => 'منصة تجارة إلكترونية للإطارات والبطاريات ببحث حسب المركبة وحجز صيانة في الفروع وتطبيق Flutter ولوحة إدارة عربية، من تطوير CodeFanz.',
                ],
            ],
            [
                'slug' => 'sharm-station',
                'ar_slug' => 'شرم-ستيشن',
                'category' => 'booking-platforms',
                'industry' => 'travel-tourism',
                'type' => ProjectType::Web,
                'pages' => ['trips' => ['trips catalogue', 'كتالوج الرحلات'], 'bookings' => ['bookings management', 'إدارة الحجوزات']],
                'technologies' => ['php', 'laravel', 'mysql', 'tailwindcss', 'nextjs', 'react', 'typescript'],
                'services' => ['web-development', 'api-development', 'ai-integration'],
                'en' => [
                    'title' => 'Sharm Station',
                    'summary' => 'A travel-booking platform for visitors to Sharm El-Sheikh: day trips, Nile trips, packages, airport transfers and accommodation, with seasonal and nationality-based pricing and a partner portal. The customer site runs in English and Italian.',
                    'challenge' => 'Tour operators price the same trip differently by season and by the traveller\'s nationality, rooms need up-to-date availability, and partners expect their commission without spreadsheets. Visitors, meanwhile, want to book in their own language and pay the way they are used to.',
                    'solution' => "- **Five services** in one site: trips, Nile trips, packages, airport transfers, and accommodation with buildings and rooms.\n- **Pricing engine** with seasonal prices, nationality groups, child policies, add-ons and coupons.\n- **Room availability** with an iCal export for external calendars.\n- **Partner portal** with per-category commissions.\n- **Payments**: Stripe-ready, plus bank transfer and InstaPay with payment-proof upload.\n- **Next.js 16 customer site** in English and Italian with Google reviews, blog and FAQ, and a Laravel admin with two-factor sign-in.",
                    'results' => "### What was delivered\n- Laravel 13 API and admin dashboard\n- Next.js customer website with language-prefixed URLs\n- Pricing rules that handle seasons and nationalities\n- Partner commissions and booking management in one place",
                    'key_facts' => [
                        ['label' => 'Destination', 'value' => 'Sharm El-Sheikh, Egypt'],
                        ['label' => 'Customer site', 'value' => 'English & Italian'],
                        ['label' => 'Services', 'value' => 'Trips, transfers, stays, packages'],
                        ['label' => 'Stack', 'value' => 'Laravel 13 · Next.js 16 · MySQL'],
                    ],
                    'seo_title' => 'Sharm Station: travel booking platform | Case study',
                    'seo_description' => 'A Sharm El-Sheikh booking platform for trips, Nile trips, transfers and stays, with seasonal and nationality pricing and a partner portal. Laravel + Next.js.',
                ],
                'ar' => [
                    'title' => 'شرم ستيشن',
                    'summary' => 'منصة حجز سياحي لزوار شرم الشيخ: رحلات يومية ورحلات نيلية وباقات وتنقلات من المطار وإليه وأماكن إقامة، مع تسعير حسب الموسم والجنسية وبوابة للشركاء. موقع العملاء متاح بالإنجليزية والإيطالية.',
                    'challenge' => 'يسعّر منظمو الرحلات الرحلة نفسها بأسعار مختلفة حسب الموسم وجنسية المسافر، وتحتاج الغرف إلى إتاحة محدّثة باستمرار، ويتوقع الشركاء عمولاتهم دون جداول بيانات. أما الزوار فيريدون الحجز بلغتهم والدفع بالطريقة التي اعتادوها.',
                    'solution' => "- **خمس خدمات** في موقع واحد: الرحلات، والرحلات النيلية، والباقات، والتنقلات من المطار وإليه، وأماكن الإقامة بمبانيها وغرفها.\n- **محرك تسعير** للأسعار الموسمية ومجموعات الجنسيات وسياسات الأطفال والإضافات والكوبونات.\n- **إتاحة الغرف** مع تصدير بصيغة iCal للتقاويم الخارجية.\n- **بوابة للشركاء** بعمولات حسب الفئة.\n- **الدفع**: جاهزية لـ Stripe، إضافة إلى التحويل البنكي وإنستاباي مع رفع إثبات الدفع.\n- **موقع للعملاء بـ Next.js 16** بالإنجليزية والإيطالية، مع تقييمات Google والمدونة والأسئلة الشائعة، ولوحة إدارة Laravel بتسجيل دخول بخطوتين.",
                    'results' => "### ما تم تسليمه\n- واجهة API ولوحة إدارة على Laravel 13\n- موقع للعملاء بـ Next.js بروابط حسب اللغة\n- قواعد تسعير تراعي المواسم والجنسيات\n- عمولات الشركاء وإدارة الحجوزات في مكان واحد",
                    'key_facts' => [
                        ['label' => 'الوجهة', 'value' => 'شرم الشيخ، مصر'],
                        ['label' => 'موقع العملاء', 'value' => 'الإنجليزية والإيطالية'],
                        ['label' => 'الخدمات', 'value' => 'رحلات، تنقلات، إقامة، باقات'],
                        ['label' => 'التقنيات', 'value' => 'Laravel 13 · Next.js 16 · MySQL'],
                    ],
                    'seo_title' => 'شرم ستيشن: منصة حجز رحلات سياحية | دراسة حالة',
                    'seo_description' => 'منصة حجز في شرم الشيخ للرحلات اليومية والنيلية والتنقلات والإقامة، بتسعير حسب الموسم والجنسية وبوابة للشركاء، مبنية على Laravel وNext.js.',
                ],
            ],
            [
                'slug' => 'delivery-plus',
                'ar_slug' => 'دليفري-بلس',
                'category' => 'marketplaces',
                'industry' => 'logistics-mobility',
                'type' => ProjectType::Web,
                'pages' => ['trips' => ['trips monitoring', 'متابعة الرحلات'], 'pricing' => ['pricing zones', 'التسعير والمناطق']],
                'technologies' => ['php', 'laravel', 'mysql', 'tailwindcss', 'javascript'],
                'services' => ['web-development', 'api-development'],
                'en' => [
                    'title' => 'Delivery Plus',
                    'summary' => 'A ride-hailing and goods-delivery platform for Egypt where riders propose a fare and drivers accept or counter-offer, for vehicles from tuk-tuks to heavy trucks. The backend, admin dashboard and mobile API are built; the app is in progress.',
                    'challenge' => 'Fixed fares don\'t fit every trip: a tuk-tuk ride across a neighbourhood and a truck move across the city follow very different economics. The platform needed fair negotiation between riders and drivers, live tracking, and the controls an operations team needs to keep the service safe.',
                    'solution' => "- **Fare bidding**: riders suggest a price, drivers accept or send a counter-bid.\n- **Ten vehicle types**, from tuk-tuk to heavy truck, each with its own pricing.\n- **Dispatch and live location** for trips, with a full status log.\n- **Zones and surge rules**, wallets, ratings and cancellation reasons.\n- **Driver onboarding** with document requirements per vehicle type.\n- **Arabic-first admin dashboard** (right-to-left) with English, and versioned rider and driver APIs with realtime events.",
                    'results' => "### Status\nThe backend, admin dashboard and rider and driver APIs are built and tested. The shared Flutter app is the next phase.",
                    'key_facts' => [
                        ['label' => 'Market', 'value' => 'Egypt'],
                        ['label' => 'Languages', 'value' => 'Arabic & English'],
                        ['label' => 'Model', 'value' => 'Fare bidding'],
                        ['label' => 'Stack', 'value' => 'Laravel 13 · Reverb · MySQL'],
                    ],
                    'seo_title' => 'Delivery Plus: fare-bidding ride & delivery app | Case study',
                    'seo_description' => 'A ride-hailing and goods-delivery platform for Egypt with fare bidding, ten vehicle types, live tracking, zones and wallets. Backend and admin by CodeFanz.',
                ],
                'ar' => [
                    'title' => 'دليفري بلس',
                    'summary' => 'منصة لطلب الرحلات وتوصيل البضائع في مصر يقترح فيها الراكب السعر ويقبله السائق أو يرد بعرض مقابل، لمركبات من التوك توك حتى النقل الثقيل. اكتمل الخادم ولوحة الإدارة وواجهة API للجوال، والتطبيق قيد التطوير.',
                    'challenge' => 'السعر الثابت لا يناسب كل رحلة؛ فمشوار توك توك داخل الحي يختلف تمامًا عن نقل بشاحنة عبر المدينة. احتاجت المنصة إلى تفاوض عادل بين الراكب والسائق، وتتبع مباشر، وأدوات تحكم تساعد فريق التشغيل على الحفاظ على أمان الخدمة.',
                    'solution' => "- **مزايدة على الأجرة**: يقترح الراكب السعر، ويقبله السائق أو يرسل عرضًا مقابلًا.\n- **عشرة أنواع من المركبات** من التوك توك إلى النقل الثقيل، ولكلٍّ منها تسعيرها.\n- **توزيع الرحلات وتتبع الموقع مباشرة** مع سجل كامل لحالات الرحلة.\n- **مناطق وقواعد لأوقات الذروة**، ومحافظ وتقييمات وأسباب للإلغاء.\n- **تسجيل السائقين** بمستندات مطلوبة حسب نوع المركبة.\n- **لوحة إدارة عربية أولًا** من اليمين لليسار مع الإنجليزية، وواجهات API بإصدارات للركاب والسائقين مع أحداث فورية.",
                    'results' => "### حالة المشروع\nاكتمل بناء الخادم ولوحة الإدارة وواجهات API للركاب والسائقين مع اختبارها، وتطبيق Flutter المشترك هو المرحلة التالية.",
                    'key_facts' => [
                        ['label' => 'السوق', 'value' => 'مصر'],
                        ['label' => 'اللغات', 'value' => 'العربية والإنجليزية'],
                        ['label' => 'النموذج', 'value' => 'المزايدة على الأجرة'],
                        ['label' => 'التقنيات', 'value' => 'Laravel 13 · Reverb · MySQL'],
                    ],
                    'seo_title' => 'دليفري بلس: منصة رحلات وتوصيل بالمزايدة | دراسة حالة',
                    'seo_description' => 'منصة لطلب الرحلات وتوصيل البضائع في مصر بالمزايدة على الأجرة وعشرة أنواع من المركبات وتتبع مباشر ومناطق ومحافظ، من تطوير CodeFanz.',
                ],
            ],
        ];
    }
}
