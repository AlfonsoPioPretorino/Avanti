<?php

declare(strict_types=1);

namespace App\Livewire\Shop\Settings;

use App\Actions\Shop\ShopProfileRules;
use App\Actions\Shop\UpdateShopLocation;
use App\Actions\Shop\UpdateShopProfile;
use App\Domain\Geo\Address;
use App\Domain\Geo\Coordinates;
use App\Domain\Geo\MapTiles;
use App\Domain\Geo\ShopLocation;
use App\Domain\Shop\PublicUrl;
use App\Models\Category;
use Illuminate\Contracts\View\View;

final class Profile extends SettingsPage
{
    public string $name = '';

    public string $category_id = '';

    public string $description = '';

    public string $address_line = '';

    public string $postal_code = '';

    public string $city = '';

    public string $province = '';

    public string $phone = '';

    public string $email = '';

    public string $website = '';

    protected function fillForm(): void
    {
        $shop = $this->shop;

        $this->name = $shop->name;
        $this->category_id = (string) $shop->category_id;

        foreach (['description', 'address_line', 'postal_code', 'city', 'province', 'phone', 'email', 'website'] as $field) {
            $this->{$field} = (string) $shop->getAttribute($field);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return ShopProfileRules::rules();
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return ShopProfileRules::messages();
    }

    public function save(): void
    {
        $this->authorizeAction();

        $this->province = strtoupper(trim($this->province));
        $this->postal_code = trim($this->postal_code);
        $this->website = UpdateShopProfile::normaliseWebsite($this->website) ?? '';

        /** @var array{name: string, category_id: string, description?: string|null, address_line?: string|null, postal_code?: string|null, city?: string|null, province?: string|null, phone?: string|null, email?: string|null, website?: string|null} $data */
        $data = $this->validate();

        app(UpdateShopProfile::class)->handle($this->shop, $data);

        $this->fillForm();
        $this->saved();
    }

    /** Map pin placed or dragged by the owner (coordinates from the browser, validated here). */
    public function saveLocation(mixed $latitude, mixed $longitude): void
    {
        $this->authorizeAction();

        $coordinates = Coordinates::tryFrom($latitude, $longitude);

        if ($coordinates === null) {
            $this->dispatch('toast', type: 'error', message: __('maps.settings.invalid'));

            return;
        }

        app(UpdateShopLocation::class)->place($this->shop, $coordinates);

        $this->saved(__('maps.settings.saved'));
    }

    /** Drops a hand-placed pin and locates the shop from its address again (queued). */
    public function useAddressLocation(): void
    {
        $this->authorizeAction();

        app(UpdateShopLocation::class)->useAddress($this->shop);

        $this->saved(__('maps.settings.recomputing'));
    }

    public function render(): View
    {
        $coordinates = ShopLocation::coordinates($this->shop);

        return $this->page('livewire.shop.settings.profile', __('settings.tabs.profile'), [
            'categories' => Category::query()->ordered()->pluck('name', 'id')->all(),
            'publicUrl' => PublicUrl::for($this->shop),
            'location' => [
                'coordinates' => $coordinates,
                'source' => ShopLocation::source($this->shop),
                'hasAddress' => Address::fromShop($this->shop)->isLocatable(),
                'map' => [
                    'tiles' => MapTiles::config(),
                    'lat' => $coordinates?->latitude,
                    'lng' => $coordinates?->longitude,
                    'fallback' => MapTiles::ITALY,
                    'label' => __('maps.settings.pin_label'),
                ],
            ],
        ]);
    }
}
