{{-- /gestione/{shop}/valutazioni (App\Livewire\Shop\Ratings\RatingIndex, docs/09-RATINGS.md §6). --}}
@use('App\Support\DateFormat')
<div class="mx-auto flex max-w-4xl flex-col gap-6">
    <div class="flex flex-col gap-1">
        <h1 class="text-2xl font-bold text-ink">{{ __('ratings.owner.title') }}</h1>
        <p class="text-stone-600">{{ __('ratings.owner.intro') }}</p>
        @if ($health)
            <p class="mt-2 rounded-xl bg-stone-50 px-4 py-3 text-sm text-stone-700 ring-1 ring-stone-200" data-health-note>{{ __('ratings.owner.health_intro') }}</p>
        @endif
    </div>

    <x-ui.card>
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:gap-8" data-rating-summary>
            @if ($summary->showsAverage())
                <div class="flex flex-col items-start gap-1">
                    <p class="text-4xl font-bold text-ink tabular-nums" aria-hidden="true">{{ $summary->averageLabel() }}</p>
                    <x-ui.stars :value="$summary->roundedStars()" :label="$summary->accessibleLabel()" />
                    <p class="text-sm text-stone-600" aria-hidden="true">{{ $summary->countLabel() }}</p>
                </div>
            @else
                <div class="flex flex-col gap-1">
                    <x-ui.badge variant="brand" class="self-start text-sm">{{ __('ratings.summary.new') }}</x-ui.badge>
                    <p class="text-sm text-stone-600">{{ $summary->countLabel() }} · {{ __('ratings.summary.few') }}</p>
                </div>
            @endif
            @if ($summary->count > 0)
                <dl class="flex w-full max-w-xs flex-col gap-1 text-sm" aria-label="{{ __('ratings.summary.distribution') }}">
                    @foreach ($summary->distribution as $stars => $count)
                        <div class="flex items-center gap-2">
                            <dt class="w-4 text-right text-stone-600 tabular-nums"><span aria-hidden="true">{{ $stars }}</span><span class="sr-only">{{ trans_choice('ratings.summary.distribution_row', $stars, ['stars' => $stars, 'count' => $count]) }}</span></dt>
                            <dd class="flex flex-1 items-center gap-2" aria-hidden="true">
                                <span class="h-2 flex-1 overflow-hidden rounded-full bg-stone-200"><span class="block h-full rounded-full bg-amber-600" style="width: {{ round($count / $summary->count * 100) }}%"></span></span>
                                <span class="w-8 text-right text-stone-600 tabular-nums">{{ $count }}</span>
                            </dd>
                        </div>
                    @endforeach
                </dl>
            @endif
        </div>
    </x-ui.card>

    @unless ($health)
        <div class="flex items-center gap-2">
            <label for="ratings-filter" class="text-sm font-medium text-ink">{{ __('ratings.owner.filter') }}</label>
            <select id="ratings-filter" wire:model.live="filter"
                    class="min-h-11 rounded-xl border border-stone-500 bg-white px-3 py-1.5 text-sm text-ink focus:border-brand-700 focus:ring-2 focus:ring-brand-700/30 focus:outline-none sm:min-h-9">
                <option value="">{{ __('ratings.owner.filter_all') }}</option>
                <option value="{{ \App\Livewire\Shop\Ratings\RatingIndex::FILTER_UNANSWERED }}">{{ __('ratings.owner.filter_unanswered') }}</option>
            </select>
        </div>
    @endunless

    @if ($ratings->isEmpty())
        <x-ui.card>
            <x-ui.empty-state icon="star" :title="$unanswered ? __('ratings.owner.empty_unanswered') : __('ratings.owner.empty')" compact />
        </x-ui.card>
    @else
        <ul class="flex flex-col gap-4" role="list" wire:loading.class="opacity-60">
            @foreach ($ratings as $rating)
                <li wire:key="owner-rating-{{ $rating->ulid }}" data-rating="{{ $rating->ulid }}">
                    <x-ui.card>
                        <article class="flex flex-col gap-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                                    <x-ui.stars :value="$rating->stars" size="sm" :label="trans_choice('ratings.stars_label', $rating->stars, ['count' => $rating->stars])" />
                                    <p class="text-sm font-semibold text-ink">{{ $rating->authorName($health) }}</p>
                                </div>
                                <p class="text-xs text-stone-600">
                                    {{ __('ratings.visit', ['date' => DateFormat::date($rating->visited_at, $shop->timezone)]) }}@if ($rating->edited_at) · {{ __('ratings.edited') }}@endif
                                </p>
                            </div>

                            @if ($body = $rating->publicBody($health))
                                <p class="text-sm whitespace-pre-line break-words text-ink">{{ $body }}</p>
                            @endif

                            @if ($reply = $rating->publicReply($health))
                                <div class="ml-3 rounded-xl bg-stone-50 p-3 ring-1 ring-stone-200 sm:ml-6" data-reply>
                                    <p class="text-xs font-semibold text-stone-600">{{ __('ratings.owner_reply_date', ['date' => DateFormat::date($rating->replied_at, $shop->timezone)]) }}</p>
                                    <p class="mt-1 text-sm whitespace-pre-line break-words text-ink">{{ $reply }}</p>
                                </div>
                            @endif

                            <div class="flex flex-wrap items-center justify-end gap-2 border-t border-stone-200 pt-3">
                                @if (in_array($rating->id, $reported, true))
                                    <span class="text-xs text-stone-600">{{ __('ratings.public.reported') }}</span>
                                @else
                                    <x-ui.button size="sm" variant="ghost" wire:click="startReport('{{ $rating->ulid }}')" data-test="report-{{ $rating->ulid }}">{{ __('ratings.owner.report') }}</x-ui.button>
                                @endif
                                @unless ($health)
                                    @if ($rating->hasReply())
                                        <x-ui.button size="sm" variant="ghost" wire:click="deleteReply('{{ $rating->ulid }}')" wire:confirm="{{ __('ratings.owner.delete_reply') }}?">{{ __('ratings.owner.delete_reply') }}</x-ui.button>
                                    @endif
                                    <x-ui.button size="sm" variant="secondary" wire:click="startReply('{{ $rating->ulid }}')" data-test="reply-{{ $rating->ulid }}">
                                        {{ $rating->hasReply() ? __('ratings.owner.edit_reply') : __('ratings.owner.reply') }}
                                    </x-ui.button>
                                @endunless
                            </div>
                        </article>
                    </x-ui.card>
                </li>
            @endforeach
        </ul>

        @if ($ratings->hasPages())
            <nav class="flex items-center justify-center gap-3 text-sm" aria-label="{{ __('search.pagination.label') }}">
                <x-ui.button variant="secondary" size="sm" wire:click="previousPage('pagina')" :disabled="$ratings->onFirstPage()">{!! __('pagination.previous') !!}</x-ui.button>
                <span>{{ __('search.pagination.page', ['current' => $ratings->currentPage(), 'last' => $ratings->lastPage()]) }}</span>
                <x-ui.button variant="secondary" size="sm" wire:click="nextPage('pagina')" :disabled="! $ratings->hasMorePages()">{!! __('pagination.next') !!}</x-ui.button>
            </nav>
        @endif
    @endif

    @unless ($health)
        <x-ui.modal name="reply-rating" :title="__('ratings.owner.reply_label')">
            <form wire:submit="saveReply" class="flex flex-col gap-4" novalidate>
                <div class="flex flex-col gap-1.5">
                    <label for="rating-reply" class="text-sm font-medium text-ink">{{ __('ratings.owner.reply_label') }}</label>
                    <textarea id="rating-reply" wire:model="reply" rows="5" maxlength="{{ $replyMax }}"
                              aria-describedby="rating-reply-hint @error('reply') rating-reply-error @enderror"
                              @error('reply') aria-invalid="true" @enderror
                              class="block w-full rounded-xl border border-stone-500 px-3.5 py-2.5 text-base text-ink shadow-sm focus:border-brand-700 focus:ring-2 focus:ring-brand-700/30 focus:outline-none sm:text-sm"></textarea>
                    <p id="rating-reply-hint" class="text-sm text-stone-600">{{ __('ratings.owner.reply_hint') }}</p>
                    @error('reply') <p id="rating-reply-error" class="text-sm font-medium text-red-700">{{ $message }}</p> @enderror
                </div>
                <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    <x-ui.button variant="ghost" x-on:click="$dispatch('close-modal', 'reply-rating')">{{ __('ratings.owner.reply_cancel') }}</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="saveReply">{{ __('ratings.owner.reply_save') }}</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    @endunless

    @include('livewire.partials.report-rating-modal', ['reasons' => $reasons, 'noteMax' => $noteMax])
</div>
