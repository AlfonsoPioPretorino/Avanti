<div>
    <x-ui.modal name="appointment-panel" :title="__('calendar.panel.title')" max-width="xl">
        @if ($appointment)
            @php
                $start = $appointment->starts_at;
                $statusClass = \App\Domain\Calendar\CalendarFeed::statusClass($appointment->status);
                $customerUrl = Route::has('shop.customers.show') ? route('shop.customers.show', ['shop' => $shop, 'customer' => $appointment->customer]) : null;
            @endphp
            <div class="flex flex-col gap-5" wire:key="panel-{{ $appointment->ulid }}">
                <dl class="grid gap-x-4 gap-y-3 text-sm sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <dt class="font-medium text-stone-600">{{ __('calendar.panel.customer') }}</dt>
                        <dd class="mt-0.5 text-base font-semibold text-ink">
                            @if ($customerUrl)
                                <a href="{{ $customerUrl }}" class="text-brand-700 hover:underline" title="{{ __('calendar.panel.open_customer') }}">{{ $appointment->customer->full_name }}</a>
                            @else
                                {{ $appointment->customer->full_name }}
                            @endif
                            @if ($appointment->customer->phone)
                                <a href="tel:{{ $appointment->customer->phone }}" class="ml-2 text-sm font-normal text-stone-600 hover:underline">{{ \App\Support\Phone::formatInternational($appointment->customer->phone) ?? $appointment->customer->phone }}</a>
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt class="font-medium text-stone-600">{{ __('calendar.panel.when') }}</dt>
                        <dd class="mt-0.5 text-ink">{{ __('calendar.panel.when_value', [
                            'date' => \App\Support\DateFormat::weekdayShort($start, $timezone).' '.\App\Support\DateFormat::date($start, $timezone),
                            'from' => \App\Support\DateFormat::time($start, $timezone),
                            'to' => \App\Support\DateFormat::time($appointment->ends_at, $timezone),
                        ]) }}</dd>
                    </div>
                    <div>
                        <dt class="font-medium text-stone-600">{{ __('calendar.panel.duration') }}</dt>
                        <dd class="mt-0.5 text-ink">{{ __('calendar.panel.duration_value', ['minutes' => $appointment->duration_minutes]) }}</dd>
                    </div>
                    <div>
                        <dt class="font-medium text-stone-600">{{ __('calendar.panel.service') }}</dt>
                        <dd class="mt-0.5 text-ink">{{ $appointment->service_name }}</dd>
                    </div>
                    <div>
                        <dt class="font-medium text-stone-600">{{ __('calendar.panel.member') }}</dt>
                        <dd class="mt-0.5 flex items-center gap-2 text-ink">
                            <span class="size-3 rounded-full" style="background-color: {{ $appointment->member->calendar_color }}" aria-hidden="true"></span>
                            {{ $appointment->member->display_name }}
                        </dd>
                    </div>
                    <div>
                        <dt class="font-medium text-stone-600">{{ __('calendar.panel.price') }}</dt>
                        <dd class="mt-0.5 text-ink">{{ $appointment->price_cents !== null ? \App\Support\Money::format($appointment->price_cents) : __('calendar.panel.price_on_request') }}</dd>
                    </div>
                    <div>
                        <dt class="font-medium text-stone-600">{{ __('calendar.panel.status') }}</dt>
                        <dd class="mt-0.5 flex flex-wrap items-center gap-2">
                            <x-ui.badge :status="$statusClass">{{ $appointment->status->label() }}</x-ui.badge>
                            <span class="text-stone-600">{{ $appointment->source->label() }}</span>
                        </dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="font-medium text-stone-600">{{ __('calendar.panel.customer_note') }}</dt>
                        <dd class="mt-0.5 whitespace-pre-line text-ink">{{ $appointment->customer_note ?? __('calendar.panel.no_customer_note') }}</dd>
                    </div>
                    @if ($appointment->cancellation_reason)
                        <div class="sm:col-span-2">
                            <dt class="font-medium text-stone-600">{{ __('calendar.panel.cancellation_reason') }}</dt>
                            <dd class="mt-0.5 text-ink">{{ $appointment->cancellation_reason }}</dd>
                        </div>
                    @endif
                </dl>

                @if ($canUpdate)
                    <form wire:submit="saveNote" class="flex flex-col gap-2">
                        <label for="panel-internal-note" class="text-sm font-medium text-ink">{{ __('calendar.panel.internal_note') }}</label>
                        <textarea id="panel-internal-note" wire:model="internalNote" rows="3" maxlength="{{ \App\Actions\Booking\UpdateInternalNote::MAX_LENGTH }}"
                                  aria-describedby="panel-internal-note-hint"
                                  class="block w-full rounded-xl border border-stone-300 px-3.5 py-2.5 text-base text-ink shadow-sm focus:border-brand-700 focus:ring-2 focus:ring-brand-700/30 focus:outline-none sm:text-sm"></textarea>
                        <p id="panel-internal-note-hint" class="text-sm text-stone-600">
                            {{ __('calendar.fields.internal_note_hint') }}
                            @if ($isHealth) <strong class="font-semibold text-red-700">{{ __('calendar.health_warning') }}</strong> @endif
                        </p>
                        @error('internalNote') <p class="text-sm font-medium text-red-700">{{ $message }}</p> @enderror
                        <div><x-ui.button type="submit" variant="secondary" size="sm">{{ __('calendar.panel.save_note') }}</x-ui.button></div>
                    </form>

                    @if ($actions !== [])
                        <div>
                            <h3 class="text-sm font-semibold text-ink">{{ __('calendar.panel.actions') }}</h3>
                            <div class="mt-2 flex flex-wrap gap-2">
                                @foreach ($actions as $action)
                                    <x-ui.button size="sm" :variant="$action === \App\Enums\AppointmentStatus::NoShow ? 'secondary' : 'primary'"
                                                 wire:click="changeStatus('{{ $action->value }}')">
                                        {{ __('calendar.panel.action.'.$action->value) }}
                                    </x-ui.button>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @if ($appointment->isActive())
                        <form wire:submit="reschedule" class="flex flex-col gap-3 rounded-xl bg-stone-50 p-4">
                            <h3 class="text-sm font-semibold text-ink">{{ __('calendar.panel.reschedule_title') }}</h3>
                            <div class="grid gap-3 sm:grid-cols-3">
                                <x-ui.input type="date" wire:model.live="rescheduleDate" :label="__('calendar.fields.date')" required />
                                <x-ui.input type="time" step="300" wire:model.live="rescheduleTime" :label="__('calendar.fields.time')" required />
                                <x-ui.select wire:model.live="rescheduleMember" :label="__('calendar.fields.member')" required
                                             :options="$members->pluck('display_name', 'id')->all()" :selected="$rescheduleMember" />
                            </div>
                            @include('livewire.shop.calendar.partials.conflicts')
                            <div>
                                <x-ui.button type="submit" size="sm">{{ $conflicts !== [] ? __('calendar.manual.submit_anyway') : __('calendar.panel.reschedule_submit') }}</x-ui.button>
                            </div>
                        </form>

                        <form wire:submit="cancel" wire:confirm="{{ __('calendar.panel.cancel_confirm') }}" class="flex flex-col gap-3">
                            <h3 class="text-sm font-semibold text-ink">{{ __('calendar.panel.cancel_title') }}</h3>
                            <x-ui.input wire:model="cancelReason" maxlength="255" :label="__('calendar.panel.cancel_reason')" />
                            <div><x-ui.button type="submit" variant="danger" size="sm">{{ __('calendar.panel.cancel_submit') }}</x-ui.button></div>
                        </form>
                    @endif
                @elseif ($appointment->internal_note)
                    <div class="text-sm">
                        <p class="font-medium text-stone-600">{{ __('calendar.panel.internal_note') }}</p>
                        <p class="mt-0.5 whitespace-pre-line text-ink">{{ $appointment->internal_note }}</p>
                    </div>
                @endif

                <div>
                    <h3 class="text-sm font-semibold text-ink">{{ __('calendar.panel.history') }}</h3>
                    <ol class="mt-2 flex flex-col gap-2 border-l-2 border-stone-200 pl-4 text-sm">
                        @foreach ($appointment->statusChanges as $change)
                            <li wire:key="change-{{ $change->id }}">
                                <p class="text-ink">
                                    @if ($change->isReschedule())
                                        {{ __('calendar.panel.history_rescheduled', [
                                            'from' => \App\Support\DateFormat::dateTime($change->old_starts_at, $timezone),
                                            'to' => \App\Support\DateFormat::dateTime($change->new_starts_at ?? $change->old_starts_at, $timezone),
                                        ]) }}
                                    @elseif ($change->from_status === null)
                                        {{ __('calendar.panel.history_created', ['status' => $change->to_status->label()]) }}
                                    @else
                                        {{ __('calendar.panel.history_status', ['from' => $change->from_status->label(), 'to' => $change->to_status->label()]) }}
                                    @endif
                                </p>
                                <p class="text-stone-600">
                                    {{ \App\Support\DateFormat::dateTime($change->created_at, $timezone) }}
                                    @if ($change->changedBy)
                                        · {{ __('calendar.panel.history_by', ['name' => $change->changedBy->full_name]) }}
                                    @endif
                                    @if ($change->reason)
                                        · {{ __('calendar.panel.history_reason', ['reason' => $change->reason]) }}
                                    @endif
                                </p>
                            </li>
                        @endforeach
                    </ol>
                </div>
            </div>
        @else
            <p class="text-sm text-stone-600" role="status">{{ __('ui.loading') }}</p>
        @endif
    </x-ui.modal>
</div>
