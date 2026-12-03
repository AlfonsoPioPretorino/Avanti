{{--
    Toast container (included once by the layouts). Listens for the window event `toast` with {type, message}:
      Livewire: $this->dispatch('toast', type: 'success', message: __('...'));
      Alpine:   $dispatch('toast', { type: 'error', message: '...' })
      Redirect: ->with('toast', ['type' => 'success', 'message' => __('...')])
    Types: success | error | info. Auto-dismiss after 5s.
--}}
@props(['timeout' => 5000])

<div x-data="{
        toasts: [],
        add(detail) {
            const toast = { id: Date.now() + Math.random(), type: detail?.type ?? 'success', message: detail?.message ?? '' };
            if (! toast.message) return;
            this.toasts.push(toast);
            setTimeout(() => this.remove(toast.id), detail?.timeout ?? @js((int) $timeout));
        },
        remove(id) { this.toasts = this.toasts.filter(t => t.id !== id) },
     }"
     @if (session()->has('toast')) x-init="add(@js(session('toast')))" @endif
     x-on:toast.window="add($event.detail)"
     aria-live="polite"
     aria-atomic="false"
     {{ $attributes->class('pointer-events-none fixed inset-x-0 bottom-20 z-50 flex flex-col items-center gap-2 px-4 sm:inset-x-auto sm:top-4 sm:right-4 sm:bottom-auto sm:items-end') }}>
    <template x-for="toast in toasts" :key="toast.id">
        <div x-transition.opacity
             class="pointer-events-auto flex w-full max-w-sm items-start gap-3 rounded-xl border-l-4 bg-white px-4 py-3 text-sm text-ink shadow-lg ring-1 ring-stone-200"
             :class="{
                 'border-emerald-600': toast.type === 'success',
                 'border-red-600': toast.type === 'error',
                 'border-brand-700': toast.type !== 'success' && toast.type !== 'error',
             }">
            <p class="flex-1" x-text="toast.message"></p>
            <button type="button" x-on:click="remove(toast.id)"
                    class="-my-2.5 -mr-3 inline-flex size-11 shrink-0 items-center justify-center rounded-md text-stone-600 hover:text-ink" aria-label="{{ __('ui.close') }}">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                    <path d="M6 6l12 12M18 6L6 18" />
                </svg>
            </button>
        </div>
    </template>
</div>
