{{-- Rating form /s/{slug}/valuta (App\Livewire\Public\RateShop, docs/09-RATINGS.md §5). --}}
@use('App\Support\DateFormat')
@php($names = __('ratings.form.star_names'))
<div class="mx-auto flex max-w-xl flex-col gap-6">
    <div class="flex flex-col gap-1">
        <p class="text-sm font-semibold text-brand-700">
            <a href="{{ route('shops.show', $shop) }}" class="underline-offset-2 hover:underline">{{ $shop->name }}</a>
        </p>
        <h1 class="text-2xl font-semibold tracking-tight">
            {{ $existing ? __('ratings.form.title_edit') : __('ratings.form.title', ['shop' => $shop->name]) }}
        </h1>
    </div>

    @error('rating')
        <div class="rounded-xl border-l-4 border-red-700 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $message }}</div>
    @enderror

    @if ($eligibility->allowed())
        <x-ui.card>
            <form wire:submit="save" class="flex flex-col gap-5" novalidate>
                @if ($visitDate)
                    <p class="text-stone-700">{{ __('ratings.form.intro', ['date' => DateFormat::date($visitDate, $shop->timezone)]) }}</p>
                @endif

                @if ($existing?->isHidden())
                    <p class="rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200" data-hidden-notice>{{ __('ratings.form.hidden_notice') }}</p>
                @endif

                <fieldset class="flex flex-col gap-2" @error('stars') aria-describedby="stars-error" @enderror>
                    <legend class="mb-2 text-sm font-medium text-ink">{{ __('ratings.form.stars') }} <span class="text-brand-700" aria-hidden="true">*</span></legend>
                    <div class="flex flex-wrap items-center gap-1" x-data>
                        @for ($i = 1; $i <= 5; $i++)
                            <label class="cursor-pointer rounded-lg p-1 has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-1 has-[:focus-visible]:outline-brand-700" data-star-option="{{ $i }}">
                                <input type="radio" name="stars" value="{{ $i }}" wire:model="stars" class="sr-only" @if ($i === 1) required @endif>
                                <span class="sr-only">{{ trans_choice('ratings.form.star_option', $i, ['count' => $i]) }} – {{ $names[$i] }}</span>
                                <svg class="size-10 transition sm:size-9" viewBox="0 0 24 24" aria-hidden="true"
                                     x-bind:class="Number($wire.stars) >= {{ $i }} ? 'text-amber-600' : 'text-stone-300'">
                                    <path fill="currentColor" d="M12 2.5l2.9 6.1 6.6.8-4.9 4.6 1.3 6.6L12 17.3l-5.9 3.3 1.3-6.6-4.9-4.6 6.6-.8z" />
                                </svg>
                            </label>
                        @endfor
                        <span class="ml-2 text-sm font-medium text-ink" x-show="Number($wire.stars) > 0" x-cloak
                              x-text="@js($names)[Number($wire.stars)] ?? ''"></span>
                    </div>
                    @error('stars') <p id="stars-error" class="text-sm font-medium text-red-700">{{ $message }}</p> @enderror
                </fieldset>

                @if ($health)
                    <p class="rounded-xl bg-stone-50 px-4 py-3 text-sm text-stone-700 ring-1 ring-stone-200" data-health-note>{{ __('ratings.form.health_note') }}</p>
                @else
                    <div class="flex flex-col gap-1.5" x-data="{ length: {{ mb_strlen($body) }} }">
                        <label for="rating-body" class="text-sm font-medium text-ink">{{ __('ratings.form.body') }}</label>
                        <textarea id="rating-body" wire:model="body" rows="5" maxlength="{{ $bodyMax }}"
                                  placeholder="{{ __('ratings.form.body_placeholder') }}"
                                  x-on:input="length = $event.target.value.length"
                                  aria-describedby="rating-body-hint @error('body') rating-body-error @enderror"
                                  @error('body') aria-invalid="true" @enderror
                                  @class([
                                      'block w-full rounded-xl border bg-white px-3.5 py-2.5 text-base text-ink shadow-sm sm:text-sm',
                                      'focus:border-brand-700 focus:ring-2 focus:ring-brand-700/30 focus:outline-none',
                                      'border-red-600' => $errors->has('body'),
                                      'border-stone-500' => ! $errors->has('body'),
                                  ])></textarea>
                        <div class="flex items-start justify-between gap-3">
                            <p id="rating-body-hint" class="text-sm font-medium text-amber-900">{{ __('ratings.form.body_warning') }}</p>
                            <p class="shrink-0 text-xs text-stone-600 tabular-nums" aria-hidden="true"><span x-text="length"></span>/{{ $bodyMax }}</p>
                        </div>
                        @error('body') <p id="rating-body-error" class="text-sm font-medium text-red-700">{{ $message }}</p> @enderror
                    </div>
                    <p class="text-sm text-stone-600">{{ __('ratings.form.public_note') }}</p>
                @endif

                @if ($lastDay)
                    <p class="text-sm text-stone-600">{{ __('ratings.form.until', ['date' => $lastDay->format('d/m/Y')]) }}</p>
                @endif

                <div class="flex flex-col-reverse gap-2 sm:flex-row sm:items-center sm:justify-between">
                    @if ($existing)
                        <x-ui.button variant="ghost" x-on:click="$dispatch('open-modal', 'delete-rating')" data-test="delete-rating">{{ __('ratings.form.delete') }}</x-ui.button>
                    @else
                        <span></span>
                    @endif
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save">
                        {{ $existing ? __('ratings.form.submit_edit') : __('ratings.form.submit') }}
                    </x-ui.button>
                </div>
            </form>
        </x-ui.card>
    @else
        <x-ui.card>
            <div class="flex flex-col gap-4" data-not-eligible="{{ $eligibility->status }}">
                <h2 class="text-lg font-semibold">{{ __('ratings.form.not_allowed_title', ['shop' => $shop->name]) }}</h2>
                <p class="text-stone-700">{{ $eligibility->message() }}</p>

                @if ($existing)
                    <div class="rounded-xl bg-stone-50 p-4 ring-1 ring-stone-200">
                        <x-ui.stars :value="$existing->stars" :label="trans_choice('ratings.stars_label', $existing->stars, ['count' => $existing->stars])" />
                        @if ($existing->publicBody($health))
                            <p class="mt-2 text-sm whitespace-pre-line text-ink">{{ $existing->publicBody($health) }}</p>
                        @endif
                    </div>
                @endif

                <div class="flex flex-col-reverse gap-2 sm:flex-row sm:items-center sm:justify-between">
                    @if ($existing)
                        <x-ui.button variant="ghost" x-on:click="$dispatch('open-modal', 'delete-rating')" data-test="delete-rating">{{ __('ratings.form.delete') }}</x-ui.button>
                    @endif
                    <x-ui.button variant="secondary" :href="route('shops.show', $shop)">{{ __('ratings.form.back_to_shop', ['shop' => $shop->name]) }}</x-ui.button>
                </div>
            </div>
        </x-ui.card>
    @endif

    @if ($existing)
        <x-ui.modal name="delete-rating" :title="__('ratings.form.delete_confirm_title')">
            <div class="flex flex-col gap-4">
                <p class="text-sm text-stone-700">{{ __('ratings.form.delete_confirm_text') }}</p>
                <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    <x-ui.button variant="ghost" x-on:click="$dispatch('close-modal', 'delete-rating')">{{ __('ratings.form.delete_keep') }}</x-ui.button>
                    <x-ui.button variant="danger" wire:click="delete" wire:loading.attr="disabled" wire:target="delete">{{ __('ratings.form.delete') }}</x-ui.button>
                </div>
            </div>
        </x-ui.modal>
    @endif
</div>
