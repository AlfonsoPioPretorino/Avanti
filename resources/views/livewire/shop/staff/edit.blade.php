@php
    $member = $this->member;
    $pending = \App\Actions\Staff\ResendStaffInvitation::isPending($member);
    $lastOwner = $member->isLastOwner();
    $canRemove = ! $lastOwner && ($member->is_active || $member->invitation_token !== null);
@endphp

<div class="mx-auto flex max-w-2xl flex-col gap-6">
    <div>
        <a href="{{ route('shop.staff.index', ['shop' => $shop]) }}" class="text-sm font-medium text-brand-700 hover:underline">← {{ __('staff.create.back') }}</a>
        <h1 class="mt-2 text-2xl font-bold text-ink">{{ $member->display_name }}</h1>
        <p class="mt-1 text-sm text-stone-600">
            @if ($member->user)
                {{ $member->user->email }}
            @elseif ($pending)
                {{ __('staff.edit.invited_as', ['email' => $member->invited_email]) }}
            @else
                {{ __('staff.status.without_login') }}
            @endif
        </p>
    </div>

    @if ($pending)
        <x-ui.card>
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-sm text-stone-700">{{ __('staff.edit.pending_help') }}</p>
                <x-ui.button wire:click="resendInvitation" variant="secondary" size="sm">{{ __('staff.edit.resend') }}</x-ui.button>
            </div>
            @error('invitation') <p class="mt-2 text-sm font-medium text-red-700">{{ $message }}</p> @enderror
        </x-ui.card>
    @endif

    @if (Route::has('shop.staff.hours') || Route::has('shop.staff.time-off'))
        <div class="flex flex-wrap gap-2">
            @if (Route::has('shop.staff.hours'))
                <x-ui.button :href="route('shop.staff.hours', ['shop' => $shop, 'member' => $member->id])" variant="secondary" size="sm">{{ __('staff.edit.hours_link') }}</x-ui.button>
            @endif
            @if (Route::has('shop.staff.time-off'))
                <x-ui.button :href="route('shop.staff.time-off', ['shop' => $shop, 'member' => $member->id])" variant="secondary" size="sm">{{ __('staff.edit.time_off_link') }}</x-ui.button>
            @endif
        </div>
    @endif

    <x-ui.card>
        <section aria-labelledby="staff-photo-heading" class="flex flex-wrap items-center gap-5">
            <div class="flex size-24 shrink-0 items-center justify-center overflow-hidden rounded-full bg-stone-100 ring-1 ring-stone-200">
                @if ($photoUrl)
                    <img src="{{ $photoUrl }}" alt="{{ __('staff.photo.alt', ['name' => $member->display_name]) }}" class="size-full object-cover">
                @else
                    <span class="px-2 text-center text-xs text-stone-600">{{ __('staff.photo.none') }}</span>
                @endif
            </div>
            <div class="flex flex-col gap-2">
                <h2 id="staff-photo-heading" class="text-sm font-semibold text-ink">{{ __('staff.photo.title') }}</h2>
                <p class="text-sm text-stone-600">{{ __('staff.photo.hint') }}</p>
                <div class="flex flex-wrap gap-2">
                    <label class="inline-flex cursor-pointer items-center justify-center gap-2 rounded-xl bg-white px-3 py-1.5 text-sm font-semibold text-ink ring-1 ring-stone-300 ring-inset hover:bg-stone-50 focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-brand-700">
                        {{ $photoUrl ? __('staff.photo.replace') : __('staff.photo.choose') }}
                        <input type="file" wire:model="photo" accept="image/jpeg,image/png,image/webp" class="sr-only">
                    </label>
                    @if ($photoUrl)
                        <x-ui.button variant="ghost" size="sm" wire:click="removePhoto">{{ __('staff.photo.remove') }}</x-ui.button>
                    @endif
                </div>
                <p wire:loading wire:target="photo" class="text-sm text-stone-600">{{ __('staff.photo.uploading') }}</p>
                @error('photo') <p class="text-sm font-medium text-red-700">{{ $message }}</p> @enderror
            </div>
        </section>
    </x-ui.card>

    <form wire:submit="save" class="flex flex-col gap-6" novalidate>
        <x-ui.card>
            <div class="flex flex-col gap-4">
                <x-ui.input wire:model="display_name" :label="__('staff.fields.display_name')" maxlength="100" required />

                <x-ui.select wire:model="role" :label="__('staff.fields.role')" :selected="$role" required
                             :options="collect($roles)->mapWithKeys(fn ($r) => [$r->value => $r->label()])->all()"
                             :hint="$lastOwner ? __('staff.edit.last_owner_hint') : null" />

                <fieldset>
                    <legend class="text-sm font-medium text-ink">{{ __('staff.fields.calendar_color') }}</legend>
                    <div class="mt-2 flex flex-wrap gap-2">
                        @foreach ($this->colorOptions as $color)
                            <label class="cursor-pointer">
                                <input type="radio" wire:model="calendar_color" value="{{ $color }}" class="peer sr-only">
                                <span class="block size-8 rounded-full ring-2 ring-transparent ring-offset-2 peer-checked:ring-ink peer-focus-visible:ring-brand-700"
                                      style="background-color: {{ $color }}"></span>
                                <span class="sr-only">{{ $color }}</span>
                            </label>
                        @endforeach
                    </div>
                    @error('calendar_color') <p class="mt-2 text-sm font-medium text-red-700">{{ $message }}</p> @enderror
                </fieldset>

                <x-ui.input wire:model="sort_order" type="number" min="0" max="9999" :label="__('staff.fields.sort_order')" :hint="__('staff.edit.sort_order_hint')" />
            </div>
        </x-ui.card>

        <x-ui.card>
            <x-slot:header>{{ __('staff.fields.permissions') }}</x-slot:header>
            @if ($role === 'owner')
                <p class="text-sm text-stone-600">{{ __('staff.edit.owner_permissions') }}</p>
            @else
                <fieldset class="flex flex-col gap-2">
                    <legend class="sr-only">{{ __('staff.fields.permissions') }}</legend>
                    @foreach ($allPermissions as $permission)
                        <label class="flex items-center gap-3 text-sm text-ink">
                            <input type="checkbox" wire:model="permissions" value="{{ $permission->value }}"
                                   class="size-5 rounded border-stone-300 text-accent focus:ring-2 focus:ring-brand-700/30">
                            {{ $permission->label() }}
                        </label>
                    @endforeach
                </fieldset>
            @endif
            @error('permissions') <p class="mt-2 text-sm font-medium text-red-700">{{ $message }}</p> @enderror
        </x-ui.card>

        <x-ui.card>
            <x-slot:header>{{ __('staff.fields.services') }}</x-slot:header>
            @if ($this->serviceOptions->isEmpty())
                <p class="text-sm text-stone-600">{{ __('staff.edit.no_services') }}</p>
            @else
                <fieldset class="grid gap-2 sm:grid-cols-2">
                    <legend class="sr-only">{{ __('staff.fields.services') }}</legend>
                    @foreach ($this->serviceOptions as $service)
                        <label wire:key="service-{{ $service->id }}" class="flex items-center gap-3 text-sm text-ink">
                            <input type="checkbox" wire:model="services" value="{{ $service->id }}"
                                   class="size-5 rounded border-stone-300 text-accent focus:ring-2 focus:ring-brand-700/30">
                            {{ $service->name }}
                        </label>
                    @endforeach
                </fieldset>
            @endif
            @error('services') <p class="mt-2 text-sm font-medium text-red-700">{{ $message }}</p> @enderror
            @error('services.*') <p class="mt-2 text-sm font-medium text-red-700">{{ $message }}</p> @enderror
        </x-ui.card>

        <x-ui.card>
            <div class="flex flex-col gap-3">
                <label class="flex items-start gap-3 text-sm text-ink">
                    <input type="checkbox" wire:model="is_bookable" class="mt-0.5 size-5 rounded border-stone-300 text-accent focus:ring-2 focus:ring-brand-700/30">
                    <span><span class="font-medium">{{ __('staff.fields.is_bookable') }}</span>
                        <span class="block text-stone-600">{{ __('staff.edit.bookable_help') }}</span></span>
                </label>
                <label class="flex items-start gap-3 text-sm text-ink">
                    <input type="checkbox" wire:model="is_active" @disabled($pending) class="mt-0.5 size-5 rounded border-stone-300 text-accent focus:ring-2 focus:ring-brand-700/30">
                    <span><span class="font-medium">{{ __('staff.fields.is_active') }}</span>
                        <span class="block text-stone-600">{{ $pending ? __('staff.edit.active_pending_help') : __('staff.edit.active_help') }}</span></span>
                </label>
                @error('is_active') <p class="text-sm font-medium text-red-700">{{ $message }}</p> @enderror
            </div>
        </x-ui.card>

        <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-between">
            @if ($canRemove)
                <x-ui.button wire:click="remove" wire:confirm="{{ __('staff.edit.remove_confirm', ['name' => $member->display_name]) }}" variant="ghost">
                    {{ $pending && ! $member->is_active ? __('staff.edit.cancel_invitation') : __('staff.edit.remove') }}
                </x-ui.button>
            @else
                <span></span>
            @endif
            <x-ui.button type="submit">{{ __('staff.edit.save') }}</x-ui.button>
        </div>
        @error('member') <p class="text-sm font-medium text-red-700">{{ $message }}</p> @enderror
    </form>
</div>
