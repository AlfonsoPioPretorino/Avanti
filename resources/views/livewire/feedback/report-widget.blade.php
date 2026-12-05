{{--
    Pilot feedback: floating button + report form (App\Livewire\Feedback\ReportWidget, docs/10-PILOT-FEEDBACK.md §3–4).
    Alpine `feedbackWidget` and the browser trail recorder live in resources/js/feedback.js. Clicks inside
    [data-feedback-widget] are never recorded.
--}}
@php($modal = \App\Livewire\Feedback\ReportWidget::MODAL)
<div data-feedback-widget
     data-redact-routes="{{ json_encode($redactRoutes) }}"
     x-data="feedbackWidget(@js([
         'modal' => $modal,
         'labels' => [
             'times' => __('feedback.preview.times'),
             'events' => __('feedback.preview.event'),
         ],
     ]))">
    {{-- Floating button: hidden while any modal is open; on phones lifted above bars marked data-feedback-avoid. --}}
    <button type="button"
            x-ref="fab"
            x-on:click="intro ? dismissIntro(true) : openForm()"
            x-bind:style="lift > 0 ? `transform: translateY(-${lift}px)` : ''"
            aria-label="{{ __('feedback.fab') }}"
            title="{{ __('feedback.fab') }}"
            data-feedback-fab
            class="fixed right-4 bottom-4 z-30 inline-flex size-12 items-center justify-center rounded-full bg-brand-700 text-white shadow-lg ring-1 ring-white/40 transition-transform hover:bg-brand-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-700 sm:right-6 sm:bottom-6 sm:size-14 print:hidden [body:has([data-modal-open])_&]:hidden">
        <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M21 12a8 8 0 0 1-11.6 7.1L4 20.5l1.4-4.6A8 8 0 1 1 21 12z" />
            <path d="M12 8v4" />
            <path d="M12 15.5h.01" />
        </svg>
    </button>

    {{-- First visit: the page dims except a spotlight on the button, with a short explanation (once per browser). --}}
    <template x-if="intro">
        <div x-on:keydown.escape.window="dismissIntro()" data-feedback-intro>
            <div class="fixed inset-0 z-40" x-on:click="dismissIntro()" aria-hidden="true"></div>
            <div class="pointer-events-none fixed z-40 rounded-full shadow-[0_0_0_200vmax_rgba(30,35,64,0.6)] ring-4 ring-white/80 motion-safe:animate-pulse"
                 x-bind:style="`left: ${spot.x - spot.r}px; top: ${spot.y - spot.r}px; width: ${spot.r * 2}px; height: ${spot.r * 2}px`"
                 aria-hidden="true"></div>
            <div role="dialog" aria-modal="false" aria-labelledby="feedback-intro-title" aria-describedby="feedback-intro-text"
                 x-bind:style="`bottom: ${spot.bottom}px; right: ${spot.right}px`"
                 class="fixed z-50 w-[min(20rem,calc(100vw-1.5rem))] rounded-2xl bg-white p-5 shadow-xl ring-1 ring-stone-200">
                <p class="text-xs font-semibold tracking-wide text-brand-700 uppercase">{{ __('feedback.intro.eyebrow') }}</p>
                <h2 id="feedback-intro-title" class="mt-1 text-base font-semibold text-ink">{{ __('feedback.intro.title') }}</h2>
                <p id="feedback-intro-text" class="mt-2 text-sm text-stone-700">{{ __('feedback.intro.text') }}</p>
                <div class="mt-4 flex flex-wrap justify-end gap-2">
                    <x-ui.button variant="ghost" size="sm" x-on:click="dismissIntro(true)">{{ __('feedback.intro.report_now') }}</x-ui.button>
                    <x-ui.button size="sm" x-ref="introOk" x-on:click="dismissIntro()">{{ __('feedback.intro.ok') }}</x-ui.button>
                </div>
                {{-- Arrow pointing at the button. --}}
                <span class="absolute -bottom-1.5 right-4 size-4 rotate-45 bg-white sm:right-5" aria-hidden="true"></span>
            </div>
        </div>
    </template>

    <x-ui.modal :name="$modal" :title="__('feedback.modal.title')" max-width="lg">
        <form x-on:submit.prevent="submit()" class="flex flex-col gap-5" novalidate data-test="feedback-form">
            <p class="text-sm text-stone-700">{{ __('feedback.modal.intro') }}</p>

            @error('report')
                <div class="rounded-xl border-l-4 border-red-700 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $message }}</div>
            @enderror

            <x-ui.select wire:model="type" :label="__('feedback.form.type')" :options="$types" :selected="$type" id="feedback-type" required />

            <div class="flex flex-col gap-1.5" x-data="{ length: {{ mb_strlen($description) }} }">
                <label for="feedback-description" class="text-sm font-medium text-ink">
                    {{ __('feedback.form.description') }}
                    <span class="text-brand-700" aria-hidden="true">*</span>
                    <span class="sr-only">({{ __('ui.required') }})</span>
                </label>
                <textarea id="feedback-description" wire:model="description" rows="4" maxlength="{{ $descriptionMax }}" required
                          placeholder="{{ __('feedback.form.description_placeholder') }}"
                          x-on:input="length = $event.target.value.length"
                          aria-describedby="feedback-description-hint @error('description') feedback-description-error @enderror"
                          @error('description') aria-invalid="true" @enderror
                          @class([
                              'block w-full rounded-xl border bg-white px-3.5 py-2.5 text-base text-ink shadow-sm placeholder:text-stone-500 sm:text-sm',
                              'focus:border-brand-700 focus:ring-2 focus:ring-brand-700/30 focus:outline-none',
                              'border-red-600' => $errors->has('description'),
                              'border-stone-500' => ! $errors->has('description'),
                          ])></textarea>
                <div class="flex items-start justify-between gap-3">
                    <p id="feedback-description-hint" class="text-sm font-medium text-amber-900">{{ __('feedback.form.description_hint') }}</p>
                    <p class="shrink-0 text-xs text-stone-600 tabular-nums" aria-hidden="true"><span x-text="length"></span>/{{ $descriptionMax }}</p>
                </div>
                @error('description') <p id="feedback-description-error" class="text-sm font-medium text-red-700">{{ $message }}</p> @enderror
            </div>

            @if ($user)
                <p class="rounded-xl bg-stone-50 px-4 py-3 text-sm text-stone-700 ring-1 ring-stone-200" data-feedback-account>
                    {{ __('feedback.form.account', ['name' => $user->full_name, 'email' => $user->email]) }}
                </p>
            @else
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.input wire:model="name" id="feedback-name" :label="__('feedback.form.name')" maxlength="100" autocomplete="name" required />
                    <x-ui.input wire:model="email" id="feedback-email" type="email" :label="__('feedback.form.email')" :hint="__('feedback.form.email_hint')" maxlength="255" autocomplete="email" />
                </div>
            @endif

            <div class="flex flex-col gap-1.5">
                <label for="feedback-screenshot" class="text-sm font-medium text-ink">{{ __('feedback.form.screenshot') }}</label>
                @if ($screenshot)
                    <div class="flex items-center justify-between gap-3 rounded-xl bg-stone-50 px-3.5 py-2 text-sm ring-1 ring-stone-200">
                        <span class="min-w-0 truncate text-ink">{{ $screenshot->getClientOriginalName() }}</span>
                        <x-ui.button variant="ghost" size="sm" wire:click="removeScreenshot">{{ __('feedback.form.screenshot_remove') }}</x-ui.button>
                    </div>
                @else
                    <input type="file" id="feedback-screenshot" wire:model="screenshot" accept="image/jpeg,image/png,image/webp"
                           aria-describedby="feedback-screenshot-hint @error('screenshot') feedback-screenshot-error @enderror"
                           @error('screenshot') aria-invalid="true" @enderror
                           class="block w-full text-sm text-stone-700 file:mr-3 file:min-h-11 file:cursor-pointer file:rounded-xl file:border-0 file:bg-white file:px-4 file:py-2 file:font-semibold file:text-ink file:ring-1 file:ring-stone-300 file:ring-inset hover:file:bg-stone-50 sm:file:min-h-9">
                @endif
                <p id="feedback-screenshot-hint" class="text-sm text-stone-600">{{ __('feedback.form.screenshot_hint') }}</p>
                <p wire:loading wire:target="screenshot" class="text-sm text-stone-600">{{ __('feedback.form.screenshot_uploading') }}</p>
                @error('screenshot') <p id="feedback-screenshot-error" class="text-sm font-medium text-red-700">{{ $message }}</p> @enderror
            </div>

            <div class="flex flex-col gap-2">
                <label class="group flex cursor-pointer items-start gap-3">
                    <input type="checkbox" role="switch" wire:model="includeTrail" class="sr-only" aria-describedby="feedback-trail-hint" data-test="feedback-include-trail">
                    <span class="relative mt-0.5 inline-flex h-6 w-11 shrink-0 rounded-full bg-stone-300 transition group-has-checked:bg-brand-700 group-has-focus-visible:outline-2 group-has-focus-visible:outline-offset-2 group-has-focus-visible:outline-brand-700" aria-hidden="true">
                        <span class="absolute top-0.5 left-0.5 size-5 rounded-full bg-white shadow transition-transform group-has-checked:translate-x-5"></span>
                    </span>
                    <span class="text-sm font-medium text-ink">{{ __('feedback.form.include_trail') }}</span>
                </label>
                <p id="feedback-trail-hint" class="text-sm text-stone-600">{{ __('feedback.form.include_trail_hint') }}</p>

                <details class="rounded-xl bg-stone-50 ring-1 ring-stone-200" x-on:toggle="if ($el.open) loadPreview()" data-feedback-preview>
                    <summary class="flex min-h-11 cursor-pointer items-center px-4 text-sm font-semibold text-brand-700">{{ __('feedback.preview.toggle') }}</summary>
                    <div class="flex flex-col gap-3 px-4 pb-4 text-sm text-stone-700">
                        <p>{{ __('feedback.preview.intro') }}</p>
                        <dl class="grid gap-x-3 gap-y-1 sm:grid-cols-[auto_1fr]">
                            <dt class="font-medium text-ink">{{ __('feedback.preview.page') }}</dt>
                            <dd class="break-all" x-text="context.url"></dd>
                            <dt class="font-medium text-ink">{{ __('feedback.preview.screen') }}</dt>
                            <dd x-text="context.viewport"></dd>
                            <dt class="font-medium text-ink">{{ __('feedback.preview.language') }}</dt>
                            <dd x-text="context.language"></dd>
                            <dt class="font-medium text-ink">{{ __('feedback.preview.browser') }}</dt>
                            <dd class="break-all" x-text="navigator.userAgent"></dd>
                            @if ($user)
                                <dt class="font-medium text-ink">{{ __('feedback.preview.account') }}</dt>
                                <dd>{{ $user->full_name }} ({{ $user->email }})</dd>
                            @endif
                        </dl>

                        <p x-show="! $wire.includeTrail" x-cloak>{{ __('feedback.preview.off') }}</p>
                        <div x-show="$wire.includeTrail" class="flex flex-col gap-3">
                            <div>
                                <p class="font-medium text-ink">{{ __('feedback.preview.server') }}</p>
                                <p x-show="serverEvents === null" class="text-stone-600">{{ __('feedback.preview.loading') }}</p>
                                <p x-show="serverEvents !== null && serverEvents.length === 0" x-cloak class="text-stone-600">{{ __('feedback.preview.empty') }}</p>
                                <ol class="mt-1 flex flex-col gap-0.5 font-mono text-xs break-all" data-feedback-server-trail>
                                    <template x-for="(event, i) in serverEvents ?? []" :key="i">
                                        <li x-text="describeServer(event)"></li>
                                    </template>
                                </ol>
                            </div>
                            <div>
                                <p class="font-medium text-ink">{{ __('feedback.preview.browser_trail') }}</p>
                                <p x-show="browserEvents.length === 0" class="text-stone-600">{{ __('feedback.preview.empty') }}</p>
                                <ol class="mt-1 flex flex-col gap-0.5 font-mono text-xs break-all" data-feedback-browser-trail>
                                    <template x-for="(event, i) in browserEvents" :key="i">
                                        <li x-text="describeBrowser(event)"></li>
                                    </template>
                                </ol>
                            </div>
                        </div>
                    </div>
                </details>
            </div>

            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <x-ui.button variant="ghost" x-on:click="$dispatch('close-modal', '{{ $modal }}')">{{ __('feedback.form.cancel') }}</x-ui.button>
                <x-ui.button type="submit" x-bind:disabled="sending" wire:loading.attr="disabled" wire:target="screenshot,send" data-test="feedback-submit">
                    {{ __('feedback.form.submit') }}
                </x-ui.button>
            </div>
        </form>
    </x-ui.modal>
</div>
