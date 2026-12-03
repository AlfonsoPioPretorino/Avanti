<?php

declare(strict_types=1);

use App\Domain\Tenancy\CurrentShop;
use App\Domain\Tenancy\ImpersonatedOwnerMembership;
use App\Domain\Tenancy\Impersonation;
use App\Filament\Resources\Shops\Pages\ViewShop;
use App\Models\AuditLog;
use App\Models\Service;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->superAdmin()->create(['first_name' => 'Ada', 'last_name' => 'Admin']);
    $this->shop = Shop::factory()->published()->create(['name' => 'Barberia Centrale']);
    ShopMember::factory()->for($this->shop)->owner()->create();
    $this->otherShop = Shop::factory()->published()->create();
    ShopMember::factory()->for($this->otherShop)->owner()->create();
});

function startImpersonating(object $test, Shop $shop): void
{
    $test->actingAs($test->admin);

    Livewire::test(ViewShop::class, ['record' => $shop->slug])
        ->callAction('impersonate')
        ->assertRedirect(route('shop.dashboard', $shop));
}

/**
 * Sends a real Livewire update request (so the persistent `shop.member` middleware runs) for the
 * component rendered on the given page.
 *
 * @param  list<mixed>  $params
 */
function livewireCall(object $test, string $pageUrl, string $componentName, string $method, array $params = []): TestResponse
{
    $html = $test->get($pageUrl)->assertOk()->getContent();

    preg_match_all('/wire:snapshot="([^"]+)"/', (string) $html, $matches);

    $snapshot = collect($matches[1])
        ->map(fn (string $raw): string => html_entity_decode($raw, ENT_QUOTES))
        ->first(fn (string $json): bool => (json_decode($json, true)['memo']['name'] ?? null) === $componentName);

    expect($snapshot)->not->toBeNull();

    return $test->withHeaders(['X-Livewire' => 'true'])->postJson(app('livewire')->getUpdateUri(), [
        '_token' => csrf_token(),
        'components' => [[
            'snapshot' => $snapshot,
            'updates' => [],
            'calls' => [['path' => '', 'method' => $method, 'params' => $params]],
        ]],
    ]);
}

it('keeps super admins out of shops without impersonation', function () {
    $this->actingAs($this->admin)->get(route('shop.dashboard', $this->shop))->assertNotFound();
});

it('starts from the admin panel, audits it and opens the shop pages', function () {
    startImpersonating($this, $this->shop);

    $log = AuditLog::query()->where('action', 'shop.impersonation_started')->sole();
    expect($log->actor_user_id)->toBe($this->admin->id)
        ->and($log->impersonated_shop_id)->toBe($this->shop->id)
        ->and($log->subject_id)->toBe($this->shop->id)
        ->and($log->changes)->toHaveKey('expires_at');

    $this->get(route('shop.dashboard', $this->shop))->assertOk();
    $this->get(route('shop.services.index', $this->shop))->assertOk()->assertSee(__('services.index.add'));
    $this->get(route('shop.hours.index', $this->shop))->assertOk();

    expect(app(CurrentShop::class)->member())->toBeInstanceOf(ImpersonatedOwnerMembership::class)
        ->and(app(CurrentShop::class)->member()?->exists)->toBeFalse()
        ->and(app(CurrentShop::class)->member()?->user_id)->toBe($this->admin->id)
        ->and(ShopMember::query()->withoutGlobalScopes()->where('user_id', $this->admin->id)->exists())->toBeFalse();
});

it('shows the banner with the stop button', function () {
    startImpersonating($this, $this->shop);

    $this->get(route('shop.dashboard', $this->shop))
        ->assertOk()
        ->assertSee(__('shop.impersonation.banner', ['shop' => 'Barberia Centrale']))
        ->assertSee(route('admin.impersonation.stop'), escape: false)
        ->assertSee(__('shop.impersonation.stop'));
});

it('does not show the banner to regular members', function () {
    $owner = $this->shop->owners()->firstOrFail()->user;

    $this->actingAs($owner)->get(route('shop.dashboard', $this->shop))
        ->assertOk()
        ->assertDontSee(route('admin.impersonation.stop'), escape: false);
});

it('never opens another shop', function () {
    startImpersonating($this, $this->shop);

    $this->get(route('shop.dashboard', $this->otherShop))->assertNotFound();
    $this->get(route('shop.services.index', $this->otherShop))->assertNotFound();
});

it('grants owner abilities on the impersonated shop records only', function () {
    startImpersonating($this, $this->shop);

    $own = Service::factory()->for($this->shop)->create();
    $foreign = Service::factory()->for($this->otherShop)->create();

    expect($this->admin->can('update', $own))->toBeTrue()
        ->and($this->admin->can('update', $this->shop))->toBeTrue()
        ->and($this->admin->can('update', $foreign))->toBeFalse()
        ->and($this->admin->can('view', $this->otherShop))->toBeFalse();
});

it('runs Livewire actions through the middleware and audits them with the impersonated shop', function () {
    startImpersonating($this, $this->shop);
    $service = Service::factory()->for($this->shop)->create(['is_active' => true]);

    livewireCall($this, route('shop.services.index', $this->shop), 'shop.services.service-index', 'toggleActive', [$service->id])
        ->assertOk();

    expect($service->refresh()->is_active)->toBeFalse();

    $log = AuditLog::query()->where('action', 'impersonation.record_updated')->sole();

    expect($log->actor_user_id)->toBe($this->admin->id)
        ->and($log->impersonated_shop_id)->toBe($this->shop->id)
        ->and($log->subject_type)->toBe($service->getMorphClass())
        ->and($log->subject_id)->toBe($service->id)
        ->and($log->changes)->toBe(['is_active' => [true, false]]);
});

