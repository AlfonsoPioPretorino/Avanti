<?php

declare(strict_types=1);

namespace App\Livewire\Shop\Settings;

use App\Models\Shop;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Base for the settings pages (/gestione/{shop}/impostazioni/*). The ability (owner-only `update` by
 * default) is checked in mount AND at the start of every action, because Livewire actions are separate
 * requests that a former owner or a staff member could replay.
 */
#[Layout('components.layouts.shop')]
abstract class SettingsPage extends Component
{
    #[Locked]
    public Shop $shop;

    public function mount(Shop $shop): void
    {
        $this->authorize($this->ability(), $shop);

        $this->shop = $shop;

        $this->fillForm();
    }

    protected function ability(): string
    {
        return 'update';
    }

    protected function fillForm(): void {}

    protected function authorizeAction(): void
    {
        $this->authorize($this->ability(), $this->shop);
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        /** @var array<string, string> $fields */
        $fields = __('settings.fields');

        return $fields;
    }

    protected function saved(?string $message = null): void
    {
        $this->dispatch('toast', type: 'success', message: $message ?? __('settings.saved'));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function page(string $view, string $title, array $data = []): View
    {
        return view($view, $data)->layoutData([
            'title' => $title.' · '.__('settings.title'),
            'shopName' => $this->shop->name,
        ]);
    }
}
