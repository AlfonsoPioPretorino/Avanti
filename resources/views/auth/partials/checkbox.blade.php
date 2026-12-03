{{-- Checkbox with label and error. Params: $name, $label (HTML-safe string), $checked (bool), $required (bool). --}}
@php
    $id = 'field-'.\Illuminate\Support\Str::slug($name);
    $error = $errors->first($name);
@endphp

<div class="flex flex-col gap-1">
    <div class="flex items-start gap-3">
        <input type="checkbox" id="{{ $id }}" name="{{ $name }}" value="1"
               @checked($checked ?? false)
               @if ($required ?? false) required @endif
               @if ($error) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
               class="mt-0.5 size-5 shrink-0 rounded border-stone-500 text-accent focus:ring-2 focus:ring-brand-700/30">
        <label for="{{ $id }}" class="text-sm text-ink">{{ $label }}</label>
    </div>
    @if ($error)
        <p id="{{ $id }}-error" class="text-sm font-medium text-red-700">{{ $error }}</p>
    @endif
</div>
