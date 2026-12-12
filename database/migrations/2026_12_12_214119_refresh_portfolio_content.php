<?php

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\PortfolioContentSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;
use Spatie\Permission\Exceptions\RoleDoesNotExist;

return new class extends Migration
{
    /**
     * Loads the current portfolio case studies and removes the old and sample ones, so `php artisan migrate` is all a
     * deploy needs. The seeder attributes its uploads to a super admin, so on a database that has none yet (a fresh
     * install) this does nothing and SiteContentSeeder seeds the portfolio after the owner account exists.
     */
    public function up(): void
    {
        try {
            $hasSuperAdmin = User::role(Role::SuperAdmin->value)->exists();
        } catch (RoleDoesNotExist) {
            $hasSuperAdmin = false;
        }

        if (! $hasSuperAdmin) {
            return;
        }

        Artisan::call('db:seed', ['--class' => PortfolioContentSeeder::class, '--force' => true]);
    }
};
