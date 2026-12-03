<?php

declare(strict_types=1);

use App\Enums\StaffPermission;
use App\Livewire\Shop\Services\EditService;
use App\Livewire\Shop\Services\ServiceIndex;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\Shop;
use App\Models\ShopMember;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    $this->shop = Shop::factory()->active()->create();
    $this->owner = ShopMember::factory()->for($this->shop)->owner()->create()->user;
    $this->staff = ShopMember::factory()->for($this->shop)->staff()->create()->user;
    $this->manager = ShopMember::factory()->for($this->shop)->withPermissions([StaffPermission::ManageServices])->create()->user;

    $this->otherShop = Shop::factory()->active()->create();
    $this->foreignService = Service::factory()->for($this->otherShop)->create();
    $this->foreignCategory = ServiceCategory::factory()->for($this->otherShop)->create();
});

it('lists services grouped by category with formatted prices', function () {
    $category = ServiceCategory::factory()->for($this->shop)->create(['name' => 'Barba e capelli']);
    Service::factory()->for($this->shop)->create(['name' => 'Taglio classico', 'price_cents' => 123456, 'service_category_id' => $category->id]);
    Service::factory()->for($this->shop)->priceOnRequest()->create(['name' => 'Consulenza colore']);

    $this->actingAs($this->owner)
        ->get(route('shop.services.index', ['shop' => $this->shop]))
        ->assertOk()
        ->assertSeeInOrder(['Barba e capelli', 'Taglio classico', __('services.categories.uncategorised'), 'Consulenza colore'])
        ->assertSee('€ 1.234,56')
        ->assertSee(__('services.price_on_request'))
        ->assertSee(__('services.index.add'));
});

it('shows the list read-only to staff without manage_services', function () {
    Service::factory()->for($this->shop)->create();

    $this->actingAs($this->staff)
        ->get(route('shop.services.index', ['shop' => $this->shop]))
        ->assertOk()
        ->assertDontSee(__('services.index.add'));

    $this->actingAs($this->staff)->get(route('shop.services.create', ['shop' => $this->shop]))->assertForbidden();
});

it('lets a staff member with manage_services open the create page', function () {
    $this->actingAs($this->manager)->get(route('shop.services.create', ['shop' => $this->shop]))->assertOk();
});

it('creates a service from the form', function () {
    $member = ShopMember::query()->where('shop_id', $this->shop->id)->where('user_id', $this->staff->id)->firstOrFail();

    Livewire::actingAs($this->owner)
        ->test(EditService::class, ['shop' => $this->shop])
        ->set('name', 'Piega')
        ->set('duration_minutes', 45)
        ->set('price', '18,90')
        ->set('staff', [(string) $member->id])
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('shop.services.index', ['shop' => $this->shop]));

    $service = $this->shop->services()->where('name', 'Piega')->firstOrFail();
    expect($service->price_cents)->toBe(1890)
        ->and($service->staff()->pluck('shop_members.id')->all())->toBe([$member->id]);
});

it('shows validation errors on the form', function () {
    Livewire::actingAs($this->owner)
        ->test(EditService::class, ['shop' => $this->shop])
        ->set('name', 'Piega')
        ->set('duration_minutes', 33)
        ->set('price', '12.50')
        ->set('staff', [(string) ShopMember::factory()->for($this->otherShop)->create()->id])
        ->call('save')
        ->assertHasErrors(['duration_minutes', 'price', 'staff']);

    expect($this->shop->services()->count())->toBe(0);
});

it('edits a service of the shop', function () {
    $service = Service::factory()->for($this->shop)->create(['price_cents' => 1500]);

    $this->actingAs($this->owner)
        ->get(route('shop.services.edit', ['shop' => $this->shop, 'service' => $service]))
        ->assertOk()
        ->assertSee('15,00');

    Livewire::actingAs($this->owner)
        ->test(EditService::class, ['shop' => $this->shop, 'service' => $service])
        ->assertSet('price', '15,00')
        ->set('name', 'Nuovo nome')
        ->set('price', '')
        ->call('save')
        ->assertHasNoErrors();

    expect($service->refresh()->name)->toBe('Nuovo nome')
        ->and($service->price_cents)->toBeNull();
});

it('returns 404 for a service of another shop under this shop', function () {
    $this->actingAs($this->owner)
        ->get(route('shop.services.edit', ['shop' => $this->shop, 'service' => $this->foreignService]))
        ->assertNotFound();
});

it('returns 404 for a soft-deleted service', function () {
    $service = Service::factory()->for($this->shop)->create();
    $service->delete();

    $this->actingAs($this->owner)
        ->get(route('shop.services.edit', ['shop' => $this->shop, 'service' => $service->id]))
        ->assertNotFound();
});

