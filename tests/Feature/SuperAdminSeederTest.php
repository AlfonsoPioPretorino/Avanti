<?php

declare(strict_types=1);

use App\Models\Category;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Support\Facades\Hash;

beforeEach(fn () => config(['avanti.super_admin' => [
    'email' => 'Admin@Avanti.test',
    'password' => null,
    'first_name' => 'Admin',
    'last_name' => 'Avanti',
]]));

it('seeds the categories and one verified Super Admin, and can run again', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $admin = User::query()->sole();
    expect($admin->email)->toBe('admin@avanti.test')
        ->and($admin->is_super_admin)->toBeTrue()
        ->and($admin->hasVerifiedEmail())->toBeTrue()
        ->and(Hash::check(SuperAdminSeeder::LOCAL_PASSWORD, $admin->password))->toBeTrue()
        ->and(Category::query()->count())->toBeGreaterThan(0);
});

it('uses the configured password', function () {
    config(['avanti.super_admin.password' => 'a-long-secret-1234']);

    $this->seed(SuperAdminSeeder::class);

    expect(Hash::check('a-long-secret-1234', User::query()->sole()->password))->toBeTrue();
});

it('promotes an existing account without touching its password or block', function () {
    $user = User::factory()->blocked()->create(['email' => 'admin@avanti.test', 'password' => 'their-own-password']);

    $this->seed(SuperAdminSeeder::class);

    $user->refresh();
    expect($user->is_super_admin)->toBeTrue()
        ->and($user->isBlocked())->toBeTrue()
        ->and(Hash::check('their-own-password', $user->password))->toBeTrue();
});

it('refuses to create the admin in production without a strong password', function (?string $password) {
    app()->detectEnvironment(fn (): string => 'production');
    config(['avanti.super_admin.password' => $password]);

    expect(fn () => app(SuperAdminSeeder::class)->run())->toThrow(RuntimeException::class);
    expect(User::query()->count())->toBe(0);
})->with([null, 'short']);
