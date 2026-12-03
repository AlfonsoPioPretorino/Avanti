<?php

declare(strict_types=1);

namespace App\Livewire\Shop\Calendar;

use App\Domain\Calendar\BookingOutcome;
use App\Domain\Calendar\ShopBooking;
use App\Domain\Calendar\WallClock;
use App\Domain\Hours\LocalDateTime;
use App\Livewire\Shop\Calendar\Concerns\LoadsShopAppointments;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Shop;
use App\Models\ShopMember;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use LogicException;

/**
 * Manual booking dialog (docs/01-PRODUCT-SPEC.md §4.7): service, member (AppointmentPolicy::create),
 * local date/time, an existing customer of this shop or a new guest, notes. Conflicts with the
 * availability rules are shown as warnings and need an explicit confirmation; an overlap needs the
 * double-booking confirmation, offered only with Gate `doubleBook`. Creation goes through ShopBooking
 * → App\Actions\Booking\CreateAppointment (source manual).
 */
class ManualBooking extends Component
{
    use LoadsShopAppointments;

    private const string GUEST_ACTION = 'App\\Actions\\Customer\\CreateGuestCustomer';

    #[Locked]
    public Shop $shop;

    public string $serviceId = '';

    public string $memberId = '';

    public string $date = '';

    public string $time = '';

    /** 'existing' | 'new' */
    public string $customerMode = 'existing';

    public string $customerSearch = '';

    public string $customerUlid = '';

    public string $firstName = '';

    public string $lastName = '';

    public string $phone = '';

    public string $email = '';

    public string $customerNote = '';

    public string $internalNote = '';

    /** @var list<string> */
    public array $conflicts = [];

    public bool $conflictOverlap = false;

    public bool $confirmOverride = false;

    public bool $confirmDoubleBook = false;

    public function mount(Shop $shop): void
    {
        $this->shop = $shop;
    }