it('rejects Livewire actions on another shop component while impersonating', function () {
    $foreignOwner = $this->otherShop->owners()->firstOrFail()->user;
    $foreignService = Service::factory()->for($this->otherShop)->create(['is_active' => true]);

    // Snapshot of the other shop's page, rendered by its real owner…
    $this->actingAs($foreignOwner);
    $html = (string) $this->get(route('shop.services.index', $this->otherShop))->getContent();
    preg_match_all('/wire:snapshot="([^"]+)"/', $html, $matches);
    $snapshot = collect($matches[1])->map(fn (string $raw): string => html_entity_decode($raw, ENT_QUOTES))
        ->first(fn (string $json): bool => (json_decode($json, true)['memo']['name'] ?? null) === 'shop.services.service-index');

    // …replayed by an admin impersonating a different shop.
    startImpersonating($this, $this->shop);

    $this->withHeaders(['X-Livewire' => 'true'])->postJson(app('livewire')->getUpdateUri(), [
        '_token' => csrf_token(),
        'components' => [['snapshot' => $snapshot, 'updates' => [], 'calls' => [['path' => '', 'method' => 'toggleActive', 'params' => [$foreignService->id]]]]],
    ])->assertNotFound();

    expect($foreignService->refresh()->is_active)->toBeTrue();
});

it('works on suspended shops (support), which members cannot open', function () {
    $this->shop->forceFill(['status' => 'suspended'])->save();
    $owner = $this->shop->owners()->firstOrFail()->user;

    $this->actingAs($owner)->get(route('shop.dashboard', $this->shop))->assertForbidden();

    startImpersonating($this, $this->shop);
    $this->get(route('shop.dashboard', $this->shop))->assertOk();
});

it('stops from the banner, audits it and goes back to the admin shop page', function () {
    startImpersonating($this, $this->shop);

    $this->post(route('admin.impersonation.stop'))
        ->assertRedirect("/admin/shops/{$this->shop->slug}");

    $log = AuditLog::query()->where('action', 'shop.impersonation_stopped')->sole();
    expect($log->impersonated_shop_id)->toBe($this->shop->id)
        ->and($log->changes['reason'] ?? null)->toBe('manual');

    $this->get(route('shop.dashboard', $this->shop))->assertNotFound();
});

it('expires after the TTL', function () {
    Carbon::setTestNow('2026-12-03 10:00:00');
    startImpersonating($this, $this->shop);

    Carbon::setTestNow(now()->addMinutes(Impersonation::TTL_MINUTES - 1));
    $this->get(route('shop.dashboard', $this->shop))->assertOk();

    Carbon::setTestNow(now()->addMinutes(2));
    $this->get(route('shop.dashboard', $this->shop))->assertNotFound();

    expect(AuditLog::query()->where('action', 'shop.impersonation_stopped')->sole()->changes['reason'] ?? null)->toBe('expired');
});

it('ends immediately for a demoted admin', function () {
    startImpersonating($this, $this->shop);

    $this->admin->forceFill(['is_super_admin' => false])->save();

    $this->get(route('shop.dashboard', $this->shop))->assertNotFound();
    expect(AuditLog::query()->where('action', 'shop.impersonation_stopped')->sole()->changes['reason'] ?? null)->toBe('revoked');
});

it('ends immediately for a blocked admin', function () {
    startImpersonating($this, $this->shop);

    $this->admin->forceFill(['blocked_at' => now()])->save();

    // Even before the next request logs them out, policies and the session state refuse it.
    expect($this->admin->can('update', $this->shop))->toBeFalse()
        ->and(app(Impersonation::class)->isActive())->toBeFalse()
        ->and(AuditLog::query()->where('action', 'shop.impersonation_stopped')->sole()->changes['reason'] ?? null)->toBe('revoked');

    $this->get(route('shop.dashboard', $this->shop))->assertRedirect(route('login'));
    expect(session()->has('impersonation'))->toBeFalse();
});

it('ends on logout', function () {
    startImpersonating($this, $this->shop);

    $this->post(route('logout'));

    expect(session()->has('impersonation'))->toBeFalse();
    $this->actingAs($this->admin)->get(route('shop.dashboard', $this->shop))->assertNotFound();
});

it('cannot be started by non-admins', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    expect(fn () => app(Impersonation::class)->start($user, $this->shop))->toThrow(AuthorizationException::class);
    $this->get("/admin/shops/{$this->shop->slug}")->assertForbidden();
    $this->get(route('shop.dashboard', $this->shop))->assertNotFound();

    // The stop endpoint is harmless for them.
    $this->post(route('admin.impersonation.stop'))->assertRedirect(route('home'));
    expect(AuditLog::query()->count())->toBe(0);
});

it('cannot target a soft-deleted shop', function () {
    $this->actingAs($this->admin);
    $this->shop->delete();

    expect(fn () => app(Impersonation::class)->start($this->admin, $this->shop))->toThrow(AuthorizationException::class);

    Livewire::test(ViewShop::class, ['record' => $this->shop->slug])->assertActionHidden('impersonate');
});

it('loses access when the impersonated shop gets deleted', function () {
    startImpersonating($this, $this->shop);
    $this->shop->delete();

    $this->get('/gestione/'.$this->shop->slug)->assertNotFound();
});

it('switches shop when starting another impersonation', function () {
    startImpersonating($this, $this->shop);
    startImpersonating($this, $this->otherShop);

    $this->get(route('shop.dashboard', $this->shop))->assertNotFound();
    $this->get(route('shop.dashboard', $this->otherShop))->assertOk();
    expect(AuditLog::query()->where('action', 'shop.impersonation_stopped')->sole()->changes['reason'] ?? null)->toBe('replaced');
});
