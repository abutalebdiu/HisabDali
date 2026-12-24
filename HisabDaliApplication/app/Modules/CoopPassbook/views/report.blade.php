{{-- M49.04 The association by month (/panel/coop_report): what stands at the end in big figures, then a card for each month on a phone and a table on a wide screen. Needs what SocietyReportController::index gives. Added by hand (batch 30). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $w = fn (string $k, array $v = []) => __('coop_passbook.'.$k, $v); @endphp
<x-layouts.panel :title="app()->getLocale() === 'en' ? $entry['label_en'] : $entry['label_bn']">
    @include('coop_members::partials.nav', ['at' => 'report'])
    @include('reports::partials.frame', ['entry' => $entry, 'period' => $period])
    @if ($total !== null)
        <section class="card mb-4"><h2 class="font-semibold">{{ $w('report.now') }}</h2>
            <dl class="mt-2 grid grid-cols-2 gap-3 text-sm sm:grid-cols-5">
                <div><dt class="text-gray-600">{{ $w('columns.members') }}</dt><dd class="text-lg font-semibold">{{ Display::number($total['members']) }}</dd></div>
                @foreach (['saving', 'share', 'loan', 'money'] as $k)<div><dt class="text-gray-600">{{ $w('columns.'.$k) }}</dt><dd class="text-lg font-semibold tabular-nums">{{ Money::show($total[$k]) }}</dd></div>@endforeach
            </dl></section>
        <div class="mt-3">@include('reports::partials.table', ['columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'money' => true])</div>
        <p class="mt-2 text-xs text-gray-500">{{ $w('report.note') }}</p>
        <p class="mt-2 text-sm"><a href="{{ route('panel.coop_report.index', ['print' => 1] + $period->query()) }}" class="underline">{{ $w('report.print') }}</a></p>
    @endif
</x-layouts.panel>
