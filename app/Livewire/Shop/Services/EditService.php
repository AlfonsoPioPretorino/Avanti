<?php

declare(strict_types=1);

namespace App\Livewire\Shop\Services;

use App\Actions\Service\CreateService;
use App\Actions\Service\DeleteService;
use App\Actions\Service\ServiceInput;
use App\Actions\Service\UpdateService;
use App\Domain\Tenancy\ShopScope;
use App\Models\Service;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Create (/servizi/nuovo) and edit (/servizi/{service}/modifica) a service. The {service} binding
 * is scoped to the shop; validation and staff checks happen in the actions.
 */
#[Layout('components.layouts.shop')]
class EditService extends Component
{
    #[Locked]
    public Shop $shop;

    #[Locked]
    public ?int $serviceId = null;

    public string $name = '';

    public string $description = '';

    public string $service_category_id = '';

    public int|string $duration_minutes = 30;

    public int|string $buffer_before_minutes = 0;

    public int|string $buffer_after_minutes = 0;

    public string $price = '';

    public string $vat_rate = ServiceInput::DEFAULT_VAT_RATE;

    public bool $is_active = true;

    /** @var list<int|string> */
    public array $staff = [];

    public function mount(Shop $shop, ?Service $service = null): void
    {
        $this->shop = $shop;

        if ($service === null) {
            $this->authorize('create', [Service::class, $shop]);

            return;
        }

        $this->authorize('update', $service);

        $this->serviceId = $service->id;
        $this->name = $service->name;
        $this->description = (string) $service->description;
        $this->service_category_id = (string) $service->service_category_id;
        $this->duration_minutes = $service->duration_minutes;
        $this->buffer_before_minutes = $service->buffer_before_minutes;
        $this->buffer_after_minutes = $service->buffer_after_minutes;
        $this->price = $service->price_cents === null ? '' : self::euroInput($service->price_cents);
        $this->vat_rate = $service->vat_rate;
        $this->is_active = $service->is_active;
        $this->staff = $service->staff()->pluck('shop_members.id')->map(fn (mixed $id): int => (int) $id)->all();
    }

    /**
     * @return array<int|string, string>
     */
    #[Computed]
    public function categoryOptions(): array
    {
        return $this->shop->serviceCategories()->orderBy('sort_order')->orderBy('id')->pluck('name', 'id')->all();
    }

    /**
     * Active, bookable members that can be assigned.
     *
     * @return Collection<int, ShopMember>
     */
    #[Computed]
    public function staffOptions(): Collection
    {
        return ShopMember::query()->withoutGlobalScope(ShopScope::class)
            ->where('shop_id', $this->shop->id)
            ->where('is_active', true)
            ->where('is_bookable', true)
            ->orderBy('sort_order')->orderBy('display_name')
            ->get();
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function vatOptions(): array
    {
        return collect(ServiceInput::VAT_RATES)
            ->mapWithKeys(fn (string $rate): array => [$rate => __('services.vat_option', ['rate' => rtrim(rtrim(str_replace('.', ',', $rate), '0'), ',')])])
            ->all();
    }

    public function save(CreateService $create, UpdateService $update): void
    {
        $input = [
            'name' => $this->name,
            'description' => $this->description,
            'service_category_id' => $this->service_category_id,
            'duration_minutes' => $this->duration_minutes,
            'buffer_before_minutes' => $this->buffer_before_minutes,
            'buffer_after_minutes' => $this->buffer_after_minutes,
            'price' => $this->price,
            'vat_rate' => $this->vat_rate,
            'is_active' => $this->is_active,
            'staff' => $this->staff,
        ];

        if ($this->serviceId === null) {
            $this->authorize('create', [Service::class, $this->shop]);
            $create->handle($this->shop, $input);
            $message = __('services.toast.created');
        } else {
            $service = $this->shop->services()->findOrFail($this->serviceId);
            $this->authorize('update', $service);
            $update->handle($service, $input);
            $message = __('services.toast.updated');
        }

        session()->flash('toast', ['type' => 'success', 'message' => $message]);
        $this->redirectRoute('shop.services.index', ['shop' => $this->shop->slug]);
    }

    public function delete(DeleteService $action): void
    {
        if ($this->serviceId === null) {
            return;
        }

        $service = $this->shop->services()->findOrFail($this->serviceId);
        $this->authorize('delete', $service);

        $action->handle($service);

        session()->flash('toast', ['type' => 'success', 'message' => __('services.toast.deleted')]);
        $this->redirectRoute('shop.services.index', ['shop' => $this->shop->slug]);
    }

    public function render(): View
    {
        $title = $this->serviceId === null ? __('services.form.create_title') : __('services.form.edit_title');

        return view('livewire.shop.services.edit', ['title' => $title])
            ->layoutData([
                'title' => $title,
                'shopName' => $this->shop->name,
            ]);
    }

    /**
     * Cents → input text without the currency symbol, e.g. 1250 → "12,50".
     */
    private static function euroInput(int $cents): string
    {
        return trim(str_replace('€', '', Money::format($cents)));
    }
}
