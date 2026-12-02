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
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * CodeFanz's real portfolio: eleven case studies (EN + AR) with device mockups of the running products, or a
 * clearly-illustrative ComfyUI cover when the product had no public pages to capture.
 *
 * Runs through SiteContentSeeder (DatabaseSeeder calls that once, on the first deploy) or explicitly, after a super
 * admin exists (the uploads are attributed to them):
 *
 *     php artisan db:seed --class=PortfolioContentSeeder
 *
 * Images go through the real media pipeline (StoreUploadedMedia → OptimizeImage), forced onto the sync queue so the
 * AVIF/WebP variants exist when the seeder finishes. Re-running is safe: projects are matched by their English slug,
 * identical files are de-duplicated by checksum, and attachments are re-synced rather than added.
 * It also moves the DemoContentSeeder `sample-*` case studies back to draft (they are kept, not deleted).
 */
class PortfolioContentSeeder extends Seeder
{
    public const ASSET_DIRECTORY = 'seeders/content/portfolio';

    public const MEDIA_FOLDER = 'portfolio';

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

        $this->unpublishSamples();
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
            'client_name' => null,
            'is_client_public' => false,
            'is_featured' => $project['featured'] ?? false,
            'visibility' => ProjectVisibility::Public,
            'status' => ContentStatus::Published,
            'sort_order' => $position,
            'updated_by' => $editor->getKey(),
        ]);
        $model->published_at ??= now();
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

        $page = $pages[str_replace(['desktop-', 'tablet-'], '', $base)] ?? $pages['home'];

        $alt = match (true) {
            $base === 'cover' => ["{$title['en']} on laptop, tablet and phone mockups", "{$title['ar']} على حاسوب محمول وجهاز لوحي وهاتف"],
            str_starts_with($base, 'desktop-') => ["{$title['en']}: {$page[0]} in a laptop mockup", "{$title['ar']}: {$page[1]} على حاسوب محمول"],
            str_starts_with($base, 'tablet-') => ["{$title['en']}: {$page[0]} in a tablet mockup", "{$title['ar']}: {$page[1]} على جهاز لوحي"],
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
    private function unpublishSamples(): void
    {
        PortfolioProject::query()
            ->published()
            ->whereHas('translations', fn ($query) => $query->where('locale', 'en')->where('slug', 'like', 'sample-%'))
            ->get()
            ->each(fn (PortfolioProject $project) => $project->forceFill(['status' => ContentStatus::Draft, 'is_featured' => false])->save());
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
                'slug' => 'removed-project',
                'ar_slug' => 'منصة-removed-project',
                'category' => 'saas',
                'industry' => 'retail-ecommerce',
                'type' => ProjectType::Saas,
                'technologies' => ['php', 'laravel', 'mysql', 'tailwindcss', 'javascript'],
                'services' => ['web-development', 'saas-development', 'ecommerce-development'],
                'pages' => ['templates' => ['store templates', 'قوالب المتاجر']],
                'en' => [
                    'title' => 'removed-project',
                    'summary' => 'A multi-tenant e-commerce SaaS rebuilt from the ground up: merchants pick a ready-made template, subscribe to a plan and launch a branded store on their own domain. Currently in active development.',
                    'challenge' => 'The first generation of the platform proved the idea but had become hard to extend. The rebuild had to keep the designs merchants already know, isolate every store\'s data, and be organised so new modules can be added without touching the rest.',
                    'solution' => "- **Modular Laravel 13 codebase**: catalogue, commerce, inventory, shipping, billing, affiliates, after-sales, storefront, notifications and reporting as separate modules.\n- **A database per store** with stancl/tenancy.\n- **Central website** with a template gallery, pricing and a guided registration: plan, payment, verification and domain availability.\n- **Owner dashboard** with store switching and custom domains with DNS instructions.\n- A bilingual Arabic and English interface with a lightweight JavaScript front end.",
                    'results' => "### Status\nThe central site, registration flow and owner dashboard are built. Storefront themes, AI features and the white-label app are next on the roadmap.",
                    'key_facts' => [
                        ['label' => 'Model', 'value' => 'Multi-tenant SaaS'],
                        ['label' => 'Status', 'value' => 'In active development'],
                        ['label' => 'Languages', 'value' => 'Arabic & English'],
                        ['label' => 'Stack', 'value' => 'Laravel 13 · Tailwind CSS 4 · MySQL'],
                    ],
                    'seo_title' => 'removed-project: multi-tenant store builder | Case study',
                    'seo_description' => 'A modular, multi-tenant e-commerce SaaS where merchants choose a template, subscribe and launch a branded store on their own domain. Built with Laravel 13.',
                ],
                'ar' => [
                    'title' => 'منصة removed-project',
                    'summary' => 'منصة تجارة إلكترونية متعددة المستأجرين أُعيد بناؤها من الصفر: يختار التاجر قالبًا جاهزًا ويشترك في باقة ويطلق متجرًا بعلامته التجارية على نطاقه الخاص. المشروع قيد التطوير حاليًا.',
                    'challenge' => 'أثبت الجيل الأول من المنصة جدوى الفكرة، لكنه أصبح صعب التوسعة. وكان على إعادة البناء أن تحافظ على التصاميم التي اعتادها التجار، وأن تعزل بيانات كل متجر، وأن تُنظَّم بحيث تُضاف الوحدات الجديدة دون المساس بالباقي.',
                    'solution' => "- **كود Laravel 13 مقسّم إلى وحدات**: الكتالوج، والتجارة، والمخزون، والشحن، والفوترة، والتسويق بالعمولة، وخدمات ما بعد البيع، وواجهة المتجر، والإشعارات، والتقارير.\n- **قاعدة بيانات مستقلة لكل متجر** باستخدام stancl/tenancy.\n- **موقع مركزي** يضم معرض القوالب والأسعار وتسجيلًا موجّهًا: الباقة، ثم الدفع، ثم التحقق، ثم التأكد من توفر النطاق.\n- **لوحة للمالك** للتنقل بين المتاجر وربط النطاقات الخاصة مع تعليمات DNS.\n- واجهة ثنائية اللغة بالعربية والإنجليزية مبنية بـ JavaScript خفيف.",
                    'results' => "### حالة المشروع\nاكتمل بناء الموقع المركزي ومسار التسجيل ولوحة المالك، وتأتي قوالب المتاجر وميزات الذكاء الاصطناعي والتطبيق بعلامة التاجر في المراحل التالية.",
                    'key_facts' => [
                        ['label' => 'النموذج', 'value' => 'SaaS متعدد المستأجرين'],
                        ['label' => 'الحالة', 'value' => 'قيد التطوير'],
                        ['label' => 'اللغات', 'value' => 'العربية والإنجليزية'],
                        ['label' => 'التقنيات', 'value' => 'Laravel 13 · Tailwind CSS 4 · MySQL'],
                    ],
                    'seo_title' => 'منصة removed-project لإنشاء المتاجر الإلكترونية | دراسة حالة',
                    'seo_description' => 'منصة تجارة إلكترونية متعددة المستأجرين يختار فيها التاجر قالبًا ويشترك ويطلق متجره على نطاقه الخاص، مبنية بوحدات منفصلة على Laravel 13.',
                ],
            ],
            [
                'slug' => 'removed-project',
                'ar_slug' => 'منصة-removed-project-لإنشاء-المتاجر',
                'category' => 'saas',
                'industry' => 'retail-ecommerce',
                'type' => ProjectType::Saas,
                'technologies' => ['php', 'laravel', 'livewire', 'mysql', 'tailwindcss'],
                'services' => ['web-development', 'api-development', 'saas-development', 'ecommerce-development'],
                'pages' => ['pricing' => ['pricing page', 'صفحة الأسعار']],
                'en' => [
                    'title' => 'removed-project Store Builder',
                    'summary' => 'The first generation of our store-builder SaaS: merchants register, choose a plan and get their own storefront with checkout, order tracking and returns, while the platform runs super-admin, merchant and affiliate dashboards.',
                    'challenge' => 'Merchants wanted an online store without hiring a developer, in Arabic, English or French, and with the payment provider that works in their market. The platform owner needed to sell plans, onboard stores and support affiliates at scale.',
                    'solution' => "- **Central website** with pricing, registration, payment and a store onboarding wizard.\n- **Merchant storefronts**: home, best sellers, new arrivals, offers, categories, product pages, cart, checkout, order tracking, returns and invoices.\n- **Three dashboards**: super admin, store owner and affiliate.\n- **Payment gateways** through Omnipay, including Stripe, PayPal, Mollie and Iyzico.\n- **Social login** with Google and Apple, realtime updates with Reverb and a mobile API.\n- **Languages per store**, with Arabic, English and French available.",
                    'results' => "### What was delivered\n- Multi-tenant SaaS with an isolated database per store\n- Livewire-powered dashboards and storefronts\n- Self-service onboarding from plan to live store\n- The lessons from this platform shaped its modular successor, removed-project",
                    'key_facts' => [
                        ['label' => 'Model', 'value' => 'Multi-tenant SaaS'],
                        ['label' => 'Languages', 'value' => 'Arabic, English & French'],
                        ['label' => 'Payments', 'value' => 'Multiple gateways via Omnipay'],
                        ['label' => 'Stack', 'value' => 'Laravel 13 · Livewire 4 · Tailwind CSS 4 · MySQL'],
                    ],
                    'seo_title' => 'removed-project: multi-tenant store builder SaaS | Case study',
                    'seo_description' => 'A multi-tenant store builder where merchants subscribe and launch their own storefront, with merchant, affiliate and super-admin dashboards. Laravel + Livewire.',
                ],
                'ar' => [
                    'title' => 'منصة removed-project لإنشاء المتاجر',
                    'summary' => 'الجيل الأول من منصتنا لإنشاء المتاجر: يسجّل التاجر ويختار باقة ويحصل على متجره الخاص بإتمام الشراء وتتبع الطلبات والمرتجعات، بينما تدير المنصة لوحات للمشرف العام والتاجر والمسوّق بالعمولة.',
                    'challenge' => 'أراد التجار متجرًا إلكترونيًا دون الحاجة إلى مطوّر، بالعربية أو الإنجليزية أو الفرنسية، ومع بوابة الدفع المناسبة لسوقهم. واحتاج مالك المنصة إلى بيع الباقات وتجهيز المتاجر ودعم المسوّقين بالعمولة على نطاق واسع.',
                    'solution' => "- **موقع مركزي** يضم الأسعار والتسجيل والدفع ومعالجًا لتجهيز المتجر.\n- **متاجر للتجار**: الرئيسية، والأكثر مبيعًا، والوصل حديثًا، والعروض، والأقسام، وصفحات المنتجات، والسلة، وإتمام الشراء، وتتبع الطلب، والمرتجعات، والفواتير.\n- **ثلاث لوحات تحكم**: للمشرف العام، ولصاحب المتجر، وللمسوّق بالعمولة.\n- **بوابات دفع** عبر Omnipay، منها Stripe وPayPal وMollie وIyzico.\n- **تسجيل دخول** بحسابات Google وApple، وتحديثات فورية عبر Reverb، وواجهة API للجوال.\n- **لغات لكل متجر**، مع توفر العربية والإنجليزية والفرنسية.",
                    'results' => "### ما تم تسليمه\n- منصة SaaS بقاعدة بيانات مستقلة لكل متجر\n- لوحات تحكم ومتاجر مبنية بـ Livewire\n- تجهيز ذاتي من اختيار الباقة حتى إطلاق المتجر\n- خبرات هذه المنصة شكّلت الجيل التالي منها: removed-project",
                    'key_facts' => [
                        ['label' => 'النموذج', 'value' => 'SaaS متعدد المستأجرين'],
                        ['label' => 'اللغات', 'value' => 'العربية والإنجليزية والفرنسية'],
                        ['label' => 'الدفع', 'value' => 'بوابات متعددة عبر Omnipay'],
                        ['label' => 'التقنيات', 'value' => 'Laravel 13 · Livewire 4 · Tailwind CSS 4 · MySQL'],
                    ],
                    'seo_title' => 'removed-project: منصة SaaS لإنشاء المتاجر | دراسة حالة',
                    'seo_description' => 'منصة لإنشاء المتاجر يشترك فيها التاجر ويطلق متجره الخاص، مع لوحات للتاجر والمسوّق بالعمولة والمشرف العام، مبنية على Laravel وLivewire.',
                ],
            ],
            [
                'slug' => 'noon-plus',
                'ar_slug' => 'نون-بلس',
                'category' => 'marketplaces',
                'industry' => 'retail-ecommerce',
                'type' => ProjectType::Ecommerce,
                'illustrative' => true,
                'technologies' => ['php', 'laravel', 'mysql', 'redis', 'nextjs', 'react', 'typescript', 'flutter'],
                'services' => ['web-development', 'mobile-app-development', 'api-development', 'ecommerce-development'],
                'en' => [
                    'title' => 'Noon Plus',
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
                    'seo_title' => 'Noon Plus: multi-market commerce platform | Case study',
                    'seo_description' => 'An eight-market commerce and services platform with per-country databases, a double-entry ledger, six role panels and a Next.js website, built by CodeFanz.',
                ],
                'ar' => [
                    'title' => 'نون بلس',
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
                    'seo_title' => 'نون بلس: منصة تجارة متعددة الأسواق | دراسة حالة',
                    'seo_description' => 'منصة تجارة وخدمات في ثمانية أسواق بقاعدة بيانات لكل دولة ودفتر قيود مزدوج وست لوحات للأدوار وموقع مبني بـ Next.js، من تطوير CodeFanz.',
                ],
            ],
            [
                'slug' => 'multi-country-marketplace',
                'ar_slug' => 'سوق-إلكتروني-متعدد-الدول',
                'category' => 'marketplaces',
                'industry' => 'retail-ecommerce',
                'type' => ProjectType::Ecommerce,
                'illustrative' => true,
                'technologies' => ['php', 'laravel', 'mysql', 'tailwindcss', 'alpinejs', 'nextjs', 'react', 'typescript', 'flutter'],
                'services' => ['web-development', 'mobile-app-development', 'api-development', 'ecommerce-development'],
                'en' => [
                    'title' => 'Multi-country Marketplace',
                    'summary' => 'A multi-vendor marketplace for the Gulf, Egypt and Jordan where one product can be sold by many vendors, each order splits by vendor, and sellers, marketers, couriers, carriers and travel agencies each get their own panel and API.',
                    'challenge' => 'A marketplace with many vendors gets complicated quickly: one customer order may involve several sellers, shipping rules differ by zone and weight, and returns, disputes and warranties need clear ownership. On top of that, the platform spans eight countries and two languages.',
                    'solution' => "- **Catalogue** with nested categories and shared products offered by several vendors.\n- **Order splitting**: a master order becomes vendor sub-orders, with returns, disputes and warranty handling.\n- **Fulfilment and shipping** by zone, rate and weight slab.\n- **Panels by subdomain** for admin, vendors, marketers, delivery, carriers and travel agencies, each with its own JWT-secured API.\n- **Extras**: classifieds, travel packages, live streams, flash sales and gift cards.\n- **Payments** with Stripe, Thawani, Tabby and Tamara, and a Next.js customer storefront with country-and-language URLs.",
                    'results' => "### What was delivered\n- A Laravel 13 backend with role panels and seven APIs\n- A Next.js 16 storefront in Arabic and English\n- Flutter apps for partners, delivery, carriers and travel agencies\n- The foundations that the next-generation platform, Noon Plus, builds on",
                    'key_facts' => [
                        ['label' => 'Countries', 'value' => '8'],
                        ['label' => 'Languages', 'value' => 'Arabic & English'],
                        ['label' => 'Payments', 'value' => 'Stripe, Thawani, Tabby, Tamara'],
                        ['label' => 'Stack', 'value' => 'Laravel 13 · Next.js 16 · MySQL'],
                    ],
                    'seo_title' => 'Multi-country marketplace platform | Case study',
                    'seo_description' => 'A multi-vendor marketplace for eight countries with order splitting, zone-based shipping, role panels and APIs, and a Next.js storefront, built by CodeFanz.',
                ],
                'ar' => [
                    'title' => 'سوق إلكتروني متعدد الدول',
                    'summary' => 'سوق إلكتروني متعدد البائعين لدول الخليج ومصر والأردن، يمكن فيه أن يبيع المنتجَ الواحد أكثرُ من بائع، ويُقسَّم كل طلب حسب البائع، ولكلٍّ من البائعين والمسوّقين والمندوبين وشركات الشحن ووكالات السفر لوحته وواجهته البرمجية.',
                    'challenge' => 'تتعقّد الأسواق متعددة البائعين بسرعة؛ فطلب العميل الواحد قد يشمل أكثر من بائع، وقواعد الشحن تختلف حسب المنطقة والوزن، والمرتجعات والنزاعات والضمانات تحتاج إلى مسؤولية واضحة. ويُضاف إلى ذلك أن المنصة تغطي ثماني دول ولغتين.',
                    'solution' => "- **كتالوج** بأقسام متداخلة ومنتجات مشتركة يعرضها أكثر من بائع.\n- **تقسيم الطلبات**: يتحول الطلب الرئيسي إلى طلبات فرعية لكل بائع، مع إدارة المرتجعات والنزاعات والضمان.\n- **التنفيذ والشحن** حسب المنطقة والسعر وشرائح الوزن.\n- **لوحات على نطاقات فرعية** للإدارة والبائعين والمسوّقين والتوصيل والشحن ووكالات السفر، لكلٍّ منها واجهة API محمية بـ JWT.\n- **خدمات إضافية**: إعلانات مبوبة، وباقات سفر، وبث مباشر، وعروض سريعة، وبطاقات هدايا.\n- **الدفع** عبر Stripe وثواني وتابي وتمارا، وواجهة عملاء مبنية بـ Next.js بروابط تجمع الدولة واللغة.",
                    'results' => "### ما تم تسليمه\n- خادم Laravel 13 بلوحات للأدوار وسبع واجهات API\n- واجهة متجر بـ Next.js 16 بالعربية والإنجليزية\n- تطبيقات Flutter للشركاء والتوصيل والشحن ووكالات السفر\n- الأساس الذي بُني عليه الجيل التالي من المنصة: نون بلس",
                    'key_facts' => [
                        ['label' => 'الدول', 'value' => '8'],
                        ['label' => 'اللغات', 'value' => 'العربية والإنجليزية'],
                        ['label' => 'الدفع', 'value' => 'Stripe وثواني وتابي وتمارا'],
                        ['label' => 'التقنيات', 'value' => 'Laravel 13 · Next.js 16 · MySQL'],
                    ],
                    'seo_title' => 'سوق إلكتروني متعدد الدول والبائعين | دراسة حالة',
                    'seo_description' => 'سوق إلكتروني متعدد البائعين في ثماني دول مع تقسيم الطلبات والشحن حسب المناطق ولوحات وواجهات API للأدوار وواجهة Next.js، من تطوير CodeFanz.',
                ],
            ],
            [
                'slug' => 'sharm-station',
                'ar_slug' => 'شرم-ستيشن',
                'category' => 'booking-platforms',
                'industry' => 'travel-tourism',
                'type' => ProjectType::Web,
                'illustrative' => true,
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
                'illustrative' => true,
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
