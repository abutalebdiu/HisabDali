{{--
    M13.06 Profit and loss (PG-A55 / PG-W19 "লাভ-ক্ষতি"). Added by hand.
    Period chips, one crop cycle or the whole business, three cards, split
    rows by crop cycle, plot, machine or store with the no-key row last (rows
    add up to the totals), the simple or accounts view, stock still held from
    crop cycles, late entries, CSV export.
--}}
@php
    use App\Support\Display;
    use App\Modules\Stock\Support\Num;
    $keep = ['group_by' => $groupBy, 'view' => $view, 'operation_id' => $cycle?->getKey()];
    $query = fn (array $over = []) => array_filter(array_merge(['period' => $period['preset'], 'from' => $period['preset'] === 'custom' ? $period['from'] : null, 'to' => $period['preset'] === 'custom' ? $period['to'] : null], $keep, $over), fn ($v) => $v !== null && $v !== '');
@endphp
<x-layouts.panel :title="__('profit_loss.title')">
    <div class="flex flex-wrap items-start justify-between gap-3 mb-1">
        <div>
            <h1 class="text-xl sm:text-2xl font-semibold">{{ __('profit_loss.title') }}</h1>
            <p class="text-sm text-gray-600">{{ $business->name }}@if ($cycle) · {{ $cycle->code }} {{ $cycle->title }}@endif · {{ Display::date(\Carbon\CarbonImmutable::parse($period['from'])) }} – {{ Display::date(\Carbon\CarbonImmutable::parse($period['to'])) }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('panel.profit_loss.combined') }}" class="btn-secondary">{{ __('profit_loss.combined.title') }}</a>
            @allowed('core.ledger.profit.export')
            @unless ($period['error'])
                <a href="{{ route('panel.profit_loss.export', $query()) }}" class="btn-secondary">@include('site.partials.icon', ['name' => 'download', 'class' => 'h-4 w-4']) {{ __('profit_loss.export') }}</a>
            @endunless
            @endallowed
        </div>
    </div>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('profit_loss.intro') }}</p>

    <form method="GET" action="{{ route('panel.profit_loss.index') }}" class="flex flex-wrap gap-2 mb-3">
        <input type="hidden" name="view" value="{{ $view }}">
        <select name="operation_id" class="input w-full sm:w-80" aria-label="{{ __('profit_loss.cycle') }}" onchange="this.form.submit()">
            <option value="">{{ __('profit_loss.whole_business') }}</option>
            @foreach ($cycles as $c)
                <option value="{{ $c->id }}" @selected($cycle?->getKey() === $c->id)>{{ $c->code }} · {{ $c->title }}</option>
            @endforeach
        </select>
    </form>

    @include('profit_loss::profit_loss.partials.period', ['action' => route('panel.profit_loss.index'), 'keep' => $keep])

    @if ($totals)
        @include('profit_loss::profit_loss.partials.cards', ['totals' => $totals])

        @if ($cycle)
            @if ($totals['income'] === 0 && $totals['expense'] !== 0)
                <p class="text-sm text-gray-600 mb-2">{{ __('profit_loss.msg.no_sales_yet') }}</p>
            @endif
            @include('profit_loss::profit_loss.partials.stock', ['items' => $stock[$cycle->getKey()] ?? []])
        @endif

        @if ($late > 0)
            <p class="text-xs text-gray-500 mb-3">{{ __('profit_loss.msg.late_entries', ['count' => Display::number($late)]) }}</p>
        @endif

        @unless ($cycle)
            <nav class="flex gap-2 overflow-x-auto pb-1 mb-3 mt-4" aria-label="{{ __('profit_loss.split') }}">
                @foreach ($groups as $g)
                    <a href="{{ route('panel.profit_loss.index', $query(['group_by' => $g])) }}" @class(['shrink-0 rounded-full border px-3 py-1.5 text-sm', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $groupBy === $g, 'border-gray-200 text-gray-700' => $groupBy !== $g])>{{ __('profit_loss.groups.'.$g) }}</a>
                @endforeach
            </nav>

            @if ($groupBy !== 'none')
                @if ($rows === [])
                    <p class="card text-gray-600 mb-4">{{ __('profit_loss.msg.no_lines') }}</p>
                @else
                    <ul class="grid gap-2 mb-4 sm:hidden">
                        @foreach ($rows as $row)
                            @php $l = $row['key'] ? ($labels[$row['key']] ?? null) : null; @endphp
                            <li class="card !p-3">
                                <div class="flex justify-between gap-2">
                                    <span class="font-medium min-w-0 truncate">
                                        @if ($row['key'] === null){{ __('profit_loss.no_key.'.$groupBy) }}
                                        @elseif ($groupBy === 'operation')<a href="{{ route('panel.profit_loss.index', ['operation_id' => $row['key']]) }}" class="hover:underline">{{ $l['code'] ?? '' }} {{ $l['label'] ?? '' }}</a>
                                        @else<a href="{{ route('panel.profit_loss.asset', [$row['key'], 'period' => $period['preset'], 'from' => $period['from'], 'to' => $period['to']]) }}" class="hover:underline">{{ $l['code'] ?? '' }} {{ $l['label'] ?? '' }}</a>@endif
                                        @if ($l['archived'] ?? false)<span class="text-xs text-gray-500">{{ __('profit_loss.archived') }}</span>@endif
                                    </span>
                                    <span @class(['shrink-0 font-semibold', 'text-red-700' => $row['profit'] < 0])>{{ \App\Modules\ProfitLoss\Support\ProfitFormat::money((int) ($row['profit'])) }}</span>
                                </div>
                                <p class="text-xs text-gray-500">{{ __('profit_loss.cards.income') }} {{ \App\Modules\ProfitLoss\Support\ProfitFormat::money((int) ($row['income'])) }} · {{ __('profit_loss.cards.expense') }} {{ \App\Modules\ProfitLoss\Support\ProfitFormat::money((int) ($row['expense'])) }}</p>
                                @if ($row['key'] && $groupBy === 'operation')
                                    @include('profit_loss::profit_loss.partials.stock', ['items' => $stock[$row['key']] ?? []])
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    <div class="card !p-0 overflow-x-auto mb-4 hidden sm:block">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>{{ __('profit_loss.groups.'.$groupBy) }}</th>
                                    <th class="text-right">{{ __('profit_loss.cards.income') }}</th>
                                    <th class="text-right">{{ __('profit_loss.cards.expense') }}</th>
                                    <th class="text-right">{{ __('profit_loss.cards.profit') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($rows as $row)
                                    @php $l = $row['key'] ? ($labels[$row['key']] ?? null) : null; @endphp
                                    <tr>
                                        <td>
                                            @if ($row['key'] === null)<span class="text-gray-600">{{ __('profit_loss.no_key.'.$groupBy) }}</span>
                                            @elseif ($groupBy === 'operation')<a href="{{ route('panel.profit_loss.index', ['operation_id' => $row['key']]) }}" class="hover:underline">{{ $l['code'] ?? '' }} {{ $l['label'] ?? '' }}</a>
                                            @else<a href="{{ route('panel.profit_loss.asset', [$row['key'], 'period' => $period['preset'], 'from' => $period['from'], 'to' => $period['to']]) }}" class="hover:underline">{{ $l['code'] ?? '' }} {{ $l['label'] ?? '' }}</a>@endif
                                            @if ($l['archived'] ?? false)<span class="text-xs text-gray-500">{{ __('profit_loss.archived') }}</span>@endif
                                            @if ($row['key'] && $groupBy === 'operation')
                                                @include('profit_loss::profit_loss.partials.stock', ['items' => $stock[$row['key']] ?? []])
                                            @endif
                                        </td>
                                        <td class="text-right">{{ \App\Modules\ProfitLoss\Support\ProfitFormat::money((int) ($row['income'])) }}</td>
                                        <td class="text-right">{{ \App\Modules\ProfitLoss\Support\ProfitFormat::money((int) ($row['expense'])) }}</td>
                                        <td @class(['text-right font-medium', 'text-red-700' => $row['profit'] < 0])>{{ \App\Modules\ProfitLoss\Support\ProfitFormat::money((int) ($row['profit'])) }}</td>
                                    </tr>
                                @endforeach
                                <tr class="font-semibold">
                                    <td>{{ __('profit_loss.total') }}</td>
                                    <td class="text-right">{{ \App\Modules\ProfitLoss\Support\ProfitFormat::money((int) ($totals['income'])) }}</td>
                                    <td class="text-right">{{ \App\Modules\ProfitLoss\Support\ProfitFormat::money((int) ($totals['expense'])) }}</td>
                                    <td @class(['text-right', 'text-red-700' => $totals['profit'] < 0])>{{ \App\Modules\ProfitLoss\Support\ProfitFormat::money((int) ($totals['profit'])) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                @endif
            @endif
        @endunless

        <div class="flex items-center justify-between gap-2 mb-2 mt-4">
            <h2 class="font-semibold">{{ $view === 'simple' ? __('profit_loss.top_costs') : __('profit_loss.by_account') }}</h2>
            <div class="flex rounded-lg border border-gray-200 text-sm overflow-hidden">
                <a href="{{ route('panel.profit_loss.index', $query(['view' => 'simple'])) }}" @class(['px-3 py-1', 'bg-emerald-600 text-white' => $view === 'simple'])>{{ __('profit_loss.views.simple') }}</a>
                <a href="{{ route('panel.profit_loss.index', $query(['view' => 'accounts'])) }}" @class(['px-3 py-1', 'bg-emerald-600 text-white' => $view === 'accounts'])>{{ __('profit_loss.views.accounts') }}</a>
            </div>
        </div>

        @if ($view === 'simple')
            <ul class="card !p-0 divide-y divide-gray-100 mb-4">
                @forelse ($topCosts as $line)
                    <li class="flex justify-between gap-2 px-4 py-2 text-sm"><span class="truncate">{{ $line['name'] }}</span><span>{{ \App\Modules\ProfitLoss\Support\ProfitFormat::money((int) ($line['amount'])) }}</span></li>
                @empty
                    <li class="px-4 py-3 text-sm text-gray-600">{{ __('profit_loss.msg.no_lines') }}</li>
                @endforelse
            </ul>
        @else
            @include('profit_loss::profit_loss.partials.sections', ['sections' => $sections, 'period' => $period])
        @endif

        <p class="text-xs text-gray-500">{{ __('profit_loss.as_of_text', ['time' => $asOf->format('d/m/Y H:i')]) }}</p>
    @endif
</x-layouts.panel>
