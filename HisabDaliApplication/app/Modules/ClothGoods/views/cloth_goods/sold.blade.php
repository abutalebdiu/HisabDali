{{-- M62.01 What was sold by good, size, colour and design, what may have to be bought again and what stands long. Only figures of the shop. Needs $period, $names, $goodId, $sold, $again, $slow, $slowDays, $formats. Written by hand (batch 37). --}}
@php
    use App\Modules\ClothGoods\Support\ClothSold; use App\Modules\Ledger\Support\Money; use App\Modules\Stock\Support\StockQty; use App\Support\Display; use Carbon\CarbonImmutable;
    $keep = array_filter(['good' => $goodId]); $days = ['period' => $period->preset] + ($period->preset === 'custom' ? ['from' => $period->from->toDateString(), 'to' => $period->to->toDateString()] : []);
@endphp
<x-layouts.panel :title="__('cloth_goods.sold.title')">
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('cloth_goods.sold.title') }}</h1>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ __('cloth_goods.sold.help') }}</p>
    @include('cloth_goods::partials.nav', ['at' => 'sold'])
    <form method="GET" action="{{ route('panel.cloth_goods.sold') }}" class="mb-3 flex flex-wrap gap-2 print:hidden">
        @foreach ($days as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
        <select name="good" class="input sm:max-w-64" aria-label="{{ __('cloth_goods.singular') }}"><option value="">{{ __('cloth_goods.sold.all') }}</option>@foreach ($names as $id => $name)<option value="{{ $id }}" @selected($goodId === $id)>{{ $name }}</option>@endforeach</select>
        <button type="submit" class="btn-secondary">{{ __('cloth_goods.state.show') }}</button>
    </form>
    <div class="mb-3 space-y-2 text-sm print:hidden">
        <div class="flex flex-wrap gap-2">@foreach (['this_month', 'last_month', 'this_year', 'this_fy'] as $p)<a href="{{ route('panel.cloth_goods.sold', $keep + ['period' => $p]) }}" @class(['rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $period->preset === $p, 'border-gray-200 bg-white text-gray-600' => $period->preset !== $p])>{{ __('reports.presets.'.$p) }}</a>@endforeach</div>
        <details @if ($period->preset === 'custom' || $period->error) open @endif><summary class="cursor-pointer text-emerald-700">{{ __('reports.presets.custom') }}</summary>
            <form method="GET" action="{{ route('panel.cloth_goods.sold') }}" class="mt-2 grid max-w-xl grid-cols-2 items-end gap-3 sm:grid-cols-3"><input type="hidden" name="period" value="custom">@foreach ($keep as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
                <x-form.date name="from" :label="__('reports.from')" :value="$period->from->toDateString()" /><x-form.date name="to" :label="__('reports.to')" :value="$period->to->toDateString()" /><button type="submit" class="btn-secondary col-span-2 sm:col-span-1">{{ __('reports.presets.custom') }}</button></form></details>
        @if ($period->error)<p class="text-red-700" role="alert">{{ __('reports.period.errors.'.$period->error) }}</p>@endif
    </div>
    <p class="mb-3 text-sm text-gray-600">{{ $period->label() }}</p>
    @php $goods = ClothSold::by($sold['rows'], 'good'); @endphp
    @if ($goods === [])
        <p class="card mb-4 text-gray-600">{{ __('cloth_goods.sold.none') }}</p>
    @else
        @include('livestock_books::partials.formats', ['url' => fn (string $f) => route('panel.cloth_goods.sold', $keep + $days + ['export' => $f])])
        <p class="card mb-4">{{ __('cloth_goods.sold.total') }}: <span class="font-semibold">{{ $sold['qty'] }} · {{ Money::show($sold['paisa']) }}</span></p>
        <div class="mb-4 grid gap-3 sm:grid-cols-2">
            @foreach (ClothSold::BY as $what)
                @php $lines = $what === 'good' ? $goods : ClothSold::by($sold['rows'], $what); @endphp
                @continue(($what === 'good' && $goodId !== null) || (count($lines) === 1 && $lines[0]['word'] === ''))
                <section class="card text-sm"><h2 class="mb-1 font-semibold">{{ __('cloth_goods.sold.by.'.$what) }}</h2>
                    <ul class="divide-y divide-gray-100">@foreach ($lines as $line)<li class="flex justify-between gap-3 py-1.5"><span>{{ $line['word'] === '' ? __('cloth_goods.no_'.$what) : ($what === 'size' ? Display::digits($line['word']) : $line['word']) }}</span><span class="text-right">{{ $line['qty'] }} · {{ Money::show($line['paisa']) }}</span></li>@endforeach</ul></section>
            @endforeach
        </div>
    @endif
    @if ($again->isNotEmpty())
        <section class="card mb-4 text-sm"><h2 class="font-semibold">{{ __('cloth_goods.sold.again') }}</h2><p class="text-gray-600">{{ __('cloth_goods.sold.again_help') }}</p>
            <ul class="mt-1 divide-y divide-gray-100">@foreach ($again as $r)<li class="flex justify-between gap-3 py-1.5"><a href="{{ route('panel.cloth_goods.show', $r['variant']->cloth_good_id) }}" class="underline decoration-gray-300">{{ $r['variant']->item->name }}</a><span class="text-right">{{ __('cloth_goods.sold.again_line', ['sold' => StockQty::text($r['variant']->item, $r['qty']), 'left' => StockQty::text($r['variant']->item, $r['left'])]) }}</span></li>@endforeach</ul></section>
    @endif
    <section class="card text-sm"><h2 class="font-semibold">{{ __('cloth_goods.sold.slow') }}</h2><p class="text-gray-600">{{ __('cloth_goods.sold.slow_help', ['n' => Display::number($slowDays)]) }}</p>
        @if ($slow->isEmpty())<p class="mt-1 text-gray-600">{{ __('cloth_goods.sold.slow_none') }}</p>@endif
        <ul class="mt-1 divide-y divide-gray-100">@foreach ($slow as $r)<li class="flex justify-between gap-3 py-1.5"><a href="{{ route('panel.cloth_goods.show', $r['variant']->cloth_good_id) }}" class="underline decoration-gray-300">{{ $r['variant']->item->name }}</a><span class="text-right">{{ StockQty::text($r['variant']->item, $r['left']) }}<span class="block text-xs text-gray-600">{{ $r['last'] === null ? __('cloth_goods.sold.never', ['n' => Display::number($r['days'])]) : __('cloth_goods.sold.last', ['day' => Display::date(CarbonImmutable::parse($r['last'])), 'n' => Display::number($r['days'])]) }}</span></span></li>@endforeach</ul></section>
</x-layouts.panel>
