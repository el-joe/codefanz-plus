<?php

namespace Database\Seeders;

use App\Enums\ActorType;
use App\Enums\Role;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Fortify\RecoveryCode;
use RuntimeException;

/**
 * The platform owner (Super Admin), from the SEED_OWNER_* variables of the server's .env (config
 * `codefanz.owner_account`). Called by DatabaseSeeder, which deploy.sh runs on every release, so it is idempotent:
 *
 * - blank SEED_OWNER_EMAIL: skipped;
 * - no account yet: created (verified, active, Super Admin; with a base32 SEED_OWNER_2FA_SECRET also confirmed 2FA and
 *   either SEED_OWNER_RECOVERY_CODE as the only recovery code or eight generated ones) and audited;
 * - account exists (soft-deleted ones are restored): password, 2FA and recovery codes are never touched, so changes
 *   made in the panel survive deploys; it is only kept active with the Super Admin role.
 *
 * The interactive alternative is `php artisan app:create-super-admin`.
 */
class OwnerAccountSeeder extends Seeder
{
    public const AUDIT_LABEL = 'db:seed OwnerAccountSeeder';

    public function __construct(private AuditLogger $audit) {}

    public function run(): void
    {
        /** @var array{name?: ?string, email?: ?string, password?: ?string, two_factor_secret?: ?string, recovery_code?: ?string} $config */
        $config = config('codefanz.owner_account') ?? [];
        $email = mb_strtolower(trim((string) ($config['email'] ?? '')));

        if ($email === '') {
            $this->command?->line('  OwnerAccountSeeder: SEED_OWNER_EMAIL is blank, no owner account seeded.');

            return;
        }

        $existing = User::withTrashed()->where('email', $email)->first();

        if ($existing !== null) {
            $this->ensureActiveSuperAdmin($existing);

            return;
        }

        $this->create($email, $config);
    }

    /**
     * Restores, re-activates and re-grants Super Admin when needed. Credentials are left exactly as they are.
     */
    private function ensureActiveSuperAdmin(User $user): void
    {
        $changes = [];

        if ($user->trashed()) {
            $user->restore();
            $changes['restored'] = true;
        }

        if (! $user->is_active) {
            $user->forceFill(['is_active' => true])->save();
            $changes['is_active'] = true;
        }

        if (! $user->hasRole(Role::SuperAdmin->value)) {
            $user->assignRole(Role::SuperAdmin->value);
            $changes['roles'] = $user->getRoleNames()->all();
        }

        if ($changes === []) {
            $this->command?->line("  OwnerAccountSeeder: {$user->email} already exists, left unchanged.");

            return;
        }

        $this->audit->record(
            operation: 'user.updated',
            auditable: $user,
            actorType: ActorType::System,
            actorLabel: self::AUDIT_LABEL,
            after: $changes,
        );

        $this->command?->info("  OwnerAccountSeeder: {$user->email} already exists; kept active with the Super Admin role (credentials untouched).");
    }

    /**
     * @param  array{name?: ?string, email?: ?string, password?: ?string, two_factor_secret?: ?string, recovery_code?: ?string}  $config
     */
    private function create(string $email, array $config): void
    {
        $password = (string) ($config['password'] ?? '');
        $name = trim((string) ($config['name'] ?? '')) ?: Str::before($email, '@');
        $secret = strtoupper(str_replace(' ', '', trim((string) ($config['two_factor_secret'] ?? ''))));
        $recoveryCode = trim((string) ($config['recovery_code'] ?? ''));
        $minimum = (int) config('codefanz.security.password_min_length');

        // Length only: the breach check of Password::defaults() needs an outbound request, which a deploy must not
        // depend on. The owner should still pick a password that is not in known breaches.
        $validator = Validator::make(
            ['name' => $name, 'email' => $email, 'password' => $password, 'two_factor_secret' => $secret],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'string', 'email', 'max:255'],
                'password' => ['required', 'string', "min:{$minimum}", 'max:128'],
                'two_factor_secret' => ['nullable', 'string', 'min:16', 'max:128', 'regex:/^[A-Z2-7]+$/'],
            ],
            [
                'password.required' => 'SEED_OWNER_PASSWORD is missing: set it in .env to create the owner account.',
                'password.min' => "SEED_OWNER_PASSWORD must be at least {$minimum} characters.",
                'password.max' => 'SEED_OWNER_PASSWORD may not be longer than 128 characters.',
                'email.email' => 'SEED_OWNER_EMAIL is not a valid e-mail address.',
                'two_factor_secret.*' => 'SEED_OWNER_2FA_SECRET must be a base32 secret (A–Z, 2–7) of at least 16 characters.',
            ],
        );

        if ($validator->fails()) {
            throw new RuntimeException('OwnerAccountSeeder: '.implode(' ', $validator->errors()->all()));
        }

        if ($secret === '' && $recoveryCode !== '') {
            $this->command?->warn('  OwnerAccountSeeder: SEED_OWNER_RECOVERY_CODE is ignored without SEED_OWNER_2FA_SECRET (2FA is set up at the first sign-in).');
        }

        $user = DB::transaction(function () use ($name, $email, $password, $secret, $recoveryCode): User {
            $user = new User;
            $user->forceFill([
                'name' => $name,
                'email' => $email,
                'password' => $password,
                'locale' => 'en',
                'is_active' => true,
                'email_verified_at' => now(),
            ]);

            if ($secret !== '') {
                $codes = $recoveryCode !== '' ? [$recoveryCode] : collect(range(1, 8))->map(fn (): string => RecoveryCode::generate())->all();

                $user->forceFill([
                    'two_factor_secret' => encrypt($secret),
                    'two_factor_recovery_codes' => encrypt(json_encode($codes)),
                    'two_factor_confirmed_at' => now(),
                ]);
            }

            $user->save();
            $user->assignRole(Role::SuperAdmin->value);

            $this->audit->record(
                operation: 'user.super_admin_created',
                auditable: $user,
                actorType: ActorType::System,
                actorLabel: self::AUDIT_LABEL,
                after: ['name' => $name, 'email' => $email, 'roles' => [Role::SuperAdmin->value], 'two_factor' => $secret !== ''],
            );

            return $user;
        });

        $this->command?->info("  OwnerAccountSeeder: Super Admin {$user->email} created".($secret !== '' ? ' with two-factor authentication confirmed.' : '; two-factor setup is enforced at the first sign-in.'));
    }
}
