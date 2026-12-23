{{-- M45.01 One bar with its percent. Needs $label, $percent (null = nothing to show), $empty (words then), $tone (emerald, sky, amber). Added by hand (batch 28). --}}
@php $tones = ['emerald' => 'bg-emerald-600', 'sky' => 'bg-sky-600', 'amber' => 'bg-amber-500', 'gray' => 'bg-gray-500']; @endphp
<div class="text-sm">
    <div class="flex items-baseline justify-between gap-3"><span class="text-gray-700">{{ $label }}</span>@if ($percent === null)<span class="text-xs text-gray-600">{{ $empty }}</span>@else<span class="font-semibold tabular-nums">{{ \App\Support\Display::number($percent) }}%</span>@endif</div>
    @if ($percent !== null)<div class="mt-1 h-2 overflow-hidden rounded-full bg-gray-100" aria-hidden="true"><div class="h-2 rounded-full {{ $tones[$tone] }}" style="width: {{ min(100, $percent) }}%"></div></div>@endif
</div>
