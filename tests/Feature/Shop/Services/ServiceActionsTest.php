<?php

declare(strict_types=1);

use App\Actions\Service\CreateService;
use App\Actions\Service\CreateServiceCategory;
use App\Actions\Service\DeleteService;
use App\Actions\Service\DeleteServiceCategory;
use App\Actions\Service\ReorderServiceCategories;
use App\Actions\Service\ReorderServices;
use App\Actions\Service\UpdateService;
use App\Actions\Service\UpdateServiceCategory;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\Shop;
use App\Models\ShopMember;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function serviceInput(array $overrides = []): array
{
    return array_merge([
        'name' => 'Taglio uomo',
        'description' => 'Shampoo incluso',
        'service_category_id' => '',
        'duration_minutes' => 30,
        'buffer_before_minutes' => 0,
        'buffer_after_minutes' => 5,
        'price' => '12,50',
        'vat_rate' => '22',
        'is_active' => true,
        'staff' => [],
    ], $overrides);
}

/**
 * @param  array<string, mixed>  $input
 * @return array<string, list<string>>
 */
function serviceErrors(Shop $shop, array $input): array
{
    try {
        app(CreateService::class)->handle($shop, $input);
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

beforeEach(function () {
    $this->shop = Shop::factory()->active()->create();
    $this->owner = ShopMember::factory()->for($this->shop)->owner()->create();
    $this->otherShop = Shop::factory()->active()->create();
});

it('creates a service with the price parsed into cents', function () {
    $service = app(CreateService::class)->handle($this->shop, serviceInput());

    expect($service->shop_id)->toBe($this->shop->id)
        ->and($service->price_cents)->toBe(1250)
        ->and($service->vat_rate)->toBe('22.00')
        ->and($service->duration_minutes)->toBe(30)
        ->and($service->buffer_after_minutes)->toBe(5)
        ->and($service->is_active)->toBeTrue();
});

it('stores an empty price as "prezzo su richiesta"', function () {
    $service = app(CreateService::class)->handle($this->shop, serviceInput(['price' => '  ']));

    expect($service->price_cents)->toBeNull()
        ->and($service->hasPriceOnRequest())->toBeTrue();
});

it('accepts Italian price formats', function (string $input, int $cents) {
    $service = app(CreateService::class)->handle($this->shop, serviceInput(['price' => $input]));

    expect($service->price_cents)->toBe($cents);
})->with([
    ['12', 1200],
    ['12,5', 1250],
    ['1.234,56', 123456],
    ['€ 30,00', 3000],
]);

it('rejects invalid prices', function (string $price) {
    expect(serviceErrors($this->shop, serviceInput(['price' => $price])))->toHaveKey('price');
})->with(['12.50', 'abc', '-5', '100.000,01']);

it('validates duration and buffers in 5-minute steps', function (string $field, mixed $value, bool $valid) {
    $errors = serviceErrors($this->shop, serviceInput([$field => $value]));

    expect(array_key_exists($field, $errors))->toBe(! $valid);
})->with([
    ['duration_minutes', 5, true],
    ['duration_minutes', 480, true],
    ['duration_minutes', 0, false],
    ['duration_minutes', 32, false],
    ['duration_minutes', 485, false],
    ['buffer_before_minutes', 0, true],
    ['buffer_before_minutes', 120, true],
    ['buffer_before_minutes', 7, false],
    ['buffer_after_minutes', 125, false],
]);

it('accepts only Italian VAT rates', function (mixed $rate, bool $valid) {
    expect(array_key_exists('vat_rate', serviceErrors($this->shop, serviceInput(['vat_rate' => $rate]))))->toBe(! $valid);
})->with([
    ['22', true], ['22.00', true], ['10', true], ['4', true], ['5', true], ['0', true], [21, false], ['abc', false],
]);

it('requires a name', function () {
    expect(serviceErrors($this->shop, serviceInput(['name' => ''])))->toHaveKey('name');
});

it('assigns staff and fills the pivot shop_id', function () {
    $staff = ShopMember::factory()->for($this->shop)->create();

    $service = app(CreateService::class)->handle($this->shop, serviceInput(['staff' => [$staff->id, (string) $this->owner->id]]));

    expect($service->staff()->pluck('shop_members.id')->sort()->values()->all())->toBe(collect([$staff->id, $this->owner->id])->sort()->values()->all())
        ->and(DB::table('staff_service')->where('service_id', $service->id)->pluck('shop_id')->unique()->all())->toBe([$this->shop->id]);
});

it('rejects staff of another shop, inactive or not bookable staff', function (string $kind) {
    $member = match ($kind) {
        'other shop' => ShopMember::factory()->for($this->otherShop)->create(),
        'inactive' => ShopMember::factory()->for($this->shop)->inactive()->create(),
        'not bookable' => ShopMember::factory()->for($this->shop)->create(['is_bookable' => false]),
    };

    expect(serviceErrors($this->shop, serviceInput(['staff' => [$member->id]])))->toHaveKey('staff')
        ->and(Service::query()->count())->toBe(0);
})->with(['other shop', 'inactive', 'not bookable']);

it('rejects a category of another shop', function () {
    $foreign = ServiceCategory::factory()->for($this->otherShop)->create();

    expect(serviceErrors($this->shop, serviceInput(['service_category_id' => $foreign->id])))->toHaveKey('service_category_id');
});

it('updates a service and re-syncs its staff', function () {
    $a = ShopMember::factory()->for($this->shop)->create();
    $b = ShopMember::factory()->for($this->shop)->create();
    $service = app(CreateService::class)->handle($this->shop, serviceInput(['staff' => [$a->id]]));

    app(UpdateService::class)->handle($service, serviceInput(['name' => 'Taglio e barba', 'price' => '', 'staff' => [$b->id]]));

    $service->refresh();
    expect($service->name)->toBe('Taglio e barba')
        ->and($service->price_cents)->toBeNull()
        ->and($service->staff()->pluck('shop_members.id')->all())->toBe([$b->id]);
});

it('soft deletes services', function () {
    $service = Service::factory()->for($this->shop)->create();

    app(DeleteService::class)->handle($service);

    expect(Service::query()->find($service->id))->toBeNull()
        ->and(Service::withTrashed()->find($service->id)?->trashed())->toBeTrue();
});

it('puts new services at the end and moves them within their category', function () {
    $first = app(CreateService::class)->handle($this->shop, serviceInput(['name' => 'Uno']));
    $second = app(CreateService::class)->handle($this->shop, serviceInput(['name' => 'Due']));
    $third = app(CreateService::class)->handle($this->shop, serviceInput(['name' => 'Tre']));

    expect($second->sort_order)->toBeGreaterThan($first->sort_order);

    app(ReorderServices::class)->move($third, -1);

    expect($this->shop->services()->orderBy('sort_order')->pluck('name')->all())->toBe(['Uno', 'Tre', 'Due']);

    app(ReorderServices::class)->move($first->refresh(), -1); // already first: no-op

    expect($this->shop->services()->orderBy('sort_order')->pluck('name')->all())->toBe(['Uno', 'Tre', 'Due']);
});

it('refuses to reorder services of another shop', function () {
    $mine = Service::factory()->for($this->shop)->create();
    $foreign = Service::factory()->for($this->otherShop)->create();

    app(ReorderServices::class)->handle($this->shop, [$foreign->id, $mine->id]);
})->throws(InvalidArgumentException::class);

it('manages categories and keeps services when a category is deleted', function () {
    $category = app(CreateServiceCategory::class)->handle($this->shop, 'Taglio');
    $second = app(CreateServiceCategory::class)->handle($this->shop, 'Colore');
    $service = app(CreateService::class)->handle($this->shop, serviceInput(['service_category_id' => (string) $category->id]));
    $trashed = Service::factory()->for($this->shop)->create(['service_category_id' => $category->id]);
    $trashed->delete();

    app(UpdateServiceCategory::class)->handle($category, 'Tagli');
    app(ReorderServiceCategories::class)->move($second, -1);

    expect($category->refresh()->name)->toBe('Tagli')
        ->and($this->shop->serviceCategories()->orderBy('sort_order')->pluck('name')->all())->toBe(['Colore', 'Tagli']);

    app(DeleteServiceCategory::class)->handle($category);

    expect(ServiceCategory::query()->find($category->id))->toBeNull()
        ->and($service->refresh()->service_category_id)->toBeNull()
        ->and(Service::withTrashed()->find($trashed->id)?->service_category_id)->toBeNull();
});

it('rejects duplicate category names within the same shop only', function () {
    app(CreateServiceCategory::class)->handle($this->shop, 'Taglio');
    app(CreateServiceCategory::class)->handle($this->otherShop, 'Taglio');

    expect(fn () => app(CreateServiceCategory::class)->handle($this->shop, 'Taglio'))->toThrow(ValidationException::class);
});
