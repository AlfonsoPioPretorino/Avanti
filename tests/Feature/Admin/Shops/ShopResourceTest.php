<?php

declare(strict_types=1);

use App\Enums\ShopRole;
use App\Enums\ShopStatus;
use App\Filament\Resources\Shops\Actions\ShopActions;
use App\Filament\Resources\Shops\Pages\EditShop;
use App\Filament\Resources\Shops\Pages\ListShops;
use App\Filament\Resources\Shops\Pages\ViewShop;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->superAdmin()->create();
    $this->actingAs($this->admin);
});

it('forbids the resource to regular users and blocked admins', function () {
    $shop = Shop::factory()->create();

    $this->actingAs(User::factory()->create())->get('/admin/shops')->assertForbidden();
    $this->actingAs(User::factory()->create())->get("/admin/shops/{$shop->slug}")->assertForbidden();
    $this->actingAs(User::factory()->superAdmin()->blocked()->create())->get('/admin/shops')->assertForbidden();
});

it('lists shops with status, owners and Italian dates', function () {
    $shop = Shop::factory()->published()->create(['name' => 'Barberia Rossi', 'city' => 'Bari', 'created_at' => '2026-03-05 10:00:00']);
    $owner = User::factory()->create(['first_name' => 'Mario', 'last_name' => 'Rossi']);
    ShopMember::factory()->for($shop)->owner()->for($owner)->create();

    $this->get('/admin/shops')
        ->assertOk()
        ->assertSee('Barberia Rossi')
        ->assertSee('Bari')
        ->assertSee('Mario Rossi')
        ->assertSee(ShopStatus::Active->label())
        ->assertSee('05/03/2026');
});

it('filters by status, published and trashed', function () {
    $active = Shop::factory()->published()->create();
    $draft = Shop::factory()->create();
    $suspended = Shop::factory()->suspended()->create();
    $deleted = Shop::factory()->create();
    $deleted->delete();

    Livewire::test(ListShops::class)
        ->assertCanSeeTableRecords([$active, $draft, $suspended])
        ->assertCanNotSeeTableRecords([$deleted])
        ->filterTable('status', ShopStatus::Suspended->value)
        ->assertCanSeeTableRecords([$suspended])
        ->assertCanNotSeeTableRecords([$active, $draft]);

    Livewire::test(ListShops::class)
        ->filterTable('is_published', true)
        ->assertCanSeeTableRecords([$active])
        ->assertCanNotSeeTableRecords([$draft, $suspended]);

    Livewire::test(ListShops::class)
        ->filterTable('trashed', false)
        ->assertCanSeeTableRecords([$deleted])
        ->assertCanNotSeeTableRecords([$active]);
});

it('filters by category', function () {
    $category = Category::factory()->create();
    $inCategory = Shop::factory()->create(['category_id' => $category->id]);
    $other = Shop::factory()->create();

    Livewire::test(ListShops::class)
        ->filterTable('category_id', $category->id)
        ->assertCanSeeTableRecords([$inCategory])
        ->assertCanNotSeeTableRecords([$other]);
});

it('searches by name, slug, city and owner email', function () {
    $a = Shop::factory()->create(['name' => 'Salone Aurora', 'slug' => 'salone-aurora', 'city' => 'Lecce']);
    $b = Shop::factory()->create(['name' => 'Studio Bianchi', 'slug' => 'studio-bianchi', 'city' => 'Taranto']);
    ShopMember::factory()->for($b)->owner()->for(User::factory()->state(['email' => 'titolare@bianchi.test']))->create();
    // A staff member's email must not match the owner search.
    ShopMember::factory()->for($a)->staff()->for(User::factory()->state(['email' => 'staff@bianchi.test']))->create();

    Livewire::test(ListShops::class)->searchTable('Aurora')->assertCanSeeTableRecords([$a])->assertCanNotSeeTableRecords([$b]);
    Livewire::test(ListShops::class)->searchTable('studio-bianchi')->assertCanSeeTableRecords([$b])->assertCanNotSeeTableRecords([$a]);
    Livewire::test(ListShops::class)->searchTable('Lecce')->assertCanSeeTableRecords([$a])->assertCanNotSeeTableRecords([$b]);
    Livewire::test(ListShops::class)->searchTable('titolare@bianchi')->assertCanSeeTableRecords([$b])->assertCanNotSeeTableRecords([$a]);
});

