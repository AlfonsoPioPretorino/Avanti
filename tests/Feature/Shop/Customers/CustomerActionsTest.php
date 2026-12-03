<?php

declare(strict_types=1);

use App\Actions\Customer\CreateGuestCustomer;
use App\Actions\Customer\UpdateCustomer;
use App\Actions\Customer\UpdateCustomerNotes;
use App\Models\Customer;
use App\Models\Shop;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->shop = Shop::factory()->active()->create();
});

/**
 * @param  array<string, mixed>  $input
 * @return array<string, list<string>>
 */
function guestCustomerErrors(Shop $shop, array $input): array
{
    try {
        app(CreateGuestCustomer::class)->handle($shop, $input);
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

it('creates a guest customer with a normalised phone and e-mail', function () {
    $customer = app(CreateGuestCustomer::class)->handle($this->shop, [
        'first_name' => '  Mario ',
        'last_name' => 'Rossi',
        'email' => ' Mario.Rossi@Example.COM ',
        'phone' => '333 123 4567',
        // Not fillable / not part of the contract: ignored.
        'shop_id' => 999,
        'user_id' => 1,
        'no_show_count' => 7,
        'notes' => 'injected',
    ]);

    expect($customer->fresh())
        ->shop_id->toBe($this->shop->id)
        ->user_id->toBeNull()
        ->first_name->toBe('Mario')
        ->last_name->toBe('Rossi')
        ->email->toBe('mario.rossi@example.com')
        ->phone->toBe('+393331234567')
        ->notes->toBeNull()
        ->no_show_count->toBe(0)
        ->and($customer->ulid)->not->toBeEmpty();
});

it('accepts a guest with only a phone or only an e-mail', function () {
    $byPhone = app(CreateGuestCustomer::class)->handle($this->shop, ['first_name' => 'Anna', 'phone' => '+44 20 7946 0958']);
    $byEmail = app(CreateGuestCustomer::class)->handle($this->shop, ['first_name' => 'Luca', 'email' => 'luca@example.com', 'phone' => '']);

    expect($byPhone->phone)->toBe('+442079460958')
        ->and($byPhone->email)->toBeNull()
        ->and($byPhone->last_name)->toBeNull()
        ->and($byEmail->phone)->toBeNull();
});

it('validates guest customers', function (array $input, string $field) {
    expect(guestCustomerErrors($this->shop, $input))->toHaveKey($field);
    expect(Customer::query()->count())->toBe(0);
})->with([
    'missing first name' => [['first_name' => '', 'phone' => '3331234567'], 'first_name'],
    'first name too long' => [['first_name' => str_repeat('a', 81), 'phone' => '3331234567'], 'first_name'],
    'last name too long' => [['first_name' => 'Mario', 'last_name' => str_repeat('a', 81), 'phone' => '3331234567'], 'last_name'],
    'no contact' => [['first_name' => 'Mario', 'phone' => ' ', 'email' => ''], 'phone'],
    'invalid e-mail' => [['first_name' => 'Mario', 'email' => 'not-an-email'], 'email'],
    'invalid phone' => [['first_name' => 'Mario', 'phone' => '123'], 'phone'],
    'non-string name' => [['first_name' => ['x'], 'phone' => '3331234567'], 'first_name'],
]);

it('uses Italian validation messages', function () {
    expect(guestCustomerErrors($this->shop, ['first_name' => 'Mario'])['phone'][0])
        ->toBe(__('customers.validation.contact_required'));
});

it('updates the contact data of a guest', function () {
    $customer = Customer::factory()->for($this->shop)->create();

    app(UpdateCustomer::class)->handle($customer, [
        'first_name' => 'Giulia', 'last_name' => '', 'email' => 'giulia@example.com', 'phone' => '',
    ]);

    expect($customer->fresh())
        ->first_name->toBe('Giulia')
        ->last_name->toBeNull()
        ->email->toBe('giulia@example.com')
        ->phone->toBeNull();
});

it('refuses to update the contact data of a customer with an account', function () {
    $customer = Customer::factory()->for($this->shop)->forUser()->create();

    app(UpdateCustomer::class)->handle($customer, ['first_name' => 'X', 'phone' => '3331234567']);
})->throws(LogicException::class);

it('saves notes up to 2000 characters and clears blank notes', function () {
    $customer = Customer::factory()->for($this->shop)->create();
    $action = app(UpdateCustomerNotes::class);

    $action->handle($customer, '  Preferisce la sfumatura bassa.  ');
    expect($customer->fresh()->notes)->toBe('Preferisce la sfumatura bassa.');

    $action->handle($customer, str_repeat('a', 2000));
    expect($customer->fresh()->notes)->toHaveLength(2000);

    $action->handle($customer, '   ');
    expect($customer->fresh()->notes)->toBeNull();

    expect(fn () => $action->handle($customer, str_repeat('a', 2001)))->toThrow(ValidationException::class);
});
