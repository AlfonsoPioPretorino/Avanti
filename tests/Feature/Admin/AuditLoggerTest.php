<?php

declare(strict_types=1);

use App\Domain\Audit\AuditLogger;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Shop;
use App\Models\User;

it('logs from the console with no actor, ip or user agent', function () {
    $log = app(AuditLogger::class)->log('system.test');

    expect($log->exists)->toBeTrue()
        ->and($log->actor_user_id)->toBeNull()
        ->and($log->ip)->toBeNull()
        ->and($log->user_agent)->toBeNull()
        ->and($log->changes)->toBeNull()
        ->and($log->created_at)->not->toBeNull();
});

it('records the authenticated actor, subject and impersonated shop', function () {
    $user = User::factory()->superAdmin()->create();
    $category = Category::factory()->create();
    $shop = Shop::factory()->create();
    $this->actingAs($user);

    $log = app(AuditLogger::class)->log('category.updated', $category, ['name' => ['A', 'B']], impersonatedShopId: $shop->id);

    expect($log->refresh()->actor_user_id)->toBe($user->id)
        ->and($log->subject->is($category))->toBeTrue()
        ->and($log->impersonated_shop_id)->toBe($shop->id)
        ->and($log->changes)->toBe(['name' => ['A', 'B']]);
});

it('diffs only the changed fields, without timestamps', function () {
    $category = Category::factory()->create(['name' => 'Medico', 'slug' => 'medico', 'is_health' => false]);

    $category->update(['name' => 'Medico di base', 'is_health' => true]);

    expect(AuditLogger::diff($category))->toBe([
        'name' => ['Medico', 'Medico di base'],
        'is_health' => [false, true],
    ]);
});

it('never stores passwords or tokens', function () {
    $user = User::factory()->create();
    $user->forceFill(['first_name' => 'Nuovo', 'password' => 'new-secret-password', 'remember_token' => 'abc'])->save();

    $diff = AuditLogger::diff($user);
    $log = app(AuditLogger::class)->log('user.updated', $user, [
        ...$diff,
        'api_token' => 'x',
        'nested' => ['two_factor_secret' => 'y', 'ok' => 1],
    ]);

    expect($diff)->toHaveKey('first_name')
        ->not->toHaveKey('password')
        ->not->toHaveKey('remember_token')
        ->and($log->changes)->not->toHaveKey('api_token')
        ->and($log->changes['nested'])->toBe(['ok' => 1])
        ->and(json_encode($log->getAttributes()))->not->toContain('new-secret-password');
});

it('is append-only', function () {
    $log = AuditLog::factory()->create();

    expect(fn () => $log->update(['action' => 'tampered']))->toThrow(LogicException::class)
        ->and(fn () => $log->delete())->toThrow(LogicException::class)
        ->and($log->refresh()->action)->not->toBe('tampered');
});

it('ignores JSON attributes whose content is unchanged even if MySQL reorders the keys', function () {
    $shop = Shop::factory()->create();
    $shop->refresh();

    $shop->name = $shop->name.' bis';
    $shop->booking_settings = $shop->booking_settings; // same content, rewritten
    $shop->save();

    expect(array_keys(AuditLogger::diff($shop)))->toBe(['name']);
});
