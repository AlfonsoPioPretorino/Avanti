<div>
    <button type="button" wire:click="toggle"
            aria-pressed="{{ $isFavourite ? 'true' : 'false' }}"
            aria-label="{{ $isFavourite ? __('public.favourite.remove_label', ['shop' => $shopName]) : __('public.favourite.add_label', ['shop' => $shopName]) }}"
            title="{{ $isFavourite ? __('public.favourite.remove_label', ['shop' => $shopName]) : __('public.favourite.add_label', ['shop' => $shopName]) }}"
            class="inline-flex size-11 items-center justify-center rounded-full bg-white text-accent shadow-sm ring-1 ring-stone-300 transition hover:bg-stone-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink data-loading:opacity-60">
        <svg class="size-6" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" fill="{{ $isFavourite ? 'currentColor' : 'none' }}" aria-hidden="true">
            <path stroke-linejoin="round" d="M12 20.5s-7.5-4.6-9.3-9.2C1.4 8 3.6 4.5 7.1 4.5c2 0 3.6 1.1 4.9 2.9 1.3-1.8 2.9-2.9 4.9-2.9 3.5 0 5.7 3.5 4.4 6.8-1.8 4.6-9.3 9.2-9.3 9.2z" />
        </svg>
    </button>
</div>