it('shows a shop with its members and booking settings', function () {
    $shop = Shop::factory()->active()->create(['name' => 'Centro Estetico Luna', 'legal_name' => 'Luna S.r.l.']);
    ShopMember::factory()->for($shop)->owner()->for(User::factory()->state(['email' => 'owner@luna.test']))->create(['display_name' => 'Giulia']);
    ShopMember::factory()->for($shop)->staff()->withoutLogin()->create(['display_name' => 'Paolo']);

    $this->get("/admin/shops/{$shop->slug}")
        ->assertOk()
        ->assertSee('Centro Estetico Luna')
        ->assertSee('Giulia')
        ->assertSee('owner@luna.test')
        ->assertSee('Paolo')
        ->assertSee(ShopRole::Owner->label())
        ->assertSee(ShopRole::Staff->label())
        ->assertSee('Luna S.r.l.')
        ->assertSee(__('admin.shops.fields.cancellation_notice_hours'));
});

it('edits the basic profile and audits the diff', function () {
    $shop = Shop::factory()->active()->create(['name' => 'Vecchio Nome', 'city' => 'Bari', 'province' => 'BA', 'phone' => '+390801234567', 'website' => null]);

    Livewire::test(EditShop::class, ['record' => $shop->slug])
        ->fillForm(['name' => 'Nuovo Nome', 'province' => 'le', 'website' => 'www.esempio.it'])
        ->call('save')
        ->assertHasNoFormErrors();

    $shop->refresh();
    $log = AuditLog::query()->where('action', 'shop.updated')->sole();

    expect($shop->name)->toBe('Nuovo Nome')
        ->and($shop->province)->toBe('LE')
        ->and($shop->website)->toBe('https://www.esempio.it')
        ->and($shop->status)->toBe(ShopStatus::Active)
        ->and($log->actor_user_id)->toBe($this->admin->id)
        ->and($log->subject_id)->toBe($shop->id)
        ->and($log->impersonated_shop_id)->toBeNull()
        ->and($log->changes)->toEqual([
            'name' => ['Vecchio Nome', 'Nuovo Nome'],
            'province' => ['BA', 'LE'],
            'website' => [null, 'https://www.esempio.it'],
        ]);
});

it('validates the profile form and does not expose status fields', function () {
    $shop = Shop::factory()->create();

    Livewire::test(EditShop::class, ['record' => $shop->slug])
        ->fillForm(['name' => '', 'postal_code' => '123'])
        ->call('save')
        ->assertHasFormErrors(['name' => 'required', 'postal_code' => 'regex'])
        ->assertFormFieldDoesNotExist('status')
        ->assertFormFieldDoesNotExist('is_published')
        ->assertFormFieldDoesNotExist('slug');

    expect(AuditLog::query()->count())->toBe(0);
});

it('suspends with a reason and members then get 403', function () {
    $shop = Shop::factory()->published()->create();
    $owner = ShopMember::factory()->for($shop)->owner()->create()->user;

    Livewire::test(ViewShop::class, ['record' => $shop->slug])
        ->callAction('suspend', ['reason' => 'Segnalazioni ripetute'])
        ->assertHasNoActionErrors();

    $log = AuditLog::query()->where('action', 'shop.suspended')->sole();

    expect($shop->refresh()->status)->toBe(ShopStatus::Suspended)
        ->and($shop->is_published)->toBeTrue()
        ->and($log->changes)->toEqual(['status' => ['active', 'suspended'], 'reason' => 'Segnalazioni ripetute']);

    $this->actingAs($owner)->get(route('shop.dashboard', $shop))->assertForbidden();
});

it('reactivates to the status the shop had before the suspension', function (bool $published, ShopStatus $before) {
    $shop = Shop::factory()->state(['status' => $before, 'is_published' => $published])->create();

    Livewire::test(ViewShop::class, ['record' => $shop->slug])
        ->assertActionHidden('reactivate')
        ->callAction('suspend', ['reason' => null]);

    Livewire::test(ViewShop::class, ['record' => $shop->slug])
        ->assertActionHidden('suspend')
        ->callAction('reactivate');

    $log = AuditLog::query()->where('action', 'shop.reactivated')->sole();

    expect($shop->refresh()->status)->toBe($before)
        ->and($shop->is_published)->toBe($published)
        ->and($log->changes)->toBe(['status' => ['suspended', $before->value]])
        ->and(AuditLog::query()->where('action', 'shop.suspended')->sole()->changes)->toBe(['status' => [$before->value, 'suspended']]);
})->with([
    'active, published' => [true, ShopStatus::Active],
    'active, unpublished' => [false, ShopStatus::Active],
    'draft (never published)' => [false, ShopStatus::Draft],
]);

