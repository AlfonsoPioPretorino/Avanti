<?php

declare(strict_types=1);

use App\Actions\Staff\DeactivateStaffMember;
use App\Actions\Staff\UpdateStaffMember;
use App\Enums\ShopRole;
use App\Enums\StaffPermission;
use App\Livewire\Shop\Staff\CreateStaffMember;
use App\Livewire\Shop\Staff\EditStaffMember;
use App\Livewire\Shop\Staff\StaffIndex;
use App\Models\Service;
use App\Models\Shop;
use App\Models\ShopMember;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function staffUpdateInput(ShopMember $member, array $overrides = []): array
{
    return array_merge([
        'display_name' => $member->display_name,
        'role' => $member->role->value,
        'permissions' => $member->permissions?->map->value->all() ?? [],
        'calendar_color' => $member->calendar_color,
        'is_bookable' => $member->is_bookable,
        'is_active' => $member->is_active,
        'sort_order' => $member->sort_order,
        'services' => [],
    ], $overrides);
}

beforeEach(function () {
    $this->shop = Shop::factory()->active()->create();
    $this->ownerMember = ShopMember::factory()->for($this->shop)->owner()->create(['display_name' => 'Mario']);
    $this->owner = $this->ownerMember->user;
    $this->staffMember = ShopMember::factory()->for($this->shop)->staff()->create(['display_name' => 'Luca']);

    $this->otherShop = Shop::factory()->active()->create();
    $this->foreignMember = ShopMember::factory()->for($this->otherShop)->create();
});

it('lists the staff with role, status and services count', function () {
    ShopMember::factory()->for($this->shop)->withoutLogin()->create(['display_name' => 'Poltrona 2']);
    $service = Service::factory()->for($this->shop)->create();
    $this->staffMember->services()->attach($service->id, ['shop_id' => $this->shop->id]);

    $this->actingAs($this->owner)
        ->get(route('shop.staff.index', ['shop' => $this->shop]))
        ->assertOk()
        ->assertSee(['Mario', 'Luca', 'Poltrona 2'])
        ->assertSee(ShopRole::Owner->label())
        ->assertSee(__('staff.status.without_login'))
        ->assertSee(trans_choice('staff.index.services_count', 1, ['count' => 1]))
        ->assertSee(__('staff.index.add'));
});

it('lets staff see the list but not manage it', function () {
    $this->actingAs($this->staffMember->user)
        ->get(route('shop.staff.index', ['shop' => $this->shop]))
        ->assertOk()
        ->assertDontSee(__('staff.index.add'));

    $this->actingAs($this->staffMember->user)->get(route('shop.staff.create', ['shop' => $this->shop]))->assertForbidden();
    $this->actingAs($this->staffMember->user)->get(route('shop.staff.edit', ['shop' => $this->shop, 'member' => $this->ownerMember]))->assertForbidden();
});

it('adds a staff member without login', function () {
    Livewire::actingAs($this->owner)
        ->test(CreateStaffMember::class, ['shop' => $this->shop])
        ->set('mode', 'without_login')
        ->set('display_name', 'Postazione 3')
        ->call('save')
        ->assertHasNoErrors();

    $member = $this->shop->members()->where('display_name', 'Postazione 3')->firstOrFail();

    expect($member->user_id)->toBeNull()
        ->and($member->invited_email)->toBeNull()
        ->and($member->is_active)->toBeTrue()
        ->and($member->is_bookable)->toBeTrue()
        ->and($member->role)->toBe(ShopRole::Staff);
});

it('updates a member: permissions, flags, colour and services', function () {
    $service = Service::factory()->for($this->shop)->create();

    Livewire::actingAs($this->owner)
        ->test(EditStaffMember::class, ['shop' => $this->shop, 'member' => $this->staffMember])
        ->set('display_name', 'Luca B.')
        ->set('permissions', [StaffPermission::ManageServices->value, StaffPermission::ViewAllCalendars->value])
        ->set('calendar_color', '#2f6fde')
        ->set('is_bookable', false)
        ->set('sort_order', 5)
        ->set('services', [(string) $service->id])
        ->call('save')
        ->assertHasNoErrors();

    $member = $this->staffMember->refresh();
    expect($member->display_name)->toBe('Luca B.')
        ->and($member->hasPermission(StaffPermission::ManageServices))->toBeTrue()
        ->and($member->hasPermission(StaffPermission::ManageCustomers))->toBeFalse()
        ->and($member->calendar_color)->toBe('#2F6FDE')
        ->and($member->is_bookable)->toBeFalse()
        ->and($member->sort_order)->toBe(5)
        ->and($member->services()->pluck('services.id')->all())->toBe([$service->id]);
});

it('rejects services of another shop and invalid values', function () {
    $foreign = Service::factory()->for($this->otherShop)->create();

    Livewire::actingAs($this->owner)
        ->test(EditStaffMember::class, ['shop' => $this->shop, 'member' => $this->staffMember])
        ->set('services', [(string) $foreign->id])
        ->set('permissions', ['delete_everything'])
        ->set('calendar_color', 'red')
        ->set('role', 'admin')
        ->call('save')
        ->assertHasErrors(['services.0', 'permissions.0', 'calendar_color', 'role']);

    expect($this->staffMember->services()->count())->toBe(0);
});

