<?php

namespace Database\Seeders;

use App\Services\Settings;
use Illuminate\Database\Seeder;

/**
 * All of CodeFanz's real public content, in order: company content (services, pages, FAQ, products, menus…), the
 * portfolio, then the blog; finally the statistics are recomputed from what is now published. Images go through the
 * real media pipeline on the sync queue (AVIF/WebP variants and share cards exist when it finishes).
 *
 * DatabaseSeeder (run by deploy.sh on every release) calls it automatically only once: on the first run that finds
 * a Super Admin and no `system.site_content_seeded_at` marker in the settings table. Later deploys skip it, because
 * the sub-seeders overwrite their records' copy and would undo edits made in the admin. It can still be run by hand
 * at any time (this re-applies the seeded copy):
 *
 *     php artisan db:seed --class=SiteContentSeeder --force
 *
 * Every seeder it calls is idempotent.
 */
class SiteContentSeeder extends Seeder
{
    public const MARKER_GROUP = 'system';

    public const MARKER_KEY = 'site_content_seeded_at';

    public function run(): void
    {
        $this->seedContent();

        app(Settings::class)->set(self::MARKER_GROUP, self::MARKER_KEY, now()->toIso8601String());
    }

    public static function hasRun(): bool
    {
        return app(Settings::class)->has(self::MARKER_GROUP, self::MARKER_KEY);
    }

    protected function seedContent(): void
    {
        $this->call([
            CompanyContentSeeder::class,
            PortfolioContentSeeder::class,
            BlogContentSeeder::class,
        ]);

        app(CompanyContentSeeder::class)->statistics();
    }
}
