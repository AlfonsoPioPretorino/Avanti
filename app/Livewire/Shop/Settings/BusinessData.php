<?php

declare(strict_types=1);

namespace App\Livewire\Shop\Settings;

use App\Actions\Shop\UpdateBusinessData;
use App\Rules\CodiceFiscale;
use App\Rules\CodiceSdi;
use App\Rules\PartitaIva;
use App\Rules\Pec;
use Illuminate\Contracts\View\View;

final class BusinessData extends SettingsPage
{
    public string $legal_name = '';

    public string $vat_number = '';

    public string $tax_code = '';

    public string $pec = '';

    public string $sdi_code = '';

    protected function fillForm(): void
    {
        foreach (['legal_name', 'vat_number', 'tax_code', 'pec', 'sdi_code'] as $field) {
            $this->{$field} = (string) $this->shop->getAttribute($field);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return [
            'legal_name' => ['nullable', 'string', 'max:255'],
            'vat_number' => ['nullable', 'string', 'max:20', new PartitaIva],
            'tax_code' => ['nullable', 'string', 'max:20', new CodiceFiscale],
            'pec' => ['nullable', 'string', 'max:255', new Pec],
            'sdi_code' => ['nullable', 'string', 'max:10', new CodiceSdi],
        ];
    }

    public function save(): void
    {
        $this->authorizeAction();

        /** @var array{legal_name?: string|null, vat_number?: string|null, tax_code?: string|null, pec?: string|null, sdi_code?: string|null} $data */
        $data = $this->validate();

        app(UpdateBusinessData::class)->handle($this->shop, $data);

        $this->fillForm();
        $this->saved();
    }

    public function render(): View
    {
        return $this->page('livewire.shop.settings.business-data', __('settings.tabs.business'));
    }
}
