{{-- M79.04 One pay in words. Needs $terms (PayStructure::terms), $rules (PayrollSettings::of). Added by hand (batch 19). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\Payroll\Support\Payslips; use App\Support\Display;
    $hundredths = fn (int $v) => Display::number(rtrim(rtrim(Money::toTaka($v), '0'), '.'));
@endphp
<dl class="grid gap-x-6 gap-y-1 text-sm sm:grid-cols-[14rem_1fr]">
    <dt class="text-gray-500">{{ __('payroll.fields.kind') }}</dt><dd>{{ __('hr.pay_kinds.'.$terms['kind']) }}</dd>
    @if ($terms['basic_paisa'] > 0)<dt class="text-gray-500">{{ __('payroll.fields.basic_'.$terms['kind']) }}</dt><dd class="font-medium">{{ Money::show($terms['basic_paisa']) }}</dd>@endif
    @foreach ($terms['allowances'] as $a)
        <dt class="text-gray-500">{{ Payslips::itemName(['key' => 'allowance', 'ref' => $a['key'], 'name' => $a['name'] ?? '']) }}</dt><dd>{{ $a['way'] === 'percent' ? $hundredths($a['value']).__('payroll.ways.percent') : Money::show($a['value']) }}</dd>
    @endforeach
    @foreach ($terms['pieces'] as $p)<dt class="text-gray-500">{{ $p['name'] }}@if ($p['unit'] ?? null) ({{ $p['unit'] }})@endif</dt><dd>{{ Money::show($p['rate_paisa']) }}</dd>@endforeach
    @if ($terms['kind'] === 'commission')<dt class="text-gray-500">{{ __('payroll.fields.commission_from') }}</dt><dd>{{ __('payroll.commission_ways.'.$terms['commission_from']) }}@if ($terms['commission_from'] === 'sales'): {{ $hundredths($terms['commission_bp']) }}%@endif</dd>@endif
    <dt class="text-gray-500">{{ __('payroll.fields.over_way') }}</dt><dd>@if ($terms['over_way'] === 'times'){{ __('payroll.fields.over_times') }}: {{ $hundredths($terms['over_times']) }}@elseif ($terms['over_way'] === 'fixed'){{ __('payroll.fields.over_taka') }}: {{ Money::show($terms['over_paisa']) }}@else{{ __('payroll.over_ways.none') }}@endif</dd>
    @if (in_array($terms['kind'], \App\Modules\Payroll\Models\PayStructure::BY_MONTH, true))<dt class="text-gray-500">{{ __('payroll.fields.absence_by') }}</dt><dd>{{ __('payroll.absence_ways.'.($terms['absence_by'] ?? $rules['absence_by'])) }}</dd>@endif
</dl>
