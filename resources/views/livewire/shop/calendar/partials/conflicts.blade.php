{{-- Availability warnings + explicit override (needs $conflicts, $conflictOverlap, $conflictOverridable, $canDoubleBook). --}}
@if ($conflicts !== [])
    <div class="rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900" role="alert">
        <p class="font-semibold">{{ __('calendar.conflicts.intro') }}</p>
        <ul class="mt-1 list-disc pl-5">
            @foreach ($conflicts as $label)
                <li>{{ $label }}</li>
            @endforeach
        </ul>
        @if (! $conflictOverridable)
            <p class="mt-2 font-medium text-red-700">{{ __('calendar.conflicts.not_overridable') }}</p>
        @else
        <label class="mt-3 flex items-start gap-2 font-medium">
            <input type="checkbox" wire:model="confirmOverride" class="mt-0.5 size-4 rounded border-stone-500 text-brand-700">
            <span>{{ __('calendar.conflicts.override') }}</span>
        </label>
        @endif
        @if ($conflictOverridable && $conflictOverlap)
            @if ($canDoubleBook)
                <label class="mt-2 flex items-start gap-2 font-medium">
                    <input type="checkbox" wire:model="confirmDoubleBook" class="mt-0.5 size-4 rounded border-stone-500 text-brand-700">
                    <span>{{ __('calendar.conflicts.double_book') }}</span>
                </label>
            @else
                <p class="mt-2 font-medium text-red-700">{{ __('calendar.conflicts.overlap_forbidden') }}</p>
            @endif
        @endif
    </div>
@endif
