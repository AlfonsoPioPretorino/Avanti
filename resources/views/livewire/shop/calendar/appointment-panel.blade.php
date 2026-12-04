{{--
    Appointment panel (App\Livewire\Shop\Calendar\AppointmentPanel). One dialog, three modes:
    view (details, actions, note, history) · edit (date, time and member together) · cancel (confirmation).
--}}
@php
    use App\Support\DateFormat;

    $fullWhen = fn (\Carbon\CarbonInterface $at): string => DateFormat::weekdayShort($at, $timezone).' '.DateFormat::date($at, $timezone).', '.DateFormat::time($at, $timezone);
@endphp
<div>
    <x-ui.modal name="appointment-panel" :title="__('calendar.panel.title')" max-width="xl">
        @if ($appointment)
            @php
                $start = $appointment->starts_at;
                $statusClass = \App\Domain\Calendar\CalendarFeed::statusClass($appointment->status);
                $customerUrl = Route::has('shop.customers.show') ? route('shop.customers.show', ['shop' => $shop, 'customer' => $appointment->customer]) : null;
                $memberDot = fn (?string $colour) => '<span class="inline-block size-3 shrink-0 rounded-full" style="background-color: '.e($colour).'" aria-hidden="true"></span>';
            @endphp
            <div class="flex flex-col gap-5" wire:key="panel-{{ $appointment->ulid }}-{{ $mode }}">
                {{-- Summary: always visible, so the edit and cancel steps keep their context. --}}
                <div class="flex flex-wrap items-start justify-between gap-x-4 gap-y-2">
                    <div class="min-w-0">
                        <p class="text-base font-semibold text-ink">
                            @if ($customerUrl)
                                <a href="{{ $customerUrl }}" class="text-brand-700 hover:underline" title="{{ __('calendar.panel.open_customer') }}">{{ $appointment->customer->full_name }}</a>
                            @else
                                {{ $appointment->customer->full_name }}
                            @endif
                        </p>
                        <p class="mt-0.5 text-sm text-stone-700">
                            {{ __('calendar.panel.when_value', [
                                'date' => DateFormat::weekdayShort($start, $timezone).' '.DateFormat::date($start, $timezone),
                                'from' => DateFormat::time($start, $timezone),
                                'to' => DateFormat::time($appointment->ends_at, $timezone),
                            ]) }}
                            · {{ $appointment->service_name }}
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <x-ui.badge :status="$statusClass">{{ $appointment->status->label() }}</x-ui.badge>
                        <span class="text-sm text-stone-600">{{ $appointment->source->label() }}</span>
                    </div>
                </div>

                @if ($mode === \App\Livewire\Shop\Calendar\AppointmentPanel::MODE_EDIT)
                    {{-- Edit: move and/or reassign in one form. --}}
                    <form wire:submit="reschedule" class="flex flex-col gap-4" aria-labelledby="panel-edit-title">
                        <div>
                            <h3 id="panel-edit-title" tabindex="-1" x-init="$el.focus()" class="text-base font-semibold text-ink focus:outline-none">{{ __('calendar.panel.reschedule_title') }}</h3>
                            <p class="mt-0.5 text-sm text-stone-600">{{ __('calendar.panel.reschedule_intro') }}</p>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <x-ui.input type="date" wire:model.live="rescheduleDate" :label="__('calendar.fields.date')" required />
                            <x-ui.input type="time" step="300" wire:model.live="rescheduleTime" :label="__('calendar.fields.time')" required />
                        </div>

                        <fieldset>
                            <legend class="text-sm font-medium text-ink">{{ __('calendar.panel.reschedule_member_legend') }}</legend>
                            <div class="mt-1.5 grid gap-2 sm:grid-cols-2">
                                @foreach ($members as $option)
                                    @php($isCurrent = $option->id === $appointment->shop_member_id)
                                    <label wire:key="panel-member-{{ $option->id }}"
                                           class="flex min-h-11 cursor-pointer items-center gap-3 rounded-xl px-3 py-2 text-sm ring-1 ring-stone-300 ring-inset hover:bg-stone-50 has-checked:bg-brand-50 has-checked:ring-2 has-checked:ring-brand-700 has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-brand-700">
                                        <input type="radio" name="panel-member" value="{{ $option->id }}" wire:model.live="rescheduleMember" class="sr-only">
                                        {!! $memberDot($option->calendar_color) !!}
                                        <span class="min-w-0 flex-1">
                                            <span class="block truncate font-medium text-ink">
                                                {{ $option->display_name }}
                                                @if ($isCurrent) <span class="font-normal text-stone-600">({{ __('calendar.panel.reschedule_current') }})</span> @endif
                                            </span>
                                            @unless (in_array($option->id, $performers, true))
                                                <span class="block truncate text-xs text-amber-800">{{ __('calendar.panel.reschedule_not_performer') }}</span>
                                            @endunless
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                            @error('rescheduleMember') <p class="mt-1 text-sm font-medium text-red-700">{{ $message }}</p> @enderror
                        </fieldset>

                        @php($changed = $pendingChange !== null && ($pendingChange['moved'] || $pendingChange['reassigned']))
                        <div class="rounded-xl bg-stone-50 p-3 text-sm" aria-live="polite">
                            <p class="font-semibold text-ink">{{ __('calendar.panel.reschedule_summary') }}</p>
                            @if ($changed)
                                <dl class="mt-1 grid grid-cols-[auto_1fr] gap-x-3 gap-y-1">
                                    <dt class="text-stone-600">{{ __('calendar.panel.reschedule_from') }}</dt>
                                    <dd class="text-stone-700">{{ $fullWhen($start) }} · {{ $appointment->member->display_name }}</dd>
                                    <dt class="text-stone-600">{{ __('calendar.panel.reschedule_to') }}</dt>
                                    <dd class="font-medium text-ink">{{ $fullWhen($pendingChange['startsAt'] ?? $start) }} · {{ $pendingChange['member']?->display_name ?? $appointment->member->display_name }}</dd>
                                </dl>
                                <p class="mt-2 text-stone-600">{{ __('calendar.panel.reschedule_notify') }}</p>
                            @else
                                <p class="mt-1 text-stone-600">{{ __('calendar.panel.reschedule_unchanged') }}</p>
                            @endif
                        </div>

                        @include('livewire.shop.calendar.partials.conflicts')

                        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-between">
                            <x-ui.button variant="ghost" wire:click="back">{{ __('calendar.panel.back') }}</x-ui.button>
                            <x-ui.button type="submit" :disabled="! $changed" wire:loading.attr="disabled" wire:target="reschedule">
                                {{ $conflicts !== [] ? __('calendar.manual.submit_anyway') : __('calendar.panel.reschedule_submit') }}
                            </x-ui.button>
                        </div>
                    </form>
                @elseif ($mode === \App\Livewire\Shop\Calendar\AppointmentPanel::MODE_CANCEL)
                    {{-- Cancel: explicit confirmation, same pattern as the customer side. --}}
                    <form wire:submit="cancel" class="flex flex-col gap-4" aria-labelledby="panel-cancel-title">
                        <div>
                            <h3 id="panel-cancel-title" tabindex="-1" x-init="$el.focus()" class="text-base font-semibold text-ink focus:outline-none">{{ __('calendar.panel.cancel_title') }}</h3>
                            <p class="mt-1 text-sm text-stone-700">{{ __('calendar.panel.cancel_text', ['customer' => $appointment->customer->full_name, 'when' => $fullWhen($start)]) }}</p>
                            <p class="mt-1 text-sm text-stone-600">{{ __('calendar.panel.cancel_notify') }}</p>
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <label for="panel-cancel-reason" class="text-sm font-medium text-ink">{{ __('calendar.panel.cancel_reason') }}</label>
                            <textarea id="panel-cancel-reason" wire:model="cancelReason" rows="2" maxlength="255" aria-describedby="panel-cancel-reason-hint"
                                      @error('cancelReason') aria-invalid="true" @enderror
                                      class="block w-full rounded-xl border border-stone-500 px-3.5 py-2.5 text-base text-ink shadow-sm focus:border-brand-700 focus:ring-2 focus:ring-brand-700/30 focus:outline-none sm:text-sm"></textarea>
                            <p id="panel-cancel-reason-hint" class="text-sm text-stone-600">{{ __('calendar.panel.cancel_reason_hint') }}</p>
                            @error('cancelReason') <p class="text-sm font-medium text-red-700">{{ $message }}</p> @enderror
                        </div>
                        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                            <x-ui.button variant="ghost" wire:click="back">{{ __('calendar.panel.cancel_keep') }}</x-ui.button>
                            <x-ui.button type="submit" variant="danger" wire:loading.attr="disabled" wire:target="cancel">{{ __('calendar.panel.cancel_submit') }}</x-ui.button>
                        </div>
                    </form>
                @else
                    <dl class="grid gap-x-4 gap-y-3 text-sm sm:grid-cols-2">
                        <div>
                            <dt class="font-medium text-stone-600">{{ __('calendar.panel.member') }}</dt>
                            <dd class="mt-0.5 flex items-center gap-2 text-ink">
                                {!! $memberDot($appointment->member->calendar_color) !!}
                                {{ $appointment->member->display_name }}
                                @if ($canUpdate && $appointment->isActive())
                                    <button type="button" wire:click="startEdit" class="ml-1 rounded font-medium text-brand-700 hover:underline focus-visible:outline-2 focus-visible:outline-brand-700"
                                            aria-label="{{ __('calendar.panel.change_member_label') }}">{{ __('calendar.panel.change_member') }}</button>
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt class="font-medium text-stone-600">{{ __('calendar.panel.duration') }}</dt>
                            <dd class="mt-0.5 text-ink">{{ __('calendar.panel.duration_value', ['minutes' => $appointment->duration_minutes]) }}</dd>
                        </div>
                        <div>
                            <dt class="font-medium text-stone-600">{{ __('calendar.panel.price') }}</dt>
                            <dd class="mt-0.5 text-ink">{{ $appointment->price_cents !== null ? \App\Support\Money::format($appointment->price_cents) : __('calendar.panel.price_on_request') }}</dd>
                        </div>
                        @if ($appointment->customer->phone)
                            <div>
                                <dt class="font-medium text-stone-600">{{ __('calendar.panel.phone') }}</dt>
                                <dd class="mt-0.5"><a href="tel:{{ $appointment->customer->phone }}" class="text-brand-700 hover:underline">{{ \App\Support\Phone::formatInternational($appointment->customer->phone) ?? $appointment->customer->phone }}</a></dd>
                            </div>
                        @endif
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

                    @if ($canUpdate && ($actions !== [] || $appointment->isActive()))
                        {{-- One action bar: status changes first, then edit and cancel (as on the customer side). --}}
                        <div role="group" aria-label="{{ __('calendar.panel.actions') }}" class="flex flex-col gap-2 border-y border-stone-200 py-4 sm:flex-row sm:flex-wrap">
                            @foreach ($actions as $action)
                                <x-ui.button size="sm" :variant="$action === \App\Enums\AppointmentStatus::NoShow ? 'secondary' : 'primary'"
                                             wire:click="changeStatus('{{ $action->value }}')" wire:loading.attr="disabled" wire:target="changeStatus">
                                    {{ __('calendar.panel.action.'.$action->value) }}
                                </x-ui.button>
                            @endforeach
                            @if ($appointment->isActive())
                                <x-ui.button size="sm" variant="secondary" wire:click="startEdit" title="{{ __('calendar.panel.edit_hint') }}">
                                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M16.5 3.5a2.1 2.1 0 013 3L7 19l-4 1 1-4 12.5-12.5z" />
                                    </svg>
                                    {{ __('calendar.panel.edit') }}
                                </x-ui.button>
                                <x-ui.button size="sm" variant="danger" class="sm:ml-auto" wire:click="startCancel">{{ __('calendar.panel.cancel_title') }}</x-ui.button>
                            @endif
                        </div>
                    @endif

                    {{-- Inventory: sell products to this appointment's customer (only when the shop has the feature). --}}
                    @if (Route::has('shop.sales.create') && auth()->user()?->can('create', [\App\Models\Sale::class, $shop]))
                        <a href="{{ route('shop.sales.create', ['shop' => $shop, 'appuntamento' => $appointment->ulid]) }}"
                           data-test="panel-sell-products"
                           class="text-sm font-medium text-brand-700 hover:underline">{{ __('inventory.panel_sell') }}</a>
                    @endif

                    @if ($canUpdate)
                        <form wire:submit="saveNote" class="flex flex-col gap-2">
                            <label for="panel-internal-note" class="text-sm font-medium text-ink">{{ __('calendar.panel.internal_note') }}</label>
                            <textarea id="panel-internal-note" wire:model="internalNote" rows="3" maxlength="{{ \App\Actions\Booking\UpdateInternalNote::MAX_LENGTH }}"
                                      aria-describedby="panel-internal-note-hint"
                                      class="block w-full rounded-xl border border-stone-500 px-3.5 py-2.5 text-base text-ink shadow-sm focus:border-brand-700 focus:ring-2 focus:ring-brand-700/30 focus:outline-none sm:text-sm"></textarea>
                            <p id="panel-internal-note-hint" class="text-sm text-stone-600">
                                {{ __('calendar.fields.internal_note_hint') }}
                                @if ($isHealth) <strong class="font-semibold text-red-700">{{ __('calendar.health_warning') }}</strong> @endif
                            </p>
                            @error('internalNote') <p class="text-sm font-medium text-red-700">{{ $message }}</p> @enderror
                            <div><x-ui.button type="submit" variant="secondary" size="sm">{{ __('calendar.panel.save_note') }}</x-ui.button></div>
                        </form>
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
                                    @if ($change->isReschedule())
                                        @if ($change->isMove() || ! $change->isReassignment())
                                            <p class="text-ink">{{ __('calendar.panel.history_rescheduled', [
                                                'from' => DateFormat::dateTime($change->old_starts_at, $timezone),
                                                'to' => DateFormat::dateTime($change->new_starts_at ?? $change->old_starts_at, $timezone),
                                            ]) }}</p>
                                        @endif
                                        @if ($change->isReassignment())
                                            <p class="text-ink">{{ __('calendar.panel.history_reassigned', [
                                                'from' => $change->oldMember?->display_name ?? __('calendar.panel.history_member_unknown'),
                                                'to' => $change->newMember?->display_name ?? __('calendar.panel.history_member_unknown'),
                                            ]) }}</p>
                                        @endif
                                    @elseif ($change->from_status === null)
                                        <p class="text-ink">{{ __('calendar.panel.history_created', ['status' => $change->to_status->label()]) }}</p>
                                    @else
                                        <p class="text-ink">{{ __('calendar.panel.history_status', ['from' => $change->from_status->label(), 'to' => $change->to_status->label()]) }}</p>
                                    @endif
                                    <p class="text-stone-600">
                                        {{ DateFormat::dateTime($change->created_at, $timezone) }}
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
                @endif
            </div>
        @else
            <p class="text-sm text-stone-600" role="status">{{ __('ui.loading') }}</p>
        @endif
    </x-ui.modal>
</div>
