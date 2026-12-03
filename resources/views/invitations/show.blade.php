{{-- Staff invitation landing page. $state: App\Enums\StaffInvitationState (never Invalid here). --}}
@php($state = $state->value)

<x-layouts.public :title="__('staff.invitation.page_title')">
    <div class="mx-auto flex max-w-md flex-col gap-6">
        <div class="flex flex-col gap-1">
            <h1 class="text-2xl font-semibold tracking-tight">{{ __('staff.invitation.heading', ['shop' => $shop->name]) }}</h1>
            <p class="text-stone-600">{{ __('staff.invitation.intro', ['shop' => $shop->name, 'name' => $invitation->display_name]) }}</p>
        </div>

        <x-ui.card>
            <div class="flex flex-col gap-4">
                @switch($state)
                    @case('guest')
                        <p>{{ __('staff.invitation.state.guest', ['email' => $invitation->invited_email]) }}</p>
                        <div class="flex flex-col gap-2 sm:flex-row">
                            <x-ui.button :href="route('login')" class="flex-1">{{ __('staff.invitation.login') }}</x-ui.button>
                            <x-ui.button :href="route('register')" variant="secondary" class="flex-1">{{ __('staff.invitation.register') }}</x-ui.button>
                        </div>
                        @break

                    @case('unverified')
                        <p>{{ __('staff.invitation.state.unverified') }}</p>
                        <x-ui.button :href="route('verification.notice')">{{ __('staff.invitation.verify') }}</x-ui.button>
                        @break

                    @case('email_mismatch')
                        <p>{{ __('staff.invitation.state.email_mismatch', ['email' => $invitation->invited_email, 'current' => auth()->user()?->email]) }}</p>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <x-ui.button type="submit" variant="secondary" class="w-full">{{ __('staff.invitation.switch_account') }}</x-ui.button>
                        </form>
                        @break

                    @case('already_member')
                        <p>{{ __('staff.invitation.state.already_member', ['shop' => $shop->name]) }}</p>
                        <x-ui.button :href="url('/')" variant="secondary">{{ __('staff.invitation.go_home') }}</x-ui.button>
                        @break

                    @default
                        <p>{{ __('staff.invitation.state.ready', ['shop' => $shop->name]) }}</p>
                        <form method="POST" action="{{ $acceptUrl }}">
                            @csrf
                            <x-ui.button type="submit" class="w-full">{{ __('staff.invitation.accept') }}</x-ui.button>
                        </form>
                @endswitch
            </div>
        </x-ui.card>
    </div>
</x-layouts.public>
