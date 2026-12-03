<div class="mx-auto max-w-3xl">
    <h1 class="text-2xl font-bold text-ink">{{ $shop->name }}</h1>
    <p class="mt-2 text-stone-600">
        {{ __('shop.dashboard.welcome', ['name' => auth()->user()?->first_name]) }}
    </p>
</div>
