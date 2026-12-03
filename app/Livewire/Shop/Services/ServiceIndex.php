<?php

declare(strict_types=1);

namespace App\Livewire\Shop\Services;

use App\Actions\Service\CreateServiceCategory;
use App\Actions\Service\DeleteService;
use App\Actions\Service\DeleteServiceCategory;
use App\Actions\Service\ReorderServiceCategories;
use App\Actions\Service\ReorderServices;
use App\Actions\Service\ToggleServiceActive;
use App\Actions\Service\UpdateServiceCategory;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\Shop;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * /gestione/{shop}/servizi: services grouped by category, inline category management, ordering
 * and active toggle. Every action re-loads the record through the locked shop (other shops' ids
 * give 404) and re-authorises it.
 */
#[Layout('components.layouts.shop')]
class ServiceIndex extends Component
{
    #[Locked]
    public Shop $shop;

    public string $newCategoryName = '';

    #[Locked]
    public ?int $editingCategoryId = null;

    public string $editingCategoryName = '';

    public function mount(Shop $shop): void
    {
        $this->authorize('viewAny', [Service::class, $shop]);

        $this->shop = $shop;
    }

    #[Computed]
    public function canManage(): bool
    {
        return auth()->user()?->can('create', [Service::class, $this->shop]) ?? false;
    }

    /**
     * @return Collection<int, ServiceCategory>
     */
    #[Computed]
    public function categories(): Collection
    {
        return $this->shop->serviceCategories()
            ->orderBy('sort_order')->orderBy('id')
            ->get();
    }

    /**
     * Services keyed by category id ('' = uncategorised).
     *
     * @return Collection<int|string, Collection<int, Service>>
     */
    #[Computed]
    public function servicesByCategory(): Collection
    {
        return $this->shop->services()
            ->withCount('staff')
            ->orderBy('sort_order')->orderBy('id')
            ->get()
            ->toBase()
            ->groupBy(fn (Service $service): string => (string) $service->service_category_id);
    }

    public function createCategory(CreateServiceCategory $action): void
    {
        $this->authorize('create', [ServiceCategory::class, $this->shop]);

        $action->handle($this->shop, $this->newCategoryName, 'newCategoryName');

        $this->reset('newCategoryName');
        $this->toast(__('services.categories.created'));
    }

    public function editCategory(int $categoryId): void
    {
        $category = $this->findCategory($categoryId);
        $this->authorize('update', $category);

        $this->editingCategoryId = $category->id;
        $this->editingCategoryName = $category->name;
        $this->resetValidation();
    }

    public function cancelEditCategory(): void
    {
        $this->reset('editingCategoryId', 'editingCategoryName');
        $this->resetValidation();
    }

    public function saveCategory(UpdateServiceCategory $action): void
    {
        if ($this->editingCategoryId === null) {
            return;
        }

        $category = $this->findCategory($this->editingCategoryId);
        $this->authorize('update', $category);

        $action->handle($category, $this->editingCategoryName, 'editingCategoryName');

        $this->cancelEditCategory();
        $this->toast(__('services.categories.updated'));
    }

    public function deleteCategory(int $categoryId, DeleteServiceCategory $action): void
    {
        $category = $this->findCategory($categoryId);
        $this->authorize('delete', $category);

        $action->handle($category);

        $this->toast(__('services.categories.deleted'));
    }

    public function moveCategory(int $categoryId, int $direction, ReorderServiceCategories $action): void
    {
        $category = $this->findCategory($categoryId);
        $this->authorize('update', $category);

        $action->move($category, $direction);
    }

    public function moveService(int $serviceId, int $direction, ReorderServices $action): void
    {
        $service = $this->findService($serviceId);
        $this->authorize('update', $service);

        $action->move($service, $direction);
    }

    public function toggleActive(int $serviceId, ToggleServiceActive $action): void
    {
        $service = $this->findService($serviceId);
        $this->authorize('update', $service);

        $action->handle($service);

        $this->toast($service->is_active ? __('services.toast.activated') : __('services.toast.deactivated'));
    }

    public function deleteService(int $serviceId, DeleteService $action): void
    {
        $service = $this->findService($serviceId);
        $this->authorize('delete', $service);

        $action->handle($service);

        $this->toast(__('services.toast.deleted'));
    }

    public function render(): View
    {
        return view('livewire.shop.services.index')
            ->layoutData([
                'title' => __('services.index.title'),
                'shopName' => $this->shop->name,
            ]);
    }

    private function findService(int $id): Service
    {
        return $this->shop->services()->findOrFail($id);
    }

    private function findCategory(int $id): ServiceCategory
    {
        return $this->shop->serviceCategories()->findOrFail($id);
    }

    private function toast(string $message): void
    {
        $this->dispatch('toast', type: 'success', message: $message);
    }
}
