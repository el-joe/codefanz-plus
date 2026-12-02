<?php

use App\Enums\Role;
use App\Models\User;
use App\Services\Settings;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoContentSeeder;
use Database\Seeders\SiteContentSeeder;

/**
 * Stands in for the real site content (hundreds of records and images) so the first-run logic is tested quickly.
 */
class CountingSiteContentSeeder extends SiteContentSeeder
{
    public static int $runs = 0;

    protected function seedContent(): void
    {
        static::$runs++;
    }
}

beforeEach(function () {
    CountingSiteContentSeeder::$runs = 0;
    $this->app->bind(SiteContentSeeder::class, CountingSiteContentSeeder::class);
    config(['codefanz.owner_account' => [
        'name' => 'Test Owner',
        'email' => 'owner@example.test',
        'password' => 'fake-owner-password-123',
        'two_factor_secret' => null,
        'recovery_code' => null,
    ]]);
});

test('the database seeder creates the owner and no other account', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(User::query()->pluck('email')->all())->toBe(['owner@example.test'])
        ->and(User::query()->sole()->hasRole(Role::SuperAdmin->value))->toBeTrue();
});

test('site content is seeded on the first run only and marked', function () {
    $this->seed(DatabaseSeeder::class);

    expect(CountingSiteContentSeeder::$runs)->toBe(1)
        ->and(SiteContentSeeder::hasRun())->toBeTrue();

    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(CountingSiteContentSeeder::$runs)->toBe(1);
});

test('site content waits for a super admin', function () {
    config(['codefanz.owner_account.email' => '']);

    $this->seed(DatabaseSeeder::class);

    expect(CountingSiteContentSeeder::$runs)->toBe(0)
        ->and(SiteContentSeeder::hasRun())->toBeFalse()
        ->and(User::query()->count())->toBe(0);

    User::factory()->role(Role::SuperAdmin)->create();
    $this->seed(DatabaseSeeder::class);

    expect(CountingSiteContentSeeder::$runs)->toBe(1);
});

test('content seeded by hand before the marker existed is only marked, not re-applied', function () {
    User::factory()->inactive()->create(['email' => User::TEAM_AUTHOR_EMAIL]);

    $this->seed(DatabaseSeeder::class);

    expect(CountingSiteContentSeeder::$runs)->toBe(0)
        ->and(SiteContentSeeder::hasRun())->toBeTrue();
});

test('running the site content seeder directly always works and writes the marker', function () {
    User::factory()->role(Role::SuperAdmin)->create();
    app(Settings::class)->set(SiteContentSeeder::MARKER_GROUP, SiteContentSeeder::MARKER_KEY, now()->subYear()->toIso8601String());

    $this->artisan('db:seed', ['--class' => SiteContentSeeder::class, '--force' => true, '--no-interaction' => true])->assertSuccessful();

    expect(CountingSiteContentSeeder::$runs)->toBe(1)
        ->and(now()->parse(app(Settings::class)->get(SiteContentSeeder::MARKER_GROUP, SiteContentSeeder::MARKER_KEY))->isToday())->toBeTrue();
});

test('the database seeder runs in production with --force', function () {
    $this->app->detectEnvironment(fn () => 'production');

    $this->artisan('db:seed', ['--force' => true, '--no-interaction' => true])->assertSuccessful();
    $this->app->detectEnvironment(fn () => 'testing');

    expect(User::query()->pluck('email')->all())->toBe(['owner@example.test'])
        ->and(CountingSiteContentSeeder::$runs)->toBe(1);
});

test('the demo content seeder refuses to run in production and creates no accounts elsewhere', function () {
    $this->app->detectEnvironment(fn () => 'production');

    expect(fn () => app(DemoContentSeeder::class)->run())->toThrow(RuntimeException::class, 'APP_ENV=production');

    $this->app->detectEnvironment(fn () => 'testing');
    User::factory()->role(Role::SuperAdmin)->create();
    $before = User::query()->count();

    $this->seed(DemoContentSeeder::class);

    expect(User::query()->count())->toBe($before);
});
