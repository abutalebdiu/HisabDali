{{-- M61.02, M61.03 One farmer: what he has here, what went out, rent and money paid ahead, and what a lender gave on the sacks. Needs $person, $lots, $seasons, $rents, $outs, $left, $mayRent, $business. Added by hand (batch 37). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; $free = (int) collect($rents)->max('free'); $owed = (int) collect($rents)->sum('owed'); @endphp
<x-layouts.panel :title="$person->name">
    <a href="{{ route('panel.cold_lots.index', ['by' => 'farmer']) }}" class="btn-link !px-0">← {{ __('cold_lots.by.farmer') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ $person->name }}</h1>
    <section class="card mb-4"><p class="text-lg font-semibold">{{ __('cold_lots.left_n', ['n' => Display::number($left)]) }}</p>
        @if ($mayRent)<p class="text-sm">{{ $owed > 0 ? __('cold_lots.owes', ['n' => Money::show($owed)]) : __('cold_lots.owes_none') }}@if ($free > 0) · {{ __('cold_lots.ahead', ['n' => Money::show($free)]) }}@endif</p>@endif</section>
    <div class="mb-4 grid grid-cols-2 gap-2 sm:flex sm:flex-wrap">
        @if ($left > 0)@allowed('agri.rice_mill.storage.record')<a href="{{ route('panel.cold_outs.create', ['party' => $person]) }}" class="btn-primary !py-3">{{ __('cold_lots.nav.outs') }}</a>@endallowed @endif
        @allowed('agri.rice_mill.storage.record')<a href="{{ route('panel.cold_lots.create', ['party' => $person]) }}" class="btn-secondary !py-3">{{ __('cold_lots.new') }}</a>@endallowed
        @allowed('agri.rice_mill.rent.manage')<a href="{{ route('panel.cold_rents.advances', ['party' => $person]) }}" class="btn-secondary !py-3">{{ __('cold_rents.advance') }}</a>@endallowed
        @if ($owed > 0)@allowed('core.sales.collection.create')<a href="{{ route('panel.collections.create', ['party' => $person]) }}" class="btn-secondary !py-3">{{ __('cold_rents.collect') }}</a>@endallowed @endif
    </div>
    @foreach ($seasons as $season)
        @if (isset($rents[(string) $season->getKey()]))
            @php $r = $rents[(string) $season->getKey()]; @endphp
            <section class="card mb-4 text-sm"><h2 class="mb-2 text-base font-semibold">{{ __('cold_lots.rent_in', ['season' => $season->name]) }}</h2>
                <dl class="grid grid-cols-2 gap-2 sm:grid-cols-5">@foreach (['all_paisa', 'billed', 'open_paisa', 'paid', 'owed'] as $k)<div><dt class="text-gray-600">{{ __('cold_rents.columns.'.$k) }}</dt><dd class="font-semibold">{{ Money::show($r[$k]) }}</dd></div>@endforeach</dl>
                @if ($r['no_rate'] > 0)<p class="mt-2 text-amber-900">{{ __('cold_rents.no_rate', ['n' => Display::number($r['no_rate'])]) }}</p>@endif</section>
        @endif
    @endforeach
    @includeIf('sack_advances::partials.farmer', ['business' => $business, 'party' => $person])
    <h2 class="mb-2 text-lg font-semibold">{{ __('cold_lots.lots') }}</h2>
    @if ($lots->isEmpty())<p class="card mb-4 text-gray-600">{{ __('cold_lots.none_of') }}</p>@else
        <ul class="card mb-4 divide-y divide-gray-100 !py-1">@foreach ($lots as $lot)<li><a href="{{ route('panel.cold_lots.show', $lot) }}" class="flex items-start justify-between gap-3 py-2.5"><span class="min-w-0"><span class="font-medium">{{ __('cold_lots.slip_n', ['n' => Display::number($lot->slip_no)]) }}</span><span class="block text-sm text-gray-600">{{ $lot->goodsLabel() }} · {{ $lot->season->name }} · {{ Display::date($lot->in_on) }}</span>@if ($lot->left > 0)<span class="block text-sm text-gray-600">{{ \App\Modules\ColdLots\Support\ColdLots::where($lot) }}</span>@endif</span><span class="shrink-0 text-right"><span class="font-semibold">{{ __('cold_lots.left_n', ['n' => Display::number($lot->left)]) }}</span><span class="block text-xs text-gray-600">{{ __('cold_lots.came_n', ['n' => Display::number($lot->sacks)]) }}</span></span></a></li>@endforeach</ul>
    @endif
    @if ($outs->isNotEmpty())
        <h2 class="mb-2 text-lg font-semibold">{{ __('cold_lots.taken') }}</h2>
        <ul class="card divide-y divide-gray-100 !py-1 text-sm">@foreach ($outs as $o)<li class="flex justify-between gap-3 py-2"><a href="{{ route('panel.cold_outs.show', $o) }}" class="underline decoration-gray-300">{{ __('cold_lots.went', ['no' => Display::number($o->out_no), 'who' => $o->taken_by ?: __('cold_outs.self')]) }}</a><span class="shrink-0">{{ __('cold_lots.n_sacks', ['n' => Display::number((int) $o->sacks_sum)]) }}, {{ Display::date($o->out_on) }}</span></li>@endforeach</ul>
    @endif
</x-layouts.panel>
