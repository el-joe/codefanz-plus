<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * All of CodeFanz's real public content, in order: company content (services, pages, FAQ, products, menus…), the
 * portfolio, then the blog; finally the statistics are recomputed from what is now published.
 *
 * Not called by DatabaseSeeder (deploys run that on every release). Run it once a super admin exists:
 *
 *     php artisan db:seed --class=SiteContentSeeder
 *
 * Safe to re-run: every seeder it calls is idempotent.
 */
class SiteContentSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            CompanyContentSeeder::class,
            PortfolioContentSeeder::class,
            BlogContentSeeder::class,
        ]);

        app(CompanyContentSeeder::class)->statistics();
    }
}
