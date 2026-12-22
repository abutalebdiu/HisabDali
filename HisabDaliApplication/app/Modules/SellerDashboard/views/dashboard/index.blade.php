{{--
    M15.07 The seller's dashboard (/panel/seller/dashboard). Needs $period, $by, $todo, $now, $was, $before, $series, $ended,
    $products, $money, $cod, $holds, $dues, $limit. Added by hand (batch 15).
--}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\Reports\Support\ReportPeriod; use App\Modules\SellerDashboard\Support\SellerFigures; use App\Support\Display;
    $links = [
        'new' => route('panel.seller_orders.index', ['status' => 'new']), 'to_pack' => route('panel.seller_orders.index', ['status' => 'to_pack']), 'to_hand' => route('panel.seller_orders.index', ['status' => 'to_hand']),
        'to_fetch' => route('panel.seller_orders.index', ['status' => 'to_hand']), 'late' => route('panel.seller_orders.index', ['status' => 'all']), 'unpaid' => route('panel.seller_orders.index', ['status' => 'unpaid']),
        'returns' => route('panel.order_returns.index'), 'changes' => route('panel.seller_orders.index', ['status' => 'to_pack']), 'complaints' => Route::has('panel.complaints.index') ? route('panel.complaints.index') : route('panel.seller_orders.index'),
    ];
    $waits = array_filter($todo);
    $peak = max(1, ...array_column($series, 'goods'));
    $day = fn (string $d) => Display::digits(\Carbon\CarbonImmutable::parse($d)->format('d-m'));
    $change = function (int $new, int $old) {
        return match (true) {
            $old === $new => __('seller_dashboard.same'),
            $old === 0 => null,
            default => __('seller_dashboard.'.($new > $old ? 'up' : 'down'), ['percent' => Display::number((int) round(abs($new - $old) * 100 / $old))]),
        };
    };
    $show = fn (string $key, int $value) => in_array($key, ['orders', 'sold'], true) ? Display::number($value) : Money::show($value);
@endphp
<x-layouts.panel :title="__('seller_dashboard.title')">
    <h1 class="text-xl font-semibold">{{ __('seller_dashboard.title') }}</h1>
    <p class="mt-1 mb-4 text-sm text-gray-600">{{ __('seller_dashboard.intro') }}</p>

    <section aria-labelledby="todo-title" class="mb-6">
        <h2 id="todo-title" class="mb-2 font-semibold">{{ __('seller_dashboard.todo_title') }}</h2>
        @if ($waits === [])
            <p class="card text-gray-600">{{ __('seller_dashboard.todo_none') }}</p>
        @else
            <ul class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                @foreach ($waits as $key => $count)
                    <li><a href="{{ $links[$key] }}" @class(['card block hover:border-emerald-300', '!border-amber-300 !bg-amber-50' => $key === 'late'])><span class="block text-2xl font-semibold">{{ Display::number($count) }}</span><span class="text-sm text-gray-600">{{ __('seller_dashboard.todo.'.$key) }}</span></a></li>
                @endforeach
            </ul>
        @endif
    </section>

    @include('shop_reviews::partials.dashboard', ['business' => $business])

    <form method="GET" class="card mb-4 flex flex-wrap items-end gap-3">
        <div><label for="period" class="label">{{ __('seller_dashboard.period') }}</label>
            <select id="period" name="period" class="input">@foreach (ReportPeriod::presets() as $preset)<option value="{{ $preset }}" @selected(($period->error === null ? $period->preset : 'custom') === $preset)>{{ __('reports.presets.'.$preset) }}</option>@endforeach</select></div>
        <x-form.date name="from" :label="__('seller_dashboard.from')" :value="$period->inputFrom ?? $period->from->toDateString()" />
        <x-form.date name="to" :label="__('seller_dashboard.to')" :value="$period->inputTo ?? $period->to->toDateString()" />
        <div><label for="by" class="label">{{ __('seller_dashboard.by.label') }}</label>
            <select id="by" name="by" class="input">@foreach (SellerFigures::BY as $option)<option value="{{ $option }}" @selected($by === $option)>{{ __('seller_dashboard.by.'.$option) }}</option>@endforeach</select></div>
        <button type="submit" class="btn-primary">{{ __('seller_dashboard.show') }}</button>
        <a href="{{ route('panel.seller_dashboard.csv', $period->query() + ['by' => $by]) }}" class="btn-secondary">{{ __('seller_dashboard.csv_link') }}</a>
        @if ($period->error)<p class="error w-full" role="alert">{{ __('reports.period.errors.'.$period->error) }}</p>@endif
    </form>
    <p class="mb-3 text-sm text-gray-600">{{ $period->label() }}</p>

    <dl class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach (['orders', 'sold', 'goods', 'average'] as $key)
            <div class="card"><dt class="text-sm text-gray-600">{{ __('seller_dashboard.cards.'.$key) }}</dt><dd class="mt-1 text-xl font-semibold">{{ $show($key, $now[$key]) }}@if ($text = $change($now[$key], $was[$key])) <span class="text-xs font-normal text-gray-500">{{ $text }}</span>@endif</dd>
                <dd class="mt-1 text-xs text-gray-500">{{ __('seller_dashboard.before', ['from' => Display::date($before[0]), 'to' => Display::date($before[1]), 'value' => $show($key, $was[$key])]) }}</dd></div>
        @endforeach
    </dl>

    <section class="card mb-4" aria-labelledby="chart-title">
        <h2 id="chart-title" class="font-semibold">{{ __('seller_dashboard.chart') }} · {{ __('seller_dashboard.by.'.$by) }}</h2>
        @if ($now['goods'] < 1 && $now['orders'] < 1)
            <p class="mt-2 text-sm text-gray-600">{{ __('seller_dashboard.chart_none') }}</p>
        @else
            <div class="mt-3 overflow-x-auto">
                <ol class="flex h-48 min-w-full items-end gap-1" style="width: {{ count($series) * 2.25 }}rem">
                    @foreach ($series as $row)
                        @php $label = ($row['from'] === $row['to'] ? $day($row['from']) : $day($row['from']).' – '.$day($row['to'])).': '.Money::show($row['goods']).', '.__('seller_dashboard.chart_line', ['orders' => Display::number($row['orders']), 'sold' => Display::number($row['sold'])]); @endphp
                        <li class="flex h-full min-w-8 flex-1 flex-col items-center justify-end gap-1" title="{{ $label }}"><span class="sr-only">{{ $label }}</span>
                            <span aria-hidden="true" @class(['w-full rounded-t', 'bg-emerald-500' => $row['goods'] > 0, 'bg-gray-200' => $row['goods'] === 0]) style="height: {{ $row['goods'] > 0 ? max(3, (int) round($row['goods'] * 85 / $peak)) : 1 }}%"></span>
                            <span aria-hidden="true" class="whitespace-nowrap text-[10px] text-gray-500">{{ $day($row['from']) }}</span></li>
                    @endforeach
                </ol>
            </div>
        @endif
    </section>

    <div class="grid gap-4 lg:grid-cols-2">
        @if ($money)
            <section class="card" aria-labelledby="earning-title">
                <h2 id="earning-title" class="font-semibold">{{ __('seller_dashboard.earning') }}</h2>
                <dl class="mt-2 divide-y divide-gray-100 text-sm">
                    @foreach (['goods' => '', 'delivery' => '+ ', 'returned' => '− ', 'commission' => '− ', 'commission_vat' => '− ', 'tax' => '− '] as $key => $sign)
                        @continue($now[$key] === 0 && in_array($key, ['commission_vat', 'tax'], true))
                        <div class="flex justify-between gap-3 py-2"><dt class="text-gray-600">{{ __('seller_dashboard.figures.'.$key) }}</dt><dd class="whitespace-nowrap">{{ $now[$key] < 0 ? '+ ' : $sign }}{{ Money::show($now[$key]) }}</dd></div>
                    @endforeach
                    <div class="flex justify-between gap-3 py-2 text-base font-semibold"><dt>{{ __('seller_dashboard.figures.stays') }}</dt><dd class="whitespace-nowrap">{{ Money::signed($now['stays']) }}</dd></div>
                </dl>
                @if ($now['vat'] > 0)<p class="help">{{ __('seller_dashboard.vat_note', ['vat' => Money::show($now['vat'])]) }}</p>@endif
                <p class="help">{{ __('seller_dashboard.earning_help') }}</p>
            </section>

            <section class="card" aria-labelledby="money-title">
                <h2 id="money-title" class="font-semibold">{{ __('seller_dashboard.money') }}</h2>
                <dl class="mt-2 divide-y divide-gray-100 text-sm">
                    @foreach (['waiting' => $cod['waiting']['paisa'], 'carried' => $cod['carried']->sum('paisa'), 'owed' => $cod['owed']['paisa']] as $key => $paisa)
                        <div class="flex justify-between gap-3 py-2"><dt><a href="{{ route('panel.cod_records.index', ['tab' => $key]) }}" class="text-gray-600 hover:text-emerald-700 hover:underline">{{ __('seller_dashboard.money_rows.'.$key) }}</a></dt><dd class="whitespace-nowrap">{{ Money::show($paisa) }}</dd></div>
                    @endforeach
                    @foreach ($holds as $key => $row)
                        @continue($row['n'] === 0 || ! in_array($key, ['held', 'due', 'released'], true))
                        <div class="flex justify-between gap-3 py-2"><dt class="text-gray-600">{{ __('seller_dashboard.money_rows.'.$key) }}</dt><dd class="whitespace-nowrap">{{ Money::show($row['paisa']) }}</dd></div>
                    @endforeach
                    <div class="flex justify-between gap-3 py-2 font-medium"><dt>{{ __($dues < 0 ? 'seller_dashboard.dues_over' : 'seller_dashboard.dues') }}@if ($limit > 0 && $dues > 0)<span class="block text-xs font-normal text-gray-500">{{ __('seller_dashboard.dues_limit', ['limit' => Money::show($limit)]) }}</span>@endif</dt>
                        <dd class="whitespace-nowrap">{{ Money::show($dues) }} <a href="{{ route('panel.seller_dues.index') }}" class="btn-link">{{ __('seller_dashboard.dues_link') }}</a></dd></div>
                </dl>
            </section>
        @endif

        <section class="card" aria-labelledby="products-title">
            <h2 id="products-title" class="font-semibold">{{ __('seller_dashboard.products') }}</h2>
            <ol class="mt-2 divide-y divide-gray-100 text-sm">
                @forelse ($products as $product)
                    <li class="flex justify-between gap-3 py-2"><span class="min-w-0">{{ $product['name'] }}<span class="block text-xs text-gray-500">{{ __('seller_dashboard.product_line', ['qty' => Display::quantity($product['qty']), 'unit' => $product['unit'], 'orders' => Display::number($product['orders'])]) }}</span></span><span class="whitespace-nowrap">{{ Money::show($product['paisa']) }}</span></li>
                @empty
                    <li class="py-2 text-gray-600">{{ __('seller_dashboard.products_none') }}</li>
                @endforelse
            </ol>
        </section>

        <section class="card" aria-labelledby="ended-title">
            <h2 id="ended-title" class="font-semibold">{{ __('seller_dashboard.ended') }}</h2>
            @if ($ended['percent'] === null)
                <p class="mt-2 text-sm text-gray-600">{{ __('seller_dashboard.ended_none') }}</p>
            @else
                <p class="mt-2 text-sm">{{ __('seller_dashboard.ended_percent', ['percent' => Display::number($ended['percent'])]) }}</p>
                <dl class="mt-2 divide-y divide-gray-100 text-sm">
                    @foreach (array_filter(array_diff_key($ended, ['percent' => 1])) as $key => $count)
                        <div class="flex justify-between gap-3 py-2"><dt class="text-gray-600">{{ __('seller_dashboard.ended_rows.'.$key) }}</dt><dd>{{ Display::number($count) }}</dd></div>
                    @endforeach
                </dl>
            @endif
        </section>
    </div>
</x-layouts.panel>
