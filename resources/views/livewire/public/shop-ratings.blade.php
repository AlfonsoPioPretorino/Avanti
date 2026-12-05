{{-- "Valutazioni" on /s/{slug} (App\Livewire\Public\ShopRatings, docs/09-RATINGS.md §4). Text is plain: escaped, never linked. --}}
@use('App\Support\DateFormat')
<section id="valutazioni" aria-labelledby="ratings-title" class="scroll-mt-6" data-ratings>
    <x-ui.card>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <h2 id="ratings-title" class="text-lg font-semibold text-accent">{{ __('ratings.public.heading') }}</h2>
            @if ($canRate)
                <x-ui.button size="sm" variant="secondary" :href="route('ratings.create', $shop)" data-rate-cta>
                    {{ $hasOwn ? __('ratings.cta.edit') : __('ratings.cta.rate') }}
                </x-ui.button>
            @endif
        </div>

        <div class="mt-4 flex flex-col gap-4 sm:flex-row sm:items-center sm:gap-8" data-rating-summary>
            @if ($summary->showsAverage())
                <div class="flex flex-col items-start gap-1">
                    <p class="text-4xl font-bold text-ink tabular-nums" aria-hidden="true">{{ $summary->averageLabel() }}</p>
                    <x-ui.stars :value="$summary->roundedStars()" :label="$summary->accessibleLabel()" />
                    <p class="text-sm text-stone-600" aria-hidden="true">{{ $summary->countLabel() }}</p>
                </div>
                <dl class="flex w-full max-w-xs flex-col gap-1 text-sm" aria-label="{{ __('ratings.summary.distribution') }}">
                    @foreach ($summary->distribution as $stars => $count)
                        <div class="flex items-center gap-2">
                            <dt class="w-4 text-right text-stone-600 tabular-nums"><span aria-hidden="true">{{ $stars }}</span><span class="sr-only">{{ trans_choice('ratings.summary.distribution_row', $stars, ['stars' => $stars, 'count' => $count]) }}</span></dt>
                            <dd class="flex flex-1 items-center gap-2" aria-hidden="true">
                                <span class="h-2 flex-1 overflow-hidden rounded-full bg-stone-200">
                                    <span class="block h-full rounded-full bg-amber-600" style="width: {{ $summary->count > 0 ? round($count / $summary->count * 100) : 0 }}%"></span>
                                </span>
                                <span class="w-8 text-right text-stone-600 tabular-nums">{{ $count }}</span>
                            </dd>
                        </div>
                    @endforeach
                </dl>
            @else
                <div class="flex flex-col gap-1">
                    <x-ui.badge variant="brand" class="self-start text-sm" data-new-badge>{{ __('ratings.summary.new') }}</x-ui.badge>
                    @if ($summary->count > 0)
                        <p class="text-sm text-stone-600">{{ $summary->countLabel() }} · {{ __('ratings.summary.few') }}</p>
                    @endif
                </div>
            @endif
        </div>

        <p class="mt-3 text-sm text-stone-600">{{ __('ratings.public.how') }}</p>

        @if ($ratings->isEmpty())
            <p class="mt-4 text-sm text-stone-600">{{ __('ratings.public.empty') }}</p>
        @else
            <ul class="mt-4 divide-y divide-stone-200" role="list">
                @foreach ($ratings as $rating)
                    <li class="py-4" wire:key="rating-{{ $rating->ulid }}" data-rating="{{ $rating->ulid }}">
                        <article class="flex flex-col gap-2">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                                    <x-ui.stars :value="$rating->stars" size="sm" :label="trans_choice('ratings.stars_label', $rating->stars, ['count' => $rating->stars])" />
                                    <p class="text-sm font-semibold text-ink" data-author>{{ $rating->authorName($health) }}</p>
                                    <span class="inline-flex items-center gap-1 text-xs font-medium text-emerald-800">
                                        <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5" stroke-linecap="round" stroke-linejoin="round" /></svg>
                                        {{ __('ratings.verified') }}
                                    </span>
                                </div>
                                <p class="text-xs text-stone-600">
                                    {{ __('ratings.visit', ['date' => DateFormat::date($rating->visited_at, $shop->timezone)]) }}@if ($rating->edited_at) · {{ __('ratings.edited') }}@endif
                                </p>
                            </div>

                            @if ($body = $rating->publicBody($health))
                                <p class="text-sm whitespace-pre-line break-words text-ink" data-body>{{ $body }}</p>
                            @endif

                            @if ($reply = $rating->publicReply($health))
                                <div class="ml-3 rounded-xl bg-stone-50 p-3 ring-1 ring-stone-200 sm:ml-6" data-reply>
                                    <p class="text-xs font-semibold text-stone-600">{{ __('ratings.owner_reply_date', ['date' => DateFormat::date($rating->replied_at, $shop->timezone)]) }}</p>
                                    <p class="mt-1 text-sm whitespace-pre-line break-words text-ink">{{ $reply }}</p>
                                </div>
                            @endif

                            @if ($user === null || $rating->user_id !== $user->id)
                                <div class="flex justify-end">
                                    @if (in_array($rating->id, $reported, true))
                                        <span class="text-xs text-stone-600">{{ __('ratings.public.reported') }}</span>
                                    @else
                                        <button type="button" wire:click="startReport('{{ $rating->ulid }}')"
                                                class="min-h-11 rounded-lg px-2 text-xs font-medium text-stone-600 underline-offset-2 hover:text-ink hover:underline focus-visible:outline-2 focus-visible:outline-brand-700 sm:min-h-8"
                                                data-report="{{ $rating->ulid }}">{{ __('ratings.public.report') }}</button>
                                    @endif
                                </div>
                            @endif
                        </article>
                    </li>
                @endforeach
            </ul>

            @if ($hasMore)
                <div class="flex justify-center">
                    <x-ui.button variant="secondary" size="sm" wire:click="more" data-more>{{ __('ratings.public.more') }}</x-ui.button>
                </div>
            @endif
        @endif
    </x-ui.card>

    @include('livewire.partials.report-rating-modal', ['reasons' => $reasons, 'noteMax' => $noteMax])
</section>
