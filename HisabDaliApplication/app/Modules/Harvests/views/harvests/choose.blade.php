{{-- M08.01 Record a harvest, step 1: pick the crop cycle (open cycles only, MSG-M41.01-05). Written by hand (batch 3). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('harvests.new')">
    <a href="{{ route('panel.harvests.index') }}" class="btn-link !px-0">← {{ __('harvests.title') }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-1 mb-1">{{ __('harvests.choose_cycle') }}</h1>
    <p class="text-sm text-gray-600 mb-4">{{ __('harvests.choose_cycle_help') }}</p>

    @if ($cycles->isEmpty())
        <p class="card text-gray-600">{{ __('harvests.no_open_cycles') }}</p>
    @else
        <ul class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            @foreach ($cycles as $cycle)
                <li>
                    <a href="{{ route('panel.harvests.create', ['cycle' => $cycle->id]) }}" class="card !p-4 block hover:border-emerald-300">
                        <span class="font-medium block">{{ $cycle->title }}</span>
                        <span class="text-xs text-gray-500 block">{{ $cycle->code }}@if ($cycle->asset) · {{ $cycle->asset->name }}@endif · {{ Display::date($cycle->starts_on) }}</span>
                        <span class="mt-1 inline-block rounded-full bg-lime-50 text-lime-800 px-2 py-0.5 text-xs">{{ $cycle->variety?->name_bn ?? $cycle->crop?->name_bn }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.panel>
