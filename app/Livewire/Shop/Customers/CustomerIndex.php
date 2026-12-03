<?php

declare(strict_types=1);

namespace App\Livewire\Shop\Customers;

use App\Actions\Customer\CreateGuestCustomer;
use App\Enums\AppointmentStatus;
use App\Models\Customer;
use App\Models\Shop;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * /gestione/{shop}/clienti: searchable, paginated list of the shop's customers (CRM-lite) and the
 * "Nuovo cliente" form for guests. Every active member may use it (CustomerPolicy).
 *
 * "Visits" are completed appointments; counts are shop-wide (the per-appointment history on the
 * detail page is filtered by what the member may see).
 */
#[Layout('components.layouts.shop')]
class CustomerIndex extends Component
{
    use WithPagination;

    public const int PER_PAGE = 25;

    #[Locked]
    public Shop $shop;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public string $first_name = '';

    public string $last_name = '';

    public string $email = '';

    public string $phone = '';

    public function mount(Shop $shop): void
    {
        $this->authorize('viewAny', [Customer::class, $shop]);

        $this->shop = $shop;
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function create(CreateGuestCustomer $createGuest): void
    {
        $this->authorize('create', [Customer::class, $this->shop]);

        $customer = $createGuest->handle($this->shop, [
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'email' => $this->email,
            'phone' => $this->phone,
        ]);

        session()->flash('toast', ['type' => 'success', 'message' => __('customers.toast.created', ['name' => $customer->full_name])]);
        $this->redirectRoute('shop.customers.show', ['shop' => $this->shop->slug, 'customer' => $customer->ulid]);
    }

    /**
     * @return LengthAwarePaginator<int, Customer>
     */
    #[Computed]
    public function customers(): LengthAwarePaginator
    {
        $completed = fn (Builder $query) => $query->where('status', AppointmentStatus::Completed->value);

        return Customer::query()
            ->where('customers.shop_id', $this->shop->id)
            ->tap(fn (Builder $query) => $this->applySearch($query))
            ->withCount(['appointments as visits_count' => $completed])
            ->withMax(['appointments as last_visit_at' => $completed], 'starts_at')
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->orderBy('id')
            ->paginate(self::PER_PAGE);
    }

    /**
     * Name (first, last or both), e-mail, or phone digits ("333 12" matches "+3933312…").
     *
     * @param  Builder<Customer>  $query
     */
    private function applySearch(Builder $query): void
    {
        $term = trim(mb_substr($this->search, 0, 100));

        if ($term === '') {
            return;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';
        $digits = (string) preg_replace('/\D+/', '', $term);

        $query->where(function (Builder $query) use ($like, $digits): void {
            $query->where('first_name', 'like', $like)
                ->orWhere('last_name', 'like', $like)
                ->orWhereRaw("CONCAT_WS(' ', first_name, last_name) like ?", [$like])
                ->orWhere('email', 'like', $like);

            if (strlen($digits) >= 3) {
                $query->orWhere('phone', 'like', '%'.$digits.'%');
            }
        });
    }

    public function render(): View
    {
        return view('livewire.shop.customers.index')
            ->layoutData([
                'title' => __('customers.index.title'),
                'shopName' => $this->shop->name,
            ]);
    }
}
