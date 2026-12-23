{{-- M79.10 The tax of an employee line by line. Needs $sums (SalaryTax::sums). Added by hand (batch 26). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\StaffFunds\Support\PfBook; use App\Support\Display;
    $s = fn (string $k) => __('salary_tax.sum.'.$k);
    $parts = array_filter(['before' => $sums['before'], 'given' => $sums['given'], 'now' => $sums['now'], 'later' => $sums['later'], 'bonuses' => $sums['bonuses']]);
@endphp
<table class="table text-sm"><tbody>
    @foreach ($parts as $key => $paisa)<tr><td>{{ $s($key) }}</td><td class="whitespace-nowrap text-right">{{ Money::show($paisa) }}</td></tr>@endforeach
    <tr class="font-medium"><td>{{ $s('income') }}</td><td class="whitespace-nowrap text-right">{{ Money::show($sums['income']) }}</td></tr>
    <tr><td>{{ $s('exempt') }}</td><td class="whitespace-nowrap text-right">−{{ Money::show($sums['exempt']) }}</td></tr>
    <tr class="font-medium"><td>{{ $s('taxable') }}</td><td class="whitespace-nowrap text-right">{{ Money::show($sums['taxable']) }}</td></tr>
    <tr><td>{{ $s('free') }} <span class="text-xs text-gray-500">{{ __('salary_tax.categories.'.$sums['category']) }}</span></td><td class="whitespace-nowrap text-right">−{{ Money::show($sums['free']) }}</td></tr>
    <tr class="font-medium"><td>{{ $s('over') }}</td><td class="whitespace-nowrap text-right">{{ Money::show($sums['over']) }}</td></tr>
    @foreach ($sums['steps'] as $step)<tr><td class="pl-6">{{ Money::show($step['amount']) }} × {{ PfBook::percent($step['rate_bp']) }}%</td><td class="whitespace-nowrap text-right">{{ Money::show($step['tax']) }}</td></tr>@endforeach
    @if ($sums['rebate'] > 0)<tr><td>{{ $s('rebate') }}</td><td class="whitespace-nowrap text-right">−{{ Money::show($sums['rebate']) }}</td></tr>@endif
    <tr class="font-semibold"><td>{{ $s('tax') }}</td><td class="whitespace-nowrap text-right">{{ Money::show($sums['tax']) }}</td></tr>
    @foreach (array_filter(['before_tax' => $sums['before_tax'], 'kept' => $sums['kept']]) as $key => $paisa)<tr><td>{{ $s($key) }}</td><td class="whitespace-nowrap text-right">−{{ Money::show($paisa) }}</td></tr>@endforeach
    <tr><td>{{ $s($sums['left'] < 0 ? 'over_kept' : 'left') }}</td><td class="whitespace-nowrap text-right">{{ Money::show($sums['left']) }}</td></tr>
    <tr><td>{{ $s('months') }}</td><td class="text-right">{{ Display::number($sums['months']) }}</td></tr>
    <tr class="font-semibold"><td>{{ $s('month') }}</td><td class="whitespace-nowrap text-right">{{ Money::show($sums['month']) }}</td></tr>
</tbody></table>
<p class="help">{{ $s('help') }}</p>
