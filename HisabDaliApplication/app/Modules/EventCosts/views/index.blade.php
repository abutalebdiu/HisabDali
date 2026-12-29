{{-- M68.04 All events with their costs (/panel/event_costs?when=now|over|all). Needs $events, $when, $tabs, $own (only his own entries), $sums, $agreed, $record. Added by hand (batch 40). --}}
@php use App\Modules\EventCosts\Support\Costs; use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('event_costs.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('event_costs.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __($own ? 'event_costs.intro_own' : 'event_costs.intro') }}</p></div>
        <div class="flex flex-wrap gap-2">@if ($record)<a href="{{ route('panel.event_costs.create') }}" class="btn-primary">+ {{ __('event_costs.new') }}</a>@endif @if (! $own)<a href="{{ route('panel.event_teams.index') }}" class="btn-secondary">{{ __('event_teams.title') }}</a><a href="{{ route('panel.event_costs.report') }}" class="btn-secondary">{{ __('event_costs.report.title') }}</a>@endif</div>
    </div>
    <nav class="mb-3 flex flex-wrap gap-2 text-sm" aria-label="{{ __('event_costs.title') }}">@foreach ($tabs as $one)<a href="{{ route('panel.event_costs.index', ['when' => $one]) }}" @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $when === $one, 'border-gray-200 bg-white text-gray-600' => $when !== $one]) @if ($when === $one) aria-current="page" @endif>{{ __('event_costs.when.'.$one) }}</a>@endforeach</nav>
    @if ($events->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('event_costs.no_events') }}</p>
    @else
        <ul class="grid max-w-3xl gap-3">
            @foreach ($events as $b) @php $s = $sums[(string) $b->operation_id]; @endphp
                <li><a href="{{ route('panel.event_costs.event', $b) }}" class="card block hover:border-emerald-300">
                    <span class="flex items-start justify-between gap-3 font-semibold"><span class="min-w-0 break-words">{{ $b->title }}</span><span class="shrink-0 tabular-nums">{{ Money::signed($s['cost']) }}</span></span>
                    <span class="block text-sm text-gray-600">{{ Display::date($b->event_on) }} · {{ $b->whereLabel() }} · {{ $b->stateLabel() }}</span>
                    @if ($s['cost'] !== 0)<span class="mt-1 block text-sm text-gray-600">@foreach (array_keys(Costs::KINDS) as $k)@if ($s[$k] !== 0)<span class="mr-3 inline-block">{{ __('event_costs.kinds.'.$k) }} {{ Money::signed($s[$k]) }}</span>@endif @endforeach</span>@endif
                    @if (($agreed[(string) $b->operation_id] ?? 0) > 0)<span class="block text-sm text-amber-900">{{ __('event_costs.agreed') }} {{ Money::show($agreed[(string) $b->operation_id]) }}</span>@endif
                </a></li>
            @endforeach
        </ul>
        <div class="mt-3 max-w-3xl">{{ $events->links() }}</div>
    @endif
</x-layouts.panel>