it('reactivates seeded suspended shops by publication when there is no audit row', function () {
    $published = Shop::factory()->suspended()->create(['is_published' => true]);
    $unpublished = Shop::factory()->suspended()->create();

    Livewire::test(ViewShop::class, ['record' => $published->slug])->callAction('reactivate');
    Livewire::test(ViewShop::class, ['record' => $unpublished->slug])->callAction('reactivate');

    expect($published->refresh()->status)->toBe(ShopStatus::Active)
        ->and($unpublished->refresh()->status)->toBe(ShopStatus::Draft);
});

it('assigns a new verified user as owner (not bookable) and audits it', function () {
    $shop = Shop::factory()->active()->create();
    ShopMember::factory()->for($shop)->owner()->create();
    $user = User::factory()->create(['first_name' => 'Anna', 'last_name' => 'Verdi']);

    Livewire::test(ViewShop::class, ['record' => $shop->slug])
        ->callAction('assignOwner', ['user_id' => $user->id])
        ->assertHasNoActionErrors();

    $member = ShopMember::query()->where('shop_id', $shop->id)->where('user_id', $user->id)->sole();
    $log = AuditLog::query()->where('action', 'shop.owner_assigned')->sole();

    expect($member->role)->toBe(ShopRole::Owner)
        ->and($member->is_active)->toBeTrue()
        ->and($member->is_bookable)->toBeFalse()
        ->and($member->display_name)->toBe('Anna Verdi')
        ->and($shop->owners()->count())->toBe(2)
        ->and($log->subject_id)->toBe($shop->id)
        ->and($log->changes)->toMatchArray(['user_id' => $user->id, 'member_id' => $member->id, 'membership' => 'created']);
});

it('promotes an existing (inactive) staff member to active owner', function () {
    $shop = Shop::factory()->active()->create();
    $member = ShopMember::factory()->for($shop)->staff()->inactive()->create();

    Livewire::test(ViewShop::class, ['record' => $shop->slug])
        ->callAction('assignOwner', ['user_id' => $member->user_id])
        ->assertHasNoActionErrors();

    $member->refresh();
    $log = AuditLog::query()->where('action', 'shop.owner_assigned')->sole();

    expect($member->role)->toBe(ShopRole::Owner)
        ->and($member->is_active)->toBeTrue()
        ->and(ShopMember::query()->where('shop_id', $shop->id)->count())->toBe(1)
        ->and($log->changes)->toMatchArray(['membership' => 'promoted', 'previous' => ['role' => 'staff', 'is_active' => false]]);
});

it('rejects unverified or blocked users as owners', function () {
    $shop = Shop::factory()->active()->create();

    foreach ([User::factory()->unverified()->create(), User::factory()->blocked()->create()] as $user) {
        Livewire::test(ViewShop::class, ['record' => $shop->slug])
            ->callAction('assignOwner', ['user_id' => $user->id])
            ->assertHasActionErrors(['user_id']);
    }

    expect(ShopMember::query()->where('shop_id', $shop->id)->count())->toBe(0)
        ->and(AuditLog::query()->count())->toBe(0);
});

it('only offers verified, non-blocked users in the owner search', function () {
    User::factory()->create(['email' => 'ok@cerca.test']);
    User::factory()->unverified()->create(['email' => 'unverified@cerca.test']);
    User::factory()->blocked()->create(['email' => 'blocked@cerca.test']);

    $results = ShopActions::searchVerifiedUsers('cerca.test');

    expect(implode(' ', $results))->toContain('ok@cerca.test')
        ->not->toContain('unverified@')
        ->not->toContain('blocked@');
});

it('soft deletes and restores a shop, auditing both', function () {
    $shop = Shop::factory()->active()->create();
    $owner = ShopMember::factory()->for($shop)->owner()->create()->user;

    Livewire::test(ViewShop::class, ['record' => $shop->slug])
        ->callAction(DeleteAction::class);

    expect(Shop::withTrashed()->find($shop->id)?->trashed())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'shop.deleted')->sole()->subject_id)->toBe($shop->id);

    $this->actingAs($owner)->get('/gestione/'.$shop->slug)->assertNotFound();
    $this->actingAs($this->admin);

    Livewire::test(ViewShop::class, ['record' => $shop->slug])
        ->assertActionHidden('impersonate')
        ->assertActionHidden('suspend')
        ->callAction(RestoreAction::class);

    expect($shop->refresh()->trashed())->toBeFalse()
        ->and(AuditLog::query()->where('action', 'shop.restored')->sole()->subject_id)->toBe($shop->id);
});

it('has no bulk actions, no create and no force delete', function () {
    $shop = Shop::factory()->create();

    $list = Livewire::test(ListShops::class)->assertActionDoesNotExist('create');

    expect($list->instance()->getTable()->getFlatBulkActions())->toBe([]);

    Livewire::test(ViewShop::class, ['record' => $shop->slug])
        ->assertActionDoesNotExist('forceDelete');
});