it('promotes staff to owner and demotes an owner when another owner remains', function () {
    app(UpdateStaffMember::class)->handle($this->staffMember, staffUpdateInput($this->staffMember, ['role' => 'owner']));
    expect($this->staffMember->refresh()->role)->toBe(ShopRole::Owner);

    app(UpdateStaffMember::class)->handle($this->ownerMember, staffUpdateInput($this->ownerMember, ['role' => 'staff']));
    expect($this->ownerMember->refresh()->role)->toBe(ShopRole::Staff);
});

it('never demotes or deactivates the last owner', function (array $change, string $errorKey) {
    expect(fn () => app(UpdateStaffMember::class)->handle($this->ownerMember, staffUpdateInput($this->ownerMember, $change)))
        ->toThrow(ValidationException::class);

    Livewire::actingAs($this->owner)
        ->test(EditStaffMember::class, ['shop' => $this->shop, 'member' => $this->ownerMember])
        ->set(array_key_first($change), $change[array_key_first($change)])
        ->call('save')
        ->assertHasErrors([$errorKey]);

    $owner = $this->ownerMember->refresh();
    expect($owner->role)->toBe(ShopRole::Owner)->and($owner->is_active)->toBeTrue();
})->with([
    'demote' => [['role' => 'staff'], 'role'],
    'deactivate' => [['is_active' => false], 'is_active'],
]);

it('never removes the last owner', function () {
    expect(fn () => app(DeactivateStaffMember::class)->handle($this->ownerMember))->toThrow(ValidationException::class);

    Livewire::actingAs($this->owner)
        ->test(EditStaffMember::class, ['shop' => $this->shop, 'member' => $this->ownerMember])
        ->call('remove')
        ->assertHasErrors(['member']);

    expect($this->ownerMember->refresh()->is_active)->toBeTrue();
});

it('only lets members with a login become owners', function () {
    $noLogin = ShopMember::factory()->for($this->shop)->withoutLogin()->create();

    expect(fn () => app(UpdateStaffMember::class)->handle($noLogin, staffUpdateInput($noLogin, ['role' => 'owner'])))
        ->toThrow(ValidationException::class);
});

it('removes (deactivates) a member, who then loses access', function () {
    Livewire::actingAs($this->owner)
        ->test(EditStaffMember::class, ['shop' => $this->shop, 'member' => $this->staffMember])
        ->call('remove')
        ->assertHasNoErrors()
        ->assertRedirect(route('shop.staff.index', ['shop' => $this->shop]));

    expect($this->staffMember->refresh()->is_active)->toBeFalse()
        ->and(ShopMember::query()->find($this->staffMember->id))->not->toBeNull();

    $this->actingAs($this->staffMember->user)->get(route('shop.dashboard', ['shop' => $this->shop]))->assertNotFound();
});

it('returns 404 for a member of another shop', function () {
    $this->actingAs($this->owner)
        ->get(route('shop.staff.edit', ['shop' => $this->shop, 'member' => $this->foreignMember]))
        ->assertNotFound();
});

it('re-authorises edit actions (owner demoted meanwhile)', function (string $method) {
    $secondOwner = ShopMember::factory()->for($this->shop)->owner()->create();
    $component = Livewire::actingAs($secondOwner->user)
        ->test(EditStaffMember::class, ['shop' => $this->shop, 'member' => $this->staffMember]);

    $secondOwner->forceFill(['role' => ShopRole::Staff])->save();

    $component->set('display_name', 'Hacked')->call($method)->assertForbidden();

    expect($this->staffMember->refresh()->display_name)->toBe('Luca')
        ->and($this->staffMember->is_active)->toBeTrue();
})->with(['save', 'remove', 'resendInvitation']);

it('cannot retarget the edit form to a member of another shop', function () {
    Livewire::actingAs($this->owner)
        ->test(EditStaffMember::class, ['shop' => $this->shop, 'member' => $this->staffMember])
        ->set('memberId', $this->foreignMember->id);
})->throws(CannotUpdateLockedPropertyException::class);

it('forbids the staff index component to outsiders', function () {
    Livewire::actingAs($this->foreignMember->user)
        ->test(StaffIndex::class, ['shop' => $this->shop])
        ->assertForbidden();
});

it('renders the create and edit pages for owners', function () {
    $pending = ShopMember::factory()->for($this->shop)->withoutLogin()->inactive()->create(['invited_email' => 'x@example.com']);
    $pending->forceFill(['invitation_token' => hash('sha256', 'x')])->save();
    Service::factory()->for($this->shop)->create(['name' => 'Taglio speciale']);

    $this->actingAs($this->owner)->get(route('shop.staff.create', ['shop' => $this->shop]))
        ->assertOk()->assertSee(__('staff.create.mode_invite'));

    $this->actingAs($this->owner)->get(route('shop.staff.edit', ['shop' => $this->shop, 'member' => $this->staffMember]))
        ->assertOk()->assertSee('Taglio speciale')->assertSee(StaffPermission::ManageServices->label());

    $this->actingAs($this->owner)->get(route('shop.staff.edit', ['shop' => $this->shop, 'member' => $pending]))
        ->assertOk()->assertSee(__('staff.edit.resend'))->assertSee(__('staff.edit.cancel_invitation'));

    $this->actingAs($this->owner)->get(route('shop.staff.edit', ['shop' => $this->shop, 'member' => $this->ownerMember]))
        ->assertOk()->assertSee(__('staff.edit.last_owner_hint'))->assertDontSee(__('staff.edit.remove'));
});
