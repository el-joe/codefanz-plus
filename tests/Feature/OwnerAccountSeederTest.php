<?php

use App\Enums\ActorType;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\User;
use Database\Seeders\OwnerAccountSeeder;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;

/**
 * Fake owner credentials only: the real ones live in the server's .env (phpunit.xml blanks SEED_OWNER_*).
 */
const FAKE_OWNER_SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

function configureOwnerAccount(array $overrides = []): void
{
    config(['codefanz.owner_account' => [
        'name' => 'Test Owner',
        'email' => 'Owner@Example.TEST',
        'password' => 'fake-owner-password-123',
        'two_factor_secret' => FAKE_OWNER_SECRET,
        'recovery_code' => '314159',
        ...$overrides,
    ]]);
}

test('it creates the owner as a verified, active super admin with confirmed 2FA and an audit entry', function () {
    configureOwnerAccount();

    app(OwnerAccountSeeder::class)->run();

    $owner = User::query()->sole();
    $audit = AuditLog::query()->where('operation', 'user.super_admin_created')->sole();

    expect($owner->email)->toBe('owner@example.test')
        ->and($owner->name)->toBe('Test Owner')
        ->and($owner->locale)->toBe('en')
        ->and($owner->is_active)->toBeTrue()
        ->and($owner->email_verified_at)->not->toBeNull()
        ->and($owner->hasRole(Role::SuperAdmin->value))->toBeTrue()
        ->and($owner->getRoleNames()->all())->toBe([Role::SuperAdmin->value])
        ->and(Hash::check('fake-owner-password-123', $owner->password))->toBeTrue()
        ->and($owner->two_factor_confirmed_at)->not->toBeNull()
        ->and(decrypt($owner->two_factor_secret))->toBe(FAKE_OWNER_SECRET)
        ->and($owner->recoveryCodes())->toBe(['314159'])
        ->and($audit->actor_type)->toBe(ActorType::System)
        ->and($audit->actor_label)->toBe(OwnerAccountSeeder::AUDIT_LABEL)
        ->and($audit->auditable_id)->toBe($owner->getKey())
        ->and(json_encode($audit->after))->not->toContain('fake-owner-password-123');
});

test('the seeded recovery code signs in once and is then replaced', function () {
    configureOwnerAccount();
    app(OwnerAccountSeeder::class)->run();
    $owner = User::query()->sole();

    $this->post('/login', ['email' => 'owner@example.test', 'password' => 'fake-owner-password-123'])->assertRedirect('/two-factor-challenge');
    $this->post('/two-factor-challenge', ['recovery_code' => '314159'])->assertRedirect();
    $this->assertAuthenticatedAs($owner);

    expect($owner->fresh()->recoveryCodes())->toHaveCount(1)->not->toContain('314159');

    auth()->logout();
    $this->flushSession();

    $this->post('/login', ['email' => 'owner@example.test', 'password' => 'fake-owner-password-123'])->assertRedirect('/two-factor-challenge');
    $this->post('/two-factor-challenge', ['recovery_code' => '314159'])->assertRedirect('/two-factor-challenge');
    $this->assertGuest();
});

test('a TOTP code from the seeded secret passes the two-factor challenge', function () {
    configureOwnerAccount();
    app(OwnerAccountSeeder::class)->run();

    $this->post('/login', ['email' => 'owner@example.test', 'password' => 'fake-owner-password-123'])->assertRedirect('/two-factor-challenge');
    $this->post('/two-factor-challenge', ['code' => app(Google2FA::class)->getCurrentOtp(FAKE_OWNER_SECRET)])->assertRedirect();

    $this->assertAuthenticatedAs(User::query()->sole());
});

test('without a recovery code eight Fortify codes are generated', function () {
    configureOwnerAccount(['recovery_code' => '']);

    app(OwnerAccountSeeder::class)->run();

    expect(User::query()->sole()->recoveryCodes())->toHaveCount(8);
});

