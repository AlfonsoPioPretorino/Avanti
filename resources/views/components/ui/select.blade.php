{{--
    Select with the same API as x-ui.input. Options via :options="[value => label]" or the default slot.
    Usage: <x-ui.select name="service" :label="__('...')" :options="$services" :selected="old('service')" />
--}}
@props([
    'name' => null,
    'label' => null,
    'hint' => null,
    'id' => null,
    'required' => false,
    'options' => [],
    'selected' => null,
    'placeholder' => null,
])

@php
    $name ??= $attributes->wire('model')->value() ?: null;
    $id ??= $name ? 'field-'.\Illuminate\Support\Str::slug(str_replace(['[', ']', '.'], '-', $name)) : 'field-'.\Illuminate\Support\Str::random(8);
    $errorKey = $name ? rtrim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.') : null;
    $error = $errorKey ? ($errors ?? new \Illuminate\Support\ViewErrorBag)->first($errorKey) : null;
    $describedBy = collect([$hint ? $id.'-hint' : null, $error ? $id.'-error' : null])->filter()->implode(' ');
@endphp

<div class="flex flex-col gap-1.5">
    @if ($label)
        <label for="{{ $id }}" class="text-sm font-medium text-ink">
            {{ $label }}
            @if ($required)
                <span class="text-brand-700" aria-hidden="true">*</span>
                <span class="sr-only">({{ __('ui.required') }})</span>
            @endif
        </label>
    @endif

    <select id="{{ $id }}"
            @if ($name) name="{{ $name }}" @endif
            @if ($required) required @endif
            @if ($error) aria-invalid="true" @endif
            @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
            {{ $attributes->class([
                'block w-full rounded-xl border bg-white px-3.5 py-2.5 text-base text-ink shadow-sm sm:text-sm',
                'focus:border-brand-700 focus:ring-2 focus:ring-brand-700/30 focus:outline-none',
                'disabled:cursor-not-allowed disabled:bg-stone-100 disabled:text-stone-500',
                'border-red-600' => $error,
                'border-stone-300' => ! $error,
            ]) }}>
        @if ($placeholder !== null)
            <option value="">{{ $placeholder === true ? __('ui.select_placeholder') : $placeholder }}</option>
        @endif
        @foreach ($options as $value => $optionLabel)
            <option value="{{ $value }}" @selected((string) $value === (string) $selected)>{{ $optionLabel }}</option>
        @endforeach
        {{ $slot }}
    </select>

    @if ($hint)
        <p id="{{ $id }}-hint" class="text-sm text-stone-600">{{ $hint }}</p>
    @endif

    @if ($error)
        <p id="{{ $id }}-error" class="text-sm font-medium text-red-700">{{ $error }}</p>
    @endif
</div>
