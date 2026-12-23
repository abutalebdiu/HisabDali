{{-- M42.05 Cosmetics used (/panel/salon_supplies): first what waits, one card a bill. Needs $uses, $show (ask, short, all), $counts, $mode, $any (is anything usual written). Added by hand (batch 26). --}}
@php use App\Support\Access\Access; use App\Support\Display; $may = Access::allows('service.salon.supply.create'); @endphp
<x-layouts.panel :title="__('salon_supplies.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3"><div class="min-w-0"><h1 class="text-xl font-semibold sm:text-2xl">{{ __('salon_supplies.title') }}</h1><p class="mt-1 max-w-2xl text-sm text-gray-600">{{ __('salon_supplies.intro') }}</p></div>
        @if ($may)<a href="{{ route('panel.salon_supplies.create') }}" class="btn-secondary">+ {{ __('salon_supplies.new') }}</a>@endif</div>
    @include('salon_supplies::partials.nav', ['at' => 'uses'])
    @if (! $any)<p class="card mb-3 text-sm">{{ __('salon_supplies.no_recipes') }} @allowed('service.salon.service.manage')<a href="{{ route('panel.salon_supplies.services') }}" class="btn-link">{{ __('salon_supplies.nav.services') }}</a>@endallowed</p>
    @elseif ($mode === 'off')<p class="card mb-3 text-sm">{{ __('salon_supplies.mode_off') }}</p>@endif
    <nav class="mb-3 flex flex-wrap gap-2 text-sm">
        @foreach (['ask', 'short', 'all'] as $key)<a href="{{ route('panel.salon_supplies.index', ['show' => $key]) }}" @if ($show === $key) aria-current="page" @endif @class(['rounded-lg px-3 py-1.5', 'bg-emerald-700 text-white' => $show === $key, 'bg-gray-100 text-gray-700' => $show !== $key])>{{ __('salon_supplies.show.'.$key) }}@if (($counts[$key] ?? 0) > 0) ({{ Display::number($counts[$key]) }})@endif</a>@endforeach
    </nav>
    @error('form')<p class="card error mb-3" role="alert">{{ $message }}</p>@enderror
    @if ($uses->isEmpty())<p class="card text-gray-600">{{ __('salon_supplies.none.'.$show) }}</p>@endif
    <ul class="grid gap-3 lg:grid-cols-2">
        @foreach ($uses as $use)
            <li class="card !p-4"><p class="mb-2 flex flex-wrap items-baseline justify-between gap-2 text-sm"><a href="{{ route('panel.salon_supplies.show', $use) }}" class="font-semibold text-emerald-800 hover:underline">{{ $use->bill ? __('salon_supplies.bill', ['number' => Display::digits((string) $use->bill->voucher?->number)]) : ($use->note ?: __('salon_supplies.by_hand')) }}</a><span class="text-xs text-gray-600">{{ Display::date($use->day) }}@if ($use->bill?->party) · {{ $use->bill->party->name }}@endif · {{ __('salon_supplies.states.'.$use->state) }}</span></p>
                @if ($may && $use->isOpen())@include('salon_supplies::partials.ask', ['from' => null])@else @include('salon_supplies::partials.lines') @endif</li>
        @endforeach
    </ul>
    <div class="mt-4">{{ $uses->links() }}</div>
</x-layouts.panel>
