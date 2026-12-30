{{-- M85.04 Fish sold, by kind, buyer, pond or month. Needs $report (FishSaleReport::make), $by, $period, $formats. Added by hand (batch 47). --}}
@php use App\Modules\FishSales\Support\FishSaleReport; use App\Modules\FishSales\Support\FishWords; use App\Modules\Ledger\Support\Money; use App\Support\Display; $self = route('panel.fish_sales.report'); $sum = $report['sum']; $owed = $sum['owed'] !== null; $cols = ['rate', 'total', 'commission', 'kept', 'net', 'paid', ...($owed ? ['owed'] : [])]; $cell = fn (array $r, string $k) => $r[$k] === null ? '' : Money::show($r[$k]); @endphp
<x-layouts.panel :title="__('fish_sales.report.title')">
    <a href="{{ route('panel.fish_sales.index') }}" class="btn-link !px-0">← {{ __('fish_sales.title') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ __('fish_sales.report.title') }}</h1>
    <nav class="mb-3 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('fish_sales.report.how') }}">@foreach (FishSaleReport::BY as $b)<a href="{{ $self.'?'.http_build_query($period->query() + ['by' => $b]) }}" @if ($b === $by) aria-current="true" @endif @class(['rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $b === $by, 'border-gray-200 bg-white text-gray-600' => $b !== $by])>{{ __('fish_sales.by.'.$b) }}</a>@endforeach</nav>
    @include('poultry_eggs::partials.period', ['url' => $self, 'keep' => ['by' => $by]])
    @includeWhen($formats !== [], 'livestock_books::partials.formats', ['url' => fn (string $f) => $self.'?'.http_build_query($period->query() + ['by' => $by, 'export' => $f])])
    @if ($report['rows'] === [])<p class="card max-w-3xl text-gray-600">{{ __('fish_sales.report.none') }}</p>
    @else
        <div class="card overflow-x-auto !p-0"><table class="w-full text-sm"><thead class="bg-gray-50 text-left"><tr><th class="px-3 py-2">{{ __('fish_sales.by.'.$by) }}</th><th class="px-3 py-2 text-right">{{ __('fish_sales.report.kg') }}</th>@foreach ($cols as $c)<th class="px-3 py-2 text-right">{{ __('fish_sales.report.'.$c) }}</th>@endforeach</tr></thead>
            <tbody class="divide-y divide-gray-100">@foreach ($report['rows'] as $r)<tr><td class="px-3 py-2 font-medium">{{ $r['name'] }}</td><td class="whitespace-nowrap px-3 py-2 text-right">{{ Display::quantity($r['kg']) }}</td>@foreach ($cols as $c)<td class="whitespace-nowrap px-3 py-2 text-right">{{ $cell($r, $c) }}</td>@endforeach</tr>@endforeach</tbody>
            <tfoot class="border-t border-gray-200 font-semibold"><tr><td class="px-3 py-2">{{ __('fish_sales.report.sum') }}</td><td class="whitespace-nowrap px-3 py-2 text-right">{{ Display::quantity($sum['kg']) }}</td>@foreach ($cols as $c)<td class="whitespace-nowrap px-3 py-2 text-right">{{ $cell($sum, $c) }}</td>@endforeach</tr></tfoot></table></div>
        @if ($owed)<p class="mt-2 text-xs text-gray-600">{{ __('fish_sales.report.owed_help') }}</p>@endif
    @endif
    @if ($report['waiting_kg'] > 0 || $report['lost_kg'] != 0 || $report['own_kg'] > 0)
        <ul class="mt-3 space-y-1 text-sm text-gray-700">@if ($report['waiting_kg'] > 0)<li>{{ __('fish_sales.report.waiting', ['kg' => FishWords::kg($report['waiting_kg'])]) }}</li>@endif @if ($report['lost_kg'] != 0)<li>{{ __($report['lost_kg'] > 0 ? 'fish_sales.lost' : 'fish_sales.gained', ['kg' => FishWords::kg(abs($report['lost_kg']))]) }}</li>@endif @if ($report['own_kg'] > 0)<li>{{ __('fish_sales.report.own', ['kg' => FishWords::kg($report['own_kg'])]) }}</li>@endif</ul>
    @endif
</x-layouts.panel>