test('without a 2FA secret the owner has no 2FA yet and the recovery code is ignored', function () {
    configureOwnerAccount(['two_factor_secret' => null]);

    $this->artisan('db:seed', ['--class' => OwnerAccountSeeder::class])
        ->expectsOutputToContain('SEED_OWNER_RECOVERY_CODE is ignored')
        ->assertSuccessful();

    $owner = User::query()->sole();

    expect($owner->two_factor_secret)->toBeNull()
        ->and($owner->two_factor_recovery_codes)->toBeNull()
        ->and($owner->two_factor_confirmed_at)->toBeNull()
        ->and($owner->hasRole(Role::SuperAdmin->value))->toBeTrue();
});

test('re-running never overwrites the password, 2FA or recovery codes of an existing owner', function () {
    configureOwnerAccount();
    app(OwnerAccountSeeder::class)->run();
    $owner = User::query()->sole();
    $owner->forceFill([
        'password' => 'changed-in-the-panel-123',
        'two_factor_secret' => encrypt('KRSXG5CTMVRXEZLUKRSXG5CTMVRXEZLU'),
        'two_factor_recovery_codes' => encrypt(json_encode(['new-code-1'])),
    ])->save();
    configureOwnerAccount(['password' => 'another-env-password-456', 'recovery_code' => '271828']);

    app(OwnerAccountSeeder::class)->run();

    $owner->refresh();

    expect(User::query()->count())->toBe(1)
        ->and(Hash::check('changed-in-the-panel-123', $owner->password))->toBeTrue()
        ->and(decrypt($owner->two_factor_secret))->toBe('KRSXG5CTMVRXEZLUKRSXG5CTMVRXEZLU')
        ->and($owner->recoveryCodes())->toBe(['new-code-1'])
        ->and(AuditLog::query()->count())->toBe(1);
});

test('an existing owner is restored, re-activated and given the super admin role, credentials untouched', function () {
    $owner = User::factory()->role(Role::ContentManager)->create(['email' => 'owner@example.test', 'password' => 'existing-password-123', 'is_active' => false]);
    $owner->delete();
    configureOwnerAccount();

    app(OwnerAccountSeeder::class)->run();

    $owner = User::query()->sole();

    expect($owner->is_active)->toBeTrue()
        ->and($owner->hasRole(Role::SuperAdmin->value))->toBeTrue()
        ->and($owner->hasRole(Role::ContentManager->value))->toBeTrue()
        ->and(Hash::check('existing-password-123', $owner->password))->toBeTrue()
        ->and($owner->two_factor_secret)->toBeNull()
        ->and(AuditLog::query()->where('operation', 'user.updated')->where('actor_type', ActorType::System)->exists())->toBeTrue();
});

test('a blank e-mail skips the seeder', function (?string $email) {
    configureOwnerAccount(['email' => $email]);

    $this->artisan('db:seed', ['--class' => OwnerAccountSeeder::class])
        ->expectsOutputToContain('SEED_OWNER_EMAIL is blank')
        ->assertSuccessful();

    expect(User::query()->count())->toBe(0);
})->with([null, '', '  ']);

test('a missing or too short password fails loudly', function (?string $password, string $message) {
    configureOwnerAccount(['password' => $password]);

    expect(fn () => app(OwnerAccountSeeder::class)->run())->toThrow(RuntimeException::class, $message);
    expect(User::query()->count())->toBe(0);
})->with([
    [null, 'SEED_OWNER_PASSWORD is missing'],
    ['short-pass', 'at least 12 characters'],
]);

test('an invalid 2FA secret fails loudly', function () {
    configureOwnerAccount(['two_factor_secret' => 'not-base32!']);

    expect(fn () => app(OwnerAccountSeeder::class)->run())->toThrow(RuntimeException::class, 'SEED_OWNER_2FA_SECRET');
    expect(User::query()->count())->toBe(0);
});
