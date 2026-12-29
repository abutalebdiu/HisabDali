{{-- M66.04 Bought, sold, sent back and left by publisher. Needs $period, $rows of SeasonReport::byPublisher(), $costs, $formats. Written by hand (batch 40). --}}
@php use App\Modules\BookSeasons\Support\SeasonReport; use App\Modules\CoreReports\Support\Fmt; use App\Modules\Ledger\Support\Money; use App\Support\Display; $days = ['period' => $period->preset] + ($period->preset === 'custom' ? ['from' => $period->from->toDateString(), 'to' => $period->to->toDateString()] : []); @endphp
<x-layouts.panel :title="__('publisher_returns.nav.report')">
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('publisher_returns.nav.report') }}</h1>
    @include('book_seasons::partials.returns_nav', ['at' => 'report'])
    @include('book_goods::partials.period', ['route' => 'panel.publisher_returns.report', 'keep' => []])
    @include('livestock_books::partials.formats', ['url' => fn (string $f) => route('panel.publisher_returns.report', $days + ['export' => $f])])
    @if ($rows === [])<p class="card max-w-2xl text-gray-600">{{ __('publisher_returns.report_none') }}</p>@else
        <div class="card overflow-x-auto p-0"><table class="table"><thead><tr><th>{{ __('book_seasons.columns.publisher') }}</th>@foreach (['bought', 'sold', 'returned', 'left', ...($costs ? ['worth'] : [])] as $k)<th class="text-right">{{ __('book_seasons.columns.'.$k) }}</th>@endforeach</tr></thead>
            <tbody>@foreach ($rows as $r)<tr><td>{{ SeasonReport::word($r['publisher']) }}<span class="block text-xs text-gray-600">{{ __('book_seasons.n_goods', ['n' => Display::number($r['titles'])]) }}</span></td>@foreach (['bought', 'sold', 'returned', 'left'] as $k)<td class="text-right">{{ Fmt::qty($r[$k]) }}</td>@endforeach @if ($costs)<td class="text-right">{{ Money::show($r['worth']) }}</td>@endif</tr>@endforeach</tbody></table></div>
        <p class="mt-2 text-xs text-gray-600">{{ __('publisher_returns.report_help') }}</p>
    @endif
</x-layouts.panel>
