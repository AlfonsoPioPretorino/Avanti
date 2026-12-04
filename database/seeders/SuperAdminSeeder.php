<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The first Super Admin (config `avanti.super_admin`, from AVANTI_ADMIN_* in .env).
 *
 * Idempotent and safe in production: a missing account is created verified; an existing one is only
 * promoted (its password and profile are never changed, its block is never lifted). In production the
 * password must be set explicitly: the local fallback "password" is refused there.
 */
class SuperAdminSeeder extends Seeder
{
    public const string LOCAL_PASSWORD = 'password';

    public function run(): void
    {
        /** @var array{email: string|null, password: string|null, first_name: string|null, last_name: string|null} $config */
        $config = config('avanti.super_admin');
        $email = Str::lower(trim((string) $config['email']));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException('AVANTI_ADMIN_EMAIL is not a valid e-mail address.');
        }

        $existing = User::query()->withTrashed()->where('email', $email)->first();

        if ($existing !== null) {
            if ($existing->trashed()) {
                throw new RuntimeException("{$email} belongs to a deleted account: choose another AVANTI_ADMIN_EMAIL.");
            }

            if (! $existing->is_super_admin) {
                $existing->forceFill(['is_super_admin' => true])->save();
                $this->command?->info("{$email} is now a Super Admin.");
            }

            return;
        }

        $password = (string) $config['password'];

        if ($password === '' && app()->isProduction()) {
            throw new RuntimeException('Set AVANTI_ADMIN_PASSWORD (12+ characters) before seeding in production.');
        }

        if (app()->isProduction() && mb_strlen($password) < 12) {
            throw new RuntimeException('AVANTI_ADMIN_PASSWORD must be at least 12 characters in production.');
        }

        $user = new User([
            'first_name' => (string) ($config['first_name'] ?? 'Admin'),
            'last_name' => (string) ($config['last_name'] ?? 'Avanti'),
            'email' => $email,
            'locale' => 'it',
            'notify_reminders' => false,
        ]);
        $user->forceFill([
            'password' => Hash::make($password !== '' ? $password : self::LOCAL_PASSWORD),
            'is_super_admin' => true,
            'email_verified_at' => CarbonImmutable::now(),
            'remember_token' => Str::random(10),
        ])->save();

        $this->command?->info("Super Admin created: {$email}".($password === '' ? ' (password: '.self::LOCAL_PASSWORD.')' : ''));
    }
}
