{{-- M30.02 Purchases and sales of animals, fish and what they give (/panel/livestock_books/trades). Needs $trades, $sums, $kind, $period, $of, $ofKey, $mayTrade. Added by hand (batch 25). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\LivestockBooks\Models\LivestockTrade;
    $url = route('panel.livestock_books.trades.index', array_filter(['of' => $ofKey])); $keep = array_filter(['kind' => $kind]);
    $chip = fn (?string $k) => route('panel.livestock_books.trades.index', array_filter(['of' => $ofKey, 'kind' => $k]) + ($period?->query() ?? []));
    $who = fn (LivestockTrade $t) => $t->batch ? $t->batch->unit->asset->name.': '.$t->batch->operation->title : ($t->unitRow?->label() ?? __('livestock_books.together'));
@endphp
<x-layouts.panel :title="__('livestock_books.trades_title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('livestock_books.trades_title') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ $of ? ($of[1] ? $of[0]->asset->name.': '.$of[1]->operation->title : $of[0]->label()) : __('livestock_books.trades_intro') }}</p>
    @include('livestock_books::partials.nav', ['at' => 'trades'])
    @if ($mayTrade)
        <div class="mb-4 grid grid-cols-2 gap-2 sm:flex">@foreach (LivestockTrade::KINDS as $k)<a href="{{ route('panel.livestock_books.trades.create', array_filter(['kind' => $k, 'of' => $ofKey])) }}" @class(['justify-center', 'btn-primary' => in_array($k, ['buy', 'sale'], true), 'btn-secondary' => ! in_array($k, ['buy', 'sale'], true)])>{{ __('livestock_books.new.'.$k) }}</a>@endforeach</div>
    @endif
    @include('livestock_books::partials.period', ['url' => $url, 'keep' => $keep])
    <nav class="mb-3 flex flex-wrap gap-2 text-sm" aria-label="{{ __('livestock_books.columns.kind') }}">
        @foreach ([null, ...LivestockTrade::KINDS] as $k)<a href="{{ $chip($k) }}" @if ($k === $kind) aria-current="true" @endif @class(['rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $k === $kind, 'border-gray-200 bg-white text-gray-600' => $k !== $kind])>{{ $k === null ? __('livestock_books.all_kinds') : __('livestock_books.trades.'.$k) }}@if ($k !== null && (int) ($sums[$k]->paisa ?? 0) > 0) {{ Money::show((int) $sums[$k]->paisa) }}@endif</a>@endforeach
    </nav>
    @if ($trades->isEmpty())<p class="card text-gray-600">{{ __('livestock_books.no_trades') }}</p>
    @else
        <ul class="card divide-y divide-gray-100 !py-1 text-sm">@foreach ($trades as $trade)@include('livestock_books::partials.trade_row', ['who' => $who($trade)])@endforeach</ul>
        <div class="mt-3">{{ $trades->links() }}</div>
    @endif
</x-layouts.panel>
