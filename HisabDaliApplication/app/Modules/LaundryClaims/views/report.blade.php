{{-- M43.05 The claims of a month (/panel/laundry_claims/report?month=…). Needs ClaimReport::of(), $month, $now. Added by hand (batch 27). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('laundry_claims.report.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('laundry_claims.report.title') }}</h1>
    @include('laundry_claims::partials.nav', ['at' => 'report'])
    <form method="GET" action="{{ route('panel.laundry_claims.report') }}" class="mb-3 flex items-end gap-2"><div><label for="claim_month" class="label">{{ __('laundry_claims.report.month') }}</label><input type="month" id="claim_month" name="month" value="{{ $month }}" max="{{ $now }}" class="input"></div><button type="submit" class="btn-secondary">{{ __('laundry_claims.report.show') }}</button></form>
    <dl class="mb-3 grid grid-cols-2 gap-2 text-sm sm:grid-cols-4">
        <div class="card !p-3"><dt class="text-gray-600">{{ __('laundry_claims.report.count') }}</dt><dd class="text-lg font-semibold">{{ Display::number($count) }}</dd></div>
        <div class="card !p-3"><dt class="text-gray-600">{{ __('laundry_claims.report.cost') }}</dt><dd class="text-lg font-semibold tabular-nums">{{ Money::show($cost) }}</dd>@if ($income > 0 && $cost > 0)<dd class="text-xs text-gray-600">{{ __('laundry_claims.report.share', ['n' => Display::digits(number_format($cost * 100 / $income, 1))]) }}</dd>@endif</div>
        <div class="card !p-3"><dt class="text-gray-600">{{ __('laundry_claims.report.income') }}</dt><dd class="text-lg font-semibold tabular-nums">{{ Money::show($income) }}</dd></div>
        <div class="card !p-3"><dt class="text-gray-600">{{ __('laundry_claims.report.washing') }}</dt><dd class="text-lg font-semibold tabular-nums">{{ Money::show($washing) }}</dd></div>
    </dl>
    @if ($rows === [])<p class="card text-gray-600">{{ __('laundry_claims.report.none') }}</p>
    @else
        <div class="card overflow-x-auto p-0"><table class="w-full text-sm">
            <thead class="border-b border-gray-200 text-left text-gray-600"><tr><th class="px-4 py-2">{{ __('laundry_claims.report.garment') }}</th><th class="px-4 py-2">{{ __('laundry_claims.report.kind') }}</th><th class="px-4 py-2 text-right">{{ __('laundry_claims.report.n') }}</th><th class="px-4 py-2 text-right">{{ __('laundry_claims.report.closed') }}</th><th class="px-4 py-2 text-right">{{ __('laundry_claims.report.agreed') }}</th></tr></thead>
            <tbody class="divide-y divide-gray-100">@foreach ($rows as $row)<tr><td class="px-4 py-2">{{ $row['garment'] }}</td><td class="px-4 py-2">{{ __('laundry_claims.kinds.'.$row['kind']) }}</td><td class="px-4 py-2 text-right">{{ Display::number($row['n']) }}</td><td class="px-4 py-2 text-right">{{ Display::number($row['closed']) }}</td><td class="px-4 py-2 text-right tabular-nums">{{ Money::show($row['agreed']) }}</td></tr>@endforeach</tbody>
        </table></div>
        <p class="help max-w-3xl">{{ __('laundry_claims.report.note') }}</p>
    @endif
</x-layouts.panel>
