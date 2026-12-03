<?php

declare(strict_types=1);

namespace App\Livewire\Shop\Customers;

use App\Actions\Customer\UpdateCustomer;
use App\Actions\Customer\UpdateCustomerNotes;
use App\Enums\AppointmentStatus;
use App\Enums\StaffPermission;
use App\Livewire\Shop\Concerns\ResolvesCurrentMembership;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Shop;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * /gestione/{shop}/clienti/{customer}: contact data (editable for guests), no-show count, private
 * notes (`manage_customers`) and visit history. The {customer} binding is scoped to the shop by ulid;
 * the history only lists appointments the member may see (Appointment::visibleTo()).
 */
#[Layout('components.layouts.shop')]
class ShowCustomer extends Component
{
    use ResolvesCurrentMembership;

    /** Most recent past appointments shown in the history. */
    public const int HISTORY_LIMIT = 100;

    #[Locked]
    public Shop $shop;

    #[Locked]
    public Customer $customer;

    public string $first_name = '';

    public string $last_name = '';

    public string $email = '';

    public string $phone = '';

    public string $notes = '';

    public function mount(Shop $shop, Customer $customer): void
    {
        abort_unless($customer->shop_id === $shop->id, 404);
        $this->authorize('view', $customer);

        $this->shop = $shop;
        $this->customer = $customer;
        $this->fillContact();
        $this->notes = (string) $customer->notes;
    }

    public function saveContact(UpdateCustomer $update): void
    {
        $this->authorize('update', $this->customer);

        $update->handle($this->customer, [
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'email' => $this->email,
            'phone' => $this->phone,
        ]);

        $this->fillContact();
        $this->dispatch('close-modal', name: 'edit-contact');
        $this->dispatch('toast', type: 'success', message: __('customers.toast.contact_saved'));
    }

    public function saveNotes(UpdateCustomerNotes $update): void
    {
        $this->authorize('updateNotes', $this->customer);

        $update->handle($this->customer, $this->notes);

        $this->notes = (string) $this->customer->notes;
        $this->dispatch('toast', type: 'success', message: __('customers.toast.notes_saved'));
    }

    #[Computed]
    public function canEditContact(): bool
    {
        return auth()->user()?->can('update', $this->customer) ?? false;
    }

    #[Computed]
    public function canEditNotes(): bool
    {
        return auth()->user()?->can('updateNotes', $this->customer) ?? false;
    }

    /** True for staff who only see their own appointments (no view_all_calendars / manage_all_appointments). */
    #[Computed]
    public function seesOnlyOwn(): bool
    {
        $membership = $this->currentMembership();

        return ! $membership->hasPermission(StaffPermission::ViewAllCalendars)
            && ! $membership->hasPermission(StaffPermission::ManageAllAppointments);
    }

    /** Completed appointments in the whole shop (same definition as the list). */
    #[Computed]
    public function visitsCount(): int
    {
        return $this->customer->appointments()->where('status', AppointmentStatus::Completed->value)->count();
    }

    #[Computed]
    public function isHealthCategory(): bool
    {
        return (bool) $this->shop->category?->is_health;
    }

    /**
     * Contact data as shown: the account's data for customers linked to a user, else the guest's.
     *
     * @return array{name: string, email: string|null, phone: string|null}
     */
    #[Computed]
    public function contact(): array
    {
        $contact = [
            'name' => $this->customer->full_name,
            'email' => $this->customer->email,
            'phone' => $this->customer->phone,
        ];

        $user = $this->customer->isGuest() ? null : User::query()->find($this->customer->user_id);

        if ($user instanceof User) {
            $contact = [
                'name' => $user->full_name,
                'email' => $user->email,
                'phone' => $user->phone ?? $contact['phone'],
            ];
        }

        return $contact;
    }

    /**
     * Appointments visible to the current member (at most HISTORY_LIMIT, newest first), split into
     * upcoming (active, not started yet; soonest first) and past (everything else; newest first).
     *
     * @return array{upcoming: Collection<int, Appointment>, past: Collection<int, Appointment>}
     */
    #[Computed]
    public function history(): array
    {
        $now = CarbonImmutable::now();

        $appointments = Appointment::query()
            ->visibleTo($this->currentMembership())
            ->where('customer_id', $this->customer->id)
            ->with('member:id,shop_id,display_name')
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->limit(self::HISTORY_LIMIT)
            ->get();

        [$upcoming, $past] = $appointments->partition(
            fn (Appointment $a): bool => $a->isActive() && $a->starts_at->greaterThanOrEqualTo($now)
        );

        return [
            'upcoming' => $upcoming->reverse()->values(),
            'past' => $past->values(),
        ];
    }

    private function fillContact(): void
    {
        $this->first_name = $this->customer->first_name;
        $this->last_name = (string) $this->customer->last_name;
        $this->email = (string) $this->customer->email;
        $this->phone = (string) $this->customer->phone;
    }

    public function render(): View
    {
        return view('livewire.shop.customers.show')
            ->layoutData([
                'title' => $this->customer->full_name,
                'shopName' => $this->shop->name,
            ]);
    }
}
