{{-- Horizontal CSS bars: label, bar (decorative) and the count as text. $bars = list<{label, count}>, $max = longest bar. --}}
<ul class="flex flex-col gap-1.5">
    @foreach ($bars as $bar)
        <li class="flex items-center gap-3 text-sm" data-test="{{ $test }}-bar" wire:key="{{ $test }}-{{ $loop->index }}">
            <span class="w-12 shrink-0 text-stone-600 tabular-nums">{{ $bar['label'] }}</span>
            <span class="h-3 flex-1 rounded-full bg-stone-100" aria-hidden="true">
                <span @class(['block h-3 rounded-full', 'bg-brand-700' => $bar['count'] === $max, 'bg-brand-500' => $bar['count'] !== $max])
                      style="width: {{ round($bar['count'] / $max * 100, 1) }}%"></span>
            </span>
            <span class="w-10 shrink-0 text-right font-medium text-ink tabular-nums">{{ $bar['count'] }}</span>
        </li>
    @endforeach
</ul>
