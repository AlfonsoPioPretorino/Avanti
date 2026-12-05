{{-- Opt-out from the rating e-mails (App\Http\Controllers\Ratings\RatingUnsubscribeController). --}}
<x-layouts.public :title="__('ratings.unsubscribe.title')" robots="noindex, nofollow">
    <div class="mx-auto flex max-w-xl flex-col gap-6">
        <h1 class="text-2xl font-semibold tracking-tight">{{ $done ? __('ratings.unsubscribe.done_title') : __('ratings.unsubscribe.title') }}</h1>
        <x-ui.card>
            @if ($done)
                <div class="flex flex-col gap-4" data-unsubscribed>
                    <p class="text-stone-700" role="status">{{ __('ratings.unsubscribe.done') }}</p>
                    <div>
                        <x-ui.button variant="secondary" :href="route('account.profile')">{{ __('ratings.unsubscribe.profile') }}</x-ui.button>
                    </div>
                </div>
            @else
                <form method="POST" action="{{ $action }}" class="flex flex-col gap-4">
                    @csrf
                    <p class="text-stone-700">{{ __('ratings.unsubscribe.intro') }}</p>
                    <div>
                        <x-ui.button type="submit">{{ __('ratings.unsubscribe.confirm') }}</x-ui.button>
                    </div>
                </form>
            @endif
        </x-ui.card>
    </div>
</x-layouts.public>
