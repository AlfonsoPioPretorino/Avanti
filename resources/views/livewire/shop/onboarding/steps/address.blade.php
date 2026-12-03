<div class="grid gap-5">
    <p class="text-sm text-stone-600">{{ __('onboarding.address.intro') }}</p>
    <x-ui.input wire:model="address_line" :label="__('onboarding.fields.address_line')" maxlength="255" autocomplete="street-address" required />
    <div class="grid gap-5 sm:grid-cols-3">
        <x-ui.input wire:model="postal_code" :label="__('onboarding.fields.postal_code')" inputmode="numeric" maxlength="5" autocomplete="postal-code" required />
        <x-ui.input wire:model="city" :label="__('onboarding.fields.city')" maxlength="120" autocomplete="address-level2" required />
        <x-ui.input wire:model="province" :label="__('onboarding.fields.province')" maxlength="2" class="uppercase" :hint="__('onboarding.fields.province_hint')" required />
    </div>
    <div class="grid gap-5 sm:grid-cols-2">
        <x-ui.input wire:model="phone" type="tel" :label="__('onboarding.fields.phone')" maxlength="30" autocomplete="tel" />
        <x-ui.input wire:model="email" type="email" :label="__('onboarding.fields.email')" maxlength="255" autocomplete="email" />
    </div>
    <x-ui.input wire:model="website" type="url" :label="__('onboarding.fields.website')" maxlength="255" placeholder="www.esempio.it" />
</div>
