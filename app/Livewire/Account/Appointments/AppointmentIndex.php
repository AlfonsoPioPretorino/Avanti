<?php

declare(strict_types=1);

namespace App\Livewire\Account\Appointments;

use App\Domain\CustomerBooking\CustomerAppointments;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

/** `/account/appuntamenti`: upcoming and past/cancelled appointments of the logged-in customer. */
class AppointmentIndex extends Component
{
    use WithPagination;

    public function render(): View
    {
        $appointments = app(CustomerAppointments::class);

        /** @var User $user */
        $user = auth()->user();

        return view('livewire.account.appointments.index', [
            'upcoming' => $appointments->upcoming($user),
            'history' => $appointments->history($user),
        ])->layoutData(['title' => __('appointments.index.title')]);
    }
}
