<?php

declare(strict_types=1);

use App\Actions\Account\ExportUserData;
use App\Enums\ConsentType;
use App\Enums\ShopRole;
use App\Models\Appointment;
use App\Models\Consent;
use App\Models\Customer;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * @return array{0: User, 1: Shop, 2: Customer, 3: Appointment}
 */
function exportFixture(): array
{
    $user = User::factory()->create([
        'first_name' => 'Giulia', 'last_name' => 'Bianchi', 'email' => 'giulia@example.com', 'phone' => '+393331234567',
    ]);
    Consent::factory()->for($user)->type(ConsentType::Terms)->create();
    Consent::factory()->for($user)->type(ConsentType::Marketing)->create(['document_version' => '2026-12-01']);

    $shop = Shop::factory()->published()->create(['name' => 'Barberia Uno', 'timezone' => 'Europe/Rome']);
    $customer = Customer::factory()->for($shop)->forUser($user)->create([
        'first_name' => 'Giulia', 'email' => 'giulia@example.com', 'notes' => 'NOTA-PRIVATA-NEGOZIO',
    ]);
    $appointment = Appointment::factory()->for($shop)->forCustomer($customer)
        ->at(CarbonImmutable::parse('2027-01-12 09:30', 'UTC'))
        ->create(['customer_note' => 'Arrivo 5 minuti prima']);
    DB::table('appointments')->where('id', $appointment->id)->update(['internal_note' => 'NOTA-INTERNA']);

    DB::table('favourites')->insert(['user_id' => $user->id, 'shop_id' => $shop->id, 'created_at' => now()]);
    ShopMember::factory()->for(Shop::factory()->create(['name' => 'Salone Due']))->state(['user_id' => $user->id, 'display_name' => 'Giulia B.'])->create();

    return [$user, $shop, $customer, $appointment];
}

it('builds the export with profile, consents, favourites, shop profiles, appointments and memberships', function (): void {
    [$user, $shop, , $appointment] = exportFixture();

    $data = app(ExportUserData::class)->handle($user);

    expect($data['profile'])->toMatchArray([
        'first_name' => 'Giulia', 'last_name' => 'Bianchi', 'email' => 'giulia@example.com', 'phone' => '+393331234567',
    ])
        ->and($data['consents'])->toHaveCount(2)
        ->and(array_column($data['consents'], 'type'))->toBe(['terms', 'marketing'])
        ->and($data['consents'][1]['document_version'])->toBe('2026-12-01')
        ->and($data['favourites'][0]['shop'])->toBe('Barberia Uno')
        ->and($data['shops'])->toHaveCount(1)
        ->and($data['shops'][0]['shop'])->toBe('Barberia Uno')
        ->and($data['shops'][0]['customer_profile']['email'])->toBe('giulia@example.com')
        ->and($data['shops'][0]['appointments'][0])->toMatchArray([
            'id' => $appointment->ulid,
            'service' => 'Taglio uomo',
            'starts_at_utc' => '2027-01-12T09:30:00+00:00',
            'starts_at_local' => '2027-01-12T10:30:00+01:00',
            'status' => 'confirmed',
            'price_cents' => 2500,
            'customer_note' => 'Arrivo 5 minuti prima',
        ])
        ->and($data['memberships'])->toBe([[
            'shop' => 'Salone Due',
            'role' => ShopRole::Staff->value,
            'display_name' => 'Giulia B.',
            'is_active' => true,
            'created_at' => $data['memberships'][0]['created_at'],
        ]]);
});

it('excludes secrets, the shops\' private notes and other users\' data', function (): void {
    [$user, $shop] = exportFixture();
    $other = User::factory()->create(['email' => 'altro@example.com']);
    Customer::factory()->for($shop)->forUser($other)->create(['email' => 'altro@example.com']);
    Consent::factory()->for($other)->create();

    $json = json_encode(app(ExportUserData::class)->handle($user), JSON_THROW_ON_ERROR);

    expect($json)->not->toContain($user->getAuthPassword())
        ->not->toContain('password')
        ->not->toContain('remember_token')
        ->not->toContain('NOTA-PRIVATA-NEGOZIO')
        ->not->toContain('NOTA-INTERNA')
        ->not->toContain('no_show')
        ->not->toContain('altro@example.com');
});

it('downloads the export as JSON after the password check', function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-03 23:30', 'UTC'));
    [$user] = exportFixture();

    $response = $this->actingAs($user)
        ->post(route('account.export'), ['export_password' => 'password'])
        ->assertOk()
        ->assertHeader('content-type', 'application/json; charset=UTF-8')
        ->assertDownload('avanti-dati-2026-12-04.json');

    $data = json_decode($response->streamedContent(), true, flags: JSON_THROW_ON_ERROR);
    expect($data['profile']['email'])->toBe('giulia@example.com');
    CarbonImmutable::setTestNow();
});

it('requires login and the current password', function (): void {
    $this->post(route('account.export'), ['export_password' => 'password'])->assertRedirect(route('login'));

    $user = User::factory()->create();
    $this->actingAs($user)->from(route('account.privacy'))
        ->post(route('account.export'), ['export_password' => 'sbagliata'])
        ->assertRedirect(route('account.privacy'))
        ->assertSessionHasErrors('export_password');

    $this->actingAs($user)->post(route('account.export'), [])->assertSessionHasErrors('export_password');
});

it('throttles exports to 3 per hour per user', function (): void {
    $user = User::factory()->create();

    foreach (range(1, 3) as $i) {
        $this->actingAs($user)->post(route('account.export'), ['export_password' => 'password'])->assertOk();
    }

    $this->actingAs($user)->post(route('account.export'), ['export_password' => 'password'])
        ->assertSessionHasErrors(['export_password' => __('account.export.throttled', ['minutes' => 60])]);

    // Another user is not affected.
    $this->actingAs(User::factory()->create())->post(route('account.export'), ['export_password' => 'password'])->assertOk();

    $this->travel(61)->minutes();
    $this->actingAs($user)->post(route('account.export'), ['export_password' => 'password'])->assertOk();
});

it('shows the privacy page', function (): void {
    $this->get(route('account.privacy'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create())->get(route('account.privacy'))
        ->assertOk()
        ->assertSee(__('account.export.title'))
        ->assertSee(__('account.delete.title'))
        ->assertSee(route('account.favourites'))
        ->assertDontSee('account.export.')
        ->assertDontSee('account.delete.');

    expect(route('account.privacy', absolute: false))->toBe('/account/privacy');
});