    /**
     * @param  string|null  $start  wall-clock "Y-m-d\TH:i" of the clicked slot
     * @param  string|null  $memberId  member column / filter the click came from
     */
    #[On('open-manual-booking')]
    public function open(?string $start = null, ?string $memberId = null): void
    {
        Gate::authorize('viewAny', [Appointment::class, $this->shop]);

        $this->reset('serviceId', 'customerMode', 'customerSearch', 'customerUlid', 'firstName', 'lastName', 'phone', 'email', 'customerNote', 'internalNote');
        $this->resetConflicts();
        $this->resetErrorBag();

        $local = null;
        if ($start !== null) {
            try {
                $local = WallClock::toUtc($start, $this->shop->timezone)->setTimezone($this->shop->timezone);
            } catch (InvalidArgumentException) {
                $local = null;
            }
        }
        // Default: the next quarter hour from now.
        $local ??= CarbonImmutable::now($this->shop->timezone)->addMinutes(15 - CarbonImmutable::now($this->shop->timezone)->minute % 15)->second(0);

        $this->date = $local->format('Y-m-d');
        $this->time = $local->format('H:i');

        // Preselect: the member the click came from, else the user themself, else the first allowed one.
        $allowedIds = $this->bookableMembers()->pluck('id')->all();
        $candidates = [$memberId !== null && ctype_digit($memberId) ? (int) $memberId : null, $this->viewer()->getKey(), $allowedIds[0] ?? null];
        $selected = collect($candidates)->first(fn (mixed $id): bool => $id !== null && in_array($id, $allowedIds, true));
        $this->memberId = $selected === null ? '' : (string) $selected;

        $this->dispatch('open-modal', name: 'manual-booking');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['serviceId', 'memberId', 'date', 'time'], true)) {
            $this->resetConflicts();
        }

        if ($property === 'customerSearch') {
            $this->customerUlid = '';
        }
    }

    public function selectCustomer(string $ulid): void
    {
        $customer = $this->shopCustomers()->where('ulid', $ulid)->firstOrFail();

        $this->customerUlid = $customer->ulid;
        $this->customerSearch = $customer->full_name;
    }

    public function save(ShopBooking $booking): void
    {
        Gate::authorize('viewAny', [Appointment::class, $this->shop]);

        $this->validate($this->bookingRules(), [], $this->bookingAttributes());

        $member = $this->findMember($this->memberId);
        Gate::authorize('create', [Appointment::class, $member]);

        $service = $this->shop->services()->where('is_active', true)->whereKey((int) $this->serviceId)->firstOrFail();

        try {
            $startsAt = LocalDateTime::toUtc($this->date, $this->time, $this->shop->timezone);
        } catch (InvalidArgumentException) {
            $this->addError('date', __('calendar.errors.invalid_time'));

            return;
        }

        $existing = $this->customerMode === 'existing'
            ? $this->shopCustomers()->where('ulid', $this->customerUlid)->firstOrFail()
            : null;

        if ($existing === null) {
            Gate::authorize('create', [Customer::class, $this->shop]);
        }

        try {
            $outcome = $booking->create(
                $service,
                $member,
                $startsAt,
                fn (): Customer => $existing ?? $this->createGuest(),
                $this->user(),
                $this->nullable($this->customerNote),
                $this->nullable($this->internalNote),
                $this->confirmOverride,
                $this->confirmDoubleBook && Gate::allows('doubleBook', $this->shop),
            );
        } catch (ValidationException $exception) {
            // CreateGuestCustomer validates with its own keys (first_name, last_name, email, phone).
            $map = ['first_name' => 'firstName', 'last_name' => 'lastName', 'email' => 'email', 'phone' => 'phone'];
            foreach ($exception->errors() as $key => $messages) {
                $this->addError($map[$key] ?? 'booking', (string) ($messages[0] ?? ''));
            }

            return;
        }

        if ($outcome->status === BookingOutcome::CONFLICTS) {
            $this->conflicts = $outcome->conflictLabels();
            $this->conflictOverlap = $outcome->hasOverlap();

            return;
        }

        if (! $outcome->isOk()) {
            $this->addError('booking', (string) $outcome->message);

            return;
        }

        $this->resetConflicts();
        $this->dispatch('close-modal', name: 'manual-booking');
        $this->dispatch('toast', type: 'success', message: __('calendar.manual.created'));
        $this->dispatch('calendar-refresh');
    }

    public function render(): View
    {
        $services = $this->shop->services()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(['id', 'shop_id', 'name', 'duration_minutes']);
        $search = trim($this->customerSearch);

        return view('livewire.shop.calendar.manual-booking', [
            'services' => $services,
            'members' => $this->bookableMembers(),
            'customers' => $this->customerMode === 'existing' && $this->customerUlid === '' && mb_strlen($search) >= 2
                ? $this->searchCustomers($search)
                : collect(),
            'canDoubleBook' => Gate::allows('doubleBook', $this->shop),
            // Guests are created by the CRM action (customers branch) under CustomerPolicy::create.
            'canCreateGuest' => class_exists(self::GUEST_ACTION) && Gate::allows('create', [Customer::class, $this->shop]),
            'isHealth' => (bool) $this->shop->category()->value('is_health'),
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function bookingRules(): array
    {
        $rules = [
            'serviceId' => ['required', 'integer'],
            'memberId' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'customerMode' => ['required', 'in:existing,new'],
            'customerNote' => ['nullable', 'string', 'max:1000'],
            'internalNote' => ['nullable', 'string', 'max:2000'],
        ];

        if ($this->customerMode === 'existing') {
            $rules['customerUlid'] = ['required', 'string'];
        } else {
            $rules['firstName'] = ['required', 'string', 'max:80'];
            $rules['lastName'] = ['nullable', 'string', 'max:100'];
            $rules['phone'] = ['nullable', 'required_without:email', 'string', 'max:30'];
            $rules['email'] = ['nullable', 'required_without:phone', 'email', 'max:255'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    private function bookingAttributes(): array
    {
        return [
            'serviceId' => __('calendar.fields.service'),
            'memberId' => __('calendar.fields.member'),
            'date' => __('calendar.fields.date'),
            'time' => __('calendar.fields.time'),
            'customerUlid' => __('calendar.fields.customer'),
            'firstName' => __('calendar.fields.first_name'),
            'lastName' => __('calendar.fields.last_name'),
            'phone' => __('calendar.fields.phone'),
            'email' => __('calendar.fields.email'),
            'customerNote' => __('calendar.fields.customer_note'),
            'internalNote' => __('calendar.fields.internal_note'),
        ];
    }

    /**
     * Active members the current user may book for (AppointmentPolicy::create).
     *
     * @return Collection<int, ShopMember>
     */
    private function bookableMembers(): Collection
    {
        return $this->shop->members()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('display_name')
            ->get()
            ->filter(fn (ShopMember $member): bool => Gate::allows('create', [Appointment::class, $member]))
            ->values();
    }

    /**
     * @return Builder<Customer>
     */
    private function shopCustomers(): Builder
    {
        return Customer::query()->where('customers.shop_id', $this->shop->id);
    }

    /**
     * @return Collection<int, Customer>
     */
    private function searchCustomers(string $search): Collection
    {
        $like = '%'.addcslashes($search, '\\%_').'%';

        return $this->shopCustomers()
            ->where(fn (Builder $query) => $query
                ->where('first_name', 'like', $like)
                ->orWhere('last_name', 'like', $like)
                ->orWhereRaw("concat(first_name, ' ', coalesce(last_name, '')) like ?", [$like])
                ->orWhere('email', 'like', $like)
                ->orWhere('phone', 'like', $like))
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->limit(8)
            ->get(['id', 'shop_id', 'ulid', 'first_name', 'last_name', 'email', 'phone']);
    }

    /**
     * Guest customer through the CRM action (App\Actions\Customer\CreateGuestCustomer, merged from the
     * customers branch). Referenced by name so this branch boots without it.
     */
    private function createGuest(): Customer
    {
        $class = self::GUEST_ACTION;

        if (! class_exists($class)) {
            throw new LogicException('Guest customers are not available yet.');
        }

        $customer = app($class)->handle($this->shop, [
            'first_name' => trim($this->firstName),
            'last_name' => $this->nullable($this->lastName),
            'phone' => $this->nullable($this->phone),
            'email' => $this->nullable($this->email),
        ]);

        if (! $customer instanceof Customer || $customer->shop_id !== $this->shop->id) {
            throw new LogicException('CreateGuestCustomer returned an unexpected customer.');
        }

        return $customer;
    }

    private function nullable(string $value): ?string
    {
        $value = trim($value);

        return $value === '' ? null : $value;
    }

    private function resetConflicts(): void
    {
        $this->reset('conflicts', 'conflictOverlap', 'confirmOverride', 'confirmDoubleBook');
    }
}
