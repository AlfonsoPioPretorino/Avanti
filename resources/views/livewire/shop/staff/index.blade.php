@php
    $canManage = $this->canManage;
@endphp

<div class="mx-auto flex max-w-4xl flex-col gap-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-ink">{{ __('staff.index.title') }}</h1>
            <p class="mt-1 text-sm text-stone-600">{{ __('staff.index.intro') }}</p>
        </div>
        @if ($canManage)
            <x-ui.button :href="route('shop.staff.create', ['shop' => $shop])">{{ __('staff.index.add') }}</x-ui.button>
        @endif
    </div>

    <x-ui.card :padding="false">
        <ul class="divide-y divide-stone-200">
            @foreach ($this->members as $member)
                @php
                    $status = match (true) {
                        ! $member->is_active && $member->user_id === null && $member->invitation_token !== null => ['invited', 'warning'],
                        ! $member->is_active => ['inactive', 'neutral'],
                        $member->user_id === null => ['without_login', 'neutral'],
                        default => ['active', 'success'],
                    };
                @endphp
                <li wire:key="member-{{ $member->id }}" class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                    <div class="flex min-w-0 items-center gap-3">
                        <span class="relative shrink-0">
                            <x-ui.avatar :member="$member" tone="soft" decorative />
                            <span class="absolute -right-0.5 -bottom-0.5 size-3.5 rounded-full ring-2 ring-white" style="background-color: {{ $member->calendar_color }}" aria-hidden="true"></span>
                        </span>
                        <div class="min-w-0">
                            <p class="flex flex-wrap items-center gap-2 font-medium text-ink">
                                <span class="truncate">{{ $member->display_name }}</span>
                                <x-ui.badge :variant="$member->isOwner() ? 'brand' : 'neutral'">{{ $member->role->label() }}</x-ui.badge>
                                <x-ui.badge :variant="$status[1]">{{ __('staff.status.'.$status[0]) }}</x-ui.badge>
                            </p>
                            <p class="mt-1 flex flex-wrap gap-x-3 gap-y-1 text-sm text-stone-600">
                                <span>{{ $member->is_bookable ? __('staff.index.bookable') : __('staff.index.not_bookable') }}</span>
                                <span>{{ trans_choice('staff.index.services_count', $member->services_count, ['count' => $member->services_count]) }}</span>
                            </p>
                        </div>
                    </div>
                    @if ($canManage)
                        <x-ui.button :href="route('shop.staff.edit', ['shop' => $shop, 'member' => $member->id])" variant="secondary" size="sm">{{ __('staff.index.edit') }}</x-ui.button>
                    @endif
                </li>
            @endforeach
        </ul>
    </x-ui.card>
</div>
