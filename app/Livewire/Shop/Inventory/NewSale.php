<?php

declare(strict_types=1);

namespace App\Livewire\Shop\Inventory;

use App\Actions\Inventory\RecordSale;
use App\Enums\PaymentMethod;
use App\Livewire\Shop\Concerns\ResolvesCurrentMembership;
use App\Livewire\Shop\Inventory\Concerns\ActsAsUser;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Shop;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * /gestione/{shop}/vendite/nuova: record a product sale (any member; they are the seller). Lines are
 * picked from the active products or added by typing/scanning a SKU or barcode; customer and appointment
 * are optional (`?cliente={ulid}` / `?appuntamento={ulid}` prefill them, e.g. from the customer page).
 * Every id is re-checked by RecordSale against the member's shop. Not a till: no payments, no receipts.
 *
 * @property-read Collection<string, Product> $products
 * @property-read Customer|null $selectedCustomer
 */
#[Layout('components.layouts.shop')]
class NewSale extends Component
{
    use ActsAsUser;
    use ResolvesCurrentMembership;

    /** Appointments offered for the selected customer: from this many days ago up to tomorrow. */
    public const int APPOINTMENT_DAYS_BACK = 7;

    #[Locked]
    public Shop $shop;

    /** @var list<array{product: string, quantity: int|string}> */
    public array $lines = [['product' => '', 'quantity' => 1]];

    public string $code = '';

    public string $customerSearch = '';

    #[Locked]
    public ?string $customerUlid = null;

    public string $appointment = '';

    public string $payment_method = 'cash';

    public string $note = '';

    public function mount(Shop $shop): void
    {
        $this->authorize('create', [Sale::class, $shop]);

        $this->shop = $shop;

        $appointmentUlid = request()->query('appuntamento');
        $customerUlid = request()->query('cliente');

        if (is_string($appointmentUlid) && ($appointment = $this->visibleAppointments()->where('ulid', $appointmentUlid)->first()) !== null) {
            $customer = $this->findCustomer(null, $appointment->customer_id);
            $this->customerUlid = $customer?->ulid;
            $this->appointment = $customer !== null ? $appointment->ulid : '';
        } elseif (is_string($customerUlid)) {
            $this->customerUlid = $this->findCustomer($customerUlid)?->ulid;
        }
    }

    /**
     * Active products, keyed by ulid.
     *
     * @return Collection<string, Product>
     */
    #[Computed]
    public function products(): Collection
    {
        return $this->shop->products()
            ->where('is_active', true)
            ->orderBy('name')->orderBy('id')
            ->get()
            ->keyBy('ulid');
    }

    /**
     * @return Collection<int, Customer>
     */
    #[Computed]
    public function customerResults(): Collection
    {
        $term = trim(mb_substr($this->customerSearch, 0, 100));

        if (mb_strlen($term) < 2 || $this->customerUlid !== null) {
            return collect();
        }

        $like = '%'.addcslashes($term, '%_\\').'%';
        $digits = (string) preg_replace('/\D+/', '', $term);

        return $this->shop->customers()
            ->where(function (Builder $query) use ($like, $digits): void {
                $query->where('first_name', 'like', $like)
                    ->orWhere('last_name', 'like', $like)
                    ->orWhereRaw("CONCAT_WS(' ', first_name, last_name) like ?", [$like])
                    ->orWhere('email', 'like', $like);

                if (strlen($digits) >= 3) {
                    $query->orWhere('phone', 'like', '%'.$digits.'%');
                }
            })
            ->orderBy('first_name')->orderBy('last_name')->orderBy('id')
            ->limit(8)
            ->get();
    }

    #[Computed]
    public function selectedCustomer(): ?Customer
    {
        return $this->customerUlid === null ? null : $this->findCustomer($this->customerUlid);
    }

    /**
     * The selected customer's recent appointments the member may see (last 7 days up to tomorrow).
     *
     * @return Collection<int, Appointment>
     */
    #[Computed]
    public function appointmentOptions(): Collection
    {
        $customer = $this->selectedCustomer;

        if ($customer === null) {
            return collect();
        }

        $now = CarbonImmutable::now();

        return $this->visibleAppointments()
            ->where('customer_id', $customer->id)
            ->where('starts_at', '>=', $now->subDays(self::APPOINTMENT_DAYS_BACK))
            ->where('starts_at', '<=', $now->addDay())
            ->orderByDesc('starts_at')
            ->limit(10)
            ->get();
    }

