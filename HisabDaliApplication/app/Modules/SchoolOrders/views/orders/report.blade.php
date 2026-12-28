{{-- M66.03 Ordered and billed of some days by school, class or publisher. Needs $period, $by, $sum, $formats. Written by hand (batch 39). --}}
@php use App\Modules\CoreReports\Support\Fmt; use App\Modules\Ledger\Support\Money; use App\Support\Display; $days = ['period' => $period->preset] + ($period->preset === 'custom' ? ['from' => $period->from->toDateString(), 'to' => $period->to->toDateString()] : []); @endphp
<x-layouts.panel :title="__('school_orders.report.title')">
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('school_orders.report.title') }}</h1>
    @include('school_orders::partials.nav', ['at' => 'report'])
    @include('site_credits::partials.period', ['to' => 'panel.school_orders.report', 'keep' => ['by' => $by]])
    <div class="mb-3 flex flex-wrap gap-2 text-sm print:hidden">@foreach (['school', 'class', 'publisher'] as $k)<a href="{{ route('panel.school_orders.report', $days + ['by' => $k]) }}" @class(['rounded-lg border px-3 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $k === $by, 'border-gray-200 bg-white text-gray-600' => $k !== $by])>{{ __('school_orders.report.by.'.$k) }}</a>@endforeach</div>
    @include('livestock_books::partials.formats', ['url' => fn (string $f) => route('panel.school_orders.report', $days + ['by' => $by, 'export' => $f])])
    @if ($sum['rows'] === [])<p class="card text-gray-600">{{ __('school_orders.report.none') }}</p>@else
        <div class="card overflow-x-auto p-0"><table class="table"><thead><tr><th>{{ __('school_orders.columns.'.$by) }}</th><th class="text-right">{{ __('school_orders.columns.orders') }}</th><th class="text-right">{{ __('school_orders.columns.ordered') }}</th><th class="text-right">{{ __('school_orders.columns.billed') }}</th></tr></thead>
            <tbody>@foreach ($sum['rows'] as $r)<tr><td>{{ $r['name'] }}</td><td class="text-right">{{ Display::number($r['orders']) }}</td><td class="text-right">{{ Money::show($r['ordered']) }}<span class="block text-xs text-gray-600">{{ Fmt::qty($r['ordered_qty']) }}</span></td><td class="text-right">{{ Money::show($r['billed']) }}<span class="block text-xs text-gray-600">{{ Fmt::qty($r['billed_qty']) }}</span></td></tr>@endforeach</tbody>
            <tfoot><tr class="font-semibold"><td colspan="2">{{ __('school_orders.total') }}</td><td class="text-right">{{ Money::show($sum['ordered']) }}</td><td class="text-right">{{ Money::show($sum['billed']) }}</td></tr></tfoot></table></div>
        <p class="mt-2 text-xs text-gray-600">{{ __('school_orders.report.help') }}</p>
    @endif
</x-layouts.panel>
