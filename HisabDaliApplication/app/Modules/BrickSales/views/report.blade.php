{{-- M72.04 Bricks sold by class, month or buyer. Needs $period, $by, $f (SoldBricks::figures), $costs, $columns, $formats. Added by hand (batch 43). --}}
@php use App\Modules\BrickSales\Support\SalePapers; use App\Modules\BrickSales\Support\SoldBricks; use App\Modules\Ledger\Support\Money; $days = ['period' => $period->preset] + ($period->preset === 'custom' ? ['from' => $period->from->toDateString(), 'to' => $period->to->toDateString()] : []); @endphp
<x-layouts.panel :title="__('brick_sales.report')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('brick_sales.report') }}</h1>
    @include('brick_seasons::partials.nav', ['at' => 'sales'])
    @include('site_credits::partials.period', ['to' => 'panel.brick_sales.report', 'keep' => ['by' => $by]])
    <div class="mb-3 flex flex-wrap gap-2 text-sm print:hidden">@foreach (SoldBricks::BY as $k)<a href="{{ route('panel.brick_sales.report', $days + ['by' => $k]) }}" @if ($k === $by) aria-current="page" @endif @class(['rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $k === $by, 'border-gray-200 bg-white text-gray-600' => $k !== $by])>{{ __('brick_sales.tabs.'.$k) }}</a>@endforeach</div>
    @if ($f['rows'] === [])<p class="card max-w-3xl text-gray-600">{{ __('brick_sales.none') }}</p>
    @else
        <div class="card max-w-4xl overflow-x-auto !p-0"><table class="table"><thead><tr>@foreach ($columns as $c)<th @class(['text-right' => $c['align'] === 'right'])>{{ $c['label'] }}</th>@endforeach</tr></thead>
            <tbody>@foreach ($f['rows'] as $r)@php $cells = SalePapers::row($r, $costs); @endphp<tr>@foreach ($columns as $c)<td @class(['whitespace-nowrap text-right' => $c['align'] === 'right'])>{{ $cells[$c['key']] }}</td>@endforeach</tr>@endforeach</tbody>
            <tfoot>@php $cells = SalePapers::row(array_diff_key($f, ['rows' => 1]), $costs); @endphp<tr class="font-semibold">@foreach ($columns as $c)<td @class(['whitespace-nowrap text-right' => $c['align'] === 'right'])>{{ $cells[$c['key']] }}</td>@endforeach</tr></tfoot></table></div>
        <div class="mt-2 max-w-3xl space-y-1 text-sm text-gray-600">
            <p>{{ __('brick_sales.help.report') }}</p>
            @if ($f['hire'] !== 0)<p>{{ __('brick_sales.hire_line', ['sum' => Money::signed($f['hire'])]) }}</p>@endif
            @if ($f['owed'] > 0)<p>{{ __('brick_sales.owed_line', ['sum' => Money::show($f['owed'])]) }}</p>@endif
            @if ($costs)<p>{{ __('brick_sales.help.cost') }}</p>@endif
            @if ($costs && $f['right'] !== 0)<p>{{ __('brick_sales.right_line.'.($f['right'] < 0 ? 'less' : 'more'), ['sum' => Money::show(abs($f['right'])), 'left' => Money::signed($f['left'] - $f['right'])]) }}</p>@endif
        </div>
        @include('livestock_books::partials.formats', ['url' => fn (string $k) => route('panel.brick_sales.report', $days + ['by' => $by, 'export' => $k])])
    @endif
</x-layouts.panel>
