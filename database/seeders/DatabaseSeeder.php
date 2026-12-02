<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use App\Services\Settings;
use Illuminate\Database\Seeder;

/**
 * What every environment needs, safe to run on every release (deploy.sh runs `db:seed --force`): system data, the
 * owner account from SEED_OWNER_* (created once, never overwritten) and, on the first run only, the real public site
 * content. Demo content is never seeded here.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            LanguageSeeder::class,
            RolesAndPermissionsSeeder::class,
            KillSwitchSeeder::class,
            AiStudioSeeder::class,
            RadarPlatformSeeder::class,
            PageSectionSeeder::class,
            MenuSeeder::class,
            OwnerAccountSeeder::class,
        ]);

        $this->seedSiteContentOnce();
    }

    /**
     * SiteContentSeeder overwrites its records' copy, so it runs on the first deploy only (it writes a marker when
     * it finishes). It needs a Super Admin to attribute the uploads to. Content seeded by hand before the marker
     * existed (the "CodeFanz Team" byline is one of its records) only gets the marker.
     */
    private function seedSiteContentOnce(): void
    {
        if (SiteContentSeeder::hasRun()) {
            $this->command?->line('  Site content was seeded before: skipped (run SiteContentSeeder by hand to re-apply it).');

            return;
        }

        if (! User::role(Role::SuperAdmin->value)->exists()) {
            $this->command?->warn('  Site content skipped: no Super Admin yet. Set SEED_OWNER_* (or run app:create-super-admin) and seed again.');

            return;
        }

        if (User::withTrashed()->where('email', User::TEAM_AUTHOR_EMAIL)->exists()) {
            app(Settings::class)->set(SiteContentSeeder::MARKER_GROUP, SiteContentSeeder::MARKER_KEY, now()->toIso8601String());
            $this->command?->line('  Site content already present (seeded by hand): marked as seeded, not re-applied.');

            return;
        }

        $this->call(SiteContentSeeder::class);
    }
}
