{{-- "Le mie valutazioni" /account/valutazioni (App\Livewire\Account\Ratings). --}}
@use('App\Support\DateFormat')
<div class="mx-auto flex max-w-3xl flex-col gap-6">
    <div class="flex flex-col gap-1">
        <h1 class="text-2xl font-semibold tracking-tight">{{ __('ratings.account.title') }}</h1>
        <p class="text-stone-600">{{ __('ratings.account.intro') }}</p>
    </div>

    @include('account.partials.nav')

    @if ($rows->isEmpty())
        <x-ui.card>
            <x-ui.empty-state icon="star" :title="__('ratings.account.empty')" compact>
                @if (Route::has('account.appointments.index'))
                    <x-slot:action>
                        <x-ui.button :href="route('account.appointments.index')" variant="secondary">{{ __('appointments.nav') }}</x-ui.button>
                    </x-slot:action>
                @endif
            </x-ui.empty-state>
        </x-ui.card>
    @else
        <ul class="flex flex-col gap-4" role="list">
            @foreach ($rows as $row)
                @php($rating = $row['rating'])
                @php($shop = $row['shop'])
                @php($tz = $shop?->timezone ?? DateFormat::DEFAULT_TIMEZONE)
                <li wire:key="rating-{{ $rating->ulid }}" data-rating="{{ $rating->ulid }}">
                    <x-ui.card>
                        <div class="flex flex-col gap-3">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <h2 class="text-base font-semibold">
                                        @if ($row['public'])
                                            <a href="{{ route('shops.show', $shop) }}" class="hover:underline">{{ $shop->name }}</a>
                                        @else
                                            {{ $shop?->name ?? __('ratings.account.shop_gone') }}
                                        @endif
                                    </h2>
                                    <p class="text-sm text-stone-600">
                                        {{ __('ratings.visit', ['date' => DateFormat::date($rating->visited_at, $tz)]) }}
                                        @if ($rating->edited_at) · {{ __('ratings.edited') }}@endif
                                    </p>
                                </div>
                                @if ($rating->isHidden())
                                    <x-ui.badge variant="warning" data-hidden>{{ __('ratings.account.hidden') }}</x-ui.badge>
                                @endif
                            </div>

                            <x-ui.stars :value="$rating->stars" :label="trans_choice('ratings.stars_label', $rating->stars, ['count' => $rating->stars])" />

                            @if ($rating->publicBody($row['health']))
                                <p class="text-sm whitespace-pre-line text-ink">{{ $rating->publicBody($row['health']) }}</p>
                            @endif

                            @if ($rating->isHidden() && filled($rating->hidden_reason))
                                <p class="text-sm text-amber-900">{{ __('ratings.account.hidden_reason', ['reason' => $rating->hidden_reason]) }}</p>
                            @endif

                            @if ($reply = $rating->publicReply($row['health']))
                                <div class="rounded-xl bg-stone-50 p-3 ring-1 ring-stone-200" data-reply>
                                    <p class="text-xs font-semibold text-stone-600">{{ __('ratings.owner_reply_date', ['date' => DateFormat::date($rating->replied_at, $tz)]) }}</p>
                                    <p class="mt-1 text-sm whitespace-pre-line text-ink">{{ $reply }}</p>
                                </div>
                            @endif

                            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-stone-200 pt-3">
                                <p class="text-sm text-stone-600">
                                    {{ $row['lastDay'] ? __('ratings.account.editable_until', ['date' => $row['lastDay']->format('d/m/Y')]) : __('ratings.account.closed') }}
                                </p>
                                <div class="flex gap-2">
                                    @if ($row['editable'])
                                        <x-ui.button size="sm" variant="secondary" :href="route('ratings.create', $shop)">{{ __('ratings.account.edit') }}</x-ui.button>
                                    @endif
                                    <x-ui.button size="sm" variant="ghost" wire:click="confirmDelete('{{ $rating->ulid }}')" data-test="delete-{{ $rating->ulid }}">{{ __('ratings.account.delete') }}</x-ui.button>
                                </div>
                            </div>
                        </div>
                    </x-ui.card>
                </li>
            @endforeach
        </ul>
    @endif

    <x-ui.modal name="delete-rating" :title="__('ratings.form.delete_confirm_title')">
        <div class="flex flex-col gap-4">
            <p class="text-sm text-stone-700">{{ __('ratings.form.delete_confirm_text') }}</p>
            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <x-ui.button variant="ghost" x-on:click="$dispatch('close-modal', 'delete-rating')">{{ __('ratings.form.delete_keep') }}</x-ui.button>
                <x-ui.button variant="danger" wire:click="delete" wire:loading.attr="disabled" wire:target="delete">{{ __('ratings.form.delete') }}</x-ui.button>
            </div>
        </div>
    </x-ui.modal>
</div>
