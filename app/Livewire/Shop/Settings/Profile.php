<?php

declare(strict_types=1);

namespace App\Livewire\Shop\Settings;

use App\Actions\Shop\UpdateShopProfile;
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
        return [
            'name' => ['required', 'string', 'max:120'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'description' => ['nullable', 'string', 'max:2000'],
            'address_line' => ['nullable', 'string', 'max:255'],
            'postal_code' => ['nullable', 'regex:/^\d{5}$/'],
            'city' => ['nullable', 'string', 'max:120'],
            'province' => ['nullable', 'regex:/^[A-Z]{2}$/'],
            'phone' => ['nullable', 'string', 'max:30', 'phone:INTERNATIONAL,IT'],
            'email' => ['nullable', 'email', 'max:255'],
            'website' => ['nullable', 'url:http,https', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'postal_code.regex' => __('settings.validation.postal_code'),
            'province.regex' => __('settings.validation.province'),
        ];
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

    public function render(): View
    {
        return $this->page('livewire.shop.settings.profile', __('settings.tabs.profile'), [
            'categories' => Category::query()->ordered()->pluck('name', 'id')->all(),
            'publicUrl' => PublicUrl::for($this->shop),
        ]);
    }
}