it('toggles, reorders and deletes services from the list', function () {
    $a = Service::factory()->for($this->shop)->create(['name' => 'A', 'sort_order' => 1]);
    $b = Service::factory()->for($this->shop)->create(['name' => 'B', 'sort_order' => 2]);

    Livewire::actingAs($this->manager)
        ->test(ServiceIndex::class, ['shop' => $this->shop])
        ->call('toggleActive', $a->id)
        ->call('moveService', $b->id, -1)
        ->call('deleteService', $a->id)
        ->assertOk();

    expect($a->refresh()->is_active)->toBeFalse()
        ->and($a->trashed())->toBeTrue()
        ->and($b->refresh()->sort_order)->toBe(1);
});

it('manages categories inline', function () {
    $component = Livewire::actingAs($this->owner)
        ->test(ServiceIndex::class, ['shop' => $this->shop])
        ->set('newCategoryName', 'Colore')
        ->call('createCategory')
        ->assertHasNoErrors()
        ->set('newCategoryName', 'Colore')
        ->call('createCategory')
        ->assertHasErrors(['newCategoryName']);

    $category = $this->shop->serviceCategories()->firstOrFail();
    $service = Service::factory()->for($this->shop)->create(['service_category_id' => $category->id]);

    $component->call('editCategory', $category->id)
        ->set('editingCategoryName', 'Colori')
        ->call('saveCategory')
        ->assertHasNoErrors()
        ->call('deleteCategory', $category->id);

    expect(ServiceCategory::query()->find($category->id))->toBeNull()
        ->and($service->refresh()->service_category_id)->toBeNull();
});

it('re-authorises every list action (staff without manage_services)', function (string $method, array $args) {
    $service = Service::factory()->for($this->shop)->create();
    $category = ServiceCategory::factory()->for($this->shop)->create();
    $args = array_map(fn ($arg) => match ($arg) {
        'service' => $service->id,
        'category' => $category->id,
        default => $arg,
    }, $args);

    Livewire::actingAs($this->staff)
        ->test(ServiceIndex::class, ['shop' => $this->shop])
        ->call($method, ...$args)
        ->assertForbidden();

    expect($service->refresh()->is_active)->toBeTrue()
        ->and($service->trashed())->toBeFalse()
        ->and(ServiceCategory::query()->find($category->id))->not->toBeNull();
})->with([
    'toggleActive' => ['toggleActive', ['service']],
    'deleteService' => ['deleteService', ['service']],
    'moveService' => ['moveService', ['service', 1]],
    'deleteCategory' => ['deleteCategory', ['category']],
    'editCategory' => ['editCategory', ['category']],
    'moveCategory' => ['moveCategory', ['category', 1]],
]);

it('refuses list actions on records of another shop', function (string $method, array $args) {
    $args = array_map(fn ($arg) => match ($arg) {
        'service' => $this->foreignService->id,
        'category' => $this->foreignCategory->id,
        default => $arg,
    }, $args);

    Livewire::actingAs($this->owner)
        ->test(ServiceIndex::class, ['shop' => $this->shop])
        ->call($method, ...$args)
        ->assertNotFound();

    expect($this->foreignService->refresh()->is_active)->toBeTrue()
        ->and($this->foreignService->trashed())->toBeFalse()
        ->and(ServiceCategory::query()->find($this->foreignCategory->id))->not->toBeNull();
})->with([
    'toggleActive' => ['toggleActive', ['service']],
    'deleteService' => ['deleteService', ['service']],
    'moveService' => ['moveService', ['service', 1]],
    'deleteCategory' => ['deleteCategory', ['category']],
    'editCategory' => ['editCategory', ['category']],
]);

it('cannot point the edit form at another shop service', function () {
    $service = Service::factory()->for($this->shop)->create();

    Livewire::actingAs($this->owner)
        ->test(EditService::class, ['shop' => $this->shop, 'service' => $service])
        ->set('serviceId', $this->foreignService->id);
})->throws(CannotUpdateLockedPropertyException::class);

it('re-checks permission on save when it was revoked meanwhile', function () {
    $service = Service::factory()->for($this->shop)->create(['name' => 'Originale']);
    $component = Livewire::actingAs($this->manager)->test(EditService::class, ['shop' => $this->shop, 'service' => $service]);

    ShopMember::query()->where('shop_id', $this->shop->id)->where('user_id', $this->manager->id)
        ->firstOrFail()->update(['permissions' => []]);

    $component->set('name', 'Cambiato')->call('save')->assertForbidden();

    expect($service->refresh()->name)->toBe('Originale');
});
