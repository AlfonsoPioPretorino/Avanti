@php
    $contact = $this->contact;
    $timezone = $shop->timezone;
    $canEditContact = $this->canEditContact;
    $canEditNotes = $this->canEditNotes;
    $history = $this->history;
@endphp

<div class="mx-auto flex max-w-4xl flex-col gap-6">
    <div>
        <a href="{{ route('shop.customers.index', ['shop' => $shop]) }}" class="text-sm font-medium text-brand-700 hover:underline">← {{ __('customers.show.back') }}</a>
        <div class="mt-2 flex flex-wrap items-center gap-3">
            <h1 class="text-2xl font-bold text-ink">{{ $contact['name'] }}</h1>
            <x-ui.badge :variant="$customer->isGuest() ? 'neutral' : 'brand'">
                {{ $customer->isGuest() ? __('customers.show.guest') : __('customers.show.registered') }}
            </x-ui.badge>
        </div>
    </div>

    <div class="grid gap-6 md:grid-cols-2">
        <x-ui.card>
            <x-slot:header class="flex items-center justify-between gap-3">
                <span>{{ __('customers.show.contact') }}</span>
                @if ($canEditContact)
                    <x-ui.button variant="ghost" size="sm" x-on:click="$dispatch('open-modal', 'edit-contact')">{{ __('customers.show.edit_contact') }}</x-ui.button>
                @endif
            </x-slot:header>

            <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm">
                <dt class="text-stone-600">{{ __('customers.labels.phone') }}</dt>
                <dd class="text-ink">
                    @if ($contact['phone'])
                        <a href="tel:{{ $contact['phone'] }}" class="hover:underline">{{ \App\Support\Phone::formatInternational($contact['phone']) ?? $contact['phone'] }}</a>
                    @else
                        <span class="text-stone-600">{{ __('customers.show.not_provided') }}</span>
                    @endif
                </dd>
                <dt class="text-stone-600">{{ __('customers.labels.email') }}</dt>
                <dd class="break-all text-ink">
                    @if ($contact['email'])
                        <a href="mailto:{{ $contact['email'] }}" class="hover:underline">{{ $contact['email'] }}</a>
                    @else
                        <span class="text-stone-600">{{ __('customers.show.not_provided') }}</span>
                    @endif
                </dd>
                <dt class="text-stone-600">{{ __('customers.show.visits') }}</dt>
                <dd class="text-ink tabular-nums">{{ $this->visitsCount }}</dd>
                <dt class="text-stone-600">{{ __('customers.show.no_shows') }}</dt>
                <dd class="tabular-nums">
                    @if ($customer->no_show_count > 0)
                        <x-ui.badge variant="danger">{{ $customer->no_show_count }}</x-ui.badge>
                    @else
                        <span class="text-ink">0</span>
                    @endif
                </dd>
            </dl>

            @unless ($customer->isGuest())
                <p class="mt-4 text-sm text-stone-600">{{ __('customers.show.registered_hint') }}</p>
            @endunless
        </x-ui.card>

        <x-ui.card>
            <x-slot:header>{{ __('customers.notes.title') }}</x-slot:header>

            <div class="flex flex-col gap-3">
                @if ($this->isHealthCategory)
                    <p class="rounded-xl bg-amber-50 px-3.5 py-2.5 text-sm font-medium text-amber-900 ring-1 ring-amber-600/30 ring-inset" role="note">
                        {{ __('customers.notes.health_warning') }}
                    </p>
                @endif

                @if ($canEditNotes)
                    <form wire:submit="saveNotes" class="flex flex-col gap-3">
                        <label for="customer-notes" class="sr-only">{{ __('customers.notes.title') }}</label>
                        <textarea id="customer-notes" wire:model="notes" rows="6" maxlength="{{ \App\Actions\Customer\UpdateCustomerNotes::MAX_LENGTH }}"
                                  aria-describedby="customer-notes-hint"
                                  @error('notes') aria-invalid="true" @enderror
                                  @class([
                                      'block w-full rounded-xl border bg-white px-3.5 py-2.5 text-base text-ink shadow-sm sm:text-sm',
                                      'focus:border-brand-700 focus:ring-2 focus:ring-brand-700/30 focus:outline-none',
                                      'border-red-600' => $errors->has('notes'),
                                      'border-stone-500' => ! $errors->has('notes'),
                                  ])></textarea>
                        <p id="customer-notes-hint" class="text-sm text-stone-600">{{ __('customers.notes.hint') }}</p>
                        @error('notes') <p class="text-sm font-medium text-red-700">{{ $message }}</p> @enderror
                        <div class="flex justify-end">
                            <x-ui.button type="submit" size="sm">{{ __('customers.notes.save') }}</x-ui.button>
                        </div>
                    </form>
                @else
                    <p class="text-sm whitespace-pre-line text-ink">{{ $customer->notes ?: __('customers.notes.empty') }}</p>
                    <p class="text-sm text-stone-600">{{ __('customers.notes.read_only') }}</p>
                @endif
            </div>
        </x-ui.card>
    </div>

    @if ($this->seesOnlyOwn)
        <p class="text-sm text-stone-600">{{ __('customers.history.limited') }}</p>
    @endif

    <x-ui.card :padding="false">
        <x-slot:header>{{ __('customers.history.upcoming') }}</x-slot:header>
        @if ($history['upcoming']->isEmpty())
            <x-ui.empty-state icon="calendar" :title="__('customers.history.no_upcoming')" compact class="px-5 py-5 sm:px-6" />
        @else
            <ul class="divide-y divide-stone-200">
                @foreach ($history['upcoming'] as $appointment)
                    @include('livewire.shop.customers.partials.appointment-row', ['appointment' => $appointment, 'timezone' => $timezone])
                @endforeach
            </ul>
        @endif
    </x-ui.card>

    <x-ui.card :padding="false">
        <x-slot:header>{{ __('customers.history.past') }}</x-slot:header>
        @if ($history['past']->isEmpty())
            <x-ui.empty-state icon="clock" :title="__('customers.history.no_past')" compact class="px-5 py-5 sm:px-6" />
        @else
            <ul class="divide-y divide-stone-200">
                @foreach ($history['past'] as $appointment)
                    @include('livewire.shop.customers.partials.appointment-row', ['appointment' => $appointment, 'timezone' => $timezone])
                @endforeach
            </ul>
        @endif
    </x-ui.card>

    @if ($canEditContact)
        <x-ui.modal name="edit-contact" :title="__('customers.show.edit_contact')">
            <form wire:submit="saveContact" class="flex flex-col gap-4" novalidate>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.input wire:model="first_name" :label="__('customers.labels.first_name')" maxlength="80" autocomplete="off" required />
                    <x-ui.input wire:model="last_name" :label="__('customers.labels.last_name')" maxlength="80" autocomplete="off" />
                </div>
                <x-ui.input wire:model="phone" type="tel" :label="__('customers.labels.phone')" :hint="__('customers.create.contact_hint')" maxlength="30" autocomplete="off" />
                <x-ui.input wire:model="email" type="email" :label="__('customers.labels.email')" maxlength="255" autocomplete="off" />
                <div class="flex justify-end gap-3">
                    <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', 'edit-contact')">{{ __('customers.show.cancel') }}</x-ui.button>
                    <x-ui.button type="submit">{{ __('customers.show.save_contact') }}</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    @endif
</div>
