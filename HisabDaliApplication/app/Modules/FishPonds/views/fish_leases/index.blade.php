{{-- M85.01 The leases of the ponds and what is still to be paid. Added by hand (batch 47). Needs $running, $ended, $dues (by lease), $without. --}}
@php
    use App\Modules\FishPonds\Controllers\FishLeaseController; use App\Modules\FishPonds\Support\Leases; use App\Modules\Ledger\Support\Money; use App\Support\Display; use Carbon\CarbonImmutable;
    $w = fn (string $k, array $v = []) => __('fish_leases.'.$k, $v);
@endphp
<x-layouts.panel :title="$w('title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1><p class="mt-1 max-w-2xl text-sm text-gray-600">{{ $w('help') }}</p></div>
        @allowed('agri.fishery.lease.manage')<a href="{{ route('panel.fish_leases.create') }}" class="btn-primary">+ {{ $w('new') }}</a>@endallowed
    </div>
    @include('fish_ponds::partials.nav', ['at' => 'leases'])
    @if ($without->isNotEmpty())<p class="mb-4 max-w-3xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $w('without') }} @foreach ($without as $u)<a href="{{ route('panel.fish_leases.create', ['ponds' => [$u->getKey()]]) }}" class="underline">{{ $u->asset->name }}</a>@if (! $loop->last), @endif @endforeach</p>@endif

    @if ($running->isEmpty())<p class="card max-w-2xl text-gray-600">{{ $w('none') }}</p>
    @else
        <ul class="grid gap-3 lg:grid-cols-2">
            @foreach ($running as $l)
                @php $open = $dues[(string) $l->getKey()]->where('left', '>', 0); $late = $open->where('late', true)->sum('left'); $next = $open->firstWhere('late', false); $state = Leases::state($l); @endphp
                <li><a href="{{ route('panel.fish_leases.show', $l) }}" class="card block">
                    <span class="flex items-start justify-between gap-2"><strong class="text-emerald-800">{{ $l->pondNames() }}</strong><span @class(['shrink-0 rounded-full px-2 py-0.5 text-xs', 'bg-gray-100 text-gray-700' => $state === 'running', 'bg-amber-100 text-amber-900' => $state !== 'running'])>{{ $w('states.'.$state) }}</span></span>
                    <span class="block text-sm text-gray-600">{{ $l->party->name }} · {{ $l->to_on ? $w('from_to', ['from' => Display::date($l->from_on), 'to' => Display::date($l->to_on)]) : $w('from_open', ['from' => Display::date($l->from_on)]) }}</span>
                    <span class="mt-1 block font-semibold">{{ Money::show($l->amount_paisa) }} <span class="text-sm font-normal text-gray-600">· {{ FishLeaseController::every($l) }}</span></span>
                    @if ($late > 0)<span class="block text-sm text-red-700">{{ $w('show.late') }}: {{ Money::show($late) }}</span>@endif
                    @if ($next)<span class="block text-sm text-gray-700">{{ $w('show.for', ['day' => Display::date(CarbonImmutable::parse($next['on']))]) }}: {{ Money::show($next['left']) }}</span>@endif
                </a></li>
            @endforeach
        </ul>
    @endif
    @if ($ended->isNotEmpty())
        <h2 class="mb-2 mt-6 font-semibold">{{ $w('ended') }}</h2>
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0 text-sm">@foreach ($ended as $l)@php $left = $dues[(string) $l->getKey()]->sum('left'); @endphp<li><a href="{{ route('panel.fish_leases.show', $l) }}" class="block px-4 py-3"><strong class="block text-emerald-800">{{ $l->pondNames() }}</strong><span class="text-gray-600">{{ $l->party->name }} · {{ $w('states.'.$l->state) }} · {{ $w('show.ended_on', ['day' => Display::date($l->ended_on)]) }}@if ($left > 0) · <span class="text-red-700">{{ $w('show.left') }}: {{ Money::show($left) }}</span>@endif</span></a></li>@endforeach</ul>
    @endif
</x-layouts.panel>
