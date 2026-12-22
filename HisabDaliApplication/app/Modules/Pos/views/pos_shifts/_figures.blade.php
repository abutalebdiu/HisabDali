{{--
    M14.05 The figures of a shift on its page and on the closing page:
    bills, money by account, returns, cashiers, and how the expected cash is
    made up. Written by hand (batch 10). Needs: $posShift, $report
    (PosShiftReport::for()).
--}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Modules\Pos\Support\PosShiftReport;
    use App\Support\Display;
    $b = $report['bills'];
    $cash = $report['cash'];
    $nameKey = app()->getLocale() === 'en' ? 'name_en' : 'name_bn';
@endphp

<div class="grid gap-4 lg:grid-cols-2">
    <section class="card" aria-labelledby="shift-sales">
        <h2 id="shift-sales" class="font-semibold mb-2">{{ __('pos_shifts.sales') }}</h2>
        <dl class="text-sm divide-y">
            <div class="flex justify-between py-1"><dt class="text-gray-600">{{ __('pos_shifts.bill_count') }}</dt><dd>{{ Display::number($b['count']) }}@if ($b['reversed'] > 0) <span class="text-gray-500">({{ __('pos_shifts.reversed_count', ['count' => Display::number($b['reversed'])]) }})</span>@endif</dd></div>
            @if ($b['offline'] > 0)
                <div class="flex justify-between py-1"><dt class="text-gray-600">{{ __('pos_shifts.offline_count') }}</dt><dd>{{ Display::number($b['offline']) }}</dd></div>
            @endif
            <div class="flex justify-between py-1"><dt class="text-gray-600">{{ __('pos_shifts.discount') }}</dt><dd>{{ Money::show($b['discount']) }}</dd></div>
            @if ($b['vat'] > 0)
                <div class="flex justify-between py-1"><dt class="text-gray-600">{{ __('pos_shifts.vat') }}</dt><dd>{{ Money::show($b['vat']) }}</dd></div>
            @endif
            <div class="flex justify-between py-1 font-semibold"><dt>{{ __('pos_shifts.total') }}</dt><dd>{{ Money::show($b['total']) }}</dd></div>
            @foreach ($report['payments'] as $row)
                <div class="flex justify-between py-1"><dt class="text-gray-600">{{ __('pos_shifts.paid_in', ['account' => $row[$nameKey]]) }}</dt><dd>{{ Money::show($row['amount']) }}</dd></div>
            @endforeach
            <div class="flex justify-between py-1"><dt class="text-gray-600">{{ __('pos_shifts.due') }}</dt><dd @class(['text-amber-700' => $b['due'] > 0])>{{ Money::show($b['due']) }}</dd></div>
            <div class="flex justify-between py-1"><dt class="text-gray-600">{{ __('pos_shifts.returns') }}</dt><dd>{{ Money::show($report['returns']['total']) }}@if ($report['returns']['count'] > 0) <span class="text-gray-500">({{ Display::number($report['returns']['count']) }})</span>@endif</dd></div>
        </dl>
        @if (count($report['cashiers']) > 1)
            <h3 class="text-sm font-medium mt-3 mb-1">{{ __('pos_shifts.cashiers') }}</h3>
            <ul class="text-sm space-y-1">
                @foreach ($report['cashiers'] as $row)
                    <li class="flex justify-between"><span>{{ $row['name'] }} · {{ Display::number($row['count']) }}</span><span>{{ Money::show($row['total']) }}</span></li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="card" aria-labelledby="shift-cash">
        <h2 id="shift-cash" class="font-semibold mb-2">{{ __('pos_shifts.cash') }}</h2>
        <dl class="text-sm divide-y">
            <div class="flex justify-between py-1"><dt class="text-gray-600">{{ __('pos_shifts.fields.opening_cash') }}</dt><dd>{{ Money::show($cash['opening']) }}</dd></div>
            <div class="flex justify-between py-1"><dt class="text-gray-600">{{ __('pos_shifts.cash_bills') }}</dt><dd>+ {{ Money::show($cash['bills']) }}</dd></div>
            @foreach ($cash['rows'] as $row)
                <div class="flex justify-between py-1">
                    <dt class="text-gray-600">{{ PosShiftReport::rowLabel($row['type']) }}</dt>
                    <dd class="text-right">@if ($row['in'] > 0)+ {{ Money::show($row['in']) }}@endif @if ($row['out'] > 0)<span class="text-rose-700">− {{ Money::show($row['out']) }}</span>@endif</dd>
                </div>
            @endforeach
            @if ($cash['other'] !== 0)
                <div class="flex justify-between py-1"><dt class="text-gray-600">{{ __('pos_shifts.cash_other') }}</dt><dd>{{ $cash['other'] < 0 ? '−' : '+' }} {{ Money::show($cash['other']) }}</dd></div>
            @endif
            <div class="flex justify-between py-2 font-semibold text-base"><dt>{{ __('pos_shifts.fields.expected') }}</dt><dd>{{ Money::signed($cash['expected']) }}</dd></div>
        </dl>
        <p class="text-xs text-gray-500">{{ __('pos_shifts.expected_help', ['account' => $posShift->account?->label()]) }}</p>
    </section>
</div>
