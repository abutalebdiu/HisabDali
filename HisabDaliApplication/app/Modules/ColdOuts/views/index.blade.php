{{-- M61.03 Sacks go out: find the slip or the farmer, and what went out lately. Needs $q, $found (lots by farmer), $season, $outs. Added by hand (batch 37). --}}
@php use App\Support\Access\Access; use App\Support\Display; $may = Access::allows('agri.rice_mill.storage.record'); @endphp
<x-layouts.panel :title="__('cold_outs.title')">
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('cold_outs.title') }}</h1>
    @include('cold_lots::partials.nav', ['at' => 'outs'])
    <form method="GET" action="{{ route('panel.cold_outs.index') }}" class="card mb-4 max-w-2xl" role="search">
        <label for="cold_q" class="label">{{ __('cold_outs.search') }}</label>
        <div class="flex gap-2"><input id="cold_q" type="search" name="q" value="{{ $q }}" class="input text-lg" autocomplete="off"><button type="submit" class="btn-primary">{{ __('ui.search') }}</button></div>
    </form>
    @if ($q !== '')
        @if ($found->isEmpty())<p class="card mb-4 max-w-2xl text-gray-600">{{ __('cold_outs.not_found') }}</p>@endif
        @foreach ($found as $party => $lots)
            <section class="card mb-3 max-w-2xl">
                <div class="flex flex-wrap items-center justify-between gap-2"><h2 class="text-lg font-semibold">{{ $lots->first()->party?->name }}</h2>@if ($may)<a href="{{ route('panel.cold_outs.create', ['party' => $party, 'lot' => $lots->first()]) }}" class="btn-primary">{{ __('cold_outs.let_go') }}</a>@endif</div>
                <ul class="mt-2 divide-y divide-gray-100 text-sm">@foreach ($lots as $lot)<li class="flex justify-between gap-3 py-2"><a href="{{ route('panel.cold_lots.show', $lot) }}" class="underline decoration-gray-300">{{ __('cold_lots.slip_n', ['n' => Display::number($lot->slip_no)]) }}, {{ $lot->season->name }}</a><span class="shrink-0">{{ $lot->goodsLabel() }}: {{ __('cold_lots.left_n', ['n' => Display::number($lot->left)]) }}</span></li>@endforeach</ul>
            </section>
        @endforeach
    @endif
    <h2 class="mb-2 mt-6 text-lg font-semibold">{{ __('cold_outs.lately') }}</h2>
    @if ($outs->isEmpty())<p class="card text-gray-600">{{ __('cold_outs.none') }}</p>@else
        <ul class="card divide-y divide-gray-100 !py-1">
            @foreach ($outs as $out)<li><a href="{{ route('panel.cold_outs.show', $out) }}" class="flex items-start justify-between gap-3 py-2.5"><span class="min-w-0"><span class="font-medium">{{ $out->party?->name }}</span><span class="block text-sm text-gray-600">{{ __('cold_outs.no', ['n' => Display::number($out->out_no)]) }} · {{ Display::date($out->out_on) }} · {{ $out->taken_by ?: __('cold_outs.self') }}</span></span><span @class(['shrink-0 font-semibold', 'text-gray-500 line-through' => ! $out->stands()])>{{ __('cold_lots.n_sacks', ['n' => Display::number((int) $out->sacks_sum)]) }}</span></a></li>@endforeach
        </ul>
        <div class="mt-4">{{ $outs->links() }}</div>
    @endif
</x-layouts.panel>
