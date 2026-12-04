<div class="flex flex-col gap-5">
    <p class="text-sm text-stone-600">{{ __('onboarding.staff.intro') }}</p>

    <ul class="divide-y divide-stone-200 rounded-xl ring-1 ring-stone-200" aria-label="{{ __('onboarding.staff.list_label') }}">
        @foreach ($members as $member)
            <li wire:key="member-{{ $member->id }}" class="flex items-center justify-between gap-3 px-4 py-3">
                <span class="flex items-center gap-3">
                    <span class="size-3 shrink-0 rounded-full" style="background-color: {{ $member->calendar_color }}" aria-hidden="true"></span>
                    <span class="font-medium text-ink">{{ $member->display_name }}</span>
                </span>
                <x-ui.badge>
                    @if ($member->isOwner())
                        {{ $member->role->label() }}
                    @elseif ($member->user_id === null && $member->getAttribute('invitation_token') !== null)
                        {{ __('staff.status.invited') }}
                    @elseif ($member->user_id === null)
                        {{ __('staff.status.without_login') }}
                    @elseif ($member->is_active)
                        {{ __('staff.status.active') }}
                    @else
                        {{ __('staff.status.inactive') }}
                    @endif
                </x-ui.badge>
            </li>
        @endforeach
    </ul>

    <form wire:submit="addStaff" class="flex flex-col gap-4 rounded-xl bg-stone-50 p-4 ring-1 ring-stone-200" novalidate>
        <fieldset class="flex flex-col gap-2 sm:flex-row sm:gap-6">
            <legend class="mb-2 text-sm font-medium text-ink">{{ __('staff.create.mode_label') }}</legend>
            <label class="flex items-center gap-2 text-sm text-ink">
                <input type="radio" wire:model.live="staffMode" value="invite" class="size-4 border-stone-500 text-accent focus:ring-brand-700/30">
                {{ __('staff.create.mode_invite') }}
            </label>
            <label class="flex items-center gap-2 text-sm text-ink">
                <input type="radio" wire:model.live="staffMode" value="without_login" class="size-4 border-stone-500 text-accent focus:ring-brand-700/30">
                {{ __('onboarding.staff.mode_without_login') }}
            </label>
        </fieldset>
        <div class="grid gap-4 sm:grid-cols-2">
            <x-ui.input wire:model="staffName" :label="__('staff.fields.display_name')" maxlength="100" required />
            @if ($staffMode === 'invite')
                <x-ui.input wire:model="staffEmail" type="email" :label="__('staff.fields.email')" maxlength="255" required />
            @endif
        </div>
        <div>
            <x-ui.button type="submit" variant="secondary">
                {{ $staffMode === 'invite' ? __('onboarding.staff.invite') : __('onboarding.staff.add') }}
            </x-ui.button>
        </div>
    </form>
    <p class="text-sm text-stone-600">{{ __('onboarding.staff.later_hint') }}</p>
</div>
