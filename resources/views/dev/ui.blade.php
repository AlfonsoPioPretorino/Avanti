{{-- Local-only components showcase (route dev.ui, /_ui). Rendered inside the shop layout so both layouts get eyeballed. --}}
<x-layouts.shop :title="__('ui.showcase.title')" :shop-name="__('ui.showcase.shop_name')">
    <x-slot:header>
        <h1 class="text-xl font-semibold">{{ __('ui.showcase.title') }}</h1>
        <p class="text-sm text-stone-600">{{ __('ui.showcase.intro') }}</p>
    </x-slot:header>

    <div class="grid max-w-4xl gap-6">
        <x-ui.card data-section="buttons">
            <x-slot:header>{{ __('ui.showcase.buttons') }}</x-slot:header>
            <div class="flex flex-wrap items-center gap-3">
                <x-ui.button>{{ __('ui.showcase.primary') }}</x-ui.button>
                <x-ui.button variant="secondary">{{ __('ui.showcase.secondary') }}</x-ui.button>
                <x-ui.button variant="ghost">{{ __('ui.showcase.ghost') }}</x-ui.button>
                <x-ui.button variant="danger">{{ __('ui.showcase.danger') }}</x-ui.button>
                <x-ui.button :href="route('home')" variant="secondary">{{ __('ui.showcase.link') }}</x-ui.button>
                <x-ui.button disabled>{{ __('ui.showcase.disabled') }}</x-ui.button>
                <x-ui.button :loading="true">{{ __('ui.loading') }}</x-ui.button>
                <x-ui.button size="sm">{{ __('ui.showcase.small') }}</x-ui.button>
                <x-ui.button size="lg">{{ __('ui.showcase.large') }}</x-ui.button>
            </div>
        </x-ui.card>

        <x-ui.card data-section="forms">
            <x-slot:header>{{ __('ui.showcase.forms') }}</x-slot:header>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.input name="name" :label="__('ui.showcase.name')" :hint="__('ui.showcase.name_hint')" required />
                <x-ui.input name="email" type="email" :label="__('ui.showcase.email')" value="mario@" />
                <x-ui.select name="service" :label="__('ui.showcase.service')" :placeholder="true"
                             :options="['cut' => __('ui.showcase.service_cut'), 'beard' => __('ui.showcase.service_beard')]" required />
            </div>
        </x-ui.card>

        <x-ui.card data-section="badges">
            <x-slot:header>{{ __('ui.showcase.badges') }}</x-slot:header>
            <div class="flex flex-wrap gap-2">
                @foreach (['pending', 'confirmed', 'completed', 'cancelled', 'no_show'] as $status)
                    <x-ui.badge :status="$status" />
                @endforeach
            </div>
        </x-ui.card>

        <x-ui.card data-section="modal-toasts">
            <x-slot:header>{{ __('ui.showcase.modal') }} · {{ __('ui.showcase.toasts') }}</x-slot:header>
            <div class="flex flex-wrap gap-3">
                <x-ui.button variant="secondary" x-on:click="$dispatch('open-modal', 'demo')">{{ __('ui.showcase.open_modal') }}</x-ui.button>
                <x-ui.button variant="secondary"
                             x-on:click="$dispatch('toast', { type: 'success', message: {{ Js::from(__('ui.showcase.toast_success_message')) }} })">
                    {{ __('ui.showcase.toast_success') }}
                </x-ui.button>
                <x-ui.button variant="secondary"
                             x-on:click="$dispatch('toast', { type: 'error', message: {{ Js::from(__('ui.showcase.toast_error_message')) }} })">
                    {{ __('ui.showcase.toast_error') }}
                </x-ui.button>
            </div>
            <x-slot:footer>
                <p class="text-sm text-stone-600">{{ __('ui.showcase.card_title') }} · {{ __('ui.showcase.card_body') }}</p>
            </x-slot:footer>
        </x-ui.card>
    </div>

    <x-ui.modal name="demo" :title="__('ui.showcase.modal_title')">
        <p>{{ __('ui.showcase.modal_body') }}</p>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', 'demo')">{{ __('ui.close') }}</x-ui.button>
            <x-ui.button variant="danger" x-on:click="$dispatch('close-modal', 'demo')">{{ __('ui.showcase.confirm') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</x-layouts.shop>