    #[Computed]
    public function total(): int
    {
        $total = 0;

        foreach ($this->lines as $line) {
            $product = $this->products->get($line['product']);
            $quantity = filter_var($line['quantity'], FILTER_VALIDATE_INT);

            if ($product !== null && is_int($quantity) && $quantity > 0 && $quantity <= RecordSale::MAX_LINE_QUANTITY) {
                $total += $product->price_cents * $quantity;
            }
        }

        return $total;
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function paymentOptions(): array
    {
        return collect(PaymentMethod::cases())->mapWithKeys(fn (PaymentMethod $method): array => [$method->value => $method->label()])->all();
    }

    public function addLine(): void
    {
        if (count($this->lines) < RecordSale::MAX_LINES) {
            $this->lines[] = ['product' => '', 'quantity' => 1];
        }
    }

    public function removeLine(int $index): void
    {
        unset($this->lines[$index]);
        $this->lines = array_values($this->lines);

        if ($this->lines === []) {
            $this->lines = [['product' => '', 'quantity' => 1]];
        }
    }

    /**
     * Adds the product whose SKU or barcode was typed (barcode scanners type the code and press Enter):
     * one more unit if it is already on a line.
     */
    public function addByCode(): void
    {
        $code = trim($this->code);
        $this->resetValidation('code');

        if ($code === '') {
            return;
        }

        $product = $this->products->first(fn (Product $product): bool => $product->barcode === $code || ($product->sku !== null && strcasecmp($product->sku, $code) === 0));

        if ($product === null) {
            $this->addError('code', __('inventory.new_sale.code_not_found', ['code' => mb_substr($code, 0, 64)]));

            return;
        }

        foreach ($this->lines as $i => $line) {
            if ($line['product'] === $product->ulid) {
                $this->lines[$i]['quantity'] = (int) $line['quantity'] + 1;
                $this->code = '';

                return;
            }
        }

        $emptyLine = array_search('', array_column($this->lines, 'product'), true);

        if ($emptyLine !== false) {
            $this->lines[$emptyLine] = ['product' => $product->ulid, 'quantity' => 1];
        } elseif (count($this->lines) < RecordSale::MAX_LINES) {
            $this->lines[] = ['product' => $product->ulid, 'quantity' => 1];
        }

        $this->code = '';
    }

    public function selectCustomer(string $ulid): void
    {
        $customer = $this->findCustomer($ulid);

        abort_if($customer === null, 404);

        $this->customerUlid = $customer->ulid;
        $this->customerSearch = '';
        $this->appointment = '';
    }

    public function clearCustomer(): void
    {
        $this->customerUlid = null;
        $this->appointment = '';
    }

    public function save(RecordSale $action): void
    {
        $this->authorize('create', [Sale::class, $this->shop]);

        $sale = $action->handle($this->currentMembership(), [
            'lines' => array_values(array_filter($this->lines, fn (array $line): bool => $line['product'] !== '')),
            'customer' => $this->customerUlid,
            'appointment' => $this->appointment,
            'payment_method' => $this->payment_method,
            'note' => $this->note,
        ], $this->actor());

        session()->flash('toast', ['type' => 'success', 'message' => __('inventory.toast.sold')]);

        if (Gate::allows('view', $sale)) {
            $this->redirectRoute('shop.sales.show', ['shop' => $this->shop->slug, 'sale' => $sale->ulid]);

            return;
        }

        $this->redirectRoute('shop.sales.index', ['shop' => $this->shop->slug]);
    }

    public function render(): View
    {
        return view('livewire.shop.inventory.new-sale')
            ->layoutData([
                'title' => __('inventory.new_sale.title'),
                'shopName' => $this->shop->name,
            ]);
    }

    /**
     * @return Builder<Appointment>
     */
    private function visibleAppointments(): Builder
    {
        return Appointment::query()->withoutGlobalScopes()->visibleTo($this->currentMembership());
    }

    private function findCustomer(?string $ulid, ?int $id = null): ?Customer
    {
        if ($ulid === null && $id === null) {
            return null;
        }

        return $this->shop->customers()
            ->when($ulid !== null, fn (Builder $query) => $query->where('ulid', $ulid))
            ->when($id !== null, fn (Builder $query) => $query->whereKey($id))
            ->first();
    }
}
