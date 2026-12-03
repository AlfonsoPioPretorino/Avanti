<div>
    <x-ui.modal name="manual-booking" :title="__('calendar.manual.title')" max-width="xl">
        @if ($services->isEmpty())
            <p class="text-sm text-stone-700">{{ __('calendar.manual.no_services') }}</p>
        @elseif ($members->isEmpty())
            <p class="text-sm text-stone-700">{{ __('calendar.manual.no_members') }}</p>
        @else
            <form wire:submit="save" id="manual-booking-form" class="flex flex-col gap-4">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.select wire:model.live="serviceId" :label="__('calendar.fields.service')" required placeholder>
                        @foreach ($services as $service)
                            <option value="{{ $service->id }}" @selected((string) $service->id === $serviceId)>
                                {{ $service->name }} · {{ __('calendar.manual.duration', ['minutes' => $service->duration_minutes]) }}
                            </option>
                        @endforeach
                    </x-ui.select>
                    <x-ui.select wire:model.live="memberId" :label="__('calendar.fields.member')" required
                                 :options="$members->pluck('display_name', 'id')->all()" :selected="$memberId" />
                    <x-ui.input type="date" wire:model.live="date" :label="__('calendar.fields.date')" required />
                    <x-ui.input type="time" step="300" wire:model.live="time" :label="__('calendar.fields.time')" required />
                </div>

                <fieldset class="flex flex-col gap-3">
                    <legend class="text-sm font-medium text-ink">{{ __('calendar.fields.customer') }}</legend>
                    @if ($canCreateGuest)
                        <div class="flex flex-wrap gap-4 text-sm">
                            <label class="inline-flex items-center gap-2">
                                <input type="radio" wire:model.live="customerMode" value="existing" class="size-4 border-stone-500 text-brand-700">
                                {{ __('calendar.manual.customer_existing') }}
                            </label>
                            <label class="inline-flex items-center gap-2">
                                <input type="radio" wire:model.live="customerMode" value="new" class="size-4 border-stone-500 text-brand-700">
                                {{ __('calendar.manual.customer_new') }}
                            </label>
                        </div>
                    @endif

                    @if ($customerMode === 'existing')
                        <div class="relative">
                            <x-ui.input type="search" wire:model.live.debounce.300ms="customerSearch" autocomplete="off"
                                        :label="__('calendar.fields.customer_search')" :hint="__('calendar.fields.customer_search_hint')"
                                        name="customerUlid" />
                            @if ($customerUlid === '' && mb_strlen(trim($customerSearch)) >= 2)
                                <ul class="mt-1 max-h-60 overflow-y-auto rounded-xl border border-stone-200 bg-white shadow-sm" role="listbox" aria-label="{{ __('calendar.fields.customer') }}">
                                    @forelse ($customers as $customer)
                                        <li wire:key="customer-{{ $customer->ulid }}">
                                            <button type="button" wire:click="selectCustomer('{{ $customer->ulid }}')"
                                                    class="flex w-full flex-col items-start px-3.5 py-2 text-left text-sm hover:bg-stone-50 focus-visible:bg-stone-50">
                                                <span class="font-medium text-ink">{{ $customer->full_name }}</span>
                                                <span class="text-stone-600">{{ collect([$customer->phone ? (\App\Support\Phone::formatInternational($customer->phone) ?? $customer->phone) : null, $customer->email])->filter()->implode(' · ') }}</span>
                                            </button>
                                        </li>
                                    @empty
                                        <li class="px-3.5 py-2 text-sm text-stone-600">{{ __('calendar.manual.no_results') }}</li>
                                    @endforelse
                                </ul>
                            @endif
                        </div>
                    @else
                        <p class="text-sm text-stone-600">{{ __('calendar.manual.customer_new_hint') }}</p>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <x-ui.input wire:model="firstName" maxlength="80" autocomplete="off" :label="__('calendar.fields.first_name')" required />
                            <x-ui.input wire:model="lastName" maxlength="100" autocomplete="off" :label="__('calendar.fields.last_name')" />
                            <x-ui.input type="tel" wire:model="phone" maxlength="30" autocomplete="off" :label="__('calendar.fields.phone')" />
                            <x-ui.input type="email" wire:model="email" maxlength="255" autocomplete="off" :label="__('calendar.fields.email')" />
                        </div>
                    @endif
                </fieldset>

                <div class="grid gap-4 sm:grid-cols-2">
                    @foreach (['customerNote' => ['customer_note', 1000], 'internalNote' => ['internal_note', 2000]] as $field => [$key, $max])
                        <div class="flex flex-col gap-1.5">
                            <label for="manual-{{ $field }}" class="text-sm font-medium text-ink">{{ __('calendar.fields.'.$key) }}</label>
                            <textarea id="manual-{{ $field }}" wire:model="{{ $field }}" rows="2" maxlength="{{ $max }}"
                                      @if ($isHealth) aria-describedby="manual-health-warning" @endif
                                      class="block w-full rounded-xl border border-stone-500 px-3.5 py-2.5 text-base text-ink shadow-sm focus:border-brand-700 focus:ring-2 focus:ring-brand-700/30 focus:outline-none sm:text-sm"></textarea>
                            @error($field) <p class="text-sm font-medium text-red-700">{{ $message }}</p> @enderror
                        </div>
                    @endforeach
                </div>
                @if ($isHealth)
                    <p id="manual-health-warning" class="text-sm font-semibold text-red-700">{{ __('calendar.health_warning') }}</p>
                @endif

                @include('livewire.shop.calendar.partials.conflicts')

                @error('booking')
                    <p class="rounded-xl bg-red-50 p-3 text-sm font-medium text-red-700" role="alert">{{ $message }}</p>
                @enderror
            </form>
        @endif

        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', 'manual-booking')">{{ __('calendar.manual.cancel') }}</x-ui.button>
            @if ($services->isNotEmpty() && $members->isNotEmpty())
                <x-ui.button type="submit" form="manual-booking-form">
                    {{ $conflicts !== [] ? __('calendar.manual.submit_anyway') : __('calendar.manual.submit') }}
                </x-ui.button>
            @endif
        </x-slot:footer>
    </x-ui.modal>
</div>
